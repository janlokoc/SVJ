<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Jednodenní anonymní návštěvník a označené odkazy (app/ext/navstevnost_lib.php, 12/2026): lidé místo zobrazení,
 * odkud přišli, kudy šli webem a odkud přišel ten, kdo založil web. Bez cookies a bez uložené IP adresy.
 */
final class NavstevniciTest extends TestCase
{
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/133.0';

    protected function setUp(): void
    {
        parent::setUp();
        visits_schema();
        visitors_schema();
        pq('DELETE FROM site_visits');
        pq('DELETE FROM site_visitors');
        pq('DELETE FROM campaign_links');
    }

    public function testDailySaltRotatesAndOldOneIsGone(): void
    {
        $a = visit_vid('203.0.113.7', self::UA, '2026-12-15');
        $this->assertSame($a, visit_vid('203.0.113.7', self::UA, '2026-12-15'), 'týž den, týž člověk');
        $this->assertNotSame($a, visit_vid('203.0.113.8', self::UA, '2026-12-15'), 'jiná adresa');
        $this->assertSame(16, strlen($a));
        $this->assertStringNotContainsString('203.0.113', $a);
        $old = pset('visit_salt');
        $b = visit_vid('203.0.113.7', self::UA, '2026-12-16');
        $this->assertNotSame($a, $b, 'nový den = jiný otisk');
        $this->assertStringStartsWith('2026-12-16:', pset('visit_salt'));
        $this->assertStringNotContainsString(explode(':', $old)[1], pset('visit_salt'), 'včerejší sůl je přepsaná');
        $cols = array_column(pq('PRAGMA table_info(site_visitors)')->fetchAll(), 'name');
        $this->assertSame(['day', 'vid', 'source', 'landing', 'pages', 'last_path', 'trail', 'step'], $cols, 'žádná IP adresa ani prohlížeč');
    }

    public function testVisitorPathSourceAndStep(): void
    {
        $d = date('Y-m-d');
        visitor_record('aaaa', '/', 'přímo', $d);
        visitor_record('aaaa', '/cenik', 'web', $d);
        visitor_record('aaaa', '/cenik', 'web', $d);   // obnovení stránky se do cesty nepíše
        visitor_record('aaaa', '/', 'letak-brno', $d);   // později přišel z letáku: zdroj se upřesní
        visitor_record('aaaa', '/registrace', 'web', $d);
        $r = pq('SELECT * FROM site_visitors WHERE vid = ?', ['aaaa'])->fetch();
        $this->assertSame(5, (int) $r['pages']);
        $this->assertSame('/ /cenik / /registrace', $r['trail']);
        $this->assertSame('letak-brno', $r['source']);
        $this->assertSame('/registrace', $r['last_path']);
        $this->assertSame(1, (int) $r['step']);
        visitor_record('aaaa', '/funkce', 'lide.cz', $d);
        $this->assertSame('letak-brno', pq('SELECT source FROM site_visitors WHERE vid = ?', ['aaaa'])->fetchColumn(), 'první skutečný zdroj se už nepřepíše');
        $this->assertSame(1, (int) pq('SELECT step FROM site_visitors WHERE vid = ?', ['aaaa'])->fetchColumn(), 'krok registrace neklesne');

        for ($i = 0; $i < 20; $i++) {
            visitor_record('bbbb', '/p' . $i, 'přímo', $d);
        }
        $this->assertCount(VISITOR_TRAIL_MAX, explode(' ', (string) pq('SELECT trail FROM site_visitors WHERE vid = ?', ['bbbb'])->fetchColumn()));
        $this->assertSame(20, (int) pq('SELECT pages FROM site_visitors WHERE vid = ?', ['bbbb'])->fetchColumn());
    }

    /** Reklama se vyhodnocuje podle zdroje: statistiky pro agenty říkají, kolik lidí z něj otevřelo registraci a založilo web. */
    public function testStatisticsForAgentsShowResultsBySource(): void
    {
        $d = date('Y-m-d');
        visitor_record('r1', '/', 'zkouska-reklamy', $d);
        visitor_record('r1', '/registrace', 'web', $d);
        visitor_record('r2', '/', 'zkouska-reklamy', $d);
        $stats = service_statistics(7);
        $row = array_column($stats['people']['sources'], null, 'source')['zkouska-reklamy'];
        $this->assertSame([2, 1, 0], [(int) $row['n'], (int) $row['reg'], (int) $row['web']]);
    }

    public function testSignupGetsSourceOfTheDay(): void
    {
        $d = date('Y-m-d');
        $vid = visit_vid('198.51.100.4', self::UA, $d);
        visitor_record($vid, '/mesicni-informace-o-spotrebe', 'letak-brno', $d);
        visitor_record($vid, '/registrace', 'web', $d);
        visitor_record($vid, '/registrace/spravce', 'web', $d);
        visitor_signup(TENANT, $vid, $d);
        $t = tenant_row(TENANT);
        $this->assertSame('letak-brno', $t['signup_source']);
        $this->assertSame('/mesicni-informace-o-spotrebe', $t['signup_landing']);
        $this->assertSame(3, (int) pq('SELECT step FROM site_visitors WHERE vid = ?', [$vid])->fetchColumn());
        // Neznámý návštěvník (jiný den nebo zařízení): zdroj se nemění.
        pq("UPDATE tenants SET signup_source = '' WHERE slug = ?", [TENANT]);
        visitor_signup(TENANT, 'neznamy0000000000', $d);
        $this->assertSame('', tenant_row(TENANT)['signup_source']);
        $this->assertStringContainsString('visitor_signup($slug)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php'), 'zapojeno do konce registrace');
    }

    public function testSummaryAndPeopleFunnel(): void
    {
        $d = date('Y-m-d');
        foreach (['v1' => ['/', '/cenik'], 'v2' => ['/'], 'v3' => ['/funkce', '/registrace', '/registrace/spravce'], 'v4' => ['/cenik', '/registrace']] as $vid => $paths) {
            foreach ($paths as $i => $p) {
                visitor_record($vid, $p, $i ? 'web' : ($vid === 'v3' ? 'lide.cz' : 'přímo'), $d);
            }
        }
        $s = visitors_summary(7);
        $this->assertSame(4, $s['n']);
        $this->assertSame(1, $s['bounce'], 'v2 odešel po první stránce');
        $this->assertSame(['přímo', 'lide.cz'], array_column($s['sources'], 'source'));
        $this->assertSame(1, (int) $s['sources'][1]['form']);
        $this->assertSame(['/', '/cenik'], array_column($s['exits'], 'path'), 'kde odešli ti, kdo registraci neotevřeli (při shodě podle adresy)');
        $this->assertSame(['/funkce → /registrace' => 1, '/cenik → /registrace' => 1], $s['paths']);

        $m = marketing_funnel(7, ['trial' => 0, 'paid' => 0]);
        $this->assertTrue($m['people']);
        $this->assertSame([4, 2, 1], array_slice(array_column($m['stages'], 'n'), 0, 3));
        $this->assertStringContainsString('Ze 100 lidí, kteří přišli na web', implode(' ', $m['verdict']));
        $this->assertSame(1, array_search(true, array_column($m['stages'], 'leak'), true), 'nejvíc lidí ztrácíme před registrací');
    }

    public function testTaggedLinks(): void
    {
        [$err] = campaign_save('x', '/');
        $this->assertNotNull($err);
        [$err] = campaign_save('Leták Brno', '/neexistuje');
        $this->assertNotNull($err);
        [$err, $code] = campaign_save('Leták Brno, prosinec', '/mesicni-informace-o-spotrebe');
        $this->assertNull($err);
        $this->assertSame('letak-brno-prosinec', $code);
        [, $code2] = campaign_save('Leták Brno – prosinec', '/');
        $this->assertSame('letak-brno-prosinec-2', $code2, 'kód je jedinečný');
        [, $code3] = campaign_save('Web', '/');
        $this->assertSame('odkaz-web', $code3, 'vyhrazené zdroje se nepoužijí');
        $this->assertSame($code, visit_source('', 'spolecnyweb.cz', ['utm_source' => $code]), 'kód projde jako zdroj návštěvy');

        $d = date('Y-m-d');
        visitor_record('c1', '/mesicni-informace-o-spotrebe', $code, $d);
        visitor_record('c1', '/registrace', 'web', $d);
        visitor_record('c2', '/', $code, $d);
        $links = array_column(campaign_list(7), null, 'code');
        $this->assertSame(2, $links[$code]['people']);
        $this->assertSame(1, $links[$code]['reg']);
        $this->assertStringEndsWith('/mesicni-informace-o-spotrebe?utm_source=letak-brno-prosinec', $links[$code]['url']);
        $this->assertSame('Leták Brno, prosinec (označený odkaz)', visit_source_label($code));
        campaign_delete($code2);
        $this->assertArrayNotHasKey($code2, array_column(campaign_list(7), null, 'code'));
    }

    public function testConsoleShowsPeopleAndLinksEscaped(): void
    {
        campaign_save('<b>Leták</b>', '/');
        visit_record('/', 'přímo');
        visitor_record('x1', '/', 'přímo', date('Y-m-d'));
        $days = 7;
        $v = visits_summary(7);
        $f = visits_funnel(7);
        $h = house_visits_summary(7);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/navstevnost/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Odkud lidé chodí a jak daleko dojdou', $html);
        $this->assertStringContainsString('id="odkazy"', $html);
        $this->assertStringContainsString('&lt;b&gt;Leták&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Leták</b>', $html);
        $this->assertStringContainsString('name="_csrf"', $html);
        $this->assertStringContainsString('<svg', $html, 'QR kód pro leták');
        $this->assertStringContainsString('člověk', $html);
    }

    public function testPrivacyTextDescribesMeasurement(): void
    {
        $this->assertStringContainsString('klíč se každý den vymění a starý se smaže', PLATFORM_PRIVACY);
        $this->assertStringContainsString('IP adresu neukládáme', PLATFORM_PRIVACY);
        // Povinné údaje podle čl. 13 GDPR: příjemci, nutnost údajů, doby uložení, odvolání souhlasu, námitka proti nabídkám bez důvodu, datum znění.
        foreach (['## Komu údaje předáváme', '## Které údaje potřebujeme', 'v tom za údaje odpovídá sama', 'Hlášení problémů a provozní záznamy', 'Souhlas můžete kdykoli odvolat', 'nemusíte ji zdůvodňovat'] as $s) {
            $this->assertStringContainsString($s, PLATFORM_PRIVACY);
        }
        $this->assertTrue(valid_date(PLATFORM_PRIVACY_FROM));
        $this->assertStringContainsString('po 90 dnech', PLATFORM_PRIVACY);
        $this->assertSame(90, VISITOR_KEEP_DAYS);
        $this->assertArrayHasKey('navstevnost', udot_items('pravnik'), 'měření bez souhlasu posoudí právník');
    }
}
