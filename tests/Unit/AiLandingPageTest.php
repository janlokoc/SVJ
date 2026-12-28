<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Stránka služby /umela-inteligence: v mapě stránek (indexace), odkazy z úvodu, Funkcí a patičky, pravdivé ceny z nastavení. */
final class AiLandingPageTest extends TestCase
{
    public function testIndexedAndLinked(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertContains('umela-inteligence', PLATFORM_PATHS);
        $this->assertArrayHasKey('/umela-inteligence', PLATFORM_SEO_PAGES);
        $this->assertStringContainsString('/umela-inteligence</loc>', platform_sitemap_xml());
        $this->assertStringContainsString("\$PATH === '/umela-inteligence'", (string) file_get_contents($root . '/app/ext/site_pricing.php'));
        foreach (['/app/views/platform/landing.php', '/app/views/platform/features.php', '/app/views/platform/site_layout.php'] as $f) {
            $this->assertStringContainsString("url('/umela-inteligence')", (string) file_get_contents($root . $f), $f);
        }
    }

    public function testPageContent(): void
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>', $html);
        $this->assertStringContainsString('AI navrhuje, výbor schvaluje', $html);
        $this->assertStringContainsString('nepoužívá se k trénování', $html);
        $this->assertStringContainsString('platí se podle spotřeby', $html, 'AI není v ceně edice – podle spotřeby z kreditu');
        $this->assertStringContainsString('Vyvážený asi', str_replace("\u{a0}", ' ', $html), 'srovnání modelů s cenou');
        $this->assertStringNotContainsString('style="', $html);
    }

    /** Rozhodnutí provozovatele 28. 12. 2026: nepopisovat, co AI umí, ale jaký problém řeší a s čím pomůže – u každé položky obojí. */
    public function testEachItemStartsWithProblemThenHelp(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php');
        preg_match_all('~<li><h3>[^<]+</h3><p>[^<]+</p><p><strong>S čím pomůže:</strong> [^<]+</p></li>~u', $src, $m);
        $this->assertCount(8, $m[0]);
        $this->assertSame(8, substr_count($src, '<li><h3>'), 'žádná položka bez problému');
        foreach (['/app/views/ext/pricing/ai.php', '/app/views/platform/features.php'] as $f) {
            $this->assertDoesNotMatchRegularExpression('~Co AI (ve webu domu )?umí~u', (string) file_get_contents(dirname(__DIR__, 2) . $f), $f);
        }
    }
}
