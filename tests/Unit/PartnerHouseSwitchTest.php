<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Přepínač domů v horní liště administrace pro pracovníka správcovské firmy (12/2026): seznam domů firmy, vstup do druhého
 * domu stejnou cestou jako z portálu (partner_enter → partner_enter_link) a návrat na stejnou stránku.
 */
final class PartnerHouseSwitchTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
        $_SESSION = [];
        unset($GLOBALS['DEMO']);
        parent::tearDown();
    }

    private function uid(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function partner(int $active = 1): array
    {
        pq('INSERT INTO partners (name, email, active, created_at) VALUES (?,?,?,?)', ['Firma ' . $this->uid(), 'f' . $this->uid() . '@example.org', $active, date('Y-m-d H:i:s')]);
        return partner_row((int) platform_db()->lastInsertId());
    }

    private function worker(array $p, int $active = 1): array
    {
        pq('INSERT INTO partner_users (partner_id, name, email, active, created_at) VALUES (?,?,?,?,?)', [$p['id'], 'Petra Dvořáková', 'w' . $this->uid() . '@example.org', $active, date('Y-m-d H:i:s')]);
        return pq('SELECT * FROM partner_users WHERE id = ?', [(int) platform_db()->lastInsertId()])->fetch();
    }

    private function house(?array $p, string $status = 'active', array $over = []): array
    {
        $slug = 's-' . $this->uid();
        tenant_create($over + ['slug' => $slug, 'name' => 'SVJ ' . $slug, 'title' => $slug, 'address' => 'Ulice 1, Brno']);
        if ($p) {
            pq('UPDATE tenants SET partner_id = ?, partner_status = ? WHERE slug = ?', [$p['id'], $status, $slug]);
        }
        return tenant_row($slug);
    }

    public function testSwitchPathKeepsAdminPageWithoutIds(): void
    {
        $this->assertSame('/admin/zavady', partner_switch_path('/admin/zavady'));
        $this->assertSame('/admin', partner_switch_path('/admin'));
        $this->assertSame('/admin/zadosti', partner_switch_path('/admin/zadosti/12'), 'konkrétní žádost → seznam');
        $this->assertSame('/admin/shromazdeni', partner_switch_path('/admin/shromazdeni/5/hlasovani'));
        $this->assertSame('/admin/predplatne/kredit', partner_switch_path('/admin/predplatne/kredit'));
        foreach (['', '/', '/zavady', '/admin/', '//evil.example/admin', 'https://evil.example/admin', '/admin/../uzivatele', '/admin/zavady?f=vse', '/adminx', "/admin\n", '/admin/Zavady', '/admin/' . str_repeat('a', 130)] as $bad) {
            $this->assertSame('', partner_switch_path($bad), var_export($bad, true));
        }
    }

    public function testNextFromSwitcherParameter(): void
    {
        $_GET = ['z' => '/admin/platby'];
        $this->assertSame('/admin/platby', partner_next());
        $_GET = ['z' => '/admin/zadosti/7'];
        $this->assertSame('/admin/zadosti', partner_next());
        $_GET = ['z' => '//evil.example/x'];
        $this->assertSame('', partner_next());
        $_GET = ['z' => ['/admin/platby']];
        $this->assertSame('', partner_next());
        $_GET = ['z' => '/admin'];
        $this->assertSame('', partner_next(), 'Přehled je výchozí vstup');
    }

    public function testAfterLoginTargetIsOnlyHouseEntry(): void
    {
        $this->assertTrue(partner_after_login_ok('/domy/zahradni-12/vstoupit'));
        $this->assertTrue(partner_after_login_ok('/domy/zahradni-12/vstoupit?z=%2Fadmin%2Fzavady'));
        foreach (['', '/', '/prehled', '//evil.example/domy/x/vstoupit', '/domy/x/vstoupit?z=https://evil.example', '/domy/zahradni-12/vstoupit?z=%2Fadmin%0A', "/domy/zahradni-12/vstoupit\n", '/domy/zahradni-12/zrusit-zadost'] as $bad) {
            $this->assertFalse(partner_after_login_ok($bad), var_export($bad, true));
        }
    }

    public function testLandingOnSamePageOnlyIfHouseHasIt(): void
    {
        $routes = [['GET', '/admin', 'x'], ['GET', '/admin/zavady', 'x'], ['POST', '/admin/jen-post', 'x'], ['GET', '/admin/zadosti/(\d+)', 'x']];
        $this->assertSame('/admin/zavady', partner_landing('/admin/zavady', $routes));
        $this->assertSame('/admin/zavady?f=vse#z3', partner_landing('/admin/zavady?f=vse#z3', $routes));
        $this->assertSame('/admin/zadosti/4', partner_landing('/admin/zadosti/4', $routes));
        $this->assertSame('/admin', partner_landing('/admin/neexistuje', $routes), 'stránku dům nemá → Přehled');
        $this->assertSame('/admin', partner_landing('/admin/jen-post', $routes), 'jen formulář (POST) není stránka');
        $this->assertSame('/admin', partner_landing('//evil.example/admin', $routes));
        $this->assertSame('/admin', partner_landing('', $routes));
    }

    public function testLandingSkipsHiddenSection(): void
    {
        $key = array_key_first(array_filter(FEATURES, fn($f) => !empty($f[2])));
        $prefix = FEATURES[$key][2][0];
        $routes = [['GET', $prefix, 'x']];
        $this->assertSame($prefix, partner_landing($prefix, $routes));
        $was = setting('hidden_features');
        q('INSERT OR REPLACE INTO settings (`key`, value) VALUES (?,?)', ['hidden_features', $key]);
        setting('__reset');
        try {
            $this->assertFalse(feature_on($key));
            $this->assertSame('/admin', partner_landing($prefix, $routes), 'schovaná část webu → Přehled');
        } finally {
            q('INSERT OR REPLACE INTO settings (`key`, value) VALUES (?,?)', ['hidden_features', $was]);
            setting('__reset');
        }
    }

    public function testEnterRefusesForeignAndInactiveHouses(): void
    {
        $p = $this->partner();
        $pu = $this->worker($p);
        $other = $this->partner();
        $ok = $this->house($p);

        $foreign = $this->house($other);
        $this->assertSame(['error' => 'K tomuto domu nemáte přístup.'], partner_enter($pu, $p, $foreign, '/admin/zavady', false), 'dům jiné firmy');
        $none = $this->house(null);
        $this->assertSame(['error' => 'K tomuto domu nemáte přístup.'], partner_enter($pu, $p, $none, '', false), 'dům bez správce');
        foreach (['pending', 'revoked', ''] as $st) {
            $t = $this->house($p, $st);
            $this->assertSame(['error' => 'K tomuto domu nemáte přístup.'], partner_enter($pu, $p, $t, '/admin/zavady', false), 'správa ve stavu ' . var_export($st, true));
            $this->assertArrayNotHasKey('partner_login', tenant_settings($t['slug']), 'nevznikl vstupní odkaz');
            $this->assertArrayNotHasKey('partner_users', tenant_settings($t['slug']), 'nevznikl účet');
        }
        $this->assertArrayHasKey('error', partner_enter($pu, $p, null, '', false), 'neexistující dům');
        // Pracovník jiné firmy, vypnutý pracovník, vypnutá firma.
        $this->assertArrayHasKey('error', partner_enter($this->worker($other), $p, $ok, '', false));
        $this->assertArrayHasKey('error', partner_enter($this->worker($p, 0), $p, $ok, '', false));
        $off = $this->partner(0);
        $this->assertArrayHasKey('error', partner_enter($this->worker($off), $off, $this->house($off), '', false));
        $this->assertArrayNotHasKey('partner_login', tenant_settings($ok['slug']));

        // Vlastní dům s aktivní správou: jednorázový odkaz s návratem na stejnou stránku.
        $r = partner_enter($pu, $p, $ok, '/admin/platby', false);
        $this->assertStringStartsWith(tenant_url($ok, '/spravce-vstup/'), $r['location']);
        $login = json_decode(tenant_settings($ok['slug'])['partner_login'], true);
        $this->assertSame(['/admin/platby', (int) $pu['id']], [$login['next'], $login['pu']]);
        $this->assertGreaterThan(time(), $login['expires']);
        $this->assertLessThanOrEqual(time() + 120, $login['expires']);
    }

    public function testDemoEnterOnlyDemoHousesOfTheFirm(): void
    {
        $p = $this->partner();
        $pu = $this->worker($p);
        $demo = $this->house($p, 'active', ['demo' => 2]);
        $this->assertSame(['location' => tenant_url($demo, '/demo-vstup?k=' . rawurlencode('/admin/zavady'))], partner_enter($pu, $p, $demo, '/admin/zavady', true));
        $this->assertSame(['location' => tenant_url($demo, '/demo-vstup')], partner_enter($pu, $p, $demo, '', true));
        $this->assertArrayHasKey('error', partner_enter($pu, $p, $this->house($p), '/admin', true), 'skutečný dům z ukázky ne');
        $this->assertArrayHasKey('error', partner_enter($pu, $p, $this->house($this->partner(), 'active', ['demo' => 2]), '/admin', true), 'ukázkový dům jiné firmy ne');
        $this->assertArrayHasKey('error', partner_enter($pu, $p, $this->house($p, 'pending', ['demo' => 2]), '/admin', true));
    }

    public function testSwitchMenuOnlyForPartnerWorkerOfThisHouse(): void
    {
        $before = tenant_row(TENANT);
        $p = $this->partner();
        $pu = $this->worker($p);
        $b = $this->house($p, 'active', ['name' => 'SVJ Řečkovice 1']);
        $c = $this->house($p, 'active', ['name' => 'SVJ Rybná 2']);
        $this->house($p, 'pending', ['name' => 'SVJ Čeká 3']);
        $this->house($this->partner(), 'active', ['name' => 'SVJ Cizí 4']);
        $prevMap = setting('partner_users');
        $maxUser = (int) val('SELECT MAX(id) FROM users');
        try {
            pq("UPDATE tenants SET partner_id = ?, partner_status = 'active' WHERE slug = ?", [$p['id'], TENANT]);
            // Výbor (běžný správce domu) přepínač nevidí.
            $this->loginAs('admin');
            $this->assertNull(partner_switch_menu('/admin/zavady'));

            // Pracovník firmy po vstupu z portálu.
            $this->assertArrayHasKey('location', partner_enter($pu, $p, tenant_row(TENANT), '', false));
            setting('__reset');
            $uid = (int) json_decode(setting('partner_users'), true)[strtolower($pu['email'])];
            $u = one('SELECT * FROM users WHERE id = ?', [$uid]);
            $_SESSION = ['uid' => $uid, 'pv' => pw_fingerprint($u['password_hash']), 'partner' => 'Petra Dvořáková (' . $p['name'] . ')', 'partner_pu' => (int) $pu['id']];
            user(true);
            $m = partner_switch_menu('/admin/zadosti/12');
            $this->assertNotNull($m);
            $this->assertSame(TENANT, $m['current']);
            $names = array_column($m['houses'], 'name');
            $this->assertContains('SVJ Řečkovice 1', $names);
            $this->assertContains('SVJ Rybná 2', $names);
            $this->assertNotContains('SVJ Čeká 3', $names, 'dům s neschválenou správou v seznamu není');
            $this->assertNotContains('SVJ Cizí 4', $names, 'cizí dům v seznamu není');
            $this->assertLessThan(array_search('SVJ Řečkovice 1', $names, true), array_search('SVJ Rybná 2', $names, true), 'české řazení: Ry před Ře');
            $byslug = array_column($m['houses'], null, 'slug');
            $this->assertSame(platform_url('/partner/domy/' . $b['slug'] . '/vstoupit?z=' . rawurlencode('/admin/zadosti')), $byslug[$b['slug']]['href'], 'přes portál, na seznam žádostí');
            $this->assertTrue($byslug[TENANT]['current']);
            $this->assertFalse($byslug[$c['slug']]['current']);
            $this->assertSame(platform_url('/partner/'), $m['portal']);
            $this->assertStringEndsWith('/vstoupit', partner_switch_menu('/admin')['houses'][0]['href'], 'z Přehledu bez parametru');

            // Bez pracovníka v relaci, s vypnutým pracovníkem, nebo když dům firmě nepatří: žádný přepínač.
            pq('UPDATE partner_users SET active = 0 WHERE id = ?', [$pu['id']]);
            $this->assertNull(partner_switch_menu('/admin'), 'vypnutý pracovník');
            pq('UPDATE partner_users SET active = 1 WHERE id = ?', [$pu['id']]);
            pq("UPDATE tenants SET partner_status = 'revoked' WHERE slug = ?", [TENANT]);
            $this->assertNull(partner_switch_menu('/admin'), 'správa domu ukončena');
            pq("UPDATE tenants SET partner_status = 'active' WHERE slug = ?", [TENANT]);
            unset($_SESSION['partner_pu']);
            user(true);
            $this->assertNull(partner_switch_menu('/admin'));
        } finally {
            pq('UPDATE tenants SET partner_id = ?, partner_status = ? WHERE slug = ?', [$before['partner_id'], $before['partner_status'], TENANT]);
            q('INSERT OR REPLACE INTO settings (`key`, value) VALUES (?,?)', ['partner_users', $prevMap]);
            q('DELETE FROM users WHERE id > ?', [$maxUser]);   // účet pracovníka v testovacím domě nesmí ovlivnit jiné testy (správci, e-maily)
            setting('__reset');
        }
    }

    public function testLayoutAndRoutesUseSwitcher(): void
    {
        $root = dirname(__DIR__, 2);
        $layout = (string) file_get_contents($root . '/app/views/layout.php');
        $this->assertStringContainsString('partner_switch_menu($path)', $layout);
        $this->assertStringContainsString('data-filter-list="#house-switch-list"', $layout, 'hledání u víc než 8 domů');
        $this->assertStringContainsString('count($houseSwitch[\'houses\']) > 8', $layout);
        $portal = (string) file_get_contents($root . '/app/partner_portal.php');
        $this->assertStringContainsString('partner_enter($pu, $partner,', $portal, 'portál vstupuje do domu přes partner_enter');
        $billing = (string) file_get_contents($root . '/app/routes_billing.php');
        $this->assertStringContainsString("partner_landing((string) (\$d['next'] ?? '')", $billing);
    }
}
