<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nová aktualita se zaškrtávátkem „Rozeslat e-mailem obyvatelům“ (post_mail_out, app/ext/komunikace_lib.php):
 * stejná cesta jako hromadná zpráva, příjemci podle viditelnosti, kontroly odesílatele a limitu, u naplánované až při zveřejnění.
 */
final class PostMailTest extends TestCase
{
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        sched_ready();
        q('DELETE FROM sched_items');
    }
    protected function tearDown(): void
    {
        foreach ($this->posts as $id) {
            q('DELETE FROM posts WHERE id = ?', [$id]);
        }
        q('DELETE FROM sched_items');
        sched_marker_refresh();
        parent::tearDown();
    }
    private function post(string $vis): array
    {
        owners_only_ready();
        [$v, $own] = vis_store($vis);
        q('INSERT INTO posts (title, body, visibility, pinned, published_at, owners_only) VALUES (?,?,?,0,?,?)',
            ['Odstávka vody ' . bin2hex(random_bytes(3)), 'Ve středu nepoteče voda.', $v, date('Y-m-d'), $own]);
        $this->posts[] = $id = (int) db()->lastInsertId();
        return one('SELECT * FROM posts WHERE id = ?', [$id]);
    }

    public function testAudienceFollowsVisibility(): void
    {
        $this->assertSame('all', post_mail_audience($this->post('public')));
        $this->assertSame('all', post_mail_audience($this->post('residents')));
        $this->assertSame('owners', post_mail_audience($this->post('owners')), 'Jen vlastníci – nájemníkům nic');
    }

    public function testOwnersOnlyPostGoesOnlyToOwnersWithLinkAndRecord(): void
    {
        $admin = $this->loginAs('admin');
        $p = $this->post('owners');
        $out = post_mail_out((int) $p['id'], (int) $admin['id']);
        $this->assertNull($out['error']);
        $owners = array_column(rcpt_users('owners', ''), 'email');
        $this->assertGreaterThan(0, count($owners));
        $this->assertSame(count($owners), $out['sent']);
        $this->assertStringContainsString('(vlastníci)', $out['note']);
        $mine = array_values(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), $p['title'])));
        $this->assertEqualsCanonicalizing($owners, array_column($mine, 'to'));
        $body = quoted_printable_decode($mine[0]['body']);
        $this->assertStringContainsString('Ve středu nepoteče voda.', $body);
        $this->assertStringContainsString(absolute_url('/aktuality/' . $p['id']), $body);
        $this->assertStringContainsString('(Pro zobrazení se přihlaste.)', $body);
        $m = one('SELECT * FROM mailings WHERE subject = ?', [$p['title']]);
        $this->assertSame('owners', $m['audience'], 'zpráva je v historii E-mailů');
        $this->assertSame((int) $admin['id'], (int) $m['sent_by']);
    }

    public function testPublicPostGoesToAllResidentsAndUsesSameTextAsListLink(): void
    {
        $admin = $this->loginAs('admin');
        $p = $this->post('public');
        $out = post_mail_out((int) $p['id'], (int) $admin['id']);
        $this->assertSame(count(rcpt_users('all', '')), $out['sent']);
        [$subject, $body] = post_mail_text($p);
        $this->assertSame($p['title'], $subject);
        $this->assertStringNotContainsString('přihlaste', $body);
        // Odkaz „Poslat e-mailem“ v seznamu aktualit předvyplní stejný text.
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php');
        $this->assertStringContainsString("[\$m['subject'], \$m['body']] = post_mail_text(\$p);", $routes);
    }

    public function testMissingSenderOrLimitStopsMail(): void
    {
        $admin = $this->loginAs('admin');
        $p = $this->post('public');
        $from = setting('mail_from');
        q("UPDATE settings SET value = '' WHERE `key` = 'mail_from'");
        setting('__reset');
        try {
            $out = post_mail_out((int) $p['id'], (int) $admin['id']);
            $this->assertSame(0, $out['sent']);
            $this->assertStringContainsString('adresu odesílatele', (string) $out['error']);
        } finally {
            q("UPDATE settings SET value = ? WHERE `key` = 'mail_from'", [$from]);
            setting('__reset');
        }
        $this->assertSame(0, $this->countMailsFor($p['title']));
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/komunikace_lib.php');
        $this->assertStringContainsString("plan_limit_error('mails', count(rcpt_users(\$who, '')))", $lib, 'limit e-mailů edice');
    }

    public function testScheduledPostMailsOnlyAtPublication(): void
    {
        $admin = $this->loginAs('admin');
        $at = date('Y-m-d H:i:00', time() + 7200);
        $title = 'Výměna vodoměrů ' . bin2hex(random_bytes(3));
        sched_add('post', $at, ['title' => $title, 'body' => 'Technik přijde v úterý.', 'visibility' => 'owners', 'pinned' => 0, 'documents' => [], 'uploads' => [], 'mail' => 1], $title, (int) $admin['id']);
        $plain = 'Bez e-mailu ' . bin2hex(random_bytes(3));
        sched_add('post', $at, ['title' => $plain, 'body' => 'x', 'visibility' => 'public', 'pinned' => 0, 'documents' => [], 'uploads' => []], $plain, (int) $admin['id']);
        sched_run(time());
        $this->assertSame(0, $this->countMailsFor($title), 'do zveřejnění nic neodešlo');
        sched_run(strtotime($at));
        $this->posts[] = (int) val('SELECT id FROM posts WHERE title = ?', [$title]);
        $this->posts[] = (int) val('SELECT id FROM posts WHERE title = ?', [$plain]);
        $this->assertSame(count(rcpt_users('owners', '')), $this->countMailsFor($title));
        $this->assertSame(0, $this->countMailsFor($plain), 'bez zaškrtnutí se nerozesílá');
    }

    public function testFormOffersCheckboxOnlyForNewPost(): void
    {
        $root = dirname(__DIR__, 2);
        $view = (string) file_get_contents($root . '/app/views/admin/post_form.php');
        $this->assertMatchesRegularExpression('~<\?php if \(!\$post\[\'id\'\]\):.*?<input type="checkbox" name="mail".*?Rozeslat e-mailem obyvatelům</label>~s', $view);
        $routes = (string) file_get_contents($root . '/app/routes_admin.php');
        $this->assertStringContainsString("'mail' => !\$id && isset(\$_POST['mail']) ? 1 : 0", $routes);
        $this->assertStringContainsString("'uploads' => \$new, 'mail' => \$post['mail']]", $routes, 'naplánovaná aktualita si zaškrtnutí pamatuje');
        $this->assertStringContainsString("if (!empty(\$post['mail']) && \$post['published_at'] > date('Y-m-d')) {", $routes, 'budoucí datum: e-mail se nepošle a správce se to dozví');
        // Seznam aktualit dál nabízí „Poslat e-mailem“.
        $this->assertStringContainsString('Poslat e-mailem</a>', (string) file_get_contents($root . '/app/views/admin/posts.php'));
        $edit = (string) file_get_contents($root . '/app/views/ext/komunikace/sched_edit.php');
        $this->assertStringContainsString('name="mail"', $edit, 'u naplánované jde zaškrtnutí změnit');
    }

    private function countMailsFor(string $title): int
    {
        return count(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), $title)));
    }
}
