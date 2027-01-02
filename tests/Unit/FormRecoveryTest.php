<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Stavy rozhraní hlavního webu: rozepsaný text se po chybě, vypršení formuláře nebo odhlášení vrátí do formuláře,
 * dvojí odeslání nezaloží dvě hlášení, vypnutá část webu řekne proč, prázdné seznamy vedou k první akci. Smyšlená data.
 */
final class FormRecoveryTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_HOST'] = 'dum.example.test';
        $GLOBALS['PATH'] = '/zavady';
        unset($GLOBALS['EXPIRED_UID']);
    }
    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $GLOBALS['PATH'] = '/';
        unset($GLOBALS['EXPIRED_UID']);
        parent::tearDown();
    }

    public function testOnlyTextFieldsAreKeptNeverSecrets(): void
    {
        $f = keep_input_fields(['_csrf' => 'x', 'subject' => 'Kape kohoutek', 'body' => "Ve sklepě\nu kotelny", 'password' => 'tajne', 'new_heslo' => 'x',
            'totp_code' => '123456', 'kod' => '1234', 'token' => 'abc', 'location' => '', 'files' => ['a', 'b'], 'answer' => ['3' => 'ano', '4' => 'ne'], 'big' => str_repeat('a', 20001)]);
        $this->assertSame(['subject' => 'Kape kohoutek', 'body' => "Ve sklepě\nu kotelny", 'answer[3]' => 'ano', 'answer[4]' => 'ne'], $f);
        // PIN firmy, klíče a podpisy odkazů se neuschovávají ani nevypisují do stránky (12/2026).
        $f = keep_input_fields(['pin' => '4821', 'new_pin' => '1111', 'key' => 'abc', 'sig' => 'deadbeef', 'iban' => 'CZ00', 'pinned' => '1', 'assignee_id' => '3', 'note' => 'Hotovo']);
        $this->assertSame(['pinned' => '1', 'assignee_id' => '3', 'note' => 'Hotovo'], $f);
    }

    public function testForeignSiteCannotPrefillForm(): void
    {
        $name = session_name();
        $cookie = $_COOKIE;
        try {
            unset($_COOKIE[$name], $_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN']);
            $this->assertFalse(form_from_own_site(), 'bez cookie relace (SameSite) jde o odeslání z cizího webu');
            $_COOKIE[$name] = 'x';
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
            $this->assertFalse(form_from_own_site());
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-site';
            $this->assertFalse(form_from_own_site(), 'jiný web domu na stejné doméně také ne');
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
            $this->assertTrue(form_from_own_site());
            unset($_SERVER['HTTP_SEC_FETCH_SITE']);
            $_SERVER['HTTP_ORIGIN'] = 'https://utocnik.example';
            $this->assertFalse(form_from_own_site());
            $_SERVER['HTTP_ORIGIN'] = 'null';
            $this->assertFalse(form_from_own_site());
            $_SERVER['HTTP_ORIGIN'] = 'https://dum.example.test';
            $this->assertTrue(form_from_own_site());
            unset($_SERVER['HTTP_ORIGIN']);
            $this->assertTrue(form_from_own_site(), 'starší prohlížeč bez hlaviček: rozhoduje cookie relace');
        } finally {
            $_COOKIE = $cookie;
        }
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/lib.php');
        $this->assertStringContainsString("if (form_from_own_site()) {\n        keep_input(\$back, \$expired ?: null);", $src,
            'vypršelý formulář: jen z vlastního webu, a přihlášenému patří jeho text');
    }

    public function testFlashErrorKeepsTextForTheFormAfterRedirect(): void
    {
        $u = $this->loginAs('resident');
        $_POST = ['_csrf' => csrf_token(), 'subject' => 'Kape kohoutek', 'body' => 'Ve sklepě u kotelny'];
        flash('Přílohu se nepodařilo nahrát.', 'error');
        $o = $_SESSION['old_input'];
        $this->assertSame(url('/zavady'), $o['action']);
        $this->assertSame((int) $u['id'], $o['owner']);
        $this->assertNull($o['back'], 'cíl určí až redirect()');
        $_SESSION['old_input']['back'] = '/zavady';   // co udělá redirect('/zavady') (ten končí exit)

        // Jiná stránka uschovaný text nevezme, stránka s formulářem ano – a jen jednou.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $GLOBALS['PATH'] = '/diskuze';
        $this->assertNull(old_input_take());
        $GLOBALS['PATH'] = '/zavady';
        $this->assertSame(['action' => url('/zavady'), 'fields' => ['subject' => 'Kape kohoutek', 'body' => 'Ve sklepě u kotelny']], old_input_take());
        $this->assertNull(old_input_take());
    }

    public function testHandlerThatRendersItselfDropsKeptText(): void
    {
        $this->loginAs('resident');
        $_POST = ['body' => 'Text'];
        flash('Chyba', 'error');
        $this->assertNull(old_input_take(), 'bez přesměrování obsluha formulář vykreslila sama');
        $this->assertArrayNotHasKey('old_input', $_SESSION);
    }

    public function testKeptTextExpiresAndNeverGoesToSomeoneElse(): void
    {
        $owner = $this->loginAs('resident');
        $_POST = ['body' => 'Soukromá zpráva výboru'];
        keep_input('/zavady');
        $_SESSION['old_input']['at'] = time() - KEEP_INPUT_TTL - 1;
        $GLOBALS['PATH'] = '/zavady';
        $this->assertNull(old_input_take(), 'po 30 minutách už ne');

        // Odhlášený vlastník → přihlásí se někdo jiný: text se mu neukáže a zahodí se.
        keep_input('/zavady', (int) $owner['id']);
        $other = one("SELECT * FROM users WHERE active = 1 AND id <> ? ORDER BY id LIMIT 1", [$owner['id']]);
        @login_user($other);   // bez běžící relace PHP jen upozorní na session_regenerate_id
        user(true);
        $this->assertArrayNotHasKey('old_input', $_SESSION, 'jinému uživateli se text nepřenese');

        // Text bez vlastníka (napsaný nepřihlášeně, třeba podvržený cizím webem) si přihlášením nikdo nepřivlastní.
        $_SESSION = ['old_input' => ['action' => url('/zavady'), 'fields' => ['body' => 'Cizí text'], 'at' => time(), 'owner' => 0, 'back' => '/zavady']];
        @login_user($owner);
        $this->assertArrayNotHasKey('old_input', $_SESSION);

        // Týž vlastník: přenese se přes přihlášení a vrátí se na stránce formuláře.
        $_SESSION = ['old_input' => ['action' => url('/zavady'), 'fields' => ['body' => 'Text'], 'at' => time(), 'owner' => (int) $owner['id'], 'back' => '/zavady']];
        $GLOBALS['PATH'] = '/prihlaseni';
        $this->assertNull(old_input_take(), 'na přihlašovací stránce cestou se nic nevyplňuje');
        @login_user($owner);
        user(true);
        $GLOBALS['PATH'] = '/zavady';
        $this->assertSame(['body' => 'Text'], old_input_take()['fields']);
    }

    public function testKeptTextSurvivesTwoFactorStep(): void
    {
        // Mezikrok s kódem z aplikace přepisuje relaci: text vlastníka se musí přenést (12/2026), cizí ne.
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_public.php');
        $pos = strpos($src, "'pending' => ['uid' => (int) \$u['id']");
        $this->assertNotFalse($pos);
        $tail = substr($src, $pos, 400);
        $this->assertStringContainsString("if (\$old && (int) \$old['owner'] === (int) \$u['id']) {", $tail);
        $this->assertStringContainsString("\$_SESSION['old_input'] = \$old;", $tail);
        $this->assertStringContainsString("\$old = \$_SESSION['old_input'] ?? null;", substr($src, $pos - 200, 200));
    }

    public function testBackPathOnlyFromTheSameSite(): void
    {
        $GLOBALS['PATH'] = '/diskuze/5';
        $_SERVER['HTTP_REFERER'] = 'https://dum.example.test' . url('/zavady?zpet=admin');
        $this->assertSame('/zavady?zpet=admin', form_back_path());
        $_SERVER['HTTP_REFERER'] = 'https://utocnik.example/zavady';
        $this->assertSame('/diskuze/5', form_back_path());
        $_SERVER['HTTP_REFERER'] = 'https://dum.example.test//utocnik.example/x';
        $this->assertSame('/diskuze/5', form_back_path());
        unset($_SERVER['HTTP_REFERER']);
        $this->assertSame('/diskuze/5', form_back_path());
    }

    public function testWiringInRoutesLayoutAndScript(): void
    {
        $root = dirname(__DIR__, 2);
        $lib = file_get_contents($root . '/app/lib.php');
        $this->assertStringContainsString("csrf_expired_recover();", $lib, 'vypršelý formulář nekončí holou chybou');
        $this->assertStringContainsString("\$_SESSION['old_input']['back'] = \$path;", $lib, 'redirect() určí stránku pro vrácení textu');
        $this->assertStringContainsString("Přihlašovací stránka byla otevřená dlouho", $lib);
        $this->assertStringContainsString("\$GLOBALS['EXPIRED_UID'] = (int) \$_SESSION['uid'];", file_get_contents($root . '/index.php'));
        $this->assertStringContainsString('echo server_error_page($e);', file_get_contents($root . '/index.php'));
        $this->assertStringContainsString('feature_off_page($label)', file_get_contents($root . '/index.php'));
        $this->assertStringContainsString('data-old-input=', file_get_contents($root . '/app/views/layout.php'));
        $js = file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("document.querySelector('[data-old-input]')", $js);
        $this->assertStringContainsString('if (f.dataset.busy) { e.preventDefault(); return; }', $js, 'druhé kliknutí se neodešle');
        // Návrat Zpět obnoví jen tlačítko, ne buňky tabulek s data-label (sčítání hlasů, úkoly ze zápisu).
        $this->assertStringContainsString("form.querySelectorAll('button[data-busy-label]')", $js);
        $this->assertStringNotContainsString('dataset.label', $js);
        $this->assertStringContainsString('if (navigator.onLine === false) { e.preventDefault();', $js, 'bez připojení se neodešle');
        // Fronta shromáždění: výpadek serveru ji nesmaže.
        $this->assertStringContainsString('if (r.status >= 500 || r.status === 400', $js);
    }

    public function testServerErrorPageKeepsTextAndGivesCode(): void
    {
        $this->loginAs('resident');
        $_POST = ['subject' => 'Nesvítí chodba', 'body' => 'Ve 3. patře'];
        $_SERVER['HTTP_REFERER'] = 'https://dum.example.test' . url('/zavady');
        $html = server_error_page(new \RuntimeException('test'));
        $this->assertStringContainsString('Něco se na webu pokazilo', $html);
        $this->assertStringContainsString('Zpět k formuláři', $html);
        $this->assertMatchesRegularExpression('~kód <strong>[0-9A-F]{6}</strong>~', $html);
        $this->assertStringNotContainsString('RuntimeException', $html, 'technické podrobnosti se návštěvníkovi neukazují');
        $this->assertSame('/zavady', $_SESSION['old_input']['back']);
    }

    public function testFeatureOffPageExplainsAndOffersSwitch(): void
    {
        $this->loginAs('admin');
        ob_start();
        try {
            // feature_off_page končí exit – vykreslí se jen pohled, jak ho dostane rozvržení
            $action = ['/admin/nastaveni#menu', 'Zapnout v Nastavení → Obyvatelé a menu'];
            $title = 'Tato část webu není zapnutá';
            $message = 'Část „Diskuze“ výbor na webu domu nezapnul.';
            require dirname(__DIR__, 2) . '/app/views/error.php';
        } finally {
            $html = ob_get_clean();
        }
        $this->assertStringContainsString('/admin/nastaveni#menu', $html);
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/lib.php');
        $this->assertStringContainsString("'Tato část webu není zapnutá'", $src);
        $this->assertStringContainsString("Pokud ji potřebujete, napište prosím výboru.", $src);
    }

    public function testDuplicateSubmissionsAreGuarded(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/routes_member.php');
        $this->assertSame(3, substr_count($src, 'date(\'Y-m-d H:i:s\', time() - 120)'), 'závada, nové téma a odpověď v diskuzi');
    }

    public function testEmptyAdminListsLeadToFirstAction(): void
    {
        $v = dirname(__DIR__, 2) . '/app/views/admin/';
        $this->assertStringContainsString('Napsat první aktualitu', file_get_contents($v . 'posts.php'));
        $this->assertStringContainsString('+ Přidat první kontakt', file_get_contents($v . 'contacts.php'));
        $this->assertStringContainsString('empty_crud($slug, $def, $links)', file_get_contents($v . 'crud_list.php'));
        // Prázdný seznam kontaktů nevypíše osiřelou hlavičku tabulky.
        $html = render_to_string_contacts([]);
        $this->assertStringNotContainsString('<th>Skupina</th>', $html);
        $this->assertStringNotContainsString('</table>', $html);
    }

    public function testLoginReturnKeepsQuery(): void
    {
        $this->assertStringContainsString("PHP_URL_QUERY", file_get_contents(dirname(__DIR__, 2) . '/app/lib.php'));
    }
}

function render_to_string_contacts(array $contacts): string
{
    ob_start();
    include dirname(__DIR__, 2) . '/app/views/admin/contacts.php';
    return (string) ob_get_clean();
}
