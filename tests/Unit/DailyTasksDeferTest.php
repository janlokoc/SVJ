<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * 12/2026: první návštěvník dne čekal na denní úlohy (indexace PDF, banka, rejstříky – i 10 s). S PHP-FPM se spustí až
 * po odeslání stránky; robots.txt webu domu se vyřídí hned bez celého webu.
 */
final class DailyTasksDeferTest extends TestCase
{
    public function testScheduleSkipsWhenDoneToday(): void
    {
        $orig = setting('last_daily');
        try {
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [date('Y-m-d')]);
            setting('__reset');
            $this->assertSame('', daily_tasks_schedule());
        } finally {
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$orig]);
            setting('__reset');
        }
    }

    public function testWithoutFpmRunsNowAsBefore(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            $this->markTestSkipped('běží pod FPM');
        }
        $orig = setting('last_daily');
        try {
            q("DELETE FROM settings WHERE `key` = 'last_daily'");
            q("INSERT INTO settings (`key`, value) VALUES ('ap_weekly', '0') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
            setting('__reset');
            $this->assertSame('now', daily_tasks_schedule(8, false, false), 'plánovač neběží → návštěva spustí úlohy jako dřív');
            $this->assertSame(date('Y-m-d'), val("SELECT value FROM settings WHERE `key` = 'last_daily'"));
        } finally {
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [(string) $orig]);
            setting('__reset');
        }
    }

    public function testDailyTasksReadsMarkerFromDatabase(): void
    {
        // Souběžný požadavek mezitím úlohy spustil: načtená nastavení říkají „ne“, databáze „ano“ → podruhé se nespustí.
        $orig = setting('last_daily');
        try {
            q("DELETE FROM settings WHERE `key` = 'last_daily'");
            setting('__reset');
            $this->assertNotSame(date('Y-m-d'), setting('last_daily'));   // nastavení načtená před zápisem
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', 'X') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
            q("UPDATE settings SET value = ? WHERE `key` = 'last_daily'", [date('Y-m-d')]);
            $mailsBefore = count($this->mailsSafe());
            daily_tasks();
            $this->assertCount($mailsBefore, $this->mailsSafe());
            $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/extra_lib.php');
            $this->assertStringContainsString("one(\"SELECT value FROM settings WHERE `key` = 'last_daily'\")", $src);
            $this->assertStringContainsString('session_write_close();', $src);
            $this->assertStringContainsString('fastcgi_finish_request();', $src);
        } finally {
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [(string) $orig]);
            setting('__reset');
        }
    }

    public function testTenantRobotsEarly(): void
    {
        $txt = tenant_robots_txt();
        $this->assertStringStartsWith("User-agent: *\n", $txt);
        $this->assertStringContainsString(is_staging() ? 'Disallow: /' : 'Disallow: /admin', $txt);
        $idx = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $robots = strpos($idx, "if (\$PATH === '/robots.txt') {");
        $this->assertNotFalse($robots);
        $this->assertLessThan(strpos($idx, 'session_start();'), $robots, 'robots.txt před relací a databází');
        $this->assertStringContainsString('daily_tasks_schedule();', $idx);
    }

    private function mailsSafe(): array
    {
        return method_exists($this, 'mails') ? $this->mails() : [];
    }

    public function testCronTakesMorningTasks(): void
    {
        $orig = setting('last_daily');
        try {
            q("DELETE FROM settings WHERE `key` = 'last_daily'");
            setting('__reset');
            $this->assertSame('cron', daily_tasks_schedule(7, true, false), 'ráno při běžícím plánovači návštěvník nečeká');
            $this->assertNotSame(date('Y-m-d'), val("SELECT value FROM settings WHERE `key` = 'last_daily'"), 'úlohy se nespustily');
            if (!function_exists('fastcgi_finish_request')) {
                $this->assertSame('now', daily_tasks_schedule(11, true, false), 'pojistka: do 10 h se plánovač nedostal');
                q("DELETE FROM settings WHERE `key` = 'last_daily'");
                setting('__reset');
                $this->assertSame('now', daily_tasks_schedule(5, true, true), 'požadavek plánovače úlohy spustí');
            }
        } finally {
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [(string) $orig]);
            setting('__reset');
        }
    }

    public function testCronRunIsRecorded(): void
    {
        $old = pset('cron_last');
        try {
            pset_save('cron_last', (string) (time() - 3600));
            $this->assertTrue(cron_healthy());
            pset_save('cron_last', (string) (time() - 27 * 3600));
            $this->assertFalse(cron_healthy(), 'plánovač 26 h neběžel');
        } finally {
            pset_save('cron_last', $old);
        }
        $this->assertStringContainsString("pset_save('cron_last', (string) time());", (string) file_get_contents(dirname(__DIR__, 2) . '/index.php'));
        $this->assertStringContainsString('search_index_pending(200, $indexBudget);', (string) file_get_contents(dirname(__DIR__, 2) . '/app/extra_lib.php'));
    }
}
