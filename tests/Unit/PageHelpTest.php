<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nápověda k obrazovce administrace (help_for_path, app/views/_page_help.php, odkaz u chybového hlášení). */
final class PageHelpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('help_visible')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
    }

    public function testMatchesFeatureAndArticlesByLongestPath(): void
    {
        $h = help_for_path('/admin/jednotky/stitky');
        $this->assertSame('jednotky', $h['feature']['key']);
        $this->assertSame('stitky-na-zvonky', $h['articles'][0], 'nejpřesnější návod první');
        $this->assertContains('import-z-katastru', $h['articles']);

        $h = help_for_path('/admin/terminy/12/zapis?x=1');
        $this->assertSame('shromazdeni', $h['feature']['key']);
        $this->assertContains('shromazdeni', $h['articles']);

        $this->assertNull(help_for_path('/admin/jednotkyx')['feature'], 'jen celé části adresy');
        // Úvod administrace má návod ke kokpitu; adresa /admin platí jen přesně, jinde se návod nenabízí.
        $this->assertSame(['feature' => null, 'articles' => ['kokpit-vyboru']], help_for_path('/admin'));
        $this->assertNotContains('kokpit-vyboru', help_for_path('/admin/jednotky')['articles']);
        $this->assertNotContains('kokpit-vyboru', help_for_path('/admin/autopilot')['articles']);
        $this->assertSame('kokpit-vyboru', help_for_path('/admin/autopilot/rok?rok=2027')['articles'][0]);
    }

    /** Každá obrazovka z katalogu má nápovědu aspoň v podobě „k čemu je“ – rámeček se ukáže všude. */
    public function testEveryCatalogScreenHasPageHelp(): void
    {
        foreach (catalog_flat() as $it) {
            foreach ($it['admin'] as $p) {
                $this->assertNotNull(help_for_path($p)['feature'], $p);
            }
        }
    }

    public function testErrorsOfferArticleAndOpenBox(): void
    {
        $this->loginAs("admin");
        $GLOBALS['PATH'] = '/admin/jednotky';
        unset($GLOBALS['PAGE_HAD_ERROR']);
        $errors = ['Chybí číslo jednotky.'];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/_errors.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Chybí číslo jednotky.', $html);
        $this->assertStringContainsString('/admin/napoveda/', $html);
        $this->assertTrue($GLOBALS['PAGE_HAD_ERROR']);

        $path = '/admin/jednotky';
        $flash = null;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/_page_help.php';
        $box = (string) ob_get_clean();
        $this->assertStringContainsString('<details class="page-help page-help-err" open>', $box);
        $this->assertStringContainsString('Nepovedlo se?', $box);
        $this->assertStringContainsString('data-report-open', $box);
        unset($GLOBALS['PAGE_HAD_ERROR']);
    }

    /** Oprava: import z katastru vypisoval chybu po svém, takže se nápověda při chybě neotevřela. */
    public function testCadastreImportErrorUsesSharedErrors(): void
    {
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/units_import.php');
        $this->assertStringContainsString("require __DIR__ . '/../_errors.php'", $v);
        $this->assertStringNotContainsString('<div class="flash flash-error">Ve vloženém textu', $v);
    }

    /** Každá stránka pro obyvatele z menu (FEATURES) a z rozšíření má nápovědu; odkazuje jen na veřejné návody. */
    public function testResidentPagesHaveHelp(): void
    {
        $data = (array) require dirname(__DIR__, 2) . '/app/resident_help_data.php';
        $pages = array_merge(...array_map(fn($f) => $f[1], array_values(FEATURES)));
        foreach (array_diff($pages, ['/asistent']) as $p) {
            $this->assertArrayHasKey($p, $data, $p);
        }
        foreach ($data as $p => [$text, $slugs]) {
            $this->assertGreaterThan(20, mb_strlen($text), $p);
            foreach ($slugs as $slug) {
                $this->assertTrue(!empty(HELP[$slug][2]), "$p: návod $slug musí být veřejný");
            }
        }
        $h = help_for_resident('/terminy/5');
        $this->assertStringContainsString('Shromáždění', $h['text']);
        $this->assertNull(help_for_resident('/'));
        $this->assertSame(['upozorneni-do-telefonu'], array_slice(help_for_resident('/muj-ucet')['articles'], 0, 1));
    }
}
