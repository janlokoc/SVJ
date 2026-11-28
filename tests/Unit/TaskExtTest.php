<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Úkoly – rozšíření (app/ext/ukoly_lib.php): řešitel jako účet, podúkoly, poznámky, přílohy, filtr moje / po termínu,
 * připomínky e-mailem před termínem a v den termínu, úkol ze závady / z bodu schůze výboru / z usnesení shromáždění.
 */
final class TaskExtTest extends TestCase
{
    private array $userIds = [];
    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();
        task_ready();
        cm_ready();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        foreach ($this->userIds as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        foreach ($this->cleanup as [$sql, $args]) {
            q($sql, $args);
        }
        parent::tearDown();
    }

    private function clean(): void
    {
        foreach (['task_meta', 'task_items', 'task_notes', 'task_files', 'cm_meetings', 'cm_items', 'cm_attendance', 'cm_votes'] as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM tasks WHERE title LIKE 'TEST %'");
    }

    private function person(string $name, string $role = 'admin', string $position = '', int $active = 1): int
    {
        q("INSERT INTO users (email, name, password_hash, role, kind, position, active) VALUES (?, ?, 'x', ?, 'owner', ?, ?)",
            ['ukol-' . bin2hex(random_bytes(4)) . '@example.cz', $name, $role, $position, $active]);
        return $this->userIds[] = (int) db()->lastInsertId();
    }

    private function task(array $over = [], array $links = []): int
    {
        return task_save($over + ['title' => 'TEST Úkol', 'note' => '', 'due_date' => '', 'source' => '', 'assignee_id' => 0, 'remind_days' => 3, 'done' => 0], 0, $links);
    }

    private function decodedMails(): array
    {
        return array_map(fn($m) => ['to' => $m['to'], 'subject' => mb_decode_mimeheader($m['subject']), 'body' => str_replace("\r\n", "\n", quoted_printable_decode($m['body']))], $this->mails());
    }

    public function testSaveKeepsLegacyAssigneeTextAndMeta(): void
    {
        $u = $this->person('Jana Řešitelová');
        $id = $this->task(['assignee_id' => $u, 'due_date' => '2026-12-20', 'remind_days' => 5]);
        $t = task_get($id);
        $this->assertSame('Jana Řešitelová', $t['assignee'], 'jméno se zapíše i do původního sloupce (záloha, starší přehledy)');
        $this->assertSame($u, (int) $t['assignee_id']);
        $this->assertSame(5, (int) $t['remind_days']);
        $this->assertNull(task_get(999999));
    }

    public function testValidation(): void
    {
        $resident = $this->person('Obyvatel Bez Funkce', 'resident');
        $member = $this->person('Člen Výboru', 'resident', 'clen_vyboru');
        [, $e] = task_validate(['title' => '', 'due_date' => '2026-02-31']);
        $this->assertCount(2, $e);
        [, $e] = task_validate(['title' => 'X', 'assignee_id' => (string) $resident]);
        $this->assertSame(['Řešitele vyberte ze seznamu.'], $e, 'obyvatel bez funkce úkol nedostane');
        [$d, $e] = task_validate(['title' => ' X ', 'assignee_id' => (string) $member, 'remind_days' => '999']);
        $this->assertSame([], $e, 'člen výboru bez role správce ano');
        $this->assertSame(60, $d['remind_days']);
        $this->assertSame('X', $d['title']);
        $this->assertContains($member, array_map('intval', array_column(task_people(), 'id')));
        $this->assertNotContains($resident, array_map('intval', array_column(task_people(), 'id')));
    }

    public function testChecklistNotesAndFiles(): void
    {
        $id = $this->task();
        $other = $this->task(['title' => 'TEST Jiný']);
        $a = task_item_add($id, 'Poptat tři nabídky');
        $b = task_item_add($id, 'Vybrat dodavatele');
        $this->assertSame(0, task_item_add($id, '  '));
        $this->assertTrue(task_item_toggle($id, $a, true));
        $this->assertFalse(task_item_toggle($other, $b, true), 'podúkol jiného úkolu nejde změnit');
        $this->assertSame([1, 0], array_map(fn($i) => (int) $i['done'], task_items($id)));
        task_item_delete($other, $a);
        $this->assertCount(2, task_items($id), 'mazání přes cizí úkol nic nesmaže');
        task_item_delete($id, $a);
        $this->assertCount(1, task_items($id));

        $this->assertGreaterThan(0, task_note_add($id, 'Volal jsem zámečníkovi.', ['id' => 7, 'name' => 'Petr Správce']));
        $this->assertSame(0, task_note_add($id, ''));
        $n = task_notes($id)[0];
        $this->assertSame('Petr Správce', $n['user_name']);
        $this->assertSame(date('Y-m-d'), substr($n['at'], 0, 10));

        $fname = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $fname, '%PDF-1.4');
        $fid = task_file_add($id, [$fname, 'nabidka.pdf', 8], 7);
        $this->assertSame('nabidka.pdf', task_files($id)[0]['original_name']);
        task_file_delete($other, $fid);
        $this->assertFileExists(UPLOAD_DIR . '/' . $fname, 'přílohu nejde smazat přes cizí úkol');
        task_file_delete($id, $fid);
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $fname);
        $this->assertSame([], task_files($id));

        [$rows] = task_list('vse', 0);
        $row = array_values(array_filter($rows, fn($r) => (int) $r['id'] === $id))[0];
        $this->assertSame([1, 0, 1], [(int) $row['items_total'], (int) $row['items_done'], (int) $row['notes']]);

        task_item_add($id, 'Zbyde po smazání?');
        task_delete($id);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM task_items WHERE task_id = ?', [$id]));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM task_notes WHERE task_id = ?', [$id]));
        $this->assertNull(task_get($id));
    }

    public function testFiltersMineOverdueAll(): void
    {
        $me = $this->person('Já Správce');
        $other = $this->person('Jiný Správce');
        $mine = $this->task(['title' => 'TEST Můj', 'assignee_id' => $me, 'due_date' => date('Y-m-d', strtotime('+3 days'))]);
        $late = $this->task(['title' => 'TEST Po termínu', 'assignee_id' => $other, 'due_date' => date('Y-m-d', strtotime('-1 day'))]);
        $done = $this->task(['title' => 'TEST Hotový', 'assignee_id' => $me, 'due_date' => date('Y-m-d', strtotime('-9 days')), 'done' => 1]);
        $ids = fn(string $f) => array_values(array_intersect([$mine, $late, $done], array_map('intval', array_column(task_list($f, $me)[0], 'id'))));
        $this->assertSame([$mine], $ids('moje'));
        $this->assertSame([$late], $ids('po-terminu'), 'hotový úkol není po termínu');
        $this->assertEqualsCanonicalizing([$mine, $late], $ids('otevrene'));
        $this->assertEqualsCanonicalizing([$mine, $late, $done], $ids('vse'));
        $this->assertEqualsCanonicalizing([$mine, $late], $ids('nesmysl'), 'neznámý filtr = otevřené');
        [, $counts] = task_list('vse', $me);
        $this->assertSame(['otevrene', 'moje', 'po-terminu', 'vse'], array_keys($counts));
        $this->assertSame(1, $counts['moje']);
    }

    public function testRemindersBeforeAndOnDueDateOnce(): void
    {
        $u = $this->person('Jana Řešitelová');
        $email = (string) val('SELECT email FROM users WHERE id = ?', [$u]);
        $id = $this->task(['title' => 'TEST Revize hromosvodu', 'assignee_id' => $u, 'due_date' => '2026-12-10', 'remind_days' => 3, 'source' => 'Schůze výboru 1. 12. 2026']);
        $this->task(['title' => 'TEST Bez řešitele', 'due_date' => '2026-12-10']);
        $this->task(['title' => 'TEST Hotový', 'assignee_id' => $u, 'due_date' => '2026-12-10', 'done' => 1]);
        $mine = fn() => array_values(array_filter($this->decodedMails(), fn($m) => $m['to'] === $email));

        $this->assertSame(0, task_daily('2026-12-06'), '4 dny předem ještě ne');
        task_daily('2026-12-07');
        $this->assertCount(1, $mine());
        $this->assertStringContainsString('Blíží se termín úkolu: TEST Revize hromosvodu', $mine()[0]['subject']);
        $this->assertStringContainsString('má termín 10. 12. 2026', $mine()[0]['body']);
        $this->assertStringContainsString('Z čeho vzešel: Schůze výboru 1. 12. 2026', $mine()[0]['body']);
        $this->assertStringContainsString('/admin/ukoly/' . $id, $mine()[0]['body']);
        task_daily('2026-12-08');
        $this->assertCount(1, $mine(), 'připomínka předem jen jednou');
        task_daily('2026-12-10');
        $this->assertCount(2, $mine());
        $this->assertStringContainsString('Termín úkolu: TEST Revize hromosvodu', $mine()[1]['subject']);
        $this->assertStringContainsString('je dnes (10. 12. 2026)', $mine()[1]['body']);
        task_daily('2026-12-11');
        $this->assertCount(2, $mine(), 'v den termínu jen jednou');

        // Nový termín: připomínky se pošlou znovu.
        task_save(['title' => 'TEST Revize hromosvodu', 'note' => '', 'due_date' => '2026-12-20', 'source' => '', 'assignee_id' => $u, 'remind_days' => 0, 'done' => 0], $id);
        $this->assertSame(0, task_daily('2026-12-18'), 'remind_days 0 = jen v den termínu');
        task_daily('2026-12-21');
        $this->assertCount(3, $mine(), 'nikdo web v den termínu neotevřel – odejde při první další návštěvě');
        $this->assertStringContainsString('je 20. 12. 2026', $mine()[2]['body']);
    }

    public function testRemindersSkipInactiveAssignee(): void
    {
        $u = $this->person('Bývalý Člen', 'admin', '', 0);
        $this->task(['title' => 'TEST Neaktivní', 'due_date' => '2026-12-10']);
        task_meta_set((int) val("SELECT id FROM tasks WHERE title = 'TEST Neaktivní'"), ['assignee_id' => $u]);
        $this->assertSame(0, task_daily('2026-12-10'));
        $this->assertContains('task_daily', $GLOBALS['EXT_DAILY'], 'připomínky běží v denních úlohách');
    }

    public function testPrefillFromTicketCommitteeItemAndMotion(): void
    {
        ticket_ready();
        q("INSERT INTO tickets (subject, location, body, status) VALUES ('Kape kohoutek', 'Sklep B', 'Ve sklepě kape voda.', 'new')");
        $ticket = (int) db()->lastInsertId();
        $this->cleanup[] = ['DELETE FROM tickets WHERE id = ?', [$ticket]];
        [$fill, $links] = task_prefill('zavada', $ticket);
        $this->assertSame('Kape kohoutek', $fill['title']);
        $this->assertSame('Závada: Kape kohoutek (Sklep B)', $fill['source']);
        $this->assertSame(['ticket_id' => $ticket], $links);
        $id = task_save(task_validate($fill + ['title' => 'TEST'])[0], 0, $links);
        q("UPDATE tasks SET title = 'TEST z závady' WHERE id = ?", [$id]);
        $this->assertSame($ticket, (int) task_get($id)['ticket_id']);
        $this->assertSame('Závada: Kape kohoutek', task_links(task_get($id))[0][0]);

        $m = cm_create(['meet_date' => '2026-12-01']);
        $item = cm_item_add($m, 'Úklid', '', 'Výbor objedná úklidovou firmu.');
        [$fill, $links] = task_prefill('bod', $item);
        $this->assertSame('Výbor objedná úklidovou firmu.', $fill['title'], 'z usnesení bodu');
        $this->assertSame('Schůze výboru 1. 12. 2026: Úklid', $fill['source']);
        $this->assertSame(['cm_item_id' => $item], $links);

        q("INSERT INTO events (title, event_date) VALUES ('Shromáždění 2026', '2026-05-20')");
        $ev = (int) db()->lastInsertId();
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?, 'Schvaluje se výměna oken', 'half', 1, 'closed', '')", [$ev]);
        $motion = (int) db()->lastInsertId();
        $this->cleanup[] = ['DELETE FROM meeting_motions WHERE id = ?', [$motion]];
        $this->cleanup[] = ['DELETE FROM events WHERE id = ?', [$ev]];
        [$fill, $links] = task_prefill('usneseni', $motion);
        $this->assertSame('Schvaluje se výměna oken', $fill['title']);
        $this->assertSame('Usnesení shromáždění 20. 5. 2026 (Shromáždění 2026)', $fill['source']);
        $this->assertSame(['motion_id' => $motion], $links);
        $tid = $this->task([], $links);
        $this->assertStringContainsString('/prezence-na-miste#m' . $motion, task_links(task_get($tid))[0][1]);

        $this->assertNull(task_prefill('zavada', 999999));
        $this->assertNull(task_prefill('nesmysl', 1));
    }

    public function testProposeToNextCommitteeMeeting(): void
    {
        $id = $this->task(['title' => 'TEST Navrhnout']);
        task_propose($id, true);
        $this->assertSame(1, (int) task_meta($id)['proposed']);
        $this->assertCount(1, task_proposals());
        task_propose($id, false);
        $this->assertSame([], task_proposals());
    }

    public function testTaskPagesReplaceGenericCrudAndHaveLinks(): void
    {
        $root = dirname(__DIR__, 2);
        $extra = (string) file_get_contents($root . '/app/routes_extra.php');
        $this->assertStringContainsString("\$slug === 'ukoly' && function_exists('task_ready')", $extra, 'obecná evidence úkoly nepřebírá');
        $src = (string) file_get_contents($root . '/app/ext/routes_ukoly.php');
        $this->assertSame(substr_count($src, '$route('), substr_count($src, 'require_admin();') + 3, 'každá adresa (i sdílená obsluha formuláře) ověřuje správce');
        $this->assertStringContainsString('/admin/ukoly/novy?zavada=', (string) file_get_contents($root . '/app/views/admin/tickets.php'));
        $this->assertStringContainsString('/admin/ukoly/novy?usneseni=', (string) file_get_contents($root . '/app/views/admin/presence.php'));
        foreach (glob($root . '/app/views/ext/ukoly/*.php') as $f) {
            $s = (string) file_get_contents($f);
            $this->assertSame(substr_count($s, '<form method="post"'), substr_count($s, 'csrf_field()'), basename($f));
        }
    }

    public function testDetailViewReadOnlyForAuditCommittee(): void
    {
        $id = $this->task(['title' => 'TEST <Detail>']);
        task_item_add($id, 'Krok jedna');
        task_note_add($id, 'Poznámka', ['id' => 1, 'name' => 'Správce']);
        $render = function (bool $ro) use ($id): string {
            $task = task_get($id);
            $errors = [];
            $people = task_people();
            $links = [];
            $from = [];
            $items = task_items($id);
            $notes = task_notes($id);
            $files = [];
            $next = null;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/ukoly/detail.php';
            return (string) ob_get_clean();
        };
        $admin = $render(false);
        $this->assertStringContainsString('TEST &lt;Detail&gt;', $admin);
        $this->assertStringContainsString('Navrhnout do programu příští schůze výboru', $admin);
        $this->assertStringContainsString('name="do" value="item-toggle"', $admin);
        $this->assertStringContainsString('aria-pressed="false"', $admin);
        $this->assertStringContainsString('name="do" value="note-add"', $admin);
        $this->assertStringContainsString('name="files[]"', $admin);
        $ro = $render(true);
        $this->assertStringNotContainsString('name="do"', $ro, 'kontrolní komise nemá akce');
        $this->assertStringNotContainsString('<button class="btn btn-big"', $ro);
        $this->assertStringContainsString('Krok jedna', $ro);
        $this->assertStringContainsString('jen pro čtení', $ro);
    }
}
