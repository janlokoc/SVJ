<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Účetní deník: předpisy záloh, počáteční stavy a zúčtování záloh na opravy (app/ext/denikpredpis_lib.php). Údaje jsou smyšlené. */
final class DenikPredpisTest extends TestCase
{
    private const TABLES = ['bank_tx', 'vyd_invoices', 'ucd_tx', 'ucd_rules', 'ucd_presc', 'ucd_opening'];
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        ucd_tables();
        ucp_ready();
        $this->accounts = all('SELECT * FROM unit_accounts');
        $this->clean();
        pset_save('ucd_predpisy', '1');
    }
    protected function tearDown(): void
    {
        $this->clean();
        pset_save('ucd_predpisy', '');
        q('DELETE FROM unit_accounts');
        foreach ($this->accounts as $a) {
            q('INSERT INTO unit_accounts (' . implode(',', array_keys($a)) . ') VALUES (' . implode(',', array_fill(0, count($a), '?')) . ')', array_values($a));
        }
        parent::tearDown();
    }
    private function clean(): void
    {
        foreach (self::TABLES as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM settings WHERE `key` IN ('ucd_accounts', 'ucd_cerpani')");
        setting('__reset');
    }
    private static function rows(array $draft): array
    {
        return array_map(fn($r) => array_map(fn($k) => (string) ($r[$k] / 100), ['sluzby' => 'sluzby', 'opravy' => 'opravy', 'sprava' => 'sprava']), $draft);
    }
    private function invoice(float $amount, string $category): void
    {
        q("INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, created_at) VALUES ('Střechy Vzorové', '1', '2026-05-04', '2026-05-18', ?, ?, 'unpaid', '2026-05-04 08:00:00')", [$amount, $category]);
    }

    public function testHousesDoNotSeeItUntilConfirmed(): void
    {
        pset_save('ucd_predpisy', '');
        $this->assertFalse(ucp_on());
        q("INSERT INTO ucd_opening (year, account, amount) VALUES (2026, '221', 100)");
        $this->invoice(100, 'opravy');
        $this->assertCount(1, ucd_journal(2026), 'jen faktura');
        $this->assertArrayNotHasKey('predpis_opravy', ucd_accounts());
        $this->assertSame([], ucd_checks(2026, [], []));
    }

    public function testDraftSplitsRepairsByShareAndAdminEqually(): void
    {
        $ids = array_map('intval', array_column(all('SELECT id FROM units'), 'id'));
        q('DELETE FROM unit_accounts');
        foreach ($ids as $id) {
            q('INSERT INTO unit_accounts (unit_id, prescribed, balance) VALUES (?, 3000, 0)', [$id]);
        }
        $d = ucp_draft(10000.01, 200);
        $this->assertIsArray($d);
        $this->assertSame(1000001, array_sum(array_column($d, 'opravy')), 'součet sedí na haléř');
        $this->assertSame([20000], array_values(array_unique(array_column($d, 'sprava'))));
        foreach ($d as $r) {
            $this->assertSame(300000, $r['sluzby'] + $r['opravy'] + $r['sprava']);
        }
        $share = (string) val('SELECT share FROM units WHERE id = ?', [$ids[0]]);
        q("UPDATE units SET share = '' WHERE id = ?", [$ids[0]]);
        $this->assertStringContainsString('podíl', (string) (is_string($e = ucp_draft(1000, 0)) ? $e : ''));
        q('UPDATE units SET share = ? WHERE id = ?', [$share, $ids[0]]);
    }

    public function testSavedMonthsStayWhenAdvancesChange(): void
    {
        $id = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $this->assertSame(2, ucp_save('2026-01', '2026-02', [$id => ['sluzby' => '1 800', 'opravy' => '1000,50', 'sprava' => '']]));
        $this->assertSame(1, ucp_save('2026-02', '2026-02', [$id => ['sluzby' => '2000', 'opravy' => '', 'sprava' => '']]));
        $m = ucp_months(2026);
        $this->assertSame(['sluzby' => 180000, 'opravy' => 100050, 'sprava' => 0, 'units' => 1], $m['2026-01']);
        $this->assertSame(200000, $m['2026-02']['sluzby']);
        $this->assertSame(200000, ucp_draft()[$id]['sluzby'], 'další návrh vychází z posledního měsíce');
        foreach ([['2026-03', '2026-02'], ['2026-12', '2027-01'], ['x', 'y']] as [$a, $b]) {
            $this->assertIsString(ucp_save($a, $b, [$id => ['sluzby' => '1']]));
        }
        $this->assertIsString(ucp_save('2026-03', '2026-03', [$id => ['sluzby' => 'moc']]));
        $this->assertIsString(ucp_save('2026-03', '2026-03', []));
        $this->assertStringContainsString('3, 4', ucp_checks(2026, '2026-04-10')[1]['text']);
        $this->assertTrue(ucp_delete('2026-01'));
    }

    public function testJournalWithPrescriptionsOpeningAndDrawing(): void
    {
        $id = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        ucp_save('2026-01', '2026-01', [$id => ['sluzby' => '1800', 'opravy' => '1000', 'sprava' => '200']]);
        $this->assertNull(ucp_opening_save(2026, [['account' => '221', 'md' => '500', 'd' => ''], ['account' => '955', 'md' => '', 'd' => '500'], ['account' => '', 'md' => '', 'd' => '']]));
        $this->invoice(400, 'opravy');
        $this->invoice(-50, 'opravy');
        $j = ucd_journal(2026);
        $this->assertSame(['P', 'P', 'Z', 'Z', 'Z', 'F', 'F', 'C', 'C'], array_map(fn($r) => $r['doc'][0], $j));
        $l = ucd_ledger($j);
        $this->assertSame(array_sum(array_column($l, 'md')), array_sum(array_column($l, 'd')));
        $this->assertEqualsWithDelta(0, $l['961']['balance'], 0.001);
        $this->assertEqualsWithDelta(3000, $l['311']['balance'], 0.001);
        $this->assertEqualsWithDelta(-1150, $l['955']['balance'], 0.001, '500 + 1000 - 400 + 50 z dobropisu');
        $this->assertEqualsWithDelta(0, $l['511']['balance'] + $l['649']['balance'], 0.001, 'oprava výsledek hospodaření nemění');
        $this->assertStringContainsString('Zúčtování záloh', implode('|', array_column(ucd_csv_rows($j), 8)));
    }

    /** Odpověď účetní může účtování změnit bez zásahu do kódu. */
    public function testDisputedBookingIsConfigurable(): void
    {
        $this->invoice(400, 'opravy');
        q("INSERT INTO settings (`key`, value) VALUES ('ucd_cerpani', '0')");
        setting('__reset');
        $this->assertCount(1, ucd_journal(2026), 'bez zúčtování');
        q("DELETE FROM settings WHERE `key` = 'ucd_cerpani'");
        setting('__reset');
        $this->assertNull(ucd_accounts_save(['predpis_opravy' => '951', 'predpis_sprava' => '649']));
        $this->assertSame('951', ucd_journal(2026)[1]['md']);
        $this->assertNull(ucd_accounts_save(['predpis_opravy' => '649']));
        $this->assertCount(1, ucd_journal(2026), 'příspěvek účtovaný do výnosů se nezúčtovává');
    }

    public function testOpeningMustBalance(): void
    {
        $r = fn(string $a, string $md, string $d) => ['account' => $a, 'md' => $md, 'd' => $d];
        $this->assertStringContainsString('nerovnají', (string) ucp_opening_save(2026, [$r('221', '500', ''), $r('321', '', '400')]));
        $this->assertStringContainsString('rozvahy', (string) ucp_opening_save(2026, [$r('518', '5', '')]));
        $this->assertStringContainsString('jednu stranu', (string) ucp_opening_save(2026, [$r('221', '5', '5')]));
        $this->assertStringContainsString('dvakrát', (string) ucp_opening_save(2026, [$r('221', '5', ''), $r('221', '', '5')]));
        $this->assertStringContainsString('částku', (string) ucp_opening_save(2026, [$r('221', 'pět', '')]));
        $this->assertSame([], ucp_opening(2026));
    }
}
