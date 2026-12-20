<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * „Připravíme web za Vás“ (app/ext/priprava_lib.php): lhůty v pracovních dnech, předvyplnění webu, stahování dokumentů
 * ze starého webu (jen veřejné servery, jen ten web, kontrola obsahu), odeslání odkazu výboru a automatické odeslání po lhůtě.
 */
final class PripravaTest extends TestCase
{
    private array $slugs = [];

    protected function tearDown(): void
    {
        unset($GLOBALS['PREP_FETCH']);
        foreach ($this->slugs as $s) {
            pq('DELETE FROM site_preps WHERE slug = ?', [$s]);
            pq('DELETE FROM tenants WHERE slug = ?', [$s]);
            tenant_delete_storage($s);
        }
        parent::tearDown();
    }

    private function request(string $oldWeb = ''): string
    {
        $name = 'SVJ Příprava ' . bin2hex(random_bytes(3));
        $slug = prep_request(['name' => $name, 'address' => 'Zkušební 1, Brno', 'ico' => '12345678', 'full' => '', 'slug' => '',
            'officers' => [['name' => 'Jana Zkušební', 'function' => 'předsedkyně výboru', 'position' => 'predseda', 'body' => 'výbor'], ['name' => 'Petr Pokusný', 'function' => 'člen výboru', 'position' => '', 'body' => 'výbor']]],
            ['person' => 'Jana Zkušební', 'email' => 'jana@example.org', 'phone' => '', 'old_web' => $oldWeb]);
        $this->slugs[] = $slug;
        return $slug;
    }

    public function testWorkdaysSkipWeekendsAndHolidays(): void
    {
        $this->assertSame('2026-12-28', prep_workdays_add('2026-12-23 15:00:00', 1), 'Štědrý den, svátky a neděle se nepočítají');
        $this->assertSame('2026-12-14', prep_workdays_add('2026-12-11', 1), 'z pátku na pondělí');
        $this->assertFalse(prep_workday('2027-03-26'), 'Velký pátek 2027');
        $this->assertFalse(prep_workday('2027-03-29'), 'Velikonoční pondělí 2027');
        $this->assertTrue(prep_workday('2027-03-30'));
    }

    public function testOldWebAddressAndPublicServersOnly(): void
    {
        $this->assertSame('https://www.svj-zahradni.cz', prep_old_web_clean(' www.svj-zahradni.cz '));
        $this->assertSame('http://svj.cz/dokumenty', prep_old_web_clean('http://svj.cz/dokumenty'));
        foreach (['localhost', 'https://intranet', 'https://a.cz:8080', 'javascript:alert(1)', 'https://user:heslo@svj.cz', 'ftp://svj.cz'] as $bad) {
            $this->assertSame('', prep_old_web_clean($bad), $bad);
        }
        foreach (['127.0.0.1', '10.1.2.3', '192.168.0.10', '169.254.169.254', '0.0.0.0'] as $ip) {
            $this->assertNull(prep_public_ip($ip), $ip . ' se nestahuje');
        }
        $this->assertSame('8.8.8.8', prep_public_ip('8.8.8.8'));
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/priprava_lib.php');
        $this->assertStringContainsString('CURLOPT_RESOLVE => [$host', $src, 'připojení na ověřenou adresu (proti podvržení DNS)');
        $this->assertStringContainsString('CURLOPT_FOLLOWLOCATION => false', $src, 'přesměrování se ověřuje znovu');
    }

    public function testLinksResolveAndCategories(): void
    {
        $this->assertSame('https://svj.cz/docs/a.pdf', prep_resolve('https://svj.cz/o-nas/index.html', '../docs/a.pdf'));
        $this->assertSame('https://svj.cz/x/b.pdf', prep_resolve('https://svj.cz/x/', 'b.pdf#strana2'));
        $this->assertSame('https://cdn.cz/c.pdf', prep_resolve('https://svj.cz/', '//cdn.cz/c.pdf'));
        $this->assertSame('', prep_resolve('https://svj.cz/', 'mailto:vybor@svj.cz'));
        $links = prep_links('<p><a href="/stanovy.pdf">Stanovy &amp; pravidla</a> <a href=\'dokumenty\'>Dokumenty</a></p>', 'https://www.svj.cz/');
        $this->assertSame([['https://www.svj.cz/stanovy.pdf', 'Stanovy & pravidla'], ['https://www.svj.cz/dokumenty', 'Dokumenty']], $links);
        $this->assertTrue(prep_same_site('https://www.svj.cz/a', 'https://svj.cz'));
        $this->assertFalse(prep_same_site('https://jiny.cz/a', 'https://svj.cz'));
        $this->assertSame('zakladni', prep_guess_category('Stanovy společenství 2020'));
        $this->assertSame('zapisy', prep_guess_category('Zápis ze shromáždění'));
        $this->assertSame('uzaverky', prep_guess_category('Účetní závěrka 2025'));
        $this->assertSame('oznameni', prep_guess_category('Něco jiného'));
    }

    public function testRequestCreatesHiddenPrefilledSite(): void
    {
        $slug = $this->request();
        $s = tenant_settings($slug);
        $this->assertStringEndsWith('|jana@example.org', (string) $s['verify_pending'], 'web je skrytý, dokud ho výbor nepřevezme');
        $this->assertSame('12345678', $s['ico']);
        $pdo = tenant_pdo($slug);
        $admin = $pdo->query("SELECT * FROM users WHERE role = 'admin'")->fetch();
        $this->assertSame(NO_PASSWORD, $admin['password_hash'], 'heslo si výbor nastaví z odkazu');
        $this->assertSame('predseda', $admin['position'], 'zakladatel dostane funkci z rejstříku');
        $this->assertSame(['Jana Zkušební', 'Petr Pokusný'], $pdo->query("SELECT name FROM contacts WHERE grp = 'vybor' ORDER BY sort")->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertContains('155', $pdo->query("SELECT phone FROM contacts WHERE grp = 'havarie'")->fetchAll(\PDO::FETCH_COLUMN));
        prep_auto($slug, [['name' => 'X', 'function' => 'y', 'position' => '', 'body' => '']]);
        $this->assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM contacts WHERE grp = 'vybor'")->fetchColumn(), 'opakování nic nezdvojí');
        $p = pq('SELECT * FROM site_preps WHERE slug = ?', [$slug])->fetch();
        $this->assertSame(prep_workdays_add($p['requested_at'], 1), $p['due_on']);
        $this->assertSame(prep_workdays_add($p['requested_at'], 2), $p['auto_on']);
        $this->assertSame('', $p['crawl_status'], 'bez starého webu se nic nestahuje');
        $item = array_values(array_filter(prep_pending(), fn($x) => $x['slug'] === $slug))[0];
        $this->assertSame(2, $item['c_vybor']);
        $this->assertSame(0, $item['c_units']);
        $this->assertGreaterThanOrEqual(1, prep_pending_count());
    }

    public function testCrawlDownloadsDocumentsFromOldSiteOnly(): void
    {
        $slug = $this->request('https://www.svj-stary.cz');
        $p = pq('SELECT * FROM site_preps WHERE slug = ?', [$slug])->fetch();
        $this->assertSame(prep_workdays_add($p['requested_at'], 3), $p['due_on'], 's převodem delší lhůta');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $fetched = [];
        $GLOBALS['PREP_FETCH'] = function (string $url) use ($pdf, &$fetched) {
            $fetched[] = $url;
            return match ($url) {
                'https://www.svj-stary.cz' => ['url' => $url, 'type' => 'text/html', 'body' => '<a href="/dokumenty">Dokumenty</a> <a href="https://jiny-web.cz/">Partner</a> <a href="/stanovy.pdf">Stanovy SVJ</a>'],
                'https://www.svj-stary.cz/dokumenty' => ['url' => $url, 'type' => 'text/html; charset=utf-8', 'body' => '<a href="zapis-2025.pdf">Zápis 2025</a> <a href="podvrh.pdf">Podvrh</a> <a href="/stanovy.pdf">Stanovy znovu</a>'],
                'https://www.svj-stary.cz/stanovy.pdf', 'https://www.svj-stary.cz/zapis-2025.pdf' => ['url' => $url, 'type' => 'application/pdf', 'body' => $pdf],
                'https://www.svj-stary.cz/podvrh.pdf' => ['url' => $url, 'type' => 'text/html', 'body' => '<html><body>Chyba 404</body></html>'],
                default => null,
            };
        };
        $this->assertSame('hotovo', prep_crawl($slug, 30));
        $this->assertNotContains('https://jiny-web.cz/', $fetched, 'cizí web se neprochází');
        $this->assertSame(1, count(array_keys($fetched, 'https://www.svj-stary.cz/stanovy.pdf')), 'stejný soubor jen jednou');
        $docs = prep_imported($slug);
        $this->assertSame(['Stanovy SVJ', 'Zápis 2025'], array_column($docs, 'title'), 'soubor, jehož obsah neodpovídá příponě, se neuloží');
        $this->assertSame(['residents', 'residents'], array_column($docs, 'visibility'), 'jen pro přihlášené, dokud je výbor nezkontroluje');
        $this->assertSame(['zakladni', 'zapisy'], array_column($docs, 'category'));
        $this->assertSame(1, prep_checklist($slug)['c_stanovy']);
        $this->assertSame('', prep_crawl($slug, 30), 'hotové stahování se neopakuje');
    }

    public function testCrawlStopsWhenOldSiteUnreachable(): void
    {
        $slug = $this->request('https://nedostupny.cz');
        $GLOBALS['PREP_FETCH'] = fn() => null;
        $this->assertSame('chyba', prep_crawl($slug, 30));
        $this->assertSame('chyba', pq('SELECT crawl_status FROM site_preps WHERE slug = ?', [$slug])->fetchColumn());
    }

    public function testSendInviteAndAutoSendAfterDeadline(): void
    {
        $slug = $this->request();
        $this->assertNotNull(prep_entry_link($slug, 'provozovatel@example.org'), 'vstup pro přípravu');
        $this->assertTrue(prep_send($slug, 'provozovatel@example.org'));
        $mail = array_values(array_filter($this->mails(), fn($m) => $m['to'] === 'jana@example.org' && str_contains(mb_decode_mimeheader($m['subject']), 'je připravený')));
        $this->assertCount(1, $mail);
        $body = quoted_printable_decode($mail[0]['body']);
        $this->assertMatchesRegularExpression('~/pozvanka/[a-f0-9]{64}~', $body);
        $this->assertStringContainsString('výbor podle veřejného rejstříku', $body);
        $this->assertNotSame('', (string) tenant_pdo($slug)->query("SELECT invite_hash FROM users WHERE role = 'admin'")->fetchColumn());
        $this->assertFalse(prep_open($slug), 'po odeslání se vstup pro přípravu uzavře');
        $this->assertNull(prep_entry_link($slug, 'provozovatel@example.org'));
        $this->assertFalse(prep_send($slug, 'provozovatel@example.org'), 'podruhé nic');

        $late = $this->request();
        pq('UPDATE site_preps SET auto_on = ? WHERE slug = ?', [date('Y-m-d', strtotime('-1 day')), $late]);
        $this->assertStringContainsString('odkaz odeslán automaticky 1', prep_cron());
        $this->assertSame('automaticky', pq('SELECT sent_by FROM site_preps WHERE slug = ?', [$late])->fetchColumn());
    }

    public function testOperatorEntryPassesHiddenSite(): void
    {
        // Chyba z ověření v prohlížeči: skrytý web (čeká na ověření) zastavil i vstup provozovatele.
        $this->assertTrue(verify_pending_path_ok('/priprava-vstup/' . str_repeat('a', 64)));
        $this->assertFalse(verify_pending_path_ok('/kontakty'));
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString("\$prep = post('mode') === 'priprava' && (\$signup['ico'] ?? '') !== '';", $site, 'bez IČO jen vlastní založení');
        $this->assertStringContainsString('prep_request($signup', $site);
        $this->assertStringContainsString("strcasecmp(\$vp[1], (string) \$inv['email']) === 0", (string) file_get_contents($root . '/app/routes_public.php'), 'pozvánka zakladatele zveřejní web');
        $this->assertStringContainsString("!empty(\$_SESSION['prep']) && (!function_exists('prep_open') || !prep_open(TENANT))", (string) file_get_contents($root . '/app/lib.php'), 'vstup přípravy končí odesláním odkazu');
        $this->assertStringContainsString("prep_open(TENANT)", (string) file_get_contents($root . '/app/routes_billing.php'));
    }

    public function testSignupViewOffersBothPaths(): void
    {
        $vars = ['step' => 2, 'edition' => '', 'errors' => [], 'officers' => [], 'steps' => ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'],
            's' => ['name' => 'SVJ Test', 'slug' => 'test-x', 'address' => '', 'look' => 'les', 'style' => 'klasik', 'person' => '', 'email' => '', 'ico' => '12345678', 'phone' => '', 'old_web' => '', 'mode' => 'priprava']];
        $render = function (array $vars): string {
            extract($vars);
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/signup.php';
            return (string) ob_get_clean();
        };
        $html = $render($vars);
        $this->assertStringContainsString('name="mode" value="priprava"', $html);
        $this->assertStringNotContainsString('name="old_web"', $html, 'převod starého webu za Vás je od 12/2026 jen v zaplacených edicích');
        $this->assertStringContainsString('převedete sami s AI asistentem', $html);
        $this->assertLessThan(strpos($html, 'value="priprava"'), strpos($html, 'value="sam"'), 'od 12/2026 je první „Založit web hned“ (i pro Enter)');
        $vars['s']['ico'] = '';
        $html = $render($vars);
        $this->assertStringNotContainsString('value="priprava"', $html, 'bez IČO se příprava nenabízí');
        $this->assertStringContainsString('name="password" minlength="10" required autocomplete="new-password"', $html);
        $done = (function () {
            $done = ['name' => 'SVJ Test', 'site' => 'https://test.example', 'email' => 'a@example.org', 'due' => '2026-12-14', 'old_web' => 'https://stary.cz'];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/signup_prep.php';
            return (string) ob_get_clean();
        })();
        $this->assertStringContainsString('Nejpozději <strong>14. 12. 2026</strong>', $done);
        $this->assertStringContainsString('https://stary.cz', $done);
    }
}
