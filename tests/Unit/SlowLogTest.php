<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Záznam pomalých požadavků (app/slowlog_lib.php): co zdrželo návštěvníka, bez osobních údajů. */
final class SlowLogTest extends TestCase
{
    public function testFastRequestIsNotLogged(): void
    {
        $this->assertNull(slow_log_line([['start', 100.0], ['lib', 100.1]], 102.9, 'GET', '/', 'dum'));
        $this->assertNull(slow_log_line([], 200.0, 'GET', '/', 'dum'));
    }

    public function testSlowRequestLineNamesPhasesAndBackgroundWork(): void
    {
        $line = slow_log_line([['start', 100.0], ['lib', 100.1], ['db', 100.12], ['routes', 100.4], ['stranka', 100.6]], 110.6, 'post', '/admin/kontakty/42?x=tajne', 'zahradni',
            ['fronta-emailu' => 9.96], 3.0, 'cgi-fcgi');
        $this->assertNotNull($line);
        $cols = explode("\t", (string) $line);
        $this->assertSame(['10.6 s', 'zahradni', 'POST', '/admin/kontakty/N'], array_slice($cols, 1, 4));
        $this->assertSame('lib=0.1 routes=0.3 stranka=0.2 po:fronta-emailu=10.0', $cols[5], 'fáze kratší než 0,05 s se vynechají');
        $this->assertSame('cgi-fcgi', $cols[6]);
        $this->assertStringNotContainsString('tajne', (string) $line, 'parametry adresy se nezapisují');
    }

    public function testSecretsInPathAreMasked(): void
    {
        $line = (string) slow_log_line([['start', 0.0]], 5.0, 'GET', '/cron/abcdefghijklmnop1234', '');
        $this->assertStringContainsString("\t-\tGET\t/cron/…\t", $line);
        $this->assertStringNotContainsString('abcdefghijklmnop', $line);
    }

    public function testBackgroundWorkIsTimedAndSummed(): void
    {
        unset($GLOBALS['TIMING_BG']);
        $this->assertSame(7, slow_log_bg('fronta-emailu', fn() => 7));
        slow_log_bg('fronta-emailu', fn() => null);
        $this->assertSame(['fronta-emailu'], array_keys($GLOBALS['TIMING_BG']));
        $this->assertGreaterThanOrEqual(0.0, $GLOBALS['TIMING_BG']['fronta-emailu']);
        unset($GLOBALS['TIMING_BG']);
    }

    public function testWriteTailAndTrim(): void
    {
        $f = sys_get_temp_dir() . '/slow-test-' . bin2hex(random_bytes(4)) . '.log';
        try {
            $this->assertSame([], slow_log_tail(5, $f));
            foreach ([1, 2, 3] as $i) {
                slow_log_write("2026-12-05 21:0$i:00\t$i.0 s\tdum\tGET\t/\tlib=$i.0\tcgi-fcgi", $f);
            }
            $tail = slow_log_tail(2, $f);
            $this->assertSame(['3.0 s', '2.0 s'], array_column($tail, 1), 'nejnovější první');
            file_put_contents($f, str_repeat(str_repeat('x', 99) . "\n", 2100));   // přes limit: zůstane novější polovina
            slow_log_write('posledni', $f);
            $this->assertLessThan(SLOW_LOG_MAX_BYTES, filesize($f));
            $this->assertSame('posledni', slow_log_tail(1, $f)[0][0]);
        } finally {
            @unlink($f);
        }
    }

    public function testIndexRegistersLogAndTimesBackgroundWork(): void
    {
        $root = dirname(__DIR__, 2);
        $idx = (string) file_get_contents($root . '/index.php');
        $this->assertStringContainsString('slow_log_register();', $idx);
        $this->assertStringContainsString("slow_log_bg('fronta-emailu', fn() => mailq_run())", $idx);
        $this->assertStringContainsString("slow_log_bg('preklad'", (string) file_get_contents($root . '/app/ext/aipreklad_lib.php'));
        $this->assertStringContainsString('slow_log_tail(30)', (string) file_get_contents($root . '/app/views/platform/slow.php'), 'Statistiky → Pomalé požadavky');
        $this->assertStringNotContainsString('slow_log_tail', (string) file_get_contents($root . '/app/views/ext/novinky/console.php'));
        $this->assertStringContainsString("'/pomale' => 'Pomalé požadavky'", (string) file_get_contents($root . '/app/views/platform/_stats_head.php'));
        $this->assertStringContainsString("\$PATH === '/pomale'", (string) file_get_contents($root . '/app/ext/console_novinky.php'));
    }

    /** Procesy PHP účtu: hosting jich dovolí 12, plný strop drží návštěvníka ještě před PHP (503 po 64 s). */
    public function testPhpProcessesOfTheAccountAreCounted(): void
    {
        $dir = sys_get_temp_dir() . '/svj-proc-' . bin2hex(random_bytes(4));
        $stat = fn(int $pid, string $name, int $start) => "$pid ($name) S " . implode(' ', array_fill(0, 18, '0')) . " $start 0 0";
        foreach ([11 => ['php-cgi', 90000], 12 => ['php-cgi8.4 (x)', 99000], 13 => ['bash', 100]] as $pid => [$name, $start]) {
            mkdir("$dir/$pid", 0700, true);
            file_put_contents("$dir/$pid/stat", $stat($pid, $name, $start));
        }
        file_put_contents($dir . '/uptime', '1000.50 5000.00');
        $list = php_processes($dir, (int) fileowner($dir));
        $this->assertSame([['pid' => 11, 'age' => 101], ['pid' => 12, 'age' => 11]], $list, 'jen procesy PHP, stáří od spuštění');
        $this->assertSame([], php_processes($dir, (int) fileowner($dir) + 1), 'cizí účty se nepočítají');
        $this->assertSame('2-stari-11', php_processes_note($list, 12));
        $this->assertNull(php_processes($dir . '/neni'), 'kde /proc číst nejde, nic se netvrdí');
        $this->assertSame('nelze', php_processes_note(null, 1));
        exec('rm -rf ' . escapeshellarg($dir));
    }
}
