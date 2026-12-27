<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Strukturovaná data pro vyhledávače (SEO 12/2026): FAQ z textu stránky, organizace a web na úvodu, seznam a články Průvodce. */
final class StrukturovanaDataTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    public function testFaqTakenFromRenderedQuestions(): void
    {
        $html = '<details class="lp-faq"><summary>Je web <b>zdarma</b>?</summary><p>Ano &amp; bez   karty.</p></details>'
            . '<details class="lp-faq"><summary>Data?</summary><p>Oddělená.</p></details>';
        $ld = platform_faq_ld($html);
        $this->assertSame('FAQPage', $ld['@type']);
        $this->assertCount(2, $ld['mainEntity']);
        $this->assertSame('Je web zdarma?', $ld['mainEntity'][0]['name']);
        $this->assertSame('Ano & bez karty.', $ld['mainEntity'][0]['acceptedAnswer']['text']);
        $this->assertNull(platform_faq_ld('<p>Bez otázek</p>'));
    }

    public function testLandingFaqBecomesStructuredData(): void
    {
        $landing = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        preg_match_all('~<summary>([^<]+)</summary>~', $landing, $m);
        $this->assertGreaterThanOrEqual(4, count($m[1]), 'úvod má časté otázky ve tvaru, který platform_faq_ld přečte');
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString('platform_faq_ld(', $layout);
    }

    public function testHomeHasOrganizationAndWebsite(): void
    {
        $h = platform_seo_head('/', 'Úvod');
        $this->assertStringContainsString('"@type":"Organization"', $h);
        $this->assertStringContainsString('"@type":"WebSite"', $h);
        $this->assertStringNotContainsString('"@type":"Organization","name"', platform_seo_head('/cenik', 'Ceník'));
    }

    public function testGuideIndexListsEveryArticle(): void
    {
        $title = 'Průvodce';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/index.php';
        ob_get_clean();
        $list = array_values(array_filter($GLOBALS['PLATFORM_JSONLD'], fn($l) => $l['@type'] === 'ItemList'))[0];
        $this->assertCount(count(pruvodce_poradi()), $list['itemListElement']);
        $this->assertSame(1, $list['itemListElement'][0]['position']);
        $this->assertStringContainsString('/pruvodce/', $list['itemListElement'][0]['url']);
    }

    public function testArticleHasDatesAndAuthor(): void
    {
        $slug = array_key_first(PRUVODCE);
        $a = PRUVODCE[$slug];
        $title = $a[0];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/article.php';
        ob_get_clean();
        $art = array_values(array_filter($GLOBALS['PLATFORM_JSONLD'], fn($l) => $l['@type'] === 'Article'))[0];
        $this->assertSame($a[2], $art['datePublished']);
        $this->assertSame('Organization', $art['author']['@type']);
        $this->assertStringEndsWith('/pruvodce/' . $slug, $art['url']);
    }
}
