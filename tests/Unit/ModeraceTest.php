<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nahlášení nevhodného obsahu, zablokování člověka a pravidla psaní (app/ext/moderace_lib.php). */
final class ModeraceTest extends TestCase
{
    /** @var int[] */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        moder_ready();
        $route = static fn(...$x) => null;
        foreach (['chat_can_write' => 'routes_chat', 'gdpr_export' => 'routes_gdpr'] as $fn => $file) {
            function_exists($fn) || require dirname(__DIR__, 2) . "/app/$file.php";
        }
    }
    protected function tearDown(): void
    {
        q("DELETE FROM forum_posts WHERE body LIKE 'MODTEST%'");
        foreach ($this->ids as $id) {
            q('DELETE FROM messages WHERE from_id = ? OR to_id = ?', [$id, $id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q('DELETE FROM user_blocks');
        q('DELETE FROM content_reports');
        q('DELETE FROM content_rules');
        parent::tearDown();
    }
    private function person(string $name, string $role = 'resident', string $position = ''): array
    {
        $tpl = one("SELECT * FROM users WHERE role <> 'admin' LIMIT 1");
        q('INSERT INTO users (name, email, password_hash, role, kind, active, position) VALUES (?,?,?,?,?,1,?)',
            [$name, 'mod' . bin2hex(random_bytes(4)) . '@example.cz', 'x', $role === 'admin' ? 'admin' : $tpl['role'], $tpl['kind'], $position]);
        $this->ids[] = $id = (int) db()->lastInsertId();
        return one('SELECT * FROM users WHERE id = ?', [$id]);
    }
    private function message(array $from, array $to, string $body): void
    {
        q('INSERT INTO messages (from_id, to_id, body, created_at) VALUES (?,?,?,?)', [$from['id'], $to['id'], $body, date('Y-m-d H:i:s')]);
    }
    private function forumPost(array $author, string $body, ?int $parent = null): array
    {
        q('INSERT INTO forum_posts (parent_id, title, body, author_id) VALUES (?,?,?,?)', [$parent, $parent ? '' : 'Téma', $body, $author['id']]);
        return one('SELECT * FROM forum_posts WHERE id = ?', [(int) db()->lastInsertId()]);
    }

    /** Upozornění, že hlášení uvidí i nahlášený, jen u správce webu: kontrolní komise hlášení nečte. */
    public function testReportPageWarnsOnlyAboutPeopleWhoReadReports(): void
    {
        $this->loginAs('resident');
        $view = function (array $other): string {
            [$post, $back, $error, $messages, $canBlock] = [['body' => 'x'], '/diskuze/1', null, [], false];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/moderace/nahlasit.php';
            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('hlášení tedy může číst i on', $view($this->person('Správce', 'admin')));
        $this->assertStringNotContainsString('hlášení tedy může číst i on', $view($this->person('Komise', 'kontrola', 'člen kontrolní komise')));
    }

    public function testBlockStopsMessagesBothWaysAndCanBeUndone(): void
    {
        [$a, $b] = [$this->person('Alena'), $this->person('Bořek')];
        $this->message($a, $b, 'ahoj');
        $this->assertTrue(chat_can_write($b, $a));
        $this->assertTrue(moder_block($a, $b));
        $this->assertTrue(moder_block($a, $b), 'podruhé se nic nerozbije');
        $this->assertFalse(chat_can_write($a, $b));
        $this->assertFalse(chat_can_write($b, $a), 'ani když mu dřív psala');
        $this->assertSame([(int) $b['id']], moder_blocked_ids($a));
        $this->assertSame([], moder_blocked_ids($b));
        moder_unblock((int) $b['id'], (int) $a['id']);
        $this->assertFalse(chat_can_write($b, $a), 'zablokovaný si blok sám nezruší');
        moder_unblock((int) $a['id'], (int) $b['id']);
        $this->assertTrue(chat_can_write($b, $a));
    }
    public function testCommitteeCannotBeBlockedAndCannotBlock(): void
    {
        $a = $this->person('Alena');
        $admin = $this->person('Správce', 'admin');
        $member = $this->person('Členka', 'resident', 'clen_vyboru');
        $this->assertFalse(moder_block($a, $admin));
        $this->assertFalse(moder_block($a, $member));
        $this->assertFalse(moder_block($member, $a));
        $this->assertFalse(moder_block($a, $a));
        // Zablokovaný se stal členem výboru: blok přestane platit.
        $b = $this->person('Bořek');
        moder_block($a, $b);
        q('UPDATE users SET position = ? WHERE id = ?', ['clen_vyboru', $b['id']]);
        $b = one('SELECT * FROM users WHERE id = ?', [$b['id']]);
        $this->assertSame([], moder_blocked_ids($a));
        $this->assertTrue(chat_can_write($b, $a));
    }
    public function testReportStoresTextAndTellsAdminsWithoutContent(): void
    {
        [$a, $b] = [$this->person('Alena'), $this->person('Bořek')];
        $p = $this->forumPost($b, 'MODTEST urážlivý text');
        $this->assertSame('Vyberte prosím, co je špatně.', moder_report($a, $b, $p, 'nesmysl', ''));
        $this->assertNull(moder_report($a, $b, $p, 'urazka', 'poznámka'));
        $this->assertNull(moder_report($a, $b, $p, 'urazka', 'poznámka'));
        $this->assertSame(1, moder_open_count(), 'dvojklik nezaloží druhé hlášení');
        $mails = array_values(array_filter(array_map(fn($m) => ['subject' => mb_decode_mimeheader($m['subject']), 'body' => quoted_printable_decode($m['body'])], $this->mails()),
            fn($m) => str_contains($m['subject'], 'Nahlášený obsah')));
        $this->assertCount((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"), $mails);
        $this->assertStringContainsString('/admin/nahlaseni', $mails[0]['body']);
        foreach (['MODTEST', 'Alena', 'Bořek'] as $secret) {
            $this->assertStringNotContainsString($secret, $mails[0]['body']);
        }
        q('DELETE FROM forum_posts WHERE id = ?', [$p['id']]);
        $r = moder_list(true)[0];
        $this->assertStringContainsString('MODTEST urážlivý text', $r['excerpt'], 'text zůstane, i když ho autor smaže');
        $this->assertNull($r['post_id']);
        $this->assertSame([(int) $p['id']], moder_reported_posts((int) $a['id']));
    }
    public function testMessageReportAttachesOnlyLastMessagesFromThatPerson(): void
    {
        [$a, $b, $c] = [$this->person('Alena'), $this->person('Bořek'), $this->person('Cyril')];
        $this->assertNotNull(moder_report($a, $b, null, 'hrozba', ''), 'bez zprávy není co nahlásit');
        foreach (range(1, MODER_MESSAGES + 2) as $i) {
            $this->message($b, $a, "zpráva číslo $i.");
        }
        $this->message($a, $b, 'moje odpověď');
        $this->message($c, $a, 'od Cyrila');
        $this->assertNull(moder_report($a, $b, null, 'hrozba', ''));
        $text = moder_list(true)[0]['excerpt'];
        $this->assertStringNotContainsString('číslo 2.', $text);
        $this->assertStringContainsString('číslo 3.', $text);
        $this->assertStringContainsString('číslo ' . (MODER_MESSAGES + 2) . '.', $text);
        $this->assertStringNotContainsString('moje odpověď', $text);
        $this->assertStringNotContainsString('Cyrila', $text);
    }
    public function testReportsPerHourAreLimited(): void
    {
        [$a, $b] = [$this->person('Alena'), $this->person('Bořek')];
        for ($i = 0; $i < MODER_PER_HOUR; $i++) {
            q('INSERT INTO content_reports (kind, ref_id, reporter_id, note, excerpt, created_at) VALUES (?,?,?,?,?,?)', ['prispevek', 900000 + $i, $a['id'], '', '', date('Y-m-d H:i:s')]);
        }
        $this->assertStringContainsString('hodně hlášení', (string) moder_report($a, $b, $this->forumPost($b, 'MODTEST'), 'jine', ''));
    }
    public function testResolveDeletesPostAndClosesAllItsReports(): void
    {
        [$a, $b, $c] = [$this->person('Alena'), $this->person('Bořek'), $this->person('Cyril')];
        $p = $this->forumPost($b, 'MODTEST');
        moder_report($a, $b, $p, 'urazka', '');
        moder_report($c, $b, $p, 'jine', '');
        $this->message($b, $a, 'x');
        moder_report($a, $b, null, 'hrozba', '');
        [$first, , $msg] = moder_list(true);
        $this->assertTrue(moder_any());
        $this->assertFalse(moder_resolve((int) $msg['id'], 'smazano', 1), 'soukromé zprávy výbor nemaže');
        $this->assertTrue(moder_resolve((int) $first['id'], 'smazano', 1));
        $this->assertFalse(moder_resolve((int) $first['id'], 'smazano', 1));
        $this->assertNull(one('SELECT id FROM forum_posts WHERE id = ?', [$p['id']]));
        $this->assertSame(1, moder_open_count());
        $this->assertTrue(moder_resolve((int) $msg['id'], 'ponechano', 1));
        $this->assertCount(3, moder_list(false));
    }
    public function testOldResolvedReportsAreDeleted(): void
    {
        $old = date('Y-m-d H:i:s', time() - (MODER_KEEP_DAYS + 1) * 86400);
        foreach ([$old, date('Y-m-d H:i:s'), ''] as $resolved) {
            q('INSERT INTO content_reports (kind, note, excerpt, created_at, resolved_at) VALUES (?,?,?,?,?)', ['zpravy', '', '', $old, $resolved]);
        }
        moder_daily();
        $this->assertSame(2, (int) val('SELECT COUNT(*) FROM content_reports'));
        $this->assertContains('moder_daily', $GLOBALS['EXT_DAILY']);
    }
    public function testRulesAreConfirmedOnceAndRudeWordsRefused(): void
    {
        $id = (int) $this->person('Alena')['id'];
        $this->assertStringContainsString('name="pravidla"', moder_rules_field($id));
        $this->assertStringContainsString('slušně', (string) moder_check($id, 'Dobrý den', []));
        $this->assertStringContainsString('hrubé slovo', (string) moder_check($id, 'Ty zmrde!', ['pravidla' => '1']));
        $this->assertFalse(moder_rules_ok($id), 'odmítnutý text souhlas neuloží');
        $this->assertNull(moder_check($id, 'Dobrý den', ['pravidla' => '1']));
        $this->assertNull(moder_check($id, 'Dobrý den', []));
        $this->assertSame('', moder_rules_field($id));
    }
    public function testRudeWordsDoNotCatchOrdinaryWords(): void
    {
        foreach (['Kurva drát', 'to je PÍČOVINA', 'ty kokote', 'kurvítko', 'zjebaný výtah'] as $t) {
            $this->assertNotSame('', moder_rude_word($t), $t);
        }
        foreach (['Pan Kokot z třetího patra', 'kurz vaření', 'zakázka na čerpadlo', 'opičák na zahradě', 'diskurz', 'černoch', 'negramotný'] as $t) {
            $this->assertSame('', moder_rude_word($t), $t);
        }
    }
    public function testDeletedAccountLeavesNoBlocksAndAnonymousReports(): void
    {
        [$a, $b] = [$this->person('Alena'), $this->person('Bořek')];
        moder_block($a, $b);
        moder_report($a, $b, $this->forumPost($b, 'MODTEST 1'), 'urazka', '');
        moder_report($b, $a, $this->forumPost($a, 'MODTEST 2'), 'urazka', '');
        $this->assertCount(1, gdpr_export((int) $a['id'])['zablokovaní lidé']);
        $this->assertCount(1, gdpr_export((int) $a['id'])['moje hlášení nevhodného obsahu']);
        account_links_delete((int) $a['id']);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM user_blocks'));
        $rows = all('SELECT * FROM content_reports');
        $this->assertCount(1, $rows);
        $this->assertSame([0, (int) $b['id']], [(int) $rows[0]['reporter_id'], (int) $rows[0]['reported_id']]);
    }
    public function testBlockedPostsAreCollapsed(): void
    {
        $GLOBALS['PATH'] = '/diskuze';
        $a = $this->loginAs('resident');
        $b = $this->person('Bořek');
        $p = $this->forumPost($b, 'MODTEST neobvyklýpojem');
        $view = function (array $blocked) use ($p): string {
            $thread = $p + ['author_name' => 'Bořek', 'author_units' => '', 'author_role' => 'user'];
            $threads = [$thread + ['replies' => 0]];
            $replies = $reported = [];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/thread.php';
            require dirname(__DIR__, 2) . '/app/views/forum.php';
            return (string) ob_get_clean();
        };
        $open = $view([]);
        $this->assertStringNotContainsString('moder-hidden', $open);
        $this->assertStringContainsString('/nahlasit/prispevek/' . $p['id'], $open);
        $hidden = $view([(int) $b['id']]);
        $this->assertStringContainsString('<details class="moder-hidden">', $hidden);
        $this->assertStringContainsString('Téma od člověka, kterého jste zablokovali', $hidden);
        $this->assertStringContainsString('<h1>Skryté téma</h1>', $hidden);
    }
    public function testMenuShowsPageOnlyWhenSomethingWasReported(): void
    {
        [, , $shown] = $GLOBALS['EXT_ADMIN_NAV']['/admin/nahlaseni'];
        $this->assertFalse($shown());
        [$a, $b] = [$this->person('Alena'), $this->person('Bořek')];
        moder_report($a, $b, $this->forumPost($b, 'MODTEST'), 'urazka', '');
        $this->assertTrue($shown());
        $admin = $this->loginAs('admin');
        $html = function (): string {
            [$open, $done] = [moder_list(true), []];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/moderace/admin.php';
            return (string) ob_get_clean();
        };
        $this->message($b, $a, 'SOUKROMÝ TEXT');
        moder_report($a, $b, null, 'hrozba', '');
        $this->assertStringContainsString('SOUKROMÝ TEXT', $html());
        $_SESSION['support'] = ['by' => 'x'];
        $this->assertStringNotContainsString('SOUKROMÝ TEXT', $html(), 'podpora služby soukromé zprávy nečte');
        unset($_SESSION['support']);
        $this->assertContains('/admin/nahlaseni', array_column(ap_src_web(date('Y-m-d')), 'href'));
    }
}
