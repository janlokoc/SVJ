<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Výchozí obsah a názvy webu jsou smyšlené (12/2026): repozitář je veřejný a nesmí obsahovat údaje skutečného domu. */
final class VychoziObsahTest extends TestCase
{
    private function freshDb(): PDO
    {
        require_once dirname(__DIR__, 2) . '/app/seed.php';
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec((string) file_get_contents(dirname(__DIR__, 2) . '/app/schema.sql'));
        return $pdo;
    }

    public function testSingleHouseWebStartsWithFictionalContent(): void
    {
        $pdo = $this->freshDb();
        seed_for($pdo, '');
        $this->assertSame('Zahradní 12, Brno', $pdo->query("SELECT value FROM settings WHERE `key` = 'address'")->fetchColumn());
        $this->assertSame(3, (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn(), 'žádné odkazy na dokumenty cizího webu');
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), 'účet správce vzniká až instalačním kódem');
        foreach ($pdo->query("SELECT email FROM contacts WHERE email <> ''")->fetchAll(PDO::FETCH_COLUMN) as $mail) {
            $this->assertStringEndsWith('@example.cz', $mail);
        }
    }

    public function testMissingNameComesFromTenantListNotFromAnotherHouse(): void
    {
        $orig = setting('site_name');
        $this->assertNotSame('', $orig);
        $row = tenant_row(TENANT);
        try {
            q("DELETE FROM settings WHERE `key` = 'site_name'");
            setting('__reset');
            $this->assertSame($row['name'], site('name'), 'název ze seznamu společenství');
        } finally {
            q("INSERT INTO settings (`key`, value) VALUES ('site_name', ?)", [$orig]);
            setting('__reset');
        }
        $this->assertSame($orig, site('name'));
    }
}
