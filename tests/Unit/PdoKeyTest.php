<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Úloha, která jde dům po domu, musí tabulky založit v každém domě, i když předchozí databázi už zavřela. */
final class PdoKeyTest extends TestCase
{
    public function testClosedConnectionNumberIsNeverReused(): void
    {
        $seen = [];
        for ($i = 0; $i < 20; $i++) {
            $pdo = new PDO('sqlite::memory:');
            $this->assertSame(pdo_key($pdo), pdo_key($pdo));
            $seen[] = pdo_key($pdo);
            unset($pdo);
        }
        $this->assertCount(20, array_unique($seen));
    }

    public function testTablesAreCreatedInEveryHouse(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            suprate_ready($pdo);
            $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM supplier_ratings')->fetchColumn());
            unset($pdo);
        }
    }

    public function testModulesDoNotUseReusableNumbers(): void
    {
        foreach ([...glob(dirname(__DIR__, 2) . '/app/*.php'), ...glob(dirname(__DIR__, 2) . '/app/ext/*.php')] as $f) {
            $this->assertStringNotContainsString('spl_object_id($', (string) file_get_contents($f), basename($f));
        }
    }
}
