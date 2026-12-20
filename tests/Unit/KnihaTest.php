<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Kniha pohledávek a nahrání konta bytu tabulkou z účetnictví (návrh 35): čtení CSV (česká data a částky, položky,
 * chyby), kniha jednotky po letech s dluhem z minula, kniha domu se stářím dluhu a přístup jen ke své jednotce.
 */
final class KnihaTest extends TestCase
{
    private int $unit;
    private int $other;
    private string $vs = '990101';

    protected function setUp(): void
    {
        parent::setUp();
        ledger_ready();
        q('DELETE FROM ledger_docs');
        $ids = array_map('intval', array_column(all('SELECT id FROM units ORDER BY id LIMIT 2'), 'id'));
        [$this->unit, $this->other] = $ids;
        q('DELETE FROM unit_accounts WHERE unit_id IN (?, ?)', $ids);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?, 3200, 0, ?, ?)', [$this->unit, $this->vs, date('Y-m-d')]);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?, 2800, 0, ?, ?)', [$this->other, '990102', date('Y-m-d')]);
    }

    private function csv(array $lines): string
    {
        return "\xEF\xBB\xBF" . implode("\r\n", array_merge(['Typ;Doklad;VS;Datum;Splatnost;Text;Částka;Uhrazeno;Položky'], $lines)) . "\r\n";
    }

    public function testCsvReadsCzechDatesMoneyAndItems(): void
    {
        $p = kniha_csv_parse($this->csv([
            'pohledávka;PZ-1;990101;1.3.2026;15. 3. 2026;Předpis 03;3 200,50;1 000;Fond oprav=1200|Teplo=2000,50',
            'platba;BV-7;990101;2026-03-12;;Záloha;1000;;',
            'faktura;F-1;1;1.1.2026;;x;5;;',
        ]));
        $this->assertIsArray($p);
        $this->assertCount(1, $p['receivables']);
        $this->assertCount(1, $p['payments']);
        $this->assertSame(1, $p['skipped']);
        $r = $p['receivables'][0];
        $this->assertSame('2026-03-01', $r['doc_date']);
        $this->assertSame('2026-03-15', $r['due_date']);
        $this->assertEqualsWithDelta(3200.50, $r['amount'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $r['paid'], 0.001);
        $this->assertSame('Fond oprav', $r['items'][0][0]);
        $this->assertEqualsWithDelta(2000.50, (float) $r['items'][1][1], 0.001);
        $this->assertEqualsWithDelta(1000.0, $p['payments'][0]['paid'], 0.001, 'platba je uhrazená celá');
    }

    public function testCsvReportsBadRowsAndKeepsGoodOnes(): void
    {
        $p = kniha_csv_parse($this->csv([
            'pohledávka;PZ-1;990101;1.3.2026;;Dobrý;100;0;',
            'pohledávka;PZ-2;990101;31.2.2026;;Špatné datum;100;0;',
            'pohledávka;PZ-3;990101;1.3.2026;;Špatná částka;abc;0;',
            'pohledávka;PZ-1;990101;1.3.2026;;Duplicitní doklad;100;0;',
            'pohledávka;PZ-4;;1.3.2026;;Bez VS;100;0;',
        ]));
        $this->assertIsArray($p);
        $this->assertCount(1, $p['receivables']);
        $this->assertGreaterThanOrEqual(4, count($p['errors']));
        $this->assertSame(3, $p['errors'][0][0], 'číslo řádku se počítá i s hlavičkou');
    }

    public function testCsvWithoutRequiredColumnsIsRefused(): void
    {
        $this->assertIsString(kniha_csv_parse("Jméno;Dluh\r\nNovák;100\r\n"));
        $this->assertIsString(kniha_csv_parse(''));
        $this->assertIsArray(kniha_csv_parse(kniha_csv_sample()), 'vzorová tabulka musí projít');
    }

    public function testFormulaInjectionIsNotExportedBack(): void
    {
        $p = kniha_csv_parse($this->csv(['pohledávka;PZ-1;990101;1.3.2026;;=HYPERLINK("http://x");100;0;']));
        ledger_import($p, 'csv', 't.csv', 0);
        $csv = kniha_house_csv(kniha_house('2026-06-01'));
        $this->assertStringNotContainsString(';=', $csv);
        $this->assertStringNotContainsString("\n=", $csv);
    }

    public function testUnitBookSumsYearAndCarriesOldDebt(): void
    {
        $p = kniha_csv_parse($this->csv([
            'pohledávka;PZ-25;990101;1.12.2025;15.12.2025;Předpis 12/2025;3200;1200;',
            'pohledávka;PZ-26a;990101;1.1.2026;15.1.2026;Předpis 01/2026;3200;3200;',
            'pohledávka;PZ-26b;990101;1.2.2026;15.2.2026;Předpis 02/2026;3200;0;',
            'platba;BV-1;990101;12.1.2026;;Záloha;3200;;',
        ]));
        $r = ledger_import($p, 'csv', 't.csv', 0);
        $this->assertSame(4, $r['saved']);
        $this->assertSame('csv', val('SELECT source FROM ledger_docs LIMIT 1'));
        $this->assertSame([2026, 2025], kniha_years($this->unit));
        $b = kniha_unit($this->unit, 2026, '2026-03-17');
        $this->assertEqualsWithDelta(6400.0, $b['charged'], 0.001);
        $this->assertEqualsWithDelta(3200.0, $b['paid'], 0.001);
        $this->assertEqualsWithDelta(3200.0, $b['open'], 0.001);
        $this->assertEqualsWithDelta(2000.0, $b['carried_open'], 0.001);
        $this->assertEqualsWithDelta(5200.0, $b['overdue'], 0.001);
        $this->assertEqualsWithDelta(3200.0, $b['payments_sum'], 0.001);
        $this->assertSame(30, $b['receivables'][1]['late_days']);
        $this->assertSame(0, $b['receivables'][0]['late_days']);
        $this->assertSame([], kniha_unit($this->other, 2026, '2026-03-17')['receivables'], 'cizí jednotka nic nevidí');
    }

    public function testReimportOverwritesInsteadOfDoubling(): void
    {
        $row = fn(string $paid) => $this->csv(["pohledávka;PZ-1;990101;1.2.2026;15.2.2026;Předpis;3200;$paid;"]);
        ledger_import(kniha_csv_parse($row('0')), 'csv', 'a.csv', 0);
        ledger_import(kniha_csv_parse($row('3200')), 'csv', 'b.csv', 0);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM ledger_docs'));
        $this->assertEqualsWithDelta(0.0, kniha_unit($this->unit, 2026, '2026-06-01')['open'], 0.001);
    }

    public function testHouseBookBucketsByAge(): void
    {
        ledger_import(kniha_csv_parse($this->csv([
            'pohledávka;A;990101;1.5.2026;22.5.2026;do 30;100;0;',
            'pohledávka;B;990101;1.3.2026;1.4.2026;31-90;200;50;',
            'pohledávka;C;990101;1.1.2026;15.1.2026;přes 90;400;0;',
            'pohledávka;D;990101;1.6.2026;15.6.2026;ještě nesplatné;800;0;',
            'pohledávka;E;990102;1.5.2026;15.5.2026;zaplaceno;500;500;',
            'pohledávka;F;777777;1.5.2026;15.5.2026;neznámý VS;900;0;',
        ])), 'csv', 't.csv', 0);
        $h = kniha_house('2026-06-01');
        $row = null;
        foreach ($h['rows'] as $r) {
            if ((int) $r['unit_id'] === $this->unit) { $row = $r; }
        }
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(100.0, $row['b30'], 0.001);
        $this->assertEqualsWithDelta(150.0, $row['b90'], 0.001);
        $this->assertEqualsWithDelta(400.0, $row['b90p'], 0.001);
        $this->assertEqualsWithDelta(650.0, $row['overdue'], 0.001);
        $this->assertEqualsWithDelta(1450.0, $row['open'], 0.001);
        $this->assertSame('2026-01-15', $row['oldest']);
        $this->assertSame(1, $h['total']['debtors']);
        $this->assertSame(1, $h['unassigned'][0]);
        $this->assertEqualsWithDelta(900.0, $h['unassigned'][1], 0.001);
        $this->assertSame((int) $h['rows'][0]['unit_id'], $this->unit, 'největší dluh po splatnosti je první');
        $csv = kniha_house_csv($h);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('650', $csv);
    }

    public function testRoutesGuardAccessAndViewsExist(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_kniha.php');
        $this->assertStringContainsString('require_login()', $routes);
        $this->assertStringContainsString('my_unit_ids()', $routes);
        $this->assertStringContainsString('not_found()', $routes);
        $this->assertSame(3, substr_count($routes, 'require_admin()'), 'kniha domu, vzor i nahrání jen pro správce');
        foreach (['kniha_unit', 'kniha_house', '_csv'] as $v) {
            $this->assertFileExists($root . "/app/views/ext/ledger/$v.php");
        }
        // Karta tabulky je od 12/2026 na stránce Účetnictví – export a import (Platby → Aktualizovat stav plateb → Z účetnictví).
        $this->assertStringContainsString("ledger/_csv.php", (string) file_get_contents($root . '/app/views/ext/ucetnictvi/admin.php'));
        $this->assertStringNotContainsString("ledger/_csv.php", (string) file_get_contents($root . '/app/views/admin/accounts.php'));
        // Odkaz musí nést jednotku, ne poslední doklad: cykly v šabloně přepisují $r (chyba zachycená ověřovacím během nápovědy).
        $unitView = (string) file_get_contents($root . '/app/views/ext/ledger/_unit.php');
        $this->assertStringContainsString('/platby/kniha/\' . $ledgerUnit)', $unitView);
        $this->assertLessThan(strpos($unitView, 'foreach'), strpos($unitView, '$ledgerUnit = '));
        $this->assertArrayHasKey('csv', LEDGER_SOURCES);
    }
}
