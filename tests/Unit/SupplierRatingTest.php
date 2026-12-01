<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #16: hodnocení dodavatelů a sdílení mezi domy (jen IČO, název, obor, hodnocení; bez údaje o domu). */
final class SupplierRatingTest extends TestCase
{
    public function testIco(): void
    {
        $this->assertTrue(suprate_ico_ok('25596641'));
        $this->assertTrue(suprate_ico_ok('00006947'));
        $this->assertFalse(suprate_ico_ok('25596642'));
        $this->assertFalse(suprate_ico_ok('1234'));
    }

    public function testShareAndRecommend(): void
    {
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Výtahy Test s.r.o.', 'výtahy', '', '', '')");
        $id = (int) db()->lastInsertId();
        try {
            $this->assertNotEmpty(suprate_save($id, ['ico' => '', 'score' => 5, 'shared' => 1]), 'Bez IČO nejde sdílet.');
            $this->assertSame([], suprate_save($id, ['ico' => '25596641', 'score' => 4, 'on_time' => 1, 'shared' => 1]));
            $shared = pq('SELECT * FROM shared_supplier_ratings WHERE tenant = ?', [TENANT])->fetchAll();
            $this->assertCount(1, $shared);
            $this->assertSame('výtahy', $shared[0]['field']);
            $this->assertArrayNotHasKey('phone', $shared[0], 'Kontakty se nesdílí.');
            // Vlastní dům se v doporučeních nepočítá, jiný dům ano (jen existující domy).
            $this->assertSame([], array_filter(suprate_recommendations('výtah'), fn($r) => $r['ico'] === '25596641'));
            pq("INSERT OR REPLACE INTO shared_supplier_ratings (tenant, ico, name, field, score, on_time, updated_at) VALUES ('neexistuje', '25596641', 'X', 'výtahy', 1, 2, '2026-01-01')");
            $this->assertSame([], array_filter(suprate_recommendations('', 'jiny'), fn($r) => $r['name'] === 'X'), 'Hodnocení neexistujícího domu se nezobrazí.');
            $recs = suprate_recommendations('výtah', 'jiny');
            $this->assertCount(1, $recs);
            $this->assertSame(4.0, $recs[0]['avg']);
            $this->assertSame(1, $recs[0]['houses']);
            $this->assertSame(1, $recs[0]['on_time_yes']);
            // Zrušení sdílení hodnocení z platformy odstraní.
            suprate_save($id, ['ico' => '25596641', 'score' => 4, 'shared' => 0]);
            $this->assertSame(0, (int) pq('SELECT COUNT(*) FROM shared_supplier_ratings WHERE tenant = ?', [TENANT])->fetchColumn());
            // Smazaný dodavatel zmizí po synchronizaci.
            suprate_save($id, ['ico' => '25596641', 'score' => 4, 'shared' => 1]);
            q('DELETE FROM suppliers WHERE id = ?', [$id]);
            suprate_sync();
            $this->assertSame(0, (int) pq('SELECT COUNT(*) FROM shared_supplier_ratings WHERE tenant = ?', [TENANT])->fetchColumn());
        } finally {
            q('DELETE FROM suppliers WHERE id = ?', [$id]);
            pq("DELETE FROM shared_supplier_ratings WHERE tenant = 'neexistuje'");
        }
    }

    public function testPageRenders(): void
    {
        $rows = suprate_rows();
        $recs = [['ico' => '25596641', 'name' => 'Firma', 'field' => 'úklid', 'avg' => 4.5, 'houses' => 2, 'on_time_yes' => 1, 'on_time_known' => 2, 'updated_at' => '']];
        $field = 'úklid';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/doporuceni/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('4,5 z 5', $html);
        $this->assertStringContainsString('1 z 2 domů', $html);
        $this->assertSame(2, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_doporuceni.php'), 'require_admin();'));
    }
}
