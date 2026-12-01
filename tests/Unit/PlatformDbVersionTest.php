<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Rychlé otevření databáze služby: aktuální databáze přeskočí kontroly migrací – konstanta musí sedět s poslední migrací. */
final class PlatformDbVersionTest extends TestCase
{
    public function testConstantMatchesLastMigration(): void
    {
        preg_match_all('~PRAGMA user_version = (\d+);~', (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php'), $m);
        $this->assertSame(max(array_map('intval', $m[1])), PLATFORM_DB_VERSION, 'nová migrace → zvyšte PLATFORM_DB_VERSION');
        $this->assertSame(PLATFORM_DB_VERSION, (int) platform_db()->query('PRAGMA user_version')->fetchColumn());
    }
}
