<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nabídka Face ID / otisku po přihlášení heslem (12/2026) – dřív jen na uvítací stránce po prvním přihlášení. */
final class PasskeyOfferTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['pk_no'], $GLOBALS['DEMO_SAVED']);
    }

    public function testOfferShownOnceAfterPasswordLogin(): void
    {
        if (!empty($GLOBALS['DEMO'])) {
            $this->markTestSkipped('ukázkový web passkeys neukládá');
        }
        $this->loginAs('resident');
        $this->assertSame('', passkey_offer_html('/'), 'bez přihlášení heslem se nenabízí');
        $_SESSION['pk_offer'] = 1;
        $this->assertSame('', passkey_offer_html('/vitejte'), 'uvítací stránka má vlastní nabídku');
        $html = passkey_offer_html('/aktuality');
        $this->assertStringContainsString('Face ID nebo otiskem prstu', $html);
        $this->assertStringContainsString('name="back" value="/aktuality"', $html, 'po zapnutí zpět na stejnou stránku');
        $this->assertStringContainsString('data-pk-skip', $html);
        $this->assertStringContainsString('/muj-ucet/passkey/neptat', $html);
        $this->assertStringNotContainsString('style="', $html);
        $this->assertSame('', passkey_offer_html('/aktuality'), 'jen jednou');
        $_SESSION['pk_offer'] = 1;
        $_COOKIE['pk_no'] = '1';
        $this->assertSame('', passkey_offer_html('/'), '„Teď ne“ na tomto zařízení platí');
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("finish_login(\$u, \$_SESSION['after_login'] ?? null, 'passkey')", (string) file_get_contents($root . '/app/ext/routes_passkey.php'), 'kdo se přihlásil passkey, nabídku nedostane');
        $this->assertStringContainsString("\$_SESSION['pk_offer'] = 1", (string) file_get_contents($root . '/app/lib.php'));
        $this->assertStringContainsString('passkey_offer_html($path)', (string) file_get_contents($root . '/app/views/layout.php'));
        $this->assertStringContainsString('data-pk-skip', (string) file_get_contents($root . '/assets/passkey.js'));
    }
}
