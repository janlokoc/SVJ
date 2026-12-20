<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Drobnosti 12/2026 (web ovladatelný bez nápovědy): jednotné „Weby domů“ v konzoli, Platby a faktury s doklady,
 * menu webu služby (Jak začít zvlášť od právních článků), krátký zástupný text hledání SVJ, lámání názvu domu
 * v tabulkách a barva odkazu Hledat v barevné hlavičce (šablony Věcná a Cedule) i v menu telefonu.
 */
final class KonzoleNazvySluzbaTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    private function file(string $f): string
    {
        return (string) file_get_contents($this->root . '/' . $f);
    }

    /** Pohledy konzole provozovatele (menu, nadpisy, drobečky, tlačítka, záhlaví tabulek). */
    private const CONSOLE_VIEWS = ['app/views/platform/dashboard.php', 'app/views/platform/overview.php', 'app/views/platform/layout.php',
        'app/views/platform/tenant_form.php', 'app/views/platform/payments.php', 'app/views/platform/log.php', 'app/views/platform/usage.php',
        'app/views/platform/settings.php', 'app/views/platform/interest.php', 'app/views/platform/partner.php', 'app/views/platform/sales.php',
        'app/views/ext/credit/console.php', 'app/views/ext/rejstriky/console.php', 'app/console_nav_lib.php', 'app/platform_console.php'];

    public function testConsoleNamesHouseWebsitesOneWay(): void
    {
        $this->assertSame(['/', 'Weby domů', ['/svj'], '', ''], CONSOLE_AREAS['zakaznici'][2][0], 'položka menu');
        foreach (self::CONSOLE_VIEWS as $f) {
            $src = $this->file($f);
            foreach (['Weby SVJ', '<th>Společenství</th>', 'data-label="Společenství"', 'Nové společenství', 'Smazat společenství', '← Společenství',
                '<h2>Domy</h2>', "'title' => 'Společenství'", 'správa všech společenství'] as $old) {
                $this->assertStringNotContainsString($old, $src, $f . ': ' . $old);
            }
        }
        $dash = $this->file('app/views/platform/dashboard.php');
        $this->assertStringContainsString('<h1>Weby domů</h1>', $dash);
        $this->assertStringContainsString('>+ Nový web domu</a>', $dash);
        $this->assertStringContainsString('← Weby domů</a>', $this->file('app/views/platform/tenant_form.php'), 'drobeček detailu');
        $this->assertStringContainsString('<h2>Smazat web domu</h2>', $this->file('app/views/platform/tenant_form.php'));
        $console = $this->file('app/platform_console.php');
        $this->assertStringContainsString("render('platform/dashboard', ['title' => 'Weby domů'", $console);
        $this->assertStringContainsString("render('platform/tenant_form', ['title' => 'Nový web domu'", $console);
        $this->assertStringContainsString('Zákazníci → Weby domů', $this->file('app/operator_todo_data.php'), 'úkol provozovatele odkazuje na nový název');
        // Adresy zůstávají.
        $this->assertSame('zakaznici /', console_current('/svj/dum')[0] . ' ' . console_current('/svj/dum')[1][0]);
    }

    /** „Platby a faktury“: faktury (zálohová, daňová, opravný doklad) jsou u každé platby – stránka to teď říká. */
    public function testPaymentsPageShowsInvoices(): void
    {
        $this->assertSame(['/platby', 'Platby a faktury', [], 'claimed', ''], CONSOLE_AREAS['obchod'][2][1]);
        $v = $this->file('app/views/platform/payments.php');
        $this->assertStringContainsString('<h1>Platby a faktury</h1>', $v);
        $this->assertStringContainsString('<th>Doklad</th>', $v);
        $this->assertStringContainsString('data-label="Doklad"', $v);
        $this->assertStringContainsString("url('/platby/' . \$p['id'] . '/doklad')", $v, 'odkaz na fakturu');
        $this->assertStringContainsString("url('/platby/' . \$p['id'] . '/opravny-doklad')", $v);
        $this->assertStringContainsString("render('platform/payments', ['title' => 'Platby a faktury'", $this->file('app/platform_console.php'));
    }

    /** Web služby: „Jak začít“ je samostatná položka, právní články pod „Zákon a povinnosti“. */
    public function testServiceMenuSeparatesStartFromLaw(): void
    {
        $GLOBALS['PATH'] = '/pruvodce';
        $title = 'Průvodce pro výbory';
        $content = '<p>x</p>';
        ob_start();
        require $this->root . '/app/views/platform/site_layout.php';
        $html = (string) ob_get_clean();
        unset($GLOBALS['PATH']);
        preg_match('~<nav class="site-nav".*?</ul>\s*<div class="nav-user">~s', $html, $m);
        $nav = $m[0] ?? '';
        $this->assertNotSame('', $nav);
        $this->assertMatchesRegularExpression('~<ul>\s*<li class="nav-more">.*?</details></li>\s*<li><a [^>]*>Ceník</a></li>\s*<li><a href="[^"]*/jak-zacit">Jak začít</a></li>~s', $nav, 'Jak začít hned za Ceníkem, mimo rozbalovací nabídku');
        $this->assertStringNotContainsString('<summary>Průvodce</summary>', $nav);
        preg_match('~<summary>Zákon a povinnosti</summary>\s*<ul>(.*?)</ul>~s', $nav, $law);
        $this->assertNotEmpty($law, 'nabídka Zákon a povinnosti');
        $this->assertStringContainsString('/pruvodce" aria-current="page">Průvodce pro výbory</a>', $law[1]);
        $this->assertStringContainsString('/povinnosti-vyboru">Povinnosti a lhůty výboru</a>', $law[1]);
        $this->assertStringNotContainsString('jak-zacit', $law[1], 'Jak začít není mezi právními články');
        $this->assertStringContainsString('<details class="is-active"><summary>Zákon a povinnosti</summary>', $nav);
        // Adresy, mapa webu a SEO zůstávají.
        $this->assertArrayHasKey('/jak-zacit', PLATFORM_SEO_PAGES);
        $this->assertArrayHasKey('/pruvodce', PLATFORM_SEO_PAGES);
        $this->assertArrayHasKey('/povinnosti-vyboru', PLATFORM_SEO_PAGES);
        $this->assertContains('jak-zacit', PLATFORM_PATHS);
        $this->assertContains('pruvodce', PLATFORM_PATHS);
        // Na užším počítači se menu i tlačítka vejdou do řádku.
        $css = $this->file('assets/style.css');
        $this->assertStringContainsString('[data-site="sluzba"] .site-header .nav-user .btn { white-space: nowrap; }', $css);
        $this->assertStringContainsString('[data-site="sluzba"] .site-header .brand-text small { display: none; }', $css);
    }

    /** Hledání SVJ v registraci: popisek nad polem říká, co zadat; zástupný text je krátký, aby se na telefonu neořízl. */
    public function testSignupSearchPlaceholderIsShort(): void
    {
        $ares = $this->file('app/views/platform/_ares.php');
        $this->assertStringContainsString("(\$aresMain ? 'např. Zahradní Brno' : 'IČO, nebo ulice a obec, např. Zahradní Brno')", $ares);
        $this->assertStringContainsString("'IČO, nebo ulice a obec Vašeho SVJ'", $ares, 'popisek nad polem nese celé vysvětlení');
        $landing = $this->file('app/views/platform/landing.php');
        $this->assertStringContainsString('placeholder="např. Zahradní Brno"', $landing);
        $this->assertStringContainsString('zadejte IČO, nebo ulici a obec</label>', $landing);
    }

    /** Název domu v tabulkách se láme jen mezi slovy (dřív „SVJ Lipov|á 8“ v Přehledu správy partnera). */
    public function testHouseNameWrapsBetweenWords(): void
    {
        $css = $this->file('assets/style.css');
        $this->assertStringContainsString('.table td[data-label="Dům"] { overflow-wrap: break-word; }', $css);
        $this->assertStringContainsString('.dash-houses td[data-label="Dům"] { min-width: 8.5rem; }', $css);
        $this->assertStringContainsString('.table td[data-label="Var. symbol"] { overflow-wrap: normal; white-space: nowrap; }', $css);
        $this->assertStringContainsString('<td data-label="Dům"><strong>', $this->file('app/views/partner/overview.php'));
        // Pravidlo s break-word musí být za obecným .table td { overflow-wrap: anywhere }.
        $this->assertGreaterThan(strpos($css, '.table td { padding'), strpos($css, '.table td[data-label="Dům"] { overflow-wrap: break-word; }'));
    }

    /** Odkaz Hledat v barevné hlavičce (Věcná, Cedule) má barvu hlavičky na počítači i v rozbaleném menu telefonu. */
    public function testSearchLinkReadableInColoredHeaderOnPhone(): void
    {
        $css = $this->file('assets/style.css');
        $this->assertStringContainsString("\nhtml:is([data-style=\"vecna\"], [data-style=\"cedule\"]) .site-header .search-link { color: var(--on-primary); }", $css);
        $this->assertStringNotContainsString('@media (min-width: 1101px) { html:is([data-style="vecna"], [data-style="cedule"]) .site-header .search-link', $css,
            'dřív jen na počítači – na telefonu byl odkaz tmavý na zelené');
    }
}
