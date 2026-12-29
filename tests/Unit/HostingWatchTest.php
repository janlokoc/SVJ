<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Hlídání odstávek a výpadků hostingu (app/ext/hosting_lib.php) – čtení stránky hostingu, bez sítě. */
final class HostingWatchTest extends TestCase
{
    private const KEYS = ['hosting_data', 'hosting_tried', 'hosting_error', 'hosting_seen', 'contact_email', 'maint_from', 'maint_to'];
    private const CFG = ['server' => 'Gonzales', 'url' => 'https://hosting.example.test/odstavky/'];
    private array $old = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->old[$k] = pset($k);
            pset_save($k, '');
        }
        pset('__reset');
    }

    protected function tearDown(): void
    {
        foreach ($this->old as $k => $v) {
            pset_save($k, $v);
        }
        pset('__reset');
        parent::tearDown();
    }

    /** Stránka ve tvaru, jaký má hosting: <div id="ovČÍSLO" class="item …"> s nadpisem, datem, textem a druhem. */
    private function page(array $items): string
    {
        $h = '<html><body><div class="article">';
        foreach ($items as [$id, $title, $date, $text, $cat]) {
            $h .= '<div id="ov' . $id . '" class="item ind_shutdown"><div class="item-content-text"><h2 class="item-heading">' . $title . '</h2>'
                . '<div class="item-info"><div><span class="item-date"><svg viewBox="0 0 1 1"><path d="M112 0"></path></svg> ' . $date . '</span></div></div>'
                . '<div class="item-text"><div class="item-desc"><p>' . $text . '</p></div></div><div class="item-category">' . $cat . '</div></div></div>';
        }
        return $h . '</div></body></html>';
    }

    private function sample(): string
    {
        return $this->page([
            [920, 'Výpadek webserveru Gonzales', '21. 12. 2026', 'Dnes kolem 20:15&nbsp;došlo k výpadku webserveru na serveru Gonzales. Provoz byl obnoven ve 20:50.', 'výpadek'],
            [919, 'Odstavení webserveru Irene', '19. 12. 2026', 'Na webserveru Irene jsme zaznamenali incident.', 'odstávka'],
            [918, 'Odstávka serverů', '17. 12. 2026', 'Dnes v noci restartujeme servery sdíleného hostingu s řadou PHP 5.6 a vyššími.', 'odstávka'],
            [915, 'Odstávka webserveru Gonzales', '7. 12. 2026', 'Dnes po 23. hodině bude webserver Gonzales na několik minut nedostupný.', 'odstávka'],
            [800, 'Odstávka webserveru Gonzales', '1. 3. 2026', 'Stará odstávka.', 'odstávka'],
        ]);
    }

    public function testParseReadsItemsNewestFirst(): void
    {
        $items = hosting_parse($this->sample());
        $this->assertCount(5, $items);
        $this->assertSame(920, $items[0]['id']);
        $this->assertSame('2026-12-21', $items[0]['date']);
        $this->assertSame('vypadek', $items[0]['kind']);
        $this->assertSame('odstavka', $items[3]['kind']);
        $this->assertStringContainsString('kolem 20:15 došlo', $items[0]['text']);
        $this->assertStringNotContainsString('<', $items[0]['text']);
        $this->assertSame([], hosting_parse('<html><body>Stránka se změnila</body></html>'));
    }

    public function testRelevance(): void
    {
        $items = hosting_parse($this->sample());
        $this->assertSame('ours', hosting_relevance($items[0], 'Gonzales'));
        $this->assertSame('', hosting_relevance($items[1], 'Gonzales'));
        $this->assertSame('ours', hosting_relevance($items[2], 'Gonzales', '8.3.14'), 'Restart všech serverů s PHP 5.6 a vyšším se týká i nás.');
        $this->assertSame('maybe', hosting_relevance($items[2], 'Gonzales', '5.4.0'));
        $this->assertSame('', hosting_relevance(['title' => 'Odstávka webserverů', 'text' => 'Restart serverů s řadou PHP 5.6 a vyššími kromě serveru Gonzales.'], 'Gonzales', '8.3'));
        // Jméno serveru jako součást jiného slova se nepočítá.
        $this->assertSame('', hosting_relevance(['title' => 'Odstávka serveru Gonzalesova', 'text' => ''], 'Gonzales'));
    }

    public function testRefreshStoresOnlyOurServerWithinKeepDays(): void
    {
        $now = strtotime('2026-12-21 21:40:00');
        $this->assertTrue(hosting_refresh(self::CFG, fn() => $this->sample(), $now));
        $d = hosting_data();
        $this->assertSame([920, 918, 915], array_column($d['items'], 'id'));
        $this->assertSame('', pset('hosting_error'));
        $this->assertSame('920', pset('hosting_seen'));
    }

    public function testFirstReadSendsNothingAndNewItemSendsMail(): void
    {
        pset_save('contact_email', 'provoz@example.test');
        pset('__reset');
        $now = strtotime('2026-12-21 21:40:00');
        $before = count($this->mails());
        hosting_refresh(self::CFG, fn() => $this->sample(), $now);
        $this->assertCount($before, $this->mails(), 'První čtení e-mail neposílá.');
        $next = $this->page([
            [922, 'Odstávka webserveru Gonzales', '22. 12. 2026', 'Dnes po 23. hodině bude webserver Gonzales na několik minut nedostupný.', 'odstávka'],
            [921, 'Odstávka webserveru Green', '22. 12. 2026', 'Dnes bude webserver Green nedostupný.', 'odstávka'],
            [920, 'Výpadek webserveru Gonzales', '21. 12. 2026', 'Výpadek.', 'výpadek'],
        ]);
        hosting_refresh(self::CFG, fn() => $next, $now + 86400);
        $mails = $this->mails();
        $this->assertCount($before + 1, $mails);
        $last = end($mails);
        $this->assertSame('provoz@example.test', $last['to']);
        $this->assertStringContainsString('Hosting ohlásil odstávku', mb_decode_mimeheader((string) $last['subject']));
        $body = quoted_printable_decode((string) $last['body']);
        $this->assertStringContainsString('#ov922', $body);
        $this->assertStringNotContainsString('Green', $body);
        // Stejná stránka podruhé už e-mail neposílá.
        hosting_refresh(self::CFG, fn() => $next, $now + 90000);
        $this->assertCount($before + 1, $this->mails());
    }

    public function testFailedReadKeepsDataAndReportsError(): void
    {
        $now = strtotime('2026-12-21 21:40:00');
        hosting_refresh(self::CFG, fn() => $this->sample(), $now);
        $this->assertFalse(hosting_refresh(self::CFG, fn() => null, $now + 4000));
        $this->assertSame('Stránka hostingu neodpověděla.', pset('hosting_error'));
        $this->assertCount(3, hosting_data()['items']);
        $this->assertFalse(hosting_refresh(self::CFG, fn() => '<html></html>', $now + 8000));
        $this->assertStringContainsString('nepodařilo najít', pset('hosting_error'));
        [$state] = hosting_watch_state($now + 3 * 86400);
        $this->assertSame('bad', $state);
    }

    public function testCurrentReadsAtMostOncePerHour(): void
    {
        $now = strtotime('2026-12-21 21:40:00');
        $calls = 0;
        $http = function () use (&$calls) {
            $calls++;
            return $this->sample();
        };
        hosting_current(self::CFG, $http, $now);
        hosting_current(self::CFG, $http, $now + 600);
        $this->assertSame(1, $calls);
        hosting_current(self::CFG, $http, $now + HOSTING_TTL + 1);
        $this->assertSame(2, $calls);
    }

    public function testBarShowsOnlyOnTheDayOfOurPlannedOutage(): void
    {
        hosting_refresh(self::CFG, fn() => $this->sample(), strtotime('2026-12-21 21:40:00'));
        // 7. 12. večer a noc poté: odstávka našeho serveru.
        $this->assertNotNull(hosting_planned_now(strtotime('2026-12-07 15:00:00')));
        $this->assertNotNull(hosting_planned_now(strtotime('2026-12-08 02:00:00')));
        $this->assertNull(hosting_planned_now(strtotime('2026-12-08 09:00:00')));
        // 17. 12. restart všech serverů s naší řadou PHP (web byl 23:33–23:39 opravdu nedostupný); 21. 12. je výpadek, ne plán.
        $this->assertSame(918, hosting_planned_now(strtotime('2026-12-17 22:00:00'))['id']);
        $this->assertNull(hosting_planned_now(strtotime('2026-12-18 07:00:00')));
        $this->assertNull(hosting_planned_now(strtotime('2026-12-21 22:00:00')));
        $bar = hosting_bar(strtotime('2026-12-07 15:00:00'));
        $this->assertStringContainsString('Odstávka serveru u hostingu', $bar);
        $this->assertSame('', hosting_bar(strtotime('2026-12-09 15:00:00')));
    }

    public function testPhpSeriesInAnnouncement(): void
    {
        $this->assertTrue(hosting_php_match('servery s řadou PHP 5.6 a vyššími', '8.3.6'));
        $this->assertTrue(hosting_php_match('na serverech s řadami PHP 5.4 a novějšími', '8.4.1'));
        $this->assertTrue(hosting_php_match('s řadami PHP 7.3, 8.2 a 8.4', '8.2.1'));
        $this->assertFalse(hosting_php_match('s řadami PHP 8.2 a 8.4', '8.3.6'));
        $this->assertFalse(hosting_php_match('Řada PHP 7.0 bude zachována', '8.3.6'));
        $this->assertFalse(hosting_php_match('databáze MySQL 5.6 a novější', '8.3.6'));
    }

    public function testWhenFollowsTheWordsOfTheHosting(): void
    {
        $w = fn(string $t, string $d = '2026-12-07') => hosting_when(['date' => $d, 'text' => $t]);
        $f = fn(array $x) => date('Y-m-d H:i', $x['from']) . '|' . date('Y-m-d H:i', $x['to']) . '|' . $x['label'];
        $this->assertSame('2026-12-07 23:00|2026-12-08 06:00|7. 12. 2026 po 23. hodině', $f($w('Dnes po 23. hodině večer bude webserver nedostupný.')));
        $this->assertSame('2026-12-07 21:00|2026-12-08 00:00|7. 12. 2026 před 23. hodinou', $f($w('Dnes před 23. hodinou večer bude webserver nedostupný.')));
        $this->assertSame('2026-12-31 22:00|2027-01-01 06:00|v noci na 1. 1. 2027', $f($w('Dnes v noci restartujeme servery.', '2026-12-31')));
        $this->assertSame('2026-12-08 01:00|2026-12-08 04:00|8. 12. 2026 mezi 1:00 a 3:00', $f($w('Dnes v noci. Odstávka proběhne mezi 1:00 a 3:00 ráno a potrvá cca 15 minut.')));
        $this->assertSame('2027-01-14 22:00|2027-01-15 06:00|v noci na 15. 1. 2027', $f($w('Ve čtvrtek 14. 1. v noci restartujeme servery.', '2026-12-28')));
        $this->assertStringContainsString('přesný čas hosting neuvedl', $w('Server bude odstaven.')['label']);
        $this->assertStringContainsString('v nejbližších dnech', $w('Během následujících dnů budeme restartovat webserver.')['label']);
    }

    /** Odstávka ohlášená na dny dopředu: na stránce Stav hned, pruhem na webech až 24 hodin předem jako naše okno. */
    public function testOutageAnnouncedAheadShowsOnStatusFirst(): void
    {
        $p = $this->page([[930, 'Odstávka webserveru Gonzales', '4. 1. 2027', 'Dne 14. 1. 2027 po 23. hodině bude webserver Gonzales nedostupný.', 'odstávka']]);
        $now = strtotime('2027-01-05 10:00:00');
        hosting_refresh(self::CFG, fn() => $p, $now);
        $this->assertSame(930, hosting_planned($now)['id']);
        $this->assertSame('', hosting_bar($now));
        $this->assertStringContainsString('14. 1. 2027 po 23. hodině', hosting_bar(strtotime('2027-01-14 08:00:00')));
        $this->assertNull(hosting_planned(strtotime('2027-01-15 07:00:00')));
    }

    /** Naše servisní okno a odstávka hostingu ve stejný den: ukážou se obě. */
    public function testBarShowsBothOurWindowAndHostingOutage(): void
    {
        $p = $this->page([[931, 'Odstávka webserveru Gonzales', date('j. n. Y'), 'Webserver Gonzales bude nedostupný.', 'odstávka']]);
        hosting_refresh(self::CFG, fn() => $p, time());
        pset_save('maint_from', date('Y-m-d H:i', time() - 600));
        pset_save('maint_to', date('Y-m-d H:i', time() + 3600));
        pset('__reset');
        $bar = maintenance_bar();
        $this->assertStringContainsString('Servisní okno', $bar);
        $this->assertStringContainsString('Odstávka serveru u hostingu', $bar);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/stav/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Odstávka serveru u hostingu ' . date('j. n. Y'), $html);
        $this->assertStringNotContainsString('Žádné servisní okno', $html);
    }

    /** Čtení nesmí záviset jen na plánovači GitHubu, večerní běhy vynechává (28. 12. 2026). */
    public function testMonitorVisitRefreshesOldData(): void
    {
        $ua = 'Mozilla/5.0+(compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)';
        $now = strtotime('2026-12-28 21:00:00');
        $planned = 0;
        $later = function (callable $f) use (&$planned): void {
            $planned++;
        };
        hosting_refresh(self::CFG, fn() => $this->sample(), $now);
        $this->assertFalse(hosting_on_monitor($ua, $now + 600, $later), 'Čerstvé záznamy se znovu nečtou.');
        $this->assertFalse(hosting_on_monitor('Mozilla/5.0 (iPhone)', $now + 2 * HOSTING_TTL, $later), 'Člověk na čtení nečeká.');
        $this->assertTrue(hosting_on_monitor($ua, $now + HOSTING_TTL + 1, $later));
        pset_save('hosting_tried', (string) ($now + HOSTING_TTL + 1));
        $this->assertFalse(hosting_on_monitor($ua, $now + HOSTING_TTL + 300, $later), 'Po neúspěchu se čeká HOSTING_RETRY.');
        $this->assertSame(1, $planned);
        $this->assertStringContainsString('hosting_on_monitor(', (string) file_get_contents(dirname(__DIR__, 2) . '/index.php'));
    }

    public function testFailedMailIsRetriedAtNextRead(): void
    {
        $now = strtotime('2026-12-21 21:40:00');
        hosting_refresh(self::CFG, fn() => $this->sample(), $now);
        $next = $this->page([[922, 'Odstávka webserveru Gonzales', '22. 12. 2026', 'Dnes po 23. hodině bude webserver Gonzales nedostupný.', 'odstávka']]);
        pset_save('contact_email', '');
        pset('__reset');
        $before = count($this->mails());
        hosting_refresh(self::CFG, fn() => $next, $now + 86400);
        $this->assertSame('920', pset('hosting_seen'), 'Bez odeslaného e-mailu zůstává záznam nový.');
        pset_save('contact_email', 'provoz@example.test');
        pset('__reset');
        hosting_refresh(self::CFG, fn() => $next, $now + 90000);
        $this->assertCount($before + 1, $this->mails());
        $this->assertSame('922', pset('hosting_seen'));
        $m = $this->mails();
        $this->assertStringContainsString('Kdy: 22. 12. 2026 po 23. hodině', quoted_printable_decode((string) end($m)['body']));
    }

    public function testThirdPartyTextIsEscapedOnPages(): void
    {
        $evil = $this->page([[930, 'Odstávka Gonzales <script>alert(1)</script>', date('j. n. Y'), 'Text &lt;img src=x onerror=alert(2)&gt; Gonzales', 'odstávka']]);
        hosting_refresh(self::CFG, fn() => $evil, time());
        $root = dirname(__DIR__, 2);
        foreach (['/app/views/ext/stav/page.php', '/app/views/ext/novinky/console.php'] as $f) {
            $src = (string) file_get_contents($root . $f);
            $this->assertDoesNotMatchRegularExpression('~<\?=\s*\$it\[~', $src, $f . ': záznam hostingu se vypisuje bez e().');
        }
        $this->assertStringNotContainsString('<script', hosting_data()['items'][0]['title']);
        $this->assertStringNotContainsString('<script', hosting_bar());
    }

    public function testConsoleCockpitShowsTheWatch(): void
    {
        // Kokpit počítá s dnešním datem, proto i dnešní záznam – s pevným datem test po dvou dnech přestal procházet (23. 12. 2026).
        $today = $this->page([[921, 'Výpadek webserveru Gonzales', date('j. n. Y'), 'Dnes došlo k výpadku webserveru na serveru Gonzales.', 'výpadek']]);
        hosting_refresh(self::CFG, fn() => $today, time());
        $rows = array_column(konzole_kokpit_auto([]), null, 0);
        $this->assertArrayHasKey('Odstávky a výpadky hostingu', $rows);
        $this->assertStringContainsString('Výpadek webserveru Gonzales', $rows['Odstávky a výpadky hostingu'][2]);
        hosting_refresh(self::CFG, fn() => $this->sample(), strtotime('2026-12-21 21:40:00'));
        [$state] = hosting_watch_state(strtotime('2026-12-21 22:00:00'));
        $this->assertSame('bad', $state, 'Výpadek našeho serveru z posledního dne svítí červeně.');
        [$state] = hosting_watch_state(strtotime('2026-12-23 10:00:00'));
        $this->assertSame('on', $state);
    }

    public function testConfigRejectsUnsafeValues(): void
    {
        $c = hosting_config();
        $this->assertSame(HOSTING_SERVER, $c['server']);
        $this->assertStringStartsWith('https://', $c['url']);
        $this->assertStringContainsString("'47 13-21 * * *'", (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/denni-ulohy.yml'));
        $this->assertStringContainsString("'17 7-21/2 * * *'", (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/denni-ulohy.yml'));
    }
}
