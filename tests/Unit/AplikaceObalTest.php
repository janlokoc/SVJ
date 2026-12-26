<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Web v aplikaci pro iPhone (app/ext/app_shell_lib.php): pozná se podle User-Agentu, chová se jako web z plochy
 * a nenabízí předplatné, kredit ani ceník (pravidla App Store). V prohlížeči a na Androidu se nic nemění.
 */
final class AplikaceObalTest extends TestCase
{
    private const SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
    private const IOS = self::SAFARI . ' SpolecnyWebApp/1.0 (ios)';
    /** Odkaz (nebo formulář) na nákup či ceník. */
    private const SHOP_HREF = '~(?:href|action)="[^"]*/(?:admin/predplatne|admin/kredit|admin/hlasovani/jednorazove|cenik|registrace)(?:[/"#?])~';

    private static string $dir;
    private static int $port = 0;
    /** @var resource|null */
    private static $server = null;
    private array $tenant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = tenant_row('dum');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_USER_AGENT']);
        pq('UPDATE tenants SET billing = ?, plan = ?, paid_until = ?, trial_ends = ? WHERE slug = ?', [$this->tenant['billing'], $this->tenant['plan'], $this->tenant['paid_until'], $this->tenant['trial_ends'], 'dum']);
        foreach (['sms', 'katastr', 'exekuce', 'insolvence'] as $k) {
            pset_save('beta_' . $k, 'off');
        }
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
        $f = ROOT_STORAGE . '/tenants/dum/sessions/sess_obaltest';
        is_file($f) && unlink($f);
        parent::tearDownAfterClass();
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** Stránka skutečným požadavkem na místní server: [kód, HTML]. */
    private function get(string $path, string $ua, string $role = '', ?array $post = null, string $host = 'dum.test.invalid'): array
    {
        if (!self::$server) {
            $s = stream_socket_server('tcp://127.0.0.1:0');
            self::$port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
            fclose($s);
            self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, 'index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, self::root());
            for ($i = 0; $i < 100 && !($c = @fsockopen('127.0.0.1', self::$port, $e1, $e2, 0.2)); $i++) {
                usleep(50000);
            }
            isset($c) && $c && fclose($c);
        }
        $cookie = '';
        if ($role !== '') {
            $u = one('SELECT * FROM users WHERE role = ? AND active = 1 ORDER BY id LIMIT 1', [$role]);
            $dir = STORAGE_DIR . '/sessions';
            is_dir($dir) || mkdir($dir, 0700, true);
            $vals = ['t' => 'dum', 'uid' => (int) $u['id'], 'pv' => pw_fingerprint($u['password_hash']), 'start' => time(), 'seen' => time(), 'csrf' => 'zkouska'];
            file_put_contents($dir . '/sess_obaltest', implode('', array_map(fn($k, $v) => $k . '|' . serialize($v), array_keys($vals), $vals)));
            $cookie = "Cookie: svj_session=obaltest\r\n";
        }
        $ctx = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60,
            'header' => "Host: $host\r\nUser-Agent: $ua\r\n$cookie" . ($post === null ? '' : "Content-Type: application/x-www-form-urlencoded\r\n"),
            'content' => $post === null ? '' : http_build_query($post)]]);
        $html = (string) file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $ctx);
        return [(int) explode(' ', $http_response_header[0])[1], $html];
    }

    private function edition(string $plan, string $until): void
    {
        pq("UPDATE tenants SET billing = 1, plan = ?, paid_until = ?, trial_ends = '' WHERE slug = 'dum'", [$plan, $until]);
    }

    public function testUserAgent(): void
    {
        foreach ([self::IOS => 'ios', 'SpolecnyWebApp/2.10 (ios)' => 'ios', self::SAFARI => '', self::IOS . ' jiny' => '', 'SpolecnyWebApp/1.0 (android)' => '',
            'XSpolecnyWebApp/1.0 (ios)' => '', '' => ''] as $ua => $want) {
            $_SERVER['HTTP_USER_AGENT'] = $ua;
            $this->assertSame($want, app_shell(), (string) $ua);
            $this->assertSame($want === '', shop_shown());
            $this->assertSame($want === '' ? '' : ' data-aplikace="ios"', app_shell_attr());
            $this->assertSame($want === 'ios', str_contains(app_change_house_row(), 'spolecnyweb://zmenit-dum'));
        }
        unset($_SERVER['HTTP_USER_AGENT']);
        $this->assertSame('', app_shell());
    }

    public function testBlockedPaths(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::IOS;
        foreach (['/admin/predplatne', '/admin/predplatne/doplnek', '/admin/predplatne/doklad/1', '/admin/kredit', '/admin/hlasovani/jednorazove'] as $p) {
            $this->assertTrue(shop_blocked($p), $p);
        }
        foreach (['/admin', '/admin/hlasovani', '/admin/predplatnex', '/'] as $p) {
            $this->assertFalse(shop_blocked($p), $p);
        }
        $this->assertTrue(shop_site_blocked('/cenik') && shop_site_blocked('/') && shop_partner_blocked('/fakturace') && shop_partner_blocked('/fakturace/doklad/3'));
        $this->assertFalse(shop_site_blocked('/prihlaseni') || shop_site_blocked('/ochrana-udaju') || shop_site_blocked('/smazani-udaju') || shop_site_blocked('/aplikace/najit') || shop_partner_blocked('/fakturace/svj'));
        $this->assertNotContains('/admin/kredit', array_keys(admin_search_pages()));
        $_SERVER['HTTP_USER_AGENT'] = self::SAFARI;
        $this->assertFalse(shop_blocked('/admin/predplatne') || shop_site_blocked('/cenik') || shop_partner_blocked('/fakturace'));
    }

    /** Kde AI nemá kredit: v aplikaci zůstane, co AI umí, ale bez ceny a odkazu na dobití. Nesmí být prázdné – volající by nabídl nefunkční tlačítko. */
    public function testTextsWithoutSale(): void
    {
        foreach (['credit_topup_link' => fn() => credit_topup_link(), 'credit_short_html' => fn() => credit_short_html(100), 'limit' => fn() => (string) shop_text('Kredit služeb nestačí na lustraci (99 Kč). Dobijte ho v části Kredit služeb.')] as $name => $fn) {
            $_SERVER['HTTP_USER_AGENT'] = self::SAFARI;
            $this->assertMatchesRegularExpression('~[Dd]ob[ií]~u', $fn(), $name);
            $_SERVER['HTTP_USER_AGENT'] = self::IOS;
            $this->assertDoesNotMatchRegularExpression('~[Dd]ob[ií]|/admin/kredit~u', $fn(), $name);
        }
        $this->assertSame('Kredit služeb nestačí na lustraci (99 Kč).', shop_text('Kredit služeb nestačí na lustraci (99 Kč). Dobijte ho v části Kredit služeb.'));
        $this->assertSame('', migration_offer_note(plan_tenant()));
        $this->assertSame([], ai_buy_link());
    }

    public function testAiNoteWithoutPrice(): void
    {
        self::writeConfig(['ai' => ['api_key' => 'sk-test']]);
        try {
            [, $html] = $this->get('/admin/aktuality/nova', self::IOS, 'admin');
            $this->assertStringContainsString('kredit služeb je vyčerpaný', $html);
            $this->assertStringNotContainsString('bez DPH', $html);
            $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html);
            [, $html] = $this->get('/admin/aktuality/nova', self::SAFARI, 'admin');
            $this->assertStringContainsString('Dobít kredit služeb', $html);
        } finally {
            self::writeConfig([]);
        }
    }

    /** Přímé adresy: neutrální stránka bez ceny a bez odkazu na platbu; odeslaná platba se neprovede. */
    public function testPurchasePagesAreNeutral(): void
    {
        $this->edition('standard', date('Y-m-d', time() + 5 * 86400));
        foreach (['/admin/predplatne', '/admin/predplatne/doklad/1', '/admin/kredit', '/admin/hlasovani/jednorazove'] as $p) {
            [$code, $html] = $this->get($p, self::IOS, 'admin');
            $this->assertSame(200, $code, $p);
            $this->assertStringContainsString(SHOP_NOTE, $html, $p);
            $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html, $p);
            $this->assertStringNotContainsString('Kč', (string) preg_replace('~^.*<main~s', '', $html), $p);
        }
        $before = (int) pq('SELECT COUNT(*) FROM payments')->fetchColumn();
        foreach ([['/admin/kredit', ['action' => 'order', 'amount' => '500']], ['/admin/predplatne/edice', ['edition' => 'premium']], ['/admin/predplatne/doplnek', ['id' => 1]], ['/admin/hlasovani/jednorazove', ['action' => 'buy']]] as [$p, $post]) {
            [$code, $html] = $this->get($p, self::IOS, 'admin', $post + ['_csrf' => 'zkouska']);
            $this->assertSame(403, $code, $p);
            $this->assertStringContainsString(SHOP_NOTE, $html, $p);
        }
        $this->assertSame($before, (int) pq('SELECT COUNT(*) FROM payments')->fetchColumn(), 'žádná objednávka');
        [, $html] = $this->get('/admin/kredit', self::SAFARI, 'admin');
        $this->assertStringNotContainsString(SHOP_NOTE, $html);
        $this->assertStringContainsString('id="dobit"', $html, 'v prohlížeči beze změny');
    }

    /** Všechny stránky administrace z menu ve všech edicích: žádný odkaz na nákup a žádná cena edice. */
    public function testAdminPagesOfferNothing(): void
    {
        foreach (['sms', 'katastr', 'exekuce', 'insolvence'] as $k) {
            pset_save('beta_' . $k, 'on');
        }
        $bad = [];
        $prices = implode('|', array_map(fn($ed) => preg_quote(money_czk(edition_price($ed, null)), '~'), ['standard', 'premium']));
        $offer = '~(?:' . $prices . ')\s*(?:ročně|/rok|za rok)|Dobít kredit|Dokoupit|Přikoupit|Vyzkoušet \d+ dní|Porovnat edice|Běžné použití~u';
        foreach ([['', ''], ['standard', date('Y-m-d', time() + 5 * 86400)], ['premium', date('Y-m-d', time() + 200 * 86400)]] as [$plan, $until]) {
            $this->edition($plan, $until);
            $pages = array_unique(array_merge(['/admin', '/admin/ai-spotreba', '/admin/pruvodce', '/admin/hlasovani/nove', '/admin/zpravy/nova', '/admin/aktuality/nova', '/admin/napoveda/import-z-katastru',
                '/admin/rejstriky/katastr', '/admin/rejstriky/exekuce', '/admin/insolvence', '/muj-ucet', '/soukromi'], array_keys(ADMIN_NAV_BASE), array_keys($GLOBALS['EXT_ADMIN_NAV'])));
            $n = 0;
            foreach ($pages as $p) {
                [$code, $html] = $this->get((string) $p, self::IOS, 'admin');
                if ($code !== 200) {
                    continue;   // stránka v této edici nebo stavu bety není
                }
                $n++;
                foreach ([self::SHOP_HREF, $offer] as $re) {
                    if (preg_match($re, $html, $m)) {
                        $bad[] = trim("$plan $p: $m[0]");
                    }
                }
            }
            $this->assertGreaterThan(40, $n, 'stránky se opravdu načetly');
        }
        $this->assertSame([], $bad);
    }

    public function testSettingsMenuAndMarker(): void
    {
        $this->edition('standard', date('Y-m-d', time() + 200 * 86400));
        [, $app] = $this->get('/', self::IOS, 'resident');
        $this->assertMatchesRegularExpression('~<body[^>]* data-aplikace="ios"~', $app);
        $this->assertStringContainsString('href="spolecnyweb://zmenit-dum"', $app);
        $this->assertStringContainsString('data-push-obal hidden', $app, 'přepínač se ukáže, až když ho obal umí');
        $this->assertStringNotContainsString('data-push-switch', $app);
        [, $web] = $this->get('/', self::SAFARI, 'resident');
        $this->assertStringNotContainsString('data-aplikace', $web);
        $this->assertStringNotContainsString('zmenit-dum', $web);
        $this->assertStringContainsString('data-push-switch', $web);
        $this->assertStringNotContainsString('data-push-obal', $web);
    }

    public function testWelcomeWithoutInstall(): void
    {
        foreach ([self::IOS => false, self::SAFARI => true] as $ua => $install) {
            [$code, $html] = $this->get('/vitejte', $ua, 'resident');
            $this->assertSame(200, $code);
            $this->assertSame($install, str_contains($html, 'data-install-card'));
        }
    }

    public function testHelpWithoutInstallAndCredit(): void
    {
        [, $app] = $this->get('/admin/napoveda', self::IOS, 'admin');
        [, $web] = $this->get('/admin/napoveda', self::SAFARI, 'admin');
        foreach (['/kredit-sluzeb"', '/upozorneni-do-telefonu"'] as $a) {
            $this->assertFalse(str_contains($app, $a), $a);
            $this->assertTrue(str_contains($web, $a), $a);
        }
    }

    /** Hlavní web služby: ceník neutrální, přihlášení bez nabídky založit web. */
    public function testServiceSite(): void
    {
        $made = (int) pq('SELECT COUNT(*) FROM super_admins')->fetchColumn() === 0;
        if ($made) {
            pq('INSERT INTO super_admins (email, name, password_hash, created_at) VALUES (?,?,?,?)', ['obal@example.cz', 'Obal', 'x', date('Y-m-d H:i:s')]);
        }
        try {
            foreach (['/cenik', '/prihlaseni'] as $p) {
                [$code, $html] = $this->get($p, self::IOS, '', null, 'test.invalid');
                $this->assertSame(200, $code, $p);
                $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html, $p);
                $this->assertStringNotContainsString('Kč', $html, $p);
            }
            [, $html] = $this->get('/cenik', self::SAFARI, '', null, 'test.invalid');
            $this->assertStringContainsString('Kč', $html);
        } finally {
            $made && pq("DELETE FROM super_admins WHERE email = 'obal@example.cz'");
        }
    }

    /** Nový odkaz na předplatné nebo kredit v šabloně musí projít přes shop_shown() / shop_link(). */
    public function testTemplatesUseGuard(): void
    {
        $own = ['admin/billing.php', 'admin/feature.php', 'ext/credit/admin.php', 'ext/credit/addons_card.php', 'ext/pricing/vote_payment.php'];   // samy stránky nákupu – aplikace je neotevře
        $skip = '~^(platform|partner)/|^ext/(credit|sms|rejstriky)/console\.php$~';   // konzole provozovatele a web služby (hlídá testServiceSite)
        $base = self::root() . '/app/views/';
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $rel = substr((string) $f, strlen($base));
            $src = (string) file_get_contents((string) $f);
            if (in_array($rel, $own, true) || preg_match($skip, $rel) || !preg_match('~url\(\'/admin/(predplatne|kredit)~', $src)) {
                continue;
            }
            $n++;
            $this->assertMatchesRegularExpression('~shop_shown\(\)|shop_link\(~', $src, $rel);
        }
        $this->assertGreaterThan(10, $n);
    }

    /** Hlášky s výzvou k dobití nebo vyšší edici: každá prochází přes shop_text() (flash() ho volá sama) a výzva z ní zmizí. */
    public function testMessagesWithoutUpsell(): void
    {
        $skip = '~^app/(views|help|lang)/|console|changelog_data|operator_todo_data|^app/ext/app_shell_lib~';   // šablony hlídá testAdminPagesOfferNothing
        $re = '~[Dd]obijte (?:ho|kredit) v|přejděte na edici|Edici změníte|Dál ji můžete používat s edicí~u';
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/app', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $rel = substr((string) $f, strlen(self::root()) + 1);
            if (preg_match($skip, $rel) || !str_ends_with($rel, '.php')) {
                continue;
            }
            $lines = file((string) $f);
            foreach ($lines as $i => $line) {
                if (!preg_match($re, $line)) {
                    continue;
                }
                $n++;
                $this->assertMatchesRegularExpression('~shop_text\(|flash\(~', implode('', array_slice($lines, max(0, $i - 2), 3)), "$rel:" . ($i + 1));
                // Text složený z více částí: vložená hodnota jako „X“.
                preg_match_all("~'([^']*)'~", (string) preg_replace("~'\\s*\\.\\s*[^';]*(?:'[^']*'[^';]*)?\\.\\s*'~", 'X', $line), $m);
                foreach ($m[1] as $text) {
                    $_SERVER['HTTP_USER_AGENT'] = self::IOS;
                    $this->assertDoesNotMatchRegularExpression($re, shop_text($text), "$rel:" . ($i + 1));
                    $_SERVER['HTTP_USER_AGENT'] = self::SAFARI;
                    $this->assertSame($text, shop_text($text));
                }
            }
        }
        $this->assertGreaterThan(8, $n);
        $_SERVER['HTTP_USER_AGENT'] = self::IOS;
        $this->assertSame('Zůstatek 5 Kč). Zvolte prezenční formu.', shop_text('Zůstatek 5 Kč). Dobijte kredit v části Kredit služeb, nebo zvolte prezenční formu.'));
        $this->assertSame('Další použití se platí z kreditu služeb – počkejte na 1. den příštího měsíce.', shop_text('Další použití se platí z kreditu služeb – dobijte ho v části Kredit služeb, nebo počkejte na 1. den příštího měsíce.'));
        $this->assertSame('Edice Zdarma má jednu šablonu štítků. Upravte stávající.', shop_text('Edice Zdarma má jednu šablonu štítků. Upravte stávající, nebo pro další šablony přejděte na edici Standard.'));
    }

    /** Skripty: aplikaci poznává jediná funkce, ostatní místa ji jen volají. */
    public function testScriptsUseOneCheck(): void
    {
        $js = (string) file_get_contents(self::root() . '/assets/app.js');
        $this->assertSame(1, substr_count($js, 'display-mode: standalone'));
        $this->assertSame(1, substr_count($js, 'navigator.standalone'));
        $this->assertStringContainsString("messageHandlers.upozorneni", $js);
        $this->assertStringContainsString("dataset.aplikace === 'ios'", (string) file_get_contents(self::root() . '/assets/stitky.js'));
    }
}
