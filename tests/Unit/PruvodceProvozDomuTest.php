<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Sedm článků z 25. 12. 2026 (změna webu, dodavatel, plán oprav, havárie, správce, rekonstrukce, výbor), jejich řazení v seznamu a soubory pro vyhledávače a AI. */
final class PruvodceProvozDomuTest extends TestCase
{
    private const FACTS = [
        'zmena-webu-svj' => ['§ 158a', 'čl. 5 odst. 1 písm. e)', 'Nám za převod nic neplatíte', 'Klíč platí 24 hodin', 'provoz na vlastní doméně nenabízíme', 'Starý web zrušte až nakonec'],
        'vyber-dodavatele-na-opravu' => ['1 000 Kč v průměru na každou jednotku', '§ 13 odst. 2', '24 000 Kč', '§ 1208 písm. e) bod 2', '§ 2605 odst. 2', '§ 2628', 'do pěti let od převzetí', 'od odhadu ceny po konec záruky'],
        'plan-oprav-a-fond-oprav' => ['§ 1208 písm. c)', 'asi 3 285 000 Kč', 'asi 16 700 Kč', 'asi 25 900 Kč', 'asi 1 080 Kč', 'jen předpoklad'],
        'havarie-v-dome' => ['112', '1239', '§ 2903 odst. 1', '§ 6 písm. d)', '§ 13 odst. 2', '§ 2937 odst. 1', '§ 1183 odst. 1'],
        'zmena-spravcovske-firmy' => ['§ 1208 písm. g)', '§ 2443', '§ 1190', 'do 4 měsíců od konce zúčtovacího období', 'čl. 28 odst. 3 písm. g)'],
        'rekonstrukce-bytu' => ['§ 1175 odst. 1', '§ 1182 odst. 1', '§ 1182 odst. 2', '§ 171', 'příloha č. 1 odst. 1 písm. e)', 'nejméně 30 dnů', '§ 1184'],
        'nikdo-nechce-do-vyboru' => ['§ 1205 odst. 1', '<strong>dvou měsíců</strong>', '§ 160', '§ 165 odst. 1', '§ 1205 odst. 2', '§ 1208 písm. b)'],
    ];

    public function testArticlesRenderWithVerifiedFacts(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (self::FACTS as $slug => $needles) {
            $this->assertSame('2026-12-25', PRUVODCE[$slug][2] ?? '', $slug);
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->view('article', ['title' => PRUVODCE[$slug][0], 'slug' => $slug, 'a' => PRUVODCE[$slug]]);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, $slug . ': ' . $needle);
            }
            $this->assertStringContainsString('Jak s tím pomůže web domu', $html, $slug);
            $this->assertLessThanOrEqual(170, mb_strlen(PLATFORM_SEO_PAGES['/pruvodce/' . $slug][1]), $slug);
            preg_match_all("~url\\('/pruvodce/([a-z-]+)'\\)~", (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php'), $m);
            $this->assertNotEmpty($m[1], $slug);
            foreach ($m[1] as $target) {
                $this->assertArrayHasKey($target, PRUVODCE, $slug . ' → ' . $target);
                $this->assertNotSame($slug, $target);
            }
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    /** Příklad v článku o plánu oprav musí vyjít. */
    public function testRepairPlanExample(): void
    {
        $this->assertSame(16700.0, round((2400000 - 800000) / 96, -2));
        $cena = 2400000 * 1.04 ** 8;
        $this->assertSame([3285000.0, 2485000.0, 25900.0, 1080.0], [round($cena, -3), round($cena - 800000, -3), round(($cena - 800000) / 96, -2), round(($cena - 800000) / 96 / 24, -1)]);
        $this->assertSame(690.0, round(1600000 / 96 / 24, -1));
    }

    /** Hlavní články jsou přes celou šířku a proložené šesti ostatními; žádný článek nechybí ani není dvakrát. */
    public function testMainArticlesAreInterleaved(): void
    {
        $poradi = pruvodce_poradi();
        $this->assertEqualsCanonicalizing(array_diff(array_keys(PRUVODCE), array_keys(PRUVODCE_OBOR)), $poradi);
        foreach (PRUVODCE_HLAVNI as $i => $slug) {
            $this->assertSame($i * 7, array_search($slug, $poradi, true), $slug);
        }
        $ostatni = count($poradi) - count(PRUVODCE_HLAVNI);
        $this->assertSame(0, $ostatni % 3, 'poslední řada seznamu je plná na počítači');
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $html = $this->view('index', []);
        $this->assertSame(count(PRUVODCE_HLAVNI), substr_count($html, 'class="guide-main"'));
        $this->assertSame($ostatni % 2 === 1, str_contains($html, 'guide-lichy'), 'na tabletu lichý poslední článek vyplní celou řadu');
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    public function testSearchAndAiFilesListEveryArticle(): void
    {
        $llms = platform_llms_txt();
        $xml = platform_sitemap_xml();
        $robots = platform_robots_txt();
        foreach (PRUVODCE as $slug => $a) {
            $loc = platform_url('/pruvodce/' . $slug);
            $this->assertStringContainsString('](' . $loc . ')', $llms, $slug);
            $this->assertStringContainsString('<loc>' . $loc . '</loc><lastmod>' . $a[2] . '</lastmod>', $xml, $slug . ': datum ověření článku');
        }
        $this->assertStringNotContainsString('Disallow: /pruvodce', $robots);
    }

    /** Převod s vlastním AI asistentem je zdarma – nesmí se tvrdit, že se platí z kreditu služeb (upřesnění provozovatele 25. 12. 2026). */
    public function testOwnAssistantMigrationIsFree(): void
    {
        $free = ['slug' => 'dum', 'billing' => 1, 'demo' => 0, 'founding' => '', 'paid_until' => '', 'plan' => '', 'trial_ends' => '', 'trial_plan' => '', 'trial_used' => ''];
        $this->assertStringNotContainsString('platí z kreditu', migration_offer_note($free));
        $this->assertStringContainsString('U nás za to nic neplatíte', migration_offer_note($free));
        $this->assertStringNotContainsString('postup krok za krokem a AI se platí', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/billing.php'));
    }

    private function view(string $name, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/' . $name . '.php';
        return (string) ob_get_clean();
    }
}
