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
}
