<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Texty říkají totéž co kód (průchod použitelnosti 12/2026): cena AI, cena kontroly katastru, názvy hlasování
 * a shromáždění v ceníku, jednoznačné „správce“ (web × firma) a „žádosti“ (obyvatel × o přiřazení k jednotce).
 */
final class WordingConsistencyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private static function src(string $file): string
    {
        return (string) file_get_contents(self::ROOT . '/app/' . $file);
    }

    /** AI není v ceně žádné edice (ai_settings: limit 0) – žádný veřejný ani správcovský text netvrdí opak. */
    public function testAiIsNowhereCalledIncludedInPrice(): void
    {
        $this->assertSame(0, plan_ai_kept(), 'ukázkový dům nemá dříve zaplacená použití AI');
        $this->assertArrayNotHasKey('ai', PLAN_LIMITS, 'AI nemá limit edice – platí se jen z kreditu');
        $features = self::src('views/platform/features.php');
        $this->assertStringNotContainsString('AI pomocník v ceně', $features);
        $this->assertStringContainsString("'AI pomocník ve všech edicích'", $features);
        $this->assertStringContainsString('Platí se podle spotřeby z kreditu služeb (1 kredit = 1 Kč' . "' . bez_dph() . ').'", $features);
        foreach (['views/platform/landing.php', 'views/platform/pricing.php', 'views/platform/_editions.php', 'views/ext/pricing/ai.php'] as $f) {
            $s = self::src($f);
            $this->assertDoesNotMatchRegularExpression('~AI[^.<]{0,80}je v ceně~u', $s, $f);
            $this->assertStringNotContainsString('AI nad rámec edice', $s, $f);
        }
        $this->assertStringContainsString('AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb', self::src('views/platform/landing.php'));
        $this->assertStringContainsString('měsíční doporučení od AI je zdarma a kredit nečerpá', self::src('views/platform/landing.php'));
        $this->assertStringContainsString('se ve všech edicích platí z kreditu služeb', self::src('views/platform/pricing.php'));
        // „AI nad rámec edice“ naznačovalo použití v ceně edice, která už nejsou.
        foreach (['views/ext/credit/admin.php', 'views/ext/credit/console.php', 'ext/credit_lib.php', 'help/kredit-sluzeb.php'] as $f) {
            $this->assertStringNotContainsString('AI nad rámec edice', preg_replace('~^\s*(/\*\*?|\*|//).*$~m', '', self::src($f)), $f);
        }
        $this->assertStringNotContainsString('Použití AI v ceně edice', self::src('views/ext/credit/admin.php'));
        // Jeden kredit, jedno jméno: „kredit služeb“, ne „AI kredity“.
        $this->assertStringNotContainsString('Dobít AI kredity', self::src('views/admin/settings.php'));
        $this->assertStringContainsString('">Dobít kredit služeb</a>', self::src('views/admin/settings.php'));
        $this->assertStringNotContainsString('z AI kreditů', self::src('ai_lib.php'));
        $this->assertStringContainsString('není AI v ceně, platí se z kreditu služeb. Dobijte ho v části Kredit služeb (1 kredit = 1 Kč).', self::src('ai_lib.php'));
    }

    /**
     * Katastr: kód strhává cenu za každou kontrolu listu vlastnictví (rej_katastr_run). „Připravujeme“ popisuje jiný,
     * plánovaný způsob (hlídání zdarma) – musí říct, že je plánovaný a co platí do té doby, ať ceník neuvádí dvě ceny.
     */
    public function testCadastrePlannedModelIsLabelledAgainstCurrentPrice(): void
    {
        $price = rej_price('rej_price_katastr_check');
        $this->assertSame(120, $price);
        $this->assertSame($price * 2, rej_katastr_check_price(2), 'cena = cena za LV × počet LV, za každou kontrolu');
        $row = array_values(array_filter(credit_price_list(), fn($r) => $r['key'] === 'katastr'))[0];
        $this->assertSame($price * 100, $row['h']);
        $this->assertSame('za každý list vlastnictví a kontrolu, z kreditu', $row['unit']);
        $planned = PLANNED_FEATURES['katastr'][2];
        $this->assertStringContainsString('plánovaný způsob: hlídání zdarma', $planned);
        $this->assertStringContainsString('do jeho spuštění ' . $price . ' Kč za každou kontrolu listu vlastnictví', $planned);
        $this->assertStringContainsString('Do spuštění tohoto způsobu se platí každá kontrola: ' . $price . ' Kč bez DPH za list vlastnictví', PLANNED_DETAILS['katastr']['note']);
    }

    /** Ceník a katalog funkcí používají názvy z menu aplikace: „Hlasování“ a „Shromáždění online“. */
    public function testPriceListUsesApplicationNamesForVotingAndMeetings(): void
    {
        $this->assertSame('Hlasování', ADMIN_NAV_BASE['/admin/hlasovani']);
        $this->assertSame('Shromáždění online', $GLOBALS['EXT_ADMIN_NAV']['/admin/shromazdeni-online'][0]);
        $names = [];
        foreach (require self::ROOT . '/app/catalog_data.php' as $group) {
            foreach ($group as $f) {
                $names[$f['key']] = $f['name'];
            }
        }
        $this->assertSame('Hlasování (per rollam)', $names['hlasovani'], 'název z aplikace, právní pojem jednou v závorce');
        $this->assertSame('Shromáždění online', $names['shromazdeni-online']);
        $this->assertSame('Shromáždění online', BETA_FEATURES['shromazdeni-online'][0] ?? null);
        $rows = self::src('views/ext/credit/pricing_rows.php');
        $this->assertStringContainsString("['shromazdeni-online', 'Shromáždění online', 'všechny edice (plně online i hybridně), v rámci limitu shromáždění a hlasování za rok'", $rows);
        foreach (['views/ext/credit/pricing_rows.php', 'views/platform/pricing.php', 'views/platform/_editions.php', 'views/ext/pricing/pricing_notes.php', 'catalog_data.php'] as $f) {
            $s = self::src($f);
            $this->assertDoesNotMatchRegularExpression('~[Oo]nline shromáždění~u', $s, $f);
            $this->assertStringNotContainsString('Shromáždění online nebo hybridně', $s, $f);
            $this->assertStringNotContainsString('Shromáždění online a hybridně', $s, $f);
            $this->assertDoesNotMatchRegularExpression('~[Hh]lasování per rollam~u', $s, $f);
        }
        $bankid = array_values(array_filter(credit_price_list(), fn($r) => $r['key'] === 'bankid'))[0];
        $this->assertStringStartsWith('Hlasování mimo zasedání (per rollam)', $bankid['desc']);
        $this->assertStringContainsString('U hlasování mimo zasedání (per rollam)', PLANNED_DETAILS['bankid']['problem']);
    }

    /** „Správce“: firma je „správcovská firma“ / „Správce domu (firma)“, člověk spravující web „správce webu“. */
    public function testManagerCompanyAndSiteAdminAreToldApart(): void
    {
        $this->assertStringContainsString("\$adminNav['/admin/spravce-domu'] = 'Správce domu (firma)';", self::src('views/layout.php'));
        $partner = self::src('views/admin/partner.php');
        $this->assertStringContainsString('<h1>Správce domu (firma)</h1>', $partner);
        $this->assertStringContainsString('>Ukončit přístup správcovské firmy</button>', $partner);
        $this->assertStringContainsString('Předplatné webu bude hradit správcovská firma', $partner);
        $this->assertStringContainsString("render('admin/partner', ['title' => 'Správce domu (firma)'", self::src('routes_billing.php'));
        $billing = self::src('views/admin/billing.php');
        $this->assertStringContainsString('<h2>Faktury od správcovské firmy</h2>', $billing);
        $this->assertStringContainsString('">Správce domu (firma)</a>', $billing);
        $this->assertStringContainsString('kterýkoli správce webu může žádost vzít zpět', $billing);
        $credit = self::src('views/ext/credit/admin.php');
        $this->assertStringContainsString("'Přidat na fakturu správcovské firmy'", $credit);
        $this->assertStringContainsString('Předplatné domu platí správcovská firma <strong>', $credit);
        // Vstup do ukázky je jen pro SVJ (edice a pohled); správcovské firmy jdou do ukázky portálu ze své stránky (12/2026).
        $this->assertStringNotContainsString('partner/ukazka', self::src('views/demo_login.php'));
        $this->assertStringContainsString("platform_url('/partner/ukazka')", self::src('views/platform/for_managers.php'));
        $this->assertStringContainsString('export z portálu správcovské firmy', self::src('views/ext/api/migration.php'));
        $this->assertStringContainsString('správcovská firma si čte závady', self::src('views/ext/pricing/ai.php'));
        foreach (['views/platform/landing.php', 'views/platform/pricing.php'] as $f) {
            $this->assertStringContainsString('V každé edici, i ve Zdarma, si správce webu kdykoli stáhne úplnou zálohu', self::src($f), $f);
        }
        // V administraci chodí upozornění „správcům webu“ – ne firmě, která dům spravuje.
        foreach (['views/admin/tickets.php', 'views/admin/meters.php', 'views/admin/insolvency.php', 'views/ext/rejstriky/katastr.php', 'views/ext/vydaje/list.php', 'views/ext/autopilot/index.php'] as $f) {
            $this->assertDoesNotMatchRegularExpression('~správcům(?! webu)~u', self::src($f), $f);
        }
        $this->assertStringContainsString('Dvoufázové ověření správce webu</a>', self::src('views/admin/start.php'));
        $this->assertStringContainsString('Může to udělat jiný správce webu.', self::src('views/admin/user_form.php'));
    }

    /** „Žádosti“: žádosti obyvatel výboru × žádosti o přiřazení k jednotce; skupina v menu říká, čí žádosti to jsou. */
    public function testRequestsSayWhichKindTheyAre(): void
    {
        $hubs = array_column(ADMIN_HUBS, 1, 0);
        $this->assertArrayNotHasKey('Žádosti a závady', $hubs);
        $this->assertSame(['/admin/zavady', '/admin/zadosti'], $hubs['Závady a žádosti obyvatel']);
        $this->assertSame('Žádosti obyvatel', $GLOBALS['EXT_ADMIN_NAV']['/admin/zadosti'][0]);
        $this->assertSame('Žádosti obyvatel', $GLOBALS['EXT_MENU']['zadosti'][0], 'přepínač v Nastavení → Menu');
        $this->assertStringContainsString("'Nová žádost obyvatele: ' . \$what . ' – '", self::src('ext/zadosti_lib.php'));
        $this->assertStringContainsString("ap_item('zad:pending', 'Žádosti obyvatel', ", self::src('ext/autopilot_lib.php'));
        $this->assertStringContainsString("' · žádosti o přiřazení ' . (int) \$ppl['join']", self::src('views/admin/_dash.php'));
        $this->assertStringContainsString('Žádná žádost o přiřazení k jednotce nečeká.', self::src('views/admin/join_requests.php'));
        // Partnerský portál: menu, titulek i nadpis stejně.
        $this->assertStringContainsString("['/zadosti', 'Žádosti obyvatel'", self::src('partner_nav_lib.php'));
        $this->assertStringContainsString("render('partner/requests', ['title' => 'Žádosti obyvatel'", self::src('partner_portal.php'));
        $this->assertStringContainsString('<h1>Žádosti obyvatel</h1>', self::src('views/partner/requests.php'));
        // Adresy zůstaly.
        $this->assertStringContainsString("url('/admin/uzivatele/zadosti')", self::src('views/admin/users.php'));
        $this->assertArrayHasKey('/zadosti', $GLOBALS['EXT_RESIDENT_NAV']);
    }
}
