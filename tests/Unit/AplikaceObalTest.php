<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Web v aplikaci pro iPhone (app/ext/app_shell_lib.php): pozná se podle User-Agentu, chová se jako web z plochy
 * a nenabízí předplatné, kredit ani ceník (pravidla App Store). Aplikace pro Android se pozná podle ?aplikace=android a cookie; v prohlížeči se nic nemění.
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
    /** Hodnota cookie svj_obal v dotazech get(). */
    private string $obal = '';
    /** Hlavičky poslední odpovědi. */
    private array $headers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = tenant_row('dum');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_USER_AGENT'], $_COOKIE['svj_obal'], $_GET['aplikace']);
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
            q("DELETE FROM settings WHERE `key` = 'last_daily'");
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
            // Bez revalidate_freq=0 by server ještě 2 s po writeConfig() četl starou konfiguraci z opcache.
            // Server nesmí nic poslat ven: pošta do /bin/true a denní úlohy (rejstříky, e-maily) jsou pro dnešek hotové.
            q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [date('Y-m-d')]);
            $s = stream_socket_server('tcp://127.0.0.1:0');
            self::$port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
            fclose($s);
            self::$server = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-d', 'opcache.revalidate_freq=0', '-S', '127.0.0.1:' . self::$port, 'index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, self::root());
            for ($i = 0; $i < 100 && !($c = @fsockopen('127.0.0.1', self::$port, $e1, $e2, 0.2)); $i++) {
                usleep(50000);
            }
            isset($c) && $c && fclose($c);
        }
        $cookie = $this->obal === '' ? '' : 'Cookie: svj_obal=' . $this->obal . "\r\n";
        if ($role !== '') {
            $u = one('SELECT * FROM users WHERE role = ? AND active = 1 ORDER BY id LIMIT 1', [$role]);
            $dir = STORAGE_DIR . '/sessions';
            is_dir($dir) || mkdir($dir, 0700, true);
            $vals = ['t' => 'dum', 'uid' => (int) $u['id'], 'pv' => pw_fingerprint($u['password_hash']), 'start' => time(), 'seen' => time(), 'csrf' => 'zkouska'];
            file_put_contents($dir . '/sess_obaltest', implode('', array_map(fn($k, $v) => $k . '|' . serialize($v), array_keys($vals), $vals)));
            $cookie = 'Cookie: svj_session=obaltest' . ($this->obal === '' ? '' : '; svj_obal=' . $this->obal) . "\r\n";
        }
        $ctx = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60,
            'header' => "Host: $host\r\nUser-Agent: $ua\r\n$cookie" . ($post === null ? '' : "Content-Type: application/x-www-form-urlencoded\r\n"),
            'content' => $post === null ? '' : http_build_query($post)]]);
        $html = (string) file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $ctx);
        $this->headers = $http_response_header;
        return [(int) explode(' ', $http_response_header[0])[1], $html];
    }

    private function edition(string $plan, string $until): void
    {
        pq("UPDATE tenants SET billing = 1, plan = ?, paid_until = ?, trial_ends = '' WHERE slug = 'dum'", [$plan, $until]);
    }

    /** Dům odebraný v aplikaci: požadavek bez přihlášení a bez formulářového tokenu projde, ostatní cesty aplikace ne. */
    public function testRemovedHouseForgetsPhoneWithoutLogin(): void
    {
        $token = str_repeat('ab', 32);
        apns_register((int) val("SELECT id FROM users WHERE role = 'resident' AND active = 1 LIMIT 1"), $token, 'iPhone');
        $this->assertSame(422, $this->get('/push/aplikace/odebrat', self::IOS, '', ['token' => 'nesmysl'])[0]);
        $this->assertNotSame(200, $this->get('/push/aplikace/odhlasit', self::IOS, '', ['token' => $token, 'platform' => 'ios'])[0]);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM apns_devices WHERE token = ?', [$token]));
        $this->assertSame(200, $this->get('/push/aplikace/odebrat', self::IOS, '', ['token' => $token])[0]);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM apns_devices WHERE token = ?', [$token]));
    }

    public function testUserAgent(): void
    {
        foreach ([self::IOS => 'ios', self::SAFARI . ' SpolecnyWebApp/2.10 (ios)' => 'ios', 'SpolecnyWebApp/1.0 (ios)' => '', self::IOS . ' ' => '', self::SAFARI => '', self::IOS . ' jiny' => '', 'SpolecnyWebApp/1.0 (android)' => '',
            'XSpolecnyWebApp/1.0 (ios)' => '', '' => ''] as $ua => $want) {
            $_SERVER['HTTP_USER_AGENT'] = $ua;
            $this->assertSame($want, app_shell(), (string) $ua);
            $this->assertSame($want === 'ios', sso_app_client(), 'přihlášení z aplikace poznává totéž');
            $this->assertSame($want === '', shop_shown());
            $this->assertSame($want === '' ? ' data-obal=""' : ' data-aplikace="ios"', app_shell_attr());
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
        $this->assertTrue(shop_site_blocked('/cenik') && shop_site_blocked('/') && shop_site_blocked('/aplikace') && shop_partner_blocked('/fakturace') && shop_partner_blocked('/fakturace/doklad/3'));
        $this->assertFalse(shop_site_blocked('/prihlaseni') || shop_site_blocked('/ochrana-udaju') || shop_site_blocked('/smazani-udaju') || shop_site_blocked('/aplikace/najit') || shop_partner_blocked('/fakturace/svj'));
        $this->assertNotContains('/admin/kredit', array_keys(admin_search_pages()));
        $_SERVER['HTTP_USER_AGENT'] = self::SAFARI;
        $this->assertFalse(shop_blocked('/admin/predplatne') || shop_site_blocked('/cenik') || shop_partner_blocked('/fakturace'));
    }

    /** Kde AI nemá kredit: v aplikaci zůstane, co AI umí, ale bez ceny a odkazu na dobití. Nesmí být prázdné – volající by nabídl nefunkční tlačítko. */
    public function testTextsWithoutSale(): void
    {
        foreach (['credit_topup_link' => fn() => credit_topup_link(), 'limit' => fn() => (string) shop_text('Kredit služeb nestačí na lustraci (99 Kč). Dobijte ho v části Kredit služeb.')] as $name => $fn) {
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

    /** Můj účet: místo zapnutí v prohlížeči věta o povolení v aplikaci; seznam zařízení zůstává. */
    public function testAccountPushBox(): void
    {
        $this->edition('premium', date('Y-m-d', time() + 200 * 86400));
        $uid = (int) one("SELECT id FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1")['id'];
        apns_ready();
        q('INSERT INTO apns_devices (user_id, token, device, created_at) VALUES (?,?,?,?)', [$uid, str_repeat('ab', 32), 'iPhone · aplikace', date('Y-m-d H:i:s')]);
        try {
            [, $app] = $this->get('/muj-ucet', self::IOS, 'resident');
            $this->assertStringContainsString('Upozornění se povolují v aplikaci a v Nastavení iPhonu.', $app);
            $this->assertDoesNotMatchRegularExpression('~data-push-on|data-push data-key|Přidat na plochu~', $app);
            $this->assertStringContainsString('iPhone · aplikace', $app);
            [, $web] = $this->get('/muj-ucet', self::SAFARI, 'resident');
            $this->assertStringContainsString('data-push-on', $web);
            $this->assertStringNotContainsString('Upozornění se povolují v aplikaci', $web);
        } finally {
            q('DELETE FROM apns_devices WHERE token = ?', [str_repeat('ab', 32)]);
        }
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
            foreach (['/cenik' => 200, '/prihlaseni' => 200, '/neexistuje' => 404] as $p => $want) {
                [$code, $html] = $this->get($p, self::IOS, '', null, 'test.invalid');
                $this->assertSame($want, $code, $p);
                $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html, $p);
                $this->assertStringNotContainsString('Kč', $html, $p);
            }
            [, $html] = $this->get('/cenik', self::SAFARI, '', null, 'test.invalid');
            $this->assertStringContainsString('Kč', $html);
        } finally {
            $made && pq("DELETE FROM super_admins WHERE email = 'obal@example.cz'");
        }
    }

    /** Registrace otevřená tlačítkem „Můj dům web nemá“ z aplikace je v prohlížeči bez ceníku a edic; běžná registrace beze změny. */
    public function testSignupOpenedFromApp(): void
    {
        $made = (int) pq('SELECT COUNT(*) FROM super_admins')->fetchColumn() === 0;
        if ($made) {
            pq('INSERT INTO super_admins (email, name, password_hash, created_at) VALUES (?,?,?,?)', ['obal@example.cz', 'Obal', 'x', date('Y-m-d H:i:s')]);
        }
        try {
            [$code, $app] = $this->get('/registrace?aplikace=1', self::SAFARI, '', null, 'test.invalid');
            $this->assertSame(200, $code);
            $this->assertStringContainsString('Najděte svůj dům', $app);
            $body = (string) preg_replace('~^.*<body~s', '', $app);
            $this->assertDoesNotMatchRegularExpression('~/cenik|/funkce|/admin/predplatne|Kč|[Ee]dic[ei]~u', $body);
            [, $web] = $this->get('/registrace', self::SAFARI, '', null, 'test.invalid');
            $this->assertStringContainsString('/cenik"', $web);
        } finally {
            $made && pq("DELETE FROM super_admins WHERE email = 'obal@example.cz'");
        }
        $saved = $_SESSION ?? [];
        try {
            $_SESSION = [];
            signup_app_note('/registrace', []);
            $this->assertFalse(signup_from_app('/registrace'), 'bez značky z aplikace se nic nemění');
            signup_app_note('/registrace', ['aplikace' => '1']);
            signup_app_note('/registrace/spravce', []);
            $this->assertTrue(signup_from_app('/registrace') && signup_from_app('/registrace/spravce') && signup_from_app('/registrace/hotovo'), 'platí pro celou registraci');
            $this->assertFalse(signup_from_app('/cenik') || signup_from_app('/'), 'zbytek webu se nemění');
            signup_app_note('/', []);
            $this->assertFalse(signup_from_app('/registrace'), 'kdo přejde na úvodní stránku, má běžný web');
        } finally {
            $_SESSION = $saved;
        }
    }

    /** Aplikace pro Android: adresa s ?aplikace=android nastaví cookie, web pak nic neprodává; ?aplikace=web to v běžném Chromu zruší. */
    public function testAndroidMarkAndPurchases(): void
    {
        $this->assertFalse(app_android());
        [$code, $html] = $this->get('/admin/kredit?aplikace=android', self::SAFARI, 'admin');
        $this->assertSame(200, $code);
        $this->assertStringContainsString(SHOP_NOTE, $html, 'platí hned pro první stránku');
        $this->assertStringContainsString(' data-obal="android"', $html);
        $set = implode("\n", preg_grep('~^Set-Cookie: svj_obal=~i', $this->headers));
        $this->assertMatchesRegularExpression('~svj_obal=android;.*domain=test\.invalid.*HttpOnly.*SameSite=Lax~i', $set, 'platí i pro hlavní web, přes který jde přihlášení');
        $this->obal = 'android';
        foreach (['/admin/predplatne', '/admin/kredit', '/admin/hlasovani/jednorazove'] as $p) {
            [, $html] = $this->get($p, self::SAFARI, 'admin');
            $this->assertStringContainsString(SHOP_NOTE, $html, $p);
            $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html, $p);
        }
        $this->assertSame(403, $this->get('/admin/kredit', self::SAFARI, 'admin', ['action' => 'order', 'amount' => '500', '_csrf' => 'zkouska'])[0]);
        [, $html] = $this->get('/', self::SAFARI, 'resident');
        $this->assertStringNotContainsString('data-aplikace', $html, 'nic jiného z aplikace pro iPhone se nezapne');
        $this->assertStringContainsString('data-push-switch', $html);
        $this->assertStringNotContainsString('zmenit-dum', $html);
        [, $html] = $this->get('/admin/kredit?aplikace=web', self::SAFARI, 'admin');
        $this->assertStringNotContainsString(SHOP_NOTE, $html);
        $this->assertStringContainsString(' data-obal=""', $html);
        $this->assertNotEmpty(preg_grep('~^Set-Cookie: svj_obal=deleted;|^Set-Cookie: svj_obal=;~i', $this->headers));
    }
    /** Označení přežije přesměrování (přihlášení, předání na web domu) a jinam se nepřidává. */
    public function testAndroidMarkSurvivesRedirects(): void
    {
        $this->get('/muj-ucet?aplikace=android', self::SAFARI);
        $this->assertNotEmpty(preg_grep('~^Location: /prihlaseni\?aplikace=android$~i', $this->headers), implode("\n", $this->headers));
        $this->get('/muj-ucet', self::SAFARI);
        $this->assertNotEmpty(preg_grep('~^Location: /prihlaseni$~i', $this->headers));
        $this->assertSame('https://dum.example/a', app_android_url('https://dum.example/a'));
        $_COOKIE['svj_obal'] = 'android';
        $this->assertSame('https://dum.example/a?aplikace=android', app_android_url('https://dum.example/a'));
        $this->assertSame('/a?b=1&aplikace=android#c', app_android_url('/a?b=1#c'));
        $this->assertSame('/a?aplikace=web', app_android_url('/a?aplikace=web'));
        $this->assertStringContainsString('aplikace=android', site_login_handoff(tenant_row('dum'), 1));
        $_SERVER['HTTP_USER_AGENT'] = self::IOS;
        $this->assertFalse(app_android(), 'iPhone má vlastní značku');
    }
    /** Registraci otevírá aplikace pro Android v tomtéž Chromu: musí projít, ale bez cen; ceník ne. */
    public function testAndroidSignupStaysOpen(): void
    {
        $this->assertFalse(shop_site_blocked('/registrace') || signup_from_app('/registrace'));
        $_COOKIE['svj_obal'] = 'android';
        $this->assertFalse(shop_site_blocked('/registrace') || shop_site_blocked('/registrace/spravce'));
        $this->assertTrue(shop_site_blocked('/cenik') && shop_site_blocked('/') && signup_from_app('/registrace'));
        app_shell_off(fn() => $this->assertTrue(shop_shown(), 'denní úlohy na zařízení návštěvníka nezáleží'));
    }

    /** Nový odkaz na předplatné nebo kredit v šabloně musí projít přes shop_shown() / shop_link(). */
    public function testTemplatesUseGuard(): void
    {
        $own = ['admin/billing.php', 'admin/feature.php', 'ext/credit/admin.php', 'ext/credit/addons_card.php', 'ext/pricing/vote_payment.php',   // samy stránky nákupu – aplikace je neotevře
            'ext/obory/nastaveni.php'];   // web spolku: jen zrušení webu, nic se nekupuje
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
            $this->assertMatchesRegularExpression('~shop_shown\(\)|credit_shown\(\)|shop_link\(~', $src, $rel);
        }
        $this->assertGreaterThan(10, $n);
    }

    /** Hlášky s výzvou k dobití nebo vyšší edici: každá prochází přes shop_text() (flash() ho volá sama) a výzva z ní zmizí. */
    public function testMessagesWithoutUpsell(): void
    {
        $skip = '~^app/(views|help|lang)/|console|changelog_data|operator_todo_data|^app/ext/app_shell_lib~';   // šablony hlídá testAdminPagesOfferNothing
        $re = '~[Dd]obije?te (?:ho|kredit) v|přejděte na edici|Edici změníte|Dál ji můžete používat s edicí~u';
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
                $this->assertMatchesRegularExpression('~shop_text\(|shop_shown\(|flash\(~', implode('', array_slice($lines, max(0, $i - 2), 3)), "$rel:" . ($i + 1));
                // Text složený z více částí: vložená hodnota jako „X“.
                if (preg_match('~shop_shown\(|shop_text\(\) až při~', $line)) {
                    continue;   // výzva je v podmínce, nebo se ukládá celá a upraví ji šablona
                }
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

    /** Články nápovědy v aplikaci neradí, jak dobít kredit nebo změnit edici. */
    public function testHelpArticlesWithoutPurchase(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::IOS;
        $n = 0;
        foreach (glob(self::root() . '/app/help/*.php') as $f) {
            $slug = basename($f, '.php');
            [$code, $html] = $this->get('/admin/napoveda/' . $slug, self::IOS, 'admin');
            if ($code !== 200) {
                continue;
            }
            $n++;
            $this->assertDoesNotMatchRegularExpression(self::SHOP_HREF, $html, $slug);
            $this->assertDoesNotMatchRegularExpression('~Objednat dobití|Dobít kredit|[Kk]redit dobijete~u', $html, $slug);
        }
        $this->assertGreaterThan(20, $n);
    }

    /** Denní úlohy spuštěné návštěvou z aplikace: e-maily a uložené texty jsou jako odjinud. */
    public function testBackgroundWorkIgnoresShell(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = self::IOS;
        $billing = $GLOBALS['BILLING'] ?? null;
        $GLOBALS['BILLING'] = ['mode' => 'grace', 'days' => -1, 'until' => date('Y-m-d', time() - 86400)] + (array) $billing;
        try {
            $has = fn() => in_array('Předplatné skončilo', array_column(ap_src_web(date('Y-m-d')), 'title'), true);
            $this->assertFalse($has(), 'v aplikaci se položka neukáže');
            app_shell_off(function () use ($has) {
                $this->assertTrue($has(), 'v týdenním e-mailu je');
            });
            $this->assertSame('ios', app_shell(), 'po úlohách platí zase aplikace');
        } finally {
            $GLOBALS['BILLING'] = $billing;
        }
        $this->assertSame(2, substr_count((string) file_get_contents(self::root() . '/app/extra_lib.php'), 'app_shell_off(fn() => daily_tasks('));
    }

    /** Žádost o smazání webu jde vzít zpět i v aplikaci (není to nákup). */
    public function testDeleteRequestCanBeWithdrawn(): void
    {
        pq("UPDATE tenants SET delete_at = ?, delete_by = 'x@example.cz' WHERE slug = 'dum'", [date('Y-m-d', time() + 20 * 86400)]);
        try {
            [, $html] = $this->get('/admin', self::IOS, 'admin');
            $this->assertStringContainsString('action="/admin/predplatne/zrusit-web"', $html);
            [$code] = $this->get('/admin/predplatne/zrusit-web', self::IOS, 'admin', ['_csrf' => 'zkouska', 'action' => 'cancel']);
            $this->assertSame(303, $code);
            $this->assertSame('', (string) pq('SELECT delete_at FROM tenants WHERE slug = ?', ['dum'])->fetchColumn());
        } finally {
            pq("UPDATE tenants SET delete_at = '', delete_by = '' WHERE slug = 'dum'");
        }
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
