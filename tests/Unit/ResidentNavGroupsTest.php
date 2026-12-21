<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Menu přihlášeného obyvatele (12/2026): čtyři skupiny s „Můj byt“ první, jedna položka „Nahlásit závadu“ (závady v domě i v bytě),
 * nepřihlášený návštěvník má menu beze změny. Na telefonu jsou skupiny nadpisy, na počítači rozbalovací nabídky.
 */
final class ResidentNavGroupsTest extends TestCase
{
    private function layout(string $path = '/'): string
    {
        $GLOBALS['PATH'] = $path;
        $content = '<h1>Test</h1>';
        $title = 'Test';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/layout.php';
        return (string) ob_get_clean();
    }

    /** Skupiny a položky menu z HTML: [skupina => [název položky, …]]; samostatné odkazy pod klíčem '-'. */
    private function menu(string $html): array
    {
        preg_match('~<nav class="site-nav" id="hlavni-menu".*?</ul>\s*<div class="nav-user">~s', $html, $m);
        $this->assertNotEmpty($m, 'menu obyvatele je v rámu');
        $out = [];
        preg_match_all('~<li(?: class="nav-more nav-group")?>(?:<details[^>]*><summary>([^<]+).*?</summary>\s*<ul>(.*?)</ul>|<a [^>]*>([^<]+))~s', $m[0], $li, PREG_SET_ORDER);
        foreach ($li as $x) {
            if (($x[3] ?? '') !== '') {
                $out['-'][] = trim($x[3]);
                continue;
            }
            preg_match_all('~<a [^>]*>(?:<span class="nav-label">)?([^<]+)~', $x[2], $a);
            $out[trim($x[1])] = array_map('trim', $a[1]);
        }
        return $out;
    }

    public function testGroupsOrderAndFallback(): void
    {
        $g = resident_nav_groups(['/' => 'Úvod', '/aktuality' => 'Aktuality', '/hlasovani' => 'Hlasování', '/platby' => 'Platby a zálohy', '/muj-byt' => 'Můj byt',
            '/zavady' => 'Závady a požadavky', '/byt' => 'Závady v bytě', '/novy-modul' => 'Nový modul']);
        $this->assertSame(['Můj byt', 'Dům', 'Hlášení a žádosti', 'Hlasování'], array_keys($g), 'Můj byt první');
        $this->assertSame(['/muj-byt' => 'Můj byt', '/platby' => 'Platby a zálohy'], $g['Můj byt'], 'Můj byt nahoře ve skupině');
        $this->assertSame(['/aktuality' => 'Aktuality', '/novy-modul' => 'Nový modul'], $g['Dům'], 'neznámá položka spadne do Dům, Úvod ve skupině není');
        $this->assertSame(['/zavady' => 'Nahlásit závadu', '/byt' => 'Závady v bytě'], $g['Hlášení a žádosti'], '/byt jen když má dům závady pro výbor vypnuté');
        $this->assertSame(['Dům' => ['/aktuality' => 'Aktuality']], resident_nav_groups(['/aktuality' => 'Aktuality']), 'prázdné skupiny se nezobrazí');
        // Každá adresa jen v jedné skupině.
        $all = array_merge(...array_values(RESIDENT_NAV_GROUPS));
        $this->assertSame(count($all), count(array_unique($all)));
    }

    public function testFaultHintsSayWhereReportGoes(): void
    {
        $this->assertSame('', resident_nav_hint('/zavady', ['kind' => 'tenant']), 'jedna položka závad – vysvětlení netřeba');
        $this->assertSame('uvnitř bytu – píšete vlastníkovi', resident_nav_hint('/byt', ['kind' => 'tenant']));
        $this->assertSame('uvnitř bytu – píšete nájemníkovi', resident_nav_hint('/byt', ['kind' => 'owner']));
        $this->assertSame('', resident_nav_hint('/aktuality', ['kind' => 'owner']));
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            foreach (['Hlášení a žádosti', 'Nahlásit závadu', 'Závady v bytě', 'uvnitř bytu – píšete vlastníkovi', 'uvnitř bytu – píšete nájemníkovi'] as $s) {
                $this->assertNotSame($s, t($s, $lang), "$lang: $s");
            }
        }
    }

    public function testVisitorMenuUnchanged(): void
    {
        $html = $this->layout();
        $this->assertSame(['-' => ['Úvod', 'Aktuality', 'Dokumenty', 'Kontakty']], $this->menu($html));
        $this->assertStringNotContainsString('nav-group', $html);
    }

    public function testOwnerMenu(): void
    {
        $u = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.role <> 'admin' AND u.kind = 'owner' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
        $menu = $this->menu($this->layout('/platby'));
        $this->assertSame(['-', 'Můj byt', 'Dům', 'Hlášení a žádosti', 'Hlasování'], array_keys($menu));
        $this->assertSame(['Úvod'], $menu['-']);
        $this->assertSame('Můj byt', $menu['Můj byt'][0], 'Můj byt je první položka');
        foreach (['Aktuality', 'Termíny', 'Dokumenty', 'Kontakty'] as $item) {
            $this->assertContains($item, $menu['Dům']);
        }
        $this->assertContains('Nahlásit závadu', $menu['Hlášení a žádosti']);
        $this->assertSame(['Hlasování', 'Ankety', 'Shromáždění'], $menu['Hlasování']);
        $this->assertNotContains('Závady a požadavky', array_merge(...array_values($menu)), 'název závad je v menu jen v jedné podobě');
        $html = $this->layout('/platby');
        $this->assertMatchesRegularExpression('~<details class="is-active"><summary>Můj byt~', $html, 'skupina aktuální stránky je zvýrazněná');
        $this->assertStringNotContainsString('<small class="nav-hint">', $html, 'u závad už žádné vysvětlení');
        $this->assertStringNotContainsString('Pro obyvatele', $html);
    }

    public function testTenantHasOneFaultItem(): void
    {
        $u = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.role <> 'admin' AND u.kind = 'tenant' AND u.active = 1 ORDER BY u.id LIMIT 1");
        if (!$u) {
            $this->markTestSkipped('ukázkový dům nemá nájemníka');
        }
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
        $html = $this->layout();
        $menu = $this->menu($html);
        if (function_exists('unitcase_enabled') && unitcase_enabled()) {
            $this->assertSame('Nahlásit závadu', $menu['Hlášení a žádosti'][0]);
            $this->assertNotContains('Závady v bytě', $menu['Hlášení a žádosti'], 'závada v bytě se hlásí na stránce Závady');
            // Dům má závady pro výbor vypnuté: Závady v bytě zůstanou jako samostatná položka s vysvětlením.
            $hidden = (string) setting('hidden_features');
            q("DELETE FROM settings WHERE `key` = 'hidden_features'");
            q("INSERT INTO settings (`key`, value) VALUES ('hidden_features', ?)", [trim($hidden . ',zavady', ',')]);
            setting('__reset');
            try {
                $off = $this->layout();
                $offMenu = $this->menu($off);
                $this->assertNotContains('Nahlásit závadu', array_merge(...array_values($offMenu)));
                $this->assertContains('Závady v bytě', array_merge(...array_values($offMenu)));
                $this->assertStringContainsString('<small class="nav-hint">uvnitř bytu – píšete vlastníkovi</small>', $off);
            } finally {
                q("DELETE FROM settings WHERE `key` = 'hidden_features'");
                if ($hidden !== '') {
                    q("INSERT INTO settings (`key`, value) VALUES ('hidden_features', ?)", [$hidden]);
                }
                setting('__reset');
            }
        }
        $this->assertNotContains('Moje vyúčtování', $menu['Můj byt'], 'vyúčtování jen vlastníkovi');
    }

    public function testPhoneAndKeyboardBehaviour(): void
    {
        $root = dirname(__DIR__, 2);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("const groups = nav.querySelectorAll('.nav-group details');", $js);
        $this->assertStringContainsString("if (e.key !== 'Escape' || narrow.matches) return;", $js, 'Escape zavře nabídku na počítači');
        $this->assertStringContainsString("if (e.key !== 'Escape' || !nav.classList.contains('is-open')) return;", $js, 'Escape zavře menu v telefonu');
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('html .site-header .site-nav .nav-more.nav-group > details > summary::after { display: none; }', $css, 'v telefonu nadpis skupiny bez šipky');
        // Nový vzhled (12/2026): hlavička domu je klidná světlá lišta ve všech barevných variantách – barevné hlavičky šablon zanikly.
        $this->assertStringNotContainsString('.site-header .site-nav .nav-more.nav-group > details > summary { color: var(--on-primary); }', $css);
        $dum = (string) file_get_contents($root . '/assets/ds-dum.css');
        $this->assertStringContainsString('body:not(.in-admin) .site-nav li a[aria-current], body:not(.in-admin) .nav-more details.is-active > summary { background: var(--soft); color: var(--primary);', $dum, 'aktivní položka i skupina světlá, ne plná barva');
    }
}
