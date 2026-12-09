<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Diagnostika rychlosti (app/slowlog_lib.php, /cron/<klíč>/pomale): výpis do veřejného GitHubu bez adres domů. */
final class SlowLogReportTest extends TestCase
{
    public function testReportHidesHouseAddressesAndFiltersByTime(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'slow');
        $now = strtotime('2026-12-09 09:00:00');
        $t = [['start', $now - 3600 - 16.0], ['lib', $now - 3600 - 15.8], ['render', $now - 3600 - 0.2]];
        slow_log_write((string) slow_log_line($t, $now - 3600.0, 'GET', '/aktuality/123', 'zahradni-12'), $file);
        slow_log_write((string) slow_log_line([['start', $now - 4.0]], (float) $now, 'GET', '/', ''), $file);
        slow_log_write((string) slow_log_line([['start', $now - 80 * 3600 - 5.0]], $now - 80 * 3600.0, 'GET', '/stare', ''), $file);
        $r = slow_log_report(48, $file, $now);
        @unlink($file);
        $this->assertStringContainsString(': 2', strtok($r, "\n"), 'jen posledních 48 h');
        $this->assertStringNotContainsString('zahradni', $r, 'adresa domu do veřejného výpisu nepatří');
        $this->assertStringContainsString("web domu\tGET\t/aktuality/N", $r);
        $this->assertStringContainsString('hlavní web', $r);
        $this->assertStringContainsString('lib=', $r, 'fáze požadavku zůstávají');
        $this->assertStringNotContainsString('/stare', $r);
        $this->assertStringContainsString('Po hodinách: 12-09 08:00 1×', $r);
    }

    public function testEmptyReportSaysDelayIsOutsidePhp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'slow');
        $r = slow_log_report(48, $file);
        @unlink($file);
        $this->assertStringContainsString('mimo PHP', $r);
    }

    public function testEndpointRequiresCronKey(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $at = strpos($src, '/pomale$~');
        $this->assertNotFalse($at);
        $block = substr($src, $at, 500);
        $this->assertStringContainsString('hash_equals($ck, $cronKey[1])', $block);
        $this->assertStringContainsString("\$ck === ''", $block, 'bez nastaveného klíče nic');
    }
}
