<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Volná místa na webu služby (12/2026): oddíly mají jedno společné odsazení (--sec) a krátká poznámka nebo
 * samotná tlačítka nesmí být vlastním oddílem – jinak mezi nimi vznikají pruhy prázdného místa.
 */
final class RytmusMezerTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testSectionsUseSharedSpacing(): void
    {
        $css = (string) file_get_contents(self::root() . '/assets/style.css');
        $this->assertMatchesRegularExpression('/--sec:\s*clamp\(/', $css);
        foreach (['.lpx-section { padding: var(--sec) 0;', '.lp-section { padding-block: calc(var(--sec) * .6); }', '.area-hero { padding: var(--sec) 0; }',
            '.lpx-row + .lpx-row { margin-top: var(--sec); }', 'padding: var(--sec) 0; }'] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
        // Žádný oddíl webu služby si nenastavuje vlastní velké odsazení (přes 3,5 rem) mimo společnou proměnnou.
        preg_match_all('/^\.(?:lp|lpx|area)-[a-z-]*(?:section|hero|cta)[^{\n]*\{[^}\n]*padding(?:-block)?:\s*clamp\([^;]*?(\d+(?:\.\d+)?)rem\)/m', $css, $m, PREG_SET_ORDER);
        foreach ($m as $hit) {
            $this->assertLessThanOrEqual(3.5, (float) $hit[1], $hit[0]);
        }
    }

    public function testLoneNoteOrButtonsAreNotTheirOwnSection(): void
    {
        $root = self::root() . '/app/views';
        $files = array_merge(glob($root . '/platform/*.php') ?: [], glob($root . '/ext/*/*.php') ?: []);
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $html = (string) file_get_contents($file);
            if (!str_contains($html, 'lp-section')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('~<section class="[^"]*lp-section[^"]*"[^>]*>\s*<p class="lpx-partner-note"[^>]*>(?:(?!</p>).)*</p>\s*</section>~s', $html, basename($file) . ': poznámka jako samostatný oddíl');
            $this->assertDoesNotMatchRegularExpression('~<section class="[^"]*lp-section[^"]*"[^>]*>\s*<div class="actions[^"]*">(?:(?!</div>).)*</div>\s*</section>~s', $html, basename($file) . ': tlačítka jako samostatný oddíl');
        }
        $features = (string) file_get_contents($root . '/platform/features.php');
        $this->assertSame(1, substr_count($features, 'lp-outro'));
        $this->assertStringContainsString('id="ai-stranka"', $features);
        $this->assertStringContainsString('id="spotreba"', $features);
    }
}
