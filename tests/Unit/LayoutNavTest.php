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

    /** Konzole: 5 skupin nahoře (Společenství, Obchod, Úkoly, Statistiky, Nastavení), každá se záložkami; bez „Další“ (12/2026). */
    public function testConsoleMenuHasMoreDropdown(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/layout.php');
        $this->assertStringNotContainsString('<summary>Další</summary>', $s);
        $this->assertSame(1, preg_match('~\$consoleGroups = \[(.*?)\n      \];~s', $s, $m));
        $this->assertSame(5, preg_match_all("~^          \['([^']+)', \[~m", $m[1], $g));
        $this->assertSame(['Společenství', 'Obchod', 'Úkoly', 'Statistiky', 'Nastavení'], $g[1]);
        foreach (['/navstevnost', '/kredit', '/rejstriky', '/legislativa', '/hlaseni', '/zarizeni', '/navrhy', '/priprava', '/partneri', '/provoz', '/sms', '/pristup-ai', '/kompas-sprava', '/platby'] as $p) {
            $this->assertStringContainsString("['" . $p . "'", $m[1], $p . ' still reachable');
        }
        $this->assertMatchesRegularExpression("~\['Úkoly', \[\['/hlaseni', 'Hlášení'~", $m[1], 'Hlášení pod Úkoly');
        $this->assertMatchesRegularExpression("~\['Obchod', \[.*'/priprava', 'Příprava webů'~", $m[1], 'Příprava webů pod Obchodem');
        $this->assertStringContainsString("['/nastaveni#ceny', 'Ceník'", $m[1]);
        $this->assertStringContainsString('console-tabs', $s, 'záložky skupiny pod hlavičkou');
        $this->assertStringContainsString("['/navstevnost', 'Statistiky'", $s);
        $head = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_stats_head.php');
        $this->assertStringContainsString("'/navstevnost' => 'Návštěvnost webu', '/zajem' => 'Zájem o funkce', '/vyuziti' => 'Využití funkcí', '/zaznamy' => 'Záznamy'", $head);
        foreach (['app/views/ext/navstevnost/console.php', 'app/views/platform/interest.php', 'app/views/platform/usage.php', 'app/views/platform/log.php'] as $view) {
            $this->assertStringContainsString('_stats_head.php', (string) file_get_contents(dirname(__DIR__, 2) . '/' . $view), $view . ' má společnou hlavičku Statistik');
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
        $this->assertContains('/admin/sms', array_column(ADMIN_HUBS, 1, 0)['E-maily']);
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

    /** Hledání najde stránky administrace (i podle slov mimo název) a nápovědu; menu má pole pro hledání (12/2026). */
    public function testAdminPagesAreSearchable(): void
    {
        $pages = admin_search_pages();
        $this->assertArrayHasKey('/admin/banka', $pages);
        $this->assertStringContainsString('fio', $pages['/admin/banka'][1]);
        $this->assertStringContainsString('Agenda výboru', $pages['/admin/predani'][1], 'název spojené položky jako slovo');
        $this->loginAs('admin');
        $g = site_search('banka');
        $this->assertSame('administrace', array_key_first($g), 'stránky administrace jsou ve výsledcích první');
        $this->assertContains('/admin/banka', array_column($g['administrace'][1], 1));
        $g = site_search('tisk');
        $this->assertContains('/admin/tisk', array_column($g['administrace'][1], 1));
        $this->loginAs('resident');
        $this->assertArrayNotHasKey('administrace', site_search('banka'), 'obyvatel stránky administrace nenajde');
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString('data-admin-find', $layout);
        $this->assertStringContainsString("[data-admin-find]", (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'));
        $this->assertStringContainsString('<details class="admin-group admin-planned"', $layout, 'Připravujeme je sbalené');
    }
    /** Premium: napojení na Fio banku je vidět v úvodu i ve srovnání edic. */
    public function testFioMentionedForPremium(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('napojení na Fio banku', (string) file_get_contents($root . '/app/views/platform/landing.php'));
        $this->assertStringContainsString('Napojení na Fio banku', (string) file_get_contents($root . '/app/views/platform/_editions.php'));
    }

}
