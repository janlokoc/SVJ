<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Oprava 12/2026: Facebook App ID zapsané v config.php bez uvozovek (číslo) web hlásil jako chybějící. */
final class SsoConfigNumericTest extends TestCase
{
    private mixed $saved;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = $GLOBALS['SSO_CONFIG'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['SSO_CONFIG'] = $this->saved;
        parent::tearDown();
    }

    public function testNumericAppIdCounts(): void
    {
        $GLOBALS['SSO_CONFIG'] = ['facebook' => ['app_id' => 1234567890123456, 'app_secret' => 'tajne']];
        $this->assertSame([], sso_missing('facebook'));
        $this->assertSame('1234567890123456', sso_provider_config('facebook')['app_id']);
        $this->assertSame('', sso_missing_hint('facebook'));
    }

    public function testHintWhenProviderMissingOrKeysMisnamed(): void
    {
        $GLOBALS['SSO_CONFIG'] = ['google' => ['client_id' => 'a', 'client_secret' => 'b']];
        $this->assertSame(['app_id', 'app_secret'], sso_missing('facebook'));
        $this->assertStringContainsString('platí jen poslední', sso_missing_hint('facebook'));
        $GLOBALS['SSO_CONFIG'] = ['facebook' => ['client_id' => 'a', 'client_secret' => 'b']];
        $this->assertStringContainsString('zkontrolujte jejich názvy', sso_missing_hint('facebook'));
        $GLOBALS['SSO_CONFIG'] = ['facebook' => ['app_id' => '1', 'app_secret' => '']];
        $this->assertSame('', sso_missing_hint('facebook'), 'chybí jen jeden klíč – bez rady');
    }

    public function testTodoTextSaysOneSsoSection(): void
    {
        $GLOBALS['SSO_CONFIG'] = ['google' => ['client_id' => 'a', 'client_secret' => 'b']];
        $fb = array_values(array_filter(operator_todo(), fn($t) => $t['key'] === 'sso-facebook'))[0];
        $this->assertStringContainsString('platí jen poslední', $fb['missing']);
        $this->assertStringContainsString("'google' => [ … ]", $fb['config']);
    }
}
