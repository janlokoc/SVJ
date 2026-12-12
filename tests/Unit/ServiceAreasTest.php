<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Web služby: stránky oblastí (stejné oblasti jako administrace domu), Jak začít a O nás (12/2026). */
final class ServiceAreasTest extends TestCase
{
    public function testEveryCatalogItemHasExactlyOneAreaPage(): void
    {
        $seen = [];
        foreach (array_keys(SERVICE_AREAS) as $slug) {
            $items = service_area_items($slug);
            $this->assertNotEmpty($items, $slug);
            foreach ($items as $it) {
                $this->assertNotContains($it['key'], $seen, $it['key'] . ' jen na jedné stránce');
                $seen[] = $it['key'];
            }
        }
        $this->assertCount(count(catalog_flat()), $seen, 'každá funkce katalogu je na některé stránce oblasti');
        // Stejná oblast jako v administraci: platby ve Financích, revize v technické správě, shromáždění v rozhodování.
        $area = fn(string $key) => service_area_for_item(array_values(array_filter(catalog_flat(), fn($i) => $i['key'] === $key))[0]);
        $this->assertSame('finance', $area('platby'));
        $this->assertSame('technicka-sprava', $area('revize'));
        $this->assertSame('rozhodovani', $area('shromazdeni'));
        $this->assertSame('komunikace', $area('push'));
        foreach (SERVICE_AREAS as $slug => $a) {
            $this->assertArrayHasKey($a[0], ADMIN_AREAS, $slug);
            $this->assertFileExists(dirname(__DIR__, 2) . '/assets/help/' . $a[4], $slug . ': snímek z ověřovacího běhu');
        }
    }

    public function testPagesAreInSitemapWithDescriptions(): void
    {
        foreach (array_keys(SERVICE_AREAS) as $slug) {
            $this->assertArrayHasKey('/funkce/' . $slug, PLATFORM_SEO_PAGES);
        }
        foreach (['/jak-zacit', '/o-nas', '/bezpecnost'] as $p) {
            $this->assertArrayHasKey($p, PLATFORM_SEO_PAGES);
        }
        $this->assertStringContainsString(platform_url('/funkce/finance'), platform_sitemap_xml());
    }

    public function testAreaPageRendersCatalogAndBreadcrumbData(): void
    {
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $a = SERVICE_AREAS['finance'];
        $html = $this->renderView('ext/oblasti/area', ['title' => $a[1], 'slug' => 'finance', 'area' => $a, 'items' => service_area_items('finance'), 'demo' => null]);
        $this->assertStringContainsString('<h1>Finance domu</h1>', $html);
        $this->assertStringContainsString('id="funkce-platby"', $html);
        $this->assertStringContainsString('href="/funkce/technicka-sprava"', $html, 'odkazy na další oblasti');
        $this->assertSame('BreadcrumbList', $GLOBALS['PLATFORM_JSONLD'][0]['@type']);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', platform_seo_head('/funkce/finance', 'Finance domu'));
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $html = $this->renderView('ext/oblasti/start', ['title' => 'Jak začít', 'steps' => service_start_steps(), 'open' => true, 'demo' => null]);
        $this->assertSame(5, substr_count($html, '<li><h2 class="h3">'));
        $this->assertSame('HowTo', $GLOBALS['PLATFORM_JSONLD'][0]['@type']);
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    public function testServiceMenuListsAreas(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString("foreach (SERVICE_AREAS as \$navArea => \$navA)", $layout);
        $this->assertStringContainsString("url('/jak-zacit')", $layout);
        $this->assertStringContainsString("url('/o-nas')", $layout);
    }

    /** Vzory jsou jen v administraci domu (ne na webu služby, staré adresy vedou na registraci); průvodce je ve vyhledávačích se zdroji a datem ověření (12/2026). */
    public function testTemplatesAndGuide(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (VZORY as $slug => [$name, $lead, $fields, $note]) {
            $this->assertArrayNotHasKey('/vzory/' . $slug, PLATFORM_SEO_PAGES, $slug . ': vzor není veřejná stránka webu služby');
            $this->assertFileExists($root . '/app/views/ext/vzory/doc_' . str_replace('-', '_', $slug) . '.php');
            $this->assertMatchesRegularExpression('~§ \d{4}~u', $note, $slug . ': poznámka odkazuje na zákon');
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/vzory/admin', ['title' => $name, 'slug' => $slug, 'v' => VZORY[$slug], 'prefill' => []]);
            $this->assertStringContainsString('data-vzor', $html);
            $this->assertStringNotContainsString('method="post"', $html, 'vzor se nikam neodesílá');
            $this->assertStringNotContainsString('onsubmit=', $html, 'CSP: žádné vložené skripty');
            foreach ($fields as [$fn]) {
                $this->assertStringContainsString('name="' . $fn . '"', $html);
            }
        }
        $this->assertArrayNotHasKey('/vzory', PLATFORM_SEO_PAGES);
        $site = (string) file_get_contents($root . '/app/ext/site_vzory.php');
        $this->assertStringContainsString("url('/registrace'), true, 301", $site, 'staré veřejné adresy vzorů vedou na založení webu');
        $this->assertStringNotContainsString('/vzory', (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
        $this->assertStringContainsString('require_admin();', (string) file_get_contents($root . '/app/ext/routes_vzory_dum.php'));
        $this->assertStringNotContainsString('plan_', (string) file_get_contents($root . '/app/ext/routes_vzory_dum.php'), 'vzory jsou ve všech edicích, i Zdarma');
        $perRollam = VZORY['hlasovaci-listek-per-rollam'][3];
        $this->assertStringContainsString('15 dnů', $perRollam);
        $this->assertStringContainsString('vlastní rukou', $perRollam);
        foreach (PRUVODCE as $slug => [$title, $desc, $date, $sources]) {
            $this->assertArrayHasKey('/pruvodce/' . $slug, PLATFORM_SEO_PAGES, $slug);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $date);
            $this->assertNotEmpty($sources, $slug . ': zdroje');
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/pruvodce/article', ['title' => $title, 'slug' => $slug, 'a' => PRUVODCE[$slug]]);
            $this->assertStringContainsString('Ověřeno k ', $html);
            $this->assertSame('Article', $GLOBALS['PLATFORM_JSONLD'][0]['@type']);
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $this->assertStringContainsString('[data-vzor]', (string) file_get_contents($root . '/assets/app.js'));
    }

    private function renderView(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
