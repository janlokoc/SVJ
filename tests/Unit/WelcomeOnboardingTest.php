<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Uvítání po aktivaci účtu (12/2026): co na webu je, „Přidat na plochu“ a přihlašování otiskem bez hesla. */
final class WelcomeOnboardingTest extends TestCase
{
    public function testWelcomeShowsInstallAndPasskey(): void
    {
        $u = $this->loginAs('resident');
        $_SESSION['start'] = time();   // čerstvě přihlášený (po nastavení hesla) – passkey se nemá ptát na heslo
        $title = 'Vítejte';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/welcome.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Na webu najdete oznámení výboru', $html);
        $this->assertStringContainsString('data-install-card', $html);
        $this->assertStringContainsString('data-install-btn', $html, 'Android: tlačítko instalace');
        $this->assertStringContainsString('data-install-ios', $html, 'iPhone: obrázkový postup');
        if (empty($GLOBALS['DEMO'])) {
            $this->assertStringContainsString('Zapnout přihlášení otiskem nebo obličejem', $html);
            $this->assertStringContainsString('name="back" value="vitejte"', $html);
            $this->assertStringNotContainsString('name="current_password"', $html, 'heslo právě zadal, znovu se neptáme');
        }
        $this->assertStringNotContainsString('style="', $html);
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("post('back') === 'vitejte' ? '/vitejte#bez-hesla'", (string) file_get_contents($root . '/app/ext/routes_passkey.php'));
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString('beforeinstallprompt', $js);
        $this->assertStringContainsString('[data-install-card]', $js);
    }
}
