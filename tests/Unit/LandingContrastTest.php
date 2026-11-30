<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Oprava: první dlaždice „Šest věcí…“ (bílý text) byla ve skleněném vzhledu na světlém podkladu nečitelná. */
final class LandingContrastTest extends TestCase
{
    public function testHighlightedTileKeepsDarkBackgroundInGlassUi(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.lp-unique li:first-child { background: var(--primary);', $css);
        $this->assertSame(2, substr_count($css, 'html[data-ui="glass"] .lp-unique li:first-child { background:'), 'sklo i omezená průhlednost');
        // Pravidlo pro dlaždici musí být až za obecným skleněným pravidlem (jinak ho přebije).
        $this->assertGreaterThan(strpos($css, '.edition, .planned li, .lp-unique li, .chips a) {'), strpos($css, 'html[data-ui="glass"] .lp-unique li:first-child'));
    }
}
