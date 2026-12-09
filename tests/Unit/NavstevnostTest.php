<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návštěvnost webu služby (app/ext/navstevnost_lib.php): bez cookies a IP, jen součty za den, stránku a zdroj. */
final class NavstevnostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        visits_schema();
        pq('DELETE FROM site_visits');
    }

    public function testSourceFromRefererAndUtm(): void
    {
        $this->assertSame('lide.cz', visit_source('https://www.lide.cz/diskuze/abc', 'spolecnyweb.cz'));
        $this->assertSame('novinky.cz', visit_source('https://m.novinky.cz/clanek/1', 'spolecnyweb.cz'));
        $this->assertSame('web', visit_source('https://spolecnyweb.cz/cenik', 'www.spolecnyweb.cz'), 'proklik v rámci webu');
        $this->assertSame('web', visit_source('https://staging.spolecnyweb.cz/', 'spolecnyweb.cz'));
        $this->assertSame('přímo', visit_source('', 'spolecnyweb.cz'));
        $this->assertSame('letak', visit_source('', 'spolecnyweb.cz', ['utm_source' => 'Letak']));
        $this->assertSame('přímo', visit_source('', 'spolecnyweb.cz', ['utm_source' => '<script>']), 'neplatný utm se ignoruje');
    }

    public function testOnlyRealPageViewsCount(): void
    {
        $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';
        $this->assertTrue(visit_countable('GET', '/mesicni-informace-o-spotrebe', $ua));
        $this->assertTrue(visit_countable('GET', '/', $ua));
        $this->assertFalse(visit_countable('POST', '/registrace', $ua));
        $this->assertFalse(visit_countable('GET', '/', 'Googlebot/2.1'));
        $this->assertFalse(visit_countable('GET', '/', 'facebookexternalhit/1.1'));
        $this->assertFalse(visit_countable('GET', '/', ''));
        $this->assertFalse(visit_countable('GET', '/robots.txt', $ua));
        $this->assertFalse(visit_countable('GET', '/', $ua, ['HTTP_SEC_PURPOSE' => 'prefetch']), 'přednačtení není návštěva');
        $this->assertFalse(visit_countable('GET', '/', $ua, [], ['sid' => 1]), 'provozovatel se nepočítá');
        $this->assertFalse(visit_countable('GET', '/Neco?x', $ua));
    }

    public function testSummaryAggregatesWithoutPersonalData(): void
    {
        $today = date('Y-m-d');
        visit_record('/', 'lide.cz');
        visit_record('/', 'lide.cz');
        visit_record('/cenik', 'web');
        visit_record('/mesicni-informace-o-spotrebe', 'přímo');
        visit_record('/', 'přímo', date('Y-m-d', strtotime('-40 day')));
        $cols = array_column(pq('PRAGMA table_info(site_visits)')->fetchAll(), 'name');
        $this->assertSame(['day', 'path', 'source', 'n'], $cols, 'žádná IP ani identifikátor návštěvníka');

        $s = visits_summary(30);
        $this->assertSame(4, $s['total']);
        $this->assertSame(3, $s['entries'], 'proklik v rámci webu není příchod');
        $this->assertSame(['lide.cz', 'přímo'], array_column($s['sources'], 'source'));
        $this->assertSame([['source' => 'lide.cz', 'path' => '/', 'n' => 2]], $s['landings']);
        $this->assertSame($today, $s['days'][0]['day']);
        $this->assertSame(5, visits_summary(90)['total']);
    }

    public function testConsoleViewRenders(): void
    {
        visit_record('/mesicni-informace-o-spotrebe', 'lide.cz');
        $days = 30;
        $v = visits_summary(30);
        $f = visits_funnel(30);
        $this->assertSame(1, visits_summary(0)['total'], '0 = celé období');
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/navstevnost/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>Statistiky</h1>', $html);
        $this->assertStringContainsString('Návštěvnost webu', $html);
        $this->assertStringContainsString('Zájem o funkce', $html, 'záložky Statistik');
        $this->assertStringContainsString('lide.cz', $html);
        $this->assertStringContainsString('/mesicni-informace-o-spotrebe', $html);
    }

    public function testHookedIntoPublicSiteAndConsoleMenu(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('visit_track($METHOD, $PATH)', (string) file_get_contents($root . '/app/platform_site.php'));
        $this->assertStringContainsString("['/navstevnost', 'Statistiky']", (string) file_get_contents($root . '/app/views/platform/layout.php'));
    }

    /** Trychtýř: příchody → registrace → krok správce → vzniklé weby, s místem, kde odpadá nejvíc lidí. */
    public function testFunnelShowsWhereWeLosePeople(): void
    {
        $d = date('Y-m-d');
        foreach ([['/', 'přímo', 80], ['/', 'lide.cz', 20], ['/cenik', 'web', 30], ['/registrace', 'web', 12], ['/registrace/spravce', 'web', 5]] as [$path, $src, $n]) {
            pq('INSERT INTO site_visits (day, path, source, n) VALUES (?,?,?,?)', [$d, $path, $src, $n]);
        }
        $before = visits_funnel(7)['steps'][3]['n'];
        $f = visits_funnel(7);
        $this->assertSame([100, 12, 5], array_map(fn($s) => $s['n'], array_slice($f['steps'], 0, 3)));
        $this->assertSame(12.0, $f['steps'][1]['pct']);
        $this->assertSame(88, $f['steps'][1]['lost']);
        $this->assertSame(1, $f['leak'], 'nejvíc lidí odchází mezi příchodem a začátkem registrace');
        $this->assertSame($before, $f['steps'][3]['n']);
        $this->assertTrue(visits_funnel(0)['partial'], 'za celé období je krok správce neúplný');
        $this->assertTrue(visit_countable('GET', '/registrace/spravce', 'Mozilla/5.0 (Windows NT 10.0) Firefox/133.0'));

        $GLOBALS['PATH'] = '/navstevnost';
        ob_start();
        render('ext/navstevnost/console', ['title' => 'Statistiky', 'days' => 7, 'v' => visits_summary(7), 'f' => $f]);
        $html = (string) ob_get_clean();
        unset($GLOBALS['PATH']);
        $this->assertStringContainsString('Kde lidé odpadají', $html);
        $this->assertStringContainsString('tady ztrácíme nejvíc', $html);
        $this->assertStringContainsString('12 % z předchozího', $html);
    }
}
