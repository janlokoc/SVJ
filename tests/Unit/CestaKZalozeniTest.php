<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Cesta k založení webu na webu služby (12/2026, „web bez nápovědy“): krok 1 = najít SVJ a klepnout (formulář se odešle sám),
 * ruční pole jen za odkazem „Moje SVJ v rejstříku není“; krok 2 = jedna hlavní akce „Založit web hned“ a vedlejší
 * „Raději ho připravte za mě“; hledání podle ulice a obce; zpráva pro výbor s hledáním přímo na stránce; „Poslat výboru“
 * v liště ukázky; Jak začít má stejné tři kroky jako úvod. ARES se nevolá – odpovědi dává $GLOBALS['ARES_FAKE'].
 */
final class CestaKZalozeniTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ARES_FAKE']);
        parent::tearDown();
    }

    private function view(string $file, array $vars): string
    {
        extract($vars);
        ob_start();
        require $this->root . '/app/views/' . $file;
        return (string) ob_get_clean();
    }

    private function step(int $step, string $ico = '', array $errors = []): string
    {
        return $this->view('platform/signup.php', ['step' => $step, 'edition' => '', 'errors' => $errors, 'officers' => [],
            'steps' => ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'],
            's' => ['name' => 'SVJ Testovací 1', 'slug' => 'testovaci-1', 'address' => '', 'look' => 'les', 'style' => 'klasik', 'person' => '', 'email' => '', 'ico' => $ico]]);
    }

    private function file(string $f): string
    {
        return (string) file_get_contents($this->root . '/' . $f);
    }

    public function testStepOneSearchSubmitsAndManualFieldsAreBehindLink(): void
    {
        $html = $this->step(1);
        $this->assertStringContainsString('data-ares-submit', $html, 'výběr SVJ formulář rovnou odešle');
        $this->assertStringContainsString('placeholder="IČO, nebo ulice a obec, např. Zahradní Brno"', $html);
        $this->assertStringContainsString('<a href="#rucne">Moje SVJ v rejstříku není</a>', $html);
        $this->assertStringContainsString('class="signup-panel signup-manual" id="rucne" data-ares-manual', $html, 'ruční pole jsou schovaná');
        $this->assertSame(1, substr_count($html, 'name="ico"'), 'IČO se zadává jen jednou (hledání pole name nemá)');
        $this->assertStringNotContainsString('Ještě si nejste jistí', $html);
        $this->assertStringNotContainsString('id="ozveme-se"', $html, 'bez žádosti o kontakt se formulář v kroku 1 neukazuje');
        // Po chybě (např. IČO už má web) jsou ruční pole vidět.
        $this->assertStringContainsString('signup-manual is-open', $this->step(1, '', ['Vyplňte název společenství.']));
    }

    public function testStepTwoHasOneMainActionAndSecondaryPrep(): void
    {
        $html = $this->step(2, '27074358');
        $main = strpos($html, '>Založit web hned</button>');
        $alt = strpos($html, '>Raději ho připravte za mě</button>');
        $this->assertNotFalse($main);
        $this->assertNotFalse($alt);
        $this->assertLessThan($alt, $main, 'hlavní akce je první (i odeslání Enterem)');
        $this->assertStringContainsString('name="mode" value="sam">Založit web hned', $html);
        $this->assertStringContainsString('name="mode" value="priprava" formnovalidate>Raději ho připravte za mě', $html);
        $this->assertStringContainsString('Doporučujeme, je to rychlejší', $html);
        $this->assertStringContainsString('name="password" minlength="10" required', $html);
        $this->assertSame(2, substr_count($html, 'type="submit" name="mode"'), 'dvě tlačítka, žádné další karty');
        foreach (['Ještě si nejste jistí', 'signup-tile', 'signup-path', 'Ozveme se Vám', 'Připravte nám web', 'id="ozveme-se"'] as $old) {
            $this->assertStringNotContainsString($old, $html, $old);
        }
        $this->assertStringContainsString('<a href="#proc">Teď ne</a>', $html, '„Teď ne“ jen jako nenápadný odkaz');
        $this->assertStringContainsString('id="proc"', $html);
    }

    public function testStepTwoWithoutIcoOffersContactInsteadOfPrep(): void
    {
        $html = $this->step(2);
        $this->assertStringNotContainsString('value="priprava"', $html, 'bez IČO web automaticky nepřipravíme');
        $this->assertStringContainsString('<a class="btn btn-ghost" href="#ozveme-se">Raději ho připravte za mě</a>', $html);
        $this->assertStringContainsString('id="ozveme-se"', $html);
        $this->assertStringContainsString("action=\"" . url('/registrace/kontakt') . '"', $html);
    }

    public function testServerKeepsPathsAndMainActionIsCreateNow(): void
    {
        $site = $this->file('app/platform_site.php');
        $this->assertStringContainsString("\$prep = post('mode') === 'priprava' && (\$signup['ico'] ?? '') !== '';", $site, 'bez volby (Enter) se web zakládá hned');
        foreach (["'/registrace/kontakt'", "'/registrace/proc'", "'/registrace/pripravujeme'", "signup_stat('vybor:zprava')", "signup_stat('nahled:registrace')", "signup_stat('chyba:heslo')"] as $needle) {
            $this->assertStringContainsString($needle, $site, $needle);
        }
        $this->assertStringContainsString("'mode' => 'sam']]);", $site);
    }

    public function testSearchByStreetAndTownUsesSeatAddress(): void
    {
        $calls = [];
        $svj = ['ico' => '27074358', 'obchodniJmeno' => 'Společenství vlastníků Zahradní 9', 'pravniForma' => ARES_SVJ_FORM, 'sidlo' => ['textovaAdresa' => 'Zahradní 9, 62800 Brno']];
        $GLOBALS['ARES_FAKE'] = function (string $path, ?array $body) use (&$calls, $svj): ?array {
            $calls[] = $body;
            return isset($body['sidlo']) ? ['pocetCelkem' => 12, 'ekonomickeSubjekty' => [$svj]] : ['pocetCelkem' => 0, 'ekonomickeSubjekty' => []];
        };
        $r = ares_search('Zahradní Brno');
        $this->assertTrue($r['ok']);
        $this->assertSame(12, $r['total']);
        $this->assertCount(1, $calls, 'obec se hledá v sídle, druhý dotaz netřeba');
        $this->assertSame('Zahradní', $calls[0]['obchodniJmeno']);
        $this->assertSame(['textovaAdresa' => 'Brno'], $calls[0]['sidlo']);
        $this->assertSame([ARES_SVJ_FORM], $calls[0]['pravniForma']);

        // Poslední slovo není obec (sídlo nic nenašlo): hledá se celý text v názvu jako dřív.
        $calls = [];
        $GLOBALS['ARES_FAKE'] = function (string $path, ?array $body) use (&$calls, $svj): ?array {
            $calls[] = $body;
            return isset($body['sidlo']) ? ['pocetCelkem' => 0, 'ekonomickeSubjekty' => []] : ['pocetCelkem' => 1, 'ekonomickeSubjekty' => [$svj]];
        };
        $this->assertTrue(ares_search('Zahradní čtvrť')['ok']);
        $this->assertCount(2, $calls);
        $this->assertSame('Zahradní čtvrť', $calls[1]['obchodniJmeno']);
        $this->assertArrayNotHasKey('sidlo', $calls[1]);

        // Jedno slovo nebo číslo domu na konci: jen hledání v názvu.
        $calls = [];
        ares_search('Zahradní 9');
        $this->assertCount(1, $calls);
        $this->assertArrayNotHasKey('sidlo', $calls[0]);

        // ARES neodpovídá: druhý dotaz se neposílá (jen by se čekalo).
        $calls = [];
        $GLOBALS['ARES_FAKE'] = function (string $path, ?array $body) use (&$calls): ?array {
            $calls[] = $body;
            return null;
        };
        $this->assertFalse(ares_search('Zahradní Brno')['ok']);
        $this->assertCount(1, $calls);

        // Firmy (správcovské) se hledají jen podle názvu.
        $calls = [];
        ares_search('Správa domů Brno', 8, true);
        $this->assertCount(1, $calls);
        $this->assertArrayNotHasKey('sidlo', $calls[0]);
    }

    public function testResultsShowCountAndAskForTown(): void
    {
        $js = $this->file('assets/app.js');
        $this->assertStringContainsString('Zobrazeno prvních ${shown} z ${total} – ', $js);
        $this->assertStringContainsString("přidejte obec, např. Zahradní Brno", $js);
        $this->assertSame(2, substr_count($js, 'say(aresFoundText('), 'registrace i úvod ukazují počet nalezených');
        $this->assertStringContainsString("const submit = 'aresSubmit' in box.dataset;", $js);
        $this->assertStringContainsString('form.requestSubmit()', $js);
        $this->assertStringContainsString('placeholder="IČO, nebo ulice a obec, např. Zahradní Brno"', $this->file('app/views/platform/landing.php'));
    }

    public function testCommitteeMessagePageHasSearch(): void
    {
        $html = $this->view('platform/for_committee.php', ['ico' => '', 'house' => '', 'demoUrl' => 'https://demo.example/vstup', 'subject' => 'Web pro náš dům', 'text' => 'Dobrý den']);
        $this->assertStringContainsString('<form method="get" action="' . url('/registrace/pro-vybor') . '"', $html);
        $this->assertStringContainsString('data-ares-submit', $html);
        $this->assertStringContainsString('<input type="hidden" name="ico" data-ares-field="ico" value="">', $html);
        $this->assertStringNotContainsString('na úvodní stránce', $html, 'hledání je přímo tady');
        $this->assertStringContainsString('2. Pošlete výboru zprávu', $html);
        $html = $this->view('platform/for_committee.php', ['ico' => '27074358', 'house' => 'SVJ Zahradní 9', 'demoUrl' => 'https://demo.example/vstup?dum=27074358', 'subject' => 'Web pro SVJ Zahradní 9', 'text' => 'Dobrý den']);
        $this->assertStringContainsString('Zpráva i ukázka nesou název <strong>SVJ Zahradní 9</strong>', $html);
        $this->assertStringContainsString('Jiné SVJ? IČO, nebo ulice a obec', $html);
    }

    public function testDemoBarOffersSendToCommitteeForResidents(): void
    {
        $layout = $this->file('app/views/layout.php');
        $this->assertStringContainsString("<?php if (\$demoAs !== 'admin'):", $layout);
        $this->assertStringContainsString("platform_url('/registrace/pro-vybor' . \$demoIco)) ?>\">Poslat výboru</a>", $layout);
        $this->assertLessThan(strpos($layout, 'Poslat výboru'), strpos($layout, '$demoAs = '), 'role je známá před odkazem');
    }

    public function testHowToStartHasSameThreeStepsAsLanding(): void
    {
        $steps = service_start_steps();
        $this->assertCount(3, $steps);
        $landing = $this->file('app/views/platform/landing.php');
        preg_match_all('~<li><strong>([^<]+)</strong>~', substr($landing, (int) strpos($landing, 'id="zacatek"'), 1200), $m);
        $this->assertSame($m[1], array_column($steps, 0), 'stejné nadpisy kroků jako na úvodu');
    }
}
