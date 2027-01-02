<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Stránka služby /smazani-udaju: návod ke smazání údajů (Facebook ji vyžaduje pro přihlášení), odkaz v patičce. */
final class DataDeletionPageTest extends TestCase
{
    public function testPageIsServiceRouteWithFooterLink(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertContains('smazani-udaju', PLATFORM_PATHS);
        $this->assertArrayHasKey('/smazani-udaju', PLATFORM_SEO_PAGES);
        $this->assertStringContainsString("\$PATH === '/smazani-udaju'", (string) file_get_contents($root . '/app/platform_site.php'));
        $this->assertStringContainsString("url('/smazani-udaju')", (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
    }

    public function testTextMatchesRealButtons(): void
    {
        $html = format_text(PLATFORM_DELETION);
        $this->assertStringContainsString('<h3>Smazání celého účtu na webu domu</h3>', $html);
        $this->assertStringContainsString('<strong>Zrušit propojení</strong>', $html);
        $box = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/sso_lib.php');
        foreach (['Zrušit propojení', 'Přihlášení přes další účty'] as $label) {
            $this->assertStringContainsString($label, $box, 'tlačítko/nadpis z návodu existuje');
        }
        $this->assertStringContainsString('Smazat účet', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/user_form.php'));
        foreach (['Apple', 'Microsoft'] as $p) {
            $this->assertStringNotContainsString($p, PLATFORM_DELETION, 'nabízí se jen Google a připravuje Facebook');
        }
    }

    /** Stránka služby na Facebooku: adresa je v kódu jen jednou, patička na ni odkazuje a zásady o ní mluví. */
    public function testFacebookPageIsLinkedAndDescribed(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringStartsWith('https://www.facebook.com/', PLATFORM_FACEBOOK);
        $this->assertStringContainsString('e(PLATFORM_FACEBOOK)', (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
        $this->assertSame(1, substr_count((string) file_get_contents($root . '/app/platform_lib.php'), PLATFORM_FACEBOOK));
        $this->assertStringContainsString('"sameAs":["' . PLATFORM_FACEBOOK . '"]', platform_seo_head('/', 'Úvod'));
        foreach (['Naše stránka na Facebooku', 'odpovídáme společně s Meta Platforms Ireland Limited', 'Stránka na Facebooku:** oprávněný zájem', 'komentáře na naší stránce na Facebooku, dokud'] as $s) {
            $this->assertStringContainsString($s, PLATFORM_PRIVACY);
        }
    }

    /** Facebook chce před zapnutím návod ke smazání a zásady, které přihlášení popisují. */
    public function testFacebookIsDescribedBeforeLaunch(): void
    {
        $this->assertStringContainsString('přihlášení přes Google nebo Facebook', PLATFORM_DELETION);
        $this->assertStringContainsString('Přihlášení přes Google nebo Facebook', PLATFORM_PRIVACY);
        $this->assertStringContainsString('Meta Platforms Ireland Limited', PLATFORM_PRIVACY);
        $fb = implode(' ', operator_todo()['sso-facebook']['steps']);
        foreach (['/ochrana-udaju', '/podminky', '/smazani-udaju', 'staging.spolecnyweb.cz/sso/callback/facebook'] as $s) {
            $this->assertStringContainsString($s, $fb);
        }
    }
}
