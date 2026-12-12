<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #2: katalog zákonných revizí – založení s lhůtou podle MMR, bez duplicit, dopočet příštího termínu. */
final class RevizeKatalogTest extends TestCase
{
    public function testCatalogShapeAndSource(): void
    {
        $c = revize_catalog();
        $this->assertGreaterThanOrEqual(12, count($c));
        foreach ($c as $k => [$group, $title, $months, $rule]) {
            $this->assertNotSame('', $group, $k);
            $this->assertIsInt($months);
            $this->assertGreaterThan(0, $months, $k);
            $this->assertNotSame('', $rule, $k);
        }
        $this->assertSame(60, $c['elektro'][2]);
        $this->assertSame(12, $c['hasicak'][2]);
        $this->assertStringStartsWith('https://mmr.gov.cz/', REVIZE_CATALOG_SOURCE);
    }

    public function testAddFromCatalog(): void
    {
        q("DELETE FROM maintenance WHERE title IN ('Revize elektroinstalace (společné prostory)', 'Kontrola hasicích přístrojů')");
        $this->assertSame(2, revize_catalog_add(['elektro', 'hasicak', 'neexistuje', 'elektro'], ['elektro' => '2024-03-01', 'hasicak' => '2099-01-01']));
        $e = one("SELECT * FROM maintenance WHERE title = 'Revize elektroinstalace (společné prostory)'");
        $this->assertSame('2029-03-01', $e['next_date']);
        $this->assertSame(60, (int) $e['interval_months']);
        $this->assertStringContainsString('ČSN 33 1500', $e['note']);
        $h = one("SELECT * FROM maintenance WHERE title = 'Kontrola hasicích přístrojů'");
        $this->assertNull($h['last_date'], 'datum v budoucnu se nebere');
        $this->assertNull($h['next_date']);
        $before = (int) val('SELECT COUNT(*) FROM maintenance');
        $this->assertSame(0, revize_catalog_add(['elektro'], []));
        $this->assertSame($before, (int) val('SELECT COUNT(*) FROM maintenance'), 'podruhé se nezaloží');
    }

    public function testRoutesAdminOnlyAndLinked(): void
    {
        $root = dirname(__DIR__, 2);
        $r = (string) file_get_contents($root . '/app/ext/routes_revkatalog.php');
        $this->assertSame(4, substr_count($r, 'require_admin()'), 'katalog (GET, POST) , profil domu a pasport domu');
        $this->assertStringContainsString("url('/admin/revize/katalog')", (string) file_get_contents($root . '/app/views/admin/crud_list.php'));
    }
}
