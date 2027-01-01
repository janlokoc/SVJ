<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Úvodní stránka služby (12/2026): náhled webu domu podle IČO, jedno hlavní tlačítko, tři ujištění, cena na byt
 * a vlastní stránka Povinnosti a lhůty výboru. ARES se nevolá – odpovědi dává $GLOBALS['ARES_FAKE'].
 */
final class UvodNahledTest extends TestCase
{
    private const ICO = '27074358';   // platný kontrolní součet

    protected function tearDown(): void
    {
        unset($GLOBALS['ARES_FAKE']);
    }

    private function fake(array $basic, ?array $vr = null): void
    {
        $GLOBALS['ARES_FAKE'] = function (string $path) use ($basic, $vr): ?array {
            return str_contains($path, '-vr/') ? $vr : $basic;
        };
    }

    private function svj(array $over = []): array
    {
        return $over + ['ico' => self::ICO, 'obchodniJmeno' => 'Společenství vlastníků jednotek domu Zkušební 99, Brno', 'pravniForma' => ARES_SVJ_FORM,
            'sidlo' => ['textovaAdresa' => 'Zkušební 99, 60200 Brno']];
    }

    public function testPreviewShowsHouseAndCommitteeWithoutCreatingAnything(): void
    {
        $this->assertNotNull(ares_ico(self::ICO));
        $before = (int) pq('SELECT COUNT(*) FROM tenants')->fetchColumn();
        $this->fake($this->svj(), ['zaznamy' => [['primarniZaznam' => true, 'statutarniOrgany' => [['nazevOrganu' => 'Výbor', 'clenoveOrganu' => [
            ['fyzickaOsoba' => ['jmeno' => 'JANA', 'prijmeni' => 'ZKUŠEBNÍ', 'datumNarozeni' => '1970-01-01'], 'clenstvi' => ['funkce' => ['nazev' => 'předseda výboru']]],
            ['fyzickaOsoba' => ['jmeno' => 'PETR', 'prijmeni' => 'VZOROVÝ'], 'clenstvi' => ['funkce' => ['nazev' => 'člen výboru']], 'datumVymazu' => '2020-01-01'],
        ]]]]]]);
        $p = landing_preview(' 270 743 58 ');
        $this->assertTrue($p['ok']);
        $this->assertSame('SVJ Zkušební 99, Brno', $p['name']);
        $this->assertSame('Zkušební 99, 60200 Brno', $p['address']);
        $this->assertSame([['name' => 'Jana Zkušební', 'function' => 'předseda výboru']], $p['officers'], 'jen současní členové, jen jméno a funkce');
        $this->assertStringNotContainsString('1970', json_encode($p), 'datum narození se nepředává');
        $this->assertStringContainsString('zkusebni-99-brno', $p['web']);
        $this->assertStringEndsWith('/registrace?ico=' . self::ICO, $p['go']);
        $this->assertSame($before, (int) pq('SELECT COUNT(*) FROM tenants')->fetchColumn(), 'náhled nic nezakládá');
    }

    public function testPreviewRefusesWhatIsNotAnSvj(): void
    {
        $this->assertFalse(landing_preview('123')['ok']);
        $this->fake($this->svj(['pravniForma' => '112']));
        $this->assertStringContainsString('není společenství vlastníků', landing_preview(self::ICO)['error']);
        $this->fake($this->svj(['datumZaniku' => '2020-01-01']));
        $this->assertStringContainsString('zaniklo', landing_preview(self::ICO)['error']);
        $GLOBALS['ARES_FAKE'] = fn() => null;
        $this->assertFalse(landing_preview(self::ICO)['ok'], 'nedostupný ARES je chyba, ne prázdný náhled');
        $this->assertNull(landing_preview_signup(self::ICO));
    }

    public function testSignupFromPreviewPrefillsTheHouse(): void
    {
        $this->fake($this->svj(), null);
        $s = landing_preview_signup(self::ICO);
        $this->assertSame(self::ICO, $s['ico']);
        $this->assertSame('SVJ Zkušební 99, Brno', $s['name']);
        $this->assertNotSame('', $s['slug']);
        $site = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_site.php');
        $this->assertStringContainsString("\$PATH === '/registrace/nahled' && \$METHOD === 'GET'", $site);
        $this->assertStringContainsString("signup_stat('nahled')", $site, 'počítá se náhled');
        $this->assertStringContainsString("'nahled:registrace'", $site, 'i pokračování do registrace');
        $block = substr($site, strpos($site, "'/registrace/nahled'"), 900);
        $this->assertStringContainsString('ares_rate_ok()', $block, 'veřejný dotaz má omezení počtu');
        $this->assertStringContainsString("landing_preview_signup(", $site);
    }

    public function testPricePerUnitComesFromEditionPrice(): void
    {
        $this->assertSame('', landing_price_per_unit('free'));
        $expected = number_format(edition_price('standard') / 12 / LANDING_SAMPLE_UNITS, 2, ',', "\u{a0}") . "\u{a0}Kč";
        $this->assertSame($expected, landing_price_per_unit('standard'));
    }

    public function testLandingHasOneMainButtonPreviewAndAssurances(): void
    {
        $root = dirname(__DIR__, 2);
        $src = (string) file_get_contents($root . '/app/views/platform/landing.php');
        $this->assertStringContainsString("require __DIR__ . '/_house_preview.php'", $src);
        $preview = (string) file_get_contents($root . '/app/views/platform/_house_preview.php');
        // Nejdřív ukázka, „Připravíme web za Vás“ až v registraci (rozhodnutí provozovatele 12/2026).
        $this->assertStringNotContainsString('Připravte nám tento web', $src);
        $this->assertStringNotContainsString('>Připravíme web za Vás</a>', $src);
        $this->assertStringContainsString('data-try-demo', $preview);
        // Od 12/2026 je hlavní akcí založení webu (hledání domu je první krok registrace), ukázka je vedlejší odkaz.
        $this->assertStringContainsString('data-try-signup', $preview);
        // Ukázka jedním klepnutím: druhé tlačítko hned pod hledáním domu, na úvodu jen jednou (rozhodnutí provozovatele 24. 12. 2026).
        $this->assertSame(1, substr_count($src, '?jako=vybor" rel="nofollow">Vyzkoušet bez registrace</a>'));
        $this->assertGreaterThan(strpos($src, 'data-hero-form'), strpos($src, 'Vyzkoušet bez registrace'));
        $this->assertLessThan(strpos($src, "require __DIR__ . '/_kolaz.php'"), strpos($src, 'Vyzkoušet bez registrace'), 'ukázka je ještě nad koláží funkcí');
        $this->assertStringNotContainsString('Prohlédnout ukázku webu', $src);
        $index = (string) file_get_contents($root . '/index.php');
        $entry = substr($index, (int) strpos($index, "=== '/vstup')"), 1500);
        $this->assertStringContainsString("=== 'vybor' && !support_mode()", $entry);
        $this->assertStringContainsString("if (\$GLOBALS['DEMO'] && \$METHOD === 'GET' && \$PATH === '/vstup')", $index, 'vstup bez hesla jen v ukázkovém domě');
        $this->assertStringContainsString('Raději ho připravte za mě', (string) file_get_contents($root . '/app/views/platform/signup.php'));
        $this->assertStringContainsString("data-try=\"<?= url('/registrace/nahled') ?>\"", $src);
        // Ujištění jsou od 12/2026 (nový vzhled) pod formulářem v černém závěru stránky.
        $assure = substr($src, (int) strpos($src, '<ul class="uv-assure">'));
        $this->assertSame(4, substr_count(substr($assure, 0, (int) strpos($assure, '</ul>')), '<li>'));
        $this->assertStringContainsString("landing_price_per_unit('standard')", $src);
        $this->assertStringNotContainsString("_duties.php", $src, 'lhůty a případ mají vlastní stránku');
        $js = (string) file_get_contents($root . '/assets/app.js');
        $try = substr($js, strpos($js, "querySelectorAll('[data-try]')"), 5600);
        // Náhled nesmí zmizet po návratu z ukázky (hlášení provozovatele 12/2026): prohlížeč si dům pamatuje jeden den.
        $this->assertStringContainsString("localStorage.setItem(KEY", $try);
        $this->assertStringContainsString("addEventListener('pageshow'", $try, 'i při návratu tlačítkem Zpět');
        $this->assertStringContainsString('origin !== location.origin', $try, 'zapamatovaný odkaz smí vést jen na tento web');
        $this->assertStringNotContainsString('innerHTML', $try, 'údaje z rejstříku se vkládají jen jako text');
        $this->assertStringContainsString('.uv-assure', (string) file_get_contents($root . '/assets/ds-sluzba.css'));
        $this->assertStringNotContainsString('.lpx-assure', (string) file_get_contents($root . '/assets/style.css'), 'starý styl ujištění je po úklidu pryč');
    }

    public function testDutiesHaveTheirOwnPage(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertContains('povinnosti-vyboru', PLATFORM_PATHS, 'adresu si nesmí zabrat web domu');
        $this->assertArrayHasKey('/povinnosti-vyboru', PLATFORM_SEO_PAGES);
        $this->assertStringContainsString('/povinnosti-vyboru</loc>', platform_sitemap_xml());
        $this->assertStringContainsString("\$PATH === '/povinnosti-vyboru'", (string) file_get_contents($root . '/app/ext/site_oblasti.php'));
        $this->assertStringContainsString("url('/povinnosti-vyboru')", (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
    }

    /** Ukázka s názvem domu návštěvníka: jen v jeho relaci, jen název a sídlo, jen z rejstříku podle IČO. */
    public function testDemoCarriesVisitorsHouseNameOnlyInDemoSession(): void
    {
        $keepSession = $_SESSION ?? [];
        $keepDemo = $GLOBALS['DEMO'] ?? false;
        try {
            $realName = setting('site_name');
            $this->fake($this->svj(), null);
            $this->assertTrue(demo_house_pick(self::ICO));
            $GLOBALS['DEMO'] = false;
            $this->assertSame($realName, setting('site_name'), 'mimo ukázku se nic nepřepisuje');
            $GLOBALS['DEMO'] = true;
            $this->assertSame('SVJ Zkušební 99, Brno', setting('site_name'));
            $this->assertSame('Zkušební 99, Brno', site('title'));
            $this->assertSame('Zkušební 99, 60200 Brno', setting('address'));
            $this->assertSame(['demo_house'], array_keys(demo_session_keep()), 'dům přežije přepnutí pohledu');
            $this->assertFalse(demo_house_pick('0'), 'volbu jde zrušit');
            $this->assertSame($realName, setting('site_name'));
            $this->assertFalse(demo_house_pick('<b>Libovolný text</b>'), 'jiný text než IČO se nepřijme');
            $this->fake($this->svj(['pravniForma' => '112']));
            $this->assertFalse(demo_house_pick(self::ICO), 'jen společenství vlastníků');
        } finally {
            $_SESSION = $keepSession;
            $GLOBALS['DEMO'] = $keepDemo;
        }
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $block = substr($index, strpos($index, "isset(\$_GET['dum'])"), 400);
        $this->assertStringContainsString('ares_rate_ok()', $block);
        $this->assertStringContainsString("redirect('/vstup')", $block, 'IČO nezůstane v adrese');
        $this->assertSame(5, substr_count($index, 'demo_session_keep()'));
        $this->assertStringContainsString('smyšlené', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php'));
    }

    /** Kroky u shromáždění a u dálkových odečtů mají na úvodu stejné číslo v kroužku (hlášení provozovatele 12/2026). */
    public function testLandingStepsShareOneNumberStyle(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringNotContainsString('counter(krok) ". "', $css);
        foreach (['.lpx-auto li::before'] as $sel) {   // .lpx-steps zaniklo s novým úvodem (kroky tam mají uv-steps)
            $rule = substr($css, (int) strpos($css, $sel . ' {'), 400);
            $this->assertStringContainsString('border-radius: 50%; border: 2px solid var(--primary); color: var(--primary)', $rule, $sel);
            $this->assertStringContainsString('width: 2rem; height: 2rem', $rule, $sel);
        }
    }
}
