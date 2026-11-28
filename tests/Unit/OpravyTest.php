<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Blok D – opravy a pojistné události (app/ext/opravy_lib.php): oprava ze závady, kontrola formuláře,
 * dotčené jednotky a historie jednotky, součty za rok, pojistná událost s vazbou na smlouvu, ukončení položky plánu oprav.
 */
final class OpravyTest extends TestCase
{
    private function input(array $over = []): array
    {
        return $over + ['title' => 'Oprava ' . bin2hex(random_bytes(3)), 'description' => 'Popis', 'supplier_id' => '0', 'supplier_name' => 'Instalatér Novák',
            'estimate' => '10 000', 'cost' => '', 'status' => 'poptavka', 'ordered_on' => '', 'done_on' => ''];
    }
    private function create(array $over = []): array
    {
        [$d, $err] = opr_validate($this->input($over), '2026-11-28');
        $this->assertSame([], $err);
        return opr_get(opr_save($d));
    }
    private function unit(string $number): int
    {
        q("INSERT INTO units (entrance, number, share) VALUES ('Q', ?, '')", [$number]);
        return (int) db()->lastInsertId();
    }

    public function testPlanFeatureIsStandard(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['opravy'][0]);
        $this->assertSame('opravy', plan_feature_for('/admin/opravy'));
        $this->assertSame('opravy', plan_feature_for('/admin/opravy/ze-zavady/3'));
        $this->assertNull(plan_feature_for('/admin/opravyx'));
        $this->assertSame('Provoz domu', $GLOBALS['EXT_ADMIN_NAV']['/admin/opravy'][1]);
    }

    public function testValidation(): void
    {
        [, $err] = opr_validate(['title' => '', 'status' => 'x', 'estimate' => 'hodně', 'cost' => '-5', 'ordered_on' => '2026-02-30'], '2026-11-28');
        $this->assertContains('Vyplňte, o jakou opravu jde.', $err);
        $this->assertContains('Vyberte stav opravy.', $err);
        $this->assertContains('Odhad ceny zadejte jako částku v korunách.', $err);
        $this->assertContains('Skutečnou cenu zadejte jako částku v korunách.', $err);
        $this->assertContains('Datum objednání není platné datum.', $err);
        [$d, $err] = opr_validate($this->input(['estimate' => '12 500,50', 'supplier_id' => '999999']), '2026-11-28');
        $this->assertSame(['Vybraný dodavatel už neexistuje.'], $err);
        $this->assertSame(12500.5, $d['estimate']);
        [$d, $err] = opr_validate($this->input(['status' => 'hotovo', 'plan_close' => '1']), '2026-11-28');
        $this->assertSame([], $err);
        $this->assertSame('2026-11-28', $d['done_on'], 'hotovo bez data = dnes');
        [$d] = opr_validate($this->input(['status' => 'objednano', 'plan_close' => '1', 'plan_repair_id' => '5']), '2026-11-28');
        $this->assertSame(0, $d['plan_close'], 'ukončit položku plánu jde jen u hotové opravy');
    }

    public function testClaimValidation(): void
    {
        [, $err] = opr_validate($this->input(['is_claim' => '1', 'insurer' => '']), '2026-11-28');
        $this->assertSame(['U pojistné události vyberte pojistnou smlouvu, nebo vyplňte pojišťovnu.'], $err);
        [, $err] = opr_validate($this->input(['is_claim' => '1', 'insurer' => 'Pojišťovna Vzor', 'claim_status' => 'zamitnuto', 'payout' => '1000']), '2026-11-28');
        $this->assertSame(['Zamítnutá pojistná událost nemůže mít plnění.'], $err);
        [, $err] = opr_validate($this->input(['is_claim' => '1', 'insurer' => 'Pojišťovna Vzor', 'reported_on' => '2026-12-01']), '2026-11-28');
        $this->assertSame(['Datum nahlášení nemůže být v budoucnosti.'], $err);
        // Bez zaškrtnuté pojistné události se údaje pojištění neukládají.
        $r = $this->create(['insurer' => 'Pojišťovna Vzor', 'payout' => '5000']);
        $this->assertSame(0, (int) $r['is_claim']);
        $this->assertSame('', $r['insurer']);
        $this->assertSame(0.0, (float) $r['payout']);
    }

    public function testClaimTakesInsurerFromContract(): void
    {
        [$c] = modf_contract_validate(['kind' => 'insurance', 'party' => 'Pojišťovna Vzor a.s.', 'subject' => 'Pojištění domu', 'number' => 'PS-123', 'notice_value' => '6', 'notice_unit' => 'w',
            'renew_months' => '12', 'remind_days' => '30', 'price_period' => 'year']);
        $cid = modf_contract_save($c);
        $this->assertArrayHasKey($cid, opr_insurance_contracts());
        $r = $this->create(['is_claim' => '1', 'contract_id' => (string) $cid, 'claim_no' => 'SK-2026-77', 'reported_on' => '2026-11-02', 'claim_status' => 'plneni',
            'payout' => '8 000', 'deductible' => '1 000', 'cost' => '9 000', 'status' => 'hotovo']);
        $this->assertSame('Pojišťovna Vzor a.s.', $r['insurer']);
        $this->assertSame('PS-123', $r['policy_no']);
        $this->assertSame('SK-2026-77', $r['claim_no']);
        $this->assertSame(8000.0, (float) $r['payout']);
        modf_contract_delete($cid);
    }

    public function testFromTicketOnceWithTextAndSupplier(): void
    {
        ticket_ready();
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Vodo-topo Vzor s.r.o.', 'voda', '', '', '')");
        $sid = (int) db()->lastInsertId();
        q('INSERT INTO tickets (user_id, subject, location, body, status, supplier_id) VALUES (NULL, ?, ?, ?, ?, ?)', ['Teče voda ze stropu', 'sklep', 'Kape ze stoupačky.', 'new', $sid]);
        $tid = (int) db()->lastInsertId();
        $admin = $this->loginAs('admin');
        $this->assertStringContainsString('Založit opravu', opr_ticket_action(['id' => $tid]));
        $id = opr_from_ticket($tid, $admin);
        $r = opr_get($id);
        $this->assertSame($tid, (int) $r['ticket_id']);
        $this->assertSame('Teče voda ze stropu', $r['title']);
        $this->assertStringContainsString('Kape ze stoupačky.', $r['description']);
        $this->assertStringContainsString('Místo: sklep', $r['description']);
        $this->assertSame($sid, (int) $r['supplier_id']);
        $this->assertSame('poptavka', $r['status']);
        $this->assertSame($id, opr_from_ticket($tid, $admin), 'druhé kliknutí nezaloží další opravu');
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM opr_repairs WHERE ticket_id = ?', [$tid]));
        $log = ticket_log([$tid])[$tid] ?? [];
        $this->assertSame('repair', end($log)['kind']);
        $this->assertSame('oprava', ticket_log_label(end($log)));
        $this->assertArrayNotHasKey($tid, ticket_log([$tid], true), 'obyvatel záznam o opravě nevidí');
        $html = opr_ticket_action(['id' => $tid]);
        $this->assertStringNotContainsString('Založit opravu', $html);
        $this->assertStringContainsString('/admin/opravy/' . $id, $html);
        $this->assertNull(opr_from_ticket(99999999, $admin));
    }

    public function testUnitsHistoryListFilterAndTotals(): void
    {
        $u1 = $this->unit('h' . random_int(1000, 9999));
        $u2 = $this->unit('h' . random_int(10000, 99999));
        $tag = 'Fasáda ' . bin2hex(random_bytes(3));
        $a = $this->create(['title' => $tag . ' A', 'units' => [(string) $u1, (string) $u2, '99999999'], 'status' => 'hotovo', 'done_on' => '2025-06-01', 'cost' => '20 000']);
        $this->assertSame([$u1, $u2], $a['units'], 'neexistující jednotka se zahodí');
        $b = $this->create(['title' => $tag . ' B', 'units' => [(string) $u1], 'status' => 'objednano', 'ordered_on' => '2025-09-01', 'estimate' => '5 000', 'cost' => '',
            'is_claim' => '1', 'insurer' => 'Pojišťovna Vzor', 'claim_status' => 'likvidace', 'payout' => '3 000', 'deductible' => '500']);
        $this->assertSame([(int) $b['id'], (int) $a['id']], array_map(fn($r) => (int) $r['id'], opr_for_unit($u1)));
        $this->assertSame([(int) $a['id']], array_map(fn($r) => (int) $r['id'], opr_for_unit($u2)));
        $this->assertStringContainsString($tag . ' B', opr_unit_panel($u1));
        $this->assertStringContainsString('Historie oprav', opr_unit_panel($u2));

        $rows = opr_list(['rok' => 2025, 'q' => $tag]);
        $this->assertCount(2, $rows);
        $this->assertSame('objednano', $rows[0]['status'], 'rozpracované před hotovými');
        $this->assertCount(1, opr_list(['rok' => 2025, 'q' => $tag, 'stav' => 'hotovo']));
        $this->assertCount(1, opr_list(['q' => $tag, 'pojistne' => true]));
        $this->assertCount(0, opr_list(['rok' => 2024, 'q' => $tag]));
        $this->assertContains(2025, opr_years());
        $t = opr_totals($rows);
        $this->assertSame(['count' => 2, 'cost' => 20000.0, 'estimate_open' => 5000.0, 'payout' => 3000.0, 'deductible' => 500.0, 'claims' => 1, 'net' => 17000.0], $t);
        opr_delete((int) $a['id']);
        $this->assertSame([(int) $b['id']], array_map(fn($r) => (int) $r['id'], opr_for_unit($u1)));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM opr_repair_units WHERE repair_id = ?', [(int) $a['id']]));
    }

    public function testDoneRepairClosesPlanItem(): void
    {
        [$p] = modf_repair_validate(['title' => 'Výměna oken', 'year' => (string) date('Y'), 'cost' => '100000', 'priority' => '2', 'status' => 'approved']);
        $pid = modf_repair_save($p);
        $this->assertArrayHasKey($pid, opr_plan_items());
        $r = $this->create(['plan_repair_id' => (string) $pid, 'status' => 'objednano', 'plan_close' => '1']);
        $this->assertSame('approved', val('SELECT status FROM modf_repairs WHERE id = ?', [$pid]), 'objednaná oprava položku neukončí');
        [$d] = opr_validate($this->input(['title' => $r['title'], 'plan_repair_id' => (string) $pid, 'status' => 'hotovo', 'plan_close' => '1']));
        opr_save($d, (int) $r['id']);
        $this->assertSame('done', val('SELECT status FROM modf_repairs WHERE id = ?', [$pid]));
        $this->assertArrayNotHasKey($pid, opr_plan_items(), 'hotová položka se už nenabízí');
        $this->assertArrayHasKey($pid, opr_plan_items($pid), '… kromě té, na kterou oprava odkazuje');
    }

    public function testFilesStoredAndDeleted(): void
    {
        $r = $this->create();
        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name, '%PDF-1.4 test');
        $fid = opr_file_add((int) $r['id'], 'nabidka', [$name, 'nabidka.pdf', 13]);
        $f = opr_files((int) $r['id']);
        $this->assertCount(1, $f);
        $this->assertSame('nabidka', $f[0]['kind']);
        opr_file_add((int) $r['id'], 'nesmysl', [bin2hex(random_bytes(16)) . '.pdf', 'x.pdf', 1]);
        $this->assertSame('jine', opr_files((int) $r['id'])[1]['kind']);
        opr_file_delete($fid);
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $name);
        opr_delete((int) $r['id']);
        $this->assertSame([], opr_files((int) $r['id']));
        $this->assertNull(opr_get((int) $r['id']));
    }

    public function testHooksInCoreViews(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("EXT_TICKET_ACTIONS", (string) file_get_contents($root . '/app/views/admin/tickets.php'));
        $this->assertStringContainsString("EXT_UNIT_PANELS", (string) file_get_contents($root . '/app/views/admin/unit_form.php'));
        $this->assertSame('opr_ticket_action', $GLOBALS['EXT_TICKET_ACTIONS']['opravy']);
        $this->assertSame('', opr_unit_panel(0), 'nová jednotka historii nemá');
    }
}
