<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Každé rozvržení s menu (web domu, veřejný web služby, konzole, partnerský portál) má na telefonu tlačítko „Menu“ – jinak menu na úzké obrazovce nejde otevřít. */
final class LayoutNavTest extends TestCase
{
    public function testEveryLayoutWithMenuHasMobileToggle(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views/';
        $checked = 0;
        foreach (['layout.php', 'platform/layout.php', 'platform/site_layout.php', 'partner/layout.php'] as $f) {
            $s = (string) file_get_contents($root . $f);
            $this->assertStringContainsString('class="site-nav" id="hlavni-menu"', $s, $f);
            $this->assertMatchesRegularExpression('~<button class="nav-toggle"[^>]*aria-controls="hlavni-menu"~', $s, $f);
            $this->assertLessThan(strpos($s, 'class="site-nav"'), strpos($s, 'class="nav-toggle"'), "$f: toggle before menu");
            $checked++;
        }
        $this->assertSame(4, $checked);
    }

    /** Položka menu funkce v betě má výrazný štítek Beta (ne jen text v názvu). */
    public function testAdminMenuShowsBetaBadge(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString('<?php if (!$isHub && isset($adminBeta[$href])): ?> <span class="plan-tag tag-beta">Beta</span>', $s);
        $this->assertStringContainsString('<?php if (isset($adminBeta[$th])): ?> <span class="plan-tag tag-beta">Beta</span>', $s, 'beta i na záložce');
        $this->assertStringNotContainsString("' · beta'", $s);
        $this->assertStringContainsString('.admin-nav .plan-tag.tag-beta', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'));
    }

    /** Konzole: nahoře nejvýš 5 hlavních položek, ostatní pod „Další“ (menu se vejde na jeden řádek). */
    public function testConsoleMenuHasMoreDropdown(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/layout.php');
        $this->assertStringContainsString('<summary>Další</summary>', $s);
        $this->assertSame(1, preg_match('~\$consoleMain = \[(.*?)\];\n~s', $s, $m));
        $this->assertLessThanOrEqual(5, substr_count($m[1], "['/"));
        foreach (['/vyuziti', '/kredit', '/rejstriky', '/zajem', '/zaznamy'] as $p) {
            $this->assertStringContainsString("['" . $p . "'", $s, $p . ' still reachable');
        }
    }

    /** Související stránky administrace jsou v menu jedna položka a na stránce záložky (ADMIN_HUBS). */
    public function testAdminHubsShortenMenu(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString('$adminHubs = ADMIN_HUBS;', $s);
        $this->assertStringContainsString('<nav class="admin-tabs"', $s);
        $all = [];
        foreach (ADMIN_HUBS as [$label, $members]) {
            $this->assertGreaterThan(1, count($members), $label);
            foreach ($members as $m) {
                $this->assertNotContains($m, $all, "$m je jen v jedné skupině");
                $all[] = $m;
            }
        }
        $this->assertContains('/admin/sms', ADMIN_HUBS[2][1]);
        $this->assertStringContainsString('.admin-tabs a[aria-current]', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'));
    }

    /** Stránka „Připravujeme“ (např. Bankovní identita) nezvýrazní v menu i Předplatné a kredit (oprava 12/2026). */
    public function testPlannedFeaturePageDoesNotHighlightSubscription(): void
    {
        $this->assertFalse(admin_nav_active('/admin/predplatne', '/admin/predplatne/funkce/bankid'));
        $this->assertTrue(admin_nav_active('/admin/predplatne', '/admin/predplatne'));
        $this->assertTrue(admin_nav_active('/admin/predplatne', '/admin/predplatne/objednavka'));
        $this->assertTrue(admin_nav_active('/admin/shromazdeni', '/admin/terminy/5/prezence-na-miste'));
        $this->assertFalse(admin_nav_active('/admin/terminy', '/admin/terminy/5/prezence-na-miste'));
        $this->assertTrue(admin_nav_active('/admin/rezervace', '/admin/prostory/3'));
        $this->assertFalse(admin_nav_active('/admin', '/admin/platby'));
    }
}
