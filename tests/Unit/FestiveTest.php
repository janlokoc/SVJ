<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Vánoční vzhled webu domu: výbor zapne, jen 1. 12. – 6. 1., návštěvník si vypne v patičce. */
final class FestiveTest extends TestCase
{
    protected function tearDown(): void
    {
        q("DELETE FROM settings WHERE `key` = 'site_festive'");
        setting('__reset');
        unset($_COOKIE['svj_festive']);
        parent::tearDown();
    }

    public function testPeriodAndSwitches(): void
    {
        $this->assertTrue(festive_period('2026-12-01'));
        $this->assertTrue(festive_period('2027-01-06'));
        $this->assertFalse(festive_period('2027-01-07'));
        $this->assertFalse(festive_period('2026-11-30'));
        q("DELETE FROM settings WHERE `key` = 'site_festive'");
        setting('__reset');
        $this->assertFalse(festive_on('2026-12-24'), 'výchozí stav: vypnuto');
        q("INSERT INTO settings (`key`, value) VALUES ('site_festive', '1')");
        setting('__reset');
        $this->assertTrue(festive_on('2026-12-24'));
        $this->assertFalse(festive_on('2027-02-01'), 'mimo období nic');
        $_COOKIE['svj_festive'] = 'off';
        $this->assertFalse(festive_on('2026-12-24'), 'návštěvník si vypnul');
        $this->assertTrue(festive_available('2026-12-24'), 'přepínač v patičce zůstává');
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("'site_glass', 'site_festive', 'meeting_negative'];", (string) file_get_contents($root . '/app/house_settings_lib.php'), 'ukládá se jako zaškrtávátko');
        $this->assertStringContainsString('vanoce|bez-ozdob', (string) file_get_contents($root . '/index.php'));
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce) { .festive-lights i, .festive-chain i, .festive-snow::before, .festive-snow::after { animation: none; }', $css);
        $this->assertStringContainsString('pointer-events: none', $css);
        $this->assertStringContainsString('.festive-lights i:nth-child(n+25) { display: none; }', $css, 'nejvýš 24 světýlek – řídce');
    }
}
