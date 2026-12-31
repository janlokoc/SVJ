<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Úvod webu služby (rozhodnutí provozovatele 12/2026): hlavní sdělení je „web pro výbory zdarma“ a zákonné povinnosti
 * výboru jsou v koláži funkcí označené znakem §, dřív než placené edice. Stejné sdělení nese titulek a popis pro vyhledávače.
 */
final class UvodZdarmaTest extends TestCase
{
    public function testFreeDutiesAreListedWithLawAndAreInFreeEdition(): void
    {
        $d = landing_free_duties();
        $this->assertCount(7, $d);
        foreach ($d as [$what, $when, $law, $web, $link]) {
            $this->assertMatchesRegularExpression('~§ \d+~u', $law, $what);
            $this->assertNotSame('', trim($when) . trim($web), $what);
        }
        // Obrazovky, o které se výčet opírá, nesmí patřit placené edici.
        foreach (['/admin/revize', '/admin/zapis-v-rejstriku', '/admin/stavebni-rizeni', '/admin/shromazdeni', '/admin/odecty', '/admin/vyuctovani', '/admin/co-je-potreba'] as $path) {
            foreach (PLAN_FEATURES as $key => $f) {
                if ($f[3] !== null && preg_match($f[3], $path)) {
                    $this->fail($path . ' je v placené edici (' . $key . '), na úvodu je uvedená jako zdarma');
                }
            }
        }
        $this->assertTrue(true);
    }

    public function testLandingLeadsWithFreeAndPaidEditionsComeLater(): void
    {
        $root = dirname(__DIR__, 2);
        $src = (string) file_get_contents($root . '/app/views/platform/landing.php');
        $this->assertStringContainsString('<section class="uv-hero">', $src);
        $hero = substr($src, strpos($src, '<section class="uv-hero">'), strpos($src, 'id="zacatek"') - strpos($src, '<section class="uv-hero">'));
        $this->assertStringContainsString('<h1>Výbor děláte po práci. <span>Web Vám pomůže zdarma.</span></h1>', $hero);
        $this->assertStringContainsString('Proč je to zdarma?', $hero);
        $this->assertStringContainsString('Pohlídá zákonné povinnosti výboru', $src);
        $this->assertStringContainsString('Proč je to zdarma?', $src);
        $this->assertStringContainsString('Provoz platí domy', $src);
        $this->assertStringNotContainsString('hobby', $src, 'slovo „hobby“ na úvodu není (rozhodnutí provozovatele 12/2026)');
        $this->assertStringNotContainsString("EDITIONS['standard']", $hero, 'placené edice až v ceníku');
        $this->assertStringNotContainsString('edition_price(', $hero);
        $this->assertLessThan(strpos($src, 'id="cenik"'), strpos($src, "_kolaz.php"), 'označené povinnosti jsou nad ceníkem');
        $this->assertStringNotContainsString('landing_free_duties()', $src, 'samostatný oddíl povinností na úvodu není (rozhodnutí provozovatele 31. 12. 2026)');
    }

    /** Žádná povinnost z úvodu nezmizela: každá má v koláži funkci z katalogu, nebo vlastní štítek; označené funkce jsou ve všech edicích. */
    public function testEveryDutyIsMarkedInTheCollage(): void
    {
        $marked = array_merge(array_values(LANDING_DUTY_FEATURES), [LANDING_DUTY_EXTRA[0]]);
        $this->assertEqualsCanonicalizing(array_column(landing_free_duties(), 0), $marked);
        $this->assertContains(LANDING_DUTY_EXTRA[1], array_column(landing_free_duties(), 4));
        $cat = array_column(catalog_flat(true), null, 'key');
        foreach (LANDING_DUTY_FEATURES as $key => $what) {
            $this->assertArrayHasKey($key, $cat, $what);
            $this->assertArrayNotHasKey('plan', $cat[$key], $what . ': úvod slibuje zdarma');
            $this->assertNotNull(catalog_more($cat[$key]), $what . ' vede na článek');
        }
    }

    public function testSearchResultSaysFreeForBoardsAndNamesDuties(): void
    {
        $h = platform_seo_head('/', 'x');
        $this->assertMatchesRegularExpression('~name="description" content="Web pro výbor SVJ zdarma[^"]*zákonné povinnosti výboru[^"]*shromáždění[^"]*vyúčtování služeb~u', $h);
        $this->assertStringNotContainsString('{ceny}', $h);
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString("'Web pro SVJ zdarma: zákonné povinnosti výboru na jednom místě · '", $layout);
    }
}
