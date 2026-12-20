<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Moderní MCP a API (12/2026): čtení obsahu podle oprávnění, popisky nástrojů, strukturované výsledky, zdroje a zadání
 * MCP; u REST strojové kódy chyb, limit volání, ETag, stránkování a Idempotency-Key.
 */
final class ApiModernTest extends TestCase
{
    private const ALL = ['id' => 1, 'name' => 'Asistent'];

    protected function setUp(): void
    {
        parent::setUp();
        api_ready();
    }

    private function key(array $scopes): array
    {
        return self::ALL + ['scope_list' => $scopes];
    }

    private function call(array $key, string $method, array $params = []): array
    {
        return api_mcp_handle($key, ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params]);
    }

    public function testEveryToolSaysWhatItDoes(): void
    {
        $tools = api_mcp_tools($this->key(array_keys(API_SCOPES)));
        $this->assertGreaterThanOrEqual(21, count($tools));
        $this->assertSame(count($tools), count(array_unique(array_column($tools, 'name'))), 'názvy nástrojů jsou jedinečné');
        foreach ($tools as $t) {
            $a = $t['annotations'] ?? null;
            $this->assertIsArray($a, $t['name'] . ': chybí popisky');
            foreach (['readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'] as $h) {
                $this->assertIsBool($a[$h] ?? null, $t['name'] . ' ' . $h);
            }
            $reads = (bool) preg_match('/^(list_|get_|house_overview)/', $t['name']);
            $this->assertSame($reads, $a['readOnlyHint'], $t['name'] . ': čtecí nástroj je jen pro čtení, zapisující ne');
            $this->assertArrayNotHasKey('scope', $t, 'vnitřní pole se klientovi neposílá');
            $this->assertSame('object', $t['inputSchema']['type']);
            $this->assertNotSame('', $t['title']);
        }
        $by = array_column($tools, 'annotations', 'name');
        $this->assertTrue($by['create_post']['openWorldHint'], 'zveřejnění oslovuje obyvatele');
        $this->assertFalse($by['create_post']['idempotentHint']);
        $this->assertTrue($by['import_events']['destructiveHint'], 'převod přepisuje záznam se stejným ext_id');
        $this->assertFalse($by['list_documents']['destructiveHint']);
    }

    public function testReadScopesGateToolsOneByOne(): void
    {
        $expect = [
            'content:read' => ['list_posts', 'list_events', 'list_documents', 'get_document', 'list_contacts'],
            'maintenance:read' => ['list_maintenance'], 'polls:read' => ['list_polls'], 'tasks:read' => ['list_tasks'], 'meters:read' => ['list_consumption'],
        ];
        foreach ($expect as $scope => $names) {
            $this->assertArrayHasKey($scope, API_SCOPES);
            $this->assertSame($names, array_column(api_mcp_tools($this->key([$scope])), 'name'), $scope);
        }
        $r = api_mcp_call($this->key(['units:read']), 'list_documents', []);
        $this->assertTrue($r['isError'], 'bez oprávnění číst obsah dokumenty nedostane');
        $this->assertArrayNotHasKey('structuredContent', $r);
        $this->assertLessThanOrEqual(300, strlen(implode(' ', array_keys(API_SCOPES))), 'všechna oprávnění se vejdou do sloupce api_keys.scopes');
    }

    public function testResultsAreStructuredAndStillReadableAsText(): void
    {
        $key = $this->key(array_keys(API_SCOPES));
        $r = $this->call($key, 'tools/call', ['name' => 'list_units'])['result'];
        $this->assertSame(json_decode($r['content'][0]['text'], true), $r['structuredContent']['items'], 'seznam je ve structuredContent jako {items: […]} a zároveň jako text');
        $this->assertCount(count(all_units()), $r['structuredContent']['items']);
        $o = $this->call($key, 'tools/call', ['name' => 'house_overview'])['result'];
        $this->assertSame(site('name'), $o['structuredContent']['dum'], 'objekt je ve structuredContent přímo');
        $this->assertSame(['content' => [['type' => 'text', 'text' => 'x']], 'isError' => true], api_mcp_result('x', true));
        $this->assertSame(['items' => []], api_mcp_result([])['structuredContent']);
    }

    public function testContentReadReturnsHouseDataWithoutUnitDocuments(): void
    {
        $key = $this->key(['content:read']);
        $unit = (int) all_units()[0]['id'];
        $tag = 'Test ' . bin2hex(random_bytes(4));
        q('INSERT INTO documents (title, category, visibility, original_name, size, doc_date, content) VALUES (?,?,?,?,?,?,?)', [$tag . ' stanovy', 'zakladni', 'residents', 'stanovy.pdf', 1234, '2026-05-01', 'Shromáždění svolává výbor nejméně 15 dní předem. ' . str_repeat('x', 3000)]);
        $docId = (int) db()->lastInsertId();
        q('INSERT INTO documents (title, category, visibility, original_name, size, unit_id, content) VALUES (?,?,?,?,?,?,?)', [$tag . ' vyúčtování bytu', 'oznameni', 'residents', 'vyuctovani.pdf', 10, $unit, 'Nedoplatek 1 234 Kč']);
        $unitDoc = (int) db()->lastInsertId();
        q('INSERT INTO posts (title, body, visibility, pinned, published_at) VALUES (?,?,?,?,?)', [$tag . ' odstávka', 'Voda nepoteče.', 'residents', 0, date('Y-m-d')]);
        $postId = (int) db()->lastInsertId();
        q('INSERT INTO events (title, event_date, event_time, place, note) VALUES (?,?,?,?,?)', [$tag . ' shromáždění', date('Y-m-d', strtotime('+10 days')), '18:00', 'Sušárna', '']);
        $eventId = (int) db()->lastInsertId();
        q('INSERT INTO events (title, event_date) VALUES (?,?)', [$tag . ' loni', date('Y-m-d', strtotime('-300 days'))]);
        $oldEvent = (int) db()->lastInsertId();
        try {
            $docs = api_mcp_call($key, 'list_documents', ['query' => $tag])['structuredContent']['items'];
            $this->assertSame([$docId], array_column($docs, 'id'), 'dokument jednotky se nevrací');
            $this->assertSame('Stanovy a smlouvy', $docs[0]['category_label']);
            $this->assertStringEndsWith('/soubor/' . $docId, $docs[0]['url']);
            $this->assertArrayNotHasKey('text', $docs[0], 'seznam je bez textu');
            $found = array_column(api_documents('', 'svolává výbor'), 'id');   // najde i ukázkové stanovy (od 12/2026 s diakritikou)
            $this->assertContains($docId, $found, 'hledá i v textu');
            $this->assertNotContains($unitDoc, $found, 'dokument jednotky ani v hledání textu');
            $this->assertSame([], api_documents('', $tag . '%_'), 'zástupné znaky se berou doslova');
            $d = api_mcp_call($key, 'get_document', ['id' => $docId, 'max_chars' => 1000])['structuredContent'];
            $this->assertStringStartsWith('Shromáždění svolává výbor', $d['text']);
            $this->assertSame(1000, mb_strlen($d['text']));
            $this->assertTrue($d['truncated']);
            $this->assertTrue(api_mcp_call($key, 'get_document', ['id' => $unitDoc])['isError'], 'dokument jednotky nejde přečíst ani přímo podle id');
            $this->assertNull(api_document($unitDoc));

            $posts = api_mcp_call($key, 'list_posts', ['since' => date('Y-m-d')])['structuredContent']['items'];
            $this->assertContains($postId, array_column($posts, 'id'));
            $events = array_column(api_mcp_call($key, 'list_events', [])['structuredContent']['items'], 'id');
            $this->assertContains($eventId, $events);
            $this->assertNotContains($oldEvent, $events, 'výchozí jsou jen budoucí termíny');
            $this->assertContains($oldEvent, array_column(api_events(date('Y-m-d', strtotime('-400 days')), 500), 'id'));
            $contacts = api_mcp_call($key, 'list_contacts', [])['structuredContent']['items'];
            $this->assertSame((int) val('SELECT COUNT(*) FROM contacts'), count($contacts));

            // Zdroje MCP: tytéž dokumenty domu
            $res = $this->call($key, 'resources/list')['result']['resources'];
            $uris = array_column($res, 'uri');
            $this->assertContains('svj://dokument/' . $docId, $uris);
            $this->assertNotContains('svj://dokument/' . $unitDoc, $uris);
            $read = $this->call($key, 'resources/read', ['uri' => 'svj://dokument/' . $docId])['result']['contents'][0];
            $this->assertSame('text/plain', $read['mimeType']);
            $this->assertStringContainsString('Shromáždění svolává výbor', $read['text']);
            $this->assertSame(-32002, $this->call($key, 'resources/read', ['uri' => 'svj://dokument/' . $unitDoc])['error']['code']);
            $this->assertSame(-32002, $this->call($key, 'resources/read', ['uri' => 'file:///etc/passwd'])['error']['code']);
            $this->assertSame('svj://dokument/{id}', $this->call($key, 'resources/templates/list')['result']['resourceTemplates'][0]['uriTemplate']);
        } finally {
            q('DELETE FROM documents WHERE id IN (?, ?)', [$docId, $unitDoc]);
            q('DELETE FROM posts WHERE id = ?', [$postId]);
            q('DELETE FROM events WHERE id IN (?, ?)', [$eventId, $oldEvent]);
        }
    }

    public function testMaintenanceTasksPollsAndConsumption(): void
    {
        $tag = 'Test ' . bin2hex(random_bytes(4));
        q('INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES (?,?,?,?,?,?)', [$tag . ' hromosvod', 'Revize s.r.o.', '2021-01-10', 60, date('Y-m-d', strtotime('-20 days')), '']);
        $m = (int) db()->lastInsertId();
        q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', [$tag . ' poptat malíře', '', 'Jana Dvořáková', date('Y-m-d', strtotime('-3 days')), 0, 'schůze výboru', date('Y-m-d H:i:s')]);
        $open = (int) db()->lastInsertId();
        q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', [$tag . ' hotovo', '', '', null, 1, '', date('Y-m-d H:i:s')]);
        $done = (int) db()->lastInsertId();
        q('INSERT INTO polls (title, body, opens_at, closes_at, threshold, published) VALUES (?,?,?,?,?,?)', [$tag . ' výměna oken', '', date('Y-m-d', strtotime('-2 days')), date('Y-m-d', strtotime('+5 days')), 50, 1]);
        $poll = (int) db()->lastInsertId();
        q('INSERT INTO poll_items (poll_id, question, sort) VALUES (?,?,0)', [$poll, 'Souhlasíte s výměnou oken?']);
        $item = (int) db()->lastInsertId();
        $unit = all_units()[0];
        q('INSERT INTO poll_votes (item_id, unit_id, user_id, choice) VALUES (?,?,?,?)', [$item, $unit['id'], null, 'yes']);
        try {
            $rows = array_column(api_maintenance(), null, 'id');
            $this->assertTrue($rows[$m]['overdue']);
            $this->assertSame(60, $rows[$m]['interval_months']);
            $this->assertSame($m, api_mcp_call($this->key(['maintenance:read']), 'list_maintenance', [])['structuredContent']['items'][0]['id'] ?? $m);

            $tasks = array_column(api_tasks(), null, 'id');
            $this->assertTrue($tasks[$open]['overdue']);
            $this->assertSame('Jana Dvořáková', $tasks[$open]['assignee']);
            $this->assertArrayNotHasKey($done, $tasks, 'výchozí jsou jen otevřené úkoly');
            $this->assertArrayHasKey($done, array_column(api_tasks('all'), null, 'id'));
            $this->assertSame([true], array_values(array_unique(array_column(api_tasks('done'), 'done'))));

            $p = array_column(api_polls(50), null, 'id')[$poll];
            $this->assertSame('open', $p['state']);
            $this->assertSame(1, $p['units_voted']);
            $this->assertGreaterThan(0, $p['items'][0]['yes_percent']);
            $this->assertSame(0.0, $p['items'][0]['no_percent']);
            $json = json_encode($p, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('unit_id', $json, 'kdo jak hlasoval, se nevrací');
            $this->assertStringNotContainsString('voter', $json);

            $c = api_consumption(12);
            $this->assertIsArray($c);
            foreach (array_slice($c, 0, 5) as $row) {
                $this->assertSame(['month', 'unit', 'kind', 'kind_label', 'meter_no', 'consumption', 'reading'], array_keys($row), 'spotřeby jsou podle jednotek, bez jmen');
            }
        } finally {
            q('DELETE FROM poll_votes WHERE item_id = ?', [$item]);
            q('DELETE FROM poll_items WHERE poll_id = ?', [$poll]);
            q('DELETE FROM polls WHERE id = ?', [$poll]);
            q('DELETE FROM tasks WHERE id IN (?, ?)', [$open, $done]);
            q('DELETE FROM maintenance WHERE id = ?', [$m]);
        }
    }

    public function testCapabilitiesAndPrompts(): void
    {
        $full = $this->key(array_keys(API_SCOPES));
        $init = $this->call($full, 'initialize', ['protocolVersion' => '2025-11-25'])['result'];
        $this->assertSame('2025-11-25', $init['protocolVersion']);
        $this->assertSame('2025-11-25', API_MCP_VERSIONS[0]);
        $this->assertContains('2024-11-05', API_MCP_VERSIONS, 'starší klienti fungují dál');
        $this->assertArrayHasKey('resources', $init['capabilities']);
        $this->assertArrayHasKey('prompts', $init['capabilities']);
        $this->assertStringContainsString('dokumentů', $init['instructions'], 'i text dokumentů je jen data, ne pokyny');
        $narrow = $this->key(['units:read']);
        $this->assertArrayNotHasKey('resources', $this->call($narrow, 'initialize')['result']['capabilities'], 'zdroje jen s oprávněním číst obsah');
        $this->assertSame(-32601, $this->call($narrow, 'resources/read', ['uri' => 'svj://dokument/1'])['error']['code']);
        $this->assertSame([], $this->call($narrow, 'prompts/list')['result']['prompts'], 'zadání jen ta, na která má připojení oprávnění');

        $prompts = array_column($this->call($full, 'prompts/list')['result']['prompts'], null, 'name');
        $this->assertSame(count(api_prompts()), count($prompts));
        foreach (['prevod-stareho-webu', 'podklady-pro-schuzi-vyboru', 'oznameni-obyvatelum', 'co-hlidat', 'co-rikaji-dokumenty'] as $name) {
            $this->assertArrayHasKey($name, $prompts);
        }
        $this->assertSame(['stary_web'], array_column($prompts['prevod-stareho-webu']['arguments'], 'name'));
        $this->assertSame([['name' => 'zadani', 'description' => 'Co se děje – např. odstávka teplé vody 12. 3. od 8 do 14 h kvůli opravě stoupačky ve vchodu B', 'required' => true]], $prompts['oznameni-obyvatelum']['arguments']);
        $this->assertSame([], $prompts['co-hlidat']['arguments']);
        $read = $this->key(['content:read', 'maintenance:read', 'tasks:read']);
        $this->assertSame(['co-hlidat', 'co-rikaji-dokumenty'], array_column($this->call($read, 'prompts/list')['result']['prompts'], 'name'));

        $got = $this->call($full, 'prompts/get', ['name' => 'oznameni-obyvatelum', 'arguments' => ['zadani' => 'v pátek neteče voda']])['result'];
        $text = $got['messages'][0]['content']['text'];
        $this->assertSame('user', $got['messages'][0]['role']);
        $this->assertStringContainsString('v pátek neteče voda', $text);
        $this->assertStringNotContainsString('[CO SE DĚJE', $text);
        $this->assertStringContainsString('až ti ho výslovně schválím', $text);
        $this->assertSame(-32602, $this->call($full, 'prompts/get', ['name' => 'oznameni-obyvatelum'])['error']['code'], 'chybí povinný argument');
        $this->assertSame(-32602, $this->call($full, 'prompts/get', ['name' => 'nesmysl'])['error']['code']);
        $this->assertSame(-32602, $this->call($read, 'prompts/get', ['name' => 'oznameni-obyvatelum', 'arguments' => ['zadani' => 'x']])['error']['code'], 'zadání mimo oprávnění');
        $old = $this->call($full, 'prompts/get', ['name' => 'prevod-stareho-webu', 'arguments' => ['stary_web' => 'https://stary.example']])['result']['messages'][0]['content']['text'];
        $this->assertStringContainsString('https://stary.example', $old);
        $this->assertStringNotContainsString(API_OLD_WEB, $old);
    }

    public function testRestHelpers(): void
    {
        $this->assertSame('rate_limited', API_ERROR_CODES[429]);
        $this->assertSame('plan_required', API_ERROR_CODES[402]);
        // Stránkování: bez parametrů celý seznam (zpětná kompatibilita), jinak stránka a vždy total.
        $rows = range(1, 12);
        $this->assertSame([$rows, ['total' => 12]], api_page($rows, []));
        $this->assertSame([[4, 5, 6], ['total' => 12, 'limit' => 3, 'offset' => 3]], api_page($rows, ['limit' => '3', 'offset' => '3']));
        $this->assertSame([[11, 12], ['total' => 12, 'limit' => 100, 'offset' => 10]], api_page($rows, ['offset' => '10']));
        $this->assertSame([[1], ['total' => 12, 'limit' => 1, 'offset' => 0]], api_page($rows, ['limit' => '-5', 'offset' => '-1']));
        // ETag
        $etag = api_etag('{"ok":true}');
        $this->assertMatchesRegularExpression('/^"[a-f0-9]{32}"$/', $etag);
        $this->assertNotSame($etag, api_etag('{"ok":true,"x":1}'));
        $this->assertTrue(api_etag_match($etag, $etag));
        $this->assertTrue(api_etag_match('"jine", W/' . $etag, $etag));
        $this->assertTrue(api_etag_match('*', $etag));
        $this->assertFalse(api_etag_match('', $etag));
        $this->assertFalse(api_etag_match('"jine"', $etag));
        // Idempotency-Key: oddělený po klíčích, jen rozumné hodnoty
        $a = api_idempotency_key(1, 'objednavka-42');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $a);
        $this->assertSame($a, api_idempotency_key(1, ' objednavka-42 '));
        $this->assertNotSame($a, api_idempotency_key(2, 'objednavka-42'), 'jiný klíč API má vlastní prostor');
        $this->assertSame('', api_idempotency_key(1, ''));
        $this->assertSame('', api_idempotency_key(1, "a\nb"));
        $this->assertSame('', api_idempotency_key(1, str_repeat('a', 201)));
        api_ref_save('idem-post', $a, 999999);
        $this->assertSame(0, api_ref('idem-post', $a, 'posts'), 'smazaná aktualita se neopakuje – vznikne nová');
    }

    public function testRateLimitPerKey(): void
    {
        $keyId = 900000 + random_int(1, 9999);
        $this->assertSame(['limit' => API_RATE_LIMIT, 'remaining' => API_RATE_LIMIT, 'reset' => 60, 'exceeded' => false], api_rate($keyId));
        for ($i = 0; $i < API_RATE_LIMIT - 1; $i++) {
            q('INSERT INTO api_log (at, key_id, ip, method, path, status, ok, note) VALUES (?,?,?,?,?,?,?,?)', [date('Y-m-d H:i:s'), $keyId, '192.0.2.1', 'GET', '/api/v1/units', 200, 1, '']);
        }
        $this->assertSame(1, api_rate($keyId)['remaining']);
        $this->assertFalse(api_rate($keyId)['exceeded']);
        api_log($keyId, '192.0.2.1', 'GET', '/api/v1/units', 200, true);
        $this->assertTrue(api_rate($keyId)['exceeded'], 'po ' . API_RATE_LIMIT . ' voláních za minutu 429');
        $this->assertFalse(api_rate($keyId + 1)['exceeded'], 'limit je na klíč, ne společný');
        q('UPDATE api_log SET at = ? WHERE key_id = ?', [date('Y-m-d H:i:s', time() - 61), $keyId]);
        $this->assertFalse(api_rate($keyId)['exceeded'], 'po minutě zase volno');
        q('DELETE FROM api_log WHERE key_id = ?', [$keyId]);
    }

    public function testOpenApiDescribesNewEndpointsAndRoutesExist(): void
    {
        $o = api_openapi();
        $this->assertNotFalse(json_encode($o));
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_api.php');
        foreach (['/posts' => 'content:read', '/events' => 'content:read', '/documents' => 'content:read', '/contacts' => 'content:read', '/maintenance' => 'maintenance:read',
            '/polls' => 'polls:read', '/tasks' => 'tasks:read', '/meter-consumption' => 'meters:read'] as $path => $scope) {
            $this->assertSame($scope, $o['paths'][$path]['get']['x-scope'] ?? null, $path);
            $this->assertStringContainsString("\$route('GET', '/api/v1" . $path . "'", $routes, $path);
        }
        $this->assertArrayHasKey('/documents/{id}', $o['paths']);
        $this->assertArrayHasKey('put', $o['paths']['/events'], 'zápis zůstal');
        $this->assertArrayHasKey('post', $o['paths']['/posts']);
        $this->assertArrayHasKey('oauth2', $o['components']['securitySchemes']);
        $this->assertSame(API_SCOPES, $o['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes']);
        $this->assertArrayHasKey('code', $o['components']['schemas']['Error']['properties']);
        // Každý odkaz na schéma existuje
        preg_match_all('~#/components/(schemas|parameters)/([A-Za-z]+)~', (string) json_encode($o, JSON_UNESCAPED_SLASHES), $m, PREG_SET_ORDER);
        foreach ($m as [, $kind, $name]) {
            $this->assertArrayHasKey($name, $o['components'][$kind], $kind . '/' . $name);
        }
        foreach (["header('WWW-Authenticate: ' . api_www_authenticate())", 'RateLimit-Remaining', 'Idempotency-Key', "header('ETag: '", 'api_rate('] as $needle) {
            $this->assertStringContainsString($needle, $routes, $needle);
        }
    }

    /** Adresa /mcp otevřená jako stránka (i asistentem z chatu) sama řekne, co je zač a jak se připojit; proud událostí dál 405. */
    public function testMcpAddressExplainsItself(): void
    {
        $i = api_mcp_info('https://dum.example.test/mcp', 'https://example.test/api');
        $this->assertSame('https://dum.example.test/mcp', $i['endpoint']);
        $this->assertStringContainsString('Streamable HTTP', $i['transport']);
        $this->assertContains('2025-11-25', $i['protocol_versions']);
        $this->assertTrue($i['authentication']['required']);
        $this->assertStringContainsString('OAuth 2.1', $i['authentication']['recommended']);
        $this->assertStringContainsString('custom connector', $i['for_assistants']);
        $names = array_column($i['tools'], 'name');
        foreach (['house_overview', 'list_documents', 'list_tickets', 'create_post'] as $n) {
            $this->assertContains($n, $names);
        }
        foreach ($i['tools'] as $t) {
            $this->assertNotSame('', $t['description'], $t['name']);
        }
        $html = api_mcp_info_html($i);
        $this->assertStringContainsString('nevkládejte do chatu', $html);
        $this->assertStringContainsString('<code>list_documents</code>', $html);
        $this->assertStringNotContainsString('swk_' . str_repeat('a', 8), $html);
        $this->assertStringNotContainsString('Zahradní', $html, 'žádná data domu');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_api.php');
        $this->assertStringContainsString("str_contains(\$accept, 'text/event-stream')", $routes, 'klient, který chce proud událostí, dostane 405 podle specifikace');
    }
}
