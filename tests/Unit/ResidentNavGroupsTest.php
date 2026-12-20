<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Menu přihlášeného obyvatele (12/2026): čtyři skupiny s „Můj byt“ první, dvě „Závady“ s rozlišeným názvem a vysvětlením,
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
        $this->assertSame(['/zavady' => 'Závady v domě', '/byt' => 'Závady v bytě'], $g['Hlášení a žádosti']);
        $this->assertSame(['Dům' => ['/aktuality' => 'Aktuality']], resident_nav_groups(['/aktuality' => 'Aktuality']), 'prázdné skupiny se nezobrazí');
        // Každá adresa jen v jedné skupině.
        $all = array_merge(...array_values(RESIDENT_NAV_GROUPS));
        $this->assertSame(count($all), count(array_unique($all)));
    }

    public function testFaultHintsSayWhereReportGoes(): void
    {
        $this->assertSame('společné prostory – řeší výbor', resident_nav_hint('/zavady', ['kind' => 'tenant']));
        $this->assertSame('uvnitř bytu – píšete vlastníkovi', resident_nav_hint('/byt', ['kind' => 'tenant']));
        $this->assertSame('uvnitř bytu – píšete nájemníkovi', resident_nav_hint('/byt', ['kind' => 'owner']));
        $this->assertSame('', resident_nav_hint('/aktuality', ['kind' => 'owner']));
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            foreach (['Hlášení a žádosti', 'Závady v domě', 'Závady v bytě', 'společné prostory – řeší výbor', 'uvnitř bytu – píšete vlastníkovi', 'uvnitř bytu – píšete nájemníkovi'] as $s) {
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
        $this->assertContains('Závady v domě', $menu['Hlášení a žádosti']);
        $this->assertSame(['Hlasování', 'Ankety', 'Shromáždění'], $menu['Hlasování']);
        $this->assertNotContains('Závady a požadavky', array_merge(...array_values($menu)), 'název závad je v menu jen v jedné podobě');
        $html = $this->layout('/platby');
        $this->assertMatchesRegularExpression('~<details class="is-active"><summary>Můj byt~', $html, 'skupina aktuální stránky je zvýrazněná');
        $this->assertStringContainsString('<small class="nav-hint">společné prostory – řeší výbor</small>', $html);
        $this->assertStringNotContainsString('Pro obyvatele', $html);
    }

    public function testTenantSeesFaultsInFlatWithHint(): void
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
            $this->assertSame(['Závady v domě', 'Závady v bytě'], array_slice($menu['Hlášení a žádosti'], 0, 2), 'obě závady vedle sebe');
            $this->assertStringContainsString('<small class="nav-hint">uvnitř bytu – píšete vlastníkovi</small>', $html);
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
        $this->assertStringContainsString('html:is([data-style="vecna"], [data-style="cedule"]) .site-header .site-nav .nav-more.nav-group > details > summary { color: var(--on-primary); }', $css, 'nadpis čitelný na barevné hlavičce');
    }
}
