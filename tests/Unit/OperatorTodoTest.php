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
        foreach (['sso-google', 'sso-microsoft', 'sso-apple', 'sso-facebook', 'sms', 'psd2', 'katastr', 'exekuce', 'bankid', 'google-play', 'isir'] as $k) {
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
        $this->assertStringContainsString("'private_key_path'", $items['sso-apple']['config'], 'stejný klíč, jaký čte sso_lib');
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
    }
}
