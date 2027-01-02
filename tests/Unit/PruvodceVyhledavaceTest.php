<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Průvodce a vyhledávače: krátké titulky, propojení článků mezi sebou, fotka při sdílení a hlášení nových článků. */
final class PruvodceVyhledavaceTest extends TestCase
{
    public function testTitulekVeVysledcichHledaniSeNeuriznePredNazvemSluzby(): void
    {
        foreach (array_keys(PRUVODCE) as $slug) {
            $this->assertLessThanOrEqual(60, mb_strlen(pruvodce_titulek($slug)), "Titulek článku $slug je delší než 60 znaků, doplňte kratší do PRUVODCE_TITULEK");
        }
        $this->assertSame([], array_diff(array_keys(PRUVODCE_TITULEK), array_keys(PRUVODCE)), 'Titulek pro neexistující článek');
        $this->assertSame(count(PRUVODCE), count(array_unique(array_map('pruvodce_titulek', array_keys(PRUVODCE)))), 'Dva články se stejným titulkem');
    }

    public function testKazdyClanekOdkazujeNaDalsiClankyTehozOboru(): void
    {
        $this->assertSame([], array_diff(array_keys(PRUVODCE_SOUVISI), array_keys(PRUVODCE)));
        foreach (array_keys(PRUVODCE) as $slug) {
            $souvisi = pruvodce_souvisi($slug);
            $this->assertCount(pruvodce_obor($slug) === '' ? 3 : 2, $souvisi, "Související články u $slug (PRUVODCE_SOUVISI)");
            $this->assertNotContains($slug, $souvisi);
            $this->assertSame($souvisi, array_values(array_unique($souvisi)));
            foreach ($souvisi as $dalsi) {
                $this->assertArrayHasKey($dalsi, PRUVODCE);
                $this->assertSame(pruvodce_obor($slug), pruvodce_obor($dalsi), "$slug a $dalsi jsou z jiných oborů");
            }
        }
    }

    public function testNaKazdyClanekVedeOdkazAsponZJednohoJinehoClanku(): void
    {
        $odkazane = array_merge(...array_map('pruvodce_souvisi', array_keys(PRUVODCE)));
        $this->assertSame([], array_values(array_diff(array_keys(PRUVODCE), $odkazane)), 'Články, na které žádný jiný článek neodkazuje');
    }

    public function testClanekMaPriSdileniVlastniFotku(): void
    {
        $hlava = platform_seo_head('/pruvodce/havarie-v-dome', 'Havárie v domě');
        $foto = pruvodce_foto('havarie-v-dome');
        $this->assertStringContainsString('<meta property="og:image" content="' . platform_url('/assets/pruvodce/havarie-v-dome.jpg') . '">', $hlava);
        $this->assertStringContainsString('<meta property="og:image:width" content="' . $foto['width'] . '">', $hlava);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $hlava);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $hlava);
        $this->assertStringContainsString('<meta property="og:image" content="' . platform_url('/assets/' . SHARE_IMAGE[0]) . '">', platform_seo_head('/pruvodce', 'Průvodce'), 'seznam článků má společný obrázek');
    }

    public function testStrankaClankuMaFotkuVDatechASouvisejiciClanky(): void
    {
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $slug = 'havarie-v-dome';
        $a = PRUVODCE[$slug];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/article.php';
        $html = (string) ob_get_clean();
        $this->assertSame(platform_url('/assets/pruvodce/havarie-v-dome.jpg'), $GLOBALS['PLATFORM_JSONLD'][0]['image']);
        foreach (pruvodce_souvisi($slug) as $dalsi) {
            $this->assertStringContainsString('href="' . url('/pruvodce/' . $dalsi) . '"', $html);
        }
        $this->assertDoesNotMatchRegularExpression('~<figure class="guide-foto"><img[^>]*loading="lazy"~', $html, 'úvodní fotka je vidět hned, nesmí se načítat až dodatečně');
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    public function testNovyClanekSePoNasazeniNahlasiVyhledavacum(): void
    {
        $yml = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/nasazeni.yml');
        $this->assertSame(1, preg_match("~grep -qE '(\^app/[^']+)'~", $yml, $m));
        foreach (['app/views/ext/pruvodce/havarie-v-dome.php', 'app/ext/pruvodce_lib.php', 'app/views/platform/landing.php'] as $soubor) {
            $this->assertMatchesRegularExpression('~' . $m[1] . '~', $soubor);
        }
        $this->assertDoesNotMatchRegularExpression('~' . $m[1] . '~', 'app/views/admin/dashboard.php');
    }
}
