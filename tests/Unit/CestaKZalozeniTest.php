<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Cesta k založení webu na webu služby (12/2026, „web bez nápovědy“): krok 1 = najít SVJ a klepnout (formulář se odešle sám),
 * ruční pole jen za odkazem „Moje SVJ v rejstříku není“; krok 2 = jedna hlavní akce „Založit web hned“ a vedlejší
 * „Raději ho připravte za mě“; hledání podle ulice a obce; zpráva pro výbor s hledáním přímo na stránce; „Poslat výboru“
 * v liště ukázky. ARES se nevolá – odpovědi dává $GLOBALS['ARES_FAKE'].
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
        $this->assertStringContainsString('data-try="' . url('/registrace/nahled') . '?z=k1"', $html, 'po nalezení se ukáže náhled domu');
        $this->assertStringContainsString('data-try-preview hidden', $html);
        $this->assertStringContainsString('Ano, založit web', $html);
        $this->assertStringContainsString('data-try-focus', $html);
        $this->assertStringNotContainsString(' autofocus', $html, 'autofocus na telefonu odsune nadpis mimo obrazovku');
        $this->assertStringContainsString('Zdarma, bez platební karty, hotovo za pár minut.', $html);
        $this->assertStringContainsString('placeholder="např. Zahradní 12, Brno"', $html);
        $this->assertStringNotContainsString('data-try-now', $html, 'bez zadání se nehledá');
        $this->assertStringContainsString('<a href="#rucne" data-k1="rucne">Moje SVJ v rejstříku není</a>', $html);
        $this->assertStringContainsString('class="signup-panel signup-manual" id="rucne"', $html, 'ruční pole jsou schovaná');
        $this->assertSame(1, substr_count($html, 'name="ico"'), 'IČO se zadává jen jednou (hledání pole name nemá)');
        $this->assertStringNotContainsString('Ještě si nejste jistí', $html);
        $this->assertStringNotContainsString('id="ozveme-se"', $html, 'bez žádosti o kontakt se formulář v kroku 1 neukazuje');
        // Po chybě (např. IČO už má web) jsou ruční pole vidět.
        $this->assertStringContainsString('signup-manual is-open', $this->step(1, '', ['Vyplňte název společenství.']));
    }

    /** Text z formuláře dole na úvodní stránce (ulice i IČO) krok 1 převezme, bezpečně vypíše a rovnou hledá. */
    public function testStepOneTakesOverTextFromLanding(): void
    {
        $vars = ['step' => 1, 'edition' => '', 'errors' => [], 'officers' => [], 'steps' => ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'],
            's' => ['name' => '', 'slug' => '', 'address' => '', 'person' => '', 'email' => '']];
        $html = $this->view('platform/signup.php', $vars + ['find' => 'Husova 1022 "Louny"']);
        $this->assertStringContainsString('value="Husova 1022 &quot;Louny&quot;"', $html);
        $this->assertStringContainsString('data-try-now', $html);
        $landing = $this->file('app/views/platform/landing.php');
        $this->assertSame(1, substr_count($landing, 'name="dum"'));
        $this->assertStringNotContainsString('pattern="[0-9]{6,8}"', $landing, 'dole jde zadat i ulici');
        $this->assertStringContainsString("\$_GET['dum'] ?? \$_GET['ico']", $this->file('app/platform_site.php'));
    }

    /** Krok 2: jen jméno, e-mail, heslo a souhlas; adresa webu je navržená a pole se ukáže po „Změnit“ nebo po chybě. */
    public function testStepTwoIsShort(): void
    {
        $html = $this->step(2, '27074358');
        $this->assertStringNotContainsString('name="phone"', $html);
        $this->assertStringContainsString('<div class="signup-panel" id="adresa-webu">', $html);
        $this->assertStringContainsString('<strong>' . tenant_address('testovaci-1') . '</strong>', $html);
        $slug = substr($html, (int) strpos($html, 'name="slug"'), 400);
        $this->assertStringNotContainsString(' required', substr($slug, 0, (int) strpos($slug, '>')), 'povinné pole ve schovaném panelu by odeslání zablokovalo');
        $this->assertStringContainsString('<div class="signup-panel is-open" id="adresa-webu">', $this->step(2, '27074358', ['Adresa je obsazená.']));
        $this->assertLessThan(strpos($html, 'name="agree"'), strpos($html, 'name="password"'), 'heslo je hned za e-mailem');
        $this->assertStringContainsString("addEventListener('invalid'", $this->file('assets/app.js'));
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
        foreach (["'/registrace/kontakt'", "'/registrace/proc'", "'/registrace/pripravujeme'", "signup_stat('vybor:zprava')", "'nahled:registrace'", "signup_stat('chyba:heslo')"] as $needle) {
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
        $this->assertCount(2, $calls, 'ulice v názvu a obec v sídle, potom obojí v sídle; stejné SVJ se neopakuje');
        $this->assertCount(1, $r['results']);
        $this->assertSame(['textovaAdresa' => 'Zahradní Brno'], $calls[1]['sidlo']);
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
        $this->assertCount(3, $calls);
        $this->assertSame('Zahradní čtvrť', $calls[2]['obchodniJmeno']);
        $this->assertArrayNotHasKey('sidlo', $calls[2]);

        // Jedno slovo: jen hledání v názvu.
        $calls = [];
        ares_search('Zahradní');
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

    public function testSearchWithHouseNumberUsesSeatAddress(): void
    {
        $this->assertSame(['street' => 'Husova', 'number' => '1022', 'town' => 'Louny'], ares_split_address('Husova 1022, Louny'));
        $this->assertSame(['street' => 'Palackého', 'number' => '1641/43', 'town' => 'Jihlava'], ares_split_address('Palackého 1641/43 Jihlava'));
        $this->assertSame(['street' => 'Palackého', 'number' => '25a', 'town' => ''], ares_split_address('Palackého 25a'));
        $this->assertSame(['street' => '28. října', 'number' => '12', 'town' => 'Ostrava'], ares_split_address('28. října 12 Ostrava'));
        $this->assertSame(['street' => 'Sokolská', 'number' => '26', 'town' => 'Praha 2'], ares_split_address('Sokolská č. p. 26, Praha 2'));
        $this->assertNull(ares_split_address('17. listopadu Brno'));
        $this->assertNull(ares_split_address('Zahradní Brno'));

        // V názvu SVJ je číslo popisné, člověk zná orientační: najde se podle sídla.
        $calls = [];
        $svj = fn(string $ico, string $name, array $more = []) => ['ico' => $ico, 'obchodniJmeno' => $name, 'pravniForma' => ARES_SVJ_FORM] + $more;
        $GLOBALS['ARES_FAKE'] = function (string $path, ?array $body) use (&$calls, $svj): ?array {
            $calls[] = $body;
            return !isset($body['obchodniJmeno']) ? ['pocetCelkem' => 2, 'ekonomickeSubjekty' => [$svj('27074358', 'Společenství vlastníků Masarykova 652'), $svj('27082440', 'Zaniklé', ['datumZaniku' => '2020-01-01'])]]
                : ['pocetCelkem' => 1, 'ekonomickeSubjekty' => [$svj('27074358', 'Společenství vlastníků Masarykova 652')]];
        };
        $r = ares_search('Masarykova 13, Holešov');
        $this->assertSame(['27074358'], array_column($r['results'], 'ico'), 'bez opakování a bez zaniklých');
        $this->assertSame(['textovaAdresa' => 'Masarykova 13 Holešov'], $calls[0]['sidlo']);
        $this->assertArrayNotHasKey('loose', $r);

        // Číslo nesedí nikde: nabídne se táž ulice a řekne se to.
        $GLOBALS['ARES_FAKE'] = fn(string $path, ?array $body): ?array => ($body['sidlo']['textovaAdresa'] ?? '') === 'Husova Louny'
            ? ['pocetCelkem' => 1, 'ekonomickeSubjekty' => [$svj('27074358', 'Společenství vlastníků Husova 1022, Louny')]] : ['pocetCelkem' => 0, 'ekonomickeSubjekty' => []];
        $r = ares_search('Husova 9999 Louny');
        $this->assertTrue($r['ok']);
        $this->assertTrue($r['loose']);
        $this->assertStringContainsString('d.loose', $this->file('assets/app.js'));

        // Výpadek uprostřed hledání: co se našlo, se ukáže; bez nálezu se přizná výpadek, ne „nenalezeno“.
        $GLOBALS['ARES_FAKE'] = fn(string $path, ?array $body): ?array => isset($body['obchodniJmeno']) ? null : ['pocetCelkem' => 0, 'ekonomickeSubjekty' => []];
        $this->assertSame('neodpovida', ares_search('Husova 1022 Louny')['reason']);
    }

    public function testResultsShowCountAndAskForTown(): void
    {
        $js = $this->file('assets/app.js');
        $this->assertStringContainsString('Zobrazeno prvních ${shown} z ${total} – ', $js);
        $this->assertStringContainsString("přidejte číslo domu a obec, např. Zahradní 12, Brno", $js);
        $this->assertSame(2, substr_count($js, 'aresFoundText(d.total'), 'registrace i úvod ukazují počet nalezených');
        $this->assertStringContainsString("const submit = 'aresSubmit' in box.dataset;", $js);
        $this->assertStringContainsString('form.requestSubmit()', $js);
        $this->assertStringContainsString('placeholder="např. Zahradní Brno"', $this->file('app/views/platform/landing.php'));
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

}
