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

    /** Číslo a stáří procesu PHP: podle nich je na zkušebním prostředí vidět, kolik procesů hosting drží. */
    public function testProcessNoteShowsPidAndAge(): void
    {
        $this->assertSame('123-50s', php_process_note(123, ['opcache_statistics' => ['start_time' => 1000]], 1050));
        $this->assertSame('123-x', php_process_note(123, false, 1050), 'bez OPcache se stáří netvrdí');
    }
}
