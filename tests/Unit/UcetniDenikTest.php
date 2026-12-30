<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Účetní deník pro účetní (app/ext/denik_lib.php): návrh druhu plateb, potvrzení, zápisy MD / D a kontroly. Údaje jsou smyšlené. */
final class UcetniDenikTest extends TestCase
{
    private const TABLES = ['bank_tx', 'bank_accounts', 'vyd_invoices', 'ucd_tx', 'ucd_rules'];
    private const ME = ['id' => 1, 'name' => 'Předseda Zkušební'];

    protected function setUp(): void
    {
        parent::setUp();
        ucd_tables();
        $this->clean();
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        $this->clean();
        parent::tearDown();
    }
    private function clean(): void
    {
        foreach (self::TABLES as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM settings WHERE `key` = 'ucd_accounts'");
        setting('__reset');
    }
    private function account(string $number = '2000145399', string $bank = '0800', string $name = 'Provozní účet'): int
    {
        q('INSERT INTO bank_accounts (name, kind, number, bank_code, balance, balance_at, active, created_at) VALUES (?,?,?,?,?,?,1,?)', [$name, 'provozni', $number, $bank, 0, '', '2026-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function tx(float $amount, string $name = '', string $message = '', string $account = '', array $more = []): int
    {
        $r = $more + ['tx_date' => '2026-03-10', 'vs' => '', 'unit_id' => 0, 'invoice_id' => 0, 'account_id' => 0];
        q('INSERT INTO bank_tx (tx_id, tx_date, amount, vs, counter_account, counter_name, message, unit_id, account_id, invoice_id, source, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            ['ucd-' . bin2hex(random_bytes(6)), $r['tx_date'], $amount, $r['vs'], $account, $name, $message, $r['unit_id'], $r['account_id'], $r['invoice_id'], 'test', '2026-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function invoice(float $amount, string $supplier, array $more = []): int
    {
        $r = $more + ['number' => '2026001', 'issued_on' => '2026-03-01', 'category' => 'uklid', 'status' => 'unpaid', 'paid_on' => '', 'approval' => '', 'pay_vs' => '', 'pay_account' => ''];
        q('INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, paid_on, approval, pay_vs, pay_account, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$supplier, $r['number'], $r['issued_on'], $r['issued_on'], $amount, $r['category'], $r['status'], $r['paid_on'], $r['approval'], $r['pay_vs'], $r['pay_account'], '2026-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function open(): array
    {
        return array_column(ucd_open(2026), null, 'id');
    }

    public function testDefaultAccountsExistInTheDecreeChart(): void
    {
        foreach (UCD_KINDS as $k => [$label, $dir, $acc]) {
            $this->assertTrue(ucd_account_ok($acc), "$k: $acc");
            $this->assertContains($dir, [-1, 0, 1]);
        }
        foreach (array_keys(VYD_CATEGORIES) as $cat) {
            $this->assertArrayHasKey($cat, UCD_KINDS, 'každá kategorie faktur má účet');
        }
    }

    public function testMatchedPaymentsNeedNoConfirmation(): void
    {
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $inv = $this->invoice(1000, 'Úklid Smyšlený', ['status' => 'paid', 'paid_on' => '2026-03-10']);
        $this->tx(2500, 'Vlastník', '', '', ['unit_id' => $unit]);
        $this->tx(-1000, 'Úklid', '', '', ['invoice_id' => $inv]);
        $this->assertSame([], ucd_open(2026));
        $this->assertSame(['vlastnik', 'faktura'], array_column(ucd_txs(2026), 'kind'));
    }

    public function testSuggestionsFromWordsOwnAccountAndDirection(): void
    {
        $this->account('2000145399', '0800');
        $fee = $this->tx(-59, '', 'Poplatek za vedení účtu');
        $move = $this->tx(-5000, 'Fond', 'spoření', '2000145399/0800');
        $interest = $this->tx(3.2, '', 'Připsaný úrok');
        $health = $this->tx(-2700, 'VZP', 'zdravotní pojištění');
        $unknown = $this->tx(-700, 'Karel Smyšlený', 'dle dohody');
        $o = $this->open();
        $this->assertSame('poplatek', $o[$fee]['pick']);
        $this->assertSame('prevod', $o[$move]['pick']);
        $this->assertSame('urok', $o[$interest]['pick']);
        $this->assertSame('odvody', $o[$health]['pick'], 'zdravotní pojištění není pojištění domu');
        $this->assertSame('', $o[$unknown]['pick'], 'co web nepozná, nehádá');
        $this->assertCount(5, array_filter(ucd_journal(2026), fn($r) => $r['kind'] === ''), 'návrh bez potvrzení se nezaúčtuje');
    }

    public function testConfirmIsRememberedForTheSameAccount(): void
    {
        $a = $this->tx(-700, 'Karel Smyšlený', 'dle dohody', '19-2000145399/0800');
        $b = $this->tx(-900, 'K. S.', 'duben', '19-2000145399/0800');
        $in = $this->tx(900, 'K. S.', 'zpět', '19-2000145399/0800');
        $this->assertNull(ucd_confirm($a, 'uklid', self::ME));
        $o = $this->open();
        $this->assertArrayNotHasKey($a, $o);
        $this->assertSame('uklid', $o[$b]['pick']);
        $this->assertSame('', $o[$in]['pick'], 'pravidlo pro výdaj neplatí pro příjem');
        $this->assertSame('Předseda Zkušební', array_column(ucd_txs(2026), 'by', 'id')[$a]);
        $this->assertTrue(ucd_reopen($a));
        $this->assertArrayHasKey($a, $this->open());
    }

    public function testConfirmRejectsWrongDirectionAndPairedPayments(): void
    {
        $out = $this->tx(-100);
        $in = $this->tx(100);
        $this->assertNotNull(ucd_confirm($out, 'urok', self::ME));
        $this->assertNotNull(ucd_confirm($in, 'uklid', self::ME));
        $this->assertNotNull(ucd_confirm($out, 'faktura', self::ME), 'úhrada faktury jen s konkrétní fakturou');
        $this->assertNotNull(ucd_confirm($in, 'vlastnik', self::ME), 'platbu vlastníka určuje spárování s bytem');
        $this->assertNotNull(ucd_confirm($out, 'nesmysl', self::ME));
        $this->assertNotNull(ucd_confirm(999999, 'uklid', self::ME));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM ucd_tx'));
    }

    public function testInvoiceIsSuggestedPairedAndCanBeUnpaired(): void
    {
        $a = $this->invoice(6800, 'Úklid Smyšlený s.r.o.', ['number' => 'A1']);
        $b = $this->invoice(6800, 'Teplárna Smyšlená a.s.', ['number' => 'B1']);
        $pending = $this->invoice(6800, 'Jiný Dodavatel', ['number' => 'C1', 'approval' => 'pending']);
        $t = $this->tx(-6800, 'TEPLARNA SMYSLENA', '');
        $row = $this->open()[$t];
        $this->assertSame("faktura:$b", $row['pick'], 'podle názvu dodavatele i bez diakritiky');
        $this->assertEqualsCanonicalizing([$a, $b], array_map('intval', array_column($row['invoices'], 'id')));
        $this->assertNotNull(ucd_confirm($t, "faktura:$pending", self::ME), 'neschválenou fakturu nejde označit jako zaplacenou');
        $this->assertNull(ucd_confirm($t, "faktura:$b", self::ME));
        $v = vyd_get($b);
        $this->assertSame(['paid', '2026-03-10', $t], [$v['status'], $v['paid_on'], (int) $v['bank_tx_id']]);
        $t2 = $this->tx(-6800, 'jiná');
        $this->assertNotNull(ucd_confirm($t2, "faktura:$b", self::ME), 'jednu fakturu nehradí dvě platby');
        $this->assertTrue(ucd_reopen($t));
        $this->assertSame(0, (int) vyd_get($b)['bank_tx_id']);
    }

    public function testAmbiguousInvoicesAreLeftToTheCommittee(): void
    {
        $this->invoice(500, 'Firma Alfa', ['number' => '1']);
        $this->invoice(500, 'Firma Alfa', ['number' => '2']);
        $t = $this->tx(-500, 'platba', '');
        $this->assertSame('', $this->open()[$t]['pick']);
        $this->assertCount(2, $this->open()[$t]['invoices']);
    }

    public function testJournalIsBalancedAndInvoiceCostIsCountedOnce(): void
    {
        $acc = $this->account();
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $inv = $this->invoice(6800.10, 'Úklid Smyšlený');
        $this->invoice(-300, 'Úklid Smyšlený', ['number' => 'dobropis']);
        $pay = $this->tx(-6800.10, 'Úklid Smyšlený');
        $this->assertNull(ucd_confirm($pay, "faktura:$inv", self::ME));
        $this->tx(2500.35, 'V', '', '', ['unit_id' => $unit, 'account_id' => $acc]);
        $fee = $this->tx(-59, '', 'poplatek');
        $this->assertNull(ucd_confirm($fee, 'poplatek', self::ME));
        $this->tx(-1, 'nezařazená');
        $j = ucd_journal(2026);
        $this->assertCount(6, $j);
        $l = ucd_ledger($j);
        $this->assertEqualsWithDelta(array_sum(array_column($l, 'md')), array_sum(array_column($l, 'd')), 0.001);
        $this->assertEqualsWithDelta(6500.10, $l['518']['balance'], 0.001, 'náklad jednou, dobropis ho snižuje');
        $this->assertEqualsWithDelta(-(-300), $l['321']['balance'], 0.001, 'uhrazená faktura se vyrovná, zbývá dobropis');
        $this->assertEqualsWithDelta(2500.35 - 6800.10 - 59, $l['221']['balance'], 0.001, 'nezařazená platba v obratech není');
        $this->assertSame('Služby', $l['518']['group']);
        $csv = vyd_csv(ucd_csv_rows($j));
        $this->assertStringContainsString('NEZAŘAZENO', $csv);
        $this->assertStringContainsString('6800,10', $csv);
    }

    public function testChecksFindDoubleCostAndDifferentAmount(): void
    {
        $this->invoice(1200, 'Revize Smyšlená', ['number' => 'R7', 'category' => 'revize']);
        $t = $this->tx(-1200, 'neznámý');
        $this->assertNull(ucd_confirm($t, 'revize', self::ME));
        $bad = $this->invoice(1000, 'Firma', ['number' => 'X9']);
        $this->tx(-900, 'Firma', '', '', ['invoice_id' => $bad]);
        q('UPDATE vyd_invoices SET bank_tx_id = 1 WHERE id = ?', [$bad]);
        $txs = ucd_txs(2026);
        $texts = implode("\n", array_column(ucd_checks(2026, $txs, ucd_journal(2026, $txs)), 'text'));
        $this->assertStringContainsString('dvakrát', $texts);
        $this->assertStringContainsString('X9', $texts);
    }

    public function testOwnAccountNumbers(): void
    {
        $this->assertNull(ucd_accounts_save(['uklid' => '518.200', 'energie' => '', 'poplatek' => '549']));
        $this->assertSame('518.200', ucd_accounts()['uklid']);
        $this->assertSame('502', ucd_accounts()['energie']);
        foreach (['400', '5', '99999999', '=1+1', '51a', "518\n"] as $bad) {
            $this->assertFalse(ucd_account_ok($bad), $bad);
        }
        $this->assertNotNull(ucd_accounts_save(['uklid' => '400']));
        $this->assertSame('518.200', ucd_accounts()['uklid'], 'chybný účet nic nepřepíše');
    }

    public function testAiIsOffUntilTheContractCoversIt(): void
    {
        $this->assertSame('off', BETA_FEATURES['ai-denik'][3]);
        if (!str_contains(PLATFORM_DPA, 'text odchozích plateb')) {
            $this->assertFalse(ucd_ai_on());
        }
    }

    public function testAiGetsOnlyOutgoingTextAndOnlySuggests(): void
    {
        $prompts = [];
        $GLOBALS['AIF_FAKE'] = function (string $s, string $p) use (&$prompts): array {
            $prompts[] = $p;
            return ['text' => '{"items":[{"i":1,"kind":"uklid","why":"mytí schodiště"},{"i":2,"kind":"vlastnik","why":"x"},{"i":9,"kind":"uklid"}]}'];
        };
        $a = $this->tx(-1234.5, 'Čisté schody', 'mytí 777 123 456 info@example.com', '19-2000145399/0800');
        $b = $this->tx(-1300, 'Čisté schody', 'mytí 777 123 456 info@example.com', '19-2000145399/0800');
        $c = $this->tx(-50, 'Něco <b>', 'jiného');
        $this->tx(4000, 'Jan Tajný', 'nájem bytu');
        $this->assertSame(['count' => 2, 'asked' => 3], ucd_ai(2026));
        $this->assertCount(1, $prompts);
        foreach (['Tajný', '777', 'example.com', '2000145399', '1234', '<b>'] as $secret) {
            $this->assertStringNotContainsString($secret, $prompts[0]);
        }
        $this->assertSame(1, substr_count($prompts[0], 'Čisté schody'), 'stejná platba jde do dotazu jednou');
        $o = $this->open();
        $this->assertSame(['uklid', 'uklid', ''], [$o[$a]['pick'], $o[$b]['pick'], $o[$c]['pick']]);
        $this->assertStringContainsString('AI', $o[$a]['why']);
        $this->assertSame('', array_column(ucd_txs(2026), 'kind', 'id')[$a], 'AI jen navrhuje, potvrzuje člověk');
    }

    public function testAiErrorIsReported(): void
    {
        $this->tx(-10, 'Něco', 'jiného');
        $GLOBALS['AIF_FAKE'] = fn() => ['text' => 'nevím'];
        $this->assertArrayHasKey('error', ucd_ai(2026));
    }
}
