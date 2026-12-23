<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Drobné opravy z průchodu webem (12/2026): české hlášky passkey, popisky přepínačů v patičce, překlady („Zkopírováno“,
 * nápověda pro obyvatele, údaje u výsledků hledání), výchozí platnost klíče API, stránka 404 u přihlášení přes jiný účet,
 * „Poslat znovu“ na stránce Web je založen a stránka MCP bez vloženého stylu.
 */
final class WalkthroughSmallFixesTest extends TestCase
{
    private const LANGS = ['en', 'sk', 'uk', 'vi'];
    private string $root;
    private string $pendingBefore = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
        if (!function_exists('help_visible')) {
            $route = function (): void {};   // soubor tras: trasy se jen „zaregistrují“ naprázdno
            require_once $this->root . '/app/routes_help.php';
        }
        $this->pendingBefore = (string) (tenant_settings('dum')['verify_pending'] ?? '');
        pq("DELETE FROM attempts WHERE ip LIKE 'overeni%'");
    }

    protected function tearDown(): void
    {
        pq("DELETE FROM attempts WHERE ip LIKE 'overeni%'");
        if ($this->pendingBefore === '') {
            q("DELETE FROM settings WHERE `key` = 'verify_pending'");
        } else {
            tenant_set('dum', 'verify_pending', $this->pendingBefore);
        }
        setting('__reset');
        parent::tearDown();
    }

    private function view(string $file, array $vars): string
    {
        extract($vars);
        ob_start();
        try {
            require $this->root . '/app/views/' . $file;
        } finally {
            $out = (string) ob_get_clean();
        }
        return $out;
    }

    // ---------- 1. Passkey: hlášky prohlížeče česky ----------

    public function testPasskeyBrowserErrorsAreCzech(): void
    {
        $js = (string) file_get_contents($this->root . '/assets/passkey.js');
        foreach (['NotAllowedError', 'InvalidStateError', 'AbortError', 'SecurityError', 'NotSupportedError', 'generic'] as $name) {
            $this->assertMatchesRegularExpression('~\b' . $name . ": '[^']*\p{L}{3}[^']*(znovu|heslem)[^']*'~u", $js, $name . ' má českou větu s radou, co dál');
        }
        $this->assertStringContainsString('p.textContent = message(e);', $js, 'na stránku jde jen přeložená hláška');
        $this->assertStringNotContainsString("(e && e.message) || 'Passkey se nepodařilo použít.'", $js, 'anglický text výjimky prohlížeče se už neukazuje');
        $this->assertStringContainsString('if (browser) return MESSAGES[e.name] || MESSAGES.generic;', $js, 'neznámá chyba prohlížeče dostane obecnou českou hlášku');
        // Hlášky ze serveru (passkey_lib.php) jsou česky – žádná anglická věta ve výjimkách.
        preg_match_all("~RuntimeException\('([^']+)'~u", (string) file_get_contents($this->root . '/app/ext/passkey_lib.php'), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $msg) {
            $this->assertDoesNotMatchRegularExpression('~\b(the|not|failed|invalid|error)\b~i', $msg, $msg);
        }
    }

    // ---------- 2. Patička: popisky skupin přepínačů ----------

    public function testFooterSwitchGroupsHaveLabels(): void
    {
        $html = theme_switch();
        $this->assertStringNotContainsString('aria-label="Styl"', $html, 'styl Klasický / Glassy zanikl s novým vzhledem (12/2026)');
        // Od 23. 12. 2026 přepínače: každý má viditelný název a stav pro čtečky (role switch).
        foreach (['Tmavý režim', 'Podle zařízení'] as $label) {
            $this->assertStringContainsString('<strong>' . $label . '</strong>', $html);
        }
        $this->assertSame(substr_count($html, 'role="switch"'), substr_count($html, 'aria-checked='), 'každý přepínač hlásí stav');
        $GLOBALS['FESTIVE_PAGE'] = true;
        if (festive_available() && festive_on()) {
            $festive = theme_switch();
            foreach (['Vánoční výzdoba', 'Sníh', 'Světýlka'] as $label) {
                $this->assertStringContainsString('<strong>' . $label . '</strong>', $festive);
            }
        }
        unset($GLOBALS['FESTIVE_PAGE']);
        $layout = (string) file_get_contents($this->root . '/app/views/layout.php');
        $this->assertStringContainsString('<span class="lang-switch" role="group" aria-label="Jazyk" translate="no"><span class="switch-label" aria-hidden="true">Jazyk</span>', $layout);
        $css = (string) file_get_contents($this->root . '/assets/style.css');
        $this->assertStringContainsString('.switch-label {', $css);
        $this->assertMatchesRegularExpression('~\.lang-switch \{[^}]*flex-wrap: wrap~', $css, 'na úzkém displeji se jazyky zalomí');
        foreach (['Vzhled webu', 'Tmavý režim', 'Podle zařízení', 'Šetří oči večer', 'Střídá se s nastavením telefonu či počítače', 'Vánoční výzdoba', 'Sníh a světýlka na stránce', 'Světýlka', 'Blikající řetěz', 'Sníh', 'Málo', 'Středně', 'Hodně', 'Platí jen pro toto zařízení.', 'Uloží se k Vašemu účtu a platí na všech Vašich zařízeních.', 'Barva webu', 'Změní se jen Vám, ostatní uvidí barvu domu.', 'Les', 'Malina', 'Jazyk'] as $label) {
            foreach (self::LANGS as $lang) {
                $this->assertArrayHasKey($label, lang_dictionary($lang), "$lang · $label");
            }
        }
        $this->assertSame('Language', t('Jazyk', 'en'));
        $en = translate_html($html, 'en');
        foreach (['Website appearance', 'Dark mode', 'Applies to this device only.'] as $txt) {
            $this->assertStringContainsString('>' . $txt . '<', $en);
        }
    }

    // ---------- 3a. „Zkopírováno“ v jazyce stránky ----------

    public function testCopiedTextComesFromServer(): void
    {
        $layout = (string) file_get_contents($this->root . '/app/views/layout.php');
        $this->assertStringContainsString("data-copied=\"<?= e(trim(t('Zkopírováno', \$jsLang))) ?>\"", $layout);
        $this->assertStringContainsString("data-copy-select=\"<?= e(trim(t('Označeno – zkopírujte', \$jsLang))) ?>\"", $layout);
        $this->assertStringContainsString("\$jsLang = page_translatable() ? current_lang() : 'cs';", $layout, 'administrace zůstává česky');
        $js = (string) file_get_contents($this->root . '/assets/app.js');
        $this->assertStringContainsString("say.copied || 'Zkopírováno'", $js);
        $this->assertStringContainsString("say.copySelect || 'Označeno – zkopírujte'", $js);
        $this->assertSame('Copied', t('Zkopírováno', 'en'));
        $this->assertSame('Zkopírováno', t('Zkopírováno', 'cs'));
        foreach (self::LANGS as $lang) {
            $this->assertNotSame('Zkopírováno', t('Zkopírováno', $lang), $lang);
            $this->assertNotSame('Označeno – zkopírujte', t('Označeno – zkopírujte', $lang), $lang);
        }
    }

    // ---------- 3b. Nápověda pro obyvatele ve všech jazycích ----------

    public function testResidentHelpTextsAreTranslated(): void
    {
        $data = (array) require $this->root . '/app/resident_help_data.php';
        $this->assertGreaterThanOrEqual(21, count($data));
        $missing = [];
        foreach ($data as $path => [$text, $articles]) {
            foreach (self::LANGS as $lang) {
                if (t($text, $lang) === $text) {
                    $missing[] = "$lang · $path";
                }
                foreach ($articles as $slug) {
                    // Odkaz na návod v rámečku: název a „– popis“ (tak je text v šabloně _resident_help.php).
                    if (t(HELP[$slug][0], $lang) === HELP[$slug][0] || t('– ' . HELP[$slug][1], $lang) === '– ' . HELP[$slug][1]) {
                        $missing[] = "$lang · návod $slug";
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)), 'chybí překlad nápovědy');
        $html = '<p>' . e($data['/platby'][0]) . '</p>';
        $this->assertStringContainsString('QR code', translate_html($html, 'en'));
    }

    // ---------- 3c. Údaje u výsledků hledání ----------

    public function testSearchMetaIsTranslatedByParts(): void
    {
        $this->assertSame('Řeší se · 3. 12. 2026', search_meta_i18n('Řeší se · 3. 12. 2026', 'cs'));
        $this->assertSame(t('Řeší se', 'en') . ' · 3. 12. 2026', search_meta_i18n('Řeší se · 3. 12. 2026', 'en'));
        $this->assertNotSame('Řeší se', trim(t('Řeší se', 'en')));
        $this->assertSame('until 5. 1. 2027', search_meta_i18n('do 5. 1. 2027', 'en'));
        $this->assertSame(t('Zápisy ze shromáždění', 'uk') . ' · 1. 2. 2026', search_meta_i18n('Zápisy ze shromáždění · 1. 2. 2026', 'uk'));
        $this->assertSame(t('Probíhá', 'vi') . ' · 1. 12. 2026 – 20. 12. 2026', search_meta_i18n('Probíhá · 1. 12. 2026 – 20. 12. 2026', 'vi'));
        $this->assertSame('12 March 2027 · Sklepy u vchodu B', search_meta_i18n('12 March 2027 · Sklepy u vchodu B', 'en'), 'datum a místo zadané výborem zůstávají');
        $this->assertSame('', search_meta_i18n('', 'en'));
        foreach (array_merge(TICKET_STATUS, POLL_STATES) as $status) {
            foreach (self::LANGS as $lang) {
                $this->assertArrayHasKey($status, lang_dictionary($lang), "$lang · $status");
            }
        }
        $this->assertStringContainsString('<?= e(search_meta_i18n($meta)) ?>', (string) file_get_contents($this->root . '/app/views/search.php'));
    }

    // ---------- 4. Klíče API: předvolený 1 rok, datum konce, zvýraznění ----------

    public function testApiKeyDefaultValidityIsOneYearInForm(): void
    {
        $this->assertSame(8760, API_KEY_TTL_DEFAULT);
        $this->assertArrayHasKey(API_KEY_TTL_DEFAULT, API_KEY_TTL);
        $this->assertSame([24, 168, 720, 8760, 0], array_keys(API_KEY_TTL), 'krátké volby zůstávají');
        $now = strtotime('2026-12-04 10:00:00');
        $this->assertSame('1 rok – do 4. 12. 2027', api_key_ttl_label(8760, $now));
        $this->assertSame('24 hodin – do 5. 12. 2026 10:00', api_key_ttl_label(24, $now));
        $this->assertSame('7 dní – do 11. 12. 2026', api_key_ttl_label(168, $now));
        $this->assertSame(API_KEY_TTL[0], api_key_ttl_label(0, $now), 'bez omezení nemá datum');
        $routes = (string) file_get_contents($this->root . '/app/ext/routes_api.php');
        $this->assertStringContainsString("ctype_digit(post('ttl')) && array_key_exists((int) post('ttl'), API_KEY_TTL) ? (int) post('ttl') : API_KEY_TTL_DEFAULT", $routes);
    }

    public function testApiKeyExpiryInfo(): void
    {
        $now = strtotime('2026-12-04 10:00:00');
        $at = fn(int $days) => date('Y-m-d H:i:s', $now + $days * 86400 + 3600);
        $this->assertSame('none', api_key_expiry_info(['expires_at' => '', 'revoked_at' => ''], $now)['state']);
        $this->assertSame('bez omezení', api_key_expiry_info(['expires_at' => '', 'revoked_at' => ''], $now)['text']);
        $this->assertSame('revoked', api_key_expiry_info(['expires_at' => $at(3), 'revoked_at' => '2026-12-01 08:00:00'], $now)['state']);
        $expired = api_key_expiry_info(['expires_at' => '2026-12-03 09:00:00', 'revoked_at' => ''], $now);
        $this->assertSame(['expired', 'vypršel 3. 12. 2026 09:00'], [$expired['state'], $expired['text']]);
        $soon = api_key_expiry_info(['expires_at' => $at(13), 'revoked_at' => ''], $now);
        $this->assertSame(['soon', 'vyprší za 13 dní'], [$soon['state'], $soon['text']]);
        $this->assertSame('vyprší za 2 dny', api_key_expiry_info(['expires_at' => $at(2), 'revoked_at' => ''], $now)['text']);
        $this->assertSame('vyprší za 1 den', api_key_expiry_info(['expires_at' => $at(1), 'revoked_at' => ''], $now)['text']);
        $this->assertSame('soon', api_key_expiry_info(['expires_at' => $at(0), 'revoked_at' => ''], $now)['state']);
        $ok = api_key_expiry_info(['expires_at' => $at(14), 'revoked_at' => ''], $now);
        $this->assertSame(['ok', 'do 18. 12. 2026'], [$ok['state'], $ok['text']], 'od 14 dní bez zvýraznění');
    }

    public function testApiAdminPageShowsValidity(): void
    {
        $this->loginAs('admin');
        $key = fn(int $id, string $name, string $exp, string $revoked = '') => ['id' => $id, 'name' => $name, 'prefix' => 'swk_abcdef', 'scopes' => 'units:read', 'ips' => '',
            'created_at' => '2026-11-01 10:00:00', 'last_used_at' => '', 'revoked_at' => $revoked, 'expires_at' => $exp];
        $html = $this->view('ext/api/admin.php', ['new' => '', 'log' => [], 'fails' => 0, 'grants' => [], 'keys' => [
            $key(1, 'Brzy končí', date('Y-m-d H:i:s', time() + 5 * 86400 + 3600)),
            $key(2, 'Dlouhý', date('Y-m-d H:i:s', time() + 300 * 86400)),
            $key(3, 'Trvalý', ''),
            $key(4, 'Prošlý', date('Y-m-d H:i:s', time() - 3600)),
        ]]);
        $this->assertMatchesRegularExpression('~<option value="8760" selected>1 rok – do \d+\. \d+\. \d{4}</option>~', $html, 'předvolený 1 rok i s datem konce');
        $this->assertSame(1, preg_match_all('~<select name="ttl"><option value="24">.*? selected~s', $html), 'předvolba jen ve formuláři nového klíče');
        $this->assertStringContainsString('<option value="24">24 hodin – do ', $html);
        $this->assertStringContainsString('<th>Platnost</th>', $html);
        $this->assertStringContainsString('<span class="status status-in_progress">vyprší za 5 dní</span>', $html);
        $this->assertStringContainsString('<td data-label="Platnost">do ' . cz_date(date('Y-m-d', time() + 300 * 86400)) . '</td>', $html);
        $this->assertStringContainsString('<td data-label="Platnost">bez omezení</td>', $html);
        $this->assertStringContainsString('<span class="status status-new">vypršel ', $html);
        // Části stránky, o které se opírá ověření návodu (tools/napoveda/overit.js), zůstávají.
        foreach (['class="two-col api-ways"', 'id="novy"', 'id="mcp"', 'id="api"', 'id="asistent"', 'name="name"'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    // ---------- 5. Stránka 404 u přihlášení přes jiný účet ----------

    public function testSsoNotFoundPageHasWayBack(): void
    {
        $page = sso_not_found_page();
        $this->assertSame([url('/'), 'Zpět na přihlášení'], $page['back']);
        $this->assertStringContainsString('e-mailem a heslem', $page['hint']);
        $html = $this->view('platform/message.php', $page);
        $this->assertStringContainsString('<a class="btn" href="' . e(url('/')) . '">Zpět na přihlášení</a>', $html);
        $this->assertStringContainsString('Zkuste to prosím znovu', $html);
        $plain = $this->view('platform/message.php', ['title' => 'Doklad nenalezen', 'message' => 'K této platbě doklad není.']);
        $this->assertStringNotContainsString('class="btn"', $plain, 'ostatní stránky se zprávou zůstávají beze změny');
        $lib = (string) file_get_contents($this->root . '/app/ext/sso_lib.php');
        $this->assertStringContainsString("render('platform/message', sso_not_found_page());", $lib);
        $this->assertStringContainsString("'message' => \$e->getMessage(), 'hint' => SSO_RETRY_HINT]", $lib, 'i nepovedený návrat od poskytovatele říká, co dál');
    }

    // ---------- 6. „Poslat znovu“ na stránce Web je založen ----------

    private function signupSession(string $email = 'zakladatel@example.org'): void
    {
        $_SESSION['signup_done'] = ['seen' => 1, 'name' => 'SVJ Test', 'site' => 'https://dum.test.invalid', 'go' => 'https://dum.test.invalid/prihlaseni',
            'email' => $email, 'slug' => 'dum', 'edition' => '', 'trial_ends' => ''];
    }

    public function testSignupDoneResendSendsNewLink(): void
    {
        $this->signupSession();
        tenant_set('dum', 'verify_pending', hash('sha256', 'stary') . '|zakladatel@example.org');
        [$msg, $type] = signup_done_resend();
        $this->assertSame('ok', $type, $msg);
        $this->assertStringContainsString('zakladatel@example.org', $msg);
        $mails = $this->mails();
        $this->assertCount(1, $mails);
        $this->assertSame('zakladatel@example.org', $mails[0]['to']);
        $body = quoted_printable_decode((string) $mails[0]['body']);
        $this->assertMatchesRegularExpression('~http://dum\.test\.invalid/overit-email/([a-f0-9]{64})~', $body, 'e-mail nese odkaz na web domu');
        preg_match('~/overit-email/([a-f0-9]{64})~', $body, $m);
        $pending = explode('|', (string) tenant_settings('dum')['verify_pending']);
        $this->assertSame(hash('sha256', $m[1]), $pending[0], 'platí nový odkaz, starý ne');
        $this->assertSame('zakladatel@example.org', $pending[1]);
    }

    public function testSignupDoneResendIsRateLimited(): void
    {
        $this->signupSession();
        tenant_set('dum', 'verify_pending', hash('sha256', 'stary') . '|zakladatel@example.org');
        for ($i = 0; $i < SIGNUP_RESEND_MAX; $i++) {
            $this->assertSame('ok', signup_done_resend()[1], 'pokus ' . ($i + 1));
        }
        $before = (string) tenant_settings('dum')['verify_pending'];
        [$msg, $type] = signup_done_resend();
        $this->assertSame('error', $type);
        $this->assertStringContainsString('15 minut', $msg);
        $this->assertCount(SIGNUP_RESEND_MAX, $this->mails(), 'čtvrtý e-mail už neodešel');
        $this->assertSame($before, (string) tenant_settings('dum')['verify_pending'], 'platný odkaz se při odmítnutí nemění');
        // Po 15 minutách to jde znovu.
        pq("UPDATE attempts SET at = ? WHERE ip LIKE 'overeni%'", [time() - 901]);
        $this->assertSame('ok', signup_done_resend()[1]);
    }

    public function testSignupDoneResendOnlyForSessionThatCreatedTheSite(): void
    {
        tenant_set('dum', 'verify_pending', hash('sha256', 'stary') . '|zakladatel@example.org');
        $this->assertSame('error', signup_done_resend()[1], 'bez údajů registrace v relaci');
        $_SESSION['signup_done'] = ['seen' => 1, 'name' => 'SVJ Test', 'site' => 'https://dum.test.invalid', 'email' => 'zakladatel@example.org'];
        $this->assertSame('error', signup_done_resend()[1], 'relace bez adresy webu (starší registrace)');
        $this->signupSession('nekdo.jiny@example.org');
        $this->assertSame('error', signup_done_resend()[1], 'jen na e-mail, který na webu čeká na potvrzení');
        $_SESSION['signup_done']['slug'] = 'neexistuje';
        $this->assertSame('error', signup_done_resend()[1], 'neexistující web');
        $this->assertSame([], $this->mails());
        $this->assertSame(hash('sha256', 'stary') . '|zakladatel@example.org', (string) tenant_settings('dum')['verify_pending']);

        $this->signupSession();
        q("DELETE FROM settings WHERE `key` = 'verify_pending'");
        [$msg, $type] = signup_done_resend();
        $this->assertSame('ok', $type);
        $this->assertStringContainsString('už je potvrzený', $msg);
        $this->assertSame([], $this->mails(), 'potvrzenému webu se nic neposílá');
    }

    public function testSignupDonePageOffersResend(): void
    {
        $done = ['name' => 'SVJ Test', 'site' => 'https://dum.test.invalid', 'go' => 'https://dum.test.invalid/prihlaseni', 'email' => 'zakladatel@example.org',
            'slug' => 'dum', 'edition' => '', 'trial_ends' => '', 'auto' => false];
        $html = $this->view('platform/signup_done.php', ['done' => $done]);
        $this->assertStringContainsString('action="' . url('/registrace/hotovo/znovu') . '"', $html);
        $this->assertStringContainsString('name="_csrf"', $html);
        $this->assertStringContainsString('>Poslat znovu</button>', $html);
        $first = $this->view('platform/signup_done.php', ['done' => ['auto' => true] + $done]);
        $this->assertStringNotContainsString('/registrace/hotovo/znovu', $first, 'při prvním zobrazení stránka sama přechází do administrace');
        $old = $this->view('platform/signup_done.php', ['done' => array_diff_key($done, ['slug' => 1])]);
        $this->assertStringNotContainsString('/registrace/hotovo/znovu', $old);
        $this->assertStringContainsString('V administraci webu je tlačítko', $old);
        $site = (string) file_get_contents($this->root . '/app/platform_site.php');
        $this->assertStringContainsString("if (\$PATH === '/registrace/hotovo/znovu' && \$METHOD === 'POST') {", $site);
        $this->assertStringContainsString("'email' => \$email, 'slug' => \$slug,", $site, 'registrace si pamatuje, který web založila');
        $this->assertMatchesRegularExpression("~if \(\\\$METHOD === 'POST' && \\\$PATH !== '/sso/callback/apple'\) \{[^}]*check_csrf\(\);~", (string) file_get_contents($this->root . '/index.php'), 'formuláře webu služby hlídá CSRF');
    }

    // ---------- 7. Stránka MCP bez vloženého stylu ----------

    public function testMcpInfoPageUsesSiteStylesheet(): void
    {
        $html = api_mcp_info_html(api_mcp_info('https://dum.test.invalid/mcp', 'https://test.invalid/api'));
        $this->assertStringNotContainsString('<style', $html, 'vložený styl blokuje CSP');
        $this->assertStringNotContainsString(' style="', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="' . e(asset('style.css')) . '">', $html);
        $this->assertMatchesRegularExpression('~/assets/style\.css\?v=\d+~', $html, 'stejné verzování jako ostatní stránky');
        $this->assertStringContainsString('<main class="wrap page narrow prose">', $html);
        $this->assertStringNotContainsString('data-theme', $html, 'stránka se smí ukládat do sdílené mezipaměti – bez osobní volby vzhledu');
        $this->assertStringContainsString('<h1>MCP server webu domu</h1>', $html);
        $routes = (string) file_get_contents($this->root . '/app/ext/routes_api.php');
        $this->assertStringContainsString("header('Cache-Control: public, max-age=300');", $routes);
        $this->assertStringContainsString("header('X-Robots-Tag: noindex');", $routes);
    }
}
