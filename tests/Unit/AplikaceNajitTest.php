<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nalezení domu pro aplikaci v telefonu (POST /aplikace/najit) a stránka /aplikace (app/ext/aplikace_lib.php). */
final class AplikaceNajitTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server = [];
    /** @var string[] */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        $_SERVER['HTTP_HOST'] = 'test.invalid';
        $_SERVER['HTTPS'] = 'on';
        pq("DELETE FROM attempts WHERE ip LIKE 'najit:%'");
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        foreach ($this->created as $slug) {
            tenant_delete_storage($slug);
            pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        }
        pq("DELETE FROM attempts WHERE ip LIKE 'najit:%'");
        pq("DELETE FROM platform_settings WHERE key IN ('app_play_url', 'app_store_url')");
        pset('__reset');
        parent::tearDown();
    }

    private function house(string $slug, array $extra = []): void
    {
        $this->created[] = $slug;
        tenant_create($extra + ['slug' => $slug, 'name' => 'SVJ Zkušební ' . $slug, 'title' => 'Zkušební', 'address' => 'Zkušební 1, Brno']);
    }

    // ---------- Hledání ----------

    public function testExactAddressSlugAndPosterLinkFindTheHouse(): void
    {
        foreach (['dum', ' DUM ', 'dum.test.invalid', 'https://dum.test.invalid', 'http://dum.test.invalid/', 'HTTPS://Dum.Test.Invalid/prihlaseni?x=1#y',
            'dum.test.invalid/pripojit/abcdefghijklmnopqrstuvwx', 'https://dum.test.invalid/pripojit/abcdefghijklmnopqrstuvwx', 'https://dum.test.invalid:443/'] as $q) {
            $this->assertSame([200, ['name' => 'SVJ Zahradní 12', 'url' => 'https://dum.test.invalid/']], app_find_reply($q), $q);
        }
    }

    public function testCustomDomainIsFoundAndReturnedAsCanonical(): void
    {
        $this->house('najdomena', ['custom_domain' => 'svj-zkouska.example']);
        foreach (['svj-zkouska.example', 'https://www.svj-zkouska.example/aktuality', 'najdomena', 'najdomena.test.invalid'] as $q) {
            $this->assertSame('https://svj-zkouska.example/', app_find_reply($q)[1]['url'] ?? null, $q);
        }
    }

    /** Staging a zkoušení přes další adresu serveru: weby jsou ve složkách hlavní domény. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testHouseInFolderOfMainDomain(): void
    {
        self::writeConfig(['platform' => ['aliases' => ['zkusebni.invalid']]]);
        $_SERVER['HTTP_HOST'] = 'zkusebni.invalid';
        foreach (['dum', 'zkusebni.invalid/dum', 'https://zkusebni.invalid/dum/', 'https://zkusebni.invalid/dum/pripojit/abcdefghijklmnopqrstuvwx'] as $q) {
            $this->assertSame('https://zkusebni.invalid/dum/', app_find_reply($q)[1]['url'] ?? null, $q);
        }
        foreach (['https://zkusebni.invalid/', 'https://zkusebni.invalid/cenik', 'https://zkusebni.invalid/dumy/', 'https://zkusebni.invalid/%64um/'] as $q) {
            $this->assertNull(app_find_tenant($q), $q);
        }
    }

    /** Nic než přesná shoda: evidence domů se nedá vypisovat ani hledat podle údajů o domu. */
    public function testNothingButExactMatch(): void
    {
        $ico = (string) (tenant_settings('dum')['ico'] ?? '');
        $this->assertNotSame('', $ico, 'ukázkový dům má IČO');
        foreach (['', ' ', 'du', 'dumm', 'du%', 'd_m', '%', '*', 'SVJ Zahradní 12', 'Zahradní 12, Brno', 'Zahradni', $ico, 'test.invalid', 'https://test.invalid/', 'https://test.invalid/dum/', 'www.dum.test.invalid',
            'dum.test.invalid.example', 'https://dum.test.invalid@utok.example/', 'https://utok.example/dum.test.invalid', 'https://dum.test.invalid\\@utok.example', 'https://utok.example\\dum.test.invalid',
            'javascript:alert(1)', 'ftp://dum.test.invalid/', '//dum.test.invalid', 'https://', 'https:///dum', 'http://127.0.0.1/', "dum\n", "dum\0x", str_repeat('a', 600)] as $q) {
            $r = app_find_reply($q);
            if ($q === "dum\n") {   // okolní mezery a konec řádku ze čtečky QR nevadí
                $this->assertSame(200, $r[0]);
                continue;
            }
            $this->assertSame([404, ['error' => APP_FIND_NOT_FOUND]], $r, json_encode($q));
            pq("DELETE FROM attempts WHERE ip LIKE 'najit:%'");
        }
        $this->assertNull(app_find_tenant('https://dum.test.invalid/' . str_repeat('a', APP_FIND_MAX)), 'omezená délka');
    }

    public function testHiddenHousesLookLikeMissingOnes(): void
    {
        $this->house('najneaktivni', ['active' => 0]);
        $this->house('najneovereny');
        signup_verify_token('najneovereny', 'zakladatel@example.cz');
        $this->house('najpartner', ['demo' => 2]);
        $missing = app_find_reply('najneexistuje');
        $this->assertSame(404, $missing[0]);
        foreach (['najneaktivni', 'najneovereny', 'najpartner'] as $slug) {
            $this->assertSame($missing, app_find_reply($slug), $slug);
            $this->assertSame($missing, app_find_reply('https://' . $slug . '.test.invalid/'), $slug);
        }
        tenant_pdo('najneovereny')->exec("DELETE FROM settings WHERE `key` = 'verify_pending'");
        $this->assertSame(200, app_find_reply('najneovereny')[0], 'po potvrzení e-mailu se web najde');
        $this->house('najukazka', ['demo' => 1]);
        $this->assertSame(200, app_find_reply('najukazka')[0], 'veřejná ukázka se najde');
    }

    public function testAnswerHasOnlyNameAndUrlAndTokenIsNotStored(): void
    {
        $token = 'TajnyTokenPozvanky1234567890';
        $r = app_find_reply('https://dum.test.invalid/pripojit/' . $token);
        $this->assertSame(['name', 'url'], array_keys($r[1]));
        $this->assertStringNotContainsString($token, (string) json_encode($r));
        $this->assertStringNotContainsString($token, (string) json_encode(pq('SELECT * FROM attempts')->fetchAll()));
    }

    public function testNameIsTheOneSetByCommittee(): void
    {
        $this->house('najnazev');
        tenant_set('najnazev', 'site_name', 'SVJ Přejmenované');
        $this->assertSame('SVJ Přejmenované', app_find_reply('najnazev')[1]['name']);
    }

    public function testRateLimitPerAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        for ($i = 0; $i < APP_FIND_PER_IP + 5; $i++) {
            $this->assertSame(200, app_find_reply('dum')[0], 'sousedé na jedné Wi-Fi: úspěšné dotazy se nepočítají');
        }
        for ($i = 0; $i < APP_FIND_PER_IP; $i++) {
            $this->assertSame(404, app_find_reply('najneexistuje')[0]);
        }
        $this->assertSame([429, ['error' => APP_FIND_LIMIT]], app_find_reply('dum'), 'po vyčerpání nenajde ani existující dům');
        $_SERVER['REMOTE_ADDR'] = '192.0.2.11';
        $this->assertSame(200, app_find_reply('dum')[0], 'jiná adresa má vlastní počet');
        pq("UPDATE attempts SET at = ? WHERE ip = 'najit:192.0.2.10'", [time() - 901]);
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        $this->assertSame(200, app_find_reply('dum')[0], 'po 15 minutách znovu');
    }

    /** Bez relace a formulářového tokenu smí jen tato jediná adresa webu služby; ostatní POST se kontrolují dál. */
    public function testOnlyTheFindPathSkipsSessionAndCsrf(): void
    {
        $this->assertTrue(app_find_request(true, 'POST', '/aplikace/najit'));
        foreach ([[false, 'POST', '/aplikace/najit'], [true, 'GET', '/aplikace/najit'], [true, 'PUT', '/aplikace/najit'], [true, 'POST', '/aplikace'], [true, 'POST', '/aplikace/najit/x'], [true, 'POST', '/hlaseni']] as $c) {
            $this->assertFalse(app_find_request(...$c), json_encode($c));
        }
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertSame(2, substr_count($index, 'app_find_request('));
        $this->assertSame(1, substr_count($index, 'app_find_send()'));
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/aplikace_lib.php');
        $this->assertDoesNotMatchRegularExpression('~\$_SESSION|setcookie|curl_|file_get_contents|error_log\([^;]*\$q~', $lib, 'jen čte, nic nestahuje a dotaz nezapisuje');
    }

    // ---------- Stránka /aplikace ----------

    public function testAddressIsReserved(): void
    {
        $this->assertContains('aplikace', PLATFORM_PATHS);
        $this->assertNotNull(slug_problem('aplikace'));
    }

    public function testStoreLinksAcceptOnlyStoreAddresses(): void
    {
        $this->assertSame([], app_store_links(), 'výchozí stav: bez odkazů');
        $play = 'https://play.google.com/store/apps/details?id=cz.spolecnyweb.app&hl=cs';
        $apple = 'https://apps.apple.com/cz/app/spolecny-web/id1234567890';
        $this->assertTrue(app_store_url_valid('app_play_url', $play));
        $this->assertTrue(app_store_url_valid('app_store_url', $apple));
        foreach (['http://play.google.com/store/apps/details?id=a', 'https://play.google.com.utok.example/store/apps/', 'https://play.google.com@utok.example/', 'https://play.google.com/store/apps/', $apple,
            $play . '"><script>', $play . "\n", 'javascript:alert(1)'] as $bad) {
            $this->assertFalse(app_store_url_valid('app_play_url', $bad), $bad);
        }
        $this->assertFalse(app_store_url_valid('app_store_url', $play));
        $this->assertFalse(app_store_url_valid('jine', $play));

        $r = console_settings_save(['app_play_url' => 'https://example.com/app', 'app_store_url' => ''], 'aplikace');
        $this->assertCount(1, $r['errors']);
        $this->assertStringContainsString('Google Play', $r['errors'][0]);
        $this->assertSame('', pset('app_play_url'));
        $r = console_settings_save(['app_play_url' => ' ' . $play . ' ', 'app_store_url' => ''], 'aplikace');
        $this->assertSame([], $r['errors']);
        $this->assertSame(['app_play_url' => $play], app_store_links());
        pset_save('app_store_url', 'https://utok.example/');
        $this->assertSame(['app_play_url' => $play], app_store_links(), 'neplatná uložená hodnota se nikdy neukáže');
    }

    public function testPageIsLinkedOnlyWithStoreLink(): void
    {
        $loc = '<loc>' . platform_url('/aplikace') . '</loc>';
        $this->assertStringNotContainsString($loc, platform_sitemap_xml());
        $this->assertStringNotContainsString('href="/aplikace"', $this->layout());
        pset_save('app_store_url', 'https://apps.apple.com/cz/app/id1234567890');
        $this->assertStringContainsString($loc, platform_sitemap_xml());
        $this->assertStringContainsString('href="' . url('/aplikace') . '"', $this->layout());
    }

    public function testPageShowsOnlyAvailableStores(): void
    {
        $play = 'https://play.google.com/store/apps/details?id=cz.spolecnyweb.app';
        $apple = 'https://apps.apple.com/cz/app/id1234567890';
        $h = $this->view(['app_play_url' => $play]);
        $this->assertStringContainsString('href="' . e($play) . '"', $h);
        $this->assertStringNotContainsString('apps.apple.com', $h);
        $this->assertStringContainsString('Aplikace pro iPhone zatím v obchodě není', $h);
        $h = $this->view(['app_store_url' => $apple]);
        $this->assertStringNotContainsString('play.google.com', $h);
        $this->assertStringContainsString('Aplikace pro Android zatím v obchodě není', $h);
        $h = $this->view(['app_play_url' => $play, 'app_store_url' => $apple]);
        $this->assertStringContainsString('pro Android a iPhone', $h);
        $this->assertStringNotContainsString('zatím v obchodě není', $h);
        $this->assertStringNotContainsString('Kč', $h, 'ceny se na stránce neuvádějí');
    }

    private function view(array $links): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/aplikace.php';
        return (string) ob_get_clean();
    }

    private function layout(): string
    {
        $content = $title = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/site_layout.php';
        return (string) ob_get_clean();
    }
}
