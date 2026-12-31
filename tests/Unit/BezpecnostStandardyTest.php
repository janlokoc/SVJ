<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Oddíl „Standardy, které používáme“ na /bezpecnost: každé tvrzení má oporu v kódu a nic se nepřehání. */
final class BezpecnostStandardyTest extends TestCase
{
    private function html(array $over = []): string
    {
        $s = $over + moda_security_facts();
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/moda/_standardy.php';
        return (string) ob_get_clean();
    }

    public function testConditionalClaimsFollowSettings(): void
    {
        $off = $this->html(['sso' => [], 'sso_beta' => false, 'kopie' => false, 'backup' => false]);
        $this->assertStringNotContainsString('OpenID Connect', $off, 'bez nastaveného poskytovatele se přihlášení přes něj neslibuje');
        $this->assertStringNotContainsString('X25519', $off, 'bez záloh mimo hosting se o jejich šifře nepíše');
        $on = $this->html(['sso' => ['Google'], 'sso_beta' => true, 'kopie' => true, 'backup' => false]);
        $this->assertStringContainsString('Přihlášení přes Google', $on);
        $this->assertStringContainsString('zkušebním provozu', $on);
        $this->assertStringContainsString('X25519', $on);
        $this->assertDoesNotMatchRegularExpression('/vlastní domén/ui', $on, 'vlastní domény se nenabízejí');
        $this->assertDoesNotMatchRegularExpression('/audit|certifikován|ISO|penetrační|TLS 1/u', $on);
    }

    public function testClaimsMatchCode(): void
    {
        $this->assertStringStartsWith('$2y$', password_hash('zkouska-hesla', PASSWORD_DEFAULT), 'web píše bcrypt');
        $this->assertNotNull(password_problem('kratke123'), 'heslo má nejméně 10 znaků');
        $this->assertNotNull(password_problem('heslo12345'), 'uhodnutelné heslo se odmítne');
        $this->assertSame(3600, OAUTH_ACCESS_TTL, 'přístup aplikace se obnovuje každou hodinu');
        $this->assertSame(['S256'], oauth_metadata('https://dum.example')['code_challenge_methods_supported'], 'PKCE');
        $secret = totp_new_secret();
        $step = intdiv(time(), 30);
        $this->assertNull(totp_verify($secret, totp_code($secret, $step), $step + 1), 'použitý kód podruhé neplatí');
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertStringContainsString("'samesite' => 'Lax'", $index);
        $this->assertStringContainsString('max-age=31536000', $index, 'HSTS na rok');
    }

    public function testPageShowsStandardsAndExportWithoutLimit(): void
    {
        $page = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/moda/security.php');
        $this->assertStringContainsString('_standardy.php', $page);
        $this->assertStringNotContainsString('jednou za 30 dní', $page, 'úplný export je ve všech edicích bez omezení');
    }
}
