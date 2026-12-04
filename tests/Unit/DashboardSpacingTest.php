<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Přehled administrace: mezi kartou (Vyzkoušejte, autopilot…) a statistikami je mezera. */
final class DashboardSpacingTest extends TestCase
{
    public function testGapAboveStats(): void
    {
        $this->assertStringContainsString('* + .stat-grid { margin-top: 1.5rem; }', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'));
    }

    /** Karta „Vyzkoušejte“ na přehledu působila jako odkazy na návod – je pryč; o nových funkcích informují Novinky. */
    public function testNoTryCardOnDashboard(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/dashboard.php');
        $this->assertStringNotContainsString('<h2 id="tips-h">Vyzkoušejte</h2>', $src);
        $this->assertStringNotContainsString('feature_tips()', $src);
        $this->assertStringContainsString("url('/admin/novinky')", $src, 'upozornění na novinky zůstává');
    }
}
