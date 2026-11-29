<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Měřidla (app/meters_lib.php): pevné přiřazení výrobního čísla k jednotce (přednost před historií), přeřazení odečtů od data,
 * řádky bez rozpoznané jednotky čekají na přiřazení a po něm se uloží, další odečty téhož měřidla se přiřadí samy.
 */
final class MeterMapTest extends TestCase
{
    private const NO = 'TEST-MM-';

    protected function setUp(): void
    {
        parent::setUp();
        meters_ready();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        q("DELETE FROM readings WHERE meter_no LIKE 'TEST-MM-%'");
        q("DELETE FROM meter_map WHERE meter_no LIKE 'TEST-MM-%'");
        q("DELETE FROM reading_unmatched WHERE meter_no LIKE 'TEST-MM-%' OR unit_label = 'Z99'");
    }

    private function units(): array
    {
        return array_map('intval', array_column(all('SELECT id FROM units ORDER BY id LIMIT 2'), 'id'));
    }

    public function testUnmatchedRowWaitsThenAssignedAndNextRowsMatchAutomatically(): void
    {
        [$u1] = $this->units();
        $d = date('Y-m-d', strtotime('-3 days'));
        $checked = meter_rows_check([['unit' => '', 'meter_no' => self::NO . '1', 'kind' => 'studená voda', 'amount' => '12,5', 'date' => $d],
            ['unit' => 'Z99', 'meter_no' => '', 'kind' => 'sv', 'amount' => '3', 'date' => $d],
            ['unit' => '', 'meter_no' => self::NO . 'X', 'kind' => 'neznámé', 'amount' => '1', 'date' => $d]]);
        $this->assertNull($checked[0][1]);
        $this->assertSame(2, meter_unmatched_store($checked, 'import'), 'řádek s neznámým druhem se neodloží');
        $this->assertSame(0, meter_unmatched_store($checked, 'import'), 'stejný řádek podruhé ne');
        $row = one('SELECT * FROM reading_unmatched WHERE meter_no = ?', [self::NO . '1']);
        $this->assertSame('sv', $row['kind']);
        $this->assertTrue(meter_unmatched_assign((int) $row['id'], $u1));
        $this->assertSame($u1, (int) val('SELECT unit_id FROM readings WHERE meter_no = ?', [self::NO . '1']));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM reading_unmatched WHERE meter_no = ?', [self::NO . '1']));
        // Další odečet téhož měřidla bez jednotky se už přiřadí sám.
        $next = meter_rows_check([['unit' => '', 'meter_no' => self::NO . '1', 'kind' => 'sv', 'amount' => '13', 'date' => date('Y-m-d')]]);
        $this->assertSame($u1, $next[0][1]['unit_id']);
    }

    public function testFixedAssignmentBeatsHistoryAndMovesReadingsFromDate(): void
    {
        [$u1, $u2] = $this->units();
        foreach ([['2026-01-31', 10], ['2026-02-28', 14], ['2026-03-31', 18]] as [$date, $amount]) {
            q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date, note, source) VALUES (?, 'tv', ?, ?, ?, '', 'import')", [$u1, self::NO . '2', $amount, $date]);
        }
        $this->assertSame($u1, meter_unit_from('', self::NO . '2', all('SELECT * FROM units')), 'bez přiřazení podle historie');
        $this->assertSame(0, meter_assign(self::NO . '2', 'tv', $u2, '', 'vyměněno'), 'bez data se starší odečty nepřesunou');
        $this->assertSame($u2, meter_unit_from('', self::NO . '2', all('SELECT * FROM units')), 'pevné přiřazení má přednost');
        $m = array_values(array_filter(meter_list(), fn($x) => $x['meter_no'] === self::NO . '2'))[0];
        $this->assertTrue($m['fixed']);
        $this->assertTrue($m['mismatch'], 'starší odečty u jiné jednotky');
        $this->assertSame(2, meter_assign(self::NO . '2', 'tv', $u2, '2026-02-01'));
        $this->assertSame($u1, (int) val("SELECT unit_id FROM readings WHERE meter_no = ? AND read_date = '2026-01-31'", [self::NO . '2']), 'odečty před datem zůstávají');
        $this->assertSame(-1, meter_assign('', 'tv', $u2));
        $this->assertSame(-1, meter_assign(self::NO . '3', 'nesmysl', $u2));
        meter_unassign(self::NO . '2');
        $this->assertFalse(array_values(array_filter(meter_list(), fn($x) => $x['meter_no'] === self::NO . '2'))[0]['fixed']);
    }

    public function testManualMeterWithoutReadingsAndWiring(): void
    {
        [$u1] = $this->units();
        meter_assign(self::NO . 'NOVY', 'sv', $u1);
        $m = array_values(array_filter(meter_list(), fn($x) => $x['meter_no'] === self::NO . 'NOVY'));
        $this->assertCount(1, $m);
        $this->assertSame(0, $m[0]['count']);
        $root = dirname(__DIR__, 2);
        meter_unmatched_store(meter_rows_check([['unit' => 'Z99', 'meter_no' => self::NO . 'U', 'kind' => 'sv', 'amount' => '5', 'date' => date('Y-m-d')]]), 'api');
        $meters = meter_list();
        $units = array_column(array_map(fn($u) => ['id' => (int) $u['id'], 'name' => unit_name($u)], all_units()), 'name', 'id');
        $unmatched = all('SELECT * FROM reading_unmatched');
        ob_start();
        require $root . '/app/views/admin/meter_map.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Odečty bez jednotky (', $html);
        $this->assertStringContainsString('„Z99“', $html);
        $this->assertStringContainsString(self::NO . 'NOVY', $html);
        $this->assertStringContainsString('přiřazeno ručně', $html);
        $r = (string) file_get_contents($root . '/app/routes_meters.php');
        $this->assertStringContainsString("\$route('GET', '/admin/odecty/meridla'", $r);
        $this->assertStringContainsString("meter_unmatched_store(\$checked, 'import')", $r);
        $this->assertStringContainsString("meter_unmatched_store(\$checked, 'api')", $r);
        $this->assertContains('meter_map', backup_ext_tables(), 'přiřazení měřidel je v záloze');
        $this->assertStringContainsString("url('/admin/odecty/meridla')", (string) file_get_contents($root . '/app/views/admin/crud_list.php'));
    }
}
