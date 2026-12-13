<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Webhooky (návrh 45, app/ext/webhook_lib.php): kontrola adresy, sběr nových záznamů, podpis, opakování, vypnutí po
 * neúspěších, žádné osobní údaje ve zprávě. Síť se nevolá (HOOK_FAKE, HOOK_DNS).
 */
final class WebhookTest extends TestCase
{
    /** @var array<int, array{0: string, 1: string, 2: array}> */
    private array $sent = [];
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        hook_ready();
        ticket_ready();
        q('DELETE FROM api_hook_queue');
        q('DELETE FROM api_hooks');
        q("DELETE FROM settings WHERE `key` IN ('api_hooks_on', 'api_hooks_cursor', 'api_hooks_ran')");
        setting('__reset');
        $this->sent = [];
        $GLOBALS['HOOK_DNS'] = fn(string $host) => $host === 'vnitrni.example.com' ? ['10.0.0.5'] : ($host === 'neni.example.com' ? [] : ['93.184.216.34']);
        $GLOBALS['HOOK_FAKE'] = function (string $url, string $body, array $headers) {
            $this->sent[] = [$url, $body, $headers];
            return [200, ''];
        };
        $this->admin = (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    }

    protected function tearDown(): void
    {
        q('DELETE FROM api_hook_queue');
        q('DELETE FROM api_hooks');
        q("DELETE FROM posts WHERE title LIKE 'WH test%'");
        q("DELETE FROM tickets WHERE subject LIKE 'WH test%'");
        q("DELETE FROM settings WHERE `key` IN ('api_hooks_on', 'api_hooks_cursor', 'api_hooks_ran')");
        setting('__reset');
        unset($GLOBALS['HOOK_DNS'], $GLOBALS['HOOK_FAKE']);
        parent::tearDown();
    }

    private function hook(array $events = ['post.published', 'ticket.created', 'ticket.updated']): array
    {
        $r = hook_create('Test', 'https://prijemce.example.com/hook', $events, $this->admin);
        $this->assertIsArray($r, is_string($r) ? $r : '');
        return $r;
    }

    private function post(string $title): int
    {
        q("INSERT INTO posts (title, body, visibility, pinned, published_at, author_id) VALUES (?, 'Text', 'public', 0, ?, ?)", [$title, date('Y-m-d H:i:s'), $this->admin]);
        return (int) db()->lastInsertId();
    }

    public function testAdresaMusiBytVerejneHttps(): void
    {
        $this->assertNull(hook_url_check('https://prijemce.example.com/hook?x=1')[0]);
        foreach (['http://prijemce.example.com/hook', 'https://vnitrni.example.com/hook', 'https://neni.example.com/', 'https://127.0.0.1/hook', 'https://localhost/hook',
            'https://user:heslo@prijemce.example.com/', 'https://prijemce.example.com:8443/hook', 'ftp://prijemce.example.com/', 'https://prijemce.example.com/a b'] as $bad) {
            $this->assertIsString(hook_url_check($bad)[0], $bad);
        }
        $this->assertIsString(hook_create('X', 'https://vnitrni.example.com/hook', ['post.published'], $this->admin));
        $this->assertIsString(hook_create('X', 'https://prijemce.example.com/hook', ['neznama.udalost'], $this->admin));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM api_hooks'));
    }

    public function testNovyWebhookNedostaneStarsiZaznamyANovyAno(): void
    {
        $this->post('WH test starší');
        [, $secret] = $this->hook();
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertTrue(hook_any());
        $this->assertSame([0, 0], hook_run());
        $this->assertSame([], $this->sent);

        $id = $this->post('WH test nová');
        $this->assertSame([1, 0], hook_run());
        $this->assertCount(1, $this->sent);
        [$url, $body, $headers] = $this->sent[0];
        $this->assertSame('https://prijemce.example.com/hook', $url);
        $m = json_decode($body, true);
        $this->assertSame('post.published', $m['event']);
        $this->assertSame($id, $m['data']['id']);
        $this->assertSame('WH test nová', $m['data']['title']);
        $this->assertArrayNotHasKey('body', $m['data']);   // tenká zpráva: text si příjemce přečte přes API
        // podpis jde ověřit tajemstvím a časem z hlaviček
        $h = [];
        foreach ($headers as $line) {
            [$k, $v] = explode(': ', $line, 2);
            $h[$k] = $v;
        }
        $this->assertSame(hook_signature($secret, (int) $h['X-SpolecnyWeb-Timestamp'], $body), $h['X-SpolecnyWeb-Signature']);
        $this->assertSame('post.published', $h['X-SpolecnyWeb-Event']);
        // podruhé se nic neposílá
        $this->assertSame([0, 0], hook_run());
        $this->assertCount(1, $this->sent);
    }

    public function testZavadaBezJmenaAZmenaStavu(): void
    {
        $this->hook();
        $resident = one("SELECT * FROM users WHERE role <> 'admin' AND active = 1 ORDER BY id LIMIT 1");
        q("INSERT INTO tickets (user_id, subject, location, body) VALUES (?, 'WH test světlo', 'chodba', 'Nesvítí, volejte 777 123 456')", [$resident['id']]);
        $tid = (int) db()->lastInsertId();
        hook_run();
        $this->assertCount(1, $this->sent);
        $body = $this->sent[0][1];
        $this->assertSame('ticket.created', json_decode($body, true)['event']);
        $this->assertStringNotContainsString((string) $resident['name'], $body);
        $this->assertStringNotContainsString((string) $resident['email'], $body);
        $this->assertStringNotContainsString('777 123 456', $body);   // text hlášení se neposílá

        q("UPDATE tickets SET status = 'in_progress' WHERE id = ?", [$tid]);
        ticket_log_add($tid, 'status', 'Řeší se');
        ticket_log_add($tid, 'edit', 'Úprava textu');   // jiná změna než stav se neohlašuje
        hook_run();
        $this->assertCount(2, $this->sent);
        $m = json_decode($this->sent[1][1], true);
        $this->assertSame('ticket.updated', $m['event']);
        $this->assertSame('in_progress', $m['data']['status']);
    }

    public function testNeodebiranaUdalostSeNeposila(): void
    {
        $this->hook(['document.added']);
        $this->post('WH test neodebíraná');
        $this->assertSame([0, 0], hook_run());
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM api_hook_queue'));
    }

    public function testNeuspechSeOpakujeAPoLimituWebhookVypne(): void
    {
        [$id] = $this->hook();
        $GLOBALS['HOOK_FAKE'] = fn() => [500, ''];
        $this->post('WH test chyba');
        $this->assertSame([0, 1], hook_run());
        $m = one('SELECT * FROM api_hook_queue ORDER BY id DESC LIMIT 1');
        $this->assertSame('pending', $m['status']);
        $this->assertSame(1, (int) $m['attempts']);
        $this->assertGreaterThan(date('Y-m-d H:i:s'), $m['next_at']);
        $this->assertSame([0, 0], hook_run());   // čeká na další pokus
        // poslední pokus zprávu uzavře jako nedoručenou
        q('UPDATE api_hook_queue SET attempts = ?, next_at = ? WHERE id = ?', [count(HOOK_BACKOFF), date('Y-m-d H:i:s', time() - 5), $m['id']]);
        hook_run();
        $this->assertSame('failed', val('SELECT status FROM api_hook_queue WHERE id = ?', [$m['id']]));
        // po limitu neúspěchů v řadě se webhook vypne a správci dostanou e-mail
        q('UPDATE api_hooks SET fails = ? WHERE id = ?', [HOOK_DISABLE_AFTER - 1, $id]);
        $mailsBefore = count($this->mails());
        $this->post('WH test poslední');
        hook_run();
        $this->assertSame(0, (int) val('SELECT active FROM api_hooks WHERE id = ?', [$id]));
        $this->assertFalse(hook_any());
        $this->assertGreaterThan($mailsBefore, count($this->mails()), 'správci dostanou e-mail o vypnutí');
        // znovu zapnutý nedostane, co vzniklo mezitím
        $this->post('WH test mezitím');
        $GLOBALS['HOOK_FAKE'] = function (string $u, string $b, array $h) {
            $this->sent[] = [$u, $b, $h];
            return [204, ''];
        };
        $this->assertTrue(hook_toggle($id, true));
        $this->assertSame([0, 0], hook_run());
    }

    public function testZkusebniZpravaASmazani(): void
    {
        [$id] = $this->hook(['event.created']);
        $this->assertSame(1, hook_emit('ping', 'ping:1', ['message' => 'test'], $id));
        $this->assertSame([1, 0], hook_run());
        $this->assertSame('ping', json_decode($this->sent[0][1], true)['event']);
        $this->assertSame(200, (int) val('SELECT last_status FROM api_hooks WHERE id = ?', [$id]));
        $this->assertTrue(hook_delete($id));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM api_hook_queue'));
        $this->assertFalse(hook_any());
    }

    public function testStejnaUdalostSeDoFrontyNezaradiDvakrat(): void
    {
        $this->hook();
        $this->assertSame(1, hook_emit('post.published', 'post:999999', ['id' => 999999]));
        $this->assertSame(0, hook_emit('post.published', 'post:999999', ['id' => 999999]));
    }

    public function testSpravaJeNaStranceApiAVDokumentaci(): void
    {
        $root = dirname(__DIR__, 2);
        $view = (string) file_get_contents($root . '/app/views/ext/api/admin.php');
        foreach (['id="webhooky"', 'name="do" value="hook_create"', 'hook_test', 'csrf_field()'] as $needle) {
            $this->assertStringContainsString($needle, $view);
        }
        $docs = (string) file_get_contents($root . '/app/views/ext/api/docs.php');
        $this->assertStringContainsString('id="webhooky"', $docs);
        $this->assertStringContainsString('X-SpolecnyWeb-Signature', $docs);
    }
}
