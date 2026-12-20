<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Obyvatelé bez nápovědy (12/2026): platba z telefonu (QR kód do galerie a „Zkopírovat vše“), hlasování z úvodu
 * rovnou na formulář bez potvrzovacího okna a přihlášení e-mailem a heslem přímo na stránce Přihlášení webu služby.
 */
final class ObyvateleTelefonTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private array $restore = [];

    protected function setUp(): void
    {
        parent::setUp();
        pq("DELETE FROM attempts WHERE ip LIKE 'hw:%' OR ip LIKE 'ha:%' OR ip LIKE 'hx:%'");
        q('DELETE FROM login_attempts');
    }

    protected function tearDown(): void
    {
        foreach ($this->restore as [$sql, $args]) {
            q($sql, $args);
        }
        $this->restore = [];
        pq("DELETE FROM attempts WHERE ip LIKE 'hw:%' OR ip LIKE 'ha:%' OR ip LIKE 'hx:%'");
        q('DELETE FROM login_attempts');
        setting('__reset');
        parent::tearDown();
    }

    private function signIn(array $u): void
    {
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    private static function src(string $file): string
    {
        return (string) file_get_contents(self::ROOT . '/' . $file);
    }

    /** Obsluha trasy vyjmutá ze souboru tras (stejně jako v ObyvatelZjednoduseniTest). */
    private static function handler(string $file, string $start): callable
    {
        $src = self::src('app/' . $file);
        $from = strpos($src, $start);
        self::assertNotFalse($from, $start);
        $code = substr($src, $from, strpos($src, "\n});", $from) + 4 - $from);
        $h = null;
        $route = function (string $m, string $p, callable $fn) use (&$h): void {
            $h = $fn;
        };
        if (!function_exists('account_qr')) {
            $noop = function (): void {};
            (function () use ($noop) {
                $route = $noop;
                require_once ObyvateleTelefonTest::ROOT . '/app/routes_more.php';
            })();
        }
        eval($code);
        return $h;
    }

    // ---------- 1. Platba z telefonu ----------

    public function testCopyAllTextHasAccountAmountAndSymbol(): void
    {
        $this->assertSame("Číslo účtu: 19-2000145399/0800\nČástka: 3050,00 Kč\nVariabilní symbol: 10212", pay_copy_all_text('19-2000145399/0800', 3050, '10212'));
        $this->assertSame("Číslo účtu: 123457/0100\nČástka: 99,50 Kč", pay_copy_all_text('123457/0100', 99.5, ''), 'bez symbolu jen účet a částka');
    }

    /** Samostatný proces: my_unit_ids() si jednotky přihlášeného pamatuje po celý požadavek. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPaymentsPageOffersQrImageAndCopyAllPerPayment(): void
    {
        $owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.role = 'resident' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $tenant = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.role = 'resident' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $this->assertNotNull($owner);
        $this->assertNotNull($tenant);
        q("INSERT INTO settings (`key`, value) VALUES ('account', '19-2000145399/0800') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        $units = [(int) val('SELECT unit_id FROM user_units WHERE user_id = ?', [$owner['id']]), (int) val('SELECT unit_id FROM user_units WHERE user_id = ?', [$tenant['id']])];
        foreach ($units as $unit) {
            q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unit]);
            q("INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?, 3200, -1500, ?, ?, '')", [$unit, '77' . $unit, date('Y-m-d')]);
        }
        $platby = self::handler('routes_more.php', "\$route('GET', '/platby'");
        $render = function () use ($platby): string {
            $GLOBALS['PATH'] = '/platby';
            ob_start();
            $platby();
            return (string) ob_get_clean();
        };

        $this->signIn($owner);
        $html = $render();
        $this->assertSame(2, substr_count($html, 'class="pay-phone"'), 'doplatek i záloha mají tlačítka pro telefon');
        $this->assertSame(2, substr_count($html, 'data-pay-qr-save="qr-platba-77' . $units[0] . '-'), 'QR kód do galerie u každé platby');
        $this->assertStringContainsString('data-pay-qr-save="qr-platba-77' . $units[0] . '-1500-kc.png"', $html);
        $this->assertStringContainsString('data-copy="' . e(pay_copy_all_text('19-2000145399/0800', 1500, '77' . $units[0])) . '"', $html);
        $this->assertStringContainsString('>Zkopírovat vše</button>', $html);
        $this->assertStringNotContainsString('Otevřít v bance', $html, 'přímé otevření banky web neslibuje');

        // Nájemník: jen záloha (bez výzvy k doplacení) – i tlačítka pro telefon jen u zálohy.
        $this->signIn($tenant);
        $html = $render();
        $this->assertStringNotContainsString('Doplatit nedoplatek', $html);
        $this->assertSame(1, substr_count($html, 'class="pay-phone"'));
        $this->assertStringContainsString('-3200-kc.png"', $html);
    }

    public function testPaymentsAssetsRenderQrInBrowserWithoutNetwork(): void
    {
        $js = self::src('assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('[data-pay-qr-save]')", $js);
        $this->assertStringContainsString("'data:image/svg+xml;base64,'", $js, 'obrázek vzniká z QR na stránce (CSP dovoluje jen data:)');
        $this->assertStringNotContainsString('URL.createObjectURL', substr($js, strpos($js, '[data-pay-qr-save]')), 'blob: CSP nedovoluje');
        $this->assertStringContainsString('navigator.share({ files: [btn.payFile] })', $js);
        $css = self::src('assets/style.css');
        $this->assertMatchesRegularExpression('/\.pay-phone \{ display: none;/', $css, 'na počítači tlačítka pro telefon nejsou');
        $this->assertStringContainsString('@media (max-width: 720px), (hover: none) and (pointer: coarse)', $css);
    }

    // ---------- 2. Hlasování z úvodu ----------

    public function testHomeLinksStraightToVoteFormAndFormHasNoConfirmDialog(): void
    {
        $this->assertStringContainsString("'/hlasovani/' . \$p['id'] . '#hlasovat'", self::src('app/routes_public.php'));
        $poll = ['id' => 5, 'title' => 'Dveře', 'body' => '', 'online' => 1, 'opens_at' => date('Y-m-d'), 'closes_at' => date('Y-m-d', time() + 86400 * 20), 'event_id' => null, 'published' => 1, 'material_doc' => null];
        $items = [['id' => 11, 'question' => 'Souhlasíte?']];
        $units = [['id' => 1, 'entrance' => 'A', 'number' => '1'], ['id' => 2, 'entrance' => 'A', 'number' => '2'], ['id' => 3, 'entrance' => 'A', 'number' => '3']];
        $voted = [1 => [11 => ['choice' => 'yes', 'voted_at' => date('Y-m-d H:i:s'), 'voter' => 'Jana']]];
        $src = self::src('app/views/poll.php');
        $this->assertStringNotContainsString('data-confirm', $src, 'hlas se odesílá bez potvrzovacího okna');
        $this->assertStringContainsString('Po odeslání už hlas na webu nezměníte', $src, 'upozornění je přímo u tlačítka');
        // Kotva #hlasovat je u první jednotky, za kterou se ještě nehlasovalo – a jen jednou.
        $html = (function () use ($poll, $items, $units, $voted) {
            $state = 'open';
            $mine = $units;
            $myVotes = $voted;
            $errors = [];
            $results = ['voted' => 1, 'units' => $units];
            $showResults = false;
            ob_start();
            require ObyvateleTelefonTest::ROOT . '/app/views/poll.php';
            return (string) ob_get_clean();
        })();
        $this->assertSame(1, substr_count($html, 'id="hlasovat"'));
        $anchor = strpos($html, 'id="hlasovat"');
        $this->assertGreaterThan(strpos($html, 'Jednotka ' . unit_name($units[0])), $anchor, 'odhlasovaná jednotka kotvu nemá');
        $this->assertLessThan(strpos($html, 'Jednotka ' . unit_name($units[1])), $anchor, 'kotva je u formuláře první neodhlasované jednotky');
        $this->assertStringContainsString('Odeslat hlas za jednotku ' . unit_name($units[1]), $html);
    }

    public function testVoteTextsAreTranslated(): void
    {
        foreach (['en', 'sk', 'uk', 'vi'] as $l) {
            $d = lang_dictionary($l);
            foreach (['Odeslat hlas za jednotku {}', 'Za jednotku se hlasuje jednou; hlas platí za všechny její spoluvlastníky. Po odeslání už hlas na webu nezměníte – opravu může provést jen výbor.',
                'Uložit QR kód do telefonu', 'Zkopírovat vše', 'V aplikaci banky zvolte QR platbu a uložený obrázek načtěte z galerie.',
                'QR kód načtěte aplikací banky v telefonu. Platíte-li z tohoto zařízení, zkopírujte údaje vedle kódu.'] as $k) {
                $this->assertArrayHasKey($k, $d, "$l: $k");
            }
        }
    }

    // ---------- 3. Přihlášení na webu služby ----------

    private function resident(): array
    {
        $u = one("SELECT * FROM users WHERE active = 1 AND role = 'resident' AND kind = 'owner' ORDER BY id LIMIT 1");
        $this->assertNotNull($u);
        $prev = $u['password_hash'];
        $this->restore[] = ['UPDATE users SET password_hash = ?, totp_enabled = ? WHERE id = ?', [$prev, $u['totp_enabled'], $u['id']]];
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('Spravne-heslo-2027', PASSWORD_DEFAULT), $u['id']]);
        return $u;
    }

    public function testCorrectPasswordFindsHouseAndHandsOffOnce(): void
    {
        $u = $this->resident();
        $r = site_login_check($u['email'], 'Spravne-heslo-2027');
        $this->assertArrayHasKey('sites', $r, (string) ($r['error'] ?? ''));
        $mine = array_values(array_filter($r['sites'], fn($s) => $s['t']['slug'] === 'dum'));
        $this->assertCount(1, $mine);
        $this->assertSame((int) $u['id'], $mine[0]['uid']);

        $link = site_login_handoff($mine[0]['t'], $mine[0]['uid']);
        $this->assertMatchesRegularExpression('~/prihlaseni/predani/([a-f0-9]{64})$~', $link);
        $this->assertStringStartsWith(rtrim(tenant_url($mine[0]['t']), '/'), $link);
        $token = substr($link, -64);
        $this->assertNull(site_login_take($token, 'jiny-dum'), 'jen pro dům, pro který vznikl');
        $this->assertNull(site_login_take($token, 'dum'), 'pokus s jiným domem odkaz spotřeboval');
        $link = site_login_handoff($mine[0]['t'], $mine[0]['uid']);
        $token = substr($link, -64);
        $this->assertNull(site_login_take(str_repeat('a', 64), 'dum'), 'špatný token');
        $this->assertSame((int) $u['id'], site_login_take($token, 'dum'));
        $this->assertNull(site_login_take($token, 'dum'), 'platí jen jednou');
    }

    public function testHandoffExpiresAfterTwoMinutes(): void
    {
        $token = bin2hex(random_bytes(32));
        sso_store_put('pass-' . hash('sha256', $token), ['tenant' => 'dum', 'uid' => 1, 'expires' => time() - 1]);
        $this->assertNull(site_login_take($token, 'dum'));
        $this->assertSame(120, SITE_LOGIN_TTL);
    }

    public function testWrongPasswordAndUnknownEmailGetSameAnswerAndCount(): void
    {
        $u = $this->resident();
        $wrong = site_login_check($u['email'], 'spatne-heslo');
        $unknown = site_login_check('nikdo-takovy@example.org', 'spatne-heslo');
        $this->assertSame(['error' => 'Nesprávný e-mail nebo heslo.'], $wrong);
        $this->assertSame($wrong, $unknown, 'odpověď neprozradí, zda účet existuje');
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM login_attempts WHERE email = ?', [mb_strtolower($u['email'])]), 'pokus se zapsal i do webu domu');
    }

    public function testAttemptLimitMatchesHouseLogin(): void
    {
        $u = $this->resident();
        for ($i = 0; $i < LOGIN_FAIL_IP; $i++) {
            site_login_check("nikdo$i@example.org", 'x');
        }
        $this->assertSame('Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.', site_login_check($u['email'], 'Spravne-heslo-2027')['error'] ?? null,
            'po 8 chybách z adresy ani správné heslo neprojde');
    }

    public function testBlockedAccountInHouseIsNotTriedFromPlatform(): void
    {
        $u = $this->resident();
        for ($i = 0; $i < LOGIN_FAIL_ACCOUNT_IP; $i++) {
            q('INSERT INTO login_attempts (ip, at, email) VALUES (?,?,?)', [client_ip(), time(), mb_strtolower($u['email'])]);
        }
        $this->assertTrue(login_blocked($u['email']), 'web domu účet zablokoval');
        $r = site_login_check($u['email'], 'Spravne-heslo-2027');
        $this->assertFalse(in_array('dum', array_map(fn($s) => $s['t']['slug'], $r['sites'] ?? []), true), 'web služby blokaci domu neobejde');
    }

    public function testPlatformLoginPageAndHouseRoute(): void
    {
        $site = self::src('app/platform_site.php');
        $this->assertStringContainsString("site_login_check(post('email'), (string) \$_POST['password'])", $site);
        $this->assertStringContainsString("redirect_external(site_login_handoff(", $site);
        $pub = self::src('app/routes_public.php');
        $from = strpos($pub, "'/prihlaseni/predani/([a-f0-9]{64})'");
        $this->assertNotFalse($from);
        $route = substr($pub, $from, 900);
        $this->assertStringContainsString("redirect('/prihlaseni/overeni')", $route, 'dvoufázové ověření zůstává');
        $this->assertStringContainsString("if (\$u['totp_enabled'])", $route);
        $this->assertTrue(verify_pending_path_ok('/prihlaseni/predani/' . str_repeat('a', 64)));
    }
}
