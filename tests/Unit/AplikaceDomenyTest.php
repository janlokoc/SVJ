<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Ověření domén pro aplikace: /.well-known/assetlinks.json (Android) a /.well-known/apple-app-site-association (iPhone). */
final class AplikaceDomenyTest extends TestCase
{
    private const ID = 'ABCDE12345.cz.spolecnyweb.app';
    private const AASA = '/.well-known/apple-app-site-association';
    private const LINKS = '/.well-known/assetlinks.json';
    private array $snap = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['twa_package', 'twa_sha256', 'ios_app_id'] as $k) {
            $this->snap[$k] = pset($k);
            pset_save($k, '');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->snap as $k => $v) {
            pset_save($k, $v);
        }
        parent::tearDown();
    }

    /** Co by s cestou udělal iPhone: první shoda vyhrává, * = nula a více znaků, ? = jeden znak (dokumentace Applu). */
    private function opensApp(string $path): bool
    {
        foreach (aasa_content()['applinks']['details'][0]['components'] as $c) {
            $re = strtr(preg_quote($c['/'], '#'), ['\*' => '.*', '\?' => '.']);
            if (preg_match('#^' . $re . '$#', $path)) {
                return empty($c['exclude']);
            }
        }
        return false;
    }

    public function testAppIdFormat(): void
    {
        foreach ([self::ID, 'A1B2C3D4E5.com.example.my-app'] as $ok) {
            $this->assertTrue(aasa_app_id_valid($ok), $ok);
        }
        foreach (['', 'cz.spolecnyweb.app', 'ABCDE1234.cz.spolecnyweb.app', 'ABCDE123456.cz.spolecnyweb.app', 'abcde12345.cz.spolecnyweb.app', 'ABCDE12345', 'ABCDE12345.app',
            'ABCDE12345.cz..app', 'ABCDE12345.cz.app.', self::ID . "\n", 'ABCDE12345.cz.spole_web', 'ABCDE12345.*', 'ABCDE12345.cz.' . str_repeat('a', 150)] as $bad) {
            $this->assertFalse(aasa_app_id_valid($bad), $bad);
        }
    }

    public function testMissingUntilConfigured(): void
    {
        foreach ([self::AASA, self::LINKS] as $path) {
            [$status, $headers, $body] = app_association_response('GET', $path);
            $this->assertSame(404, $status);
            $this->assertStringNotContainsString('{', $body);
            $this->assertContains('Cache-Control: public, max-age=300', $headers);
        }
        pset_save('ios_app_id', 'neplatne');
        $this->assertSame(404, app_association_response('GET', self::AASA)[0]);
        $this->assertNull(app_association_response('POST', self::AASA), 'jen čtení');
        $this->assertNull(app_association_response('GET', '/.well-known/security.txt'));
    }

    public function testAppleFileShape(): void
    {
        pset_save('ios_app_id', self::ID);
        [$status, $headers, $body] = app_association_response('GET', self::AASA);
        $this->assertSame(200, $status);
        $this->assertContains('Content-Type: application/json', $headers);
        $this->assertContains('Cache-Control: public, max-age=3600', $headers);
        $j = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(['applinks', 'webcredentials'], array_keys($j));
        $this->assertSame([self::ID], $j['webcredentials']['apps']);
        $this->assertCount(1, $j['applinks']['details']);
        $this->assertSame([self::ID], $j['applinks']['details'][0]['appIDs']);
        $components = $j['applinks']['details'][0]['components'];
        $this->assertSame(['/' => '/*'], array_pop($components), 'povolení všeho ostatního je poslední');
        foreach ($components as $c) {
            $this->assertTrue($c['exclude']);
            $this->assertStringStartsWith('/', $c['/']);
        }
    }

    public function testWhichLinksOpenTheApp(): void
    {
        pset_save('ios_app_id', self::ID);
        $t = str_repeat('a', 64);
        foreach (['/', '/prihlaseni', '/prihlaseni/overeni', '/pozvanka/' . $t, '/vitejte/' . $t, '/overit-email/' . $t, '/obnova-hesla/' . $t, '/aktuality/12', '/hlasovani/3',
            '/zavady/5', '/dokumenty', '/kalendar', '/kalendar-spravy', '/muj-ucet', '/admin', '/admin/predplatne', '/admin/banka', '/aplikace'] as $p) {
            $this->assertTrue($this->opensApp($p), $p);
        }
        foreach (['/sso/callback/google', '/prihlaseni/sso/google', '/prihlaseni/sso/vstup/' . $t, '/prihlaseni/predani/' . $t, '/assets/app.js', self::AASA, '/sprava', '/sprava/svj/dum',
            '/partner', '/partner/kalendar', '/podpora-vstup/' . $t, '/spravce-vstup/' . $t, '/bankid/navrat', '/oauth/authorize', '/api/v1/units', '/kalendar/' . $t . '.ics', '/kalendar-spravy/' . $t . '.ics', '/terminy/7.ics', '/admin/banka/api-navrat', '/kompas', '/cenik'] as $p) {
            $this->assertFalse($this->opensApp($p), $p);
        }
    }

    /** Výjimka pro stránky služby nesmí zakrýt stránku domu: soubor hlavní domény platí i pro všechny poddomény. */
    public function testExclusionsDoNotHideHousePages(): void
    {
        pset_save('ios_app_id', self::ID);
        $root = dirname(__DIR__, 2);
        $seen = 0;
        foreach ([...glob($root . '/app/routes_*.php'), ...glob($root . '/app/ext/routes_*.php'), $root . '/index.php'] as $f) {
            preg_match_all("#\\\$route\('GET', '(/[a-z-]+)#", (string) file_get_contents($f), $m);
            foreach (array_diff($m[1], ['/sso', '/podpora-vstup', '/priprava-vstup', '/spravce-vstup', '/bankid', '/oauth', '/api', '/mcp']) as $p) {
                $this->assertTrue($this->opensApp($p), basename($f) . ': ' . $p);
                $seen++;
            }
        }
        $this->assertGreaterThan(50, $seen);
    }

    public function testAndroidFileStaysAndroidOnly(): void
    {
        pset_save('ios_app_id', self::ID);
        $this->assertSame(404, app_association_response('GET', self::LINKS)[0]);
        pset_save('twa_package', 'cz.spolecnyweb.app');
        pset_save('twa_sha256', str_repeat('ab', 32));
        [$status, , $body] = app_association_response('HEAD', self::LINKS);
        $this->assertSame(200, $status);
        $j = json_decode($body, true);
        $this->assertSame([['delegate_permission/common.handle_all_urls']], array_column($j, 'relation'));
        $this->assertSame('android_app', $j[0]['target']['namespace']);
        $this->assertStringNotContainsString('ABCDE12345', $body);
    }

    /** Pořadí v index.php: po určení domu (pozastavený web skončí dřív), ale před relací a všemi branami. */
    public function testSentBeforeSessionAndGates(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $at = strpos($src, 'app_association_send(');
        $this->assertNotFalse($at);
        $this->assertLessThan($at, strpos($src, "!\$tenantRow['active']"));
        foreach (['session_boot();', "redirect('/instalace')", "['must_change_password']", 'verify_pending_path_ok($PATH)', 'platform.php'] as $later) {
            $this->assertGreaterThan($at, strpos($src, $later), $later);
        }
    }

    public function testConsoleSavesAndChecks(): void
    {
        $bad = console_settings_save(['part' => 'aplikace-ios', 'ios_app_id' => 'cz.spolecnyweb.app'], 'aplikace-ios');
        $this->assertCount(1, $bad['errors']);
        $this->assertStringContainsString('Team ID', $bad['errors'][0]);
        $this->assertSame('', pset('ios_app_id'));
        $ok = console_settings_save(['part' => 'aplikace-ios', 'ios_app_id' => ' ' . self::ID . ' '], 'aplikace-ios');
        $this->assertSame([[], ['ios_app_id']], [$ok['errors'], $ok['changed']]);
        $this->assertSame(self::ID, pset('ios_app_id'));
        $this->assertSame(['ios_app_id'], console_settings_save(['part' => 'aplikace-ios', 'ios_app_id' => ''], 'aplikace-ios')['changed'], 'jde i vypnout');
    }
}
