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
        foreach (['sso-google', 'sso-microsoft', 'sso-facebook', 'sms', 'psd2', 'katastr', 'exekuce', 'bankid', 'google-play', 'isir'] as $k) {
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
        $this->assertArrayNotHasKey('sso-apple', $items, 'Apple se nepodporuje');
    }

    /** Stav podle config.php: v testech není nic nastavené, kromě ISIR (nic se nezařizuje). */
    public function testStatusFromConfig(): void
    {
        $items = operator_todo();
        $this->assertFalse($items['sso-facebook']['ready']);
        $this->assertStringContainsString('app_id', $items['sso-facebook']['missing']);
        $this->assertTrue($items['isir']['ready']);
        $this->assertSame(count(array_filter($items, fn($t) => !$t['ready'])), operator_todo_open());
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
        $this->assertStringContainsString('/sso/callback/facebook', $html);
        $this->assertStringContainsString("['/zarizeni', 'Co je potřeba zařídit']", (string) file_get_contents($root . '/app/views/platform/layout.php'));
        $this->assertStringContainsString("['/sms', 'SMS brána']", (string) file_get_contents($root . '/app/views/platform/layout.php'), 'SMS brána je v menu konzole');
    }

    /** Přihlášení přes další účty spuštěné migrací v43 (Google nastavený); Apple se nepodporuje. */
    public function testSsoLaunchedWithoutApple(): void
    {
        $this->assertStringContainsString("INSERT INTO platform_settings (key, value) VALUES ('beta_sso', 'on');", (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php'));
        $this->assertSame(['google', 'microsoft', 'facebook'], array_keys(SSO_PROVIDERS));
        $this->assertSame('Přihlášení přes Google, Microsoft a Facebook', BETA_FEATURES['sso'][0]);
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
}
