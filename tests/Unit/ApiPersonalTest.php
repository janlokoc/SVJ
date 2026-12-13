<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Osobní přístup obyvatele z AI asistenta (návrh 45): rozsah me:read, jen vlastní jednotky, jen přes OAuth, výbor ho může
 * vypnout. Plus zbylé nástroje MCP pro zápis (odečty, konto bytu).
 */
final class ApiPersonalTest extends TestCase
{
    private array $owner;
    private int $unit;
    private int $admin;
    private string $ip;

    protected function setUp(): void
    {
        parent::setUp();
        api_ready();
        oauth_ready();
        $this->owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.role <> 'admin' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $this->unit = (int) val('SELECT unit_id FROM user_units WHERE user_id = ? ORDER BY unit_id LIMIT 1', [$this->owner['id']]);
        $this->admin = (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
        $this->ip = '198.51.100.' . random_int(1, 250);
        q("DELETE FROM settings WHERE `key` = 'api_personal'");
        setting('__reset');
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$this->unit]);
        q("INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?, 3200, -1500, '1201', ?, '')", [$this->unit, date('Y-m-d')]);
    }

    protected function tearDown(): void
    {
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$this->unit]);
        q('DELETE FROM api_oauth_grants WHERE user_id = ?', [$this->owner['id']]);
        q('DELETE FROM api_oauth_clients WHERE ip = ?', [$this->ip]);
        q("DELETE FROM settings WHERE `key` = 'api_personal'");
        setting('__reset');
        parent::tearDown();
    }

    /** Vydá připojení uživateli a vrátí přístupový token. */
    private function token(int $userId, array $scopes): string
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(40)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $uri = 'https://claude.ai/api/mcp/auth_callback';
        $c = oauth_client_register(['client_name' => 'Claude', 'redirect_uris' => [$uri]], $this->ip);
        $code = oauth_code_issue($c['client_id'], $userId, $scopes, $uri, $challenge);
        $t = oauth_code_redeem($code, $c['client_id'], $uri, $verifier);
        $this->assertArrayHasKey('access_token', $t, json_encode($t));
        return (string) $t['access_token'];
    }

    public function testObyvatelCteJenSvojeJednotky(): void
    {
        $key = api_authenticate($this->token((int) $this->owner['id'], ['me:read']), $this->ip);
        $this->assertSame(['me:read'], $key['scope_list']);
        $this->assertSame(['my_home'], array_column(api_mcp_tools($key), 'name'));

        $r = api_mcp_call($key, 'my_home', []);
        $this->assertArrayNotHasKey('isError', array_filter($r));
        $units = $r['structuredContent']['units'];
        $mine = array_map('intval', user_unit_ids((int) $this->owner['id']));
        $this->assertCount(count($mine), $units);
        $labels = array_map(fn($id) => unit_name(one('SELECT * FROM units WHERE id = ?', [$id])), $mine);
        $this->assertEqualsCanonicalizing($labels, array_column($units, 'unit'));
        $row = array_values(array_filter($units, fn($u) => $u['unit'] === unit_name(one('SELECT * FROM units WHERE id = ?', [$this->unit]))))[0];
        if (array_key_exists('payments', $row)) {
            $this->assertSame(3200.0, (float) $row['payments']['monthly_advance']);
            $this->assertSame('nedoplatek', $row['payments']['balance_note']);
        }
        // žádná jména ani kontakty
        $json = json_encode($r, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString((string) $this->owner['email'], $json);
        // nástroje domu obyvatel nesmí
        $this->assertTrue(api_mcp_call($key, 'list_units', [])['isError']);
        $this->assertTrue(api_mcp_call($key, 'list_debtors', [])['isError']);
        $this->assertFalse(api_can($key, 'units:read'));
    }

    public function testObyvatelNedostaneOpravneniDomu(): void
    {
        // Připojení obyvatele s oprávněním domu neplatí – ani kdyby se kód podařilo vydat.
        $verifier = rtrim(strtr(base64_encode(random_bytes(40)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $uri = 'https://claude.ai/api/mcp/auth_callback';
        $c = oauth_client_register(['client_name' => 'Claude', 'redirect_uris' => [$uri]], $this->ip);
        $code = oauth_code_issue($c['client_id'], (int) $this->owner['id'], ['me:read', 'units:read'], $uri, $challenge);
        $this->assertArrayHasKey('error', oauth_code_redeem($code, $c['client_id'], $uri, $verifier));
        $this->assertFalse(oauth_user_ok((int) $this->owner['id'], 'units:read'));
        $this->assertFalse(oauth_user_ok((int) $this->owner['id'], ''));
        $this->assertTrue(oauth_user_ok((int) $this->owner['id'], 'me:read'));
        $this->assertTrue(oauth_user_ok($this->admin, 'units:read ledger:read'));
    }

    public function testVyborMuzeOsobniPristupVypnout(): void
    {
        $token = $this->token((int) $this->owner['id'], ['me:read']);
        $this->assertArrayHasKey('scope_list', api_authenticate($token, $this->ip));
        q("INSERT INTO settings (`key`, value) VALUES ('api_personal', '0')");
        setting('__reset');
        $this->assertFalse(api_personal_on());
        $r = api_authenticate($token, $this->ip);
        $this->assertSame(401, $r[0]);
        // připojení správce to neovlivní
        $this->assertArrayHasKey('scope_list', api_authenticate($this->token($this->admin, ['units:read']), $this->ip));
        q('DELETE FROM api_oauth_grants WHERE user_id = ? AND scopes = ?', [$this->admin, 'units:read']);
    }

    public function testKlicOsobniRozsahMitNemuze(): void
    {
        [$id] = api_key_create('Test me', ['me:read', 'units:read'], '', $this->admin);
        $this->assertSame('units:read', val('SELECT scopes FROM api_keys WHERE id = ?', [$id]));
        q('DELETE FROM api_keys WHERE id = ?', [$id]);
        $this->assertContains('me:read', oauth_metadata('https://dum.example')['scopes_supported']);
        $this->assertSame(['me:read'], oauth_scopes('me:read neznamy:rozsah'));
    }

    public function testSouhlasAStrankaMujByt(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_oauth.php');
        $this->assertStringContainsString('$offer = $personal ? array_keys(API_PERSONAL_SCOPES)', $routes);
        $this->assertStringContainsString('api_personal_on()', $routes);
        $view = (string) file_get_contents($root . '/app/views/ext/mujbyt/page.php');
        $this->assertStringContainsString('id="asistent"', $view);
        $this->assertStringContainsString("url('/muj-byt/aplikace')", $view);
        $this->assertStringContainsString("'/muj-byt/aplikace'", (string) file_get_contents($root . '/app/ext/routes_mujbyt.php'));
    }

    public function testNastrojeMcpProZapis(): void
    {
        $all = ['id' => 0, 'name' => 'Test', 'scope_list' => array_keys(API_SCOPES)];
        $names = array_column(api_mcp_tools($all), 'name');
        foreach (['submit_meter_readings', 'import_receivables', 'import_payments'] as $tool) {
            $this->assertContains($tool, $names);
        }
        $this->assertNotContains('my_home', $names);   // klíč není ničí – osobní nástroj nemá
        $ro = ['id' => 0, 'name' => 'Čtení', 'scope_list' => ['units:read', 'meters:read', 'ledger:read']];
        $this->assertNotContains('submit_meter_readings', array_column(api_mcp_tools($ro), 'name'));
        $this->assertTrue(api_mcp_call($ro, 'submit_meter_readings', ['readings' => []])['isError']);
        // neplatný řádek se neuloží a vrátí se jako chyba řádku
        $r = api_mcp_call($all, 'submit_meter_readings', ['readings' => [['unit' => 'NEEXISTUJE/999', 'meter_no' => 'X', 'kind' => 'sv', 'amount' => '1', 'date' => '2026-11-30']]]);
        if (empty($r['isError'])) {
            $this->assertSame(0, $r['structuredContent']['saved']);
            $this->assertNotEmpty($r['structuredContent']['errors']);
        }
    }
}
