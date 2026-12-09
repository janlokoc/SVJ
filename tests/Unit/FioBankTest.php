<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Fio banka – plná podpora (app/ext/fio_lib.php): víc účtů, odchozí platby a faktury, příkazy k podpisu, zůstatky,
 * hlídání tokenu, zapamatovaní plátci a automatické upomínky. Banka se nevolá – odpovědi podstrkuje $GLOBALS['FIO_HTTP'].
 */
final class FioBankTest extends TestCase
{
    private const TOKEN = 'TestTokenAbcdefghijklmnopqrstuvwxyz0123456789';
    private const SUPPLIER_ACC = '1000000005/0300';
    private array $calls = [];
    private array $accounts = [];
    private array $invoices = [];
    private array $tx = [];

    protected function setUp(): void
    {
        parent::setUp();
        fio_ready();
        bank_ready();
        vyd_ready();
        $this->calls = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['FIO_HTTP']);
        foreach ($this->accounts as $id) {
            q('DELETE FROM bank_tokens WHERE account_id = ?', [$id]);
            q('DELETE FROM bank_accounts WHERE id = ?', [$id]);
            q('DELETE FROM bank_orders WHERE account_id = ?', [$id]);
            q('DELETE FROM bank_tx WHERE account_id = ?', [$id]);
        }
        foreach ($this->invoices as $id) {
            q('DELETE FROM vyd_invoices WHERE id = ?', [$id]);
        }
        foreach ($this->tx as $txId) {
            q('DELETE FROM bank_tx WHERE tx_id = ?', [$txId]);
        }
        q("DELETE FROM bank_payers WHERE counter_account LIKE '19-2000145399/%' OR counter_account = '1000000005/0300'");
        $this->accounts = $this->invoices = $this->tx = [];
    }

    /** Odpověď Fio JSON podle dokumentace (kap. 5.3.1.6). */
    private static function statement(array $txs, float $balance = 12345.67, string $dateEnd = '2026-12-02+0100'): string
    {
        $col = fn($v, int $id) => $v === null ? null : ['value' => $v, 'name' => 'x', 'id' => $id];
        $list = [];
        foreach ($txs as $t) {
            $list[] = ['column22' => $col($t['id'], 22), 'column0' => $col($t['date'], 0), 'column1' => $col($t['amount'], 1), 'column14' => $col('CZK', 14),
                'column2' => $col($t['acc'] ?? null, 2), 'column3' => $col($t['bank'] ?? null, 3), 'column10' => $col($t['name'] ?? null, 10),
                'column4' => $col($t['ks'] ?? null, 4), 'column5' => $col($t['vs'] ?? null, 5), 'column6' => $col($t['ss'] ?? null, 6),
                'column7' => $col($t['ident'] ?? null, 7), 'column16' => $col($t['msg'] ?? null, 16), 'column8' => $col('Bezhotovostní příjem', 8)];
        }
        return json_encode(['accountStatement' => ['info' => ['accountId' => '2000145399', 'bankId' => '2010', 'currency' => 'CZK', 'iban' => 'CZ1220100000002000145399',
            'bic' => 'FIOBCZPPXXX', 'openingBalance' => 100.0, 'closingBalance' => $balance, 'dateStart' => '2026-09-04+0200', 'dateEnd' => $dateEnd],
            'transactionList' => ['transaction' => $list]]], JSON_UNESCAPED_UNICODE);
    }

    /** Podstrčí odpovědi banky (po řadě; poslední se opakuje) a zapisuje volání. */
    private function fake(array $responses): void
    {
        $this->calls = [];
        $GLOBALS['FIO_HTTP'] = function (string $url, ?array $mp) use (&$responses): array {
            $this->calls[] = [$url, $mp];
            return count($responses) > 1 ? array_shift($responses) : $responses[0];
        };
    }

    private function account(string $kind = 'provozni', bool $canPay = true, string $until = ''): int
    {
        [$id, $err] = fio_account_save(['name' => 'Test ' . $kind, 'kind' => $kind, 'token' => self::TOKEN, 'can_pay' => $canPay ? '1' : '', 'token_until' => $until]);
        $this->assertSame([], $err);
        $this->accounts[] = $id;
        return $id;
    }

    private function invoice(array $over = []): int
    {
        [$d, $err] = vyd_validate($over + ['supplier_name' => 'Úklid Test s.r.o.', 'number' => 'F' . random_int(1000, 9999), 'issued_on' => '2026-11-20', 'due_on' => '2026-12-20',
            'amount' => '4 840', 'category' => 'uklid', 'pay_account' => self::SUPPLIER_ACC, 'pay_vs' => '2026112'], '2026-12-02');
        $this->assertSame([], $err);
        [$id, $e] = vyd_save($d, 0, ['id' => 1, 'name' => 'Test']);
        $this->assertNull($e);
        $this->invoices[] = $id;
        return $id;
    }

    /** Předměty zachycených e-mailů (dekódované). */
    private function subjects(): array
    {
        return array_map(fn($m) => mb_decode_mimeheader((string) $m['subject']), $this->mails());
    }

    private function uid(): string
    {
        return bin2hex(random_bytes(4));
    }

    // ---------- Starší historie ----------

    /** Tlačítko „Stáhnout starší historii“: dotaz od zvoleného dne (ne jen 90 dní), bez odemčení 422 → srozumitelná rada. */
    public function testOlderHistoryFromChosenDay(): void
    {
        $id = $this->account();
        $this->fake([[200, self::statement([])]]);
        [$ok] = fio_sync($id, '2026-12-02');
        $this->assertTrue($ok);
        $this->assertStringContainsString('/periods/' . self::TOKEN . '/2026-09-04/2026-12-02/', $this->calls[0][0], 'denně jen 90 dní');

        $txId = 7700000 + random_int(1, 99999);
        $this->tx[] = 'fio-' . $txId;
        $this->fake([[200, self::statement([['id' => $txId, 'date' => '2025-02-03+0100', 'amount' => 1500.0, 'acc' => '19-2000145399', 'bank' => '0800']])]]);
        [$ok, $text] = fio_sync($id, '2026-12-02', '2025-01-01');
        $this->assertTrue($ok, $text);
        $this->assertStringContainsString('/periods/' . self::TOKEN . '/2025-01-01/2026-12-02/', $this->calls[0][0]);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ? AND tx_date = ?', [$id, '2025-02-03']));
        [$ok] = fio_sync($id, '2026-12-02', '2025-01-01');
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ? AND tx_date = ?', [$id, '2025-02-03']), 'pohyb se nezdvojí');

        $this->fake([[422, '']]);
        [$ok, $text] = fio_sync($id, '2026-12-02', '2025-01-01');
        $this->assertFalse($ok);
        $this->assertSame(FIO_HISTORY_DENIED, $text);
        $this->assertStringContainsString('ikonu zámku', $text);
        $this->assertStringContainsString('10 minut', $text);
        $this->fake([[409, '']]);
        [, $text] = fio_sync($id, '2026-12-02', '2025-01-01');
        $this->assertStringContainsString('30 sekund', $text, 'jiné chyby beze změny');
    }

    public function testOlderHistoryDateValidation(): void
    {
        $this->assertSame('2025-01-01', fio_history_from('2025-01-01', '2026-12-02'));
        $this->assertNull(fio_history_from('2026-12-02', '2026-12-02'), 'dnešek ne');
        $this->assertNull(fio_history_from('1999-12-31', '2026-12-02'));
        $this->assertNull(fio_history_from('nesmysl', '2026-12-02'));
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_banka.php');
        $this->assertStringContainsString("\$action === 'history'", $routes);
        $this->assertStringContainsString('fio_history_from(', $routes);
        $view = (string) file_get_contents($root . '/app/views/ext/bank/fio.php');
        $this->assertStringContainsString('Stáhnout starší historii', $view);
        $this->assertStringContainsString('name="action" value="history"', $view);
    }

    // ---------- Čtení výpisu ----------

    public function testParseIncomingOutgoingDatesAndBalance(): void
    {
        $r = fio_parse(self::statement([
            ['id' => 1001, 'date' => '2026-11-30+0100', 'amount' => 4250.0, 'acc' => '2000145399', 'bank' => '0800', 'name' => 'Novák', 'vs' => '0010412', 'ks' => '0558', 'msg' => 'záloha'],
            ['id' => 1002, 'date' => 1764543600000, 'amount' => -4840.0, 'acc' => '1000000005', 'bank' => '0300', 'vs' => '2026112', 'ident' => 'Úklid'],
            ['id' => 1003, 'date' => '2026-12-01+0100', 'amount' => 0.0],
        ]));
        $this->assertIsArray($r);
        $this->assertSame('2000145399', $r['info']['number']);
        $this->assertSame('2010', $r['info']['bank_code']);
        $this->assertSame(12345.67, $r['info']['balance']);
        $this->assertSame('2026-12-02', $r['info']['date']);
        $this->assertCount(2, $r['txs'], 'nulový pohyb se přeskočí');
        [$in, $out] = $r['txs'];
        $this->assertSame(['fio:1001', '2026-11-30', 4250.0, false, '10412', '0558', '2000145399/0800', 'záloha'], [$in['id'], $in['date'], $in['amount'], $in['out'], $in['vs'], $in['ks'], $in['account'], $in['message']]);
        $this->assertTrue($out['out']);
        $this->assertSame('2025-12-01', $out['date'], 'datum v milisekundách (vzor v dokumentaci) se převede v českém čase');
        $this->assertSame('Úklid', $out['message'], 'bez zprávy pro příjemce se vezme uživatelská identifikace');
        $this->assertSame('Odpověď banky nemá očekávaný tvar.', fio_parse('<html>'));
    }

    public function testHttpErrorsAreExplained(): void
    {
        $this->assertStringContainsString('30 sekund', (string) fio_http_error(409));
        $this->assertStringContainsString('nový token', (string) fio_http_error(500));
        $this->assertStringContainsString('neodpovídá', (string) fio_http_error(0));
        $this->assertNull(fio_http_error(200));
    }

    // ---------- Účty ----------

    public function testAccountValidation(): void
    {
        [, $err] = fio_account_save(['name' => 'X', 'kind' => 'provozni', 'token' => ''], 0, '2026-12-02');
        $this->assertStringContainsString('Vložte token', implode(' ', $err));
        [, $err] = fio_account_save(['name' => 'X', 'kind' => 'provozni', 'token' => 'kratky'], 0, '2026-12-02');
        $this->assertStringContainsString('správný tvar', implode(' ', $err));
        [, $err] = fio_account_save(['name' => 'X', 'kind' => 'nic', 'token' => self::TOKEN, 'token_until' => '2027-12-31'], 0, '2026-12-02');
        $this->assertCount(2, $err, 'neznámý druh účtu a platnost nad 180 dní');
        $id = $this->account('provozni', false, '2027-05-01');
        [, $err] = fio_account_save(['name' => 'Přejmenováno', 'kind' => 'provozni', 'token' => '', 'can_pay' => '1'], $id);
        $this->assertSame([], $err, 'prázdný token u existujícího účtu = ponechat');
        $this->assertSame(self::TOKEN, fio_token($id));
        $this->assertSame(1, (int) fio_account($id)['can_pay']);
        fio_account_disconnect($id);
        $this->assertSame('', fio_token($id));
        $this->assertSame(0, (int) fio_account($id)['active']);
    }

    // ---------- Stažení: jednotky, faktury, zůstatek, fond ----------

    public function testSyncMatchesUnitsAndInvoicesAndStoresBalance(): void
    {
        $id = $this->account('fond');
        $inv = $this->invoice();
        $u = $this->uid();
        $vs1 = bank_vs((string) val('SELECT vs FROM unit_accounts WHERE unit_id = 1'));
        $this->fake([[200, self::statement([
            ['id' => "1$u", 'date' => '2026-12-01+0100', 'amount' => 4250.0, 'vs' => $vs1, 'acc' => '19-2000145399', 'bank' => '0800'],
            ['id' => "2$u", 'date' => '2026-12-01+0100', 'amount' => 999.0, 'vs' => '', 'acc' => '', 'bank' => ''],
            ['id' => "3$u", 'date' => '2026-12-02+0100', 'amount' => -4840.0, 'vs' => '2026112', 'acc' => '1000000005', 'bank' => '0300'],
        ], 250000.0)]]);
        [$ok, $text] = fio_sync($id, '2026-12-02');
        $this->assertTrue($ok, $text);
        $this->assertStringContainsString('zaplacených faktur 1', $text);
        $this->assertStringContainsString('/periods/' . self::TOKEN . '/2026-09-04/2026-12-02/transactions.json', $this->calls[0][0], 'poprvé 89 dní zpět');
        $this->assertSame(1, (int) val('SELECT unit_id FROM bank_tx WHERE tx_id = ?', ["fio:1$u"]));
        $this->assertSame($id, (int) val('SELECT account_id FROM bank_tx WHERE tx_id = ?', ["fio:1$u"]));
        $this->assertSame(0, (int) val('SELECT unit_id FROM bank_tx WHERE tx_id = ?', ["fio:3$u"]), 'odchozí platba se k jednotce nepáruje');
        $v = vyd_get($inv);
        $this->assertSame('paid', $v['status']);
        $this->assertSame('2026-12-02', $v['paid_on']);
        $this->assertSame($inv, (int) val('SELECT invoice_id FROM bank_tx WHERE tx_id = ?', ["fio:3$u"]));
        $acc = fio_account($id);
        $this->assertEquals(250000.0, $acc['balance']);
        $this->assertSame('2026-12-02', $acc['balance_at']);
        $this->assertSame('2000145399', $acc['number']);
        $this->assertSame('250000', setting('modf_fund_balance'), 'zůstatek fondu se zapíše do Plánu oprav');
        // Podruhé: od posledního stažení (s týdenní rezervou), už známé pohyby se přeskočí.
        [$ok2, $text2] = fio_sync($id, '2026-12-03');
        $this->assertTrue($ok2);
        $this->assertStringContainsString('/2026-11-25/2026-12-03/', $this->calls[1][0]);
        $this->assertStringStartsWith('nových pohybů 0', $text2);
    }

    public function testOutgoingPaymentNotMatchedWhenAmbiguousOrDifferent(): void
    {
        $a = $this->invoice(['pay_vs' => '', 'number' => 'A1']);
        $b = $this->invoice(['pay_vs' => '', 'number' => 'B1']);
        $u = $this->uid();
        $this->tx[] = "o:$u";
        bank_store([['id' => "o:$u", 'date' => '2026-12-02', 'amount' => -4840, 'out' => true, 'vs' => '', 'account' => self::SUPPLIER_ACC, 'name' => '', 'message' => '']], 'test');
        $this->assertSame('unpaid', vyd_get($a)['status'], 'dvě faktury se stejnou částkou a účtem – nehádá se');
        $this->assertSame('unpaid', vyd_get($b)['status']);
        $this->tx[] = "o2:$u";
        bank_store([['id' => "o2:$u", 'date' => '2026-12-02', 'amount' => -100, 'out' => true, 'vs' => '', 'account' => self::SUPPLIER_ACC, 'name' => '', 'message' => '']], 'test');
        $this->assertSame('unpaid', vyd_get($a)['status'], 'jiná částka');
    }

    public function testSyncErrorAndTokenExpiryWarnAdminsOnce(): void
    {
        $id = $this->account('provozni', false, '2026-12-10');
        $this->fake([[500, '']]);
        fio_daily('2026-12-02');
        $acc = fio_account($id);
        $this->assertStringContainsString('nový token', $acc['last_result']);
        $mails = array_filter($this->subjects(), fn($m) => str_contains($m, 'nepodařilo se stáhnout'));
        $this->assertNotEmpty($mails);
        $n = count($this->mails());
        fio_daily('2026-12-03');
        $this->assertCount($n, $this->mails(), 'chyba se hlásí jen jednou, dokud se stažení nespraví');
        $this->assertStringContainsString('Bankovní účty', fio_dashboard_html());
        // Spraveno → upozornění na konec platnosti (do 14 dní) přijde jednou.
        $this->fake([[200, self::statement([])]]);
        fio_daily('2026-12-04');
        $exp = array_filter($this->subjects(), fn($m) => str_contains($m, 'končí platnost tokenu'));
        $this->assertCount(1, $exp);
        fio_daily('2026-12-05');
        $exp = array_filter($this->subjects(), fn($m) => str_contains($m, 'končí platnost tokenu'));
        $this->assertCount(1, $exp);
    }

    // ---------- Zapamatovaný plátce ----------

    public function testAssignRemembersPayerAccount(): void
    {
        $u = $this->uid();
        foreach (['a', 'b'] as $k) {
            $this->tx[] = "pay$k:$u";
        }
        bank_store([['id' => "paya:$u", 'date' => '2026-12-01', 'amount' => 500, 'vs' => '', 'account' => '19-2000145399/0800', 'name' => 'Nájemník', 'message' => ''],
            ['id' => "payb:$u", 'date' => '2026-12-02', 'amount' => 500, 'vs' => '', 'account' => '0019-2000145399/0800', 'name' => 'Nájemník', 'message' => '']], 'test');
        $txA = (int) val('SELECT id FROM bank_tx WHERE tx_id = ?', ["paya:$u"]);
        $this->assertSame(1, bank_assign($txA, 4, true), 'druhá platba ze stejného účtu (jiný zápis) se spárovala hned');
        $this->assertSame(4, (int) val('SELECT unit_id FROM bank_tx WHERE tx_id = ?', ["payb:$u"]));
        $this->tx[] = "payc:$u";
        $this->assertSame([1, 1, 0], bank_store([['id' => "payc:$u", 'date' => '2026-12-03', 'amount' => 500, 'vs' => '', 'account' => '19-2000145399/0800', 'name' => '', 'message' => '']], 'test'));
        $this->assertSame(4, (int) val('SELECT unit_id FROM bank_tx WHERE tx_id = ?', ["payc:$u"]));
        bank_assign($txA, 0);
        $this->assertSame(0, (int) val("SELECT COUNT(*) FROM bank_payers WHERE counter_account = '19-2000145399/0800'"), 'zrušení přiřazení plátce zapomene');
    }

    // ---------- Platební příkazy ----------

    public function testOrderXmlFollowsFioFormat(): void
    {
        $inv = vyd_get($this->invoice(['number' => 'F<1&2>', 'due_on' => '2026-12-20']));
        $xml = fio_order_xml(['number' => '2000145399', 'currency' => 'CZK'], [$inv], '2026-12-02');
        $this->assertStringContainsString('<DomesticTransaction>', $xml);
        $this->assertStringContainsString('<accountFrom>2000145399</accountFrom>', $xml);
        $this->assertStringContainsString('<amount>4840.00</amount>', $xml);
        $this->assertStringContainsString('<accountTo>1000000005</accountTo>', $xml);
        $this->assertStringContainsString('<bankCode>0300</bankCode>', $xml);
        $this->assertStringContainsString('<vs>2026112</vs>', $xml);
        $this->assertStringContainsString('<date>2026-12-20</date>', $xml, 'splatnost v budoucnu = datum splatnosti');
        $this->assertStringContainsString('F&lt;1&amp;2&gt;', $xml);
        $this->assertStringContainsString('<paymentType>431001</paymentType>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml), 'platné XML');
        $late = fio_order_xml(['number' => '2000145399', 'currency' => ''], [array_merge($inv, ['due_on' => '2026-11-01'])], '2026-12-02');
        $this->assertStringContainsString('<date>2026-12-02</date>', $late, 'po splatnosti = dnes');
        $this->assertStringContainsString('<currency>CZK</currency>', $late);
    }

    public function testPayableRules(): void
    {
        $v = vyd_get($this->invoice());
        $this->assertNull(fio_payable($v));
        $this->assertNotNull(fio_payable(array_merge($v, ['approval' => 'pending'])));
        $this->assertNotNull(fio_payable(array_merge($v, ['status' => 'paid'])));
        $this->assertNotNull(fio_payable(array_merge($v, ['pay_account' => ''])));
        $this->assertNotNull(fio_payable(array_merge($v, ['amount' => -10])));
    }

    public function testSendOrdersToFio(): void
    {
        $readOnly = $this->account('provozni', false);
        $inv = $this->invoice();
        [$ok, $text] = fio_send_orders($readOnly, [$inv], ['name' => 'Test']);
        $this->assertFalse($ok);
        $this->assertStringContainsString('jen pro sledování', $text);
        $id = $this->account('provozni', true);
        [$ok, $text] = fio_send_orders($id, [$inv], ['name' => 'Test']);
        $this->assertFalse($ok);
        $this->assertStringContainsString('Číslo účtu zatím neznáme', $text);
        q("UPDATE bank_accounts SET number = '2000145399', currency = 'CZK' WHERE id = ?", [$id]);
        $this->fake([[200, '<?xml version="1.0"?><responseImport><result><errorCode>0</errorCode><idInstruction>987654</idInstruction><status>ok</status>'
            . '<sums><sum id="CZK"><sumCredit>0</sumCredit><sumDebet>4840.00</sumDebet></sum></sums></result></responseImport>']]);
        [$ok, $text] = fio_send_orders($id, [$inv], ['name' => 'Jana Výborová']);
        $this->assertTrue($ok, $text);
        $this->assertStringContainsString('podepište', mb_strtolower($text));
        $this->assertStringEndsWith('/import/', $this->calls[0][0]);
        $mp = $this->calls[0][1];
        $this->assertSame(['xml', self::TOKEN, 'cs'], [$mp['type'], $mp['token'], $mp['lng']]);
        $this->assertStringContainsString('<amount>4840.00</amount>', $mp['file']['content']);
        $o = fio_invoice_order($inv);
        $this->assertSame(['sent', '987654', 'Jana Výborová'], [$o['status'], $o['batch_id'], $o['sent_by']]);
        $this->assertStringStartsWith('sent:', vyd_get($inv)['pay_order']);
        $this->assertSame('unpaid', vyd_get($inv)['status'], 'zaplacená až podle odchozí platby');
        // Chyba banky: zapíše se, faktura zůstane k odeslání.
        $inv2 = $this->invoice();
        $this->fake([[200, '<responseImport><result><errorCode>1</errorCode><status>error</status></result><ordersDetails><detail><messages><message status="error" errorCode="1">Neplatné číslo účtu</message></messages></detail></ordersDetails></responseImport>']]);
        [$ok, $text] = fio_send_orders($id, [$inv2], ['name' => 'Test']);
        $this->assertFalse($ok);
        $this->assertStringContainsString('Neplatné číslo účtu', $text);
        $this->assertSame('error', fio_invoice_order($inv2)['status']);
        $this->assertSame('', vyd_get($inv2)['pay_order']);
    }

    public function testImportResultParsing(): void
    {
        $this->assertSame(['ok' => true, 'batch' => '5', 'message' => 'přijato s varováním'], fio_import_result('<result><errorCode>2</errorCode><idInstruction>5</idInstruction><status>warning</status></result>'));
        $this->assertFalse(fio_import_result('<result><errorCode>13</errorCode><status>error</status></result>')['ok']);
        $this->assertStringContainsString('2 MB', fio_import_result('<result><errorCode>13</errorCode><status>error</status></result>')['message']);
        $this->assertFalse(fio_import_result('nesmysl')['ok']);
    }

    // ---------- Faktury: účet dodavatele ----------

    public function testInvoiceAccountValidationAndPrefill(): void
    {
        [, $err] = vyd_validate(['supplier_name' => 'X', 'issued_on' => '2026-11-20', 'amount' => '100', 'category' => 'uklid', 'pay_account' => '123456789/0800', 'pay_vs' => '12a'], '2026-12-02');
        $this->assertCount(2, $err, 'neplatné číslo účtu (kontrolní součet) a VS s písmenem');
        [$d, $err] = vyd_validate(['supplier_name' => 'X', 'issued_on' => '2026-11-20', 'amount' => '100', 'category' => 'uklid', 'pay_account' => ' 0019-2000145399 / 0800 '], '2026-12-02');
        $this->assertSame([], $err);
        $this->assertSame('19-2000145399/0800', $d['pay_account']);
        $sid = (int) (array_key_first(modf_suppliers()) ?? 0);
        if ($sid) {
            $first = $this->invoice(['supplier_id' => $sid, 'supplier_name' => '']);
            $second = $this->invoice(['supplier_id' => $sid, 'supplier_name' => '', 'pay_account' => '', 'pay_vs' => '']);
            $this->assertSame(self::SUPPLIER_ACC, vyd_get($second)['pay_account'], 'účet dodavatele z jeho poslední faktury');
            $this->assertNotSame($first, $second);
        }
    }

    // ---------- Upomínky ----------

    public function testAutomaticRemindersRespectAmountAndInterval(): void
    {
        $old = one('SELECT * FROM unit_accounts WHERE unit_id = 4');
        $origSettings = all("SELECT * FROM settings WHERE `key` IN ('remind_auto', 'remind_min', 'remind_every')");
        try {
            q("UPDATE unit_accounts SET balance = -1500, reminded_at = '' WHERE unit_id = 4");
            foreach (['remind_auto' => '1', 'remind_min' => '1000', 'remind_every' => '30'] as $k => $v) {
                q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $v]);
            }
            setting('__reset');
            bank_remind(true, '2026-12-02 08:00:00');
            $this->assertSame('2026-12-02 08:00:00', (string) val('SELECT reminded_at FROM unit_accounts WHERE unit_id = 4'));
            $n = count($this->mails());
            $this->assertGreaterThan(0, $n);
            bank_remind(true, '2026-12-20 08:00:00');
            $this->assertSame('2026-12-02 08:00:00', (string) val('SELECT reminded_at FROM unit_accounts WHERE unit_id = 4'), 'znovu nejdřív po 30 dnech');
            bank_remind(true, '2027-01-05 08:00:00');
            $this->assertSame('2027-01-05 08:00:00', (string) val('SELECT reminded_at FROM unit_accounts WHERE unit_id = 4'));
            q("UPDATE unit_accounts SET balance = -500, reminded_at = '' WHERE unit_id = 4");
            bank_remind(true, '2027-02-10 08:00:00');
            $this->assertSame('', (string) val('SELECT reminded_at FROM unit_accounts WHERE unit_id = 4'), 'pod nastavenou částkou automaticky ne');
            bank_remind(false, '2027-02-10 08:00:00');
            $this->assertSame('2027-02-10 08:00:00', (string) val('SELECT reminded_at FROM unit_accounts WHERE unit_id = 4'), 'ručně všem dlužníkům');
        } finally {
            q('UPDATE unit_accounts SET balance = ?, reminded_at = ? WHERE unit_id = 4', [$old['balance'], $old['reminded_at']]);
            q("DELETE FROM settings WHERE `key` IN ('remind_auto', 'remind_min', 'remind_every')");
            foreach ($origSettings as $r) {
                q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$r['key'], $r['value']]);
            }
            setting('__reset');
        }
    }

    public function testDebtCertificateCountsBankPayments(): void
    {
        $old = one('SELECT * FROM unit_accounts WHERE unit_id = 4');
        $u = $this->uid();
        $this->tx[] = "dc:$u";
        try {
            q("UPDATE unit_accounts SET balance = -1000, as_of = '2026-11-30' WHERE unit_id = 4");
            bank_store([['id' => "dc:$u", 'date' => '2026-12-01', 'amount' => 600, 'vs' => bank_vs((string) $old['vs']), 'account' => '', 'name' => '', 'message' => '']], 'test');
            $c = debt_certificate(4, '2026-12-02');
            if (str_starts_with($c['source'], 'přehled plateb')) {
                $this->assertSame(400.0, $c['amount']);
                $this->assertStringContainsString('včetně plateb z banky', $c['source']);
            }
        } finally {
            q('UPDATE unit_accounts SET balance = ?, as_of = ? WHERE unit_id = 4', [$old['balance'], $old['as_of']]);
        }
    }

    // ---------- Export dat a obrazovky ----------

    public function testTokensAreNotExported(): void
    {
        $this->account();
        $data = backup_data();
        $this->assertArrayHasKey('bank_accounts', $data['tables']);
        $this->assertArrayHasKey('bank_orders', $data['tables']);
        $this->assertArrayHasKey('bank_payers', $data['tables']);
        $this->assertArrayNotHasKey('bank_tokens', $data['tables']);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($data));
    }

    public function testScreensRender(): void
    {
        $id = $this->account('fond', true, date('Y-m-d', time() + 5 * 86400));
        q("UPDATE bank_accounts SET number = '2000145399', balance = 1000, balance_at = '2026-12-02', last_result = 'ok: test' WHERE id = ?", [$id]);
        if (!function_exists('help_link')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $title = 'Bankovní účty';
        $accounts = fio_accounts();
        $tx = [];
        $errors = [];
        $form = null;
        $edit = null;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/bank/fio.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Test fond', $html);
        $this->assertStringContainsString('prodlužte', $html);
        $this->assertStringContainsString('Plánu oprav', $html);
        $this->assertStringNotContainsString(self::TOKEN, $html, 'token se na stránce nikdy neukáže');
        $this->assertStringNotContainsString('style="', $html, 'CSP: žádné vložené styly');
        // Faktura: tlačítko k podpisu v bance.
        $inv = $this->invoice();
        $v = vyd_get($inv);
        $v['needs_approval'] = 0;
        $suppliers = modf_suppliers();
        $repairs = $contracts = [];
        $canApprove = true;
        $approvers = vyd_approvers();
        $title = 'Faktura';
        $id = $inv;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vydaje/form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Poslat do Fio k podpisu', $html);
        $this->assertStringContainsString('name="pay_account"', $html);
        $this->assertStringNotContainsString('style="', $html);
    }
}
