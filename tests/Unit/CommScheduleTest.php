<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Blok A – naplánované odeslání (app/ext/planovani_lib.php): čas z formuláře, odeslání zprávy a zveřejnění aktuality ve zvolený čas,
 * úprava a zrušení před odesláním, jediné odeslání při souběhu, soubor s časem pro plánovač a text o zpoždění v administraci.
 */
final class CommScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        sched_ready();
        q('DELETE FROM sched_items');
        sched_marker_refresh();
    }
    protected function tearDown(): void
    {
        q('DELETE FROM sched_items');
        sched_marker_refresh();
    }

    public function testParseTime(): void
    {
        $this->assertSame('2026-12-01 18:30:00', sched_parse_time('2026-12-01T18:30'));
        $this->assertSame('2026-12-01 18:30:00', sched_parse_time('2026-12-01 18:30'));
        $this->assertNull(sched_parse_time('2026-02-30T10:00'));
        $this->assertNull(sched_parse_time('zítra'));
        $this->assertNull(sched_parse_time(''));
    }

    public function testTimeMustBeInFutureAndWithinYear(): void
    {
        $now = strtotime('2026-11-28 10:00:00');
        $this->assertNull(sched_time_error('2026-11-28 10:10:00', $now));
        $this->assertSame('Čas odeslání musí být alespoň 5 minut od teď.', sched_time_error('2026-11-28 10:02:00', $now));
        $this->assertSame('Čas odeslání musí být alespoň 5 minut od teď.', sched_time_error('2026-11-27 10:00:00', $now));
        $this->assertSame('Naplánovat jde nejvýš rok dopředu.', sched_time_error('2028-01-01 10:00:00', $now));
        $this->assertSame('Zadejte platné datum a čas odeslání.', sched_time_error(null, $now));
    }

    public function testMailingWaitsThenGoesOnce(): void
    {
        $admin = $this->loginAs('admin');
        $at = date('Y-m-d H:i:00', time() + 3600);
        $id = sched_add('mailing', $at, ['subject' => 'Úklid sklepů', 'body' => 'V sobotu uklízíme sklepy.', 'audience' => 'all', 'scope' => ''], 'Úklid sklepů', (int) $admin['id']);
        $this->assertSame('waiting', sched_get($id)['status']);

        $this->assertSame(0, sched_run(time()), 'čas ještě nenastal');
        $this->assertSame([], $this->mails());
        $this->assertFalse(sched_is_due(time()));
        $this->assertTrue(sched_is_due(strtotime($at)), 'soubor pro plánovač nese čas nejbližší položky');

        $this->assertSame(1, sched_run(strtotime($at) + 60));
        $item = sched_get($id);
        $this->assertSame('done', $item['status']);
        $m = one('SELECT * FROM mailings WHERE id = ?', [(int) $item['result_id']]);
        $this->assertSame('Úklid sklepů', $m['subject']);
        $this->assertSame(count(mail_recipients('all')), count($this->mails()));
        $this->assertSame((int) $admin['id'], (int) $m['sent_by'], 'v historii jako odesílatel ten, kdo zprávu naplánoval');

        $this->assertSame(0, sched_run(strtotime($at) + 120), 'podruhé se neodešle');
        $this->assertFalse(is_file(sched_marker_file()), 'nic nečeká → soubor zmizí');
    }

    public function testMailingToGroupIsCountedAtSendTime(): void
    {
        $admin = $this->loginAs('admin');
        $at = date('Y-m-d H:i:00', time() + 600);
        $id = sched_add('mailing', $at, ['subject' => 'Výbor', 'body' => 'Schůze výboru.', 'audience' => 'committee', 'scope' => ''], 'Výbor', (int) $admin['id']);
        sched_run(strtotime($at));
        $this->assertSame(count(rcpt_users('committee', '')), count($this->mails()));
        $this->assertSame('Výbor', rcpt_mailing_label(one('SELECT * FROM mailings WHERE id = ?', [(int) sched_get($id)['result_id']])));
    }

    public function testPostPublishedOnlyAtTime(): void
    {
        $admin = $this->loginAs('admin');
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size, doc_date) VALUES ('Harmonogram', 'oznameni', 'public', 'x-harmonogram.pdf', 'harmonogram.pdf', 10, ?)", [date('Y-m-d')]);
        $doc = (int) db()->lastInsertId();
        $at = date('Y-m-d H:i:00', time() + 7200);
        $title = 'Výměna stoupaček ' . bin2hex(random_bytes(3));
        $id = sched_add('post', $at, ['title' => $title, 'body' => 'Od pondělí se mění stoupačky.', 'visibility' => 'residents', 'pinned' => 1, 'documents' => [$doc], 'uploads' => []], $title, (int) $admin['id']);
        $this->assertFalse(val('SELECT 1 FROM posts WHERE title = ?', [$title]), 'do zveřejnění aktualita v tabulce není – obyvatelé ji nevidí ani v hledání');

        sched_run(strtotime($at));
        $post = one('SELECT * FROM posts WHERE title = ?', [$title]);
        $this->assertNotNull($post);
        $this->assertSame((int) sched_get($id)['result_id'], (int) $post['id']);
        $this->assertSame('residents', $post['visibility']);
        $this->assertSame(1, (int) $post['pinned']);
        $this->assertSame(date('Y-m-d'), $post['published_at']);
        $this->assertSame([$doc], array_map('intval', array_column(all('SELECT document_id FROM post_documents WHERE post_id = ?', [$post['id']]), 'document_id')));
        q('DELETE FROM posts WHERE id = ?', [$post['id']]);
        q('DELETE FROM documents WHERE id = ?', [$doc]);
    }

    public function testEditAndCancelOnlyWhileWaiting(): void
    {
        $admin = $this->loginAs('admin');
        $at = date('Y-m-d H:i:00', time() + 3600);
        $id = sched_add('mailing', $at, ['subject' => 'A', 'body' => 'B', 'audience' => 'owners', 'scope' => ''], 'A', (int) $admin['id']);
        $later = date('Y-m-d H:i:00', time() + 7200);
        $this->assertTrue(sched_update($id, $later, ['subject' => 'A2', 'body' => 'B2', 'audience' => 'owners', 'scope' => ''], 'A2'));
        $this->assertSame('A2', sched_get($id)['data']['subject']);
        $this->assertSame($later, sched_get($id)['run_at']);
        $this->assertSame((string) strtotime($later), (string) file_get_contents(sched_marker_file()), 'posunutý čas i v souboru pro plánovač');

        $this->assertTrue(sched_cancel($id));
        $this->assertSame('canceled', sched_get($id)['status']);
        $this->assertFalse(sched_cancel($id), 'zrušit podruhé nejde');
        $this->assertFalse(sched_update($id, $later, ['subject' => 'X'], 'X'), 'zrušenou nejde upravit');
        $this->assertSame(0, sched_run(strtotime($later) + 60));
        $this->assertSame([], $this->mails());
    }

    public function testCancelledPostDeletesUploadedFiles(): void
    {
        $admin = $this->loginAs('admin');
        $file = 'sched-test-' . bin2hex(random_bytes(4)) . '.pdf';
        @mkdir(UPLOAD_DIR, 0700, true);
        file_put_contents(UPLOAD_DIR . '/' . $file, '%PDF-1.4');
        $id = sched_add('post', date('Y-m-d H:i:00', time() + 3600), ['title' => 'T', 'body' => '', 'visibility' => 'public', 'pinned' => 0, 'documents' => [], 'uploads' => [[$file, 'rozpis.pdf', 8]]], 'T', (int) $admin['id']);
        $this->assertTrue(sched_cancel($id));
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $file);
    }

    public function testRunningItemIsNotTakenTwice(): void
    {
        $admin = $this->loginAs('admin');
        $at = date('Y-m-d H:i:00', time() + 600);
        $id = sched_add('mailing', $at, ['subject' => 'S', 'body' => 'T', 'audience' => 'owners', 'scope' => ''], 'S', (int) $admin['id']);
        q("UPDATE sched_items SET status = 'running' WHERE id = ?", [$id]);   // jiný běh ji právě odesílá
        $this->assertSame(0, sched_run(strtotime($at) + 60));
        $this->assertSame([], $this->mails());
    }

    public function testMissingSenderFailsVisibly(): void
    {
        $admin = $this->loginAs('admin');
        $from = setting('mail_from');
        q("UPDATE settings SET value = '' WHERE `key` = 'mail_from'");
        setting('__reset');
        try {
            $at = date('Y-m-d H:i:00', time() + 600);
            $id = sched_add('mailing', $at, ['subject' => 'S', 'body' => 'T', 'audience' => 'owners', 'scope' => ''], 'S', (int) $admin['id']);
            sched_run(strtotime($at));
            $this->assertSame('failed', sched_get($id)['status']);
            $this->assertStringContainsString('odesílatele', sched_get($id)['error']);
        } finally {
            q("UPDATE settings SET value = ? WHERE `key` = 'mail_from'", [$from]);
            setting('__reset');
        }
    }

    public function testCronRunsDueItemsAndSaysHowLate(): void
    {
        $this->assertContains('sched_cron', $GLOBALS['EXT_CRON']);
        $this->assertStringContainsString('nejpozději do ' . SCHED_CRON_MINUTES . ' minut po zvoleném čase', sched_delay_note());
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertStringContainsString("\$GLOBALS['EXT_CRON']", $index, 'cron spouští rozšíření');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_komunikace.php');
        $this->assertStringContainsString('sched_is_due()', $routes, 'návštěva webu odešle položky, kterým nastal čas');
        $this->assertSame('', sched_cron(), 'bez položek cron nic nedělá');
    }

    public function testFormsOfferScheduling(): void
    {
        $this->loginAs('admin');
        $schedWhat = 'mailing';
        $schedValue = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/komunikace/_schedule.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('type="datetime-local" name="run_at"', $html);
        $this->assertStringContainsString('value="schedule">Naplánovat odeslání', $html);
        $this->assertStringNotContainsString('step=', $html, 'krok odvozený od minima by v prohlížeči odmítl běžné časy');
        $post = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/post_form.php');
        $this->assertStringContainsString("\$schedWhat = 'post'", $post);
        $this->assertSame('planovani', plan_feature_for('/admin/naplanovano/5'));
        $this->assertSame('standard', PLAN_FEATURES['planovani'][0]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionCannotSchedule(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = 'free', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $this->loginAs('admin');
        $this->assertFalse(sched_on());
        $schedWhat = 'post';
        $schedValue = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/komunikace/_schedule.php';
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('name="run_at"', $html);
        $this->assertStringContainsString('edice Standard', $html);
    }
}
