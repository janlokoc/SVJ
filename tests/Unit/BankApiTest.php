<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Příprava přímého API dalších bank (app/ext/bankapi_lib.php). Banka se nevolá – $GLOBALS['BANKAPI_HTTP'] vrací odpovědi
 * ve tvaru Standardu ČBA (NEOVĚŘENO proti skutečné bance, viz hlavička knihovny).
 */
final class BankApiTest extends TestCase
{
    private array $ids = [];
    private array $calls = [];

    private const CFG = ['0800' => ['auth_url' => 'https://banka.example/auth', 'token_url' => 'https://banka.example/token', 'api_base' => 'https://banka.example/api/v3',
        'client_id' => 'cid', 'client_secret' => 'sec', 'api_key' => 'k1']];

    protected function tearDown(): void
    {
        unset($GLOBALS['BANKAPI_HTTP'], $GLOBALS['BANKAPI_CONFIG']);
        bank_ready();
        bankapi_ready();
        foreach ($this->ids as $id) {
            q('DELETE FROM bank_tx WHERE account_id = ?', [$id]);
            q('DELETE FROM bank_accounts WHERE id = ?', [$id]);
            q('DELETE FROM bankapi_tokens WHERE account_id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function account(string $bank = '0800'): int
    {
        bank_ready();
        bankapi_ready();
        [$id] = bank_stmt_account_save(['name' => 'Účet ČS test', 'kind' => 'provozni']);
        q('UPDATE bank_accounts SET number = ?, bank_code = ?, iban = ? WHERE id = ?', ['2000145399', $bank, 'CZ6508000000002000145399', $id]);
        $this->ids[] = $id;
        return $id;
    }

    private function bank(array $routes): void
    {
        $this->calls = [];
        $GLOBALS['BANKAPI_HTTP'] = function (string $method, string $url, array $headers, ?string $body) use ($routes): array {
            $this->calls[] = [$method, $url, $headers, $body];
            foreach ($routes as $needle => $resp) {
                if (str_contains($url, $needle)) {
                    return $resp;
                }
            }
            return [404, ''];
        };
    }

    public function testOffWithoutConfig(): void
    {
        $id = $this->account();
        $this->assertNull(bankapi_config('0800'));
        $this->assertSame([], bankapi_enabled());
        $this->assertNull(bankapi_authorize_url($id));
        $this->assertFalse(bankapi_sync($id)[0]);
        $GLOBALS['BANKAPI_CONFIG'] = ['0800' => ['auth_url' => 'http://banka.example/auth'] + self::CFG['0800']];
        $this->assertNull(bankapi_config('0800'), 'jen https');
        $GLOBALS['BANKAPI_CONFIG'] = ['9999' => self::CFG['0800']];
        $this->assertNull(bankapi_config('9999'), 'jen plánované banky');
    }

    public function testConsentStateIsCheckedOnce(): void
    {
        $GLOBALS['BANKAPI_CONFIG'] = self::CFG;
        $id = $this->account();
        $url = (string) bankapi_authorize_url($id);
        $this->assertStringStartsWith('https://banka.example/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $qs);
        $this->assertSame('cid', $qs['client_id']);
        $this->assertStringEndsWith('/admin/banka/api-navrat', $qs['redirect_uri']);
        $this->bank(['/token' => [200, json_encode(['access_token' => 'AT', 'refresh_token' => 'RT', 'expires_in' => 3600])]]);
        [$bad, $err] = bankapi_callback('code1', 'spatny-stav');
        $this->assertNotNull($err);
        $this->assertNull(bankapi_token($id));
        bankapi_authorize_url($id);
        $state = $_SESSION['bankapi_state']['state'];
        [$got, $err] = bankapi_callback('code1', $state);
        $this->assertNull($err);
        $this->assertSame($id, $got);
        $this->assertSame('AT', bankapi_token($id)['access_token']);
        $this->assertStringContainsString('grant_type=authorization_code', (string) $this->calls[0][3]);
        $this->assertNotNull(bankapi_callback('code1', $state)[1], 'stav jde použít jen jednou');
    }

    public function testCbaTransactionsMapping(): void
    {
        $txs = bankapi_cba_txs(['transactions' => [
            ['entryReference' => 'R1', 'amount' => ['value' => 2500, 'currency' => 'CZK'], 'creditDebitIndicator' => 'CRDT', 'status' => 'BOOK', 'bookingDate' => ['date' => '2026-12-01'],
                'entryDetails' => ['transactionDetails' => ['remittanceInformation' => ['unstructured' => 'Záloha 12/2026', 'structured' => ['creditorReferenceInformation' => ['reference' => ['VS:101', 'KS:0308']]]],
                    'relatedParties' => ['debtor' => ['name' => 'Jana Testová'], 'debtorAccount' => ['identification' => ['iban' => 'CZ6508000000192000145399']]]]]],
            ['entryReference' => 'R2', 'amount' => ['value' => 1210.5], 'creditDebitIndicator' => 'DBIT', 'bookingDate' => ['date' => '2026-12-02T00:00:00'],
                'entryDetails' => [['transactionDetails' => ['references' => ['endToEndIdentification' => '/VS/2026081'], 'relatedParties' => ['creditor' => ['name' => 'Úklid s.r.o.']]]]]],
            ['entryReference' => 'R3', 'amount' => ['value' => 99], 'creditDebitIndicator' => 'CRDT', 'status' => 'PDNG', 'bookingDate' => ['date' => '2026-12-03']],
        ]]);
        $this->assertCount(2, $txs, 'čekající pohyb se nepočítá');
        $this->assertSame(2500.0, $txs[0]['amount']);
        $this->assertSame(bank_vs('101'), $txs[0]['vs']);
        $this->assertSame('19-2000145399/0800', $txs[0]['account']);
        $this->assertSame('Jana Testová', $txs[0]['name']);
        $this->assertSame(-1210.5, $txs[1]['amount']);
        $this->assertTrue($txs[1]['out']);
        $this->assertSame('2026-12-02', $txs[1]['date']);
        $this->assertSame(bank_vs('2026081'), $txs[1]['vs']);
        $this->assertSame('api:R1', $txs[0]['id']);
    }

    public function testSyncFindsAccountRefreshesTokenAndStores(): void
    {
        $GLOBALS['BANKAPI_CONFIG'] = self::CFG;
        $id = $this->account();
        bankapi_token_save($id, ['access_token' => 'OLD', 'refresh_token' => 'RT', 'expires' => time() - 10]);
        $tx = ['transactions' => [['entryReference' => 'S1', 'amount' => ['value' => 3100], 'creditDebitIndicator' => 'CRDT', 'bookingDate' => ['date' => '2026-12-05']]]];
        $this->bank([
            '/token' => [200, json_encode(['access_token' => 'NEW', 'expires_in' => 3600])],
            '/transactions' => [200, json_encode($tx)],
            '/balance' => [200, json_encode(['balances' => [['type' => ['codeOrProprietary' => ['code' => 'CLBD']], 'amount' => ['value' => 15000.5], 'creditDebitIndicator' => 'CRDT']]])],
            '/accounts' => [200, json_encode(['accounts' => [['id' => 'acc-x', 'identification' => ['iban' => 'CZ0000000000000000000001']], ['id' => 'acc-1', 'identification' => ['iban' => 'CZ6508000000002000145399']]]])],
        ]);
        [$ok, $text] = bankapi_sync($id, '2026-12-10');
        $this->assertTrue($ok, $text);
        $this->assertSame('RT', bankapi_token($id)['refresh_token'], 'refresh token zůstane');
        $this->assertSame('acc-1', bankapi_token($id)['account_id']);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ?', [$id]));
        $acc = fio_account($id);
        $this->assertEqualsWithDelta(15000.5, (float) $acc['balance'], 0.001);
        $tr = array_values(array_filter($this->calls, fn($c) => str_contains($c[1], '/transactions')))[0];
        $this->assertStringContainsString('/accounts/acc-1/transactions?fromDate=2026-09-12&toDate=2026-12-10', $tr[1]);
        $this->assertContains('Authorization: Bearer NEW', $tr[2]);
        $this->assertContains('API-Key: k1', $tr[2]);
        bankapi_sync($id, '2026-12-10');
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM bank_tx WHERE account_id = ?', [$id]), 'bez duplicit');
    }

    public function testExpiredConsentWithoutRefresh(): void
    {
        $GLOBALS['BANKAPI_CONFIG'] = self::CFG;
        $id = $this->account();
        bankapi_token_save($id, ['access_token' => 'OLD', 'refresh_token' => '', 'expires' => time() - 10]);
        $this->bank([]);
        [$ok, $text] = bankapi_sync($id);
        $this->assertFalse($ok);
        $this->assertStringContainsString('propojte účet znovu', $text);
        $this->assertSame([], $this->calls);
    }

    public function testWiringAndSecrets(): void
    {
        $this->assertContains('bankapi_daily', $GLOBALS['EXT_DAILY']);
        $this->assertArrayHasKey('bankapi_tokens', EXPORT_SKIP, 'tokeny banky se neexportují');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_banka.php');
        $this->assertStringContainsString("redirect_external(\$to, 'Pokračovat do banky')", $routes);
        $this->assertStringContainsString("/admin/banka/api-navrat", $routes);
    }
}
