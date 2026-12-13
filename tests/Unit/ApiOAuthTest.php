<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Přihlášení aplikací k MCP a API přes OAuth 2.1 (app/ext/apioauth_lib.php, app/ext/routes_oauth.php): metadata,
 * registrace aplikace, návratové adresy, souhlas, kód s PKCE, tokeny, obnova s rotací, odvolání, zapojení do api_authenticate.
 */
final class ApiOAuthTest extends TestCase
{
    private string $ip;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        api_ready();
        oauth_ready();
        $this->ip = '198.51.100.' . random_int(1, 250);
        q('DELETE FROM api_log WHERE ip = ?', [$this->ip]);
        q('DELETE FROM api_oauth_clients WHERE ip = ?', [$this->ip]);
        $this->admin = (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    /** @return array{0: string, 1: string} [verifier, challenge] */
    private function pkce(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(40)), '+/', '-_'), '=');
        return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
    }

    private function client(array $uris = ['https://claude.ai/api/mcp/auth_callback'], string $name = 'Claude'): array
    {
        $c = oauth_client_register(['client_name' => $name, 'redirect_uris' => $uris], $this->ip);
        $this->assertArrayNotHasKey('error', $c, json_encode($c));
        return $c;
    }

    /** Celé připojení: žádost → souhlas → kód → tokeny. Vrací [client_id, tokeny]. */
    private function connect(array $scopes = ['units:read', 'tickets:read']): array
    {
        $c = $this->client();
        [$verifier, $challenge] = $this->pkce();
        $uri = $c['redirect_uris'][0];
        $code = oauth_code_issue($c['client_id'], $this->admin, $scopes, $uri, $challenge);
        $t = oauth_code_redeem($code, $c['client_id'], $uri, $verifier);
        $this->assertArrayNotHasKey('error', $t, json_encode($t));
        return [$c['client_id'], $t];
    }

    public function testMetadataDescribeTheHouseAsItsOwnAuthorizationServer(): void
    {
        $base = 'https://dum.example';
        $as = oauth_metadata($base);
        $this->assertSame($base, $as['issuer']);
        $this->assertSame($base . '/oauth/authorize', $as['authorization_endpoint']);
        $this->assertSame($base . '/oauth/token', $as['token_endpoint']);
        $this->assertSame($base . '/oauth/register', $as['registration_endpoint']);
        $this->assertSame(['S256'], $as['code_challenge_methods_supported'], 'PKCE jen S256');
        $this->assertSame(['none'], $as['token_endpoint_auth_methods_supported'], 'veřejní klienti bez tajemství');
        $this->assertSame(array_merge(array_keys(API_SCOPES), array_keys(API_PERSONAL_SCOPES), ['offline_access']), $as['scopes_supported']);
        $rs = oauth_resource_metadata($base);
        $this->assertSame($base . '/mcp', $rs['resource']);
        $this->assertSame([$base], $rs['authorization_servers']);
        $this->assertStringContainsString('resource_metadata="' . oauth_base() . '/.well-known/oauth-protected-resource"', api_www_authenticate(), '401 říká, kde se přihlásit');
        $this->assertStringStartsNotWith('/', substr(oauth_base(), -1), 'issuer bez lomítka na konci');
    }

    public function testRedirectUriRules(): void
    {
        foreach (['https://claude.ai/api/mcp/auth_callback', 'https://chatgpt.com/connector_platform_oauth_redirect', 'http://localhost:33418/callback', 'http://127.0.0.1/cb', 'http://[::1]:8000/cb', 'cursor://anysphere.cursor-mcp/oauth/callback', 'vscode://vscode.github-authentication/did-authenticate'] as $ok) {
            $this->assertTrue(oauth_redirect_ok($ok), $ok);
        }
        foreach (['http://example.com/cb', 'javascript://x/%0aalert(1)', 'data://text/html,x', 'file:///etc/passwd', 'https://claude.ai/cb#frag', "https://claude.ai/cb\nx", 'https://a.example/"><script>', 'ftp://x.example/cb', 'mailto://x', '', 'claude.ai/cb', 'https://' . str_repeat('a', 600) . '.example/'] as $bad) {
            $this->assertFalse(oauth_redirect_ok($bad), $bad);
        }
        $reg = ['https://claude.ai/api/mcp/auth_callback', 'http://localhost/callback'];
        $this->assertTrue(oauth_redirect_match('https://claude.ai/api/mcp/auth_callback', $reg));
        $this->assertFalse(oauth_redirect_match('https://claude.ai/api/mcp/auth_callback/x', $reg), 'jen přesná shoda');
        $this->assertFalse(oauth_redirect_match('https://claude.ai.evil.example/api/mcp/auth_callback', $reg));
        $this->assertTrue(oauth_redirect_match('http://localhost:51234/callback', $reg), 'u místní adresy se nehledí na port');
        $this->assertFalse(oauth_redirect_match('http://localhost:51234/jinam', $reg));
        $this->assertFalse(oauth_redirect_match('http://127.0.0.1:51234/callback', $reg), 'jiný hostitel');
        $this->assertSame(['claude.ai (Claude)', true], oauth_redirect_label('https://claude.ai/api/mcp/auth_callback'));
        $this->assertSame(['evil.example', false], oauth_redirect_label('https://evil.example/cb'), 'neznámý hostitel = varování na obrazovce souhlasu');
        $this->assertFalse(oauth_redirect_label('https://claude.ai.evil.example/cb')[1]);
        $this->assertTrue(oauth_redirect_label('http://127.0.0.1:9000/cb')[1]);
        $this->assertFalse(oauth_redirect_label('cursor://x/cb')[1]);
    }

    public function testClientRegistration(): void
    {
        $c = $this->client(['https://claude.ai/api/mcp/auth_callback', 'http://localhost/cb'], "Claude <b>\x01test</b>");
        $this->assertMatchesRegularExpression('/^swc_[a-f0-9]{32}$/', $c['client_id']);
        $this->assertSame('none', $c['token_endpoint_auth_method']);
        $this->assertArrayNotHasKey('client_secret', $c, 'veřejný klient nemá tajemství');
        $this->assertStringNotContainsString('<', $c['client_name']);
        $this->assertSame($c['redirect_uris'], oauth_client($c['client_id'])['uris']);
        $this->assertNull(oauth_client('swc_' . str_repeat('0', 32)));
        $this->assertNull(oauth_client("x' OR 1=1 --"));
        $this->assertSame('invalid_redirect_uri', oauth_client_register(['redirect_uris' => ['http://example.com/cb']], $this->ip)['error']);
        $this->assertSame('invalid_redirect_uri', oauth_client_register(['client_name' => 'x'], $this->ip)['error'], 'bez návratové adresy');
        $this->assertSame('invalid_client_metadata', oauth_client_register(['redirect_uris' => ['https://a.example/cb'], 'token_endpoint_auth_method' => 'client_secret_post'], $this->ip)['error']);
        q('DELETE FROM api_oauth_clients WHERE ip = ?', [$this->ip]);
        for ($i = 0; $i < OAUTH_REG_LIMIT; $i++) {
            $this->assertArrayHasKey('client_id', oauth_client_register(['redirect_uris' => ['https://a.example/cb']], $this->ip));
        }
        $this->assertSame('too_many_requests', oauth_client_register(['redirect_uris' => ['https://a.example/cb']], $this->ip)['error'], 'limit registrací z jedné adresy');
        $this->assertArrayHasKey('client_id', oauth_client_register(['redirect_uris' => ['https://a.example/cb']], '203.0.113.77'), 'jiná adresa omezená není');
        q("DELETE FROM api_oauth_clients WHERE ip IN (?, '203.0.113.77')", [$this->ip]);
    }

    public function testPendingRequestSurvivesLoginAndIsSingleUse(): void
    {
        $c = $this->client();
        [, $challenge] = $this->pkce();
        $id = oauth_request_save($c['client_id'], ['units:read'], $c['redirect_uris'][0], $challenge, 'stav-123');
        $this->assertMatchesRegularExpression('/^swq_[a-f0-9]{40}$/', $id);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM api_oauth_codes WHERE hash = ?', [$id]), 'ukládá se jen otisk');
        $r = oauth_request($id);
        $this->assertSame('stav-123', $r['state']);
        $this->assertSame(['units:read'], $r['scope_list']);
        $this->assertSame('invalid_grant', oauth_code_redeem($id, $c['client_id'], $c['redirect_uris'][0], 'x')['error'], 'označení žádosti není autorizační kód');
        $this->assertTrue(oauth_request_close((int) $r['id']));
        $this->assertFalse(oauth_request_close((int) $r['id']), 'podruhé už ne');
        $this->assertNull(oauth_request($id));
        $old = oauth_request_save($c['client_id'], [], $c['redirect_uris'][0], $challenge, '');
        q('UPDATE api_oauth_codes SET expires_at = ? WHERE hash = ?', [date('Y-m-d H:i:s', time() - 5), hash('sha256', $old)]);
        $this->assertNull(oauth_request($old), 'vypršelá žádost');
        $this->assertNull(oauth_request('swq_nesmysl'));
        $this->assertSame('https://a.example/cb?code=abc&state=s%20t', oauth_return_url('https://a.example/cb', ['code' => 'abc', 'state' => 's t', 'error' => '']));
        $this->assertSame('https://a.example/cb?x=1&error=access_denied', oauth_return_url('https://a.example/cb?x=1', ['error' => 'access_denied']));
    }

    public function testCodeExchangeRequiresPkceAndWorksOnce(): void
    {
        $c = $this->client();
        $uri = $c['redirect_uris'][0];
        [$verifier, $challenge] = $this->pkce();
        $code = oauth_code_issue($c['client_id'], $this->admin, ['units:read'], $uri, $challenge);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM api_oauth_codes WHERE hash = ?', [$code]), 'kód se ukládá jen jako otisk');
        $other = $this->client(['https://b.example/cb'], 'Jiná');
        $this->assertSame('invalid_grant', oauth_code_redeem($code, $other['client_id'], $uri, $verifier)['error'], 'kód cizí aplikace');
        // Špatný verifier kód spotřebuje (útočník, který kód zachytil, nemá druhý pokus).
        $this->assertStringContainsString('PKCE', oauth_code_redeem($code, $c['client_id'], $uri, str_repeat('a', 43))['error_description']);
        $this->assertSame('invalid_grant', oauth_code_redeem($code, $c['client_id'], $uri, $verifier)['error']);

        $code = oauth_code_issue($c['client_id'], $this->admin, ['units:read'], $uri, $challenge);
        $this->assertStringContainsString('redirect_uri', oauth_code_redeem($code, $c['client_id'], 'https://b.example/cb', $verifier)['error_description']);

        $code = oauth_code_issue($c['client_id'], $this->admin, ['units:read'], $uri, $challenge);
        q('UPDATE api_oauth_codes SET expires_at = ? WHERE hash = ?', [date('Y-m-d H:i:s', time() - 5), hash('sha256', $code)]);
        $this->assertStringContainsString('expired', oauth_code_redeem($code, $c['client_id'], $uri, $verifier)['error_description']);

        $code = oauth_code_issue($c['client_id'], $this->admin, ['units:read', 'tickets:read'], $uri, $challenge);
        $t = oauth_code_redeem($code, $c['client_id'], $uri, $verifier);
        $this->assertMatchesRegularExpression('/^swa_[a-f0-9]{40}$/', $t['access_token']);
        $this->assertMatchesRegularExpression('/^swr_[a-f0-9]{40}$/', $t['refresh_token']);
        $this->assertSame('Bearer', $t['token_type']);
        $this->assertSame(OAUTH_ACCESS_TTL, $t['expires_in']);
        $this->assertSame('units:read tickets:read', $t['scope']);
        $g = one('SELECT * FROM api_oauth_grants WHERE access_hash = ?', [hash('sha256', $t['access_token'])]);
        $this->assertSame('Claude', $g['client_name']);
        $this->assertStringNotContainsString(substr($t['access_token'], 8), json_encode($g), 'tokeny jen jako otisky');
        $this->assertStringNotContainsString(substr($t['refresh_token'], 8), json_encode($g));
        // Kód použitý podruhé mohl uniknout: připojení, které z něj vzniklo, se zruší.
        $this->assertStringContainsString('already used', oauth_code_redeem($code, $c['client_id'], $uri, $verifier)['error_description']);
        $this->assertNull(oauth_token_auth($t['access_token']), 'po opakovaném použití kódu připojení neplatí');
    }

    public function testAccessTokenWorksLikeAKeyWithGrantedScopesOnly(): void
    {
        [, $t] = $this->connect(['units:read', 'tickets:read']);
        $k = api_authenticate($t['access_token'], $this->ip);
        $this->assertArrayHasKey('scope_list', $k, json_encode($k));
        $this->assertLessThan(0, $k['id'], 'připojení má v záznamech volání záporné číslo – neplete se s klíči');
        $this->assertSame('Claude', $k['name']);
        $this->assertTrue(api_can($k, 'tickets:read'));
        $this->assertFalse(api_can($k, 'posts:write'), 'zápis správce nepovolil');
        $this->assertSame(['house_overview', 'list_units', 'list_tickets'], array_column(api_mcp_tools($k), 'name'));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $t['access_token'];
        $this->assertSame($t['access_token'], api_bearer(), 'token z hlavičky Authorization');
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $this->assertSame('', api_bearer($t['access_token']), 'token v adrese se nepřijímá (jen klíč swk_)');
        // Volání bez klíče (tak začíná přihlášení aplikace) ani vypršelý token se nepočítají jako neplatný pokus.
        $before = (int) val('SELECT COUNT(*) FROM api_log WHERE ip = ? AND ok = 0', [$this->ip]);
        $this->assertSame(401, api_authenticate('', $this->ip)[0]);
        q('UPDATE api_oauth_grants SET access_expires = ? WHERE access_hash = ?', [date('Y-m-d H:i:s', time() - 5), hash('sha256', $t['access_token'])]);
        $r = api_authenticate($t['access_token'], $this->ip);
        $this->assertSame(401, $r[0]);
        $this->assertStringContainsString('vypršela', $r[1]);
        $this->assertSame($before, (int) val('SELECT COUNT(*) FROM api_log WHERE ip = ? AND ok = 0', [$this->ip]));
        // Vymyšlený token se jako neplatný pokus počítá (hádání).
        $this->assertSame(401, api_authenticate('swa_' . str_repeat('0', 40), $this->ip)[0]);
        $this->assertSame($before + 1, (int) val('SELECT COUNT(*) FROM api_log WHERE ip = ? AND ok = 0', [$this->ip]));
    }

    public function testConnectionEndsWhenUserStopsBeingAdmin(): void
    {
        $uid = (int) val("SELECT id FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1");
        $this->assertGreaterThan(0, $uid);
        $c = $this->client();
        [$verifier, $challenge] = $this->pkce();
        $code = oauth_code_issue($c['client_id'], $uid, ['units:read'], $c['redirect_uris'][0], $challenge);
        $this->assertStringContainsString('administrator', oauth_code_redeem($code, $c['client_id'], $c['redirect_uris'][0], $verifier)['error_description'], 'obyvatel aplikaci připojit nemůže');

        [$clientId, $t] = $this->connect();
        $this->assertNotNull(oauth_token_auth($t['access_token']));
        q("UPDATE users SET role = 'resident' WHERE id = ?", [$this->admin]);
        try {
            $this->assertNull(oauth_token_auth($t['access_token']), 'bývalý správce: token neplatí');
            $this->assertSame('invalid_grant', oauth_refresh($t['refresh_token'], $clientId)['error'], 'ani obnova');
        } finally {
            q("UPDATE users SET role = 'admin' WHERE id = ?", [$this->admin]);
        }
        $this->assertNotNull(oauth_token_auth($t['access_token']));
    }

    public function testRefreshRotatesAndReuseRevokes(): void
    {
        [$clientId, $t] = $this->connect();
        $this->assertSame('invalid_grant', oauth_refresh($t['refresh_token'], 'swc_' . str_repeat('1', 32))['error'], 'cizí aplikace token neobnoví');
        $t2 = oauth_refresh($t['refresh_token'], $clientId);
        $this->assertArrayHasKey('access_token', $t2, json_encode($t2));
        $this->assertNotSame($t['refresh_token'], $t2['refresh_token'], 'obnovovací token se při použití vymění');
        $this->assertNull(oauth_token_auth($t['access_token']), 'starý přístupový token přestal platit');
        $this->assertNotNull(oauth_token_auth($t2['access_token']));
        // Souběžný požadavek téže aplikace hned po výměně: odmítne se, ale připojení zůstane.
        $this->assertSame('invalid_grant', oauth_refresh($t['refresh_token'], $clientId)['error']);
        $this->assertNotNull(oauth_token_auth($t2['access_token']), 'do minuty po výměně se připojení neruší');
        // Starý token použitý později = mohl uniknout: celé připojení se zruší.
        q('UPDATE api_oauth_grants SET access_expires = ? WHERE access_hash = ?', [date('Y-m-d H:i:s', time() + OAUTH_ACCESS_TTL - OAUTH_REUSE_GRACE - 30), hash('sha256', $t2['access_token'])]);
        $this->assertSame('invalid_grant', oauth_refresh($t['refresh_token'], $clientId)['error']);
        $this->assertNull(oauth_token_auth($t2['access_token']), 'opakované použití vyměněného tokenu připojení zruší');
        $this->assertSame('invalid_grant', oauth_refresh($t2['refresh_token'], $clientId)['error']);
        $this->assertSame('invalid_grant', oauth_refresh('nesmysl', $clientId)['error']);

        [$clientId, $t] = $this->connect();
        q('UPDATE api_oauth_grants SET refresh_expires = ? WHERE refresh_hash = ?', [date('Y-m-d H:i:s', time() - 5), hash('sha256', $t['refresh_token'])]);
        $this->assertSame('invalid_grant', oauth_refresh($t['refresh_token'], $clientId)['error'], 'po ' . OAUTH_REFRESH_DAYS . ' dnech bez použití připojení vyprší');
    }

    public function testRevocationByAdminAndByApp(): void
    {
        [, $t] = $this->connect();
        $gid = (int) val('SELECT id FROM api_oauth_grants WHERE access_hash = ?', [hash('sha256', $t['access_token'])]);
        $this->assertContains($gid, array_map('intval', array_column(oauth_grants(), 'id')), 'připojení je vidět v administraci');
        $this->assertTrue(oauth_grant_revoke($gid, 'test'));
        $this->assertFalse(oauth_grant_revoke($gid), 'už zrušené');
        $this->assertNull(oauth_token_auth($t['access_token']));
        $this->assertSame(401, api_authenticate($t['access_token'], $this->ip)[0]);

        [, $t] = $this->connect();
        oauth_token_revoke('nesmysl');
        $this->assertNotNull(oauth_token_auth($t['access_token']));
        oauth_token_revoke($t['refresh_token']);
        $this->assertNull(oauth_token_auth($t['access_token']), 'aplikace se odpojila sama (RFC 7009)');
    }

    public function testScopesAndConsentDefaults(): void
    {
        $this->assertSame(['units:read', 'posts:write'], oauth_scopes("posts:write  units:read nesmysl\topenid"), 'neznámá oprávnění se zahodí');
        $this->assertSame([], oauth_scopes(''));
        $read = oauth_read_scopes();
        $this->assertContains('content:read', $read);
        foreach ($read as $s) {
            $this->assertStringEndsWith(':read', $s);
        }
        $this->assertSame([], array_filter($read, fn($s) => str_contains($s, 'write')), 'zápis není nikdy předvybraný');
        $html = oauth_redirect_page('https://a.example/cb?code=x&state="><script>');
        $this->assertStringContainsString('http-equiv="refresh"', $html);
        $this->assertStringNotContainsString('"><script>', $html);
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_oauth.php');
        foreach (["'/oauth/register'", "'/oauth/token'", "'/oauth/revoke'", "'/oauth/authorize'", 'oauth-protected-resource', 'oauth-authorization-server'] as $needle) {
            $this->assertStringContainsString($needle, $routes, $needle);
        }
        $this->assertStringContainsString("\$u['role'] !== 'admin'", $routes, 'souhlas dává jen správce');
        $this->assertStringContainsString('oauth_request_close', $routes, 'žádost jde vyřídit jen jednou');
        $this->assertStringContainsString('api_available()', $routes);
        $view = (string) file_get_contents($root . '/app/views/ext/api/oauth_consent.php');
        $this->assertStringContainsString('csrf_field()', $view, 'souhlas je formulář s tokenem');
        $this->assertStringContainsString('Tuto aplikaci neznáme', $view);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString('oauth-(authorization-server|protected-resource)/', $site, 'metadata i pro weby jako složky hlavní domény');
        foreach (['api_oauth_clients', 'api_oauth_codes', 'api_oauth_grants'] as $t) {
            $this->assertArrayHasKey($t, EXPORT_SKIP, 'tajné tokeny do exportu dat domu nepatří');
        }
        $admin = (string) file_get_contents($root . '/app/views/ext/api/admin.php');
        $this->assertStringContainsString('Připojené aplikace', $admin);
        $this->assertStringContainsString('value="disconnect"', $admin);
        // MCP (asistent, bez klíče) a API (dodavatelé, klíč) jsou nahoře oddělené, každé se svou adresou.
        $this->assertLessThan(strpos($admin, 'id="api"'), strpos($admin, 'id="mcp"'));
        $this->assertLessThan(strpos($admin, 'id="asistent"'), strpos($admin, 'id="api"'), 'obě části jsou nad seznamy');
        $mcp = substr($admin, (int) strpos($admin, 'id="mcp"'), strpos($admin, 'id="api"') - strpos($admin, 'id="mcp"'));
        $this->assertStringContainsString("absolute_url('/mcp')", $mcp);
        $this->assertStringContainsString('OAuth 2.1', $mcp, 'správce ví, jak přihlášení bez klíče funguje');
        $this->assertStringNotContainsString('swk_', $mcp, 'u MCP se o klíči nemluví jako o nutnosti');
        $this->assertStringNotContainsString('Adresy pro dodavatele', $admin, 'společná karta s oběma adresami zmizela');
        $help = (string) file_get_contents($root . '/app/help/api-a-mcp.php');
        foreach (['MCP: připojení AI asistenta', 'API: klíč pro dodavatele', 'api-0-prehled.jpg'] as $t) {
            $this->assertStringContainsString($t, $help);
        }
    }

    /** offline_access je v metadatech ohlášené (klient pak používá obnovovací token), ale mezi oprávnění k datům nepatří. */
    public function testOfflineAccessAdvertisedButNotAScope(): void
    {
        $m = oauth_metadata('https://dum.example.test');
        $this->assertContains('offline_access', $m['scopes_supported']);
        $this->assertContains('refresh_token', $m['grant_types_supported']);
        $this->assertSame(['content:read'], oauth_scopes('content:read offline_access'), 'na obrazovce souhlasu se neukáže a k datům nic nepřidá');
        $this->assertNotContains('offline_access', oauth_resource_metadata('https://dum.example.test')['scopes_supported']);
    }
}
