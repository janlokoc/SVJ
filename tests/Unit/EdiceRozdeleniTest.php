<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Rozdělení edic od 12/2026 (rozhodnutí provozovatele): Zdarma = zákonné povinnosti výboru, Standard = pohodlí
 * a každodenní používání, Premium = napojení na jiné systémy a peníze. Služby placené z kreditu jsou ve všech edicích.
 */
final class EdiceRozdeleniTest extends TestCase
{
    public function testFeaturesByEdition(): void
    {
        foreach (['revize', 'ukoly', 'zapis', 'zaloha', 'dodavatele', 'vyuctovani'] as $f) {
            $this->assertArrayNotHasKey($f, PLAN_FEATURES, "$f je ve všech edicích, i ve Zdarma");
        }
        $this->assertSame('standard', PLAN_FEATURES['jazyky'][0], 'jazykové verze jsou pohodlí pro obyvatele');
        foreach (['api', 'ucetnictvi-export', 'platby', 'vydaje', 'preplatky'] as $f) {
            $this->assertSame('premium', PLAN_FEATURES[$f][0], "$f je napojení nebo peníze – Premium");
        }
        foreach (['push', 'autopilot', 'rezervace', 'schuze-vyboru', 'smlouvy', 'opravy', 'plan-oprav', 'skupiny', 'planovani'] as $f) {
            $this->assertSame('standard', PLAN_FEATURES[$f][0], "$f je pohodlí – Standard");
        }
        $this->assertNull(plan_feature_for('/admin/autopilot/rok'), 'Rok výboru na časové ose je i ve Zdarma');
        $this->assertNull(plan_feature_for('/admin/papiry'), 'Papíry domu jsou ve všech edicích, čtení se platí z kreditu');
        $this->assertStringContainsString('Papíry domu:', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_editions.php'), 'a ceník to říká');
        $this->assertSame('autopilot', plan_feature_for('/admin/autopilot/kalendar'));
        $this->assertSame(['admins' => 2, 'users' => 100, 'mails' => 150, 'storage' => 50, 'polls' => 3], PLAN_LIMIT_DEFAULTS['free']);
        $this->assertSame(6, PLAN_LIMIT_DEFAULTS['standard']['polls'], 'Standard nesmí mít méně shromáždění a hlasování než Zdarma');
        $this->assertSame('6', PLATFORM_DEFAULTS['lim_standard_polls']);
        $this->assertSame('2', PLATFORM_DEFAULTS['lim_free_admins']);
        $this->assertSame('100', PLATFORM_DEFAULTS['lim_free_users']);
        foreach (['admins', 'users', 'mails', 'storage', 'polls'] as $k) {
            $this->assertGreaterThan(PLAN_LIMIT_DEFAULTS['free'][$k], PLAN_LIMIT_DEFAULTS['standard'][$k], 'Standard má víc než Zdarma: ' . $k);
        }
        $this->assertSame(200, PLAN_LIMIT_DEFAULTS['standard']['users']);
        $this->assertSame('3', PLATFORM_DEFAULTS['lim_free_polls']);
        // Kdo měl API nebo export do účetnictví ve zaplaceném Standardu, má je do konce období (plan_kept).
        $this->assertArrayHasKey('api', PLAN_MOVED);
        $this->assertArrayHasKey('ucetnictvi-export', PLAN_MOVED);
        $this->assertArrayNotHasKey('jazyky', PLAN_MOVED);
    }

    /** Vzhled od 12/2026: šablony a styl Glassy zanikly, web má deset barev – Zdarma jednu (Les), dalších devět od Standardu. */
    public function testLookIsOneColourInFreeAndTenFromStandard(): void
    {
        $this->assertSame(['standard', 'Barvy webu a logo'], array_slice(PLAN_FEATURES['sablony'], 0, 2));
        $this->assertArrayNotHasKey('vzhledy-plus', PLAN_FEATURES, 'žádná barva není jen v Premium');
        $this->assertCount(10, LOOKS);
        $root = dirname(__DIR__, 2);
        $src = '';
        foreach (['app/plan_lib.php', 'app/catalog_data.php', 'app/views/platform/_editions.php', 'app/views/platform/landing.php', 'app/views/platform/features.php',
            'app/views/platform/pricing.php', 'app/views/admin/settings.php', 'app/views/admin/start.php', 'app/routes_onboarding.php', 'app/views/platform/tenant_form.php'] as $f) {
            $src .= (string) file_get_contents($root . '/' . $f);
        }
        foreach (['vzhledy-plus', 'Glassy', '10 šablon', 'deset šablon', '3 šablony', 'Tři šablony', 'šablonu a barvu', 'šablona, barvy'] as $old) {
            $this->assertStringNotContainsString($old, $src, $old);
        }
        $ed = (string) file_get_contents($root . '/app/views/platform/_editions.php');
        $this->assertSame(2, substr_count($ed, 'Jedna barva webu (Les)') + substr_count($ed, '10 barev webu, vlastní logo'), 'Zdarma jedna barva, Standard deset');
        $this->assertStringContainsString("'10 barev webu a logo, bez odkazu v patičce'", $ed, 'krátký výčet na úvodu');
        $cat = array_column(catalog_flat(), null, 'key')['vzhled'];
        $this->assertSame(['sablony', 'Barvy webu a logo'], [$cat['plan'], $cat['name']]);
    }

    /** Nové funkce na přání (rozhodnutí provozovatele 30. 12. 2026): Premium přednostně, užitečné i dalším domům zdarma. */
    public function testNewFeaturesOnRequestAreAPremiumBenefit(): void
    {
        foreach ([false, true] as $edCompact) {
            $html = (static function () use ($edCompact): string {
                $edView = 'landing';
                ob_start();
                require dirname(__DIR__, 2) . '/app/views/platform/_editions.php';
                return (string) ob_get_clean();
            })();
            $cards = explode('<section class="edition', $html);
            $this->assertCount(4, $cards);
            $this->assertStringContainsString('Nové funkce na', $cards[3], 'výhoda je u Premium');
            $this->assertStringContainsString('přednostně', $cards[3]);
            $this->assertStringNotContainsString('Nové funkce na', $cards[1] . $cards[2], 'Zdarma a Standard ji neslibují');
        }
        $root = dirname(__DIR__, 2) . '/app/views/platform/';
        $this->assertStringContainsString('Chybí nám na webu funkce. Přidáte ji?', (string) file_get_contents($root . 'pricing.php'));
        $this->assertStringContainsString('Nové funkce na Vaše přání stavíme přednostně.', (string) file_get_contents($root . 'landing.php'));
    }

    /** Nové funkce z 30. 12. 2026 jsou v ceníku i v krátkém výčtu na úvodu, každá ve své edici. */
    public function testNewFeaturesAreInThePriceList(): void
    {
        foreach ([false, true] as $edCompact) {
            $html = (static function () use ($edCompact): string {
                $edView = 'landing';
                ob_start();
                require dirname(__DIR__, 2) . '/app/views/platform/_editions.php';
                return (string) ob_get_clean();
            })();
            $cards = explode('<section class="edition', $html);
            foreach ([1 => ['Papíry domu'], 2 => ['Úřední pošta'], 3 => ['Hlídač přeplatků', 'Účetnictví: účetní deník']] as $i => $names) {
                foreach ($names as $name) {
                    $this->assertStringContainsString($name, $cards[$i]);
                    $this->assertSame(1, substr_count($html, $name), $name . ' je jen v jedné edici');
                }
            }
            $edCompact || $this->assertStringContainsString('Prvních ' . HLP_FREE_DOCS . ' dokladů přečte AI zdarma', $cards[3]);
        }
        $landing = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        foreach (['Papíry domu:', 'Úřední pošta', 'Hlídač přeplatků', 'Účetnictví: účetní deník'] as $name) {
            $this->assertStringContainsString($name, $landing, 'úvodní stránka');
        }
    }

    /** Služby z kreditu nesmí být zamčené edicí (pravidlo v CLAUDE.md). */
    public function testCreditServicesAreInEveryEdition(): void
    {
        foreach (['ai', 'asistent', 'sms', 'katastr', 'exekuce', 'insolvence', 'bankid', 'preklad', 'kredit'] as $f) {
            $this->assertArrayNotHasKey($f, PLAN_FEATURES, "$f se platí z kreditu – je ve všech edicích");
        }
        foreach (['/admin/kredit', '/admin/sms', '/admin/rejstriky/katastr', '/admin/ai-dokument', '/asistent'] as $path) {
            $this->assertNull(plan_feature_for($path), "$path není zamčené edicí");
        }
        $claude = (string) file_get_contents(dirname(__DIR__, 2) . '/CLAUDE.md');
        $this->assertStringContainsString('Služby placené z kreditu jsou ve všech edicích', $claude);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionHasDutiesButNotIntegrations(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        pq("DELETE FROM feature_trials WHERE tenant = 'dum'");
        $this->assertSame('free', plan_edition());
        foreach (['revize', 'ukoly', 'zapis', 'zaloha', 'dodavatele', 'vyuctovani'] as $f) {
            $this->assertTrue(plan_has($f), $f);
        }
        foreach (['api', 'ucetnictvi-export', 'jazyky', 'push'] as $f) {
            $this->assertFalse(plan_has($f), $f);
        }
        $this->assertSame([true, ''], moda_export_allowed());
        $this->assertSame(array_keys(AI_TR_HEADS), ai_translate_tasks(), 'překlad oznámení z kreditu i ve Zdarma');
    }

    /** Úvod hned nahoře říká, co edice Zdarma umí – a jen to, co opravdu je ve všech edicích. */
    public function testLandingSaysWhatFreeEditionDoes(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        // Od 12/2026 jsou zákonné povinnosti vyjmenované ve vlastním oddílu hned pod úvodem (nahoře začíná hledání SVJ).
        $hero = mb_strtolower(substr($s, 0, (int) strpos($s, 'id="zacatek"')) . implode(' ', array_map(fn($d) => $d[0] . ' ' . $d[3], landing_free_duties())));
        $this->assertStringContainsString('class="uv-try"', $s);
        $this->assertLessThan(strpos($s, 'id="povinnosti"'), (int) strpos($s, 'class="uv-try"'), 'hledání v rejstříku je nad výčtem');
        $this->assertStringContainsString('<h2>Zákonné povinnosti výboru, které web pohlídá</h2>', $s);
        $this->assertStringNotContainsString('I to je zdarma', $s, 'že je to zdarma, říká nadpis úvodu; oddíl to neopakuje');
        foreach (['revize' => 'revize', 'ukoly' => 'úkoly', 'vyuctovani' => 'vyúčtování služeb', 'zaloha' => 'úplná záloha'] as $f => $t) {
            $this->assertStringContainsString($t, $hero);
            $this->assertArrayNotHasKey($f, PLAN_FEATURES, "úvod slibuje $f zdarma");
        }
    }

    public function testTranslationIsAppendedBelowCzech(): void
    {
        $this->assertSame("Odstávka vody v úterý.\n\n**Українською:**\nПереклад", ai_append_translation("Odstávka vody v úterý.\n", 'tr_uk', " Переклад \n"));
        // Opakovaný překlad do stejného jazyka nahradí ten starý, jiný jazyk zůstane.
        $twice = ai_append_translation("Text\n\n**Українською:**\nstarý", 'tr_uk', 'nový');
        $this->assertSame("Text\n\n**Українською:**\nnový", $twice);
        $this->assertSame("Text\n\n**Українською:**\nnový\n\n**In English:**\nEN", ai_append_translation($twice, 'tr_en', 'EN'));
        foreach (array_keys(AI_TR_HEADS) as $task) {
            $this->assertArrayHasKey($task, AI_TASKS);
            $this->assertStringContainsString('Vrať jen překlad', AI_TASKS[$task][1]);
        }
        $this->assertStringContainsString('překlad', ai_demo_text('tr_uk', 'Text'), 'ukázka nepředstírá překlad českým textem');
        // Ukázka blokuje každý POST kromě AI pomocníka správce (ten v ukázce jen vrátí ukázkový text, nic neuloží).
        $this->assertStringContainsString("\$METHOD === 'POST' && \$PATH !== '/odhlaseni' && \$PATH !== '/admin/ai') {", (string) file_get_contents(dirname(__DIR__, 2) . '/index.php'));
        $root = dirname(__DIR__, 2);
        foreach (['app/views/admin/post_form.php', 'app/views/admin/mailing_form.php'] as $f) {
            $this->assertStringContainsString('ai_translate_tasks()', (string) file_get_contents($root . '/' . $f), $f);
        }
        $this->assertStringContainsString('isset(AI_TR_HEADS[$task])', (string) file_get_contents($root . '/app/ai_lib.php'), 'do modelu jde jen český text, bez kontextu formuláře');
    }
}
