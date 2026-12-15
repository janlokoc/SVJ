<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Viditelnost „Jen vlastníci“ u aktualit a dokumentů (12/2026): nájemník obsah nevidí, neotevře,
 * nedostane k němu upozornění do telefonu ani ho nemá v týdenním souhrnu. Vlastník a správce ano.
 */
final class VlastniciViditelnostTest extends TestCase
{
    private static function signIn(int $id): void
    {
        $u = one('SELECT * FROM users WHERE id = ?', [$id]);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    public function testStoreAndKey(): void
    {
        $this->assertArrayHasKey('owners', VISIBILITY);
        $this->assertSame(['residents', 1], vis_store('owners'));
        $this->assertSame(['residents', 0], vis_store('residents'));
        $this->assertSame(['public', 0], vis_store('cokoli'));
        $this->assertSame('owners', vis_key(['visibility' => 'residents', 'owners_only' => 1]));
        $this->assertSame('owners', vis_key(['visibility' => 'owners']), 'rozpracovaný formulář drží klíč');
        $this->assertSame('residents', vis_key(['visibility' => 'residents', 'owners_only' => 0]));
        $this->assertSame('public', vis_key(['visibility' => 'public']));
        $this->assertFalse(viewer_is_tenant(['role' => 'admin', 'kind' => 'tenant']), 'správce vidí vše');
        $this->assertTrue(viewer_is_tenant(['role' => 'resident', 'kind' => 'tenant']));
        $this->assertFalse(viewer_is_tenant(['role' => 'resident', 'kind' => 'owner']));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTenantDoesNotSeeOwnersOnlyContent(): void
    {
        owners_only_ready();
        $tag = bin2hex(random_bytes(3));
        q("INSERT INTO posts (title, body, visibility, owners_only, pinned, published_at) VALUES (?, '', 'residents', 1, 0, ?)", ['Vlastnici ' . $tag, date('Y-m-d')]);
        $post = (int) db()->lastInsertId();
        q("INSERT INTO posts (title, body, visibility, owners_only, pinned, published_at) VALUES (?, '', 'residents', 0, 0, ?)", ['Vsichni ' . $tag, date('Y-m-d')]);
        q("INSERT INTO documents (title, category, visibility, owners_only, original_name, doc_date) VALUES (?, 'oznameni', 'residents', 1, 'x.pdf', ?)", ['Dok vlastnici ' . $tag, date('Y-m-d')]);
        $doc = one('SELECT * FROM documents WHERE id = ?', [(int) db()->lastInsertId()]);

        $tenant = (int) val("SELECT id FROM users WHERE kind = 'tenant' AND role <> 'admin' AND active = 1 LIMIT 1");
        $owner = (int) val("SELECT id FROM users WHERE kind = 'owner' AND role <> 'admin' AND active = 1 LIMIT 1");
        $admin = (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 LIMIT 1");
        $this->assertGreaterThan(0, $tenant);
        $this->assertGreaterThan(0, $owner);

        $titles = fn() => array_column(all('SELECT title FROM posts WHERE ' . vis_sql() . ' AND title LIKE ?', ['%' . $tag]), 'title');
        $docs = fn() => array_column(all('SELECT title FROM documents WHERE ' . doc_scope_sql() . ' AND title LIKE ?', ['%' . $tag]), 'title');

        self::signIn($tenant);
        $this->assertSame(['Vsichni ' . $tag], $titles());
        $this->assertSame([], $docs());
        $this->assertFalse(can_open_document($doc));
        $digest = digest_for(user(), date('Y-m-d', time() - 86400));
        $this->assertNotContains('Vlastnici ' . $tag, array_column($digest['posts'], 'title'));
        $this->assertNotContains('Dok vlastnici ' . $tag, array_column($digest['docs'], 'title'));

        self::signIn($owner);
        $this->assertEqualsCanonicalizing(['Vlastnici ' . $tag, 'Vsichni ' . $tag], $titles());
        $this->assertSame(['Dok vlastnici ' . $tag], $docs());
        $this->assertTrue(can_open_document($doc));
        $this->assertContains('Vlastnici ' . $tag, array_column(digest_for(user(), date('Y-m-d', time() - 86400))['posts'], 'title'));

        // Upozornění do telefonu: u „Jen vlastníci“ bez nájemníků.
        $this->assertSame([$owner], vis_recipient_ids([$tenant, $owner], 'owners'));
        $this->assertEqualsCanonicalizing([$tenant, $owner, $admin], vis_recipient_ids([$tenant, $owner, $admin], 'residents'));
        $this->assertContains($admin, vis_recipient_ids([$admin], 'owners'));

        q('DELETE FROM posts WHERE title LIKE ?', ['%' . $tag]);
        q('DELETE FROM documents WHERE title LIKE ?', ['%' . $tag]);
        $this->assertGreaterThan(0, $post);
    }

    public function testFormsOfferOwnersOnly(): void
    {
        $vis = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/_vis.php');
        $this->assertStringContainsString('Jen vlastníci: nájemníci obsah na webu neuvidí', $vis);
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php');
        $this->assertStringContainsString("vis_recipient_ids(array_diff(push_all_user_ids(), [(int) \$admin['id']]), \$post['visibility'])", $routes);
        $this->assertStringContainsString('vis_recipient_ids(', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/planovani_lib.php'));
    }
}
