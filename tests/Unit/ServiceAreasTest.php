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
        foreach (['/o-nas', '/bezpecnost'] as $p) {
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
    }

    /** Titulek pro vyhledávače používá slova, která výbory hledají; nadpis na stránce se nemění. */
    public function testSearchTitlesDifferFromHeadings(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (SERVICE_AREA_TITULEK as $slug => $t) {
            $this->assertArrayHasKey($slug, SERVICE_AREAS);
            $this->assertStringContainsString('SVJ', $t);
            $this->assertLessThanOrEqual(60, mb_strlen($t));
        }
        $this->assertStringContainsString('SERVICE_AREA_TITULEK[$m[1]] ?? $a[1]', (string) file_get_contents($root . '/app/ext/site_oblasti.php'));
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        foreach (['Aplikace pro SVJ: co všechno umí', 'Ceník webu a aplikace pro SVJ', 'Založit web SVJ zdarma'] as $t) {
            $this->assertStringContainsString("'" . $t . "'", $site);
        }
    }

    public function testServiceMenuListsAreas(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString("foreach (SERVICE_AREAS as \$navArea => \$navA)", $layout);
        $this->assertStringNotContainsString('jak-zacit', $layout, 'stránka Jak začít je zrušená (opakovala úvod)');
        $this->assertArrayNotHasKey('/jak-zacit', PLATFORM_SEO_PAGES);
        $this->assertContains('jak-zacit', PLATFORM_PATHS, 'adresa zůstává rezervovaná kvůli přesměrování');
        $this->assertStringContainsString("header('Location: ' . url('/') . '#zacatek', true, 301)", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/site_oblasti.php'));
        $this->assertStringContainsString("url('/o-nas')", $layout);
    }

    /** Vyplňovací vzory jsou v administraci domu, na webu služby je Word ke stažení (VzoryWordTest); průvodce je ve vyhledávačích se zdroji a datem ověření (12/2026). */
    public function testTemplatesAndGuide(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (VZORY as $slug => [$name, $lead, $fields, $note]) {
            $this->assertFileExists($root . '/app/views/ext/vzory/doc_' . str_replace('-', '_', $slug) . '.php');
            $this->assertMatchesRegularExpression('~§ \d{4}~u', $note, $slug . ': poznámka odkazuje na zákon');
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/vzory/admin', ['title' => $name, 'slug' => $slug, 'v' => VZORY[$slug], 'prefill' => []]);
            $this->assertStringContainsString('data-vzor', $html);
            $this->assertSame(1, substr_count($html, 'action="/admin/vzory/' . $slug . '/word"'), 'odesílá se jen pro stažení ve Wordu');
            $this->assertStringNotContainsString('onsubmit=', $html, 'CSP: žádné vložené skripty');
            foreach ($fields as [$fn]) {
                $this->assertStringContainsString('name="' . $fn . '"', $html);
            }
        }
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
        $allowedHosts = ['eet.gov.cz', 'smlouvy.gov.cz', 'novazelenausporam.cz' /* program Státního fondu životního prostředí */, 'sbirka.nsoud.cz', 'www.zakonyprolidi.cz', 'www.nic.cz', 'developers.mpsv.cz', 'businesscenter.podnikatel.cz', 'www.cssz.gov.cz', 'www.e-sbirka.cz', 'e-sbirka.gov.cz',
            'mpsv.gov.cz', 'www.mpo.gov.cz', 'mmr.gov.cz', 'www.cuzk.cz', 'justice.cz', 'www.justice.cz', 'or.justice.cz', 'financnisprava.gov.cz', 'portal.gov.cz',
            'uoou.gov.cz', 'eru.gov.cz', 'eur-lex.europa.eu'];
        $titles = [];
        foreach (PRUVODCE as $slug => $a) {
            [$title, $desc, $date, $sources, $related] = $a;
            $this->assertMatchesRegularExpression('~^[a-z-]+$~', $slug, 'adresu článku musí přijmout směrovač');
            $this->assertFileExists($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            $this->assertNotSame('', trim($title), $slug);
            $this->assertNotContains($title, $titles, $slug . ': nadpis se neopakuje');
            $titles[] = $title;
            $this->assertGreaterThan(60, mb_strlen($desc), $slug . ': popis');
            $this->assertLessThanOrEqual((new \DateTime('now', new \DateTimeZone('Europe/Prague')))->format('Y-m-d'), $date, $slug . ': datum ověření není v budoucnosti');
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
            $this->assertSame($slug === 'odmeny-vyboru-a-jmhz' ? '2026-12-22' : '2026-12-12', PRUVODCE[$slug][2], $slug);   // JMHZ doplněno o rok 2027 (návrh #48)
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
            if (pruvodce_obor($slug) !== '') {   // článek jiného oboru je jen na stránce oboru
                $this->assertStringNotContainsString('/pruvodce/' . $slug . '"', $index, $slug);
                continue;
            }
            $this->assertStringContainsString('/pruvodce/' . $slug . '"', $index, $slug . ': článek je v seznamu');
            $this->assertStringContainsString(e($a[0]), $index);
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    /**
     * Čtyři články průvodce z 13. 12. 2026 (revize, pojištění, účetní závěrka, osobní údaje): průvodce má 16 článků,
     * každý nový se vykreslí, má oddíl Zdroje s nejméně dvěma zdroji, datum ověření, klíčové lhůty z předpisů
     * a na konci větu o tom, jak pomůže web – jen s funkcemi, které web opravdu má.
     */
    public function testGuideArticlesFromDecember13(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertCount(45, pruvodce_poradi());
        $this->assertCount(count(PRUVODCE), array_filter(array_keys(PLATFORM_SEO_PAGES), fn($p) => str_starts_with($p, '/pruvodce/')), 'každý článek je v mapě webu');
        // Klíčové lhůty a čísla z předpisů – při změně předpisu se článek i test upraví zároveň.
        $facts = [
            'povinne-revize-a-kontroly' => ['§ 7 písm. b)', 'výhradně revizní technik', '4 měsíce', '3 roky', 'po 9 letech', 'každých 6 let', 'nejméně jedenkrát ročně',
                'jedenkrát za 3 roky', '4 roky', 'podle příslušné normy a provozní dokumentace', 'kominictví', 'jednou za rok', '/pruvodce/kontrola-systemu-vytapeni'],
            'pojisteni-bytoveho-domu' => ['§ 10 odst. 1 písm. c)', '§ 16 odst. 1 písm. f)', '§ 159', '§ 163', '§ 2854', 'nejpozději šest týdnů', '§ 2807', 'dva měsíce',
                'do jednoho měsíce', '§ 2796', 'do patnácti dnů', 'stanov'],
            'ucetni-zaverka-a-sbirka-listin' => ['§ 1208 písm. c)', '§ 21a odst. 4', 'do 12 měsíců od rozvahového dne', 'PDF s textovou vrstvou', '10 MB', 'do 3 % hodnoty aktiv celkem',
                'do 100 000 Kč', '10 let', 'ověřte s účetní', 'stanov'],
            'osobni-udaje-v-svj' => ['§ 1177', '§ 1178 odst. 2', 'jméno a bydliště', 'čl. 6 odst. 1', 'čl. 5 odst. 1', 'není přípustné volně publikovat a vyvěšovat', 'do jednoho měsíce',
                'čl. 30', 'do 72 hodin', 'balanční test', 'stanov'],
        ];
        // Funkce webu, o které se závěrečný oddíl opírá – soubor nebo text v kódu musí existovat.
        $features = [
            'povinne-revize-a-kontroly' => ['z katalogu zákonných revizí', 'app/revize_catalog_data.php', 'Katalog zákonných revizí'],
            'pojisteni-bytoveho-domu' => ['60 dní předem', 'app/ext/pasport_lib.php', 'web ho připomene každý rok 60 dní předem'],
            'ucetni-zaverka-a-sbirka-listin' => ['Hospodaření za rok', 'app/ext/autopilot_lib.php', 'Uložit schválenou účetní závěrku do sbírky listin'],
            'osobni-udaje-v-svj' => ['vzor záznamů o činnostech zpracování', 'app/views/ext/gdpr/package.php', 'Záznamy o činnostech zpracování osobních údajů'],
        ];
        foreach ($facts as $slug => $needles) {
            $this->assertArrayHasKey($slug, PRUVODCE);
            $a = PRUVODCE[$slug];
            $this->assertSame('2026-12-13', $a[2], $slug);
            $this->assertGreaterThanOrEqual(2, count($a[3]), $slug . ': nejméně dva zdroje');
            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->renderView('ext/pruvodce/article', ['title' => $a[0], 'slug' => $slug, 'a' => $a]);
            $this->assertStringContainsString('<h1>' . e($a[0]) . '</h1>', $html, $slug);
            $this->assertStringContainsString('Ověřeno k 13. 12. 2026', $html, $slug);
            $this->assertStringContainsString('<h2 class="h3">Zdroje</h2>', $html, $slug);
            $sourcesHtml = substr($html, (int) strpos($html, '<h2 class="h3">Zdroje</h2>'));
            $this->assertGreaterThanOrEqual(2, substr_count($sourcesHtml, '<li><a href="https://'), $slug . ': v oddílu Zdroje jsou nejméně dva odkazy');
            $this->assertSame('2026-12-13', $GLOBALS['PLATFORM_JSONLD'][0]['dateModified'], $slug);
            $this->assertSame('BreadcrumbList', $GLOBALS['PLATFORM_JSONLD'][1]['@type'], $slug);
            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $body, $slug . ': ' . $needle);
            }
            $this->assertStringContainsString('<h2>Jak s tím pomůže web domu</h2>', $body, $slug);
            $this->assertStringEndsWith("</p>\n", substr($body, (int) strrpos($body, '<h2>')), $slug . ': oddíl o webu je poslední');
            $this->assertSame((int) strrpos($body, '<h2>'), (int) strpos($body, '<h2>Jak s tím pomůže web domu</h2>'), $slug . ': oddíl o webu je poslední');
            [$claim, $file, $inCode] = $features[$slug];
            $this->assertStringContainsString($claim, $body, $slug);
            $this->assertStringContainsString($inCode, (string) file_get_contents($root . '/' . $file), $slug . ': funkce, o které článek mluví, ve webu je');
            $this->assertDoesNotMatchRegularExpression('~nej[a-zěščřžýáíéúů]+ší|jedinečn|bezkonkurenčn~u', substr($body, (int) strrpos($body, '<h2>')), $slug . ': bez superlativů');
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
