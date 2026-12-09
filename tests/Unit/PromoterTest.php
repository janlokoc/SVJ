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
    private string $oldPrem = '';

    protected function setUp(): void
    {
        parent::setUp();
        pq('DELETE FROM promoters');
        $this->oldPrice = pset('price_standard');
        $this->oldPrem = pset('price_premium');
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
        pset_save('price_premium', $this->oldPrem);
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
        $this->assertSame(300, (int) $p['discount'], 'výchozí sleva 300 Kč (od 2027)');
        $this->assertSame(300, (int) $p['discount_premium'], 'výchozí sleva 300 Kč i v Premium');
        $this->assertSame([], promoter_save(['name' => 'Eva Novotná']));
        $this->assertSame('novotna', pq("SELECT code FROM promoters WHERE name = 'Eva Novotná'")->fetchColumn());
        $this->assertSame([], promoter_save(['name' => 'Petr Novotný']));
        $this->assertSame('novotny2', pq("SELECT code FROM promoters WHERE name = 'Petr Novotný'")->fetchColumn());
        $this->assertSame('cervenka', promoter_code_make('Tomáš Červenka'), 'Č na začátku se nesmí ztratit');
        $this->assertSame('zizka', promoter_code_make('Jan Žižka'));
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
        pset_save('price_premium', '4490');
        promoter_save(['name' => 'Karel Testovací', 'code' => 'karel-t', 'display' => 'Karel', 'discount' => 500, 'discount_premium' => 1000]);
        $p = promoter_by_code('karel-t');
        promoter_click($p);
        promoter_click($p);
        $this->assertSame(1, (int) pq('SELECT clicks FROM promoters WHERE id = ?', [$p['id']])->fetchColumn(), 'jedno kliknutí za návštěvu');
        $this->assertSame('Karel', $_SESSION['promo']['name'], 'na webu jméno pro zobrazení');
        $this->assertSame('Web Vám doporučuje <strong>Karel</strong> – na první rok máte slevu 500' . "\u{a0}" . 'Kč na Standard nebo 1' . "\u{a0}" . '000' . "\u{a0}" . 'Kč na Premium (bez DPH), od druhého roku platí běžná cena.',
            referral_note());
        $this->assertSame([1000, 'Karel'], session_welcome('premium'));
        $this->assertSame([500, 'Karel'], session_welcome('standard'));
        $this->assertSame([0, ''], session_welcome('free'));
        $t = $this->tenant();
        $this->assertTrue(promoter_register((int) $p['id'], $t['slug']));
        $this->assertFalse(promoter_register((int) $p['id'], $t['slug']), 'jen jednou za web');
        $t = tenant_row($t['slug']);
        $this->assertSame(0, (int) $t['credit']);
        $this->assertSame((int) $p['id'], (int) $t['promoter_id']);
        $this->assertSame('Karel', $t['welcome_from']);
        $order = billing_order($t, 'premium');
        $this->assertSame(1000, (int) $order['welcome'], 'Premium: 1 000 Kč v první roční platbě');
        $order = billing_order($t, 'standard');
        $this->assertSame(500, (int) $order['welcome'], 'Standard: 500 Kč');
        $this->assertSame(2400 - 500, (int) $order['amount']);
        $lines = invoice_addon_lines($order);
        $this->assertSame(['Sleva na první rok (doporučení)', -500], end($lines));
        billing_confirm($order, 'x');
        $this->assertSame(1, (int) tenant_row($t['slug'])['welcome_used']);
        $this->assertSame(0, (int) billing_order(tenant_row($t['slug']), 'standard')['welcome'], 'jen první rok');
        $ov = promoter_overview();
        $this->assertSame(1, $ov[0]['registered']);
        $this->assertSame(1, $ov[0]['paid_count']);
        $this->assertSame(500, $ov[0]['discount_used']);
        $this->assertSame($t['slug'], $ov[0]['sites'][0]['slug']);
    }

    public function testWelcomePriceHtml(): void
    {
        $this->assertSame('', welcome_price_html(0, 500, 'X'), 'edice zdarma');
        $this->assertSame('', welcome_price_html(1990, 0, 'X'));
        $h = str_replace("\u{a0}", ' ', welcome_price_html(300, 500, 'X'));
        $this->assertStringContainsString('<strong>0 Kč</strong> za první rok', $h, 'sleva nejvýš do ceny');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_editions.php');
        $this->assertStringContainsString('[welcome_for($t, $ek), (string) ($t[\'welcome_from\'] ?? \'\')] : session_welcome($ek)', $view, 'ceník v administraci i na webu');
    }

    public function testSignupAndConsoleWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString("isset(\$_GET['od']) && (\$promo = promoter_by_code(", $site);
        $this->assertStringContainsString("promoter_register((int) \$_SESSION['promo']['id'], \$slug)", (string) file_get_contents($root . '/app/platform_lib.php'));
        $this->assertSame(2, substr_count($site, "signup_extras(\$slug, \$signup['name'], \$email);"), 'sleva doporučitele platí v obou cestách registrace');
        $this->assertStringContainsString('id="doporucitele"', (string) file_get_contents($root . '/app/views/platform/sales.php'));
        $this->assertStringContainsString("\$a === 'promoter_add'", (string) file_get_contents($root . '/app/platform_console.php'));
        $this->assertStringContainsString('Máte slevu na první rok', (string) file_get_contents($root . '/app/views/admin/billing.php'), 'nový web vidí slevu v Předplatném');
        $_SESSION['promo'] = ['id' => 1, 'name' => 'Karel', 'discount' => 500, 'discount_premium' => 1000];
        pset_save('price_premium', '4490');
        $open = true;
        $demo = null;
        ob_start();
        require $root . '/app/views/platform/landing.php';
        $html = str_replace("\u{a0}", ' ', (string) ob_get_clean());
        $this->assertStringContainsString('class="lp-ref-banner" role="status">Web Vám doporučuje <strong>Karel</strong> – na první rok máte slevu 500 Kč na Standard nebo 1 000 Kč na Premium (bez DPH), od druhého roku platí běžná cena.', $html);
        $this->assertStringContainsString('<s>4 490 Kč</s> <strong>3 490 Kč</strong> za první rok', $html, 'ceník na landing page: Premium po slevě');
        $this->assertStringContainsString('Díky doporučení (Karel) sleva 1 000 Kč bez DPH. Platí jen pro první roční platbu; od druhého roku se účtuje běžná cena edice platná v den prodloužení.', $html);
    }
}
