<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Účty u jiných bank: výpisy CAMT.053, MT940, GPC a CSV (app/ext/bankstmt_lib.php). Smyšlená čísla účtů. */
final class BankStatementTest extends TestCase
{
    private array $accounts = [];

    protected function tearDown(): void
    {
        foreach ($this->accounts as $id) {
            q('DELETE FROM bank_tx WHERE account_id = ?', [$id]);
            q('DELETE FROM bank_accounts WHERE id = ?', [$id]);
        }
        $this->accounts = [];
    }

    private const CAMT = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02"><BkToCstmrStmt><GrpHdr><MsgId>1</MsgId></GrpHdr>
<Stmt><Id>S1</Id><Acct><Id><IBAN>CZ6508000000192000145399</IBAN></Id><Ccy>CZK</Ccy></Acct>
<Bal><Tp><CdOrPrtry><Cd>OPBD</Cd></CdOrPrtry></Tp><Amt Ccy="CZK">1000.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>2025-01-01</Dt></Dt></Bal>
<Bal><Tp><CdOrPrtry><Cd>CLBD</Cd></CdOrPrtry></Tp><Amt Ccy="CZK">3100.50</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>2025-01-31</Dt></Dt></Bal>
<Ntry><NtryRef>R1</NtryRef><Amt Ccy="CZK">2600.50</Amt><CdtDbtInd>CRDT</CdtDbtInd><BookgDt><Dt>2025-01-10</Dt></BookgDt><AcctSvcrRef>A100</AcctSvcrRef>
 <NtryDtls><TxDtls><Refs><EndToEndId>/VS/0010112/SS//KS/0308</EndToEndId></Refs><RltdPties><Dbtr><Nm>Novák Petr</Nm></Dbtr><DbtrAcct><Id><IBAN>CZ0301000000001234567890</IBAN></Id></DbtrAcct></RltdPties>
 <RmtInf><Ustrd>Zálohy leden</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
<Ntry><Amt Ccy="CZK">500.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><BookgDt><Dt>2025-01-20</Dt></BookgDt><AcctSvcrRef>A101</AcctSvcrRef>
 <NtryDtls><TxDtls><RltdPties><Cdtr><Nm>Úklid Test s.r.o.</Nm></Cdtr><CdtrAcct><Id><IBAN>CZ5503000000001000000005</IBAN></Id></CdtrAcct></RltdPties>
 <RmtInf><Strd><CdtrRefInf><Ref>2025011</Ref></CdtrRefInf></Strd></RmtInf></TxDtls></NtryDtls></Ntry>
</Stmt></BkToCstmrStmt></Document>
XML;

    public function testCamt053(): void
    {
        $r = bank_stmt_parse(self::CAMT);
        $this->assertIsArray($r);
        $this->assertSame('CAMT.053', $r['format']);
        $this->assertSame('19-2000145399', $r['info']['number']);
        $this->assertSame('0800', $r['info']['bank_code']);
        $this->assertSame(3100.5, $r['info']['balance']);
        $this->assertSame('2025-01-31', $r['info']['date']);
        $this->assertCount(2, $r['txs']);
        [$in, $out] = $r['txs'];
        $this->assertSame(['camt:A100', '2025-01-10', 2600.5, false, '10112', '1234567890/0100', 'Novák Petr'], [$in['id'], $in['date'], $in['amount'], $in['out'], $in['vs'], $in['account'], $in['name']]);
        $this->assertSame([-500.0, true, '2025011', '1000000005/0300', 'Úklid Test s.r.o.'], [$out['amount'], $out['out'], $out['vs'], $out['account'], $out['name']]);
    }

    public function testCamtRejectsDtd(): void
    {
        $evil = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><Document><BkToCstmrStmt>&e;</BkToCstmrStmt></Document>';
        $this->assertIsString(bank_stmt_parse($evil));
        $this->assertStringContainsString('DTD', bank_stmt_parse($evil));
    }

    public function testMt940(): void
    {
        $mt = ":20:STMT1\n:25:CZ6508000000192000145399\n:28C:1/1\n:60F:C250101CZK1000,00\n"
            . ":61:2501100110C2600,50NTRFNONREF//B100\n:86:?20Zálohy leden ?21VS:10112 ?31CZ0301000000001234567890 ?32Novák Petr\n"
            . ":61:2501200120D500,00NTRFNONREF//B101\n:86:Úklid VS 2025011\n:62F:C250131CZK3100,50\n-";
        $r = bank_stmt_parse($mt);
        $this->assertIsArray($r);
        $this->assertSame('MT940', $r['format']);
        $this->assertSame('19-2000145399', $r['info']['number']);
        $this->assertSame(3100.5, $r['info']['balance']);
        $this->assertSame('2025-01-31', $r['info']['date']);
        $this->assertCount(2, $r['txs']);
        $this->assertSame([2600.5, '10112', '2025-01-10', '1234567890/0100'], [$r['txs'][0]['amount'], $r['txs'][0]['vs'], $r['txs'][0]['date'], $r['txs'][0]['account']]);
        $this->assertSame([-500.0, true, '2025011'], [$r['txs'][1]['amount'], $r['txs'][1]['out'], $r['txs'][1]['vs']]);
    }

    public function testGpcWithOutgoingAndBalance(): void
    {
        $pad = fn(string $s, int $n) => str_pad($s, $n);
        $head = '074' . str_pad('2000145399', 16, '0', STR_PAD_LEFT) . $pad('SVJ TEST', 20) . '010125' . str_pad('100000', 14, '0', STR_PAD_LEFT) . '+'
            . str_pad('310050', 14, '0', STR_PAD_LEFT) . '+' . str_pad('50000', 14, '0', STR_PAD_LEFT) . '0' . str_pad('260050', 14, '0', STR_PAD_LEFT) . '0' . '001' . '310125';
        $line = fn(string $code, string $amount, string $vs, string $date) => '075' . str_pad('2000145399', 16, '0', STR_PAD_LEFT) . str_pad('1234567890', 16, '0', STR_PAD_LEFT)
            . str_pad('7', 13, '0', STR_PAD_LEFT) . str_pad($amount, 12, '0', STR_PAD_LEFT) . $code . str_pad($vs, 10, '0', STR_PAD_LEFT) . '00' . '0100' . '0308' . '0000000000' . $date . $pad('NOVAK', 20);
        $data = $head . "\n" . $line('2', '260050', '10112', '100125') . "\n" . $line('1', '50000', '2025011', '200125');
        $r = bank_stmt_parse($data);
        $this->assertIsArray($r, is_string($r) ? $r : '');
        $this->assertSame('GPC', $r['format']);
        $this->assertSame(3100.5, $r['info']['balance']);
        $this->assertSame('2025-01-31', $r['info']['date']);
        $this->assertSame([2600.5, -500.0], array_column($r['txs'], 'amount'));
        $this->assertSame([false, true], array_column($r['txs'], 'out'));
        $this->assertSame(1, count(bank_parse_gpc($data)), 'nahrání v Platbách bere dál jen příchozí');
    }

    public function testCsvIncludesOutgoingOnlyForAccounts(): void
    {
        $csv = "Datum;Částka;VS;Protiúčet\n10.01.2025;2600,50;10112;1234567890/0100\n20.01.2025;-500;2025011;1000000005/0300\n";
        $this->assertCount(1, bank_parse_csv($csv));
        $r = bank_stmt_parse($csv);
        $this->assertSame('CSV', $r['format']);
        $this->assertCount(2, $r['txs']);
        $this->assertNull($r['info']['balance']);
        $this->assertIsString(bank_stmt_parse('nesmysl bez záhlaví'));
    }

    public function testImportStoresMovesAndBalanceOnce(): void
    {
        [$id, $err] = bank_stmt_account_save(['name' => 'Fond ČS test', 'kind' => 'provozni']);
        $this->assertSame([], $err);
        $this->accounts[] = $id;
        $this->assertSame('vypis', fio_account($id)['provider']);
        $this->assertSame(0, (int) fio_accounts(true)[array_search($id, array_column(fio_accounts(true), 'id'))]['has_token'], 'denní stahování Fio účet přeskočí');
        [$ok, $text] = bank_stmt_import($id, self::CAMT);
        $this->assertTrue($ok, $text);
        $this->assertStringContainsString('CAMT.053', $text);
        $acc = fio_account($id);
        $this->assertSame(['19-2000145399', '0800', 3100.5, '2025-01-31'], [$acc['number'], $acc['bank_code'], (float) $acc['balance'], $acc['balance_at']]);
        $this->assertSame(2, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ?', [$id]));
        [$ok] = bank_stmt_import($id, self::CAMT);
        $this->assertTrue($ok);
        $this->assertSame(2, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ?', [$id]), 'bez zdvojení');
        // výpis k jinému účtu se odmítne
        [$ok, $text] = bank_stmt_import($id, str_replace('CZ6508000000192000145399', 'CZ6508000000000000000123', self::CAMT));
        $this->assertFalse($ok);
        $this->assertStringContainsString('ne k účtu', $text);
        $this->assertSame([false, 'Účet není účet z výpisu.'], bank_stmt_import(999999, self::CAMT));
    }

    public function testScreenAndTask(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_banka.php');
        $this->assertStringContainsString("\$action === 'stmt_upload'", $routes);
        $this->assertStringContainsString('import_upload_problem($file, BANK_STMT_MAX_BYTES', $routes);
        $view = (string) file_get_contents($root . '/app/views/ext/bank/fio.php');
        $this->assertStringContainsString('Účet u jiné banky', $view);
        $this->assertStringContainsString('enctype="multipart/form-data"', $view);
        $this->assertArrayHasKey('banky-api', operator_todo());
        $this->assertContains('banky-api', OPERATOR_TODO_MANUAL);
    }

    /** Bez reference banky má položka jen pořadí ve výpisu (NtryRef): stejné pořadí v dalším výpisu nesmí být „už nahráno“. */
    public function testEntryOrderAloneIsNotAnIdentifier(): void
    {
        $noRef = fn(string $date) => str_replace(['<AcctSvcrRef>A100</AcctSvcrRef>', '2025-01-10'], ['', $date], self::CAMT);
        $a = bank_stmt_parse($noRef('2025-01-10'));
        $b = bank_stmt_parse($noRef('2025-02-10'));
        $find = fn(array $r) => array_values(array_filter(array_column($r['txs'] ?? $r[1] ?? [], 'id'), fn($id) => str_starts_with((string) $id, 'camt:R1')))[0] ?? null;
        $this->assertNotNull($find($a));
        $this->assertNotSame($find($a), $find($b));
        $this->assertSame($find($a), $find(bank_stmt_parse($noRef('2025-01-10'))), 'stejný výpis dá stejný identifikátor');
    }
}
