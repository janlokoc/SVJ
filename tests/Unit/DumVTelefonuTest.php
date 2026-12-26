<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Aplikace do telefonu (/telefon): QR kód, podle kterého aplikace najde správný dům. */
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

    /** Bez aplikace v obchodě je kód k ničemu: stránka ani odkazy na ni nejsou. S odkazem do obchodu je kód hned vedle tlačítka. */
    public function testCodeIsShownOnlyNextToStoreButtons(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertSame([], app_store_links());
        $this->assertStringContainsString('app_store_links() ?: not_found();', (string) file_get_contents($root . '/app/ext/routes_telefon.php'));
        foreach (['layout', 'account', 'welcome'] as $v) {
            $this->assertMatchesRegularExpression("~<\\?php if \\(app_store_links\\(\\)\\): \\?>[^\\n]*url\\('/telefon'\\)~", (string) file_get_contents("$root/app/views/$v.php"));
        }
        $html = $this->view(['app_store_url' => 'https://apps.apple.com/cz/app/x/id1']);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('>App Store</a>', $html);
        $this->assertStringContainsString('Naskenovat QR kód', $html);
    }
}
