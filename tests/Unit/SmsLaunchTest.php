<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** 12/2026: SMS zprávy spuštěné pro všechny weby migrací v44 (brána ověřená zkušební SMS). */
final class SmsLaunchTest extends TestCase
{
    public function testMigrationLaunchesSms(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php');
        $this->assertStringContainsString("INSERT INTO platform_settings (key, value) VALUES ('beta_sms', 'on');", $src);
        $this->assertStringContainsString('PRAGMA user_version = 44;', $src);
    }

    public function testLaunchedSmsLeavesPlannedWhenGatewayReady(): void
    {
        $this->assertSame(['sms'], PLANNED_BETA['sms']);
        $this->assertTrue((bool) array_filter(require dirname(__DIR__, 2) . '/app/changelog_data.php', fn($r) => str_contains($r['title'], 'SMS')));
    }
}
