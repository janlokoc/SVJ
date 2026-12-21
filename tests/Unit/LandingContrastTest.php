<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kontrast a zalamování na úvodu a v hlavičce. Styl Glassy (data-ui="glass") zanikl 12/2026 – jeho pojistky už v CSS nejsou. */
final class LandingContrastTest extends TestCase
{
    /** První dlaždice „Šest věcí…“ má bílý text na barvě webu; průsvitný styl, který ji dřív zesvětloval, už neexistuje. */
    public function testHighlightedTileKeepsPrimaryBackground(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.lp-unique li:first-child { background: var(--primary); border-color: var(--primary); color: var(--on-primary); }', $css);
        $this->assertStringNotContainsString('data-ui="glass"', $css, 'styl Glassy zanikl – žádné pravidlo ho nesmí vracet');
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

    /** Aktivní záložka má text v barvě --on-primary na --primary (kontrast variant hlídá LookVariantsTest) a nelepí se na kartu nad sebou. */
    public function testActiveChipReadable(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.chips a[aria-current] { background: var(--primary); border-color: var(--primary); color: var(--on-primary); }', $css);
        $this->assertStringContainsString('.set-tabs { margin: 1rem 0 1.25rem; }', $css);
    }
}
