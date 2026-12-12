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

    /**
     * Průvodce pro výbory: každý článek má soubor, adresu, kterou směrovač přijme, zdroje jen z primárních pramenů
     * (znění předpisů, stránky úřadů), odkazy na existující stránky a klíčové lhůty ze zákona (12/2026).
     */
    public function testGuideArticles(): void
    {
        $root = dirname(__DIR__, 2);
        $allowedHosts = ['www.zakonyprolidi.cz', 'businesscenter.podnikatel.cz', 'www.cssz.gov.cz', 'www.e-sbirka.cz', 'e-sbirka.gov.cz',
            'mpsv.gov.cz', 'www.mpo.gov.cz', 'mmr.gov.cz', 'www.cuzk.cz', 'justice.cz', 'www.justice.cz', 'financnisprava.gov.cz', 'portal.gov.cz'];
        $titles = [];
        foreach (PRUVODCE as $slug => $a) {
            [$title, $desc, $date, $sources, $related] = $a;
            $this->assertMatchesRegularExpression('~^[a-z-]+$~', $slug, 'adresu článku musí přijmout směrovač');
            $this->assertFileExists($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            $this->assertNotSame('', trim($title), $slug);
            $this->assertNotContains($title, $titles, $slug . ': nadpis se neopakuje');
            $titles[] = $title;
            $this->assertGreaterThan(60, mb_strlen($desc), $slug . ': popis');
            $this->assertLessThanOrEqual('2026-12-31', $date, $slug);
            foreach ($sources as $src) {
                $this->assertCount(2, $src, $slug . ': zdroj je [název, adresa]');
                $this->assertNotSame('', trim($src[0]), $slug);
                $this->assertStringStartsWith('https://', $src[1], $slug);
                $this->assertContains(parse_url($src[1], PHP_URL_HOST), $allowedHosts, $slug . ': zdroj jen znění předpisu nebo stránka úřadu – ' . $src[1]);
            }
            foreach ($related as [$label, $path]) {
                $this->assertNotSame('', trim($label), $slug);
                $this->assertArrayHasKey($path, PLATFORM_SEO_PAGES, $slug . ': související odkaz vede na existující stránku – ' . $path);
            }
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/pruvodce/article', ['title' => $title, 'slug' => $slug, 'a' => $a]);
            $this->assertStringContainsString('<h2>', $html, $slug);
            $this->assertStringContainsString('§ ', $html, $slug . ': článek odkazuje na paragrafy');
            $this->assertStringContainsString(e($a[5] ?? 'Paragrafy bez dalšího označení jsou z občanského zákoníku'), $html, $slug . ': je řečeno, ze kterého předpisu paragrafy jsou');
            $this->assertStringContainsString('ne právní rada', $html, $slug);
            $this->assertSame(array_map(fn($x) => $x[1], $sources), $GLOBALS['PLATFORM_JSONLD'][0]['citation'], $slug);
            foreach ($sources as [, $srcUrl]) {
                $this->assertStringContainsString('href="' . e($srcUrl) . '"', $html, $slug);
            }
            preg_match_all('~/pruvodce/([a-z-]+)"~', $html, $m);
            foreach ($m[1] as $linked) {
                $this->assertArrayHasKey($linked, PRUVODCE, $slug . ': odkaz na neexistující článek ' . $linked);
            }
            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            $this->assertDoesNotMatchRegularExpression('~\d[\d\s]*(Kč|korun)\s*(měsíčně|ročně|bez DPH)~u', $body, $slug . ': článek neuvádí ceny');
        }
        // Klíčové lhůty a čísla ze zákona – při změně předpisu se článek i test upraví zároveň.
        $facts = [
            'informace-o-spotrebe-tepla-a-vody' => ['§ 8a', 'do konce následujícího kalendářního měsíce', '25 pracovních dnů', '1. ledna 2027', 'nelze zahrnout do nákladů na služby', 'prokazatelně vyrozumí'],
            'online-a-hybridni-shromazdeni' => ['výslovně neupravují', '§ 1200 odst. 2 písm. d)', '§ 158 odst. 2', '§ 1212', 'stanov'],
            'odmeny-vyboru-a-jmhz' => ['od 1. do 20. dne', '§ 1208 písm. b)', 'na každou jednotku stejně', '8 dnů', 'jen elektronicky'],
            'kontrola-systemu-vytapeni' => ['nad 70 kW', 'do 3 let', 'nejméně jednou za 5 let', 'energetický specialista', '§ 6a'],
            'vyuctovani-sluzeb' => ['do 4 měsíců', 'do 30 dnů', '50 Kč za každý započatý den prodlení', '§ 7 odst. 1', '§ 8 odst. 2'],
            'predani-agendy-novemu-vyboru' => ['§ 160', 'uplynutím dvou měsíců', '§ 159', 'bez zbytečného odkladu', 'ne zákonná povinnost'],
            'zapis-zmen-do-rejstriku' => ['bez zbytečného odkladu', 'do 15 dnů', 'do 5 pracovních dnů', 'úředně ověřen', 'úplné znění', 'do 100 000 Kč'],
            'dluhy-pri-prodeji-bytu' => ['§ 1186', 'měl a mohl zjistit', 'ručí převodce', 'bez zbytečného odkladu'],
            'prispevky-na-spravu-domu' => ['§ 1180', 'na každou jednotku stejně', '§ 1208 písm. c)', 'nebylo-li v prohlášení určeno jinak'],
        ];
        foreach ($facts as $slug => $needles) {
            $this->assertArrayHasKey($slug, PRUVODCE);
            $this->assertSame('2026-12-12', PRUVODCE[$slug][2], $slug);
            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $body, $slug . ': ' . $needle);
            }
        }
        // Co zákon nechává na stanovách, článek říká výslovně.
        foreach (array_keys($facts) as $slug) {
            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            if (!in_array($slug, ['kontrola-systemu-vytapeni', 'odmeny-vyboru-a-jmhz'], true)) {
                $this->assertMatchesRegularExpression('~stanov~u', $body, $slug);
            }
        }
        $index = $this->renderView('ext/pruvodce/index', ['title' => 'Průvodce pro výbory SVJ']);
        foreach (PRUVODCE as $slug => $a) {
            $this->assertStringContainsString('/pruvodce/' . $slug . '"', $index, $slug . ': článek je v seznamu');
            $this->assertStringContainsString(e($a[0]), $index);
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    private function renderView(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
