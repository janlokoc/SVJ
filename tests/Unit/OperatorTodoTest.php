<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Konzole → Co je potřeba zařídit (app/ext/zarizeni_lib.php, app/operator_todo_data.php): postup a stav bez čtení souboru. */
final class OperatorTodoTest extends TestCase
{
    public function testItemsHaveDetailedStepsAndKnownBeta(): void
    {
        $items = operator_todo();
        foreach (['cron', 'katastr-api', 'api-klic', 'provozovatel', 'sso-google', 'sso-microsoft', 'sso-facebook', 'sso-apple', 'sms', 'katastr', 'exekuce', 'bankid', 'google-play', 'isir'] as $k) {
            $this->assertArrayHasKey($k, $items, $k);
        }
        foreach ($items as $k => $t) {
            $this->assertGreaterThanOrEqual(2, count($t['steps']), "$k: podrobný postup");
            $this->assertTrue($t['beta'] === '' || isset(BETA_FEATURES[$t['beta']]), "$k: beta klíč");
            $this->assertIsBool($t['ready']);
            $this->assertStringNotContainsString('swk_', $t['config'], 'žádné skutečné klíče');
        }
        $this->assertSame('/sso/callback/facebook', $items['sso-facebook']['callback']);
        $this->assertStringContainsString("'facebook' => ['app_id'", $items['sso-facebook']['config']);
        $this->assertSame('/sso/callback/apple', $items['sso-apple']['callback']);
        $this->assertFalse($items['sso-apple']['ready'], 'bez údajů v config.php čeká');
    }

    /** Rozhodnutí provozovatele 2. 1. 2027: v konzoli je vše, co je na provozovateli, v pořadí podle naléhavosti a pod tím zbytek. */
    public function testNextTasksComeFirstInGivenOrder(): void
    {
        $items = array_filter(operator_todo(), fn($t) => !$t['priority']);
        $this->assertSame([], array_diff(OPERATOR_TODO_NEXT, array_keys(operator_todo())), 'na řadě je jen existující úkol');
        $this->assertSame(OPERATOR_TODO_NEXT, array_slice(array_keys($items), 0, count(OPERATOR_TODO_NEXT)));
        $this->assertArrayNotHasKey('reklama', $items, 'účet Sklik už běží');
        foreach (['sklik-dotazy', 'zaloha-otevrit', 'jednani-domu', 'sms-smlouva', 'facebook-stranka', 'dopisy-vyborum'] as $k) {
            $this->assertTrue($items[$k]['manual'], $k);
            $this->assertFalse($items[$k]['ready'], $k);
            $this->assertLessThanOrEqual(5, count($items[$k]['steps']), $k . ': krátký postup');
        }
        // Reklama jde jen přes Sklik: Google účtuje ze zahraničí a neplátci DPH by tím vznikla registrace.
        $this->assertStringNotContainsString('Google Ads', json_encode($items, JSON_UNESCAPED_UNICODE));
        $showDone = $showParked = false;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/zarizeni/console.php';
        $html = (string) ob_get_clean();
        $this->assertSame(1, substr_count($html, '<h2>Na řadě teď</h2>'));
        $this->assertSame(1, substr_count($html, '<h2>Později</h2>'));
        $this->assertSame(1, preg_match_all('~<details class="card zar-item[^>]* open>~', $html), 'rozbalený je jen první úkol');
    }

    /** Měsíční úkol se po čtyřech týdnech vrátí; staré potvrzení „1“ už neplatí. */
    public function testMonthlyTaskReturns(): void
    {
        $old = pset('todo_done_search-dotazy');
        try {
            foreach (['1' => false, date('Y-m-d') => true, date('Y-m-d', strtotime('-27 days')) => true, date('Y-m-d', strtotime('-28 days')) => false] as $v => $ready) {
                pset_save('todo_done_search-dotazy', (string) $v);
                $this->assertSame($ready, operator_todo()['search-dotazy']['ready'], (string) $v);
            }
        } finally {
            pset_save('todo_done_search-dotazy', $old);
        }
    }

    /** Převod hostingu a domény web nepozná: čeká na potvrzení a je mezi úkoly nahoře; jméno ani IČO ve veřejném kódu není. */
    public function testHostingTransferIsConfirmedByOperator(): void
    {
        $t = operator_todo()['hosting-provozovatel'];
        $this->assertTrue($t['manual']);
        $this->assertFalse($t['ready']);
        $this->assertFalse($t['parked']);
        $text = implode(' ', $t['steps']);
        $this->assertStringContainsString('potvrdit ji musí oba', $text);
        $this->assertStringContainsString('DNS) neměňte', $text);
        $this->assertDoesNotMatchRegularExpression('/\\b\\d{8}\\b/', $text);
        try {
            pset_save('todo_done_hosting-provozovatel', '1');
            $this->assertTrue(operator_todo()['hosting-provozovatel']['ready']);
        } finally {
            pq("DELETE FROM platform_settings WHERE key = 'todo_done_hosting-provozovatel'");
            pset('__reset');
        }
    }

    /** Stav podle config.php: v testech není nic nastavené, kromě ISIR (nic se nezařizuje). */
    public function testStatusFromConfig(): void
    {
        $items = operator_todo();
        $this->assertFalse($items['sso-facebook']['ready']);
        $this->assertStringContainsString('app_id', $items['sso-facebook']['missing']);
        $this->assertTrue($items['isir']['ready']);
        $this->assertSame(count(array_filter($items, fn($t) => !$t['ready'] && !$t['parked'])), operator_todo_open());
    }

    public function testPageAndMenu(): void
    {
        $root = dirname(__DIR__, 2);
        $items = operator_todo();
        $title = 'x';
        ob_start();
        require $root . '/app/views/ext/zarizeni/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Co je potřeba zařídit', $html);
        $this->assertStringContainsString('Meta', $html);
        $this->assertStringContainsString('/sso/callback/google', $html);
        $this->assertStringContainsString('/sso/callback/facebook', $html, 'Facebook se zařizuje od 2. 1. 2027');
        $this->assertStringNotContainsString('/sso/callback/microsoft', $html, 'zaparkované úkoly nejsou mezi čekajícími');
        $this->assertSame(['podpora', '/zarizeni'], [console_current('/zarizeni')[0], console_current('/zarizeni')[1][0]]);
        $this->assertSame('obsah', console_current('/sms')[0], 'SMS brána je v menu konzole');
    }

    /** Přihlášení přes další účty spuštěné migrací v43 (Google nastavený); Apple se nepodporuje. */
    public function testSsoLaunchedAndApplePrepared(): void
    {
        $this->assertStringContainsString("INSERT INTO platform_settings (key, value) VALUES ('beta_sso', 'on');", (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php'));
        $this->assertSame(['google', 'apple', 'facebook', 'microsoft'], array_keys(SSO_PROVIDERS));
        $this->assertSame('Přihlášení přes Google', BETA_FEATURES['sso'][0]);
        foreach (['sso-microsoft', 'sso-apple'] as $k) {
            $this->assertTrue(operator_todo()[$k]['parked'], $k . ': přidá se, až o to bude zájem (25. 12. 2026)');
        }
        foreach (['google-play', 'app-store'] as $k) {
            $this->assertTrue(operator_todo()[$k]['parked'], $k . ': aplikace počkají na zájem SVJ (28. 12. 2026)');
        }
        $this->assertFalse(operator_todo()['sso-google']['parked']);
        $this->assertFalse(operator_todo()['sso-facebook']['parked']);
        try {
            pset_save('todo_parked_sso-apple', '0');
            $this->assertFalse(operator_todo()['sso-apple']['parked'], 'tlačítko „Vrátit mezi čekající“ platí i pro ně');
        } finally {
            pq("DELETE FROM platform_settings WHERE key = 'todo_parked_sso-apple'");
            pset('__reset');
        }
    }

    /** SMS: „nastaveno“ až s vybranou bránou v konzoli a všemi jejími údaji; jinak stránka napíše, co přesně chybí. */
    public function testSmsTellsWhatIsMissing(): void
    {
        $old = pset('sms_provider');
        try {
            pset_save('sms_provider', 'log');
            $t = operator_todo()['sms'];
            $this->assertFalse($t['ready']);
            $this->assertStringContainsString('není vybraná brána', $t['missing']);
            pset_save('sms_provider', 'gosms');
            $t = operator_todo()['sms'];
            $this->assertFalse($t['ready'], 'v testech config.php údaje GoSMS nemá');
            $this->assertStringContainsString('gosms_channel', $t['missing']);
        } finally {
            pset_save('sms_provider', $old);
        }
    }

    /** Úkoly, které web nepozná: potvrzení tlačítkem Hotovo (a vrácení). */
    public function testManualTasksConfirmedByButton(): void
    {
        $old = pset('todo_done_api-klic');
        try {
            pset_save('todo_done_api-klic', '');
            $items = operator_todo();
            $this->assertFalse($items['api-klic']['ready']);
            $this->assertTrue($items['api-klic']['manual']);
            $this->assertFalse($items['cron']['manual']);
            pset_save('todo_done_api-klic', '1');
            $this->assertTrue(operator_todo()['api-klic']['ready']);
        } finally {
            pset_save('todo_done_api-klic', $old);
        }
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("~^/zarizeni/hotovo/([a-z0-9-]+)$~", (string) file_get_contents($root . '/app/ext/console_zarizeni.php'));
        $items = operator_todo();
        $title = 'x';
        ob_start();
        require $root . '/app/views/ext/zarizeni/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('/zarizeni/hotovo/api-klic', $html);
    }

    /** Hlas do videa: ruční úkol; klíč se nikdy nevkládá do chatu ani do konzole, jen do nastavení prostředí. */
    /** Výpadky 6.–9. 12. 2026: nový klíč (starý úkol mohl být odkliknutý), všechny časy a nejdřív kontrola záznamu pomalých požadavků. */
    public function testHostingOutageTaskListsAllIncidents(): void
    {
        $all = operator_todo();
        $this->assertArrayNotHasKey('hosting-vypadek', $all);
        $t = $all['hosting-vypadky'];
        $this->assertTrue($t['manual']);
        $text = $t['why'] . ' ' . implode(' ', $t['steps']);
        foreach (['17:52', '23:05', '23:32', '0:59', 'Diagnostika rychlosti', '8:43'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
    }

    /** Splněné úkoly jsou schované, ukáže je až odkaz „Zobrazit splněné“ (?vse=1). */
    public function testDoneTasksHiddenByDefault(): void
    {
        $old = pset('todo_done_api-klic');
        $root = dirname(__DIR__, 2);
        $title = 'x';
        $page = function (bool $showDone) use ($root, $title): string {
            $items = operator_todo();
            ob_start();
            require $root . '/app/views/ext/zarizeni/console.php';
            return (string) ob_get_clean();
        };
        try {
            pset_save('todo_done_api-klic', '1');
            $html = $page(false);
            $this->assertStringNotContainsString('id="api-klic"', $html);
            $this->assertMatchesRegularExpression('~Zobrazit splněné \(\d+\)~', $html);
            $html = $page(true);
            $this->assertStringContainsString('id="api-klic"', $html);
            $this->assertStringContainsString('Vrátit mezi čekající', $html);
            $this->assertStringContainsString('Zpět na čekající', $html);
            pset_save('todo_done_api-klic', '');
            $this->assertStringContainsString('id="api-klic"', $page(false));
        } finally {
            pset_save('todo_done_api-klic', $old);
        }
        $this->assertStringContainsString("'showDone' => (\$_GET['vse'] ?? '') === '1'", (string) file_get_contents($root . '/app/ext/console_zarizeni.php'));
    }

    /** Každý úkol má datum vzniku; seznam je od nejnovějšího. */
    public function testTasksHaveDateAndNewestFirst(): void
    {
        $data = require dirname(__DIR__, 2) . '/app/operator_todo_data.php';
        foreach (array_keys($data) as $k) {
            $this->assertArrayHasKey($k, OPERATOR_TODO_ADDED, "Úkol $k nemá datum v OPERATOR_TODO_ADDED");
            $this->assertMatchesRegularExpression('~^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$~', OPERATOR_TODO_ADDED[$k]);
        }
        $dates = array_column(array_filter(operator_todo(), fn($t) => !$t['priority'] && !$t['next']), 'added');   // naléhavé a na řadě jsou nad tím
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
    }

    /** Zaparkovaný úkol zmizí z čekajících i z počtu a je pod „Zobrazit zaparkované“; vrátit jde tlačítkem. */
    public function testParkingTask(): void
    {
        $key = (string) array_key_first(array_filter(operator_todo(), fn($t) => !$t['ready'] && !$t['parked']));
        $this->assertNotSame('', $key);
        $old = pset('todo_parked_' . $key);
        $root = dirname(__DIR__, 2);
        $title = 'x';
        $page = function (bool $showParked) use ($root, $title): string {
            $items = operator_todo();
            $showDone = false;
            ob_start();
            require $root . '/app/views/ext/zarizeni/console.php';
            return (string) ob_get_clean();
        };
        try {
            pset_save('todo_parked_' . $key, '');
            $before = operator_todo_open();
            $this->assertStringContainsString('/zarizeni/parkovat/' . $key, $page(false));
            pset_save('todo_parked_' . $key, '1');
            $this->assertTrue(operator_todo()[$key]['parked']);
            $this->assertSame($before - 1, operator_todo_open());
            $html = $page(false);
            $this->assertStringNotContainsString('id="' . $key . '"', $html);
            $this->assertMatchesRegularExpression('~Zobrazit zaparkované \(\d+\)~', $html);
            $html = $page(true);
            $this->assertStringContainsString('id="' . $key . '"', $html);
            $this->assertStringContainsString('zaparkováno', $html);
            $this->assertStringContainsString('Vrátit mezi čekající', $html);
        } finally {
            pset_save('todo_parked_' . $key, $old);
        }
        $this->assertStringContainsString("~^/zarizeni/parkovat/([a-z0-9-]+)$~", (string) file_get_contents($root . '/app/ext/console_zarizeni.php'));
    }

    public function testVideoVoiceKeyTask(): void
    {
        $t = operator_todo()['hlas-videa'];
        $this->assertTrue($t['manual']);
        $steps = implode(' ', $t['steps']);
        $this->assertStringContainsString('Cloud Text-to-Speech API', $steps);
        $this->assertStringContainsString('NEVKLÁDEJTE do e-mailu', $steps);
        $this->assertStringContainsString('X-Goog-Api-Key', $steps);
    }

    /** Návrh #13: ukázka exportu z EDC bez osobních údajů, potvrzuje se tlačítkem. */
    public function testEdcExportSampleTask(): void
    {
        $t = operator_todo()['edc-podklady'];
        $this->assertTrue($t['manual']);
        $steps = implode(' ', $t['steps']);
        $this->assertStringContainsString('EAN', $steps);
        $this->assertStringContainsString('ne do veřejného repozitáře', $steps);
        $this->assertStringContainsString('1. 8. 2026', $steps);
    }

    /** 12/2026: úkoly jsou pokyny pro provozovatele, ne vzkazy asistenta („pošlete mi do chatu“, „upravím“). */
    public function testTextsAddressOperatorNotAssistant(): void
    {
        foreach (operator_todo() as $k => $t) {
            $text = $t['title'] . ' ' . $t['why'] . ' ' . implode(' ', $t['steps']);
            foreach (['/\bchatu?\b/u', '/(^|[\s(„])(mi|mně|mé)([\s:,.–)]|$)/u', '/\b(udělám|upravím|navrhnu|napojím|připravím|vyberu|zkusím|doporučuji|neposoudím|nastavím|doplním|vrátím|sestavím|vyzkouším|doladím)\b/u'] as $re) {
                $this->assertDoesNotMatchRegularExpression($re, $text, $k);
            }
        }
    }

    /** Plánovač: stav podle běhu /cron (cron_last) a klíče v config.php; Facebook až po ověření firmy a režimu Živé. */
    public function testCronAndFacebookSteps(): void
    {
        $old = pset('cron_last');
        try {
            pset_save('cron_last', '');
            $c = operator_todo()['cron'];
            $this->assertFalse($c['ready']);
            $this->assertNotSame('', $c['missing']);
            pset_save('cron_last', (string) time());
            $this->assertTrue(operator_todo()['cron']['ready']);
        } finally {
            pset_save('cron_last', $old);
        }
        $fb = implode(' ', operator_todo()['sso-facebook']['steps']);
        $this->assertStringContainsString('firemního portfolia', $fb);
        $this->assertStringContainsString('Teprve teď', $fb);
    }

    /** Aplikace do obchodů: stav podle údajů v konzoli a config.php, postup odkazuje na připravené podklady. */
    public function testMobileAppTasks(): void
    {
        $keys = ['twa_package', 'twa_sha256', 'ios_app_id', 'todo_done_google-play'];
        $old = array_combine($keys, array_map('pset', $keys));
        try {
            array_map(fn($k) => pset_save($k, ''), $keys);
            $t = operator_todo();
            $this->assertFalse($t['google-play']['ready']);
            $this->assertStringContainsString('název balíčku, otisk certifikátu', $t['google-play']['missing']);
            $this->assertTrue($t['app-store']['manual'], 'zveřejnění v obchodě web nepozná');
            $this->assertFalse($t['app-store']['ready']);
            $this->assertStringContainsString('Team ID', $t['app-store']['missing']);
            $this->assertStringContainsString('key_id, team_id, key', $t['app-store']['missing']);
            pset_save('twa_package', 'cz.spolecnyweb.app');
            $this->assertStringNotContainsString('název balíčku', operator_todo()['google-play']['missing']);
            pset_save('twa_sha256', implode(':', array_fill(0, 32, 'AB')));
            $t = operator_todo()['google-play'];
            $this->assertFalse($t['ready'], 'vyplněné údaje ještě neznamenají aplikaci v obchodě');
            $this->assertStringContainsString('Zbývá nahrání', $t['missing']);
            pset_save('todo_done_google-play', '1');
            $this->assertTrue(operator_todo()['google-play']['ready']);
            pset_save('twa_package', '');
            $this->assertFalse(operator_todo()['google-play']['ready'], 'bez údajů úkol uzavřít nejde');
            pset_save('ios_app_id', 'ABCDE12345.cz.spolecnyweb.app');
            $t = operator_todo()['app-store'];
            $this->assertFalse($t['ready'], 'bez klíče APNs upozornění nefungují');
            $this->assertStringNotContainsString('Team ID', $t['missing']);
        } finally {
            array_map(fn($k) => pset_save($k, $old[$k]), $keys);
        }
        $root = dirname(__DIR__, 2);
        foreach (['google-play' => ['mobile/android/README.md', 'cz.spolecnyweb.app', '12 lidmi', 'SHA-256', 'smazani-udaju'], 'app-store' => ['mobile/ios/README.md', 'Team ID', '.p8', 'review_notes.txt', 'TestFlight']] as $k => $needles) {
            $steps = implode(' ', operator_todo()[$k]['steps']);
            foreach ([...$needles, 'mobile/obchody/README.md', 'NEVKLÁDEJTE'] as $n) {
                $this->assertStringContainsString($n, $steps, $k);
            }
            preg_match_all('~mobile/obchody/[\w./-]+\.(?:md|txt)~', $steps, $m);
            foreach ($m[0] as $f) {
                $this->assertFileExists($root . '/' . $f, $k);
            }
        }
        $this->assertStringContainsString("'env' => 'production'", operator_todo()['app-store']['config']);
    }

    public function testKatastrApiStatusFromConfig(): void
    {
        $t = operator_todo()['katastr-api'];
        $this->assertFalse($t['ready'], 'v testech klíč není');
        $this->assertStringContainsString('katastr_api', $t['missing']);
        $this->assertStringContainsString('registrace.cuzk.gov.cz', implode(' ', $t['steps']));
        $this->assertFalse($t['manual']);
    }

    /** Schránka pro odpovědi: chyba poslední kontroly se ukáže jako úkol, úspěšná kontrola ho uzavře. */
    public function testInboundErrorShowsAsTask(): void
    {
        if (!function_exists('inbound_on') || !inbound_on()) {
            $this->assertTrue(operator_todo()['inbound']['ready'], 'bez nastavené schránky nic nechybí');
            $this->assertStringContainsString("'last_error_at'", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/zarizeni_lib.php'));
            return;
        }
        $old = inbound_state();
        try {
            inbound_state(['last_error' => 'AUTHENTICATIONFAILED', 'last_error_at' => '2026-12-01 20:00:00', 'last_ok' => '2026-12-01 10:00:00']);
            $t = operator_todo()['inbound'];
            $this->assertFalse($t['ready']);
            $this->assertStringContainsString('AUTHENTICATIONFAILED', $t['missing']);
            inbound_state(['last_ok' => '2026-12-01 21:00:00']);
            $this->assertTrue(operator_todo()['inbound']['ready']);
        } finally {
            inbound_state($old);
        }
    }
}
