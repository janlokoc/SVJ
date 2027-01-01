<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Jednodušší ukázka pro zájemce: průvodce shromážděním a krátké menu výboru (app/ext/ukazka_lib.php). */
final class UkazkaPruvodceTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;
    private static bool $admin = false;
    /** @var array<string, string> */
    private array $cookies = [];

    public static function setUpBeforeClass(): void
    {
        demo_refresh();
        self::$admin = (int) pq('SELECT COUNT(*) FROM super_admins')->fetchColumn() === 0;
        if (self::$admin) {
            pq("INSERT INTO super_admins (email, name, password_hash, created_at) VALUES ('ukazka@example.cz', 'Zkouška', 'x', '2026-12-29 00:00:00')");
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $env = array_diff_key(getenv(), ['SVJ_TENANT' => 1]);
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, 'index.php'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, dirname(__DIR__, 2), $env);
        for ($i = 0; $i < 100 && !($c = @fsockopen('127.0.0.1', self::$port)); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        pq("DELETE FROM super_admins WHERE email = 'ukazka@example.cz'");
        tenant_delete_storage('demo');
        pq("DELETE FROM tenants WHERE slug = 'demo'");
    }

    /** @return array{int, string, string} stav, přesměrování, tělo */
    private function request(string $path, ?array $post = null, string $host = 'demo.test.invalid'): array
    {
        $head = "Host: $host\r\nX-Forwarded-Proto: https\r\nConnection: close\r\nUser-Agent: Mozilla/5.0 Chrome/140\r\nCookie: " . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies)) . "\r\n";
        if ($post !== null) {
            $head .= "Content-Type: application/x-www-form-urlencoded\r\nOrigin: https://$host\r\n";
        }
        $body = (string) file_get_contents('http://127.0.0.1:' . self::$port . $path, false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => $head,
            'content' => http_build_query($post ?? []), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]));
        $location = '';
        foreach ($http_response_header as $h) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
                $this->cookies[$m[1]] = $m[2];
            } elseif (preg_match('/^Location: (.+)$/i', $h, $m)) {
                $location = trim($m[1]);
            }
        }
        return [(int) explode(' ', $http_response_header[0])[1], $location, $body];
    }

    public function testEntryOffersMeetingFirst(): void
    {
        $html = $this->request('/vstup')[2];
        $this->assertStringContainsString('Podívejte se, jak proběhne shromáždění', $html);
        $this->assertMatchesRegularExpression('~href="[^"]*/svolat/4\?ukazka=1"~', $html, 'první krok se otevře bez přesměrování');
        foreach (['admin', 'resident'] as $role) {
            $this->assertStringContainsString('name="jako" value="' . $role . '"', $html, 'rozhlédnout se jde i bez průvodce');
        }
        $this->assertStringContainsString('<option value="tenant"', $html, 'pohled nájemníka zůstává v liště');
        $this->assertMatchesRegularExpression('~^/admin/shromazdeni/\d+/svolat/4\?ukazka=1$~', $this->request('/vstup?jako=vybor')[1], '„Vyzkoušet bez registrace“ začne shromážděním');
    }

    public function testTourWalksThroughFourRealPages(): void
    {
        $want = [1 => ['~^/admin/shromazdeni/\d+/svolat/4$~', 'Text pozvánky'], 2 => ['~^/shromazdeni/\d+$~', 'Přijdu osobně'],
            3 => ['~^/admin/terminy/\d+/prezence-na-miste$~', 'Shromáždění je usnášeníschopné'], 4 => ['~^/admin/terminy/\d+/zapis$~', 'bylo přijato']];
        $pages = [];
        foreach ($want as $n => [$url, $text]) {
            $to = $this->request('/ukazka/' . $n)[1];
            $this->assertMatchesRegularExpression($url, $to);
            [$code, , $html] = $this->request($to);
            $this->assertSame(200, $code, 'krok ' . $n);
            $this->assertStringContainsString($text, $html);
            $this->assertStringContainsString('data-tour="' . $n . '"', $html);
            $this->assertStringNotContainsString('class="demo-bar"', $html, 'jen jeden pruh');
            $this->assertStringNotContainsString('class="uvitani"', $html, 'průvodce nezdržuje uvítání');
            $pages[$n] = $to;
        }
        $this->assertStringContainsString('76,0 %', $this->request($pages[3])[2]);
        $this->assertStringContainsString('data-tour="3"', $this->request($pages[3])[2], 'Zpět v prohlížeči ukáže správný krok');
        $other = $this->request('/admin/dokumenty')[2];
        $this->assertStringContainsString('Zpět ke kroku 4', $other);
        $this->assertStringNotContainsString('data-tour="', $other);
        $this->assertSame('/admin', $this->request('/ukazka/konec')[1]);
        $this->assertStringContainsString('class="demo-bar"', $this->request('/admin')[2]);
    }

    /** Zpětná vazba 29. 12. 2026: krok se otevíral dvěma cestami na server a stránka po načtení sama odskočila. */
    public function testNextStepIsOnePageThatDoesNotScrollItself(): void
    {
        $next = '/vstup';
        foreach ([1 => 'svolat/4', 2 => '/shromazdeni/', 3 => 'prezence-na-miste', 4 => '/zapis'] as $n => $part) {
            $this->assertSame(1, preg_match('~href="([^"]*\?ukazka=' . $n . ')"~', $this->request($next)[2], $m), 'odkaz na krok ' . $n);
            $next = (string) preg_replace('~^https?://[^/]+~', '', $m[1]);
            $this->assertStringContainsString($part, $next);
            [$code, $to, $html] = $this->request($next);
            $this->assertSame([200, ''], [$code, $to], 'krok ' . $n . ' přijde na první dotaz, i když se mění pohled');
            $this->assertStringContainsString('data-tour="' . $n . '"', $html);
            $this->assertStringNotContainsString('data-tour-target', $html);
            if ($n === 1) {
                $this->assertMatchesRegularExpression('~<div class="text-preview" data-preview-for="body">.*?<div class="prose"[^>]*><~s', $html, 'náhled pozvánky je hotový ze serveru');
            }
        }
        $this->assertStringNotContainsString('tourTarget', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'));
        $this->assertStringStartsWith('/admin/shromazdeni/', $this->request('/shromazdeni/999999?ukazka=1')[1], 'starý odkaz vede na správnou stránku');
    }

    /** „Vyzkoušet v ukázce“ u vzoru otevřel vždy začátek průvodce shromážděním (hlášení provozovatele 1. 1. 2027). */
    public function testTemplateOpensPlaceWhereWebWorksWithIt(): void
    {
        $this->assertSame([], array_diff(array_keys(VZORY_WORD), array_keys(DEMO_VZORY)), 'každý vzor má v ukázce své místo');
        $seen = [];
        foreach ([
            'pozvanka-na-shromazdeni' => ['~^/admin/shromazdeni/\d+/svolat/4$~', 'Text pozvánky'],
            'plna-moc-na-shromazdeni' => ['~^/terminy/\d+/plna-moc\?jednotka=\d+$~', 'zmocňuji'],
            'prezencni-listina' => ['~^/admin/terminy/\d+/prezence$~', 'Prezenční listina'],
            'zapis-ze-shromazdeni' => ['~^/admin/terminy/\d+/zapis$~', 'Zápis ze shromáždění'],
            'hlasovaci-listek-per-rollam' => ['~^/admin/hlasovani/\d+/vysledky$~', 'Hlasovací lístky k tisku'],
            'upominka-dluznikovi' => ['~^/admin/platby/vymahani/\d+$~', 'Připravit výzvu před podáním návrhu'],
            'predavaci-protokol-vyboru' => ['~^/admin/predani\?protokol$~', 'Vydané klíče a čipy'],
            'oznameni-o-spotrebe' => ['~^/odecty$~', 'Spotřeba po měsících'],
        ] as $slug => [$path, $text]) {
            $this->cookies = [];
            $this->request('/vstup?jako=vybor');   // kdo měl rozběhnutého průvodce, toho vzor z něj vyvede
            $to = (string) $this->request('/vstup?vzor=' . $slug)[1];
            $this->assertMatchesRegularExpression($path, $to, $slug);
            [$code, , $html] = $this->request($to);
            $this->assertSame(200, $code, $slug);
            $this->assertStringContainsString($text, $html, $slug);
            $this->assertStringNotContainsString('Zpět ke kroku', $html, "$slug: pruh průvodce");
            $seen[] = $to;
        }
        $this->assertCount(count(DEMO_VZORY), array_unique($seen));
        $this->cookies = [];
        $this->assertStringContainsString('.print-doc p, .print-doc .sign-row { overflow-wrap: anywhere; }', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'), 'plná moc na telefonu nepřetéká');
        $this->assertSame(200, $this->request('/vstup?vzor=https://example.invalid')[0], 'neznámý vzor ukáže výběr role');
    }

    /** @return array<string, int> */
    private function demoCounts(): array
    {
        signup_stats_schema();
        return array_map('intval', pq("SELECT kind, SUM(n) FROM signup_stats WHERE kind LIKE 'demo:%' OR kind LIKE 'ukazka:%' GROUP BY kind ORDER BY kind")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /** Návrh #62: vstupy do ukázky a průvodce počítal server i robotům a našim zkouškám. */
    public function testOnlyVisitReportedByBrowserIsCounted(): void
    {
        signup_stats_schema();
        pq('DELETE FROM signup_stats');
        $entry = $this->request('/vstup?jako=vybor')[1];
        $page = $this->request($entry)[2];
        $this->assertMatchesRegularExpression('~<body[^>]* data-visit="[^"]*/navsteva"~', $page);
        $token = preg_match('~ data-visit-csrf="([a-f0-9]{64})"~', $page, $m) ? $m[1] : '';
        $this->request('/ukazka/4');
        $this->request('/navsteva', []);
        $this->assertSame([], $this->demoCounts(), 'samotné otevření stránek se nepočítá');

        $this->assertSame(204, $this->request('/navsteva', ['_csrf' => $token])[0]);
        $all = ['demo:admin' => 1, 'demo:pruvodce' => 1, 'demo:pruvodce-konec' => 1];
        $this->assertSame($all, $this->demoCounts());
        $this->request('/navsteva', ['_csrf' => $token]);
        $this->request('/vstup?jako=vybor');
        $this->request('/ukazka/1');
        $this->assertStringNotContainsString(' data-visit=', $this->request('/admin')[2], 'nic dalšího nečeká');
        $this->request('/navsteva', ['_csrf' => $token]);
        $this->assertSame($all, $this->demoCounts(), 'každá událost jednou za návštěvu');

        // Hlášení se starou relací (dorazilo po přepnutí pohledu) nesmí návštěvníkovi nastavit novou, prázdnou.
        $this->cookies = ['svj_session' => str_repeat('a', 32)];
        $this->request('/navsteva', ['_csrf' => $token]);
        $this->assertSame(['svj_session' => str_repeat('a', 32)], $this->cookies);

        $this->cookies = [];
        $end = $this->request((string) $this->request('/ukazka/4')[1])[2];
        $this->assertStringNotContainsString(' data-visit=', $end);
        $this->request('/navsteva', ['_csrf' => preg_match('~name="_csrf" value="([a-f0-9]{64})"~', $end, $m) ? $m[1] : '']);
        $this->assertSame($all, $this->demoCounts(), 'bez relace nic; konec bez začátku se nepočítá');
    }

    public function testRobotIsNotCounted(): void
    {
        signup_stats_schema();
        pq('DELETE FROM signup_stats');
        $keep = $_SESSION ?? [];
        $_SESSION = [];
        try {
            demo_count('host');
            $this->assertSame(0, demo_beacon('Googlebot/2.1'));
            $this->assertSame(0, demo_beacon(''));
            $this->assertSame([], $this->demoCounts());
            $this->assertSame(1, demo_beacon('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1'));
            $this->assertSame(['demo:host' => 1], $this->demoCounts());
            $_SESSION = ['support' => 1];
            demo_count('admin');
            $this->assertArrayNotHasKey('demo_counts', $_SESSION, 'režim podpory se nepočítá');
        } finally {
            $_SESSION = $keep;
        }
    }

    public function testShortMenuAndOverviewUntilVisitorAsksForAll(): void
    {
        $this->request('/ukazka/1');
        $this->request('/ukazka/konec');
        $short = $this->request('/admin')[2];
        $this->assertSame(count(DEMO_MENU), preg_match_all('~<li><a~', substr($short, (int) strpos($short, 'class="demo-menu"'), (int) strpos($short, '</ul>', (int) strpos($short, 'class="demo-menu"')) - (int) strpos($short, 'class="demo-menu"'))), 'všechny položky krátkého menu existují');
        $this->assertStringNotContainsString('Stav domu v číslech', $short);
        $this->assertStringNotContainsString('data-admin-find', $short);
        $this->assertSame(3, substr_count($short, 'class="kok-due"'));
        $this->assertStringContainsString('/ukazka/vse', $short);

        $this->assertSame('/admin', $this->request('/ukazka/vse')[1]);
        $full = $this->request('/admin')[2];
        $this->assertStringContainsString('Stav domu v číslech', $full);
        $this->assertStringContainsString('/admin/revize"', $full);
        $this->assertStringNotContainsString('class="demo-menu"', $full);
        $this->request('/ukazka/2');
        $this->request('/ukazka/3');
        $this->assertStringNotContainsString('class="demo-menu"', $this->request('/admin')[2], 'celé menu vydrží i změnu pohledu');
        $this->request('/ukazka/zaklad');
        $this->assertStringContainsString('class="demo-menu"', $this->request('/admin')[2]);
    }

    public function testRealHouseHasNoTour(): void
    {
        [$code, , $html] = $this->request('/ukazka/1', null, 'dum.test.invalid');
        $this->assertSame(404, $code);
        $this->assertStringNotContainsString('tour-bar', $html);
        $this->assertStringNotContainsString('tour-bar', $this->request('/shromazdeni?ukazka=1', null, 'dum.test.invalid')[2]);
        $this->assertStringNotContainsString('tour-bar', $this->request('/admin?ukazka=1', null, 'dum.test.invalid')[2], 'parametr nikoho nepřihlásí');
        $this->assertFalse(demo_visitor());
        $this->assertFalse(demo_simple());
        $this->assertNull(demo_tour_events());
        $this->assertNull(demo_tour_now('/admin'));
    }

    public function testStoredResultsMatchWhatWebCalculates(): void
    {
        // V samostatném procesu nad čerstvou ukázkou: byty domu „dum“ jiné testy mění.
        $code = <<<'PHP'
            require 'app/lib.php';
            $route = function (): void {};
            require_once 'app/routes_presence.php';
            $ev = (int) val('SELECT MAX(event_id) FROM meeting_motions WHERE event_id IN (SELECT event_id FROM event_presence)');
            $p = presence($ev);
            $m = all('SELECT * FROM meeting_motions WHERE event_id = ? ORDER BY sort', [$ev]);
            echo "\n", json_encode(['quorate' => $p['quorate'], 'percent' => $p['percent'], 'stored' => array_map(fn($x) => json_decode($x['result'], true), $m),
                'live' => array_map(fn($x) => motion_result(['status' => 'open'] + $x, $p), $m)]);
            PHP;
        $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), ['SVJ_TENANT' => 'demo'] + getenv());
        $out = (string) stream_get_contents($pipes[1]);
        proc_close($proc);
        $r = json_decode((string) strrchr($out, "\n"), true);
        $this->assertIsArray($r, $out);
        $this->assertTrue($r['quorate']);
        $this->assertEqualsWithDelta(76.02, $r['percent'], 0.001);
        $this->assertCount(3, $r['stored']);
        foreach ($r['live'] as $i => $live) {
            $this->assertSame(array_keys($live), array_keys($r['stored'][$i]));
            $this->assertEqualsWithDelta($live, $r['stored'][$i], 0.0001);
        }
    }
}
