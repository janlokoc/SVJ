<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

require_once dirname(__DIR__, 2) . '/tools/sken/sken_lib.php';

/** Denní sken zranitelností: skládání výsledku (tools/sken), příjem, konzole a veřejná stránka (app/ext/sken_lib.php). */
final class SkenZranitelnostiTest extends TestCase
{
    protected function tearDown(): void
    {
        pq("DELETE FROM platform_settings WHERE key IN ('sken_behy', 'sken_nalezy')");
        pset('__reset');
        parent::tearDown();
    }
    private function payload(array $findings = [], bool $webOk = true): string
    {
        $p = fn(int $n, array $f = [], bool $ok = true) => ['ok' => $ok, 'checked' => $n, 'findings' => $f];
        return (string) json_encode(['parts' => ['kod' => $p(900, $findings), 'knihovny' => $p(22), 'web' => $p(30, [], $webOk)]]);
    }
    private function view(string $file, array $vars = []): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/sken/' . $file . '.php';
        return (string) ob_get_clean();
    }

    public function testPublicPageShowsDateAndNeverTheDetail(): void
    {
        $this->assertSame('', trim($this->view('_verejne')), 'bez výsledku se nic netvrdí');
        $this->assertTrue(sken_receive($this->payload()));
        $html = $this->view('_verejne');
        $this->assertStringContainsString('bez otevřeného nálezu', $html);
        $this->assertStringContainsString('Každý den', $html, 'GitHub běh zpožďuje, „každou noc“ by nebyla pravda');
        $this->assertStringContainsString(cz_date(date('Y-m-d')), $html);
        $this->assertStringContainsString('Není to penetrační test ani nezávislý audit', $html);
        $this->assertTrue(sken_receive($this->payload([['title' => 'tajny-nalez', 'where' => 'app/lib.php:1', 'detail' => 'popis <b>']])));
        $html = $this->view('_verejne');
        $this->assertStringContainsString('našel něco, co prověřujeme', $html);
        $this->assertStringNotContainsString('bez otevřeného nálezu', $html);
        foreach (['tajny-nalez', 'app/lib.php', 'popis'] as $s) {
            $this->assertStringNotContainsString($s, $html);
        }
        $html = $this->view('console', ['runs' => sken_runs(), 'findings' => sken_findings(), 'problem' => sken_problem()]);
        $this->assertStringContainsString('tajny-nalez', $html);
        $this->assertStringContainsString('popis &lt;b&gt;', $html);
        $this->assertContains('/sken', array_column(konzole_kokpit_items(console_overview()), 'href'));
        $this->assertSame(1, console_counts()['sken']);
    }

    public function testIncompleteOrOldRunIsNeverClean(): void
    {
        $now = time();
        sken_receive($this->payload([], false), $now);
        $this->assertNull(sken_public($now), 'neúplný běh se nevydává za čistý');
        $this->assertStringContainsString('neproběhl celý', (string) sken_problem($now)[0]);
        sken_receive($this->payload(), $now);
        sken_receive($this->payload([], false), $now + 86400);
        $this->assertSame($now, sken_public($now + 86400)['at'], 'platí poslední úplný');
        $this->assertNull(sken_public($now + SKEN_STALE + 1));
        $this->assertStringContainsString('neběží', (string) sken_problem($now + 86400 + SKEN_STALE + 1)[0]);
    }

    public function testReceiveRejectsNonsenseAndKeepsLimitedHistory(): void
    {
        foreach (['', '[]', '{"parts":{"kod":{"ok":true,"checked":1,"findings":[]}}}', '{"parts":{"kod":1,"knihovny":2,"web":3}}', str_repeat(' ', SKEN_MAX_BYTES + 1) . $this->payload()] as $bad) {
            $this->assertFalse(sken_receive($bad));
        }
        $this->assertSame([], sken_runs());
        for ($i = 0; $i < SKEN_KEEP + 3; $i++) {
            sken_receive($this->payload(), 1000 + $i);
        }
        $this->assertCount(SKEN_KEEP, sken_runs());
        $this->assertSame(1000 + SKEN_KEEP + 2, sken_runs()[0]['at']);
    }

    public function testCodeScanSkipsOnlyReviewedLine(): void
    {
        $root = sys_get_temp_dir() . '/sken-' . bin2hex(random_bytes(4));
        mkdir($root);
        file_put_contents($root . '/a.php', "<?php\n  readfile(\$path);\n  readfile(\$path);\n");
        $hit = fn(int $line) => ['check_id' => 'php.x.tainted-filename', 'path' => 'a.php', 'start' => ['line' => $line], 'extra' => ['message' => 'm']];
        $json = ['paths' => ['scanned' => ['a.php', 'b.jpg']], 'errors' => [['level' => 'warn']], 'results' => [$hit(2), $hit(3)]];
        $ok = [['rule' => 'tainted-filename', 'path' => 'a.php', 'code' => 'readfile($path)', 'why' => 'x']];
        try {
            $r = sken_code($json, $root, $ok);
            $this->assertTrue($r['ok']);
            $this->assertSame(1, $r['checked'], 'obrázky se do počtu nepočítají');
            $this->assertSame(['a.php:3'], array_column($r['findings'], 'where'), 'druhý výskyt se hlásí znovu');
            $this->assertFalse(sken_code(null, $root, [])['ok']);
            $this->assertFalse(sken_code(['errors' => [['level' => 'error']]] + $json, $root, $ok)['ok']);
        } finally {
            unlink($root . '/a.php');
            rmdir($root);
        }
    }

    public function testReviewedListIsWellFormed(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (require $root . '/tools/sken/posouzeno.php' as $a) {
            $this->assertNotSame('', $a['why']);
            $this->assertGreaterThan(8, strlen($a['code']), 'příliš obecný zápis by schoval cizí nález');
            if ($a['path'] !== '' && is_file($root . '/' . $a['path'])) {   // .github se na web nenahrává
                $this->assertNotEmpty(array_filter(file($root . '/' . $a['path']), fn($l) => str_starts_with(trim($l), $a['code'])), $a['path'] . ': zápis už nic nekryje, smažte ho');
            }
        }
    }

    /** Zápis platí pro jeden výskyt: přibude-li v běhu další skrytí hodnoty, musí ho někdo posoudit hned, ne až po hlášení z produkce. */
    public function testEveryMaskInWorkflowsIsReviewed(): void
    {
        $root = dirname(__DIR__, 2);
        $files = glob($root . '/.github/workflows/*.yml') ?: [];
        if (!$files) {
            $this->markTestSkipped('.github se na web nenahrává');
        }
        $reviewed = require $root . '/tools/sken/posouzeno.php';
        foreach ($files as $f) {
            $path = '.github/workflows/' . basename($f);
            $lines = array_filter(array_map('trim', file($f)), fn($l) => str_starts_with($l, 'echo "::add-mask::'));
            $entries = array_filter($reviewed, fn($a) => $a['rule'] === 'unsafe-add-mask-workflow-command' && $a['path'] === $path);
            $this->assertCount(count($lines), $entries, $path);
        }
    }

    public function testLibraries(): void
    {
        $packages = sken_packages(dirname(__DIR__, 2));
        $this->assertNotContains('', array_column($packages, 2), 'u knihovny v assets/vendor musí být čitelná verze');
        $this->assertContains('modern-screenshot', array_column($packages, 1));
        $lock = ['packages' => [1, 2]];
        $p = [['npm', 'x', '1.0']];
        $this->assertSame(['ok' => true, 'checked' => 3, 'findings' => []], sken_libraries(['advisories' => []], $lock, $p, ['results' => [[]]]));
        $r = sken_libraries(['advisories' => ['a/b' => [['cve' => 'CVE-1', 'title' => 't', 'affectedVersions' => '<2']]]], $lock, $p, ['results' => [['vulns' => [['id' => 'GHSA-1']]]]]);
        $this->assertSame(['a/b', 'x 1.0'], array_column($r['findings'], 'title'));
        $this->assertFalse(sken_libraries(null, $lock, $p, ['results' => [[]]])['ok']);
        $this->assertFalse(sken_libraries(['advisories' => []], $lock, $p, null)['ok'], 'bez odpovědi OSV není hotovo');
    }

    public function testWebCheck(): void
    {
        $good = ['content-security-policy' => ["default-src 'self'; script-src 'self'; frame-ancestors 'none'"], 'strict-transport-security' => ['max-age=31536000'],
            'x-content-type-options' => ['nosniff'], 'referrer-policy' => ['same-origin'], 'set-cookie' => ['svj_session=a; path=/; secure; HttpOnly; SameSite=Lax']];
        $site = fn(array $headers, int $hidden = 404, int $home = 200) => fn(string $url) => match (true) {
            str_starts_with($url, 'http://') => ['code' => 301, 'headers' => ['location' => ['https' . substr($url, 4)]], 'cert_until' => null],
            str_ends_with($url, '.cz/') => ['code' => $home, 'headers' => $headers, 'cert_until' => time() + 60 * 86400],
            default => ['code' => $hidden, 'headers' => [], 'cert_until' => null],
        };
        $r = sken_web($site($good), 'a.cz', 'b.cz');
        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['findings']);
        $bad = ['content-security-policy' => ["script-src 'self' 'unsafe-inline'"], 'set-cookie' => ['svj_session=a; path=/']] + $good;
        $titles = array_column(sken_web($site($bad), 'a.cz', 'a.cz')['findings'], 'title');
        $this->assertContains('Slabá nebo chybějící ochrana proti cizím skriptům (CSP)', $titles);
        $this->assertContains('Web jde vložit do cizí stránky', $titles);
        $this->assertContains('Cookie přihlášení nemá všechny ochrany', $titles);
        $this->assertCount(count(SKEN_HIDDEN), sken_web($site($good, 200), 'a.cz', 'b.cz')['findings']);
        $this->assertFalse(sken_web($site($good, 404, 503), 'a.cz', 'b.cz')['ok'], 'výpadek není čistý výsledek');
    }
}
