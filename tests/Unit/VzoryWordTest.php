<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Vzory dokumentů ke stažení ve Wordu na webu služby (/vzory). */
final class VzoryWordTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    protected function tearDown(): void
    {
        $GLOBALS['PLATFORM_JSONLD'] = [];
        parent::tearDown();
    }

    /** Soubor ke stažení obsahuje přesně text z náhledu: po úpravě textu se musí spustit tools/vzory/generovat.php. */
    public function testFilesMatchTheTexts(): void
    {
        $files = vzory_word_files();
        $this->assertCount(8, $files);
        foreach ($files as $file => [$name, $blocks]) {
            $path = self::ROOT . '/assets/vzory/' . $file;
            $this->assertFileExists($path);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path, \ZipArchive::CHECKCONS), $file);
            $parts = vzor_docx_parts($name, $blocks);
            $this->assertSame(count($parts), $zip->numFiles, $file);
            foreach ($parts as $p => $xml) {
                $this->assertNotFalse(simplexml_load_string($xml), $file . ' ' . $p . ': platné XML');
                $this->assertSame($xml, $zip->getFromName($p), $file . ': spusťte php tools/vzory/generovat.php');
            }
            $zip->close();
        }
        $this->assertCount(8, glob(self::ROOT . '/assets/vzory/*.docx') ?: [], 'žádný zapomenutý soubor');
    }

    public function testPagesArePublicWithDownloadAndSources(): void
    {
        $this->assertArrayHasKey('/vzory', PLATFORM_SEO_PAGES);
        $this->assertTrue(session_free_page('/vzory'));
        $sitemap = platform_sitemap_xml();
        $llms = platform_llms_txt();
        foreach (VZORY_WORD as $slug => $v) {
            $path = '/vzory/' . $slug;
            $this->assertArrayHasKey($path, PLATFORM_SEO_PAGES);
            $this->assertLessThanOrEqual(170, mb_strlen(PLATFORM_SEO_PAGES[$path][1]), $slug);
            $this->assertLessThanOrEqual(60, mb_strlen($v['seo']), $slug);
            $this->assertTrue(session_free_page($path), $slug);
            $this->assertStringContainsString(platform_url($path) . '</loc><lastmod>' . VZORY_WORD_VERIFIED, $sitemap);
            $this->assertStringContainsString('(' . platform_url($path) . ')', $llms);
            $this->assertArrayHasKey($v['article'], PRUVODCE, $slug);
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/vzory/word', ['title' => $v['seo'], 'slug' => $slug, 'v' => $v]);
            $this->assertStringContainsString('download="' . $v['file'] . '"', $html);
            $this->assertStringContainsString('href="/pruvodce/' . $v['article'] . '"', $html);
            $this->assertStringNotContainsString('**', $html, $slug . ': nezpracované tučné písmo');
            $this->assertMatchesRegularExpression('~§ \d+~u', implode(' ', $v['tips']), $slug . ': odkaz na zákon');
            $this->assertSame(['BreadcrumbList', 'DigitalDocument'], array_column($GLOBALS['PLATFORM_JSONLD'], '@type'));
        }
        $index = $this->renderView('ext/vzory/word_index', ['title' => 'Vzory']);
        $this->assertSame(8, substr_count($index, '<li><a href="'));
    }

    /** Článek průvodce nabízí odpovídající vzor; oznámení o spotřebě se stahuje přímo z článku. */
    public function testArticlesLinkTemplates(): void
    {
        foreach (VZORY_WORD as $slug => $v) {
            $html = $this->renderView('ext/pruvodce/article', ['title' => 'x', 'slug' => $v['article'], 'a' => PRUVODCE[$v['article']]]);
            $this->assertStringContainsString('href="/vzory/' . $slug . '"', $html);
        }
        $a = substr(VZORY_WORD_SPOTREBA['path'], 10);
        $html = $this->renderView('ext/pruvodce/article', ['title' => 'x', 'slug' => $a, 'a' => PRUVODCE[$a]]);
        $this->assertStringContainsString('download="' . VZORY_WORD_SPOTREBA['file'] . '"', $html);
    }

    /** Náležitosti, které chce zákon, ve vzorech nesmí chybět. */
    public function testLegalMinimum(): void
    {
        $text = fn(string $s): string => vzor_docx_document(VZORY_WORD[$s]['blocks']);
        foreach (['Svolal:', 'Zahájil(a):', 'předsedající', 'Usnesení 1', 'Zápis vyhotoven'] as $t) {
            $this->assertStringContainsString($t, $text('zapis-ze-shromazdeni'), '§ 254 odst. 2');
        }
        foreach (['celé přesné znění', 'Podklady:', 'nejméně 15 dnů', 'Den, měsíc a rok', 'vlastnoruční podpis'] as $t) {
            $this->assertStringContainsString($t, $text('hlasovaci-listek-per-rollam'), '§ 1211 a 1212');
        }
        $this->assertStringContainsString('15 dnů', $text('upominka-dluznikovi'), '§ 142a o. s. ř.: nejméně 7 dnů');
        // Bod do programu si vynutí jen vlastníci s více než čtvrtinou hlasů (§ 1207 odst. 3); článek dřív psal „vlastník“.
        $clanek = (string) file_get_contents(self::ROOT . '/app/views/ext/pruvodce/svolani-shromazdeni.php');
        $this->assertStringNotContainsString('Vlastník může požádat o zařazení', $clanek);
        $this->assertStringContainsString('§ 249 odst. 1 a § 1221 odst. 1', $clanek);
    }

    public function testTextIsEscaped(): void
    {
        $this->assertSame('a &lt;b&gt; <strong>c</strong>', vzor_word_inline('a <b> **c**'));
        $this->assertStringContainsString('&lt;b&gt;', vzor_docx_runs('<b>'));
    }

    private function renderView(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require self::ROOT . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
