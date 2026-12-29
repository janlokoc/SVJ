<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Bezpečnostní prověrka 12/2026: klíče jen pro správce, texty domu vždy ošetřené, CSV bez vzorců. */
final class BezpecnostDrobnostiTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** Vykreslí stránku administrace tak, jak ji vrátí její adresa (GET). */
    private function page(string $file, string $path): string
    {
        if (!function_exists('help_link')) {
            $route = function (): void {};
            require_once $this->root() . '/app/routes_help.php';
        }
        $handler = null;
        $route = function (string $m, string $p, callable $h) use (&$handler, $path): void {
            if ($m === 'GET' && $p === $path) {
                $handler = $h;
            }
        };
        require $this->root() . $file;
        $this->assertNotNull($handler, $path);
        $GLOBALS['LAYOUT'] = 'layout_bare';
        $GLOBALS['PATH'] = $path;
        ob_start();
        try {
            $handler();
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            unset($GLOBALS['LAYOUT']);
        }
    }

    public function testMeterKeyIsShownOnlyToAdmin(): void
    {
        $key = 'zkusebni-klic-' . bin2hex(random_bytes(8));
        q("DELETE FROM settings WHERE `key` = 'meter_api_token'");
        q("INSERT INTO settings (`key`, value) VALUES ('meter_api_token', ?)", [$key]);
        setting('__reset');
        $GLOBALS['METHOD'] = $_SERVER['REQUEST_METHOD'] = 'GET';
        $u = $this->loginAs('admin');
        $this->assertStringContainsString($key, $this->page('/app/routes_meters.php', '/admin/odecty/dalkove'));

        q("UPDATE users SET role = 'kontrola' WHERE id = ?", [$u['id']]);
        user(true);
        $this->assertTrue(is_audit());
        try {
            $html = $this->page('/app/routes_meters.php', '/admin/odecty/dalkove');
        } finally {
            unset($GLOBALS['AUDIT_READONLY']);   // kontrolní komise má web jen pro čtení, další testy zapisují
            support_lock(false);
            q("UPDATE users SET role = 'admin' WHERE id = ?", [$u['id']]);
            q("DELETE FROM settings WHERE `key` = 'meter_api_token'");
            setting('__reset');
            user(true);
        }
        $this->assertStringNotContainsString($key, $html);
        $this->assertStringContainsString('Klíč vidí jen správce webu', $html);
    }

    public function testStartPageEscapesStepSummary(): void
    {
        $src = (string) file_get_contents($this->root() . '/app/views/admin/start.php');
        preg_match_all('/<\?=(.*?)\?>/s', $src, $m);
        foreach ($m[1] as $echo) {
            if (str_contains($echo, "['summary']")) {
                $this->assertMatchesRegularExpression('/\be\(/', $echo, trim($echo));
            }
        }
        $this->assertStringContainsString("e(implode(' · '", $src);
    }

    public function testPartnerCsvNeutralizesFormulas(): void
    {
        $this->assertSame(["'=HYPERLINK(\"x\")", "'+420", "'@a", "'-1+2", '-150', 'SVJ Zahradní 12', '1200'],
            partner_csv_row(['=HYPERLINK("x")', '+420', '@a', '-1+2', -150, 'SVJ Zahradní 12', 1200]));
        $this->assertStringContainsString('fputcsv($out, partner_csv_row(', (string) file_get_contents($this->root() . '/app/partner_portal.php'));
    }

    public function testTableFilterDoesNotBuildHtmlFromPageText(): void
    {
        $this->assertStringNotContainsString("'<option value=\"\">' + c.label", (string) file_get_contents($this->root() . '/assets/app.js'));
    }
}
