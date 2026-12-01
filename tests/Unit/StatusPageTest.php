<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #9: stránka Stav služby, security.txt a úkol pro nezávislé hlídání dostupnosti. */
final class StatusPageTest extends TestCase
{
    public function testSecurityTxt(): void
    {
        $t = security_txt();
        $this->assertMatchesRegularExpression('~^Contact: ~m', $t);
        $this->assertMatchesRegularExpression('~^Expires: \d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$~m', $t);
        $this->assertGreaterThan(time() + 300 * 86400, strtotime(preg_replace('~^.*Expires: (\S+).*$~s', '$1', $t)));
        $this->assertStringContainsString('Preferred-Languages: cs, en', $t);
    }

    public function testPageAndMonitorTask(): void
    {
        $old = pset('status_monitor_url');
        try {
            pset_save('status_monitor_url', '');
            $this->assertFalse(operator_todo()['monitor']['ready']);
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/stav/page.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('99,5 %', $html);
            $this->assertStringContainsString('připravujeme', $html, 'bez měření nic nevymýšlíme');
            pset_save('status_monitor_url', 'https://stats.example.test/abc');
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/stav/page.php';
            $this->assertStringContainsString('https://stats.example.test/abc', (string) ob_get_clean());
            $this->assertTrue(operator_todo()['monitor']['ready']);
        } finally {
            pset_save('status_monitor_url', $old);
        }
        $this->assertContains('stav', PLATFORM_PATHS);
        $this->assertArrayHasKey('/stav', PLATFORM_SEO_PAGES);
    }
}
