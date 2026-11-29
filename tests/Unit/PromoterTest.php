<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Obchod – doporučitelé: vlastní odkaz (?od=kód), web založený přes odkaz dostane slevu na první roční platbu
 * (kredit odečtený ve výzvě k platbě), přehled kliknutí, založených a zaplacených webů. Jména jsou smyšlená.
 */
final class PromoterTest extends TestCase
{
    private array $slugs = [];
    private string $oldPrice = '';

    protected function setUp(): void
    {
        parent::setUp();
        pq('DELETE FROM promoters');
        $this->oldPrice = pset('price_standard');
        unset($_SESSION['promo']);
    }

    protected function tearDown(): void
    {
        foreach ($this->slugs as $s) {
            pq('DELETE FROM tenants WHERE slug = ?', [$s]);
            pq('DELETE FROM payments WHERE tenant = ?', [$s]);
        }
        pq('DELETE FROM promoters');
        pset_save('price_standard', $this->oldPrice);
        unset($_SESSION['promo']);
        parent::tearDown();
    }

    private function tenant(): array
    {
        $slug = 'pr' . bin2hex(random_bytes(4));
        $this->slugs[] = $slug;
        tenant_create(['slug' => $slug, 'name' => 'SVJ ' . $slug, 'title' => 'Test', 'billing' => 1, 'owner_email' => $slug . '@example.cz']);
        return tenant_row($slug);
    }

    public function testCodeFromSurnameUniqueAndValidated(): void
    {
        $this->assertSame([], promoter_save(['name' => 'Jan Novotný']));
        $p = pq("SELECT * FROM promoters WHERE name = 'Jan Novotný'")->fetch();
        $this->assertSame('novotny', $p['code']);
        $this->assertSame(500, (int) $p['discount'], 'výchozí sleva 500 Kč');
        $this->assertSame([], promoter_save(['name' => 'Eva Novotná']));
        $this->assertSame('novotna', pq("SELECT code FROM promoters WHERE name = 'Eva Novotná'")->fetchColumn());
        $this->assertSame([], promoter_save(['name' => 'Petr Novotný']));
        $this->assertSame('novotny2', pq("SELECT code FROM promoters WHERE name = 'Petr Novotný'")->fetchColumn());
        $this->assertNotEmpty(promoter_save(['name' => 'X', 'code' => 'Špatný kód!']));
        $this->assertNotEmpty(promoter_save(['name' => 'Y', 'code' => 'novotny']), 'obsazený kód');
        $this->assertStringEndsWith('/?od=novotny', promoter_link($p));
        $this->assertSame((int) $p['id'], (int) promoter_by_code('NOVOTNY')['id']);
        promoter_save(['name' => 'Jan Novotný', 'code' => 'novotny', 'discount' => 500], (int) $p['id']);   // bez „active“ = vypnuto
        $this->assertNull(promoter_by_code('novotny'), 'vypnutý odkaz neplatí');
    }

    public function testRegistrationGivesFirstYearDiscountOnce(): void
    {
        pset_save('price_standard', '2400');
        promoter_save(['name' => 'Karel Testovací', 'code' => 'karel-t']);
        $p = promoter_by_code('karel-t');
        promoter_click($p);
        promoter_click($p);
        $this->assertSame(1, (int) pq('SELECT clicks FROM promoters WHERE id = ?', [$p['id']])->fetchColumn(), 'jedno kliknutí za návštěvu');
        $this->assertSame('Karel Testovací', $_SESSION['promo']['name']);
        $t = $this->tenant();
        $this->assertTrue(promoter_register((int) $p['id'], $t['slug']));
        $this->assertFalse(promoter_register((int) $p['id'], $t['slug']), 'jen jednou za web');
        $t = tenant_row($t['slug']);
        $this->assertSame(500, (int) $t['credit']);
        $this->assertSame((int) $p['id'], (int) $t['promoter_id']);
        $order = billing_order($t, 'standard');
        $this->assertSame(500, (int) $order['discount'], 'sleva v první roční platbě');
        $ov = promoter_overview();
        $this->assertSame(1, $ov[0]['registered']);
        $this->assertSame(0, $ov[0]['paid_count']);
        $this->assertSame($t['slug'], $ov[0]['sites'][0]['slug']);
    }

    public function testSignupAndConsoleWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString("isset(\$_GET['od']) && (\$promo = promoter_by_code(", $site);
        $this->assertStringContainsString("promoter_register((int) \$_SESSION['promo']['id'], \$slug)", $site);
        $this->assertStringContainsString('id="doporucitele"', (string) file_get_contents($root . '/app/views/platform/sales.php'));
        $this->assertStringContainsString("\$a === 'promoter_add'", (string) file_get_contents($root . '/app/platform_console.php'));
        $_SESSION['promo'] = ['id' => 1, 'name' => 'Karel Testovací', 'discount' => 500];
        $open = true;
        $demo = null;
        ob_start();
        require $root . '/app/views/platform/landing.php';
        $html = str_replace("\u{a0}", ' ', (string) ob_get_clean());
        $this->assertStringContainsString('Doporučil Vás <strong>Karel Testovací</strong> – na první roční platbu za edici máte slevu 500 Kč bez DPH', $html);
    }
}
