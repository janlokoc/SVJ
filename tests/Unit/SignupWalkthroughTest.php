<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Opravy z průchodu webem služby a registrací (12/2026): výzva k potvrzení e-mailu, stránka „Web je založen“ po obnovení,
 * poznámka k barvám v edici Zdarma, výsledná adresa webu před založením, stránka 404 s odkazy, přihlášení na webu služby,
 * názvy odkazů v menu a patičce, vstup pro partnery po ukázce portálu.
 */
final class SignupWalkthroughTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
        pq("DELETE FROM attempts WHERE ip LIKE 'weby%'");
    }

    protected function tearDown(): void
    {
        pq("DELETE FROM attempts WHERE ip LIKE 'weby%'");
        q("DELETE FROM settings WHERE `key` = 'verify_pending'");
        setting('__reset');
        parent::tearDown();
    }

    private function view(string $file, array $vars): string
    {
        extract($vars);
        ob_start();
        require $this->root . '/app/views/' . $file;
        return (string) ob_get_clean();
    }

    private function signupStep(int $step, string $edition, array $errors = []): string
    {
        return $this->view('platform/signup.php', ['step' => $step, 'edition' => $edition, 'errors' => $errors, 'officers' => [],
            'steps' => ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'],
            's' => ['name' => 'SVJ Testovací 1', 'slug' => 'testovaci-1', 'address' => '', 'look' => 'les', 'style' => 'klasik', 'person' => '', 'email' => '', 'ico' => '']]);
    }

    /** Registrace otevřená z aplikace (app/ext/app_shell_lib.php): účet správce bez zmínky o edicích; v běžné registraci zůstává. */
    public function testAccountStepFromAppHasNoEditions(): void
    {
        $path = $GLOBALS['PATH'] ?? null;
        $GLOBALS['PATH'] = '/registrace/spravce';
        try {
            $this->assertStringContainsString('Placenou edici', $this->signupStep(2, ''));
            $_SESSION['signup_app'] = 1;
            $html = $this->signupStep(2, '');
            $this->assertStringContainsString('Web je zdarma bez časového omezení', $html);
            $this->assertDoesNotMatchRegularExpression('~\b[Ee]dic|Standard|Premium~u', $html);
        } finally {
            unset($_SESSION['signup_app']);
            $GLOBALS['PATH'] = $path;
        }
    }

    // ---------- 1. Potvrzení e-mailu ----------

    public function testDonePageAsksToConfirmEmail(): void
    {
        $html = $this->view('platform/signup_done.php', ['done' => ['name' => 'SVJ Test', 'site' => 'https://test.example', 'go' => 'https://test.example/vitejte/x',
            'email' => 'zakladatel@example.org', 'edition' => '', 'trial_ends' => '', 'auto' => true]]);
        $this->assertStringContainsString('Poslali jsme Vám e-mail na zakladatel@example.org', $html);
        $this->assertStringContainsString('„Web se připravuje“', $html);
        $this->assertStringContainsString('Otevřít administraci', $html);
        $this->assertStringContainsString("'email' => \$email,", (string) file_get_contents($this->root . '/app/platform_site.php'), 'registrace předává e-mail stránce Hotovo');
    }

    public function testStartPageAsksToConfirmEmailWithResend(): void
    {
        $this->loginAs('admin');
        q("DELETE FROM settings WHERE `key` = 'verify_pending'");
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['verify_pending', str_repeat('a', 64) . '|zakladatel@example.org']);
        setting('__reset');
        $st = start_summary();
        $st['launched'] = false;
        $st['current'] = 'dum';
        $html = $this->view('admin/start.php', ['st' => $st, 'focus' => '']);
        $this->assertStringContainsString('Poslali jsme Vám e-mail na zakladatel@example.org', $html);
        $this->assertStringContainsString('„Web se připravuje“', $html);
        $this->assertMatchesRegularExpression('~action="[^"]*/overit-email/znovu"[^>]*>.*?Poslat znovu</button>~s', $html, 'využívá stávající opětovné odeslání');

        // Po potvrzení výzva zmizí.
        q("DELETE FROM settings WHERE `key` = 'verify_pending'");
        setting('__reset');
        $this->assertStringNotContainsString('Poslali jsme Vám e-mail na', $this->view('admin/start.php', ['st' => $st, 'focus' => '']));
    }

    public function testVerifiedFlashSaysWhatIsNext(): void
    {
        $launched = setting('launched_at');
        $hidden = setting('onb_hidden');
        try {
            q("DELETE FROM settings WHERE `key` IN ('launched_at', 'onb_hidden')");
            setting('__reset');
            $msg = start_verified_message();
            $this->assertStringContainsString('Web už je vidět na adrese ' . preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')), $msg);
            if (!start_launched()) {
                $this->assertStringContainsString('Sousedům ho oznámíte v posledním kroku Spuštění webu.', $msg);
            }
            q("INSERT INTO settings (`key`, value) VALUES ('launched_at', ?)", [date('Y-m-d H:i:s')]);
            setting('__reset');
            $this->assertStringNotContainsString('Sousedům ho oznámíte', start_verified_message(), 'spuštěný web už oznamovat netřeba');
        } finally {
            q("DELETE FROM settings WHERE `key` IN ('launched_at', 'onb_hidden')");
            foreach (['launched_at' => $launched, 'onb_hidden' => $hidden] as $k => $v) {
                if ($v !== '') {
                    q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
                }
            }
            setting('__reset');
        }
        $routes = (string) file_get_contents($this->root . '/app/routes_billing.php');
        $this->assertStringContainsString('flash(start_verified_message());', $routes);
        $this->assertStringNotContainsString('Web je teď veřejně vidět', $routes);
    }

    // ---------- 2. /registrace/hotovo po obnovení stránky ----------

    public function testDonePageSurvivesReload(): void
    {
        $this->assertNull(signup_done_page(), 'bez údajů v relaci → přesměrování');
        $_SESSION['signup_done'] = ['name' => 'SVJ Test', 'site' => 'https://test.example', 'go' => 'https://test.example/vitejte/tajny', 'email' => 'zakladatel@example.org', 'edition' => '', 'trial_ends' => ''];
        $first = signup_done_page();
        $this->assertTrue($first['auto']);
        $this->assertSame('https://test.example/vitejte/tajny', $first['go']);
        $this->assertStringNotContainsString('tajny', json_encode($_SESSION), 'jednorázový odkaz v relaci nezůstává');

        $again = signup_done_page();
        $this->assertFalse($again['auto']);
        $this->assertSame('https://test.example/prihlaseni', $again['go']);
        $this->assertSame('SVJ Test', $again['name']);
        $html = $this->view('platform/signup_done.php', ['done' => $again]);
        $this->assertStringContainsString('Web je založen', $html);
        $this->assertStringContainsString('href="https://test.example/prihlaseni">Přihlásit se na webu', $html);
        $this->assertStringNotContainsString('Za okamžik Vás přihlásíme', $html);

        $site = (string) file_get_contents($this->root . '/app/platform_site.php');
        $this->assertStringContainsString("if (\$PATH === '/registrace/hotovo') {", $site);
        $this->assertStringContainsString("if (!\$done) {\n        redirect('/prihlaseni');", $site);
    }

    // ---------- 3. Registrace ve dvou krocích (krok Vzhled vypadl 12/2026) ----------

    public function testSignupHasTwoStepsAndDefaultLook(): void
    {
        $site = (string) file_get_contents($this->root . '/app/platform_site.php');
        $this->assertStringContainsString("\$steps = ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'];", $site);
        $this->assertStringContainsString("if (\$PATH === '/registrace/vzhled') {\n    redirect('/registrace/spravce');", $site, 'staré odkazy na krok Vzhled vedou dál');
        $this->assertStringContainsString("'look' => isset(LOOKS[\$signup['look'] ?? '']) ? \$signup['look'] : 'les'", $site, 'web vznikne s barvami Les');
        $html = $this->signupStep(2, '');
        $this->assertStringNotContainsString('name="look"', $html);
        $this->assertStringContainsString('Nastavení → Vzhled webu', $html, 'kde vzhled změnit');
        $this->assertStringNotContainsString('registrace/vzhled', $html);
        $this->assertStringContainsString('Pokračovat na účet správce', $this->signupStep(1, ''));
        $this->assertTrue(visit_countable('GET', '/registrace/spravce', 'Mozilla/5.0'), 'krok Účet správce se počítá v návštěvnosti');
        $this->assertFalse(visit_countable('GET', '/registrace/ares', 'Mozilla/5.0'));
        $this->assertFalse(visit_countable('GET', '/registrace/hotovo', 'Mozilla/5.0'));
    }

    // ---------- 4. Adresa webu ----------

    public function testFinalAddressShownBeforeButtons(): void
    {
        // Adresu webu navrhne až krok 2 (krok 1 je jen o domě) a jde ji tam změnit; pole je před oběma tlačítky.
        $html = $this->signupStep(2, '');
        $field = 'name="slug" data-slug-fixed';
        $this->assertStringContainsString('value="testovaci-1"', $html);
        $this->assertLessThan(strpos($html, 'Založit web hned'), strpos($html, $field), 'adresa je před tlačítkem');
        $this->assertStringNotContainsString('name="slug"', $this->signupStep(1, ''), 'krok 1 adresu webu nechce');
        $this->assertSame('testovaci-1', slug_input('Testovací 1'));
    }

    public function testTakenAddressHintsExistingSite(): void
    {
        $msg = (string) signup_slug_problem('dum');
        $this->assertStringStartsWith('Tato adresa už je obsazená, zvolte prosím jinou.', $msg);
        $this->assertStringContainsString('Možná už Váš dům web má – podívejte se na ' . tenant_address('dum'), $msg);
        $this->assertNull(signup_slug_problem('volna-adresa-' . bin2hex(random_bytes(3))));
        $this->assertSame(slug_problem('sprava'), signup_slug_problem('sprava'), 'vyhrazená adresa bez nápovědy');
        $this->assertSame(slug_problem('x'), signup_slug_problem('x'));
        $site = (string) file_get_contents($this->root . '/app/platform_site.php');
        $this->assertSame(1, substr_count($site, 'signup_slug_problem($slug)'), 'kontrola adresy při psaní');
        $this->assertSame(1, substr_count($site, 'signup_slug_problem($slugIn)'), 'kontrola změněné adresy v kroku 2');
    }

    // ---------- 5. Stránka 404 ----------

    public function testNotFoundPageOffersWayOut(): void
    {
        $html = $this->view('platform/message.php', ['title' => 'Stránka nenalezena', 'message' => 'Tato stránka neexistuje.', 'links' => true]);
        foreach ([url('/') => 'Úvodní stránka', url('/cenik') => 'Ceník', url('/registrace') => 'Založit web'] as $href => $label) {
            $this->assertStringContainsString('href="' . $href . '">' . $label . '</a>', $html);
        }
        $this->assertStringContainsString('Přihlašuje se na webu Vašeho domu', $html);
        $this->assertStringContainsString('href="' . url('/prihlaseni') . '"', $html);
        $plain = $this->view('platform/message.php', ['title' => 'Registrace je pozastavena', 'message' => 'Text.']);
        $this->assertStringNotContainsString('Ceník', $plain, 'jiné zprávy odkazy nemají');
        $this->assertStringContainsString("'message' => 'Tato stránka neexistuje.', 'links' => true]", (string) file_get_contents($this->root . '/app/platform_site.php'));
    }

    // ---------- 6. Přihlášení na webu služby ----------

    public function testLoginPageExplainsAndHasProtectedForm(): void
    {
        $html = $this->view('platform/login_sites.php', ['errors' => [], 'email' => '', 'open' => true]);
        // Formulář e-mail + heslo je nahoře, vysvětlení až pod ním (audit 12/2026: stránka Přihlášení neměla formulář).
        $this->assertStringContainsString('webu svého domu', $html);
        $this->assertLessThan(strpos($html, 'Jak přihlášení funguje'), strpos($html, 'name="password"'), 'heslo je nad vysvětlením');
        $this->assertLessThan(strpos($html, 'name="password"'), strpos($html, 'type="email" name="email"'));
        $this->assertStringContainsString('name="_csrf"', $html);
        $this->assertStringContainsString('type="email" name="email"', $html);
        $this->assertContains('prihlaseni', PLATFORM_PATHS, 'adresu nejde zabrat jako název webu');
        $this->assertNotNull(slug_problem('prihlaseni'));
        $layout = (string) file_get_contents($this->root . '/app/views/platform/site_layout.php');
        $this->assertSame(2, substr_count($layout, "url('/prihlaseni')"), 'odkaz v hlavičce i v patičce');
        $this->assertStringContainsString('>Přihlásit se</a>', $layout);
        $site = (string) file_get_contents($this->root . '/app/platform_site.php');
        $this->assertStringContainsString('flash(LOGIN_SITES_DONE);', $site);
        $this->assertStringContainsString('check_csrf();', (string) file_get_contents($this->root . '/index.php'));
    }

    public function testLoginSitesMailListsHousesOfTheEmail(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 AND role = 'resident' ORDER BY id LIMIT 1");
        $t = tenant_row('dum');
        // Jiné testy zakládají další domy se stejnými ukázkovými obyvateli – proto „obsahuje“, ne „rovná se“.
        $this->assertContains('dum', array_column(login_sites_for_email(strtoupper($u['email'])), 'slug'), 'velikost písmen nerozhoduje');
        $this->assertNull(login_sites_request($u['email']));
        $mails = $this->mails();
        $this->assertCount(1, $mails);
        $this->assertSame($u['email'], $mails[0]['to']);
        $this->assertStringContainsString($t['name'] . ': ' . tenant_url($t, '/prihlaseni'), quoted_printable_decode($mails[0]['body']));
    }

    public function testLoginSitesAnswerIsSameForUnknownEmail(): void
    {
        $this->assertSame([], login_sites_for_email('nikdo-takovy@example.org'));
        $this->assertNull(login_sites_request('nikdo-takovy@example.org'), 'stejná odpověď jako u existujícího účtu');
        $this->assertCount(0, $this->mails());
        $this->assertSame('Vyplňte platný e-mail.', login_sites_request('neni-email'));
    }

    public function testLoginSitesSkipDemoInactiveAndDisabledAccounts(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 AND role = 'resident' ORDER BY id LIMIT 1");
        try {
            $slugs = fn() => array_column(login_sites_for_email($u['email']), 'slug');
            $this->assertContains('dum', $slugs());
            pq("UPDATE tenants SET demo = 1 WHERE slug = 'dum'");
            $this->assertNotContains('dum', $slugs(), 'ukázkový web');
            pq("UPDATE tenants SET demo = 2 WHERE slug = 'dum'");
            $this->assertNotContains('dum', $slugs(), 'dům ukázky partnerského portálu');
            pq("UPDATE tenants SET demo = 0, active = 0 WHERE slug = 'dum'");
            $this->assertNotContains('dum', $slugs(), 'vypnutý web');
            pq("UPDATE tenants SET active = 1 WHERE slug = 'dum'");
            q('UPDATE users SET active = 0 WHERE id = ?', [$u['id']]);
            $this->assertNotContains('dum', $slugs(), 'vypnutý účet');
        } finally {
            pq("UPDATE tenants SET demo = 0, active = 1 WHERE slug = 'dum'");
            q('UPDATE users SET active = 1 WHERE id = ?', [$u['id']]);
        }
    }

    public function testLoginSitesAreRateLimited(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 AND role = 'resident' ORDER BY id LIMIT 1");
        // Jedna schránka: další žádosti už e-mail neposlou, odpověď zůstává stejná.
        for ($i = 0; $i < LOGIN_SITES_PER_EMAIL + 1; $i++) {
            $this->assertNull(login_sites_request($u['email']));
        }
        $this->assertCount(LOGIN_SITES_PER_EMAIL, $this->mails());
        // Jedna adresa: po vyčerpání limitu chyba bez ohledu na to, zda e-mail existuje.
        for ($i = LOGIN_SITES_PER_EMAIL + 1; $i < LOGIN_SITES_PER_IP; $i++) {
            $this->assertNull(login_sites_request("jiny$i@example.org"));
        }
        $this->assertSame('Příliš mnoho žádostí. Zkuste to prosím znovu za 15 minut.', login_sites_request('nikdo-takovy@example.org'));
        $this->assertSame('Příliš mnoho žádostí. Zkuste to prosím znovu za 15 minut.', login_sites_request($u['email']));
        $this->assertCount(LOGIN_SITES_PER_EMAIL, $this->mails());
    }

    // ---------- 7. Názvy odkazů ----------

    public function testMenuAndFooterWording(): void
    {
        $layout = (string) file_get_contents($this->root . '/app/views/platform/site_layout.php');
        $this->assertStringNotContainsString('Pro správce domů', $layout);
        $this->assertSame(1, substr_count($layout, '>Pro správcovské firmy</a>'), 'patička');
        $this->assertStringContainsString("'/pro-spravce' => 'Správcovské firmy'", $layout, 'nabídka Pro koho');
        $this->assertStringNotContainsString('Správa platformy', $layout);
        $this->assertStringContainsString("url('/sprava') ?>\" rel=\"nofollow\">Pro provozovatele</a>", $layout);
    }

    // ---------- 8. Partneři ----------

    public function testPartnerContactAddressIsVisible(): void
    {
        $old = pset('contact_email');
        try {
            pset_save('contact_email', 'partneri@example.org');
            $html = $this->view('platform/for_managers.php', ['demo' => null]);
            // Od 12/2026 žádost o účet formulářem (schvaluje provozovatel), ne odkazem na e-mail.
            $this->assertStringContainsString('/pro-spravce/ucet', $html);
            $this->assertStringNotContainsString('mailto:', $html);
        } finally {
            pset_save('contact_email', $old);
        }
    }

    public function testPartnerLoginAddressNeverEndsIn404(): void
    {
        $this->assertSame('', partner_login_path_action('/prihlaseni', false, false), 'nepřihlášený: běžné přihlášení');
        $this->assertSame('portal', partner_login_path_action('/prihlaseni', true, false), 'přihlášený pracovník jde do portálu');
        $this->assertSame('login', partner_login_path_action('/prihlaseni', true, true), 'návštěvník ukázky dostane přihlášení');
        $this->assertSame('', partner_login_path_action('/domy', true, true));
        $portal = (string) file_get_contents($this->root . '/app/partner_portal.php');
        $at = strpos($portal, "partner_login_path_action(\$PATH, (bool) \$pu, \$GLOBALS['PARTNER_DEMO'])");
        $this->assertNotFalse($at);
        $this->assertLessThan(strpos($portal, 'if (!$pu) {'), $at, 'rozhoduje se před přihlašovací stránkou');
    }
}
