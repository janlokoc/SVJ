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
        visitors_schema();
        pq('DELETE FROM site_visits');
        pq('DELETE FROM site_visitors');   // návštěvy z testů, které stahují skutečné stránky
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
        $this->assertFalse(visit_countable('GET', '/pro-pravnika/' . str_repeat('a1', 16), $ua), 'tajný kód z adresy se do statistik nezapíše');
        $this->assertFalse(visit_countable('GET', '/pro-pravnika/' . str_repeat('a1', 16) . '/smlouva', $ua));
    }

    /** Počítá server při vykreslení; roboti, chybové stránky a dotazy skriptů ne. */
    public function testServerCountsTheVisit(): void
    {
        $server = $_SERVER;
        $keep = pset('visit_clean_from');
        visitors_schema();
        signup_stats_schema();
        pq('DELETE FROM site_visitors');
        pq("DELETE FROM signup_stats WHERE kind = 'k1:otevreni'");
        try {
            pset_save('visit_clean_from', '');
            $_SERVER['HTTP_HOST'] = 'spolecnyweb.cz';
            $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1';
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'cs';
            $_SERVER['HTTP_REFERER'] = 'https://www.lide.cz/';
            unset($_SERVER['HTTP_SEC_FETCH_MODE'], $_SERVER['HTTP_PURPOSE'], $_SERVER['HTTP_SEC_PURPOSE']);
            $this->assertFalse(visit_page('GET', '/cenik', 404), 'neexistující stránka');
            $this->assertFalse(visit_page('POST', '/registrace'), 'odeslaný formulář');
            $this->assertTrue(visit_page('GET', '/cenik'));
            $_SERVER['HTTP_REFERER'] = 'https://spolecnyweb.cz/cenik';
            $_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
            $this->assertTrue(visit_page('GET', '/registrace'));
            $_SERVER['HTTP_SEC_FETCH_MODE'] = 'cors';
            $this->assertFalse(visit_page('GET', '/cenik'), 'dotaz skriptu');
            unset($_SERVER['HTTP_SEC_FETCH_MODE'], $_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $this->assertFalse(visit_page('GET', '/cenik'), 'bez jazyka prohlížeče jde o robota');
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'cs';
            $_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
            $this->assertFalse(visit_page('GET', '/cenik'), 'robot');
            $s = visits_summary(30);
            $this->assertSame(2, $s['total']);
            $this->assertSame(['lide.cz'], array_column($s['sources'], 'source'));
            $this->assertSame([1, 1], [(int) pq('SELECT COUNT(*) FROM site_visitors')->fetchColumn(), (int) pq('SELECT MAX(step) FROM site_visitors')->fetchColumn()], 'jeden člověk, otevřel registraci');
            $this->assertSame(1, (int) pq("SELECT SUM(n) FROM signup_stats WHERE kind = 'k1:otevreni'")->fetchColumn());

            // Trychtýř starší dny s větším podílem robotů vynechá.
            $this->assertSame('', visit_clean_since());
            visit_record('/', 'přímo', date('Y-m-d', strtotime('-5 day')));
            $this->assertSame(2, visits_funnel(30)['steps'][0]['n']);
            pset_save('visit_clean_from', date('Y-m-d', strtotime('-1 day')));
            $this->assertSame(1, visits_funnel(30)['steps'][0]['n']);
            $this->assertSame(date('Y-m-d', strtotime('-1 day')), visits_summary(30)['clean_since']);
        } finally {
            $_SERVER = $server;
            pset_save('visit_clean_from', $keep);
            pq('DELETE FROM site_visitors');
            pq('DELETE FROM signup_stats');
        }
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
        $h = house_visits_summary(30);
        $this->assertSame(1, visits_summary(0)['total'], '0 = celé období');
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/navstevnost/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>Návštěvnost webu</h1>', $html);
        $this->assertStringNotContainsString('stats-tabs', $html, 'záložky Statistik jsou v levém menu konzole, ne na stránce');
        $this->assertStringContainsString('lide.cz', $html);
        $this->assertStringContainsString('/mesicni-informace-o-spotrebe', $html);
    }

    public function testHookedIntoPublicSiteAndConsoleMenu(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('<?php visit_page(', (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
        // Bez skriptu v prohlížeči (rozhodnutí 1. 1. 2027): čtení údajů ze zařízení by chtělo souhlas.
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringNotContainsString('navigator.webdriver', $js);
        $this->assertStringNotContainsString('dataset.visit', $js);
        $this->assertStringNotContainsString('/navsteva', (string) file_get_contents($root . '/index.php'));
        $this->assertSame('statistiky', console_current('/navstevnost')[0]);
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
        render('ext/navstevnost/console', ['title' => 'Statistiky', 'days' => 7, 'v' => visits_summary(7), 'f' => $f, 'h' => house_visits_summary(7)]);
        $html = (string) ob_get_clean();
        unset($GLOBALS['PATH']);
        $this->assertStringContainsString('Kde lidé odpadají', $html);
        $this->assertStringContainsString('tady ztrácíme nejvíc', $html);
        $this->assertStringContainsString('12 % z předchozího', $html);
        // Marketingový trychtýř: šest fází, pruhy přes SVG (web zakazuje vložené styly) a věta, co čísla znamenají.
        $this->assertStringContainsString('Cesta od návštěvy k platícímu zákazníkovi', $html);
        $this->assertSame(6, substr_count($html, 'class="mfunnel-row'));
        $this->assertStringNotContainsString('style="width', $html);
        $this->assertStringContainsString('Ze 100 návštěv webu', $html);
    }

    /** Trychtýř: podíly se počítají jen mezi kroky za stejné období; zkouška a platící jsou stav dnes. */
    public function testMarketingFunnelStages(): void
    {
        $m = marketing_funnel(7, ['trial' => 2, 'paid' => 0]);
        $this->assertSame(['Návštěvníci', 'Zájem', 'Rozhodnutí', 'Nový web', 'Zkouška', 'Zákazníci'], array_column($m['stages'], 'name'));
        $this->assertSame(2, $m['stages'][4]['n']);
        $this->assertNull($m['stages'][4]['of_prev'], 'stav dnes se s obdobím nesrovnává');
        $this->assertFalse($m['stages'][5]['period']);
        $this->assertStringContainsString('Platícího zákazníka zatím nemáme; na zkoušku jsou 2 weby.', implode(' ', $m['verdict']));
        foreach ($m['stages'] as $st) {
            $this->assertGreaterThanOrEqual(6.0, $st['width']);
            $this->assertLessThanOrEqual(100.0, $st['width']);
        }
        $paid = marketing_funnel(7, ['trial' => 1, 'paid' => 3]);
        $this->assertStringContainsString('Právě teď platí 3 weby a 1 je na zkoušku.', implode(' ', $paid['verdict']));
    }

    /** Proklik z webu existujícího domu je zdroj „web domu“ (adresa /slug, subdoména i vlastní doména), ukázkový dům ne. */
    public function testHouseRefererIsOwnSource(): void
    {
        pq("DELETE FROM tenants WHERE slug IN ('testdum-a', 'testdum-demo')");
        pq("INSERT INTO tenants (slug, name, title, custom_domain, demo, created_at) VALUES ('testdum-a', 'SVJ Testovací 1', 'SVJ Testovací 1', 'svj-testovaci.cz', 0, '2026-12-01 10:00:00')");
        pq("INSERT INTO tenants (slug, name, title, demo, created_at) VALUES ('testdum-demo', 'Ukázka', 'Ukázka', 1, '2026-12-01 10:00:00')");
        $this->assertTrue(visit_house_referer('https://spolecnyweb.cz/testdum-a/aktuality', 'spolecnyweb.cz'));
        $this->assertTrue(visit_house_referer('https://testdum-a.spolecnyweb.cz/', 'www.spolecnyweb.cz'));
        $this->assertTrue(visit_house_referer('https://www.svj-testovaci.cz/', 'spolecnyweb.cz'));
        $this->assertFalse(visit_house_referer('https://spolecnyweb.cz/cenik', 'spolecnyweb.cz'), 'stránka webu služby');
        $this->assertFalse(visit_house_referer('https://spolecnyweb.cz/testdum-demo', 'spolecnyweb.cz'), 'ukázkový web');
        $this->assertFalse(visit_house_referer('https://lide.cz/', 'spolecnyweb.cz'));
        $this->assertFalse(visit_house_referer('', 'spolecnyweb.cz'));
        pq("DELETE FROM tenants WHERE slug IN ('testdum-a', 'testdum-demo')");
    }

    /** Weby domů: počítají se zvlášť podle toho, kdo stránku zobrazil; podpora, API, soubory a roboti ne. */
    public function testHouseVisitsCountedSeparately(): void
    {
        house_visits_schema();
        pq('DELETE FROM house_visits');
        pq("DELETE FROM tenants WHERE slug IN ('testdum-a', 'testdum-b')");
        pq("INSERT INTO tenants (slug, name, title, demo, created_at) VALUES ('testdum-a', 'SVJ Testovací 1', 'SVJ Testovací 1', 0, '2026-12-01 10:00:00')");
        pq("INSERT INTO tenants (slug, name, title, demo, created_at) VALUES ('testdum-b', 'SVJ Testovací 2', 'SVJ Testovací 2', 0, '2026-12-01 10:00:00')");
        $ua = 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0';
        $this->assertTrue(house_visit_countable('GET', '/aktuality/12', $ua));
        $this->assertFalse(house_visit_countable('GET', '/aktuality', $ua, [], true), 'podpora provozovatele');
        $this->assertFalse(house_visit_countable('POST', '/prihlaseni', $ua));
        $this->assertFalse(house_visit_countable('GET', '/api/posts', $ua));
        $this->assertFalse(house_visit_countable('GET', '/dokumenty/5/soubor.pdf', $ua));
        $this->assertFalse(house_visit_countable('GET', '/', 'Mozilla/5.0 (compatible; SeznamBot/4.0)'));
        foreach (['host', 'host', 'obyvatel', 'vybor'] as $who) {
            house_visit_record('testdum-a', $who);
        }
        house_visit_record('testdum-b', 'host', date('Y-m-d', strtotime('-60 day')));
        $h = house_visits_summary(30);
        $this->assertSame(['host' => 2, 'obyvatel' => 1, 'vybor' => 1], $h['tot']);
        $this->assertSame(4, $h['total']);
        $this->assertSame('SVJ Testovací 1', $h['rows'][0]['name']);
        $this->assertSame(1, (int) $h['rows'][0]['vybor']);
        $this->assertGreaterThanOrEqual(1, $h['quiet'], 'dům B za 30 dní nikdo neotevřel');
        $this->assertSame(5, house_visits_summary(0)['total']);
        $this->assertSame(0, visits_summary(30)['total'], 'do webu služby se nepřičítá');

        $days = 30;
        $v = visits_summary(30);
        $f = visits_funnel(30);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/navstevnost/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h2>Weby domů</h2>', $html);
        $this->assertStringContainsString('SVJ Testovací 1', $html);
        pq('DELETE FROM house_visits');
        pq("DELETE FROM tenants WHERE slug IN ('testdum-a', 'testdum-b')");
    }

    public function testHouseTrackingHookedIntoHouseWebs(): void
    {
        $this->assertStringContainsString('house_visit_track(TENANT, $METHOD, $PATH)', (string) file_get_contents(dirname(__DIR__, 2) . '/index.php'));
    }
}
