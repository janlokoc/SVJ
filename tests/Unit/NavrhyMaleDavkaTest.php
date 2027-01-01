<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dávka malých návrhů 12/2026: stránka Proč my (46), ukázkový dům ve vyhledávání (43), odkaz na službu (42), vzory v administraci (38). */
final class NavrhyMaleDavkaTest extends TestCase
{
    private function view(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    public function testWhyPageHasVerifiableReasonsOnly(): void
    {
        $reasons = service_why_reasons();
        $this->assertGreaterThanOrEqual(7, count($reasons));
        foreach ($reasons as [$h, $t, $href, $label]) {
            $this->assertNotSame('', $href, $h . ': každý důvod má odkaz k ověření');
            $this->assertNotSame('', $label);
            $this->assertDoesNotMatchRegularExpression('~spokojen|zákazník[ůy] říkají|nejlepší|jednička~iu', $h . ' ' . $t, 'žádné reference ani superlativy');
        }
        $html = $this->view('ext/oblasti/why', ['title' => 'Proč my', 'reasons' => $reasons, 'open' => true, 'demo' => null]);
        $this->assertSame(count($reasons), substr_count($html, 'class="why-proof"'));
        $this->assertStringContainsString((string) PLAN_TRIAL_DAYS . ' dní', $html);
        $this->assertStringNotContainsString('bez DPH', $html, 'zkušební provozovatel není plátce DPH');
        $this->assertArrayHasKey('/proc-my', PLATFORM_SEO_PAGES);
        $this->assertContains('proc-my', PLATFORM_PATHS, 'adresu si nesmí zabrat web domu');
        $this->assertStringContainsString("url('/proc-my')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php'));
    }

    public function testDemoHouseSaysItIsADemoAndHasSitemap(): void
    {
        $seo = demo_seo('Aktuality');
        $this->assertStringContainsString('Ukázkový web ' . site('name'), $seo['title']);
        $this->assertStringStartsWith('Aktuality · ', $seo['title']);
        $this->assertStringContainsString('smyšleného domu', $seo['description']);
        $xml = demo_sitemap_xml();
        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringContainsString('<loc>' . htmlspecialchars(absolute_url('/'), ENT_XML1) . '</loc>', $xml);
        $this->assertStringNotContainsString('/admin', $xml);
        $this->assertStringNotContainsString('/muj-ucet', $xml);
        // Mapa je jen pro ukázku: ostatní weby domů ji nemají.
        $route = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_ukazka_seo.php');
        $this->assertStringContainsString("!empty(\$GLOBALS['DEMO'])", $route);
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString("!empty(\$GLOBALS['DEMO']) && function_exists('demo_seo')", $layout);
    }

    public function testPaidEditionFooterLinkCanBeHidden(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/house_settings_lib.php');
        $this->assertMatchesRegularExpression("~const SETTING_KEYS = \\[[^\\]]*'powered_hide'~", $routes);
        $this->assertMatchesRegularExpression("~const BOOL_SETTINGS = \\['powered_hide'~", $routes);
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString("setting('powered_hide') !== '1'", $layout);
        $this->assertStringContainsString('Web pro SVJ zdarma: <a href', $layout, 'edice Zdarma má odkaz vždy');
        $page = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/listing/page.php');
        $this->assertStringContainsString("\$vis === 'public' && !user() && plan_managed()", $page, 'výzva jen u veřejného inzerátu a nepřihlášeného');
        $this->assertStringContainsString('utm_source=inzerat', $page);
    }

    public function testTemplatesInAdminArePrefilledFromHouse(): void
    {
        $pre = vzory_house_prefill();
        $this->assertSame(site('full'), $pre['svj']);
        $this->assertSame(date('Y-m-d'), $pre['odeslano']);
        $this->assertSame('komunikace', admin_area_of('/admin/vzory'), 'vzory jsou odkazem na stránce Tisk a nástěnka');
        $list = $this->view('ext/vzory/admin', ['title' => 'Vzory dokumentů', 'slug' => '', 'v' => null, 'prefill' => []]);
        foreach (array_keys(VZORY) as $slug) {
            $this->assertStringContainsString('/admin/vzory/' . $slug, $list);
            $html = $this->view('ext/vzory/admin', ['title' => VZORY[$slug][0], 'slug' => $slug, 'v' => VZORY[$slug], 'prefill' => ['svj' => 'SVJ <b>Test</b>']]);
            $this->assertStringContainsString('value="SVJ &lt;b&gt;Test&lt;/b&gt;"', $html, $slug . ': předvyplněný název je escapovaný');
            $this->assertStringContainsString('data-vzor', $html);
            $this->assertSame(1, substr_count($html, 'method="post"'), 'jen stažení ve Wordu');
            $this->assertStringContainsString('name="_csrf"', $html);
        }
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_vzory_dum.php');
        $this->assertSame(3, substr_count($routes, 'require_admin();'));
    }
}
