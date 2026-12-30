<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Spuštění webu (app/start_lib.php, app/views/admin/start.php): lineární cesta po založení místo prázdného přehledu. */
final class StartTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('api_ready')) {
            api_ready();   // tabulky založit mimo transakci (ROLLBACK by je jinak zrušil a api_ready si pamatuje, že jsou)
        }
        db()->beginTransaction();   // každý test si stav webu upraví a na konci se vrátí
    }

    protected function tearDown(): void
    {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        setting('__reset');
        unset($_SESSION['start_step']);
        parent::tearDown();
    }

    private function fresh(): void
    {
        q('DELETE FROM mailings');
        q("DELETE FROM settings WHERE `key` IN ('launched_at', 'onb_hidden', 'start_from', 'start_preview', 'start_welcome_ok', 'start_plakat_done') OR `key` LIKE 'start_skip_%'");
        setting('__reset');
    }

    public function testNewWebIsNotLaunchedUntilAnnounced(): void
    {
        $this->fresh();
        $this->assertFalse(start_launched());
        q("INSERT INTO mailings (subject, body, audience, sent_at) VALUES ('Náš dům má nový web', 'Text', 'all', datetime('now'))");
        $this->assertTrue(start_launched(), 'první hromadný e-mail = web je spuštěný');
    }

    public function testStepsKnowWhatIsDoneConcretely(): void
    {
        $this->fresh();
        $s = start_summary();
        $this->assertSame(['dum', 'obsah', 'lide', 'kontrola', 'spustit'], array_keys($s['phases']));
        $this->assertArrayNotHasKey('prevod', $s['steps'], 'bez odpovědi „Odkud začínáte“ se převod nenabízí');
        $units = (int) val('SELECT COUNT(*) FROM units');
        $this->assertGreaterThan(0, $units, 'ukázkový dům má jednotky');
        $this->assertTrue($s['steps']['jednotky']['done']);
        $this->assertStringContainsString($units . ' jednot', $s['steps']['jednotky']['summary']);
        $this->assertStringContainsString('podíly dávají', $s['steps']['jednotky']['summary']);
        $this->assertFalse($s['steps']['spustit']['done']);
        $firstOpen = array_values(array_filter($s['steps'], fn($x) => !$x['done']))[0];
        $this->assertSame($firstOpen['phase'], $s['current'], 'aktuální fáze = první s nehotovým krokem');

        start_setting('start_from', 'prevod');
        $this->assertArrayHasKey('prevod', start_steps(), 'se starým webem je první krok převod');
        $this->assertSame('dum', start_steps()['prevod']['phase']);
    }

    public function testOptionalStepsCanBeSkippedRequiredNot(): void
    {
        $this->fresh();
        $this->assertFalse(start_steps()['nahled']['required']);
        start_setting('start_skip_nahled', '1');
        $this->assertTrue(start_steps()['nahled']['done']);
        $this->assertTrue(start_steps()['nahled']['skipped']);
        $this->assertTrue(start_steps()['jednotky']['required']);
    }

    /** 12/2026: úkol vytisknout plakát „Zkoušíme nový web“ a vyvěsit ho na nástěnku v každém vchodu; potvrzuje správce. */
    public function testPosterInEveryEntranceStep(): void
    {
        $this->fresh();
        $st = start_steps();
        $this->assertArrayHasKey('plakat', $st);
        $this->assertSame('spustit', $st['plakat']['phase']);
        $this->assertTrue($st['plakat']['required']);
        $this->assertFalse($st['plakat']['done'], 'web vyvěšení nepozná sám');
        $this->assertSame('/admin/plakat?zkouska=1', $st['plakat']['href'], 'vede na plakát „Zkoušíme nový web“');
        $ents = array_values(array_filter(entrances(), fn($e) => $e !== ''));
        if (count($ents) > 1) {
            $this->assertStringContainsString(count($ents) . '× – na nástěnku v každém vchodu (' . implode(', ', $ents) . ')', $st['plakat']['why']);
        }
        $keys = array_keys($st);
        $this->assertLessThan(array_search('spustit', $keys, true), array_search('plakat', $keys, true), 'před oznámením');
        $this->assertContains('plakat', array_column(start_summary()['blocking'], 'key'));
        start_setting('start_plakat_done', '2026-12-04 10:00:00');
        $st = start_steps();
        $this->assertTrue($st['plakat']['done']);
        $this->assertSame('Vyvěšeno 4. 12. 2026', $st['plakat']['summary']);
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_onboarding.php');
        $this->assertStringContainsString("'/admin/start/plakat-hotovo'", $routes);
        $this->assertStringContainsString('Plakáty visí', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/start.php'));
    }

    public function testSharesProblemIsReported(): void
    {
        $this->fresh();
        $id = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        q("UPDATE units SET share = '1/1' WHERE id = ?", [$id]);
        $this->assertStringContainsString('Součet podílů není 100 %', start_steps()['jednotky']['problem']);
    }

    public function testBarOnlyWhileLaunching(): void
    {
        $this->fresh();
        $_SESSION['start_step'] = 'kontakty';
        $this->assertSame('Kontakty a havarijní čísla', start_active_step()['title']);
        q("INSERT INTO mailings (subject, body, audience, sent_at) VALUES ('x', 'y', 'all', datetime('now'))");
        $this->assertNull(start_active_step(), 'po spuštění už lišta není');
    }

    /** 12/2026: lišta svítila i na stránkách, kam správce odešel sám, a ukazovala číslo jiné fáze. */
    public function testBarStaysOnPagesOfItsStep(): void
    {
        $this->fresh();
        $_SESSION['start_step'] = 'plakat';
        $this->assertSame(5, start_active_step('/admin/plakat')['index'], 'číslo fáze kroku, ne první nehotové');
        $this->assertNull(start_active_step('/admin/predplatne'));
        $_SESSION['start_step'] = 'lide';
        $this->assertNotNull(start_active_step('/admin/uzivatele/zadosti'));
        $_SESSION['start_step'] = 'nahled';
        $this->assertNotNull(start_active_step('/dokumenty'));
        $this->assertNull(start_active_step('/admin/papiry'));
    }

    /** Na telefonu jednotky založit nejde: další fáze na ně nečeká a Dům zůstane otevřený také. */
    public function testUnitsLeftForComputerDoNotBlockNextPhase(): void
    {
        $this->fresh();
        start_setting('start_from', 'nula');
        q('DELETE FROM units');
        $s = start_summary();
        $left = array_keys(array_filter($s['phases']['dum']['steps'], fn($x) => !$x['done']));
        $this->assertSame(['jednotky'], $left);
        $this->assertSame('dum', $s['also']);
        $this->assertNotSame('dum', $s['current']);
    }

    public function testEmergencyNumbersInOneTap(): void
    {
        q('DELETE FROM contacts');
        contacts_add_emergency(db());
        $this->assertSame(count(PREP_EMERGENCY), (int) val("SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'"));
        $this->assertStringContainsString("if (!val(\"SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'\"))", (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_onboarding.php'), 'podruhé nic nezdvojí');
    }

    /** Nabídka Face ID počká, dokud správce web nespustí. */
    public function testPasskeyOfferWaitsForLaunch(): void
    {
        $this->fresh();
        $this->loginAs('admin');
        $_SESSION['pk_offer'] = 1;
        $this->assertSame('', passkey_offer_html('/admin'));
        $this->assertArrayHasKey('pk_offer', $_SESSION);
        unset($_SESSION['pk_offer']);
    }

    public function testPageShowsQuestionThenPhases(): void
    {
        $this->fresh();
        $this->loginAs('admin');
        $focus = '';
        $render = function () use (&$focus): string {
            $st = start_summary();
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/admin/start.php';
            return (string) ob_get_clean();
        };
        $q = $render();
        $this->assertStringContainsString('Odkud začínáte?', $q);
        $this->assertStringNotContainsString('st-phase', $q, 'před odpovědí jen otázka');
        start_setting('start_from', 'nula');
        $p = $render();
        $this->assertSame(5, substr_count($p, 'class="card st-phase'));
        $this->assertSame(1, substr_count($p, '" open id="faze-'), 'otevřená je jen aktuální fáze');
        $focus = 'spustit';
        $back = $render();
        $this->assertStringContainsString('" open id="faze-spustit"', $back, 'po návratu z kroku 5 je otevřená jeho fáze');
        $this->assertStringContainsString("id.startsWith('krok-')", (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'), 'stránka sjede na krok');
        $this->assertStringContainsString('Krok ', $p);
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("redirect('/admin/start')", (string) file_get_contents($root . '/app/routes_admin.php'), 'přehled před spuštěním vede sem');
        $this->assertStringContainsString("redirect('/admin/start')", (string) file_get_contents($root . '/app/routes_billing.php'), 'po založení rovnou sem');
    }

    /** Převod jde uzavřít (zrušený klíč nebo „Převod je hotový“); pozvání jen odkazem s QR kódem stačí; spuštění bez e-mailu. */
    public function testMigrationJoinLinkAndLaunchWithoutMail(): void
    {
        $this->fresh();
        start_setting('start_from', 'prevod');
        q("DELETE FROM settings WHERE `key` IN ('start_prevod_done', 'join_on')");
        setting('__reset');
        start_setting('start_prevod_done', '1');
        $this->assertTrue(start_steps()['prevod']['done'], '„Převod je hotový“ krok uzavře');

        q("DELETE FROM users WHERE role <> 'admin'");
        q('DELETE FROM unit_requests');
        $this->assertFalse(start_steps()['lide']['done']);
        start_setting('join_token', str_repeat('a', 24));
        start_setting('join_on', '1');
        $this->assertTrue(start_steps()['lide']['done'], 'zapnutý odkaz pro registraci stačí');
        $this->assertStringContainsString('odkaz pro registraci zapnutý', start_steps()['lide']['summary']);

        $this->assertFalse(start_launched());
        start_setting('launched_at', date('Y-m-d H:i:s'));
        $this->assertTrue(start_launched(), 'spuštění bez e-mailu (jen plakát a QR kód)');
        $this->assertStringContainsString("start_setting('start_prevod_done', '1')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_api.php'), 'zrušení klíče = převod hotový');
    }
}
