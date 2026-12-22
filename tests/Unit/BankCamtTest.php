<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Výpis z banky ve formátu XML camt.053 pro párování plateb (app/bank_lib.php: bank_parse_camt, bank_parse,
 * bank_statement_problem). Vzorové výpisy jsou vymyšlené: jména, čísla účtů (kód banky 9999 neexistuje, IBAN má
 * kontrolní číslice 00) ani reference nepatří nikomu skutečnému.
 */
final class BankCamtTest extends TestCase
{
    private const NS = 'urn:iso:std:iso:20022:tech:xsd:camt.053.001.02';

    /** Jedna položka výpisu (Ntry). $f: amount, ccy, ind, date, sts, ref, ntryRef, rvsl, details (hotové XML uvnitř NtryDtls). */
    private static function entry(array $f): string
    {
        return '<Ntry>' . (isset($f['ntryRef']) ? '<NtryRef>' . $f['ntryRef'] . '</NtryRef>' : '')
            . '<Amt Ccy="' . ($f['ccy'] ?? 'CZK') . '">' . $f['amount'] . '</Amt><CdtDbtInd>' . ($f['ind'] ?? 'CRDT') . '</CdtDbtInd>'
            . (isset($f['rvsl']) ? '<RvslInd>true</RvslInd>' : '') . '<Sts>' . ($f['sts'] ?? 'BOOK') . '</Sts>'
            . (isset($f['date']) ? '<BookgDt><Dt>' . $f['date'] . '</Dt></BookgDt>' : '') . (isset($f['valDate']) ? '<ValDt><Dt>' . $f['valDate'] . '</Dt></ValDt>' : '')
            . (isset($f['ref']) ? '<AcctSvcrRef>' . $f['ref'] . '</AcctSvcrRef>' : '')
            . (isset($f['details']) ? '<NtryDtls>' . $f['details'] . '</NtryDtls>' : '') . '</Ntry>';
    }

    /** Podrobnosti platby (TxDtls). $f: e2e, strd, ustrd, name, iban, other, bank, amount. */
    private static function details(array $f): string
    {
        return '<TxDtls><Refs>' . (isset($f['txRef']) ? '<AcctSvcrRef>' . $f['txRef'] . '</AcctSvcrRef>' : '') . '<EndToEndId>' . ($f['e2e'] ?? 'NOTPROVIDED') . '</EndToEndId></Refs>'
            . (isset($f['amount']) ? '<AmtDtls><TxAmt><Amt Ccy="CZK">' . $f['amount'] . '</Amt></TxAmt></AmtDtls>' : '')
            . '<RltdPties><Dbtr><Nm>' . ($f['name'] ?? '') . '</Nm></Dbtr><DbtrAcct><Id>'
            . (isset($f['iban']) ? '<IBAN>' . $f['iban'] . '</IBAN>' : '<Othr><Id>' . ($f['other'] ?? '') . '</Id></Othr>') . '</Id></DbtrAcct></RltdPties>'
            . (isset($f['bank']) ? '<RltdAgts><DbtrAgt><FinInstnId><ClrSysMmbId><MmbId>' . $f['bank'] . '</MmbId></ClrSysMmbId></FinInstnId></DbtrAgt></RltdAgts>' : '')
            . '<RmtInf>' . (isset($f['strd']) ? '<Strd><CdtrRefInf><Ref>' . $f['strd'] . '</Ref></CdtrRefInf></Strd>' : '')
            . (isset($f['ustrd']) ? '<Ustrd>' . $f['ustrd'] . '</Ustrd>' : '') . '</RmtInf></TxDtls>';
    }

    private static function stmt(string ...$entries): string
    {
        return '<Stmt><Id>VYPIS</Id><Acct><Id><IBAN>CZ0099990000000000123456</IBAN></Id><Ccy>CZK</Ccy></Acct>' . implode('', $entries) . '</Stmt>';
    }

    private static function doc(string ...$stmts): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<Document xmlns="' . self::NS . '"><BkToCstmrStmt><GrpHdr><MsgId>VZOR-1</MsgId></GrpHdr>'
            . implode('', $stmts) . '</BkToCstmrStmt></Document>';
    }

    public function testIncomingPaymentHasSameShapeAsGpc(): void
    {
        $xml = self::doc(self::stmt(self::entry(['amount' => '2600.50', 'date' => '2026-11-10', 'ref' => 'VZOR-A1', 'ntryRef' => '1',
            'details' => self::details(['strd' => 'VS:0004801', 'name' => 'Jan Vzorový', 'iban' => 'CZ0099990000190000012345', 'ustrd' => 'Zálohy listopad'])])));
        $txs = bank_parse($xml);
        $this->assertSame([['id' => 'camt:VZOR-A1', 'date' => '2026-11-10', 'amount' => 2600.5, 'vs' => '4801', 'account' => '19-12345/9999',
            'name' => 'Jan Vzorový', 'message' => 'Zálohy listopad']], $txs);
        $this->assertSame($txs, bank_parse_camt($xml));
        // Stejné klíče jako bank_parse_gpc() – bank_store() s nimi pracuje beze změny.
        $gpc = bank_parse_gpc(str_pad('075', 60, '0') . '2' . str_pad('', 30, '0') . '101126' . str_pad('', 20));
        $this->assertSame(array_keys($gpc[0]), array_keys($txs[0]));
        // Formát se pozná podle obsahu: BOM a mezery na začátku nevadí.
        $this->assertSame($txs, bank_parse("\xEF\xBB\xBF \n" . $xml));
    }

    public function testVariableSymbolSources(): void
    {
        $vs = fn(array $d) => bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '100.00', 'date' => '2026-11-10', 'details' => self::details($d)]))))[0]['vs'];
        $this->assertSame('123', $vs(['strd' => 'VS:123']), 'strukturovaná reference podle standardu ČBA');
        $this->assertSame('4801', $vs(['strd' => '0000004801']), 'reference jen z číslic');
        $this->assertSame('10112', $vs(['e2e' => '/VS/0010112/SS//KS/0308']), 'EndToEndId');
        $this->assertSame('77', $vs(['e2e' => '77']));
        $this->assertSame('123', $vs(['ustrd' => 'Zálohy byt 5 VS:123']), 'nestrukturovaný text');
        $this->assertSame('123', $vs(['ustrd' => 'platba /VS123/KS0308']));
        $this->assertSame('123', $vs(['strd' => 'VS:123', 'e2e' => '999', 'ustrd' => 'VS:555']), 'strukturovaná reference má přednost');
        $this->assertSame('555', $vs(['e2e' => '999', 'ustrd' => 'VS:555']), 'označený VS má přednost před holým číslem');
        $this->assertSame('', $vs(['ustrd' => 'Zálohy za listopad 2026, byt 12']), 'číslo v textu bez značky VS není symbol');
        $this->assertSame('', $vs(['ustrd' => 'ODVS12 převod']), 'VS uvnitř slova se nebere');
        $this->assertSame('', $vs(['e2e' => 'NOTPROVIDED']));
    }

    public function testCounterAccountNameDateAndMessage(): void
    {
        $one = fn(array $e) => bank_parse_camt(self::doc(self::stmt(self::entry($e + ['amount' => '100.00', 'date' => '2026-11-10']))))[0];
        $this->assertSame('123456789/9999', $one(['details' => self::details(['other' => '123456789/9999'])])['account']);
        $this->assertSame('123456789/9999', $one(['details' => self::details(['other' => '123456789', 'bank' => '9999'])])['account'], 'kód banky z banky plátce');
        $this->assertSame('XX00VZOR0000000001', $one(['details' => self::details(['iban' => 'XX00 VZOR 0000 0000 01'])])['account'], 'cizí IBAN zůstane celý');
        $this->assertSame('123456/9999', bank_account_norm($one(['details' => self::details(['iban' => 'CZ0099990000000000123456'])])['account']));
        // Bez data zaúčtování se bere datum valuty; bez obojího se položka nenačte.
        $this->assertSame('2026-11-12', bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '5.00', 'valDate' => '2026-11-12']))))[0]['date']);
        $this->assertSame([], bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '5.00'])))));
        // Položka bez podrobností: prázdný protiúčet a jméno, klíče zůstávají.
        $bare = $one([]);
        $this->assertSame(['', '', '', ''], [$bare['vs'], $bare['account'], $bare['name'], $bare['message']]);
        $long = $one(['details' => self::details(['ustrd' => str_repeat('ž', 300)])]);
        $this->assertSame(255, mb_strlen($long['message']));
    }

    public function testOnlyBookedIncomingCzkPaymentsAreRead(): void
    {
        $xml = self::doc(self::stmt(
            self::entry(['amount' => '2600.00', 'date' => '2026-11-10', 'ref' => 'IN-1']),
            self::entry(['amount' => '900.00', 'ind' => 'DBIT', 'date' => '2026-11-11', 'ref' => 'OUT-1']),           // odchozí
            self::entry(['amount' => '300.00', 'date' => '2026-11-12', 'ref' => 'PEND-1', 'sts' => 'PDNG']),         // nezaúčtovaná
            self::entry(['amount' => '50.00', 'ccy' => 'EUR', 'date' => '2026-11-13', 'ref' => 'EUR-1']),            // jiná měna
            self::entry(['amount' => '0.00', 'date' => '2026-11-14', 'ref' => 'NULA-1']),
            self::entry(['amount' => '2600.00', 'ind' => 'DBIT', 'rvsl' => true, 'date' => '2026-11-15', 'ref' => 'STORNO-1']),   // storno příchozí platby
            self::entry(['amount' => '900.00', 'rvsl' => true, 'date' => '2026-11-16', 'ref' => 'STORNO-2'])          // vrácená odchozí platba
        ));
        $txs = bank_parse_camt($xml);
        $this->assertSame(['camt:IN-1', 'camt:STORNO-1'], array_column($txs, 'id'));
        $this->assertSame([2600.0, -2600.0], array_column($txs, 'amount'));
        // Stav v novějších verzích schématu je Sts/Cd.
        $v8 = str_replace(['<Sts>BOOK</Sts>', 'camt.053.001.02'], ['<Sts><Cd>BOOK</Cd></Sts>', 'camt.053.001.08'], self::doc(self::stmt(self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'ref' => 'V8']))));
        $this->assertSame(['camt:V8'], array_column(bank_parse_camt($v8), 'id'));
    }

    public function testStableIdsAndDoubleUpload(): void
    {
        // Reference banky → stejný identifikátor při každém čtení.
        $withRef = self::doc(self::stmt(self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'ref' => 'REF-9', 'ntryRef' => '1'])));
        $this->assertSame('camt:REF-9', bank_parse_camt($withRef)[0]['id']);
        // Jen NtryRef (pořadí ve výpisu) nestačí – v dalším výpisu je znovu „1“: přidá se datum a částka.
        $a = bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'ntryRef' => '1']))))[0]['id'];
        $b = bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '10.00', 'date' => '2026-12-10', 'ntryRef' => '1']))))[0]['id'];
        $this->assertSame('camt:1:2026-11-10:1000', $a);
        $this->assertNotSame($a, $b);
        // Bez referencí: otisk z data, částky, VS a protiúčtu; dvě shodné platby v jednom výpisu se rozliší pořadím.
        $e = self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'details' => self::details(['strd' => 'VS:7', 'other' => '1/9999'])]);
        $other = self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'details' => self::details(['strd' => 'VS:8', 'other' => '1/9999'])]);
        $ids = array_column(bank_parse_camt(self::doc(self::stmt($e, $e, $other))), 'id');
        $this->assertCount(3, array_unique($ids));
        $this->assertSame($ids, array_column(bank_parse_camt(self::doc(self::stmt($e, $e, $other))), 'id'));
        $this->assertMatchesRegularExpression('/^camt:[0-9a-f]{32}:1$/', $ids[0]);
        // Dlouhá reference se vejde do sloupce tx_id (80 znaků).
        $long = bank_parse_camt(self::doc(self::stmt(self::entry(['amount' => '10.00', 'date' => '2026-11-10', 'ref' => str_repeat('R', 200)]))))[0]['id'];
        $this->assertLessThanOrEqual(80, strlen($long));

        // Dvojí nahrání téhož výpisu: podruhé se nic neuloží.
        $u = 'T' . random_int(1000000, 9999999);
        $vs = bank_vs((string) val('SELECT vs FROM unit_accounts WHERE unit_id = 4'));
        $xml = self::doc(self::stmt(
            self::entry(['amount' => '2600.00', 'date' => '2026-11-10', 'ref' => "$u-1", 'details' => self::details(['strd' => "VS:$vs", 'name' => 'Jan Vzorový'])]),
            self::entry(['amount' => '10.00', 'date' => '2026-11-11', 'ref' => "$u-2", 'details' => self::details(['ustrd' => 'bez symbolu'])]),
            self::entry(['amount' => '500.00', 'ind' => 'DBIT', 'date' => '2026-11-11', 'ref' => "$u-3"])
        ));
        try {
            $this->assertSame([2, 1, 1], bank_store(bank_parse($xml), 'soubor'));
            $this->assertSame([0, 0, 0], bank_store(bank_parse($xml), 'soubor'));
            $this->assertSame(4, (int) val('SELECT unit_id FROM bank_tx WHERE tx_id = ?', ["camt:$u-1"]));
        } finally {
            q('DELETE FROM bank_tx WHERE tx_id LIKE ?', ["camt:$u-%"]);
        }
    }

    public function testMoreStatementsAndBatchEntry(): void
    {
        $xml = self::doc(
            self::stmt(self::entry(['amount' => '100.00', 'date' => '2026-11-10', 'ref' => 'S1-1'])),
            self::stmt(self::entry(['amount' => '200.00', 'date' => '2026-12-10', 'ref' => 'S2-1']), self::entry(['amount' => '300.00', 'date' => '2026-12-11', 'ref' => 'S2-2']))
        );
        $this->assertSame(['camt:S1-1', 'camt:S2-1', 'camt:S2-2'], array_column(bank_parse_camt($xml), 'id'));
        // Hromadná položka: každá platba v ní má svou částku, plátce a symbol.
        $batch = self::entry(['amount' => '300.00', 'date' => '2026-11-10', 'ref' => 'DAVKA', 'details' => self::details(['amount' => '100.00', 'strd' => 'VS:1', 'name' => 'První Vzorová'])
            . self::details(['amount' => '200.00', 'strd' => 'VS:2', 'name' => 'Druhý Vzorový', 'txRef' => 'DAVKA-B'])]);
        $txs = bank_parse_camt(self::doc(self::stmt($batch)));
        $this->assertSame([['camt:DAVKA:1', 100.0, '1', 'První Vzorová'], ['camt:DAVKA-B', 200.0, '2', 'Druhý Vzorový']],
            array_map(fn($t) => [$t['id'], $t['amount'], $t['vs'], $t['name']], $txs));
    }

    public function testInvalidAndUnsafeXmlIsRejectedWithReason(): void
    {
        $valid = self::doc(self::stmt(self::entry(['amount' => '100.00', 'date' => '2026-11-10', 'ref' => 'OK-1'])));
        $this->assertSame('', bank_statement_problem($valid));

        $broken = substr($valid, 0, -40);
        $this->assertSame([], bank_parse($broken));
        $this->assertStringStartsWith('Soubor není platné XML', bank_statement_problem($broken));
        $this->assertSame([], bank_parse('<<<'));
        $this->assertStringStartsWith('Soubor není platné XML', bank_statement_problem('<<<'));

        // DOCTYPE a entity: soubor se k parseru vůbec nedostane (žádné čtení souborů, žádné nafukování entit).
        $secret = sys_get_temp_dir() . '/camt-tajne-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($secret, 'TAJNY-OBSAH');
        try {
            $xxe = '<?xml version="1.0"?><!DOCTYPE Document [<!ENTITY x SYSTEM "file://' . $secret . '">]>'
                . '<Document xmlns="' . self::NS . '"><BkToCstmrStmt>' . self::stmt(self::entry(['amount' => '100.00', 'date' => '2026-11-10', 'ref' => 'XXE',
                    'details' => '<TxDtls><RmtInf><Ustrd>&x;</Ustrd></RmtInf></TxDtls>'])) . '</BkToCstmrStmt></Document>';
            $this->assertSame([], bank_parse($xxe));
            $this->assertStringContainsString('DOCTYPE', bank_statement_problem($xxe));
            $this->assertStringNotContainsString('TAJNY-OBSAH', bank_statement_problem($xxe));
        } finally {
            unlink($secret);
        }
        $bomb = '<?xml version="1.0"?><!doctype Document [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;">]><Document><BkToCstmrStmt><Stmt/></BkToCstmrStmt></Document>';
        $this->assertSame([], bank_parse($bomb));
        $this->assertStringContainsString('z bezpečnostních důvodů', bank_statement_problem($bomb));

        // Příliš velký soubor se nečte.
        $big = self::doc(self::stmt(self::entry(['amount' => '1.00', 'date' => '2026-11-10']) . '<!-- ' . str_repeat('x', BANK_CAMT_MAX_BYTES) . ' -->'));
        $this->assertSame([], bank_parse($big));
        $this->assertStringContainsString('nejvýše 5 MB', bank_statement_problem($big));
    }

    public function testOtherXmlIsRejectedWithReason(): void
    {
        $cases = [
            'průběžný přehled pohybů camt.052' => '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.052.001.02"><BkToCstmrAcctRpt><Rpt/></BkToCstmrAcctRpt></Document>',
            'oznámení o jednotlivé platbě camt.054' => '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.02"><BkToCstmrDbtCdtNtfctn><Ntfctn/></BkToCstmrDbtCdtNtfctn></Document>',
            'není to výpis z účtu camt.053: začíná prvkem <dataPack>' => '<?xml version="1.0"?><dat:dataPack xmlns:dat="urn:vzor"/>',
            'uložená webová stránka (HTML)' => '<html><head><title>Bankovnictví</title></head><body></body></html>',
            'není žádný výpis (prvek Stmt)' => self::doc(),
            'neobsahuje žádnou zaúčtovanou položku' => self::doc(self::stmt()),
            'je položek 2, ale žádná příchozí platba – jsou to jen odchozí platby' => self::doc(self::stmt(
                self::entry(['amount' => '1.00', 'ind' => 'DBIT', 'date' => '2026-11-10']), self::entry(['amount' => '2.00', 'ind' => 'DBIT', 'date' => '2026-11-10']))),
            'příchozích plateb v jiné měně je 1' => self::doc(self::stmt(self::entry(['amount' => '1.00', 'ccy' => 'EUR', 'date' => '2026-11-10']))),
        ];
        foreach ($cases as $expected => $xml) {
            $this->assertSame([], bank_parse($xml), $expected);
            $this->assertStringContainsString($expected, bank_statement_problem($xml));
        }
    }

    public function testScreenAndHelpNameTheFormat(): void
    {
        $this->assertStringContainsString('XML camt.053', bank_statement_expected());
        $root = dirname(__DIR__, 2);
        $view = (string) file_get_contents($root . '/app/views/ext/bank/fio.php');
        $this->assertStringContainsString('accept=".xml,.gpc,.abo,.csv,.txt"', $view);
        $this->assertStringContainsString('Výpis ve formátu XML camt.053, GPC/ABO', $view);
        $this->assertStringContainsString('XML camt.053', (string) file_get_contents($root . '/app/help/parovani-plateb.php'));
    }
}
