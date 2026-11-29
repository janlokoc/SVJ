<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Přehled administrace (app/ext/prehled_lib.php, app/views/admin/_dash.php): ukazatele a karty z dat webu,
 * část bez dat se nezobrazí, chyba jedné části neshodí stránku, grafy jako SVG bez inline stylů,
 * „Příště nezobrazovat“ u upozornění (pro každého správce, s podpisem se vrátí po změně).
 */
final class AdminDashTest extends TestCase
{
    private array $ticketIds = [];

    protected function tearDown(): void
    {
        foreach ($this->ticketIds as $id) {
            q('DELETE FROM tickets WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` LIKE 'dash\\_hide\\_%' ESCAPE '\\'");
        setting('__reset');
        parent::tearDown();
    }

    public function testSectionsFromData(): void
    {
        $this->loginAs('admin');
        ticket_ready();
        foreach ([['Kape kohoutek PŘ', '2026-11-25 10:00:00', 'new'], ['Rozbité zvonky PŘ', '2026-09-01 10:00:00', 'in_progress'], ['Vyřešeno PŘ', '2026-10-02 10:00:00', 'done']] as [$s, $at, $st]) {
            q('INSERT INTO tickets (subject, body, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$s, 'x', $st, $at, $at]);
            $this->ticketIds[] = (int) db()->lastInsertId();
        }
        $d = admin_dash('2026-11-29');
        $this->assertSame('2026-11-29', $d['today']);
        $t = $d['tickets'];
        $this->assertGreaterThanOrEqual(2, $t['open']);
        $this->assertGreaterThanOrEqual(1, $t['age']['přes 30 dní'], 'stará otevřená závada');
        $this->assertCount(12, $t['series']);
        $this->assertSame('lis', end($t['series'])['label']);
        $this->assertGreaterThanOrEqual(1, end($t['series'])['a']);
        $this->assertIsArray($d['people']);
        $this->assertGreaterThan(0, $d['people']['units']);
        $this->assertLessThanOrEqual($d['people']['units'], $d['people']['covered']);
        $this->assertIsArray($d['revize']);
        $this->assertIsArray($d['comms']);
        $this->assertNull($d['ai'], 'bez AI na webu karta AI není');
    }

    public function testBrokenSectionDoesNotBreakPage(): void
    {
        $log = ini_set('error_log', '/dev/null');
        $this->assertNull(dash_try(function () { throw new \RuntimeException('tabulka chybí'); }));
        ini_set('error_log', (string) $log);
        $this->assertSame(5, dash_try(fn() => 5));
    }

    public function testSvgChartsWithoutInlineStyles(): void
    {
        $svg = dash_bars_svg([['label' => 'led', 'a' => 100, 'b' => 50], ['label' => 'úno', 'a' => 100, 'b' => 0]], 'Platby', fn($v) => dash_czk((float) $v));
        $this->assertStringContainsString('role="img" aria-label="Platby"', $svg);
        $this->assertSame(4, substr_count($svg, '<rect class="dsh-bar'));
        $this->assertStringContainsString('<title>led: 50' . "\u{a0}" . 'Kč</title>', $svg);
        $this->assertStringNotContainsString('style=', $svg, 'CSP: žádné inline styly');
        $this->assertStringNotContainsString('style=', dash_meter_svg(42, 'Účast'));
        $this->assertSame('1,84' . "\u{a0}mil.\u{a0}Kč", dash_czk(1840000));
        $this->assertSame(['2026-10' => 'říj', '2026-11' => 'lis'], dash_months(2, '2026-11-29'));
    }

    public function testDashboardRenders(): void
    {
        $this->loginAs('admin');
        $dash = admin_dash();
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/admin/_dash.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('class="dsh-kpis"', $html);
        $this->assertStringContainsString('Otevřené závady', $html);
        $this->assertStringContainsString('Jednotky na webu', $html);
        $this->assertStringNotContainsString('style="', $html);
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/dashboard.php');
        $this->assertStringContainsString("require __DIR__ . '/_dash.php'", $view);
        $this->assertStringContainsString("dash_hide_form('2fa')", $view);
        $this->assertStringContainsString("dash_hide_form('revize', \$revSig)", $view);
    }

    public function testHideNoticePerAdminAndBackOnChange(): void
    {
        $this->loginAs('admin');
        $this->assertFalse(dash_hidden('2fa'));
        dash_hide('2fa');
        $this->assertTrue(dash_hidden('2fa'));
        dash_hide('revize', md5('5:2026-12-10'));
        $this->assertTrue(dash_hidden('revize', '5:2026-12-10'));
        $this->assertFalse(dash_hidden('revize', '5:2026-12-10|6:2026-12-16'), 'nová revize = upozornění se vrátí');
        $form = dash_hide_form('revize', 'x');
        $this->assertStringContainsString('Příště nezobrazovat', $form);
        $this->assertStringContainsString('value="' . md5('x') . '"', $form);
        $this->assertStringContainsString('name="_csrf"', $form);
    }
}
