<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Tři články průvodce o dálkových odečtech a měsíční informaci o spotřebě (20. 12. 2026): existují, mají popis, jsou v mapě webu,
 * mají platná strukturovaná data (Article), klíčová čísla a lhůty ze zákonů č. 67/2013 Sb. a č. 406/2000 Sb. ve znění od 1. 1. 2027,
 * výzvu k založení webu zdarma, vzájemné odkazy a odkazy ze stránky kampaně, z původního článku a z obrazovky Dálkové odečty.
 */
final class PruvodceDalkoveOdectyTest extends TestCase
{
    private const SLUGS = ['odectova-firma-neposila-data', 'vzor-oznameni-o-informaci-o-spotrebe', 'dalkove-odecty-kontrola-a-pokuty'];

    /** Klíčová tvrzení ověřená v předpisech – při změně zákona se článek i test upraví zároveň. */
    private const FACTS = [
        'odectova-firma-neposila-data' => ['§ 8a odst. 1 a 2', '§ 2 odst. 1 písm. a) bod 2', 'do konce následujícího kalendářního měsíce', '25 pracovních dnů',
            '§ 2 odst. 2 až 4', '1. 1. 2022', '§ 7 odst. 11 zákona č. 406/2000 Sb.', 'do 1. ledna 2027', 'upravený korekcemi a výpočtovými metodami',
            'nelze zahrnout do nákladů na služby', '§ 3 odst. 4', '§ 4 odst. 2', 'stanov'],
        'vzor-oznameni-o-informaci-o-spotrebe' => ['§ 8a odst. 5', 'prokazatelně vyrozumí', 'nestačí, pokud nebylo předem dohodnuto', 'datové schránky',
            '§ 2 odst. 1 písm. a) bod 1', 'po dobu aktuálního zúčtovacího období', 'může žádat zálohu', '25 pracovních dnů', 'stanov', 'data-copy='],
        'dalkove-odecty-kontrola-a-pokuty' => ['Státní energetická inspekce', '§ 13a odst. 1', '§ 12b', '§ 12a odst. 1 písm. s) bod 2', 'až 200 000 Kč',
            '§ 12a odst. 4 písm. a)', '§ 12 odst. 1 písm. j) bod 2', '§ 7 odst. 10', '§ 7 odst. 12', 'neobsahuje přestupky',
            '50 Kč za každý započatý den prodlení', '§ 13 odst. 2', 'druhé straně', 'Neověřeno'],
    ];

    public function testArticlesExistWithDescriptionSitemapJsonLdAndCta(): void
    {
        $root = dirname(__DIR__, 2);
        $xml = platform_sitemap_xml();
        foreach (self::SLUGS as $slug) {
            $this->assertArrayHasKey($slug, PRUVODCE, $slug);
            $a = PRUVODCE[$slug];
            $this->assertSame('2026-12-20', $a[2], $slug . ': datum ověření');
            $this->assertGreaterThan(100, mb_strlen($a[1]), $slug . ': popis pro vyhledávače');
            $this->assertContains(PRUVODCE_SRC['sluzby2027'], $a[3], $slug . ': znění zákona o službách od 1. 1. 2027');
            $this->assertContains(PRUVODCE_SRC['mmr'], $a[3], $slug . ': výklad MMR');
            $this->assertArrayHasKey('/pruvodce/' . $slug, PLATFORM_SEO_PAGES, $slug);
            $this->assertLessThanOrEqual(220, mb_strlen(PLATFORM_SEO_PAGES['/pruvodce/' . $slug][1]), $slug . ': popis do výsledků hledání');
            $this->assertStringContainsString('<loc>' . platform_url('/pruvodce/' . $slug) . '</loc>', $xml, $slug . ': v mapě webu');

            $GLOBALS['PLATFORM_JSONLD'] = [];
            $html = $this->render($slug);
            $this->assertStringContainsString('Ověřeno k 20. 12. 2026', $html, $slug);
            $ld = $GLOBALS['PLATFORM_JSONLD'][0];
            $this->assertNotFalse(json_encode($ld, JSON_THROW_ON_ERROR), $slug);
            $this->assertSame(['https://schema.org', 'Article', $a[0], $a[1], '2026-12-20'], [$ld['@context'], $ld['@type'], $ld['headline'], $ld['description'], $ld['dateModified']], $slug);
            $this->assertSame(array_map(fn($s) => $s[1], $a[3]), $ld['citation'], $slug);
            $this->assertStringContainsString('href="' . url('/registrace') . '">Založit web zdarma</a>', $html, $slug . ': výzva k založení webu');

            $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
            foreach (self::FACTS[$slug] as $needle) {
                $this->assertStringContainsString($needle, $body, $slug . ': ' . $needle);
            }
            $last = substr($body, (int) strrpos($body, '<h2>'));
            $this->assertStringStartsWith('<h2>Jak s tím pomůže web domu</h2>', $last, $slug . ': oddíl o webu je poslední');
            $this->assertStringContainsString('i ve Zdarma', $last, $slug . ': zákonná povinnost je v edici Zdarma');
            $this->assertDoesNotMatchRegularExpression('~nej[a-zěščřžýáíéúů]+ší|jedinečn|bezkonkurenčn~u', $last, $slug . ': bez superlativů');
            foreach (array_diff(self::SLUGS, [$slug]) as $other) {
                $this->assertStringContainsString("url('/pruvodce/" . $other . "')", $body, $slug . ' odkazuje na ' . $other);
            }
            $this->assertStringContainsString("url('/pruvodce/informace-o-spotrebe-tepla-a-vody')", $body, $slug . ': odkaz na základní článek');
        }
        $GLOBALS['PLATFORM_JSONLD'] = [];
    }

    /** Vzory ke zkopírování: text v poli i v tlačítku je stejný a escapovaný; funkce webu, o které články mluví, ve webu jsou. */
    public function testTemplatesAndFeatureClaims(): void
    {
        $root = dirname(__DIR__, 2);
        $GLOBALS['PLATFORM_JSONLD'] = [];
        $html = $this->render('vzor-oznameni-o-informaci-o-spotrebe');
        $this->assertSame(3, substr_count($html, 'data-copy="'), 'tři vzory');
        $this->assertSame(3, substr_count($html, 'readonly data-select-all'), 'pole s textem jde označit i bez schránky');
        $this->assertStringContainsString('Pronajímáte byt?', $html);
        $this->assertStringContainsString('§ 8a odst. 5 zákona č. 67/2013 Sb.', $html, 'žádost o listinnou podobu cituje zákon');
        $html = $this->render('odectova-firma-neposila-data');
        $this->assertSame(1, substr_count($html, 'data-copy="'), 'vzor žádosti odečtové firmě');
        $this->assertStringNotContainsString('<script', substr($html, (int) strpos($html, '<textarea')), 'text vzoru je escapovaný');
        $GLOBALS['PLATFORM_JSONLD'] = [];

        // Funkce webu, o které se závěrečné oddíly opírají.
        $this->assertSame(3, METER_MISSING_DAY, 'článek uvádí hlídání chybějících dat od 3. dne');
        $meters = (string) file_get_contents($root . '/app/meters_lib.php');
        $this->assertStringContainsString("(int) date('j') < 5", $meters, 'upozornění od 5. dne v měsíci');
        $this->assertStringContainsString('function meter_missing_request', $meters, 'žádost odečtové firmě o doplnění');
        $this->assertStringContainsString('meter_notice_view', (string) file_get_contents($root . '/app/ext/doruceni_lib.php'), 'záznam, kdo si informaci otevřel');
        $this->assertSame('standard', PLAN_FEATURES['odecty'][0], 'automatický příjem dat je v edici Standard');

        // Odkazy z míst, kde se o tématu mluví.
        $campaign = (string) file_get_contents($root . '/app/views/ext/pricing/consumption.php');
        $base = (string) file_get_contents($root . '/app/views/ext/pruvodce/informace-o-spotrebe-tepla-a-vody.php');
        foreach (self::SLUGS as $slug) {
            $this->assertStringContainsString("url('/pruvodce/" . $slug . "')", $campaign, 'stránka kampaně odkazuje na ' . $slug);
            $this->assertStringContainsString("url('/pruvodce/" . $slug . "')", $base, 'základní článek odkazuje na ' . $slug);
        }
        $this->assertStringContainsString("platform_url('/pruvodce/odectova-firma-neposila-data')", (string) file_get_contents($root . '/app/views/admin/meters.php'), 'obrazovka Dálkové odečty odkazuje na článek');
    }

    private function render(string $slug): string
    {
        $a = PRUVODCE[$slug];
        $title = $a[0];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/pruvodce/article.php';
        return (string) ob_get_clean();
    }
}
