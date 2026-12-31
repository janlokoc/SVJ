<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Dva smyšlené domy vedle sebe, celý web přes HTTP: co patří domu A (přihlášení, klíče, odkazy), nesmí nic otevřít ani změnit
 * v domě B; uvnitř domu vidí vlastník a nájemník jen soubory, zprávy, peníze a hlasy, které jim patří. Ke každému zákazu je
 * i opačná kontrola, že oprávněný se dovnitř dostane (jinak by test prošel i nad rozbitým webem).
 */
final class OddeleniDomuTest extends TestCase
{
    private const A = 'oddel-a';
    private const B = 'oddel-b';
    private const PASSWORD = 'Zkouska-oddeleni-2026';
    private const ADMIN = 'jana.vyborova@example.cz';
    private const OWNER = 'petr.novak@example.cz';     // jednotka 2 (s Marií Novákovou)
    private const RENTER = 'lukas.cerny@example.cz';   // nájemník, jednotka 5
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;
    /** @var array<string, array{0: string, 1: string}> přihlášení: „dům e-mail“ → [cookie, formulářový token] */
    private static array $sessions = [];

    public static function setUpBeforeClass(): void
    {
        foreach ([self::A => 'Severní 1', self::B => 'Jižní 2'] as $slug => $name) {
            tenant_create(['slug' => $slug, 'name' => 'SVJ ' . $name, 'title' => $name, 'full' => 'Společenství vlastníků ' . $name, 'address' => $name . ', Brno',
                'unit_prefix' => '1', 'entrances' => 'A,B', 'look' => 'les', 'style' => 'klasik', 'seed' => 'demo']);
            tenant_set($slug, 'mail_from', 'vybor@example.cz');
            tenant_pdo($slug)->prepare('UPDATE users SET password_hash = ?, must_change_password = 0')->execute([password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4])]);
            tenant_pdo($slug)->prepare('UPDATE users SET name = ? WHERE id = 9')->execute(['Tajny Soused ' . $slug]);
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $env = ['PHP_CLI_SERVER_WORKERS' => '6'] + array_diff_key(getenv(), ['SVJ_TENANT' => 1]);
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, 'index.php'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, dirname(__DIR__, 2), $env);
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(50000);
        }
        // Tabulky dalších částí webu vznikají až při prvním otevření jejich stránky. Souběžné první otevření může jednou skončit
        // chybou, proto se všechny stránky domu B nejdřív otevřou naprázdno.
        self::fetch(self::B, array_map(fn($p) => ['GET', $p], self::paths('GET', [1])), self::session(self::B, self::ADMIN));
        foreach ([self::A, self::B] as $slug) {
            self::fetch($slug, array_map(fn($p) => ['GET', $p], ['/admin/api', '/prihlaseni/odkaz', '/admin/vyuctovani', '/admin/hlasovani', '/admin/zavady', '/zadosti', '/zpravy', '/platby']), self::session($slug, self::ADMIN));
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            $pid = proc_get_status(self::$server)['pid'];
            foreach (array_filter(explode("\n", (string) shell_exec('pgrep -P ' . (int) $pid))) as $worker) {
                function_exists('posix_kill') && posix_kill((int) $worker, 15);
            }
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        foreach ([self::A, self::B] as $slug) {
            tenant_delete_storage($slug);
            pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        }
    }

    /**
     * Pošle požadavky souběžně. $list: [[metoda, cesta, data?, hlavičky?], …].
     * @return list<array{status: int, head: string, body: string}>
     */
    private static function fetch(string $slug, array $list, string $cookie = ''): array
    {
        $out = [];
        foreach (array_chunk($list, 24) as $chunk) {
            $multi = curl_multi_init();
            $handles = [];
            foreach ($chunk as $r) {
                $c = curl_init('http://127.0.0.1:' . self::$port . $r[1]);
                $head = ['Host: ' . $slug . '.test.invalid', 'X-Forwarded-Proto: https', 'User-Agent: Mozilla/5.0 Chrome/140', ...($r[3] ?? [])];
                curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $head, CURLOPT_COOKIE => $cookie, CURLOPT_PROXY => '']);
                if ($r[0] === 'POST') {
                    curl_setopt($c, CURLOPT_POSTFIELDS, is_array($r[2] ?? '') ? http_build_query($r[2]) : (string) ($r[2] ?? ''));
                }
                curl_multi_add_handle($multi, $c);
                $handles[] = $c;
            }
            do {
                curl_multi_exec($multi, $running);
                $running && curl_multi_select($multi, 0.2);
            } while ($running);
            foreach ($handles as $c) {
                $size = (int) curl_getinfo($c, CURLINFO_HEADER_SIZE);
                $raw = (string) curl_multi_getcontent($c);
                $out[] = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'head' => substr($raw, 0, $size), 'body' => substr($raw, $size)];
                curl_multi_remove_handle($multi, $c);
            }
            curl_multi_close($multi);
        }
        return $out;
    }

    private static function get(string $slug, string $path, string $cookie = '', array $head = []): array
    {
        return self::fetch($slug, [['GET', $path, null, $head]], $cookie)[0];
    }

    private static function cookies(string $head, string $cookie = ''): string
    {
        $jar = [];
        foreach (array_filter(explode('; ', $cookie)) as $p) {
            [$k, $v] = explode('=', $p, 2);
            $jar[$k] = $v;
        }
        preg_match_all('/^Set-Cookie: ([^=]+)=([^;\r\n]*)/mi', $head, $m, PREG_SET_ORDER);
        foreach ($m as $c) {
            $jar[$c[1]] = $c[2];
        }
        return implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    }

    private static function csrf(string $html): string
    {
        return preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $m) ? $m[1] : '';
    }

    private static function session(string $slug, string $email): string
    {
        if (!isset(self::$sessions["$slug $email"])) {
            $form = self::get($slug, '/prihlaseni');
            $cookie = self::cookies($form['head']);
            $in = self::fetch($slug, [['POST', '/prihlaseni', ['_csrf' => self::csrf($form['body']), 'email' => $email, 'password' => self::PASSWORD]]], $cookie)[0];
            $cookie = self::cookies($in['head'], $cookie);
            self::$sessions["$slug $email"] = [$cookie, self::csrf(self::get($slug, '/muj-ucet', $cookie)['body'])];
        }
        self::assertNotSame('', self::$sessions["$slug $email"][1], "$email se do domu $slug nepřihlásil");
        return self::$sessions["$slug $email"][0];
    }

    private static function token(string $slug, string $email): string
    {
        self::session($slug, $email);
        return self::$sessions["$slug $email"][1];
    }

    /** Všechny adresy webu domu dané metody, s čísly záznamů $ids (nové adresy se přidají samy). */
    private static function paths(string $method, array $ids): array
    {
        $root = dirname(__DIR__, 2) . '/app';
        $paths = [];
        foreach ([...glob($root . '/routes_*.php'), ...glob($root . '/ext/routes_*.php')] as $f) {
            preg_match_all("/\\\$route\\(\\s*'$method',\\s*'([^']+)'/", (string) file_get_contents($f), $m);
            foreach ($m[1] as $p) {
                foreach ($ids as $id) {
                    $q = str_replace(['\\.', '\\-', '(-t)?', '(?:/mcp)?', '(?:-([a-z0-9-]*))?'], ['.', '-', '', '', ''], $p);
                    $q = preg_replace_callback('/\(\[a-f0-9\]\{(\d+)\}\)/', fn($x) => str_repeat('a', (int) $x[1]), str_replace(['(\\d+)', '(\\d{4})'], [(string) $id, '2026'], $q));
                    $q = preg_replace(['/\(([a-z-]+)\|[^)]*\)/', '/\(\[1-4\]\)/', '/\(\[[^\]]+\]\+\)/', '/\([^)]*\)\??/'], ['$1', '1', 'test', ''], $q);
                    if (!str_contains($q, 'odhlas')) {
                        $paths[$q] = true;
                    }
                }
            }
        }
        return array_keys($paths);
    }

    /** Otisk všech dat domu kromě záznamů o neúspěšných pokusech a návštěvnosti. */
    private static function snapshot(string $slug): array
    {
        $pdo = tenant_pdo($slug);
        $tables = $pdo->query(self::isMysql() ? 'SHOW TABLES' : "SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        $out = [];
        foreach (array_diff($tables, ['sqlite_sequence', 'login_attempts', 'api_log', 'meter_api_log', 'audit_log', 'settings', 'page_views', 'page_visitors']) as $t) {
            $out[$t] = md5(serialize($pdo->query("SELECT * FROM `$t`")->fetchAll(\PDO::FETCH_NUM)));
        }
        return $out;
    }

    private static function insert(string $slug, string $table, array $row): int
    {
        $pdo = tenant_pdo($slug);
        $pdo->prepare("INSERT INTO `$table` (" . implode(', ', array_map(fn($k) => "`$k`", array_keys($row))) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    }

    private static function upload(string $slug, string $content, string $ext = 'pdf'): string
    {
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        is_dir(tenant_storage($slug) . '/uploads') || mkdir(tenant_storage($slug) . '/uploads', 0700, true);
        file_put_contents(tenant_storage($slug) . '/uploads/' . $name, $content);
        return $name;
    }

    // ---------- Dům A proti domu B ----------

    public function testLoginOfOneHouseOpensNothingInAnother(): void
    {
        $list = array_map(fn($p) => ['GET', $p], self::paths('GET', [1, 9]));
        $this->assertGreaterThan(300, count($list));
        $anonymous = self::fetch(self::B, $list);
        foreach ([self::ADMIN, self::OWNER, self::RENTER] as $email) {
            $cookie = self::session(self::A, $email);
            foreach (self::fetch(self::B, $email === self::ADMIN ? $list : array_slice($list, 0, 80), $cookie) as $i => $r) {
                $this->assertSame($anonymous[$i]['status'], $r['status'], "$email z domu A: {$list[$i][1]} v domě B odpovídá jinak než nepřihlášenému");
                $this->assertStringNotContainsString('Tajny Soused', $r['body'], $list[$i][1]);
            }
        }
        $own = self::get(self::A, '/admin/uzivatele', self::session(self::A, self::ADMIN));
        $this->assertStringContainsString('Tajny Soused ' . self::A, $own['body'], 'doma správce lidi vidí');
        $this->assertStringNotContainsString(self::B, $own['body']);
    }

    public function testLoginOfOneHouseChangesNothingInAnother(): void
    {
        $before = self::snapshot(self::B);
        $data = ['_csrf' => self::token(self::A, self::ADMIN), 'id' => '1', 'title' => 'Podvrh', 'name' => 'Podvrh', 'body' => 'Podvrh', 'unit_id' => '1', 'user_id' => '1'];
        $list = array_map(fn($p) => ['POST', $p, $data], self::paths('POST', [1]));
        $this->assertGreaterThan(200, count($list));
        foreach (self::fetch(self::B, $list, self::session(self::A, self::ADMIN)) as $i => $r) {
            $this->assertLessThan(500, $r['status'], $list[$i][1]);
        }
        $after = self::snapshot(self::B);
        $this->assertSame([], array_keys(array_filter($before, fn($hash, $t) => ($after[$t] ?? '') !== $hash, ARRAY_FILTER_USE_BOTH)), 'změněné tabulky domu B');
    }

    public function testKeysAndLinksOfOneHouseDoNotWorkInAnother(): void
    {
        $now = date('Y-m-d H:i:s');
        $later = date('Y-m-d H:i:s', time() + 3600);
        $key = 'swk_' . bin2hex(random_bytes(20));
        self::insert(self::A, 'api_keys', ['name' => 'Zkouška', 'prefix' => substr($key, 0, 10), 'hash' => hash('sha256', $key), 'scopes' => implode(' ', array_keys(API_SCOPES)), 'ips' => '', 'created_by' => 1, 'created_at' => $now, 'expires_at' => $later]);
        $access = 'swa_' . bin2hex(random_bytes(20));
        self::get(self::A, '/api/v1/me', '', ['Authorization: Bearer ' . $access]);   // založí tabulky připojených aplikací
        self::insert(self::A, 'api_oauth_grants', ['client_id' => 'x', 'client_name' => 'Zkouška', 'user_id' => 1, 'scopes' => implode(' ', array_keys(API_SCOPES)), 'access_hash' => hash('sha256', $access), 'access_expires' => $later, 'created_at' => $now]);
        foreach (['klíč API' => $key, 'připojená aplikace' => $access] as $what => $token) {
            foreach (['/api/v1/units', '/api/v1/documents', '/api/v1/tickets', '/api/v1/ledger/balances', '/api/v1/polls'] as $path) {
                $this->assertSame(200, self::get(self::A, $path, '', ['Authorization: Bearer ' . $token])['status'], "$what doma: $path");
                $this->assertSame(401, self::get(self::B, $path, '', ['Authorization: Bearer ' . $token])['status'], "$what v cizím domě: $path");
            }
        }

        $calendar = 'a' . substr(bin2hex(random_bytes(16)), 1);
        tenant_set(self::A, 'calendar_token', $calendar);
        $this->assertSame(200, self::get(self::A, "/kalendar/$calendar.ics")['status']);
        $this->assertSame(404, self::get(self::B, "/kalendar/$calendar.ics")['status']);

        $link = bin2hex(random_bytes(32));
        self::insert(self::A, 'login_links', ['user_id' => 1, 'token_hash' => hash('sha256', $link), 'expires' => time() + 600, 'used' => 0]);
        $this->assertSame(200, self::get(self::A, '/prihlaseni/odkaz/' . $link)['status']);
        $this->assertSame(404, self::get(self::B, '/prihlaseni/odkaz/' . $link)['status']);
    }

    // ---------- Uvnitř domu: soubory, peníze, hlasování ----------

    public function testFilesOpenOnlyToThoseTheyBelongToAndAreNotStored(): void
    {
        $now = date('Y-m-d H:i:s');
        $doc = fn(string $vis, ?int $unit) => self::insert(self::A, 'documents', ['title' => 'Zkouška', 'category' => 'Ostatní', 'visibility' => $vis, 'filename' => self::upload(self::A, '%PDF-1.4 tajny-obsah'), 'original_name' => 'zkouska.pdf', 'unit_id' => $unit, 'created_at' => $now]);
        $ticket = self::insert(self::A, 'tickets', ['user_id' => 3, 'subject' => 'Zkouška', 'body' => 'x', 'status' => 'new', 'created_at' => $now, 'updated_at' => $now]);
        $photo = self::insert(self::A, 'ticket_files', ['ticket_id' => $ticket, 'filename' => self::upload(self::A, '%PDF-1.4 tajny-obsah'), 'original_name' => 'x.pdf']);
        // adresa → kdo ji smí otevřít
        $files = [
            '/soubor/' . $doc('public', null) => ['', self::RENTER, self::OWNER, self::ADMIN],
            '/soubor/' . $doc('residents', null) => [self::RENTER, self::OWNER, self::ADMIN],
            '/soubor/' . $doc('residents', 2) => [self::OWNER, self::ADMIN],
            '/zavady/priloha/' . $photo => [self::ADMIN],
        ];
        foreach ($files as $path => $allowed) {
            foreach (['', self::RENTER, self::OWNER, self::ADMIN] as $who) {
                $r = self::get(self::A, $path, $who === '' ? '' : self::session(self::A, $who));
                $may = in_array($who, $allowed, true);
                $this->assertSame($may, str_contains($r['body'], 'tajny-obsah'), "$path pro " . ($who ?: 'nepřihlášeného'));
                if ($may && !in_array('', $allowed, true)) {
                    preg_match_all('/^Cache-Control:\s*(.+?)\s*$/mi', $r['head'], $m);
                    $this->assertSame(['private, no-store'], $m[1], "$path se nesmí uložit v prohlížeči");
                }
            }
        }
    }

    public function testLogoutClosesFiles(): void
    {
        $id = self::insert(self::A, 'documents', ['title' => 'Po odhlášení', 'category' => 'Ostatní', 'visibility' => 'residents', 'filename' => self::upload(self::A, '%PDF-1.4 tajny-obsah'), 'original_name' => 'x.pdf', 'created_at' => date('Y-m-d H:i:s')]);
        $cookie = self::session(self::A, self::OWNER);
        $token = self::token(self::A, self::OWNER);
        $this->assertStringContainsString('tajny-obsah', self::get(self::A, "/soubor/$id", $cookie)['body']);
        self::fetch(self::A, [['POST', '/odhlaseni', ['_csrf' => $token]]], $cookie);
        unset(self::$sessions[self::A . ' ' . self::OWNER]);
        $r = self::get(self::A, "/soubor/$id", $cookie);
        $this->assertSame(303, $r['status']);
        $this->assertStringNotContainsString('tajny-obsah', $r['body']);
    }

    public function testVotesReadingsAndBalancesBelongToTheUnit(): void
    {
        $pdo = tenant_pdo(self::A);
        $poll = self::insert(self::A, 'polls', ['title' => 'Zkouška hlasů', 'body' => '', 'online' => 1, 'opens_at' => date('Y-m-d', time() - 86400), 'closes_at' => date('Y-m-d', time() + 5 * 86400), 'created_at' => date('Y-m-d H:i:s')]);
        $item = self::insert(self::A, 'poll_items', ['poll_id' => $poll, 'question' => 'Souhlasíte?', 'sort' => 1]);
        $votes = fn() => array_map('intval', $pdo->query("SELECT unit_id FROM poll_votes WHERE item_id = $item")->fetchAll(\PDO::FETCH_COLUMN));
        $vote = fn(string $who, int $unit) => self::fetch(self::A, [['POST', "/hlasovani/$poll", ['_csrf' => self::token(self::A, $who), 'unit_id' => (string) $unit, 'choice' => [$item => array_key_first(CHOICES)]]]], self::session(self::A, $who))[0]['status'];
        $this->assertSame(422, $vote(self::OWNER, 3), 'cizí jednotka');
        $this->assertSame(422, $vote(self::RENTER, 5), 'nájemník nehlasuje');
        $this->assertSame([], $votes());
        $this->assertSame(303, $vote(self::OWNER, 2));
        $this->assertSame([2], $votes());

        $readings = (int) $pdo->query('SELECT COUNT(*) FROM readings')->fetchColumn();
        self::fetch(self::A, [['POST', '/odecty', ['_csrf' => self::token(self::A, self::OWNER), 'unit_id' => '3', 'kind' => (string) array_key_first(READING_KINDS), 'amount' => '5', 'read_date' => date('Y-m-d')]]], self::session(self::A, self::OWNER));
        $this->assertSame($readings, (int) $pdo->query('SELECT COUNT(*) FROM readings')->fetchColumn(), 'odečet za cizí jednotku');

        $pdo->exec("UPDATE unit_accounts SET vs = '9990003' WHERE unit_id = 3");
        $pdo->exec("UPDATE unit_accounts SET vs = '9990002' WHERE unit_id = 2");
        foreach (['/platby', '/platby?jednotka=3', '/muj-byt', '/muj-byt?jednotka=3'] as $path) {
            $this->assertStringNotContainsString('9990003', self::get(self::A, $path, self::session(self::A, self::OWNER))['body'], $path);
        }
        $this->assertStringContainsString('9990002', self::get(self::A, '/platby', self::session(self::A, self::OWNER))['body']);
    }
}
