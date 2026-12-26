<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dům v telefonu (/telefon): QR kód, podle kterého aplikace najde správný dům. */
final class DumVTelefonuTest extends TestCase
{
    private function view(array $links): string
    {
        $qr = qr_svg(absolute_url('/'), 'QR kód s adresou webu domu');
        $web = 'dum.example.cz';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/telefon.php';
        return (string) ob_get_clean();
    }

    /** Adresa v kódu projde stejným hledáním, jaké používá aplikace, a vrátí tento dům. */
    public function testCodeLeadsAppToThisHouse(): void
    {
        $t = pq('SELECT * FROM tenants WHERE active = 1 AND demo = 0 LIMIT 1')->fetch();
        $this->assertSame($t['slug'], app_find_tenant(tenant_url($t))['slug'] ?? null);
        $route = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_telefon.php');
        $this->assertStringContainsString("qr_svg(absolute_url('/')", $route, 'v kódu je jen adresa webu, žádný přihlašovací odkaz');
    }

    /** Aplikace v návodu je, až když je v obchodě ke stažení. */
    public function testAppIsMentionedOnlyWhenItIsInStore(): void
    {
        $without = $this->view([]);
        $this->assertStringContainsString('<svg', $without);
        $this->assertStringContainsString('fotoaparát telefonu', $without);
        $this->assertStringNotContainsString('Nainstalujte', $without);
        $with = $this->view(['app_store_url' => 'https://apps.apple.com/cz/app/x/id1']);
        $this->assertStringContainsString('Naskenovat QR kód', $with);
        $this->assertStringContainsString('>App Store</a>', $with);
    }

    public function testPageIsLinkedFromFooterAccountAndWelcome(): void
    {
        foreach (['layout', 'account', 'welcome'] as $v) {
            $this->assertStringContainsString("url('/telefon')", (string) file_get_contents(dirname(__DIR__, 2) . "/app/views/$v.php"));
        }
    }
}
