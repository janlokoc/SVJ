<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Šest článků z 30. 12. 2026: zápis, plná moc, domovní řád a hluk, kamery, úvěr, vodoměry. Tvrzení z předpisů, fotky, vnitřní odkazy a příklad výpočtu. */
final class PruvodceShromazdeniAPravidlaTest extends TestCase
{
    private const FACTS = [
        'zapis-ze-shromazdeni' => ['§ 1221 odst. 1', '§ 254 odst. 1', '§ 254 odst. 2', '<strong>do 30 dnů</strong>', '§ 1206 odst. 2', '§ 1209 odst. 1', '<strong>tří měsíců</strong>', '§ 158a odst. 1'],
        'plna-moc-na-shromazdeni' => ['26 Cdo 1657/2018', '26 Cdo 1051/2019', '26 Cdo 1859/2019', '§ 441 odst. 2', '§ 1185 odst. 2', '§ 437 odst. 1', '§ 438', '§ 159 odst. 2', 'rozhodnutí soudu jsme nenašli'],
        'domovni-rad-a-hluk' => ['§ 1200 odst. 2 písm. f)', '§ 1176', 'od 22 do 6 hodin', '10 000 Kč', '15 000 Kč', '§ 1013 odst. 1', '§ 1184 odst. 2', 'nejméně 30 dnů', 'Nespoléhejte na to'],
        'kamery-v-bytovem-dome' => ['čl. 6 odst. 1 písm. f)', '<strong>před zapnutím</strong>', '<strong>do 72 hodin</strong>', '1,5 až 2 metry', '§ 13 nařízení vlády', '26 Cdo 2139/2026', 'čl. 28 a 30'],
        'uver-na-opravu-domu' => ['§ 1208 písm. f) bod 3', '§ 1208 písm. f) bod 4', '§ 14 odst. 2', '§ 1194 odst. 2', '26 Cdo 1432/2019', '250 000 Kč', '750 000 Kč', '125 000 Kč', 'jen předpoklad'],
        'vodomery-na-dalkovy-odecet' => ['§ 7 odst. 11', '§ 7a odst. 3', '§ 7a odst. 4', '§ 7 odst. 12', '<strong>5 let</strong>', '8 let', '§ 11 odst. 1', '§ 6 písm. d)', '1 000 Kč v průměru', '200 000 Kč', '1 000 000 Kč'],
    ];

    public function testArticlesRenderWithVerifiedFacts(): void
    {
        $root = dirname(__DIR__, 2);
        $texty = [];
        foreach (array_keys(PRUVODCE) as $slug) {
            $texty[$slug] = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
        }
        foreach (self::FACTS as $slug => $needles) {
            $this->assertSame('2026-12-30', PRUVODCE[$slug][2] ?? '', $slug);
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->article($slug);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, $slug . ': ' . $needle);
            }
            $this->assertStringContainsString('Jak s tím pomůže web domu', $html, $slug);
            $this->assertNotNull(pruvodce_foto($slug), $slug . ': úvodní fotka');
            $this->assertLessThanOrEqual(170, mb_strlen(PLATFORM_SEO_PAGES['/pruvodce/' . $slug][1] ?? str_repeat('x', 200)), $slug);
            $odjinud = array_filter($texty, fn($t, $s) => $s !== $slug && str_contains($t, "url('/pruvodce/" . $slug . "')"), ARRAY_FILTER_USE_BOTH);
            $this->assertNotEmpty($odjinud, $slug . ': vede na něj odkaz z textu jiného článku');
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    /** Příklad v článku o úvěru musí vyjít: 3 000 000 Kč, 24 bytů, 15 let, 5 % ročně. */
    public function testLoanExample(): void
    {
        $r = 0.05 / 12;
        $splatka = 3000000 * $r / (1 - (1 + $r) ** -180);
        $this->assertSame([23700.0, 990.0, 1270000.0], [round($splatka, -2), round($splatka / 24, -1), round($splatka * 180 - 3000000, -4)]);
        $this->assertSame([16700.0, 690.0, 125000.0], [round(3000000 / 180, -2), round(3000000 / 180 / 24, -1), 3000000 / 24.0]);
    }

    /** Ve vzoru zápisu musí součet hlasů u každého usnesení odpovídat přítomným. */
    public function testMinutesSampleAddsUp(): void
    {
        $t = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/zapis-ze-shromazdeni.php');
        $this->assertSame(2, preg_match_all('/Pro ([\d,]+) %, proti ([\d,]+) %, zdrželi se ([\d,]+) %/u', $t, $m, PREG_SET_ORDER));
        foreach ($m as $h) {
            $this->assertEqualsWithDelta(68.4, array_sum(array_map(fn($x) => (float) str_replace(',', '.', $x), array_slice($h, 1))), 0.001);
        }
    }

    private function article(string $slug): string
    {
        $title = PRUVODCE[$slug][0];
        $a = PRUVODCE[$slug];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/article.php';
        return (string) ob_get_clean();
    }
}
