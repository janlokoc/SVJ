<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Blok D – faktury a výdaje SVJ (app/ext/vydaje_lib.php): kontrola formuláře, schválení výborem (kdo a kdy),
 * zaplacení až po schválení, přehled nákladů za rok podle kategorií, export CSV a upozornění na splatnost.
 */
final class VydajeTest extends TestCase
{
    private array $positions = [];
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        vyd_ready();
        q('DELETE FROM vyd_invoices');
        $this->positions = array_column(all("SELECT id, position FROM users WHERE role = 'admin'"), 'position', 'id');
    }
    protected function tearDown(): void
    {
        foreach ($this->positions as $id => $p) {
            q('UPDATE users SET position = ? WHERE id = ?', [$p, $id]);
        }
        foreach ($this->users as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q('DELETE FROM vyd_invoices');
        parent::tearDown();
    }
    private function admin(string $name, string $position): array
    {
        q("INSERT INTO users (name, email, role, kind, password_hash, position) VALUES (?, ?, 'admin', 'owner', ?, ?)",
            [$name, 'vyd-' . bin2hex(random_bytes(3)) . '@example.cz', password_hash('x', PASSWORD_DEFAULT), $position]);
        $id = (int) db()->lastInsertId();
        $this->users[] = $id;
        return one('SELECT * FROM users WHERE id = ?', [$id]);
    }
    private function input(array $over = []): array
    {
        return $over + ['supplier_id' => '0', 'supplier_name' => 'Úklid Vzor s.r.o.', 'number' => 'FV-' . random_int(1000, 9999), 'issued_on' => '2026-11-02', 'due_on' => '2026-11-16',
            'amount' => '4 840', 'category' => 'uklid', 'status' => 'unpaid'];
    }
    private function create(array $over = [], ?array $by = null): array
    {
        [$d, $err] = vyd_validate($this->input($over), '2026-11-28');
        $this->assertSame([], $err);
        [$id, $e] = vyd_save($d, 0, $by);
        $this->assertNull($e);
        return vyd_get($id);
    }
    private function subjects(): array
    {
        return array_map(fn($m) => mb_decode_mimeheader($m['subject']), $this->mails());
    }

    public function testPlanFeatureIsPremium(): void
    {
        $this->assertSame('premium', PLAN_FEATURES['vydaje'][0]);
        $this->assertSame(PLAN_FEATURES['platby'][0], PLAN_FEATURES['vydaje'][0], 'finanční agenda je ve stejné edici jako platby');
        $this->assertSame('vydaje', plan_feature_for('/admin/vydaje/export'));
        $this->assertNull(plan_feature_for('/admin/vydajex'));
        $this->assertSame('Provoz domu', $GLOBALS['EXT_ADMIN_NAV']['/admin/vydaje'][1]);
        $this->assertContains('vyd_daily', $GLOBALS['EXT_DAILY']);
    }

    public function testValidation(): void
    {
        [, $err] = vyd_validate(['supplier_name' => '', 'issued_on' => '2026-02-30', 'amount' => '0', 'category' => 'x', 'due_on' => 'zítra'], '2026-11-28');
        $this->assertSame(['Vyberte dodavatele, nebo vyplňte jeho název.', 'Zadejte datum vystavení faktury.', 'Datum splatnosti není platné datum.',
            'Zadejte částku faktury v korunách (dobropis se zápornou částkou).', 'Vyberte kategorii nákladu.'], $err);
        [, $err] = vyd_validate($this->input(['due_on' => '2026-10-01']), '2026-11-28');
        $this->assertSame(['Splatnost nemůže být před datem vystavení.'], $err);
        [, $err] = vyd_validate($this->input(['status' => 'paid', 'paid_on' => '2026-12-24']), '2026-11-28');
        $this->assertSame(['Datum úhrady nemůže být v budoucnosti.'], $err);
        [$d, $err] = vyd_validate($this->input(['status' => 'paid', 'amount' => '-1 200,50', 'vat' => '1']), '2026-11-28');
        $this->assertSame([], $err, 'dobropis se zápornou částkou');
        $this->assertSame(-1200.5, $d['amount']);
        $this->assertSame('2026-11-28', $d['paid_on'], 'zaplaceno bez data = dnes');
        $this->assertSame(1, $d['vat']);
        [$d] = vyd_validate($this->input(['status' => 'unpaid', 'paid_on' => '2026-11-01']), '2026-11-28');
        $this->assertSame('', $d['paid_on']);
        [$d, $err] = vyd_validate($this->input(['supplier_id' => '99999999']), '2026-11-28');
        $this->assertSame(['Vybraný dodavatel už neexistuje.'], $err);
    }

    public function testApprovalByCommitteeMember(): void
    {
        q("UPDATE users SET position = '' WHERE role = 'admin'");
        $clerk = $this->admin('Správce Bez Funkce', '');
        $this->assertTrue(vyd_can_approve($clerk), 'bez zadaných funkcí ve výboru schvaluje kterýkoli správce');
        $chair = $this->admin('Předsedkyně Vzorová', 'predseda');
        $this->assertFalse(vyd_can_approve($clerk), 'když má někdo funkci ve výboru, schvaluje jen výbor');
        $this->assertTrue(vyd_can_approve($chair));
        $this->assertSame([(int) $chair['id']], array_map('intval', array_column(vyd_approvers(), 'id')));

        $v = $this->create(['needs_approval' => '1'], $clerk);
        $this->assertSame('pending', $v['approval']);
        $this->assertSame('Správce Bez Funkce', $v['requested_name']);
        $this->assertCount(1, array_filter($this->subjects(), fn($s) => str_starts_with($s, 'Faktura ke schválení: Úklid Vzor s.r.o.')), 'schvalovatel dostal e-mail');

        $this->assertSame('Faktura čeká na schválení výborem – jako zaplacenou ji označte až po schválení.', vyd_mark_paid((int) $v['id'], '2026-11-20', '2026-11-28'));
        [$d] = vyd_validate($this->input(['status' => 'paid', 'number' => $v['number'], 'amount' => '4840']), '2026-11-28');
        [, $err] = vyd_save($d, (int) $v['id'], $clerk);
        $this->assertNotNull($err, 'ani formulářem nejde zaplatit neschválenou fakturu');
        $this->assertSame('unpaid', vyd_get((int) $v['id'])['status']);

        $this->assertSame('Fakturu může schválit jen člen výboru (správce webu s funkcí ve výboru).', vyd_approve((int) $v['id'], $clerk));
        $this->assertNull(vyd_approve((int) $v['id'], $chair));
        $v = vyd_get((int) $v['id']);
        $this->assertSame('approved', $v['approval']);
        $this->assertSame((int) $chair['id'], (int) $v['approved_by']);
        $this->assertSame('Předsedkyně Vzorová', $v['approved_name']);
        $this->assertSame(date('Y-m-d'), substr($v['approved_at'], 0, 10));
        $this->assertSame('Faktura na schválení nečeká.', vyd_approve((int) $v['id'], $chair));

        // Popis lze měnit, schválení zůstane; změna částky ho zruší.
        [$d] = vyd_validate($this->input(['number' => $v['number'], 'amount' => '4840', 'description' => 'listopad']), '2026-11-28');
        vyd_save($d, (int) $v['id'], $clerk);
        $this->assertSame('approved', vyd_get((int) $v['id'])['approval']);
        [$d] = vyd_validate($this->input(['number' => $v['number'], 'amount' => '9 999']), '2026-11-28');
        vyd_save($d, (int) $v['id'], $clerk);
        $v = vyd_get((int) $v['id']);
        $this->assertSame('pending', $v['approval']);
        $this->assertSame('', $v['approved_name']);
        $this->assertNull(vyd_approve((int) $v['id'], $chair));
        $this->assertNull(vyd_mark_paid((int) $v['id'], '2026-11-20', '2026-11-28'));
        $v = vyd_get((int) $v['id']);
        $this->assertSame(['paid', '2026-11-20'], [$v['status'], $v['paid_on']]);
        $this->assertSame('Zadejte datum úhrady (nejpozději dnes).', vyd_mark_paid((int) $v['id'], '2026-12-01', '2026-11-28'));
    }

    public function testSummaryChartListAndFilters(): void
    {
        $this->create(['category' => 'energie', 'amount' => '10 000', 'issued_on' => '2025-03-01', 'due_on' => '']);
        $this->create(['category' => 'energie', 'amount' => '5 000', 'issued_on' => '2025-04-01', 'due_on' => '', 'status' => 'paid', 'paid_on' => '2025-04-10']);
        $this->create(['category' => 'opravy', 'amount' => '2 500,50', 'issued_on' => '2025-12-31', 'due_on' => '']);
        $this->create(['category' => 'uklid', 'amount' => '999', 'issued_on' => '2024-12-31', 'due_on' => '']);
        $s = vyd_summary(2025);
        $this->assertSame(array_keys(VYD_CATEGORIES), array_keys($s['cats']), 'všechny kategorie i nulové');
        $this->assertSame(15000.0, $s['cats']['energie']['sum']);
        $this->assertSame(2, $s['cats']['energie']['count']);
        $this->assertSame(2500.5, $s['cats']['opravy']['sum']);
        $this->assertSame(0.0, $s['cats']['uklid']['sum'], 'faktura z jiného roku se nepočítá');
        $this->assertSame([17500.5, 5000.0, 12500.5, 3], [$s['total'], $s['paid'], $s['unpaid'], $s['count']]);
        $chart = vyd_chart($s);
        $cols = array_column($chart['cols'], 'h', 'key');
        $this->assertSame(100.0, $cols['energie']);
        $this->assertSame(16.7, $cols['opravy']);
        $this->assertSame(0.0, $cols['jine']);
        $this->assertCount(3, vyd_list(['rok' => 2025]));
        $this->assertCount(2, vyd_list(['rok' => 2025, 'kategorie' => 'energie']));
        $this->assertCount(1, vyd_list(['rok' => 2025, 'stav' => 'paid']));
        $this->assertCount(4, vyd_list());
        $this->assertSame([2026, 2025, 2024], array_values(array_filter(vyd_years(), fn($y) => $y >= 2024 && $y <= 2026)));
    }

    public function testCsvForAccountant(): void
    {
        $this->create(['supplier_name' => '=HYPERLINK("http://example.invalid")', 'amount' => '-1 500', 'issued_on' => '2025-05-05', 'due_on' => '2025-05-19', 'vat' => '1', 'description' => '+zlé']);
        $rows = vyd_csv_rows(2025);
        $this->assertSame('Datum vystavení', $rows[0][0]);
        $this->assertCount(14, $rows[0]);
        $this->assertSame(['5. 5. 2025', '19. 5. 2025'], [$rows[1][0], $rows[1][1]]);
        $this->assertSame('-1500,00', $rows[1][6]);
        $this->assertSame('ano', $rows[1][7]);
        $this->assertCount(1, vyd_csv_rows(2024));
        $csv = vyd_csv($rows);
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Datum vystavení\";Splatnost;", $csv);
        $this->assertStringContainsString(";-1500,00;", $csv, 'záporná částka zůstane číslem');
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'vzorec se v Excelu nespustí');
        $this->assertStringContainsString("'+zlé", $csv);
    }

    public function testDueRemindersOncePerStage(): void
    {
        $soon = $this->create(['due_on' => '2026-12-02', 'issued_on' => '2026-11-20', 'supplier_name' => 'Energie Vzor a.s.']);
        $late = $this->create(['due_on' => '2026-11-20', 'issued_on' => '2026-11-01', 'supplier_name' => 'Revize Vzor']);
        $this->create(['due_on' => '2026-11-20', 'issued_on' => '2026-11-01', 'status' => 'paid', 'paid_on' => '2026-11-19', 'supplier_name' => 'Zaplaceno Vzor']);
        $this->create(['due_on' => '2026-12-31', 'issued_on' => '2026-11-01', 'supplier_name' => 'Daleko Vzor']);
        $this->assertSame(2, vyd_daily('2026-11-28'));
        $mails = array_filter($this->mails(), fn($m) => str_starts_with(mb_decode_mimeheader($m['subject']), 'Faktury po splatnosti'));
        $this->assertNotEmpty($mails, 'správci dostali souhrn');
        $body = quoted_printable_decode(array_values($mails)[0]['body']);
        $this->assertStringContainsString('Revize Vzor', $body);
        $this->assertStringContainsString('Energie Vzor a.s.', $body);
        $this->assertStringNotContainsString('Zaplaceno Vzor', $body);
        $this->assertStringNotContainsString('Daleko Vzor', $body);
        $this->assertSame(0, vyd_daily('2026-11-29'), 'každá faktura jen jednou');
        $this->assertSame(1, vyd_daily('2026-12-03'), 'po splatnosti znovu (jen ta, co byla předem)');
        [$d] = vyd_validate($this->input(['number' => $late['number'], 'supplier_name' => 'Revize Vzor', 'due_on' => '2026-12-20', 'issued_on' => '2026-11-01']), '2026-11-28');
        vyd_save($d, (int) $late['id']);
        $this->assertSame('', vyd_get((int) $late['id'])['reminded'], 'nová splatnost = nové upozornění');
        $up = vyd_upcoming(db(), '2026-11-28');
        $titles = array_column($up, 'title');
        $this->assertContains('Splatnost faktury: Energie Vzor a.s., ' . modf_money(4840), $titles);
        $this->assertNotContains('Splatnost faktury: Zaplaceno Vzor, ' . modf_money(4840), $titles);
        $this->assertSame('vyd_upcoming', $GLOBALS['EXT_UPCOMING']['vydaje']);
        $this->assertStringContainsString('EXT_UPCOMING', (string) file_get_contents(dirname(__DIR__, 2) . '/app/dashboard_lib.php'));
        unset($soon);
    }

    public function testDashboardShowsDueInvoices(): void
    {
        $today = date('Y-m-d');
        $this->create(['supplier_name' => 'Výtahy Vzor', 'issued_on' => modf_add_days($today, -40), 'due_on' => modf_add_days($today, -1), 'amount' => '1 000']);
        $d = house_dashboard(db(), 90);
        $hit = array_values(array_filter($d['upcoming'], fn($u) => str_starts_with($u['title'], 'Splatnost faktury: Výtahy Vzor')));
        $this->assertCount(1, $hit, 'faktura po splatnosti je v „Co se blíží“');
        $this->assertTrue($hit[0]['late']);
    }

    public function testRepairLinkAndDelete(): void
    {
        [$r] = opr_validate(['title' => 'Oprava střechy ' . bin2hex(random_bytes(2)), 'status' => 'hotovo', 'cost' => '30000', 'supplier_name' => 'Střechy Vzor']);
        $rid = opr_save($r);
        $this->assertArrayHasKey($rid, vyd_repairs());
        $v = $this->create(['repair_id' => (string) $rid, 'category' => 'opravy']);
        $this->assertSame($rid, (int) $v['repair_id']);
        $this->assertSame([(int) $v['id']], array_map(fn($x) => (int) $x['id'], vyd_for_repair($rid)));
        [$d] = vyd_validate($this->input(['repair_id' => '99999999']), '2026-11-28');
        $this->assertSame(0, $d['repair_id'], 'neexistující oprava se zahodí');
        opr_delete($rid);
        $this->assertSame(0, (int) vyd_get((int) $v['id'])['repair_id'], 'smazaná oprava: faktura zůstane bez vazby');

        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name, '%PDF-1.4 test');
        [$d] = vyd_validate($this->input(), '2026-11-28');
        [$id] = vyd_save($d, 0, null, [$name, 'faktura.pdf', 13]);
        $this->assertSame('faktura.pdf', vyd_get($id)['original_name']);
        vyd_delete($id);
        $this->assertNull(vyd_get($id));
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $name);
    }

    public function testSeparateFromAccountingExport(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/vydaje/list.php');
        $this->assertStringContainsString('nepřenáší se do exportu do účetnictví ani do konta bytu z POHODY', $src);
        foreach (['acct_lib.php', 'ledger_lib.php'] as $f) {
            $this->assertStringNotContainsString('vyd_invoices', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/' . $f));
        }
    }
}
