<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Velká čísla v dlaždicích přehledu nesmí přetéct z dlaždice (Fond oprav 1,84 mil. Kč na tabletu). */
final class StatFitTest extends TestCase
{
    public function testStatNumberIsClippedAndShrunkToFit(): void
    {
        $root = dirname(__DIR__, 2);
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertMatchesRegularExpression('~\.stat\s*\{\s*min-width:\s*0;~', $css);
        $this->assertMatchesRegularExpression('~\.stat-num\s*\{[^}]*white-space:\s*nowrap[^}]*overflow:\s*hidden~', $css);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("querySelectorAll('.stat-num, .dsh-kpi-num')", $js);
        // Stav domu v číslech (12/2026 přetékal znovu, jiná dlaždice): číslo se ořízne a zmenší podle šířky dlaždice.
        $this->assertMatchesRegularExpression('~\.dsh-kpi\s*\{\s*container-type:\s*inline-size;~', $css);
        $this->assertMatchesRegularExpression('~\.dsh-kpi-num\s*\{[^}]*\d+cqi\)[^}]*white-space:\s*nowrap[^}]*overflow:\s*hidden~', $css);
        $this->assertStringContainsString('el.scrollWidth > el.clientWidth', $js);
    }
}
