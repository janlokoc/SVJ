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

    /** Oprava: ve formuláři jednotky bylo pole Plocha posunuté dolů vedle podílu s procenty pod polem. */
    public function testUnitFormRowAlignsTop(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('<div class="form-row form-row-top">' . "\n      <label>Spoluvlastnický podíl", (string) file_get_contents($root . '/app/views/admin/unit_form.php'));
        $this->assertStringContainsString('.form-row-top { align-items: start; }', (string) file_get_contents($root . '/assets/style.css'));
    }

    /** Oprava: dlouhý název domu bez mezer rozšířil stránku na telefonu (vodorovné posouvání). */
    public function testLongHouseNameWraps(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.brand-text strong { overflow-wrap: anywhere; }', $css);
        // Oprava: s nezalomitelným názvem (nowrap) se zúžená značka překrývala s menu na tabletu.
        $this->assertDoesNotMatchRegularExpression('/\.brand-text strong \{ white-space: nowrap/', $css);
        $this->assertStringNotContainsString(', .brand-text strong { white-space: nowrap; }', $css);
    }

    /** Oprava: dlouhý název domu přetékal přes menu a účet na šířkách tabletu a notebooku. */
    public function testHeaderFitsLongHouseName(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('@media (min-width: 1101px) { .brand { max-width: clamp(9.5rem, 18vw, 24rem); flex: 0 0 auto; } }', $css);
        $this->assertStringContainsString('@media (min-width: 1101px) and (max-width: 1500px) { .user-link .user-id { display: none; } }', $css);
    }

    /** Oprava: aktivní záložka v Nastavení služby (konzole) měla ve skleněném vzhledu bílý text na světlém podkladu a lepila se na kartu nad sebou. */
    public function testActiveChipReadableInGlass(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertSame(2, substr_count($css, 'html[data-ui="glass"] .chips a[aria-current] { background: var(--primary);'));
        $this->assertGreaterThan(strpos($css, '.planned li, .lp-unique li, .chips a) {'), strpos($css, 'html[data-ui="glass"] .chips a[aria-current]'));
        $this->assertStringContainsString('.set-tabs { margin: 1rem 0 1.25rem; }', $css);
    }
}
