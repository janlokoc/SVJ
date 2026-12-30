<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Veřejná kalkulačka ceny servisu výtahu (/cena-servisu-vytahu). */
final class KalkulackaVytahTest extends TestCase
{
    private function calc(array $get): ?array
    {
        return kvy_result(kvy_input($get));
    }
    private function page(array $get, bool $open = true): string
    {
        $in = kvy_input($get);
        $r = kvy_result($in);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/kalkulacka/vytah.php';
        return (string) ob_get_clean();
    }

    public static function amounts(): array
    {
        return [['1500', 1500.0], ['1 500', 1500.0], ["1\u{a0}500 Kč", 1500.0], ['1.500', 1500.0], ['1500,-', 1500.0], ['1 500,- Kč', 1500.0], ['1 499,50', 1499.5], ['1.234.567,50', 1234567.5], ['1499.5', 1499.5],
            ['', null], ['0', null], ['-5', null], ['moc', null], ['1e999', null], ['NAN', null]];
    }
    #[DataProvider('amounts')]
    public function testAmountAsPeopleWriteIt(string $in, ?float $out): void
    {
        $this->assertSame($out, kvy_amount($in));
    }

    public function testPriceIsPerLiftMonthWithoutVat(): void
    {
        $this->assertNull($this->calc([]));
        $this->assertEquals(2500, $this->calc(['cena' => '2500'])['price']);
        $this->assertEquals(1500, $this->calc(['cena' => '10890', 'za' => 'ctvrtleti', 'vytahu' => '2', 'dph' => '21'])['price'], '10 890 / 3 / 2 / 1,21');
        $this->assertEquals(1000, $this->calc(['cena' => '13440', 'za' => 'rok', 'dph' => '12'])['price']);
        $this->assertEquals(1000, $this->calc(['cena' => '6000', 'za' => 'pololeti'])['price']);
    }

    public function testBandsMatchTheSample(): void
    {
        $band = fn(int $kc) => $this->calc(['cena' => (string) $kc])['band'];
        $this->assertSame(['levna', 'obvykla', 'obvykla', 'draha'], array_map($band, [HLP_VYTAH['q1'] - 1, HLP_VYTAH['q1'], HLP_VYTAH['q3'], HLP_VYTAH['q3'] + 1]));
        $this->assertSame(['divna', 'divna'], array_map($band, [KVY_ODD[0] - 1, KVY_ODD[1] + 1]));
        $r = $this->calc(['cena' => '5000', 'vytahu' => '2']);
        $this->assertEquals([2500, (2500 - HLP_VYTAH['median']) * 24], [$r['price'], $r['year']]);
        $this->assertSame(count(array_filter(kvy_prices(), fn($p) => $p < 2500)), $r['below']);
        $this->assertCount(HLP_VYTAH['n'], kvy_prices());
    }

    public function testCountSentenceIsCzech(): void
    {
        $this->assertSame('Z 30 cen ve srovnání není nižší žádná.', kvy_below_text(0));
        $this->assertSame('Z 30 cen ve srovnání je nižší jedna.', kvy_below_text(1));
        $this->assertSame('Z 30 cen ve srovnání jsou nižší 3.', kvy_below_text(3));
        $this->assertSame('Z 30 cen ve srovnání je nižších 27.', kvy_below_text(27));
        $this->assertSame('Všech 30 cen ve srovnání je nižších.', kvy_below_text(30));
    }

    public function testBadInputIsExplainedAndEscaped(): void
    {
        $this->assertSame('cena', $this->calc(['cena' => 'moc'])['field']);
        foreach (['0', '51', '1.5', '-1', 'x'] as $n) {
            $this->assertSame('vytahu', $this->calc(['cena' => '1500', 'vytahu' => $n])['field'], $n);
        }
        $this->assertSame(['cena' => '', 'za' => 'mesic', 'vytahu' => '1', 'dph' => '0'], kvy_input(['cena' => ['x'], 'za' => 'stoleti', 'vytahu' => ['1'], 'dph' => '99']));
        $html = $this->page(['cena' => '"><script>x', 'vytahu' => '"><b>']);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('"><b>', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        // Odeslání míří na #vysledek: při chybě to musí být formulář s hlášením, jinak by hláška zůstala nad obrazovkou.
        $this->assertMatchesRegularExpression('/<form[^>]* id="vysledek"/', $html);
        $this->assertSame(1, substr_count($html, 'id="vysledek"'));
        $this->assertDoesNotMatchRegularExpression('/<form[^>]* id="vysledek"/', $this->page(['cena' => '1500']));
    }

    public function testPageSaysSampleIsSmallAndPromisesNothing(): void
    {
        foreach ([[], ['cena' => '1500'], ['cena' => '3000', 'vytahu' => '2'], ['cena' => '500']] as $get) {
            $html = $this->page($get);
            $this->assertStringContainsString('Je to malý vzorek, ne ceník.', $html);
            $this->assertStringContainsString(HLP_VYTAH['n'] . ' cen z ' . HLP_VYTAH['contracts'] . ' smluv', $html);
            $this->assertDoesNotMatchRegularExpression('/ušetř|úspor/iu', $html);
            $this->assertSame(HLP_VYTAH['n'], substr_count($html, '<circle'));
            $this->assertStringNotContainsString('style=', $html);
        }
        $high = $this->page(['cena' => '3000']);
        $this->assertStringContainsString('Není to důkaz, že přeplácíte.', $high);
        $this->assertStringContainsString('ročně o ' . modf_money((3000 - HLP_VYTAH['median']) * 12) . ' víc', $high);
        $this->assertStringContainsString('(mimo graf)', $this->page(['cena' => '6000']));
        $odd = $this->page(['cena' => '30000']);
        $this->assertStringContainsString('Zkontrolujte, zda sedí období', $odd);
        $this->assertStringNotContainsString('class="kvy-vy"', $odd);
        foreach (array_keys(HLP_VYTAH_CENY) as $id) {
            $this->assertStringContainsString('https://smlouvy.gov.cz/smlouva/' . $id . '"', $high);
        }
        $this->assertStringContainsString('/registrace', $high);
        $this->assertStringNotContainsString('/registrace', $this->page([], false), 'zavřená registrace se nenabízí');
    }

    public function testPageIsReachableAndListed(): void
    {
        $p = '/cena-servisu-vytahu';
        $this->assertContains(ltrim($p, '/'), PLATFORM_PATHS, 'adresu si nesmí zabrat web domu');
        $this->assertLessThanOrEqual(170, mb_strlen(PLATFORM_SEO_PAGES[$p][1]));
        $this->assertStringContainsString(HLP_VYTAH['n'] . ' cenami', PLATFORM_SEO_PAGES[$p][1]);
        $this->assertStringContainsString(platform_url($p), platform_sitemap_xml());
        $this->assertStringContainsString(platform_url($p), platform_llms_txt());
        $this->assertTrue(session_lazy_ok(true, 'GET', $p, false, ''));
        $this->assertContains($p, SHOP_SITE_PATHS, 'nabízí edice, v aplikaci pro iPhone se neukazuje');
    }
}
