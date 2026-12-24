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
        foreach (['layout.php', 'platform/site_layout.php'] as $f) {   // konzole má levé menu jako administrace domu (testConsoleShell)
            $s = (string) file_get_contents($root . $f);
            $this->assertStringContainsString('class="site-nav" id="hlavni-menu"', $s, $f);
            $this->assertMatchesRegularExpression('~<button class="nav-toggle"[^>]*aria-controls="hlavni-menu"~', $s, $f);
            $this->assertLessThan(strpos($s, 'class="site-nav"'), strpos($s, 'class="nav-toggle"'), "$f: toggle before menu");
            $checked++;
        }
        $this->assertSame(2, $checked);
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

    /** Konzole (12/2026): levé menu s oblastmi jako administrace domu; každá stránka má v menu právě jedno místo. */
    public function testConsoleShell(): void
    {
        $root = dirname(__DIR__, 2);
        $s = (string) file_get_contents($root . '/app/views/platform/layout.php');
        foreach (['class="admin-top"', 'class="admin-shell"', 'class="admin-nav"', 'class="admin-crumbs"', "_app_nav_pro.php'", "asset('ds-app.css')", 'page_back_button(', 'popovertarget="app-nastaveni"'] as $k) {
            $this->assertStringContainsString($k, $s, $k);
        }
        $this->assertStringNotContainsString('console-tabs', $s, 'bez druhé řady záložek');
        $this->assertSame(['prehled', 'zakaznici', 'obchod', 'podpora', 'obsah', 'provoz', 'statistiky', 'projekty'], array_keys(CONSOLE_AREAS));
        $hrefs = [];
        foreach (CONSOLE_AREAS as [, $icon, $items]) {
            $this->assertNotSame('', icon($icon), $icon);
            foreach ($items as $it) {
                $hrefs[] = $it[0];
            }
        }
        $this->assertSame(count($hrefs), count(array_unique($hrefs)), 'žádná stránka dvakrát');
        foreach (['/prehled', '/', '/priprava', '/partneri', '/obchod', '/platby', '/kredit', '/hlaseni', '/zarizeni', '/navrhy', '/pristup-ai', '/legislativa', '/rejstriky', '/sms', '/provoz', '/pomale', '/zaznamy', '/navstevnost', '/zajem', '/vyuziti', '/ucet', '/kompas-sprava', '/nastaveni', '/cenik-edice'] as $p) {
            $this->assertContains($p, $hrefs, $p . ' je v menu');
        }
        $cur = fn(string $p) => console_current($p)[0] . ' ' . console_current($p)[1][0];
        $this->assertSame('zakaznici /', $cur('/svj/tabor'), 'detail webu patří k Webům domů');
        $this->assertSame('zakaznici /', $cur('/'));
        $this->assertSame('obchod /platby', $cur('/platby/5/doklad'));
        $this->assertSame('podpora /hlaseni', $cur('/hlaseni/12'));
        $this->assertSame('provoz /nastaveni', $cur('/nastaveni'));
        $this->assertSame('provoz /nastaveni', $cur('/nastaveni/export'));
        $this->assertSame('obchod /cenik-edice', $cur('/cenik-edice'));
        $this->assertSame('prehled /prehled', $cur('/neco-jineho'));
        $this->assertTrue(console_item_active(['/', 'Weby domů', ['/svj'], '', ''], '/svj/nove'));
        $this->assertFalse(console_item_active(['/', 'Weby domů', ['/svj'], '', ''], '/partneri'), '„/“ není předpona všeho');
        $head = (string) file_get_contents($root . '/app/views/platform/_stats_head.php');
        $this->assertStringNotContainsString('admin-tabs', $head, 'Statistiky bez vlastní řady záložek');
        foreach (['app/views/ext/navstevnost/console.php', 'app/views/platform/interest.php', 'app/views/platform/usage.php', 'app/views/platform/log.php'] as $view) {
            $this->assertStringContainsString('_stats_head.php', (string) file_get_contents($root . '/' . $view), $view . ' má společnou hlavičku Statistik');
        }
    }

    /** Konzole → Přehled: co čeká na Vás a čísla služby. */
    public function testConsoleOverview(): void
    {
        $d = console_overview();
        foreach (['waiting', 'numbers', 'latest', 'version', 'maint', 'live'] as $k) {
            $this->assertArrayHasKey($k, $d);
        }
        foreach ($d['waiting'] as [$n, $what, $href]) {
            $this->assertGreaterThan(0, $n);
            $this->assertStringStartsWith('/', $href);
        }
        extract($d);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/overview.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>Přehled</h1>', $html);
        $this->assertStringContainsString('Čeká na Vás', $html);
        $this->assertStringContainsString('Weby domů', $html);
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

    /**
     * Stránka „Zvažujeme“ (např. Bankovní identita) patří k Předplatnému – Zvažujeme už není samostatná položka menu (12/2026).
     * Rok výboru je vlastní záložka, Co je potřeba se na něm nezvýrazní.
     */
    public function testPlannedFeaturePageDoesNotHighlightSubscription(): void
    {
        $this->assertTrue(admin_nav_active('/admin/predplatne', '/admin/predplatne/funkce/bankid'));
        $this->assertFalse(admin_nav_active('/admin/autopilot', '/admin/autopilot/rok'));
        $this->assertTrue(admin_nav_active('/admin/autopilot/rok', '/admin/autopilot/rok'));
        $this->assertTrue(admin_nav_active('/admin/autopilot', '/admin/autopilot/email'));
        $this->assertTrue(admin_nav_active('/admin/predplatne', '/admin/predplatne'));
        $this->assertTrue(admin_nav_active('/admin/predplatne', '/admin/predplatne/objednavka'));
        $this->assertTrue(admin_nav_active('/admin/shromazdeni', '/admin/terminy/5/prezence-na-miste'));
        $this->assertFalse(admin_nav_active('/admin/terminy', '/admin/terminy/5/prezence-na-miste'));
        $this->assertTrue(admin_nav_active('/admin/rezervace', '/admin/prostory/3'));
        $this->assertFalse(admin_nav_active('/admin', '/admin/platby'));
    }

    /** Úklid menu (12/2026): Plán oprav v Technické správě vedle Revizí, Předplatné v Nastavení vedle Kreditu služeb. */
    public function testRepairPlanAndSubscriptionPlacement(): void
    {
        $this->assertSame('technika', admin_area_of('/admin/plan-oprav'));
        $this->assertNotContains('/admin/plan-oprav', ADMIN_AREAS['finance'][2]);
        $t = ADMIN_AREAS['technika'][2];
        $this->assertSame(array_search('/admin/cinnosti', $t, true) + 1, array_search('/admin/plan-oprav', $t, true), 'hned za Revizemi a údržbou');
        $hubs = array_column(ADMIN_HUBS, 1, 0);
        $this->assertArrayNotHasKey('Výdaje a fond oprav', $hubs);
        foreach ($hubs as $members) {
            $this->assertNotContains('/admin/plan-oprav', $members, 'Plán oprav je samostatná položka');
        }
        $this->assertSame(['/admin/predplatne', '/admin/kredit'], $hubs['Předplatné a kredit']);
        $this->assertSame('nastaveni', admin_area_of('/admin/predplatne'));
        $this->assertSame('nastaveni', admin_area_of('/admin/predplatne/funkce/katastr'));
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString("if (\$billing['mode'] !== 'free' || (function_exists('plan_managed') && plan_managed())) {\n    \$adminNav['/admin/predplatne'] = 'Předplatné';", $layout, 'Předplatné je v menu i v edici Zdarma');
        $this->assertSame(['/admin/napoveda', '/admin/novinky'], $hubs['Nápověda a novinky']);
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
        $this->assertStringNotContainsString('admin-planned', $layout);
        $this->assertStringNotContainsString('Zvažujeme', $layout, 'Zvažujeme je jen na stránce Předplatné, ne v menu (12/2026)');
    }
    /** Premium: napojení na Fio banku je vidět v úvodu i ve srovnání edic. */
    public function testFioMentionedForPremium(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('napojení na Fio banku', (string) file_get_contents($root . '/app/views/platform/landing.php'));
        $this->assertStringContainsString('Napojení na Fio banku', (string) file_get_contents($root . '/app/views/platform/_editions.php'));
    }


    /** Administrace domu má vlastní rám: lištu bez menu obyvatel, oblasti podle práce výboru, rozbalenou jen tu aktuální, a spodní lištu na telefonu (12/2026). */
    public function testAdminShellAreas(): void
    {
        $this->assertSame(['prehled', 'lide', 'finance', 'technika', 'rozhodovani', 'komunikace', 'nastaveni'], array_keys(ADMIN_AREAS));
        $seen = [];
        foreach (ADMIN_AREAS as $key => [$label, $iconName, $hrefs]) {
            $this->assertNotSame('', icon($iconName), $key);
            foreach ($hrefs as $h) {
                $this->assertNotContains($h, $seen, "$h je jen v jedné oblasti");
                $seen[] = $h;
            }
        }
        // Každá položka menu (základ i moduly) patří do některé oblasti; části jedné skupiny záložek do stejné oblasti.
        foreach (array_merge(array_keys(ADMIN_NAV_BASE), array_keys($GLOBALS['EXT_ADMIN_NAV'])) as $h) {
            $this->assertNotSame('', admin_area_of($h), $h);
        }
        foreach (ADMIN_HUBS as [$label, $members]) {
            $this->assertCount(1, array_unique(array_map('admin_area_of', $members)), "$label je celé v jedné oblasti");
        }
        $this->assertSame('finance', admin_area_of('/admin/banka'));
        $this->assertSame('technika', admin_area_of('/admin/revize'));
        $this->assertSame('rozhodovani', admin_area_of('/admin/shromazdeni'));
        $this->assertSame('nastaveni', admin_area_of('/admin/neznama-stranka-modulu'));
        $this->loginAs('admin');
        $GLOBALS['PATH'] = '/admin/revize';
        $content = '<p>obsah</p>';
        $title = 'Test';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/layout.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<header class="admin-top">', $html);
        $this->assertStringNotContainsString('id="hlavni-menu"', $html, 'v administraci není menu obyvatel');
        $this->assertSame(1, substr_count($html, 'admin-area" open') + substr_count($html, 'admin-area-technika" open'), 'rozbalená jen aktuální oblast');
        $this->assertStringContainsString('admin-area-technika" open', $html);
        $this->assertStringContainsString('<nav class="app-bar"', $html);
    }

    /** Partnerský portál: skupiny podle práce firmy se záložkami, stejný rám jako konzole; z domu vede cesta zpět do portálu (12/2026). */
    public function testPartnerPortalGroups(): void
    {
        $root = dirname(__DIR__, 2);
        $s = (string) file_get_contents($root . '/app/views/partner/layout.php');
        foreach (['class="admin-top"', 'class="admin-shell"', 'class="admin-nav"', 'class="admin-crumbs"', "_app_nav_pro.php'", "asset('ds-app.css')", 'page_back_button(', 'popovertarget="app-nastaveni"'] as $k) {
            $this->assertStringContainsString($k, $s, $k);
        }
        $this->assertStringNotContainsString('console-tabs', $s, 'bez druhé řady záložek');
        $this->assertSame(['prehled', 'domy', 'hromadne', 'fakturace', 'firma'], array_keys(PARTNER_AREAS));
        $hrefs = [];
        foreach (partner_areas() as [, $icon, $items]) {
            $this->assertNotSame('', icon($icon), $icon);
            foreach ($items as $it) {
                $hrefs[] = $it[0];
            }
        }
        $this->assertSame(count($hrefs), count(array_unique($hrefs)), 'žádná stránka dvakrát');
        foreach (['/prehled', '/', '/hlaseni', '/zadosti', '/kalendar', '/hromadne', '/sablony', '/fakturace', '/fakturace/svj', '/firma', '/tym', '/ucet'] as $p) {
            $this->assertContains($p, $hrefs, $p . ' je v menu');
        }
        $cur = fn(string $p) => partner_current($p)[0] . ' ' . partner_current($p)[1][0];
        $this->assertSame('domy /', $cur('/domy/novy'));
        $this->assertSame('fakturace /fakturace/svj', $cur('/fakturace/svj/5'), 'konkrétnější adresa před /fakturace');
        $this->assertSame('fakturace /fakturace', $cur('/fakturace/doklad/3'));
        $this->assertSame('prehled /prehled', $cur('/neco'));
        $this->assertStringNotContainsString('console_item_active($it, $path)', $s, 'v menu je zvýrazněná jen jedna položka (ta, kterou vybere partner_current)');
        $this->assertStringNotContainsString('console_item_active($it, $path)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/layout.php'));
        $this->assertStringContainsString('class="in-admin pro-shell"', $s);
        $this->assertStringContainsString('class="in-admin pro-shell"', (string) file_get_contents($root . '/app/views/platform/layout.php'));
        $this->assertStringContainsString("platform_url('/partner/')) ?>\"><?= icon('arrow') ?><span>Domy partnera</span>", (string) file_get_contents($root . '/app/views/layout.php'));
    }

    public function testAdminPhoneBarFixes(): void
    {
        $root = dirname(__DIR__, 2);
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('body.in-admin .asst, body.in-admin .to-top', $css, 'asistent nesmí zakrývat spodní lištu');
        $this->assertStringContainsString('.admin-top-links svg { width: 20px; height: 20px; min-width: 20px;', $css, 'ikony v horní liště se na telefonu nesmí zmenšit');
        $layout = (string) file_get_contents($root . '/app/views/layout.php');
        $this->assertStringNotContainsString('class="admin-toggle"', $layout, 'pruh s menu nahradila spodní lišta (MobilniNavigaceTest)');
    }

    public function testAssistantCloseVisibleOnPhoneAdmin(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('body.in-admin .asst.is-open { bottom: max(.75rem, env(safe-area-inset-bottom)); }', $css, 'otevřený asistent nesmí vyjet nad obrazovku');
    }

    /** Ceny pro zákazníky (katastr, exekuce) se mění jen v Nastavení → Ceník; Katastr a rejstříky má jen náklady (12/2026). */
    public function testCustomerPricesOnlyInSettings(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/ext/rejstriky/console.php');
        $this->assertStringContainsString("if (!str_starts_with(\$key, 'rej_cost_')) { continue; }", $v);
        $this->assertStringContainsString("/cenik-edice#kredit", $v);
        $this->assertStringContainsString("if (!str_starts_with(\$key, 'rej_cost_')) {", (string) file_get_contents($root . '/app/ext/console_rejstriky.php'));
    }

    /** Tlačítko oblasti ve spodní liště konzole vede tam, kde něco čeká – ne na prázdnou první stránku (hlášení provozovatele 12/2026). */
    public function testConsoleDockLeadsToPageWithWaitingItems(): void
    {
        $this->assertSame('/hlaseni', console_dock_target('podpora', []));
        $this->assertSame('/zarizeni', console_dock_target('podpora', ['reports' => 0, 'todo' => 9, 'proposals' => 2]));
        $this->assertSame('/hlaseni', console_dock_target('podpora', ['reports' => 1, 'todo' => 9]));
        $this->assertSame('/agenti', console_dock_target('podpora', ['agents' => 1]));
        $this->assertStringContainsString('console_dock_target($ak, $counts)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/layout.php'));
    }

    /** Konzole a portál mají na telefonu stejnou navigaci jako web domu; staré menu tam nezůstalo (rozhodnutí provozovatele 24. 12. 2026). */
    public function testProShellSharesPhoneNavigation(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['assets/app.js', 'assets/style.css', 'assets/ds-admin.css', 'app/views/platform/layout.php', 'app/views/partner/layout.php'] as $f) {
            $s = (string) file_get_contents($root . '/' . $f);
            foreach (['admin-dock', 'admin-toggle', 'admin-menu-open', 'data-admin-brand-menu'] as $old) {
                $this->assertStringNotContainsString($old, $s, $f . ': ' . $old);
            }
        }
        $areas = array_map(fn($a) => [$a[0], $a[1], array_map(fn($i) => [$i[0], $i[1], $i[0] === '/zarizeni' ? 4 : 0], $a[2]), $a[0] === 'Podpora a vývoj' ? 4 : 0], CONSOLE_AREAS);
        $pro = ['areas' => $areas, 'dock' => ['prehled' => ['Přehled', '/prehled'], 'podpora' => ['Podpora', '/zarizeni']], 'current' => 'podpora', 'page' => '/hlaseni', 'account' => ['Jan <b>', 'Můj účet'], 'links' => [], 'create' => CONSOLE_CREATE];
        $content = pro_area_pick('<div class="page"><header class="page-head"><h1>Hlášení</h1></header></div>', $pro);
        $this->assertStringContainsString('popovertarget="app-oblast"', $content);
        $this->assertStringContainsString('app-n', $content, 'šipka řekne, že na jiné stránce oblasti něco čeká');
        ob_start();
        require $root . '/app/views/_app_nav_pro.php';
        $html = (string) ob_get_clean();
        foreach (['app-novy', 'app-vse', 'app-oblast', 'app-hledat', 'app-nastaveni'] as $id) {
            $this->assertSame(1, substr_count($html, 'id="' . $id . '" popover'), $id);
        }
        $vse = substr($html, (int) strpos($html, 'id="app-vse"'), (int) strpos($html, 'id="app-oblast"') - (int) strpos($html, 'id="app-vse"'));
        foreach (CONSOLE_AREAS as [, , $items]) {
            foreach ($items as $it) {
                $this->assertStringContainsString('href="' . url($it[0]) . '"', $vse, $it[1] . ' je pod Vše');
            }
        }
        $this->assertSame(1, substr_count($vse, 'aria-current="page"'));
        $this->assertStringContainsString('name="_csrf"', $html, 'odhlášení je chráněné');
        $this->assertStringContainsString('Jan &lt;b&gt;', $html);
        foreach ([[CONSOLE_DOCK, CONSOLE_AREAS], [PARTNER_DOCK, PARTNER_AREAS]] as [$dock, $all]) {
            $this->assertCount(3, $dock, 'lišta má pět míst: tři oblasti, + a Vše');
            $this->assertSame([], array_diff_key($dock, $all));
        }
    }

    public function testRightAlignedColumnHeaderIsRightAligned(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.table th.t-actions, .table th.t-num { text-align: right; }', $css);
    }

    /** Nové společenství v konzoli: formulář nenabízí naplnění obsahem cizího domu a web vzniká prázdný. */
    public function testNewHouseFormDoesNotOfferAnotherHousesContent(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringNotContainsString('seed_tabor', (string) file_get_contents($root . '/app/views/platform/tenant_form.php'));
        $console = (string) file_get_contents($root . '/app/platform_console.php');
        $this->assertStringNotContainsString('seed_tabor', $console);
        $this->assertStringNotContainsString("=== 'tabor'", $console);
    }
}
