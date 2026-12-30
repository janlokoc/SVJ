<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Názvy v administraci (průchod použitelnosti 12/2026): položka menu a nadpis stránky říkají totéž, skupina z menu je
 * vidět nad záložkami, záznamy činnosti jsou česky a hlášky říkají, kam se věc přesunula.
 */
final class AdminNamesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Stránky 1 : 1 (položka menu nebo záložka → šablona se stálým nadpisem). Nová stránka v menu sem patří také. */
    private const PAGES = [
        '/admin' => 'admin/dashboard', '/admin/aktuality' => 'admin/posts', '/admin/dokumenty' => 'admin/documents', '/admin/zpravy' => 'admin/mailings',
        '/admin/terminy' => 'admin/events', '/admin/hlasovani' => 'admin/polls', '/admin/ankety' => 'admin/surveys', '/admin/platby' => 'admin/accounts',
        '/admin/vyveska' => 'admin/board', '/admin/kontakty' => 'admin/contacts', '/admin/jednotky' => 'admin/units', '/admin/uzivatele' => 'admin/users',
        '/admin/zavady' => 'admin/tickets', '/admin/pruvodce' => 'admin/onboarding', '/admin/napoveda' => 'help/index', '/admin/nastaveni' => 'admin/settings',
        '/admin/zaznamy' => 'admin/audit', '/admin/zaloha' => 'admin/backup', '/admin/prehled-spravy' => 'admin/house_dashboard',
        '/admin/autopilot' => 'ext/autopilot/index', '/admin/banka' => 'ext/bank/fio', '/admin/cinnosti' => 'ext/cinnosti/admin', '/admin/data-domu' => 'ext/moda/data',
        '/admin/tisk' => 'ext/moda/print_hub', '/admin/plan-oprav' => 'ext/modf/fund', '/admin/smlouvy' => 'ext/modf/contracts', '/admin/vyuctovani' => 'ext/modf/settlements',
        '/admin/opravy' => 'ext/opravy/list', '/admin/vydaje' => 'ext/vydaje/list', '/admin/preplatky' => 'ext/preplatky/page', '/admin/schuze-vyboru' => 'ext/vybor/list', '/admin/ukoly' => 'ext/ukoly/list',
        '/admin/predani' => 'ext/predani/page', '/admin/prevod' => 'ext/api/migration', '/admin/api' => 'ext/api/admin', '/admin/zadosti' => 'ext/zadosti/admin',
        '/admin/skupiny-prijemcu' => 'ext/komunikace/groups', '/admin/texty-emailu' => 'ext/komunikace/texts', '/admin/naplanovano' => 'ext/komunikace/scheduled',
        '/admin/odeslane' => 'ext/odeslane/list', '/admin/sms' => 'ext/sms/admin', '/admin/brigady' => 'ext/brigady/admin', '/admin/galerie' => 'ext/galerie/admin',
        '/admin/kredit' => 'ext/credit/admin', '/admin/rejstriky' => 'ext/rejstriky/summary', '/admin/zapis-v-rejstriku' => 'ext/orwatch/page', '/admin/stavebni-rizeni' => 'ext/stavrizeni/page', '/admin/uredni-posta' => 'ext/uredniposta/list',
        '/admin/stanovy-rozbor' => 'ext/stanovy/page', '/admin/ucetnictvi' => 'ext/ucetnictvi/admin', '/admin/preklady' => 'ext/aipreklad/list',
        '/admin/inzeraty' => 'ext/listing/admin', '/admin/nahlaseni' => 'ext/moderace/admin', '/admin/dodavatele/doporuceni' => 'ext/doporuceni/page', '/admin/novinky-legislativa' => 'ext/legislativa/admin',
        '/admin/shromazdeni' => 'ext/shromazdeni/admin_list', '/admin/shromazdeni-online' => 'ext/hybrid/settings', '/admin/rezervace' => 'admin/spaces',
    ];

    /** Evidence se společnou šablonou (admin/crud_list): nadpis je 'title' z crud_defs() v app/extra_lib.php. */
    private const CRUD_PAGES = ['odecty', 'revize', 'klice', 'dodavatele', 'ukoly'];

    private static function navLabel(string $href): ?string
    {
        return ADMIN_NAV_BASE[$href] ?? ($GLOBALS['EXT_ADMIN_NAV'][$href][0] ?? null);
    }

    private function adminLayout(string $path): string
    {
        $this->loginAs('admin');
        $GLOBALS['PATH'] = $path;
        $content = '<p>obsah</p>';
        $title = 'Test';
        ob_start();
        require self::ROOT . '/app/views/layout.php';
        return (string) ob_get_clean();
    }

    public function testMenuLabelEqualsPageHeading(): void
    {
        foreach (self::PAGES as $href => $view) {
            $label = self::navLabel($href);
            $this->assertNotNull($label, "$href je v menu administrace");
            $src = (string) file_get_contents(self::ROOT . '/app/views/' . $view . '.php');
            $this->assertSame(1, preg_match('~<h1[^>]*>(.*?)</h1>~s', $src, $m), "$view má nadpis");
            $this->assertSame($label, trim($m[1]), "$href: položka menu a nadpis stránky ($view) se liší");
        }
        // Názvy sjednocené 12/2026 (menu → dřívější nadpis): ať se stará podoba nevrátí.
        $this->assertSame('E-maily', self::navLabel('/admin/zpravy'));
        $this->assertSame('Statistiky správy', self::navLabel('/admin/prehled-spravy'));
        $this->assertSame('Nastavení webu', self::navLabel('/admin/nastaveni'));
        $this->assertSame('Záloha dat', self::navLabel('/admin/zaloha'));
        $this->assertSame('Bankovní účty', self::navLabel('/admin/banka'));
    }

    /** Průchod 12/2026: Odečty × Odečty měřidel, Revize × Revize a údržba, Shromáždění online (a hybridně), Prostory a rezervace. */
    public function testCrudPagesAndOnlineMeetingUseMenuLabelAsHeading(): void
    {
        $defs = crud_defs();
        foreach (self::CRUD_PAGES as $slug) {
            $this->assertSame(self::navLabel('/admin/' . $slug), $defs[$slug]['title'], "/admin/$slug: položka menu a nadpis evidence (crud_defs) se liší");
        }
        $this->assertStringContainsString('<h1><?= e($def[\'title\']) ?></h1>', (string) file_get_contents(self::ROOT . '/app/views/admin/crud_list.php'));
        $this->assertStringContainsString('render(\'admin/crud_list\', [\'title\' => $def[\'title\']', (string) file_get_contents(self::ROOT . '/app/routes_extra.php'));
        $this->assertSame('Odečty měřidel', self::navLabel('/admin/odecty'));
        $this->assertSame('Revize a údržba', self::navLabel('/admin/revize'));
        $this->assertSame('Shromáždění online', self::navLabel('/admin/shromazdeni-online'));
        $this->assertSame('Prostory a rezervace', self::navLabel('/admin/rezervace'));
        $this->assertStringContainsString("render('ext/hybrid/settings', ['title' => 'Shromáždění online'", (string) file_get_contents(self::ROOT . '/app/ext/routes_hybrid.php'));
        $this->assertStringContainsString("render('admin/spaces', ['title' => 'Prostory a rezervace'", (string) file_get_contents(self::ROOT . '/app/routes_extra.php'));
        // Nápověda vede k automatickému příjmu odečtů přes název z menu.
        $this->assertStringContainsString('<strong>Odečty měřidel → Dálkové odečty a import', (string) file_get_contents(self::ROOT . '/app/help/odecty-api.php'));
    }

    /** Titulek stránky v prohlížeči (title) odpovídá nadpisu u stránek, kde se názvy měnily. */
    public function testBrowserTitleMatchesHeading(): void
    {
        $routes = fn(string $f) => (string) file_get_contents(self::ROOT . '/app/' . $f);
        $this->assertStringContainsString("render('admin/mailings', ['title' => 'E-maily'", $routes('routes_admin.php'));
        $this->assertStringContainsString("render('admin/house_dashboard', ['title' => 'Statistiky správy'", $routes('routes_admin.php'));
        $this->assertStringContainsString("render('ext/cinnosti/admin', ['title' => 'Práce dodavatelů (QR)'", $routes('ext/routes_cinnosti.php'));
        $this->assertStringContainsString("render('ext/modf/fund', ['title' => 'Plán oprav a fond'", $routes('ext/routes_modf.php'));
        $this->assertStringContainsString("render('admin/join_requests', ['title' => 'Odkaz pro obyvatele a žádosti o přiřazení'", $routes('routes_join.php'));
    }

    /**
     * Název skupiny z menu („E-maily“, „Platby a účetnictví“) nese popisek záložek pro čtečky. Zvláštní štítek nad záložkami
     * už není (12/2026): opakoval drobečkovou navigaci, záložku i nadpis stránky.
     */
    public function testHubNameIsOnTabsNotRepeatedAboveThem(): void
    {
        $html = $this->adminLayout('/admin/naplanovano');
        $this->assertStringContainsString('<div class="wrap"><nav class="admin-tabs" aria-label="E-maily">', $html);
        $html = $this->adminLayout('/admin/platby');
        $this->assertStringContainsString('<nav class="admin-tabs" aria-label="Platby a účetnictví">', $html);
        $this->assertStringNotContainsString('admin-hub-name', $html);
        $css = (string) file_get_contents(self::ROOT . '/assets/style.css');
        $this->assertStringNotContainsString('.admin-hub-name', $css);
        $this->assertStringContainsString('.admin-nav, .admin-tabs,', $css, 'záložky se netisknou');
        // Drobečková navigace: oblast › položka menu (12/2026).
        $this->assertStringContainsString('<nav class="admin-crumbs" aria-label="Kde jste">', $html);
        $this->assertMatchesRegularExpression('~admin-crumbs.*>Finance</a>.*>Platby a účetnictví</span></nav>~', $html);
    }

    /** Portál správce a stránka Pro správce odkazují na stránku domu jejím dnešním názvem (Statistiky správy). */
    public function testPartnerTextsNameTheHousePageByItsCurrentName(): void
    {
        $views = dirname(__DIR__, 2) . '/app/views';
        $label = self::navLabel('/admin/prehled-spravy');
        $overview = (string) file_get_contents($views . '/partner/overview.php');
        $this->assertStringContainsString('ve své administraci (' . $label . ').', $overview);
        $this->assertStringNotContainsString('administraci (Přehled správy)', $overview);
        $this->assertStringContainsString('<h1>Přehled správy</h1>', $overview, 'stránka portálu se dál jmenuje Přehled správy');
        $managers = (string) file_get_contents($views . '/platform/for_managers.php');
        $this->assertStringContainsString('v administraci stránku ' . $label . ' s časovou osou', $managers);
        $this->assertStringNotContainsString('v administraci přehled správy', $managers);
    }

    /** „Přehled správy“ v menu otevíral stránku „Co je potřeba“; záložka se statistikami se jmenuje Statistiky správy. */
    public function testOverviewHubIsNamedAfterThePageItOpens(): void
    {
        $hubs = array_column(ADMIN_HUBS, 1, 0);
        $this->assertArrayNotHasKey('Přehled správy', $hubs);
        $this->assertSame(['/admin/autopilot', '/admin/autopilot/rok', '/admin/prehled-spravy'], $hubs['Co je potřeba'], 'Rok výboru je záložka Co je potřeba (12/2026)');
        $this->assertSame(self::navLabel('/admin/autopilot'), 'Co je potřeba');
        $html = $this->adminLayout('/admin/prehled-spravy');
        $this->assertStringContainsString('<nav class="admin-tabs" aria-label="Co je potřeba">', $html);
        $this->assertMatchesRegularExpression('~/admin/prehled-spravy" aria-current="page">Statistiky správy~', $html);
        $this->assertStringNotContainsString('>Přehled správy<', $html);
        // Hledání v administraci bere názvy z menu a skupinu přidává jako hledané slovo.
        $pages = admin_search_pages();
        $this->assertSame('Statistiky správy', $pages['/admin/prehled-spravy'][0]);
        $this->assertStringContainsString('Co je potřeba', $pages['/admin/prehled-spravy'][1]);
    }

    /** Každý kód události, který web zapisuje (audit('kod', …)), má český název; neznámý kód se ukáže aspoň čitelně. */
    public function testEveryAuditCodeHasCzechLabel(): void
    {
        $codes = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php' && preg_match_all("~\\baudit\\('([a-z0-9]+(?:_[a-z0-9]+)*)'~", (string) file_get_contents($f->getPathname()), $m)) {
                array_push($codes, ...$m[1]);
            }
        }
        $codes = array_unique($codes);
        $this->assertGreaterThan(40, count($codes));
        foreach (['api_key_revoke', 'api_key_new', 'potvrzeni_dluhy'] as $c) {
            $this->assertContains($c, $codes);
        }
        foreach ($codes as $c) {
            $this->assertArrayHasKey($c, AUDIT_LABELS, "událost „{$c}“ nemá český název v AUDIT_LABELS (app/dashboard_lib.php)");
            $this->assertDoesNotMatchRegularExpression('/[a-z]_[a-z]/', audit_label($c));
        }
        $this->assertSame('Zrušení klíče pro napojení (API)', audit_label('api_key_revoke'));
        $this->assertSame('Vystavení potvrzení o dluzích jednotky', audit_label('potvrzeni_dluhy'));
        $this->assertSame('Jiná událost (neco noveho)', audit_label('neco_noveho'));
        $this->assertSame('Úprava faktury', audit_label('Úprava faktury'), 'akce zapsané česky zůstávají');
    }

    public function testAuditDetailHidesInternalKeys(): void
    {
        $this->assertSame('Odečtová firma · oprávnění: 2', audit_detail_text('api_key_new', 'Odečtová firma · meters:write, units:read'));
        $this->assertSame('Odečtová firma · oprávnění: 1 · jen z 192.0.2.1', audit_detail_text('api_key_update', 'Odečtová firma · meters:write · jen z 192.0.2.1'));
        $this->assertSame('barvy webu: „Moře“ → „Les“; adresa domu: „A“ → „B“', audit_detail_text('Změna nastavení', 'site_look: „more“ → „les“; adresa domu: „A“ → „B“'));
        $this->assertSame('nove pole: „x“ → „y“', audit_detail_text('Změna nastavení', 'nove_pole: „x“ → „y“'), 'neznámý klíč bez podtržítek');
        $this->assertSame('Sklep 3 · jednotek: 4', audit_detail_text('Skupina příjemců upravena', 'Sklep 3 · jednotek: 4'), 'běžný text se nemění');
        // Nové záznamy o změně vzhledu se už zapisují česky.
        $this->assertSame('barvy webu', AUDIT_FIELDS['site_look']);
        $this->assertStringContainsString('moře', audit_value('more', 'site_look'));
        foreach (['house_dashboard.php' => 'audit_detail_text($e[\'what\'], $e[\'detail\'])', 'audit.php' => 'audit_label($r[\'action\'])'] as $view => $call) {
            $this->assertStringContainsString($call, (string) file_get_contents(self::ROOT . '/app/views/admin/' . $view));
        }
    }

    /** Vyřešená závada zmizí z výběru „Otevřená“: hláška řekne, kde je, a nabídne odkaz. */
    public function testSolvedTicketFlashSaysWhereItWent(): void
    {
        $this->assertSame('/admin/zavady', ticket_saved_redirect('done', '', 7));
        $f = $_SESSION['flash'];
        $this->assertSame('Uloženo – závada je vyřešená, najdete ji pod „Všechna“.', $f['msg']);
        $this->assertSame(['/admin/zavady?f=vse#z7', 'Zobrazit vyřešenou závadu'], $f['link']);
        $html = $this->adminLayout('/admin/zavady');
        $this->assertStringContainsString('najdete ji pod „Všechna“. <a href="/admin/zavady?f=vse#z7">Zobrazit vyřešenou závadu</a>', $html);
        $this->assertArrayNotHasKey('flash', $_SESSION, 'hláška se ukáže jen jednou');

        $this->assertSame('/admin/zavady?f=moje', ticket_saved_redirect('done', 'moje', 7));
        $this->assertArrayHasKey('link', $_SESSION['flash']);
        // Ve výběru „Všechna“ závada zůstává vidět, stejně jako neuzavřená v ostatních – stačí „Uloženo.“ a návrat k ní.
        $this->assertSame('/admin/zavady?f=vse#z7', ticket_saved_redirect('done', 'vse', 7));
        $this->assertSame(['msg' => 'Uloženo.', 'type' => 'ok'], $_SESSION['flash']);
        $this->assertSame('/admin/zavady#z7', ticket_saved_redirect('progress', 'cokoli', 7));
        $this->assertSame(['msg' => 'Uloženo.', 'type' => 'ok'], $_SESSION['flash']);
        unset($_SESSION['flash']);
        flash_link('/x', 'bez hlášky nic');
        $this->assertArrayNotHasKey('flash', $_SESSION);
        $this->assertStringContainsString('redirect(ticket_saved_redirect($status, post(\'f\'), $id));', (string) file_get_contents(self::ROOT . '/app/routes_admin.php'));
    }

    /** „+ Zapsat závadu“: správce použije formulář obyvatele a po uložení se vrátí do administrace. */
    public function testAdminCanRecordTicketReportedByPhone(): void
    {
        $admin = (string) file_get_contents(self::ROOT . '/app/views/admin/tickets.php');
        $this->assertStringContainsString("url('/zavady?zpet=admin')", $admin);
        $this->assertStringContainsString('+ Zapsat závadu</a>', $admin);
        $form = (string) file_get_contents(self::ROOT . '/app/views/tickets.php');
        $this->assertStringContainsString("if ((\$_GET['zpet'] ?? '') === 'admin' && is_admin()): ?><input type=\"hidden\" name=\"zpet\" value=\"admin\">", $form);
        $routes = (string) file_get_contents(self::ROOT . '/app/routes_member.php');
        $this->assertStringContainsString("\$forAdmin = post('zpet') === 'admin' && is_admin();", $routes, 'návrat do administrace jen pro správce');
        $this->assertStringContainsString("redirect('/admin/zavady#z' . \$ticketId);", $routes);
    }

    public function testJoinLinkButtonAndPageHaveTheSameName(): void
    {
        $this->assertStringContainsString('/admin/uzivatele/zadosti\') ?>">Odkaz pro obyvatele a žádosti o přiřazení<', (string) file_get_contents(self::ROOT . '/app/views/admin/users.php'));
        $this->assertStringContainsString('<h1>Odkaz pro obyvatele a žádosti o přiřazení</h1>', (string) file_get_contents(self::ROOT . '/app/views/admin/join_requests.php'));
    }

    /** Seznam návodů přepisoval $title názvem posledního článku – v záložce prohlížeče pak nebylo „Nápověda“. */
    public function testHelpIndexKeepsBrowserTitle(): void
    {
        if (!function_exists('help_visible')) {
            $route = function (): void {};   // soubor tras: trasy se jen „zaregistrují“ naprázdno
            require_once self::ROOT . '/app/routes_help.php';
        }
        $this->loginAs('admin');
        $title = 'Nápověda';
        ob_start();
        require self::ROOT . '/app/views/help/index.php';
        $html = (string) ob_get_clean();
        $this->assertSame('Nápověda', $title);
        $this->assertStringContainsString('<h1>Nápověda</h1>', $html);
        $this->assertStringContainsString(e(array_values(HELP)[0][0]), $html, 'názvy článků se dál vypisují');
    }

    /** AI není k dispozici: Překlady obsahu řeknou proč a Nastavení nenabízí „AI asistent“ do menu. */
    public function testAiPagesExplainWhyTheyAreOff(): void
    {
        $this->assertFalse(ai_available(), 'testy běží bez klíče k AI');
        $this->assertNotSame('', ai_off_reason());
        $this->assertStringStartsWith('AI na tomto webu není nastavená', ai_off_reason());
        $this->assertFalse(aif_tr_on());
        $this->assertStringStartsWith('Stránka Překlady obsahu není dostupná: ', aif_tr_off_reason());
        $this->assertStringContainsString("flash(aif_tr_off_reason(), 'error');", (string) file_get_contents(self::ROOT . '/app/ext/routes_aipreklad.php'));
        $s = (string) file_get_contents(self::ROOT . '/app/views/admin/settings.php');
        $this->assertStringContainsString("\$noAi = \$k === 'asistent' && !ai_available();", $s);
        $this->assertStringContainsString("<?= \$noAi ? ' disabled' : '' ?>", $s);
        $this->assertStringContainsString('e(ai_off_reason())', $s);
        // Vypnuté zaškrtávátko se neodesílá – dřív zapnutá část se proto posílá skrytým polem, ať ji uložení neschová.
        $this->assertStringContainsString('<?php if ($noAi && feature_on($k)): ?><input type="hidden" name="features[]" value="<?= $k ?>">', $s);
    }

    public function testBackupPageSpeaksToCommitteeNotToServerAdmin(): void
    {
        $backup = (string) file_get_contents(self::ROOT . '/app/views/admin/backup.php');
        $this->assertStringNotContainsString('restore-backup', $backup);
        $this->assertStringNotContainsString('<code>', $backup);
        $this->assertStringContainsString('Obnovu ze zálohy dělá na požádání', $backup);
        $this->assertStringContainsString("url('/admin/data-domu') ?>#export", $backup, 'rozdíl proti exportu');
        $data = (string) file_get_contents(self::ROOT . '/app/views/ext/moda/data.php');
        $this->assertStringContainsString('Obsah je stejný jako u <a href="<?= url(\'/admin/zaloha\') ?>">Zálohy dat</a>', $data);
    }

    /** „Moje hlášení“ v patičce a v Můj účet vedlo na hlášení chyb webu, ne na závady v domě. */
    public function testSupportReportsLinkIsNotConfusedWithDefects(): void
    {
        foreach (['layout.php', 'account.php'] as $view) {
            $s = (string) file_get_contents(self::ROOT . '/app/views/' . $view);
            $this->assertStringContainsString("url('/hlaseni') ?>#moje\">Moje hlášení chyb webu</a>", $s, $view);
            $this->assertStringNotContainsString('#moje">Moje hlášení</a>', $s, $view);
        }
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $this->assertNotSame('Moje hlášení chyb webu', t('Moje hlášení chyb webu', $lang), $lang);
            $this->assertNotSame(t('Moje hlášení', $lang), t('Moje hlášení chyb webu', $lang), $lang);
        }
    }

    /** Odpověď v diskuzi: návrat k nové odpovědi (kotva) a potvrzení. */
    public function testForumReplyReturnsToTheNewPost(): void
    {
        $routes = (string) file_get_contents(self::ROOT . '/app/routes_member.php');
        $this->assertStringContainsString("flash('Odpověď je přidána.');\n        redirect('/diskuze/' . \$id . '#p' . \$replyId);", $routes);
        $this->assertStringContainsString('id="p<?= (int) $p[\'id\'] ?>"', (string) file_get_contents(self::ROOT . '/app/views/thread.php'));
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $this->assertNotSame('Odpověď je přidána.', t('Odpověď je přidána.', $lang), $lang);
        }
    }
}
