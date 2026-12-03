<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * 12/2026: na iPhonu se při přihlášení nabízelo uložené heslo a s Face ID se „přetahovalo“. Na zařízení s passkey
 * (cookie pk_has) je tlačítko Face ID / otisk nahoře a heslo až po rozbalení; pole e-mail nabízí passkey v automatickém vyplnění.
 */
final class PasskeyLoginFirstTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['pk_has']);
    }

    private function loginHtml(string $error = '', string $email = ''): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/login.php';
        return (string) ob_get_clean();
    }

    public function testPasskeyFirstOnDeviceWithPasskey(): void
    {
        if (!empty($GLOBALS['DEMO'])) {
            $this->markTestSkipped('ukázkový web passkeys nemá');
        }
        $plain = $this->loginHtml();
        $this->assertStringContainsString('autocomplete="username webauthn"', $plain, 'passkey v automatickém vyplnění');
        $this->assertStringNotContainsString('<details class="auth-password">', $plain, 'bez passkey na zařízení beze změny');
        $this->assertStringContainsString(' autofocus', $plain);

        $_COOKIE['pk_has'] = '1';
        $html = $this->loginHtml();
        $this->assertStringContainsString('<details class="auth-password"><summary>Přihlásit se heslem</summary>', $html);
        $this->assertLessThan(strpos($html, 'auth-password'), strpos($html, 'data-passkey-login'), 'Face ID / otisk nahoře');
        $this->assertStringNotContainsString(' autofocus', $html, 'pole e-mail se samo neaktivuje (jinak iPhone nabídne heslo)');
        $this->assertStringContainsString('passkey-login is-first', $html);

        $afterError = $this->loginHtml('Nesprávný e-mail nebo heslo.', 'x@example.cz');
        $this->assertStringNotContainsString('<details class="auth-password">', $afterError, 'po chybném hesle zůstane formulář otevřený');
    }

    public function testConditionalMediationWired(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/passkey.js');
        $this->assertStringContainsString("mediation: 'conditional'", $js);
        $this->assertStringContainsString('conditional.abort()', $js, 'tlačítko zruší čekající nabídku v poli (jinak dvě výzvy)');
    }
}
