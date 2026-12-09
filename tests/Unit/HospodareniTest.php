<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Hospodaření za rok (app/ext/hospodareni_lib.php): zpráva z dat webu (účty, příjmy, výdaje, fond, nedoplatky k 31. 12.),
 * kontrola před uzavřením, zmrazení uzavřeného roku, zveřejnění bez stavu jednotlivých bytů, rozpočet a body shromáždění.
 */
final class HospodareniTest extends TestCase
{
    private const Y = 2025;
    private const ROOT = __DIR__ . '/../..';
    private array $accountsBackup = [];
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        bank_ready();
        fio_ready();
        vyd_ready();
        hosp_ready();
        $this->accountsBackup = all('SELECT * FROM unit_accounts');
        foreach (['bank_tx', 'bank_accounts', 'vyd_invoices', 'hosp_years', 'hosp_budget', 'unit_accounts'] as $t) {
            q("DELETE FROM $t");
        }
    }
    protected function tearDown(): void
    {
        foreach (['bank_tx', 'bank_accounts', 'vyd_invoices', 'hosp_years', 'hosp_budget', 'unit_accounts'] as $t) {
            q("DELETE FROM $t");
        }
        foreach ($this->accountsBackup as $r) {
            $cols = array_keys($r);
            q('INSERT INTO unit_accounts (' . implode(', ', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($r));
        }
        foreach ($this->events as $id) {
            q('DELETE FROM meeting_points WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function account(string $name, string $kind, float $balance, string $at): int
    {
        q('INSERT INTO bank_accounts (name, kind, balance, balance_at, active, created_at) VALUES (?,?,?,?,1,?)', [$name, $kind, $balance, $at, '2025-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function tx(int $acc, string $date, float $amount, int $unit = 0, int $invoice = 0): void
    {
        static $n = 0;
        q('INSERT INTO bank_tx (tx_id, tx_date, amount, unit_id, account_id, invoice_id, source, created_at) VALUES (?,?,?,?,?,?,?,?)',
            ['hosp-' . (++$n) . '-' . bin2hex(random_bytes(3)), $date, $amount, $unit, $acc, $invoice, 'test', '2025-01-01 00:00:00']);
    }
    private function invoice(string $cat, float $amount, string $issued, string $status = 'paid', string $approval = ''): int
    {
        q('INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, paid_on, approval, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            ['Dodavatel', 'F-' . random_int(1000, 9999), $issued, $issued, $amount, $cat, $status, $status === 'paid' ? $issued : '', $approval, '2025-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function units(int $n = 2): array
    {
        return array_slice(array_map('intval', array_column(all('SELECT id FROM units ORDER BY id'), 'id')), 0, $n);
    }
    /** Dům s úplnými daty roku 2025: účet SVJ, platby dvou jednotek, faktury a stav účtů jednotek k 31. 12. */
    private function house(): array
    {
        [$u1, $u2] = $this->units();
        $acc = $this->account('Provozní účet', 'provozni', 50000, '2026-12-05');
        $this->tx($acc, '2025-01-05', 3000, $u1);
        $this->tx($acc, '2025-06-05', 3000, $u2);
        $inv = $this->invoice('energie', 4000, '2025-03-01');
        $this->tx($acc, '2025-03-10', -4000, 0, $inv);
        $this->tx($acc, '2026-02-01', 1000, $u1);   // po konci roku: odečte se od zůstatku k 31. 12.
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?,?,?,?,?)', [$u1, 1500, -500, '1', '2025-12-31']);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?,?,?,?,?)', [$u2, 1500, 200, '2', '2025-12-31']);
        return [$acc, $u1, $u2];
    }
    /** Vysvětlí všechny otevřené body kontroly (ukázkový dům má další jednotky bez stavu účtu a žádný fond). */
    private function explainAll(array $except = []): void
    {
        $notes = [];
        foreach (hosp_report(self::Y, '2026-12-09')['checks'] as $k => $_) {
            if (!in_array($k, $except, true)) {
                $notes[$k] = 'Vysvětleno.';
            }
        }
        hosp_notes_save(self::Y, '', $notes);
    }

    public function testReportBuildsYearFromBankInvoicesAndUnits(): void
    {
        [$acc] = $this->house();
        $r = hosp_report(self::Y, '2026-12-09');
        $a = $r['accounts'][0];
        // Zůstatek 50 000 k 5. 12. 2026; po 31. 12. 2025 přišlo +1 000 → 49 000; v roce 2025 +6 000 − 4 000 → k 1. 1. 47 000.
        $this->assertSame(49000.0, $a['end']);
        $this->assertSame(47000.0, $a['start']);
        $this->assertTrue($a['complete'], 'první pohyb v lednu a zůstatek po konci roku');
        $this->assertSame(6000.0, $r['income']['zalohy']);
        $this->assertSame(0.0, $r['income']['jine']);
        $this->assertSame(36000.0, $r['income']['prescribed'], '2 × 1 500 × 12');
        $this->assertSame(4000.0, $r['expense']['total']);
        $this->assertSame(4000.0, $r['expense']['cats']['energie']['sum']);
        $this->assertSame(-500.0, $r['unit_totals']['debt']);
        $this->assertSame(200.0, $r['unit_totals']['over']);
        $this->assertSame(1, $r['unit_totals']['debtors']);
        $this->assertArrayNotHasKey('banka', $r['checks']);
        $this->assertArrayNotHasKey('nesparovane', $r['checks']);
        $this->assertArrayNotHasKey('bez_faktury', $r['checks']);
    }

    public function testUnitBalanceAddsPaymentsAfterEvidenceAndFlagsOldEvidence(): void
    {
        [$u1, $u2] = $this->units();
        $acc = $this->account('Provozní účet', 'provozni', 0, '2026-12-05');
        $this->tx($acc, '2025-01-02', 10, 0);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of) VALUES (?,?,?,?,?)', [$u1, 1000, -3000, '1', '2025-10-31']);
        $this->tx($acc, '2025-11-15', 2000, $u1);
        $this->tx($acc, '2026-01-15', 500, $u1);    // po konci roku – nepočítá se
        $r = hosp_report(self::Y, '2026-12-09');
        $row = array_values(array_filter($r['units'], fn($u) => $u['balance'] !== null))[0];
        $this->assertSame(-1000.0, $row['balance'], '−3 000 + 2 000 zaplacených po dni evidence');
        $this->assertTrue($row['stale'], 'evidence z října: předpisy za listopad a prosinec web nezná');
        $this->assertArrayHasKey('jednotky', $r['checks']);
        $this->assertStringContainsString('31. 12. 2025', $r['checks']['jednotky']['text']);
    }

    public function testChecksFindUnmatchedPaymentsOutgoingWithoutInvoiceAndUnpaidInvoices(): void
    {
        [$acc] = $this->house();
        $this->tx($acc, '2025-04-01', 120.5, 0);                 // úroky – nespárované
        $this->tx($acc, '2025-04-30', -90, 0, 0);                // poplatek bez faktury
        $this->invoice('uklid', 2000, '2025-12-15', 'unpaid');
        $this->invoice('revize', 800, '2025-12-20', 'unpaid', 'pending');
        $r = hosp_report(self::Y, '2026-12-09');
        $this->assertSame(120.5, $r['income']['jine']);
        $this->assertSame(1, $r['checks']['nesparovane']['count']);
        $this->assertSame(1, $r['checks']['bez_faktury']['count']);
        $this->assertSame(2, $r['checks']['nezaplacene']['count']);
        $this->assertSame(1, $r['checks']['neschvalene']['count']);
        $this->assertSame('/admin/platby', $r['checks']['nesparovane']['link']);
        // Rok, který ještě běží, se vždy hlásí.
        $this->assertArrayHasKey('rok_bezi', hosp_report(2026, '2026-12-09')['checks']);
    }

    public function testIncompleteBankHistoryAndMissingBankAreReported(): void
    {
        $this->assertArrayHasKey('banka', hosp_report(self::Y, '2026-12-09')['checks'], 'bez účtu');
        $acc = $this->account('Provozní účet', 'provozni', 1000, '2026-12-05');
        $this->tx($acc, '2025-09-10', 100, 0);   // první pohyb až v září (Fio bez odemčení jen 90 dní)
        $r = hosp_report(self::Y, '2026-12-09');
        $this->assertFalse($r['accounts'][0]['complete']);
        $this->assertStringContainsString('Provozní účet', $r['checks']['banka']['text']);
    }

    public function testFundFromFundAccount(): void
    {
        $this->house();
        $fund = $this->account('Fond oprav', 'fond', 210000, '2026-12-05');
        $this->tx($fund, '2025-01-20', 12000);
        $this->tx($fund, '2025-08-01', -30000);
        $r = hosp_report(self::Y, '2026-12-09');
        $this->assertSame('bank', $r['fund']['source']);
        $this->assertSame(210000.0, $r['fund']['end']);
        $this->assertSame(228000.0, $r['fund']['start']);
        $this->assertSame(12000.0, $r['fund']['contrib']);
        $this->assertSame(30000.0, $r['fund']['spent']);
        $this->assertSame(12000.0, $r['income']['fond'], 'platby na účet fondu jsou samostatný příjem');
    }

    public function testCloseNeedsEveryCheckResolvedOrExplainedAndFreezesReport(): void
    {
        [$acc] = $this->house();
        $this->tx($acc, '2025-04-01', 120.5, 0);
        $admin = ['name' => 'Jana Vzorová'];
        $this->explainAll(['nesparovane']);
        $this->assertStringContainsString('vysvětlete 1 bod', (string) hosp_close(self::Y, $admin, '2026-12-09'));
        $this->assertSame('draft', hosp_year(self::Y)['status']);
        $notes = hosp_year(self::Y)['notes'];
        $this->assertNull(hosp_notes_save(self::Y, 'Rok bez větších oprav.', $notes + ['nesparovane' => 'Úroky z účtu.', 'BAD KEY' => 'x']));
        $this->assertSame('Úroky z účtu.', hosp_year(self::Y)['notes']['nesparovane']);
        $this->assertArrayNotHasKey('BAD KEY', hosp_year(self::Y)['notes'], 'jen platné klíče');
        $this->assertNull(hosp_close(self::Y, $admin, '2026-12-09'));
        $rec = hosp_year(self::Y);
        $this->assertSame('closed', $rec['status']);
        $this->assertSame('Jana Vzorová', $rec['closed_by']);
        // Zmrazení: nová faktura do roku 2025 uzavřenou zprávu nezmění, přepočet ano.
        $this->invoice('opravy', 99999, '2025-05-05');
        [, $view] = hosp_view(self::Y);
        $this->assertSame(4000.0, (float) $view['expense']['total']);
        $this->assertSame(103999.0, hosp_report(self::Y, '2026-12-09')['expense']['total']);
        $this->assertNotNull(hosp_notes_save(self::Y, 'změna', []), 'uzavřený rok nejde upravovat');
        // Znovu otevřít, uzavřít, schválit – pak už otevřít nejde.
        $this->assertNull(hosp_reopen(self::Y));
        [, $view] = hosp_view(self::Y);
        $this->assertSame(103999.0, (float) $view['expense']['total']);
        $this->explainAll();
        $this->assertNull(hosp_close(self::Y, $admin, '2026-12-09'));
        $this->assertNotNull(hosp_approve(self::Y, 'nesmysl'));
        $this->assertNull(hosp_approve(self::Y, '2026-05-20'));
        $this->assertSame('approved', hosp_year(self::Y)['status']);
        $this->assertNotNull(hosp_reopen(self::Y));
    }

    public function testPublishedReportForOwnersHasOnlyTotals(): void
    {
        $this->house();
        $this->assertNotNull(hosp_publish(self::Y, true), 'rozpracovaný rok nejde zveřejnit');
        $this->explainAll();
        $this->assertNull(hosp_close(self::Y, ['name' => 'X'], '2026-12-09'));
        $this->assertSame([], hosp_published_years());
        $this->assertNull(hosp_publish(self::Y, true));
        $this->assertSame([self::Y], hosp_published_years());
        [$rec, $r] = hosp_view(self::Y);
        $pub = hosp_public($r);
        $this->assertArrayNotHasKey('units', $pub);
        $this->assertSame(-500.0, (float) $pub['unit_totals']['debt'], 'součty zůstávají');
        // Vykreslení pro vlastníky: bez označení jednotek.
        $unitName = unit_name(one('SELECT * FROM units WHERE id = ?', [$this->units()[0]]));
        $html = $this->render('public', ['y' => self::Y, 'rec' => $rec, 'r' => $pub, 'years' => [self::Y]]);
        $this->assertStringContainsString('Nedoplatky a přeplatky k 31. 12.', $html);
        $this->assertStringNotContainsString('>' . e($unitName) . '<', $html);
        $admin = $this->render('admin', ['y' => self::Y, 'rec' => $rec, 'r' => $r, 'years' => [self::Y], 'open' => [], 'assemblies' => [], 'readonly' => false]);
        $this->assertStringContainsString('>' . e($unitName) . '<', $admin, 'správa vidí jednotky');
        $this->assertStringContainsString('Zrušit zveřejnění', $admin);
        // Reopen zruší zveřejnění.
        hosp_reopen(self::Y);
        $this->assertSame([], hosp_published_years());
    }

    public function testBudgetSaveValidateCompareAndProposal(): void
    {
        $this->house();
        $this->assertSame([], hosp_budget_save(2026, ['income' => ['zalohy' => '40 000'], 'expense' => ['energie' => '5 000,50', 'uklid' => '']]));
        $this->assertSame(['income' => ['zalohy' => 40000.0], 'expense' => ['energie' => 5000.5]], hosp_budget(2026));
        $this->assertTrue(hosp_budget_has(2026));
        $errors = hosp_budget_save(2026, ['expense' => ['energie' => 'hodně']]);
        $this->assertCount(1, $errors);
        $this->assertSame(5000.5, hosp_budget(2026)['expense']['energie'], 'chybný formulář nic nepřepíše');
        hosp_budget_save(self::Y, ['expense' => ['energie' => '5000']]);
        $cmp = hosp_report(self::Y, '2026-12-09')['budget'];
        $row = array_values(array_filter($cmp['rows'], fn($b) => $b['kind'] === 'expense' && $b['key'] === 'energie'))[0];
        $this->assertSame(80, $row['pct'], '4 000 z 5 000');
        $prop = hosp_budget_from_actual(hosp_report(self::Y, '2026-12-09'));
        $this->assertSame(4000.0, $prop['expense']['energie']);
        $this->assertSame(6000.0, $prop['income']['zalohy']);
    }

    public function testAssemblyPointsWithMotionsAreAddedOnce(): void
    {
        $this->house();
        hosp_budget_save(self::Y + 1, ['income' => ['zalohy' => '40000'], 'expense' => ['energie' => '30000']]);
        $this->explainAll();
        $this->assertNull(hosp_close(self::Y, ['name' => 'X'], '2026-12-09'));
        assembly_ready();
        q("INSERT INTO events (title, event_date, kind) VALUES ('Shromáždění vlastníků', '2027-05-20', ?)", [ASSEMBLY_KIND]);
        $ev = (int) db()->lastInsertId();
        $this->events[] = $ev;
        $this->assertSame(2, hosp_add_to_assembly(self::Y, $ev, 'https://dum.example/hospodareni/2025'));
        $this->assertSame(0, hosp_add_to_assembly(self::Y, $ev, 'https://dum.example/hospodareni/2025'), 'podruhé nic');
        $pts = assembly_points($ev);
        $this->assertSame('Zpráva o hospodaření za rok 2025', $pts[0]['title']);
        $this->assertSame(1, $pts[0]['vote']);
        $this->assertSame('Shromáždění schvaluje zprávu o hospodaření společenství za rok 2025.', $pts[0]['motion']);
        $this->assertStringContainsString('https://dum.example/hospodareni/2025', $pts[0]['body']);
        $this->assertStringContainsString('Rozpočet na rok 2026', $pts[1]['title']);
        $this->assertStringContainsString('40 000', str_replace("\u{a0}", ' ', $pts[1]['motion']));
        $this->assertSame($ev, hosp_year(self::Y)['event_id']);
        // Obyčejný termín (ne shromáždění) se nepřijme.
        q("INSERT INTO events (title, event_date) VALUES ('Úklid', '2027-05-21')");
        $this->events[] = $other = (int) db()->lastInsertId();
        $this->assertSame(0, hosp_add_to_assembly(self::Y, $other, 'x'));
    }

    public function testPremiumGatingMenuAndDefaults(): void
    {
        $this->assertSame('1 jednotka 3 jednotky 5 jednotek', '1 ' . hosp_plural(1, 'jednotka', 'jednotky', 'jednotek') . ' 3 ' . hosp_plural(3, 'jednotka', 'jednotky', 'jednotek') . ' 5 ' . hosp_plural(5, 'jednotka', 'jednotky', 'jednotek'));
        $this->assertSame('platby', plan_feature_for('/admin/hospodareni'));
        $this->assertSame('platby', plan_feature_for('/admin/hospodareni/rozpocet'));
        $this->assertSame('platby', plan_feature_for('/hospodareni/2025'));
        $this->assertArrayHasKey('/admin/hospodareni', $GLOBALS['EXT_ADMIN_NAV']);
        $this->assertSame(2025, hosp_default_year('2026-03-10'));
        $this->assertSame(2026, hosp_default_year('2026-12-09'));
        $this->assertContains(['ready' => 'hosp_ready', 'tables' => ['hosp_years', 'hosp_budget']], $GLOBALS['EXT_BACKUP']);
    }

    private function render(string $view, array $vars): string
    {
        extract($vars + ['title' => 'Hospodaření']);
        ob_start();
        require self::ROOT . '/app/views/ext/hospodareni/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
