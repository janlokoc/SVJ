<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Telefon (23. 12. 2026): jediná spodní lišta pro obyvatele i výbor, nabídky + / Vše / Nastavení odspodu, nic neujíždí doprava. */
final class MobilniNavigaceTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function layout(string $path, string $content = '<section class="page"><header class="page-head"><h1>Test</h1></header></section>'): string
    {
        $GLOBALS['PATH'] = $path;
        $title = 'Test';
        ob_start();
        require $this->root() . '/app/views/layout.php';
        return (string) ob_get_clean();
    }

    /** Obsah prvku s daným id až po další nabídku. */
    private function sheet(string $html, string $id): string
    {
        $i = strpos($html, '<div class="app-sheet" id="' . $id . '"');
        $this->assertNotFalse($i, "nabídka $id");
        $j = strpos($html, '<div class="app-sheet"', $i + 10);
        return substr($html, $i, ($j ?: strlen($html)) - $i);
    }

    private function bar(string $html): string
    {
        $this->assertSame(1, preg_match('~<nav class="app-bar"[^>]*>(.*?)</nav>~s', $html, $m), 'právě jedna lišta');
        return $m[1];
    }

    public function testCreateMenuFollowsHouseMenu(): void
    {
        $this->assertContains('/admin/shromazdeni/svolat', array_column(app_create('vybor', ADMIN_NAV_BASE + ['/admin/shromazdeni' => 'S']), 0));
        $this->assertNotContains('/admin/dokumenty/novy', array_column(app_create('vybor', array_diff_key(ADMIN_NAV_BASE, ['/admin/dokumenty' => 1])), 0), 'vypnutá funkce chybí');
        $this->assertSame(['/zavady'], array_column(app_create('obyvatel', ['/zavady' => 'Závady', '/aktuality' => 'Aktuality']), 0));
        $this->assertSame([], app_create('obyvatel', []));
        foreach (APP_CREATE as $items) {
            foreach ($items as [, , , , $icon]) {
                $this->assertNotSame('', icon($icon), $icon);
            }
        }
        foreach (array_merge(APP_ICONS, ['plus', 'grid', 'globe', 'building']) as $icon) {
            $this->assertNotSame('', icon($icon), $icon);
        }
    }

    public function testBoardBarAndSheets(): void
    {
        $this->loginAs('admin');
        $html = $this->layout('/admin/jednotky');
        $bar = $this->bar($html);
        foreach (['Přehled', 'Lidé', 'Finance', 'Vše'] as $label) {
            $this->assertStringContainsString('<span>' . $label . '</span>', $bar, $label);
        }
        $this->assertMatchesRegularExpression('~<a href="[^"]*/admin/uzivatele" aria-current="page">~', $bar, 'na Jednotkách svítí Lidé');
        $this->assertStringContainsString('popovertarget="app-novy"', $bar);
        $this->assertStringContainsString('href="' . url('/admin/aktuality/nova') . '"', $this->sheet($html, 'app-novy'));
        $all = $this->sheet($html, 'app-vse');
        $this->assertStringContainsString('href="' . url('/') . '">Obyvatel</a>', $all, 'přepnutí na pohled obyvatele');
        foreach (['/admin/platby', '/admin/revize', '/admin/nastaveni'] as $h) {
            $this->assertStringContainsString('href="' . url($h) . '"', $all, $h);
        }
        // Ostatní stránky oblasti otevře šipka u nadpisu, ne řada ujíždějící doprava.
        $this->assertStringContainsString('</h1><button class="app-pick" type="button" popovertarget="app-oblast"', $html);
        $this->assertStringContainsString('href="' . url('/admin/uzivatele') . '"', $this->sheet($html, 'app-oblast'));
        $this->assertStringNotContainsString('admin-dock', $html, 'stará lišta v domě není');
        $set = $this->sheet($html, 'app-nastaveni');
        foreach (['/muj-ucet', '/admin/nastaveni', '/odhlaseni'] as $h) {
            $this->assertStringContainsString('"' . url($h) . '"', $set, $h);
        }
        $this->assertStringContainsString('name="_csrf"', $set, 'odhlášení je chráněný formulář');
        $this->assertStringContainsString('data-tset="dark"', $set, 'vzhled je v Nastavení');
    }

    public function testResidentHasNoBoardLinks(): void
    {
        $this->loginAs('resident');
        $html = $this->layout('/dokumenty');
        $bar = $this->bar($html);
        foreach (['Domů', 'Dům', 'Vše'] as $label) {
            $this->assertStringContainsString('<span>' . $label . '</span>', $bar, $label);
        }
        $this->assertStringContainsString('aria-current="true"', $bar, 'Dokumenty patří pod Dům');
        $this->assertStringContainsString('href="' . url('/zavady') . '"', $this->sheet($html, 'app-novy'));
        foreach (['app-vse', 'app-nastaveni', 'app-novy', 'app-dum'] as $id) {
            $this->assertStringNotContainsString('/admin', $this->sheet($html, $id), "$id bez administrace");
        }
        $this->assertStringNotContainsString('app-pick', $html);
    }

    public function testVisitorSeesOnlyPublicPages(): void
    {
        $html = $this->layout('/');
        $this->assertStringContainsString('href="' . url('/prihlaseni') . '"', $this->bar($html));
        foreach (['id="app-vse"', 'id="app-novy"', '/muj-ucet', '/odhlaseni'] as $k) {
            $this->assertStringNotContainsString($k, $html, $k);
        }
        $this->assertStringContainsString('Přihlásit se', $this->sheet($html, 'app-nastaveni'));
    }

    /** Hlášení provozovatele z iPhonu (23. 12. 2026): rychlé akce Přehledu zůstaly vedle tlačítka + a upozornění roztrhlo barevné záhlaví. */
    public function testQuickActionsReplacedByPlusAndNoticeOnBand(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        $this->assertStringContainsString('body:has(.app-plus) :is(.dsh-actions, .btn-create,', $css);
        $this->assertMatchesRegularExpression('~\.wrap:not\(\.page\):has\(> \.flash\) \{ background: var\(--band\)~', $css);
        $plus = array_column(app_create('vybor', ADMIN_NAV_BASE), 0);
        foreach (['/admin/aktuality/nova', '/admin/zpravy/nova', '/admin/dokumenty/novy', '/admin/uzivatele/novy'] as $h) {
            $this->assertStringContainsString("'" . $h . "'", (string) file_get_contents($this->root() . '/app/views/admin/dashboard.php'), $h);
            $this->assertContains($h, $plus, 'co je na počítači v rychlých akcích, je na telefonu pod +');
        }
    }

    /** Hlášení z iPhonu (23. 12. 2026): text „Zatím žádné“ na Můj byt měl podklad karty bez odsazení a vypadal, že se nevejde. */
    public function testEmptyTextInMyFlatHasNoTightBackground(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-dum.css');
        $card = strpos($css, 'body:not(.in-admin) main .card .empty {');
        $flat = strpos($css, 'body:not(.in-admin) main .mybyt-box .empty { background: transparent; padding: 0;');
        $this->assertNotFalse($card);
        $this->assertNotFalse($flat, 'stejně silné pravidlo jako pro kartu');
        $this->assertGreaterThan($card, $flat, 'a až za ním, aby platilo');
    }

    /** Hlášení z iPhonu (23. 12. 2026): řetěz světýlek držel mezi hlavičkou a záhlavím bílý pruh. */
    public function testFestiveLightsHangOnBand(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        // Barva je pod řetězem jen na začátku stránky; při posunu by zelený pruh ležel přes bílý obsah (druhé hlášení téhož dne).
        $this->assertMatchesRegularExpression('~body:has\(> \.app-bar\) > \.festive-lights \{ position: sticky;[^}]*background: linear-gradient\(transparent 4px,[^}]*transparent 5px\)~', $css);
        $this->assertMatchesRegularExpression('~> \.demo-bar, [^{]*> main \{ border-top: 21px solid var\(--band\); \}~', $css);
    }

    /** Hlášení provozovatele 28. 12. 2026: na telefonu byla v nastavení jen první část, řadu záložek styly skrývají a nic ji nenahradilo. */
    public function testSettingsTabsHavePhonePicker(): void
    {
        require_once $this->root() . '/app/console_settings_lib.php';
        require_once $this->root() . '/app/house_settings_lib.php';
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        $this->assertMatchesRegularExpression('~body:has\(> \.app-bar\) :is\([^)]*\.admin-tabs[^)]*\) \{ display: none !important; \}~', $css);
        foreach (['nastaveni' => console_set_tabs('nastaveni'), 'cenik' => console_set_tabs('cenik'), 'dum' => house_set_tabs()] as $page => $html) {
            $this->assertStringContainsString('<button class="chips-pick" type="button" popovertarget="app-cast" data-set-pick>', $html, $page);
            $this->assertStringContainsString('<div class="app-sheet" id="app-cast" popover', $html, $page);
            preg_match_all('~data-set-tab="([^"]+)"~', $html, $tabs);
            preg_match_all('~data-set-go="([^"]+)"~', $html, $rows);
            $this->assertGreaterThan(4, count($tabs[1]), $page);
            $this->assertSame($tabs[1], $rows[1], $page . ': nabídka na telefonu má všechny části');
        }
        $js = (string) file_get_contents($this->root() . '/assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('[data-set-go]')", $js, 'výběr v nabídce přepne část');
    }

    /** Hlášení z iPhonu (23. 12. 2026): kategorie dokumentů zabraly celou obrazovku. */
    public function testManyFiltersBecomeOneRow(): void
    {
        $nav = fn(int $n, bool $cur = true) => '<nav class="chips" aria-label="Kategorie">' . implode('', array_map(fn($i) => '<a href="/d?k=' . $i . '"' . ($cur && $i === 2 ? ' aria-current="true"' : '') . '>Volba ' . $i . '</a>', range(1, $n))) . '</nav>';
        $this->assertSame($nav(4), chips_sheet($nav(4)), 'pár voleb zůstane tlačítky');
        $this->assertSame($nav(6, false), chips_sheet($nav(6, false)), 'odkazy na části stránky nejsou filtr');
        $out = chips_sheet($nav(6) . $nav(5));
        $this->assertStringContainsString('<span class="chips-pick-label">Kategorie</span><strong>Volba 2</strong>', $out);
        $this->assertSame(11, substr_count($out, 'class="app-row"'), 'nabídka má všechny volby');
        $this->assertSame(2, substr_count($out, 'aria-current="true"><span class="app-text">'), 'vybraná volba je označená');
        $this->assertStringContainsString('popovertarget="app-filtr-1"', $out);
        $this->assertStringContainsString('id="app-filtr-2"', $out);
        $this->assertSame(2, substr_count($out, 'chips-many'), 'na počítači zůstanou tlačítka');
        $this->assertStringContainsString('chips_sheet($content)', (string) file_get_contents($this->root() . '/app/views/layout.php'));
    }

    /** Rozhodnutí provozovatele 23. 12. 2026: na telefonu jediné hledání – lupa v záhlaví, žádné pole na stránkách. */
    public function testOneSearchInHeader(): void
    {
        $layout = (string) file_get_contents($this->root() . '/app/views/layout.php');
        $nav = (string) file_get_contents($this->root() . '/app/views/_app_nav.php');
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        $this->assertSame(2, substr_count($layout, 'popovertarget="app-hledat"'), 'lupa na webu i v administraci');
        $this->assertSame(1, substr_count($nav, 'type="search"'), 'v nabídkách jediné pole');
        $this->assertGreaterThan(strpos($nav, 'id="app-hledat"'), strpos($nav, 'type="search"'));
        $this->assertStringContainsString(':is(.doc-filter:not(.is-used), .table-filter, .table-tools input[type=search]) { display: none; }', $css);
        foreach (['en', 'sk', 'uk', 'vi'] as $l) {
            $this->assertNotSame('Prohledá stránky, aktuality, kontakty i text uvnitř dokumentů.', t('Prohledá stránky, aktuality, kontakty i text uvnitř dokumentů.', $l), $l);
        }
    }

    /** Hlášení provozovatele 23. 12. 2026: „+ Nová jednotka“ v záhlaví vedle tlačítka + ve spodní liště. */
    public function testPageCreateButtonsMoveUnderPlus(): void
    {
        $page = '<header class="page-head row"><h1>Jednotky</h1><span class="actions"><a class="btn btn-ghost" href="/x">Štítky</a><a class="btn" href="/admin/jednotky/nova" title="t">+ Nová jednotka</a></span></header><a class="btn" href="/y">+ Přidat první</a>';
        [$out, $items] = page_create($page);
        $this->assertSame([['/admin/jednotky/nova', 'Nová jednotka']], $items, 'jen tlačítka v záhlaví');
        $this->assertStringContainsString('<a class="btn btn-create" href="/admin/jednotky/nova" title="t">+ Nová jednotka</a>', $out);
        $this->assertSame(1, substr_count($out, 'btn-create'));
        $this->assertSame(['<h1>Bez záhlaví</h1>', []], page_create('<h1>Bez záhlaví</h1>'));
        // Sbalený formulář uvnitř stránky (hlášení 24. 12. 2026: Plán oprav, „+ Přidat opravu“) patří pod + také.
        [$out, $items] = page_create('<h1>Plán</h1><details class="card add-form" id="pridat" open><summary><strong>+ Přidat opravu</strong></summary></details>');
        $this->assertSame([['#pridat', 'Přidat opravu']], $items);
        $this->assertStringContainsString('<strong><span><span class="add-plus">+ </span>Přidat opravu</span></strong>', $out);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/app/views', \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('~/views/(admin|ext)/~', (string) $f)) {
                $src = (string) preg_replace('~<\?.*?\?>~s', '', (string) file_get_contents((string) $f));
                $this->assertCount(preg_match_all('~<summary[^>]*>\s*(?:<strong>)?\+ ~', $src), array_filter(page_create((string) preg_replace('~ data-create="[^"]*"~', '', $src))[1], fn($i) => str_starts_with($i[0], '#')), $f . ': „+ …“ v rozbalovacím formuláři potřebuje class="… add-form" a id');
            }
        }
        // Každé tlačítko „+ …“ v záhlaví má tvar, který page_create pozná – jinak by na telefonu zůstalo dvakrát.
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/app/views', \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!preg_match('~/views/(admin|ext)/~', (string) $f) || !preg_match('~<header class="page-head.*?</header>~s', (string) file_get_contents((string) $f), $h)) {
                continue;
            }
            $head = preg_replace('~<\?.*?\?>~s', 'X', $h[0]);
            $plus = preg_match_all('~>\+ ~', $head);
            $n += $plus;
            $this->assertCount($plus, page_create($head)[1], (string) $f);
        }
        $this->assertGreaterThan(12, $n);
    }

    /** Přechody mezi obrazovkami (přání provozovatele 23. 12. 2026): jen s povoleným pohybem, bez skriptu fungují také. */
    public function testScreenTransitions(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        $from = (int) strpos($css, '@media screen and (prefers-reduced-motion: no-preference) {');
        $this->assertGreaterThan(0, $from);
        $this->assertGreaterThan($from, strpos($css, '.uvitani { --u:'), 'při omezeném pohybu se uvítání neukáže');
        foreach (['app-head', 'app-lights', 'app-bar', 'app-tab', 'app-plus', 'app-sheet', 'app-title'] as $n) {
            $this->assertMatchesRegularExpression('~html:not\(\.vzhled-kruh[^{]*\{ view-transition-name: ' . $n . '; \}~', $css, $n . ' nesmí rušit kruhové odkrytí tmavého režimu');
        }
        $this->assertMatchesRegularExpression('~::view-transition-old\(root\) \{[^}]*animation: app-zmiz ~', $css, 'výchozí prolnutí sčítá barvy a pruh při přechodu problikne');
        // Zapnutí je přímo v hlavičce stránky; CSP povoluje jen jeho otisk – změna řádku bez změny otisku by přechody tiše vypnula.
        $this->assertSame(1, preg_match_all('~<style>(.*?)</style>~s', (string) file_get_contents($this->root() . '/app/views/layout.php'), $m));
        $this->assertStringContainsString('@view-transition { navigation: auto; }', $m[1][0]);
        $this->assertStringContainsString("style-src 'self' 'sha256-" . base64_encode(hash('sha256', $m[1][0], true)) . "';", (string) file_get_contents($this->root() . '/index.php'));
        $this->assertStringContainsString($m[0][0], (string) file_get_contents($this->root() . '/app/views/platform/site_layout.php'), 'web služby má tentýž řádek, a tedy i povolený otisk');
        $this->assertStringContainsString('body.lp main > :not(.ds-pruh, .area-crumbs, ', (string) file_get_contents($this->root() . '/assets/ds-sluzba.css'), 'barevné záhlaví se nesmí zprůhlednit, jinak při přechodu zbělá');
        $this->assertStringContainsString('animation: app-zmiz .3s', (string) file_get_contents($this->root() . '/assets/ds-sluzba.css'));
        $this->assertStringContainsString('threshold: 0 }', (string) file_get_contents($this->root() . '/assets/app.js'), 'vysoký prvek se musí odkrýt také');
        $this->assertStringContainsString("addEventListener('pageswap'", (string) file_get_contents($this->root() . '/assets/app.js'));
    }

    /** Uvítání po přihlášení: jen na první stránce, s jménem přihlášeného, čtečka ho přeskočí. */
    public function testWelcomeOnceAfterSignIn(): void
    {
        $layout = (string) file_get_contents($this->root() . '/app/views/layout.php');
        $this->assertStringContainsString('if ($u && !$nosigFetch && !empty($_SESSION[\'uvitani\'])): unset($_SESSION[\'uvitani\']);', $layout);
        $this->assertStringContainsString('<div class="uvitani" aria-hidden="true">', $layout);
        // Ukázka návštěvníka nezdraví jménem smyšleného účtu (hlášení 24. 12. 2026) – uvítání, úvod ani asistent.
        $this->assertMatchesRegularExpression('~\$GLOBALS\[\'DEMO\'\]\)\).{0,140}\?><\?= e\(site\(\'name\'\)\) \?><\?php else: \?>Dobrý den, ~su', $layout);
        $this->assertMatchesRegularExpression('~elseif \(empty\(\$GLOBALS\[\'DEMO\'\]\)\): \?>\s*<p class="for-me-hi">~', (string) file_get_contents($this->root() . '/app/views/home.php'));
        $this->assertStringContainsString("<?php if (!empty(\$GLOBALS['DEMO'])): ?>Zeptejte se na cokoli", (string) file_get_contents($this->root() . '/app/views/_assistant_widget.php'));
        $this->assertStringContainsString("addEventListener('load', start", (string) file_get_contents($this->root() . '/assets/app.js'), 'uvítání čeká na načtení stránky, jinak v Safari jen problikne');
        $this->assertStringContainsString("'uvitani' => 1]", (string) file_get_contents($this->root() . '/app/lib.php'));
    }

    /** Šipku zpět má jen detail nebo formulář, ke kterému se přišlo z jiné stránky – stránka z menu či záložka ne (hlášení 23. 12. 2026). */
    public function testMenuPagesHaveNoBackLink(): void
    {
        foreach (['admin/board', 'ext/doporuceni/page', 'ext/komunikace/groups', 'ext/moda/poster', 'ext/novinky/list'] as $view) {
            $this->assertDoesNotMatchRegularExpression('~<a [^>]*>← ~', (string) file_get_contents($this->root() . '/app/views/' . $view . '.php'), $view);
        }
        $this->assertStringContainsString('← E-maily', (string) file_get_contents($this->root() . '/app/views/admin/mailing_form.php'), 'formulář šipku má');
    }

    /** Hlášení provozovatele (23. 12. 2026): při přepínání záložek nadpis skákal zleva do středu a zpět. */
    public function testNarrowAdminPagesStartLeft(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/style.css');
        $this->assertStringContainsString('body.in-admin main > .wrap.narrow { margin-inline: max(1rem, (100% - 1120px) / 2) auto; }', $css);
        $this->assertStringContainsString('body.in-admin main > .wrap.narrow { margin-inline: max(2rem, (100% - 1480px) / 2) auto; }', $css);
    }

    /** Web na ploše iPhonu sahá až pod hodiny (viewport-fit=cover), hlavička i přihlášení proto musí mít odsazení (hlášení 24. 12. 2026). */
    public function testHeaderClearsStatusBar(): void
    {
        $this->assertStringContainsString('viewport-fit=cover', (string) file_get_contents($this->root() . '/app/views/layout.php'));
        $this->assertStringContainsString('body > :is(.site-header, .admin-top) { padding-top: env(safe-area-inset-top, 0px); }', (string) file_get_contents($this->root() . '/assets/ds-app.css'));
        $this->assertStringContainsString('border-top: env(safe-area-inset-top, 0px) solid', (string) file_get_contents($this->root() . '/assets/ds-login.css'));
    }

    /** „Jak přidám novou anketu na mobilu?“ (24. 12. 2026): výbor to najde pod + i na stránce obyvatel, ne jen v administraci. */
    public function testBoardCreatesFromResidentPage(): void
    {
        $nav = ADMIN_NAV_BASE + array_map(fn($i) => $i[0], $GLOBALS['EXT_ADMIN_NAV']);
        $this->assertSame([[url('/admin/ankety/nova'), 'Nová anketa']], app_create_here('/ankety', $nav));
        $this->assertSame([], app_create_here('/ankety', []), 'vypnutá funkce');
        $this->assertSame([], app_create_here('/platby', $nav));
        $routes = '';
        foreach (array_merge(glob($this->root() . '/app/routes_*.php'), glob($this->root() . '/app/ext/*.php')) as $f) {
            $routes .= file_get_contents($f);
        }
        foreach (APP_CREATE_HERE as $page => [$href, $menu, $label]) {
            [$url, $id] = explode('#', $href) + [1 => ''];
            $crud = in_array($url, ['/admin/prostory/novy', '/admin/revize/novy'], true);   // seznamy z app/routes_extra.php: "/admin/$slug/novy"
            $this->assertTrue($crud || str_contains($routes, "\$route('GET', '" . $url . "'"), $page);
            if ($id !== '') {
                $this->assertStringContainsString('id="' . $id . '" data-create="' . $label . '"', $this->allViews(), $page . ': kotva formuláře');
            }
            $this->assertArrayHasKey($menu, $nav, $page);
        }
        $this->assertStringContainsString('is_admin() ? app_create_here(', (string) file_get_contents($this->root() . '/app/views/layout.php'), 'jen správce webu');
    }

    /** Formulář, který je na stránce vidět pořád (Nové vyúčtování, Nová skupina…), nabídne + také a stránka na něj sjede. */
    public function testVisibleFormsAreUnderPlus(): void
    {
        [$out, $items] = page_create($page = '<form method="post" id="nove-album" data-create="Nové album"><h2>Nové album</h2></form>');
        $this->assertSame([['#nove-album', 'Nové album']], $items);
        $this->assertSame($page, $out);
        foreach (['Nové vyúčtování', 'Nové album', 'Nová skupina', 'Zapsat vyrozumění', 'Nahrát výpis z banky', 'Přidat webhook'] as $label) {
            $this->assertStringContainsString('data-create="' . $label . '"', $this->allViews(), $label);
        }
    }

    private function allViews(): string
    {
        static $all = '';
        if ($all === '') {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/app/views', \FilesystemIterator::SKIP_DOTS)) as $f) {
                $all .= file_get_contents((string) $f);
            }
        }
        return $all;
    }

    /** „Nevím, jak se dostat zpět tam, kde jsem byl“ (24. 12. 2026): šipka zpět je v hlavičce webu i administrace, ne jen na některých stránkách. */
    /** Hlášení 24. 12. 2026: ověření návodu a odkazy splývaly s barevným pásem záhlaví. */
    public function testNothingUnreadableInColouredHeader(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css') . file_get_contents($this->root() . '/assets/ds-dum.css');
        $this->assertSame(2, substr_count($css, '.page > .page-head a:not(.btn, .page-help-body a) { color: inherit; }'), 'každý odkaz v pásu, ne jen v úvodním odstavci');
        $art = (string) file_get_contents($this->root() . '/app/views/help/article.php');
        $this->assertGreaterThan(strpos($art, 'class="prose help-body"'), strpos($art, 'help-verified'), 'ověření je až za návodem');
        $this->assertStringContainsString("e(\$verified['note'])", $art, 'co ověřené není, v návodu zůstává');
    }

    public function testBackArrowInHeader(): void
    {
        [$out, $up] = page_back('<div class="page"><p class="crumbs no-print"><a href="/admin/ukoly">← Úkoly</a></p><h1>Úkol</h1></div>');
        $this->assertSame('/admin/ukoly', $up);
        $this->assertStringContainsString('<p class="crumbs crumbs-up no-print"><a class="zpet-up" href="/admin/ukoly">← Úkoly</a></p>', $out);
        [$out, $up] = page_back('<p class="crumbs"><a class="btn" href="/admin/revize">← Revize</a> · <a href="/admin/revize/nalezy">Nálezy</a></p>');
        $this->assertSame('/admin/revize', $up);
        $this->assertSame('<p class="crumbs"><a class="zpet-up btn" href="/admin/revize">← Revize</a><span class="zpet-up"> · </span><a href="/admin/revize/nalezy">Nálezy</a></p>', $out, 'další odkaz v řádku zůstává vidět');
        foreach (['<a href="/admin/autopilot/rok?r=2025">← 2025</a>', '<a href="' . url('/admin/vzory') . '?vse=1">← Všechny vzory</a>'] as $same) {
            $this->assertSame([$same, ''], page_back($same, '/admin/vzory'), 'listování a jiná část téže stránky zůstává');
        }
        $this->assertSame(['<h1>Přehled</h1>', ''], page_back('<h1>Přehled</h1>'));
        $this->assertStringContainsString(' hidden>', page_back_button('/admin', ''));
        $this->assertStringNotContainsString(' hidden>', page_back_button('/admin', '/admin/ukoly'));
        $this->assertStringNotContainsString('data-back', page_back_button('/admin', ''), 'data-back obsluhuje jiný skript – couvalo by se dvakrát');
        $layout = (string) file_get_contents($this->root() . '/app/views/layout.php');
        $this->assertStringContainsString("page_back_button(url('/admin'), \$backUp)", $layout);
        $this->assertStringContainsString("page_back_button(url('/'), \$backUp)", $layout);
        $this->assertStringContainsString("path(here).startsWith(last + '/')) s.splice(i, 1);", (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'), 'seznam → podrobnost podruhé: zpět na seznam');
    }

    /** Nabídka s úchytem jede za prstem; pasivní posluchač by na iPhonu gesto přenechal posouvání stránky (hlášení 23. 12. 2026). */
    public function testSheetFollowsFinger(): void
    {
        $js = (string) file_get_contents($this->root() . '/assets/app.js');
        $this->assertMatchesRegularExpression("~addEventListener\\('touchmove'.{0,900}?preventDefault\\(\\).{0,200}?translateY.{0,60}?passive: false~s", $js);
        $this->assertStringContainsString("s.addEventListener('touchcancel', end)", $js);
    }

    /** Hlášení z iPhonu (23. 12. 2026): Safari po klepnutí do malého pole přiblížilo stránku a spodní lišta zmizela; asistent měl Odeslat pod lištou. */
    public function testPhoneFieldsDoNotZoomAndAssistantIsAboveBar(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/style.css');
        $this->assertStringContainsString('{ font-size: max(16px, 1em) !important; }', $css);
        foreach (['layout', 'platform/site_layout', 'platform/layout', 'partner/layout', 'layout_bare'] as $l) {
            $this->assertStringContainsString("asset('style.css')", (string) file_get_contents($this->root() . '/app/views/' . $l . '.php'), $l . ' pravidlo pro pole načítá');
        }
        $this->assertStringContainsString('body:has(.asst.is-open) > .app-bar { visibility: hidden; }', (string) file_get_contents($this->root() . '/assets/ds-app.css'));
    }

    /** Stránky z menu mají záhlaví .page-head, jinak na telefonu chybí barevný pruh a šipka na další stránky oblasti. */
    public function testMenuPagesHavePageHead(): void
    {
        foreach (['billing', 'board'] as $v) {
            $this->assertMatchesRegularExpression('~<header class="page-head"><h1>~', (string) file_get_contents($this->root() . '/app/views/admin/' . $v . '.php'), $v);
        }
    }

    /** Přepínač upozornění je přímo v Nastavení; bez skriptu vede na postup v Můj účet. V ukázce a bez přihlášení není. */
    public function testNotificationSwitchInSettings(): void
    {
        $this->loginAs('resident');
        $set = $this->sheet($this->layout('/'), 'app-nastaveni');
        $this->assertStringContainsString('href="' . url('/muj-ucet') . '#upozorneni" role="switch" aria-checked="false" data-push-switch', $set);
        $this->assertStringContainsString('data-sub="' . url('/push/prihlasit') . '"', $set);
        $demo = $GLOBALS['DEMO'] ?? false;
        $GLOBALS['DEMO'] = true;
        $this->assertStringNotContainsString('data-push-switch', $this->layout('/'), 'ukázka nic neukládá');
        $GLOBALS['DEMO'] = $demo;
        $_SESSION = [];
        user(true);
        $this->assertStringNotContainsString('data-push-switch', $this->layout('/'));
    }

    public function testDesktopUnchangedAndScriptFallback(): void
    {
        $css = (string) file_get_contents($this->root() . '/assets/ds-app.css');
        $this->assertStringContainsString('.app-bar, .app-set, .app-pick, .chips-pick { display: none; }', $css, 'na počítači skryté');
        $this->assertStringContainsString('@media print { .app-bar', $css);
        $this->assertSame(0, preg_match('~@media \(max-width: 1000px\)~', $css), 'papír A4 je užší než 1000 px – barevné záhlaví telefonu se nesmí tisknout');
        $this->assertStringContainsString('prefers-reduced-motion: no-preference', $css);
        $js = (string) file_get_contents($this->root() . '/assets/app.js');
        $this->assertStringContainsString("!('popover' in HTMLElement.prototype)", $js, 'starší prohlížeč');
    }
}
