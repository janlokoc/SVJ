<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

/**
 * Upozornění do aplikace pro iPhone (app/ext/apns_lib.php). Síť se nevolá – odpovědi Applu dává $GLOBALS['APNS_FAKE'].
 * Nastavení (storage/config.php) se čte jednou za požadavek, proto samostatné procesy.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApnsTest extends TestCase
{
    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 SpolecnyWebApp/1.0 (ios)';
    /** @var list<array{url: string, headers: array<string, string>, body: array, raw: string}> */
    private array $sent = [];
    private string $log = '';
    private static string $pub = '';

    private static function t(string $c): string
    {
        return str_repeat($c, 32);
    }
    /** Zapne APNs s čerstvým klíčem a připraví odpovědi: [stav, důvod] podle prvních dvou znaků tokenu; jinak 200. */
    private function apns(array $replies = [], array $extra = []): void
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($k, $pem);
        self::$pub = openssl_pkey_get_details($k)['key'];
        self::writeConfig(['apns' => $extra + ['key_id' => 'KEYKEY1234', 'team_id' => 'TEAMTEAM12', 'key' => $pem]]);
        $this->fake($replies);
    }
    private function fake(array $replies = []): void
    {
        $GLOBALS['APNS_FAKE'] = function (string $url, array $headers, string $body) use ($replies): array {
            $h = [];
            foreach ($headers as $line) {
                [$n, $v] = explode(': ', $line, 2);
                $h[$n] = $v;
            }
            $this->sent[] = ['url' => $url, 'headers' => $h, 'body' => json_decode($body, true), 'raw' => $body];
            [$code, $reason] = $replies[substr(basename($url), 0, 2)] ?? [200, ''];
            return $code === 0 ? [0, '', $reason] : [$code, $reason !== '' ? json_encode(['reason' => $reason]) : '', ''];
        };
    }
    private function captureLog(): void
    {
        $this->log = ROOT_STORAGE . '/apns-test.log';
        ini_set('error_log', $this->log);
    }
    private function logged(): string
    {
        return is_file($this->log) ? (string) file_get_contents($this->log) : '';
    }
    private static function residents(): array
    {
        return array_map('intval', array_column(all("SELECT id FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 2"), 'id'));
    }
    private static function row(string $token): ?array
    {
        return one('SELECT * FROM apns_devices WHERE token = ?', [$token]) ?: null;
    }

    public function testNothingHappensWithoutConfigOrTable(): void
    {
        $this->fake();
        [$a] = self::residents();
        $this->assertNull(apns_config());
        $this->assertSame([], apns_devices($a), 'tabulka ještě není');
        $this->assertSame([], apns_user_ids());
        apns_unregister($a);
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        apns_register($a, self::t('aa'), 'iPhone');
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        $this->assertSame([], $this->sent);
        $this->assertSame(PRIVACY_DEFAULT, apns_privacy_house(PRIVACY_DEFAULT), 'bez APNs se zásady nemění');
        $this->assertSame(PLATFORM_DPA, apns_privacy_dpa(PLATFORM_DPA));
    }

    public function testTokenFormat(): void
    {
        $this->assertSame(self::t('ab'), apns_token(' ' . strtoupper(self::t('ab')) . ' '));
        $this->assertNotSame('', apns_token(str_repeat('ab', 80)), 'délku tokenu Apple nezaručuje');
        foreach (['', 'abc', str_repeat('a', 63), str_repeat('zz', 32), str_repeat('ab', 101), self::t('ab') . "/../x"] as $bad) {
            $this->assertSame('', apns_token($bad), $bad);
        }
    }

    public function testDeviceBelongsToLastAccountAndCountIsLimited(): void
    {
        [$a, $b] = self::residents();
        $_SESSION['uid'] = $a;
        apns_register($a, self::t('aa'), "Můj\n\0iPhone  15");
        $this->assertSame('Můj iPhone 15', self::row(self::t('aa'))['device']);
        apns_register($b, self::t('aa'), '');
        $this->assertSame([], apns_devices($a), 'telefon patří jen poslednímu účtu');
        $this->assertSame('iPhone', self::row(self::t('aa'))['device']);
        $this->assertContains($b, push_all_user_ids(), 'nová aktualita dojde i tomu, kdo má jen aplikaci');

        for ($i = 0; $i < APNS_MAX_DEVICES + 3; $i++) {
            apns_register($a, self::t(sprintf('%02x', $i)), 'iPhone');
            q('UPDATE apns_devices SET seen_at = ? WHERE token = ?', [sprintf('2026-01-01 00:00:%02d', $i), self::t(sprintf('%02x', $i))]);
        }
        $this->assertCount(APNS_MAX_DEVICES, apns_devices($a));
        $this->assertNull(self::row(self::t('00')), 'nejstarší ustoupí');
        $this->assertNotNull(self::row(self::t('0c')));

        $GLOBALS['DEMO'] = true;
        apns_register($a, self::t('dd'), 'iPhone');
        unset($GLOBALS['DEMO']);
        $this->assertNull(self::row(self::t('dd')), 'ukázkový dům nic neukládá');
    }

    public function testLogoutUnregisterAndAccountDeletion(): void
    {
        [$a, $b] = self::residents();
        $_SESSION['uid'] = $a;
        apns_register($a, self::t('aa'), 'iPhone');
        apns_register($a, self::t('bb'), 'iPad');
        apns_unregister($b, self::t('aa'));
        $this->assertNotNull(self::row(self::t('aa')), 'cizí zařízení odhlásit nejde');
        apns_logout();
        $this->assertNull(self::row(self::t('bb')), 'odhlášení v aplikaci vypne právě toto zařízení');
        $this->assertNotNull(self::row(self::t('aa')));
        $_SESSION = [];
        $GLOBALS['EXPIRED_UID'] = $a;
        $GLOBALS['EXPIRED_APNS'] = self::t('aa');
        apns_logout();
        $this->assertNull(self::row(self::t('aa')), 'klepnutí na Odhlásit po vypršení přihlášení');
        apns_register($a, self::t('aa'), 'iPhone');
        $export = array_column(backup_data()['tables']['apns_devices'], 'token');
        $this->assertSame([self::t('aa')], $export, 'zařízení je v záloze');
        q("INSERT INTO users (name, email, password_hash, role, active) VALUES ('Na zkoušku', 'apns@example.cz', '!', 'resident', 1)");
        $new = (int) db()->lastInsertId();
        apns_register($new, self::t('cc'), 'iPhone');
        q('DELETE FROM users WHERE id = ?', [$new]);
        $this->assertNull(self::row(self::t('cc')), 'zařízení zmizí s účtem');
        apns_unregister($a);
        $this->assertSame([], apns_devices($a));
    }

    /** Dům odebraný v aplikaci: stačí token telefonu, ostatní telefony zůstanou; bez tokenu ani tabulky se nic nestane. */
    public function testForgetNeedsOnlyTheToken(): void
    {
        [$a] = self::residents();
        apns_register($a, self::t('aa'), 'iPhone');
        apns_register($a, self::t('bb'), 'iPad');
        $_SESSION = [];
        apns_forget('');
        apns_forget(self::t('cc'));
        $this->assertCount(2, apns_devices($a));
        apns_forget(self::t('aa'));
        $this->assertNull(self::row(self::t('aa')));
        $this->assertNotNull(self::row(self::t('bb')));
    }

    /** Aplikace ukazuje zprávy z více domů, proto je v každé název domu. */
    public function testPayloadNamesTheHouse(): void
    {
        $alert = json_decode(apns_payload(['title' => 'Odstávka vody', 'body' => 'Zítra', 'url' => 'https://x.invalid/'], 1), true)['aps']['alert'];
        $this->assertSame(['Odstávka vody', site('name'), 'Zítra'], [$alert['title'], $alert['subtitle'], $alert['body']]);
        $alert = json_decode(apns_payload(['title' => site('name'), 'body' => 'Zítra', 'url' => 'https://x.invalid/'], 1), true)['aps']['alert'];
        $this->assertArrayNotHasKey('subtitle', $alert, 'název domu se neopakuje');
    }

    public function testMessageHeadersSignatureAndBadge(): void
    {
        $this->apns();
        [$a, $b] = self::residents();
        $_SERVER['HTTP_USER_AGENT'] = self::UA;
        $_SESSION['uid'] = $a;
        apns_badge_seen(4);   // první stránka v aplikaci, ještě před zapsáním zařízení
        apns_register($a, self::t('aa'), 'iPhone');
        $this->assertSame(2, push_notify([$a], 'Náš dům', 'Teče voda', '/zavady#z5') + push_notify([$a], 'Náš dům', 'Podruhé'));
        [$m, $second] = $this->sent;
        $this->assertSame('https://api.push.apple.com/3/device/' . self::t('aa'), $m['url']);
        $this->assertSame(['aps' => ['alert' => ['title' => 'Náš dům', 'subtitle' => site('name'), 'body' => 'Teče voda'], 'badge' => 5, 'sound' => 'default'], 'url' => absolute_url('/zavady#z5')], $m['body']);
        $this->assertSame(6, $second['body']['aps']['badge'], 'každé upozornění přičte jedničku');
        $h = $m['headers'];
        $this->assertSame(['cz.spolecnyweb.app', 'alert', '10'], [$h['apns-topic'], $h['apns-push-type'], $h['apns-priority']]);
        $this->assertEqualsWithDelta(time() + 86400, (int) $h['apns-expiration'], 5);
        $this->assertSame(1, preg_match('/^bearer ([^.]+)\.([^.]+)\.([^.]+)$/', $h['authorization'], $j));
        $this->assertEquals(['kid' => 'KEYKEY1234', 'alg' => 'ES256', 'typ' => 'JWT'], json_decode(b64url_decode($j[1]), true));
        $claims = json_decode(b64url_decode($j[2]), true);
        $this->assertSame('TEAMTEAM12', $claims['iss']);
        $this->assertEqualsWithDelta(time(), $claims['iat'], 5);
        $raw = b64url_decode($j[3]);
        $this->assertSame(64, strlen($raw));
        $int = fn(string $n) => (ord($n = ltrim($n, "\0")) > 127) ? "\0" . $n : $n;
        [$r, $s] = array_map($int, str_split($raw, 32));
        $der = "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s;
        $this->assertSame(1, openssl_verify($j[1] . '.' . $j[2], "\x30" . chr(strlen($der)) . $der, self::$pub, OPENSSL_ALGO_SHA256));

        apns_badge_seen(0);
        $this->assertSame(0, (int) self::row(self::t('aa'))['badge'], 'otevřený web číslo srovná');
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0)';
        apns_badge_seen(9);
        $this->assertSame(0, (int) self::row(self::t('aa'))['badge'], 'jen v aplikaci');

        q('UPDATE users SET push_notify = 0 WHERE id = ?', [$a]);
        $this->assertSame(0, push_notify([$a, $b], 'Dům', 'x'), 'kdo upozornění vypnul, tomu nechodí');
        $this->assertSame(1, push_notify([$a], 'Dům', 'zkouška', '/', true));
        q('UPDATE users SET push_notify = 1, active = 0 WHERE id = ?', [$a]);
        $this->assertSame(0, push_notify([$a], 'Dům', 'x', '/', true));
    }

    public function testSignatureIsReusedForUnderAnHour(): void
    {
        $this->apns();
        $cfg = apns_config();
        $now = time();
        $first = apns_jwt($cfg, $now);
        $this->assertSame($first, apns_jwt($cfg, $now + APNS_JWT_TTL - 1));
        $this->assertSame(0600, fileperms(ROOT_STORAGE . '/apns-jwt.json') & 0777);
        $this->assertNotSame($first, apns_jwt($cfg, $now + APNS_JWT_TTL));
        $this->assertLessThan(3600, APNS_JWT_TTL);
        $this->assertGreaterThan(1200, APNS_JWT_TTL);
        $this->assertNotSame(apns_jwt($cfg, $now + 9000), apns_jwt(['key_id' => 'JINYKLIC12'] + $cfg, $now + 9000), 'jiný klíč, jiný podpis');
    }

    public function testInvalidDevicesAreRemovedAndTemporaryErrorsOnlyCounted(): void
    {
        $this->apns(['a1' => [410, 'Unregistered'], 'a2' => [400, 'BadDeviceToken'], 'a3' => [503, 'ServiceUnavailable'], 'a4' => [429, 'TooManyRequests'], 'a6' => [410, 'ExpiredToken']], ['env' => 'sandbox', 'topic' => 'cz.example.app']);
        $this->captureLog();
        [$a] = self::residents();
        foreach (['a1', 'a2', 'a3', 'a4', 'a5', 'a6'] as $t) {
            apns_register($a, self::t($t), 'iPhone');
        }
        q('UPDATE apns_devices SET fails = 50');
        $this->assertSame(1, push_notify([$a], 'Dům', 'Text'));
        $this->assertCount(6, $this->sent);
        $this->assertStringStartsWith('https://api.sandbox.push.apple.com/3/device/', $this->sent[0]['url']);
        $this->assertSame('cz.example.app', $this->sent[0]['headers']['apns-topic']);
        $this->assertEqualsCanonicalizing([self::t('a3'), self::t('a4'), self::t('a5')], array_column(apns_devices($a), 'token'));
        $this->assertSame([51, 51, 0], array_map(fn($t) => (int) self::row(self::t($t))['fails'], ['a3', 'a4', 'a5']));
        $this->assertStringContainsString('503 ServiceUnavailable', $this->logged());
        $this->assertStringNotContainsString(self::t('a3'), $this->logged(), 'token se do logu nepíše');
    }

    public function testConfigErrorStopsAndKeepsDevices(): void
    {
        $this->apns(['a1' => [403, 'ExpiredProviderToken'], 'a2' => [403, 'ExpiredProviderToken']]);
        $this->captureLog();
        [$a] = self::residents();
        apns_register($a, self::t('a1'), 'iPhone');
        apns_register($a, self::t('a2'), 'iPhone');
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        $this->assertCount(1, $this->sent);
        $this->assertSame([0, 0], array_map('intval', array_column(apns_devices($a), 'fails')));
        $this->assertStringContainsString('storage/config.php', $this->logged());
        push_notify([$a], 'Dům', 'Text');
        $this->assertCount(1, $this->sent, 'další pokus až za chvíli');
        $this->assertFileDoesNotExist(ROOT_STORAGE . '/apns-jwt.json', 'prošlý podpis se příště vytvoří znovu');
    }

    public function testWrongEnvironmentDoesNotRemoveEveryDevice(): void
    {
        $this->apns(['a1' => [400, 'BadDeviceToken'], 'a2' => [400, 'BadDeviceToken']]);
        $this->captureLog();
        [$a] = self::residents();
        apns_register($a, self::t('a1'), 'iPhone');
        apns_register($a, self::t('a2'), 'iPhone');
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        $this->assertCount(2, apns_devices($a));
        $this->assertStringContainsString('zkontrolujte env', $this->logged());
        q("UPDATE apns_devices SET last_ok = '2026-12-01 10:00:00' WHERE token = ?", [self::t('a1')]);
        push_notify([$a], 'Dům', 'Text');
        $this->assertSame([], apns_devices($a), 'odesílání už fungovalo, tokeny jsou opravdu neplatné');
    }

    public function testUnreachableServiceStopsEarly(): void
    {
        $this->apns(['a1' => [0, 'x'], 'a2' => [0, 'x'], 'a3' => [0, 'x']]);
        $this->captureLog();
        [$a] = self::residents();
        foreach (['a1', 'a2', 'a3'] as $t) {
            apns_register($a, self::t($t), 'iPhone');
        }
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        $this->assertCount(2, $this->sent);
        push_notify([$a], 'Dům', 'Další jednotka');
        $this->assertCount(2, $this->sent, 'stránka nečeká pro každou jednotku znovu');
        $this->assertCount(3, apns_devices($a));
        $this->assertStringContainsString('spojení s Apple se nepodařilo', $this->logged());
    }

    public function testBrokenKeyDoesNotBreakThePage(): void
    {
        self::writeConfig(['apns' => ['key_id' => 'K', 'team_id' => 'T', 'key' => '/neexistuje/AuthKey.p8']]);
        $this->fake();
        $this->captureLog();
        [$a] = self::residents();
        apns_register($a, self::t('aa'), 'iPhone');
        $this->assertSame(0, push_notify([$a], 'Dům', 'Text'));
        $this->assertSame([], $this->sent);
        $this->assertStringContainsString('„key“', $this->logged());
    }

    public function testKeyFromFileAndIncompleteConfig(): void
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export_to_file($k, ROOT_STORAGE . '/AuthKey.p8');
        self::writeConfig(['apns' => ['key_id' => 'K', 'team_id' => '', 'key' => ROOT_STORAGE . '/AuthKey.p8', 'url' => 'https://127.0.0.1:9']]);
        $this->assertNull(apns_config());
        $this->assertCount(3, explode('.', apns_jwt(['key_id' => 'K', 'team_id' => 'T', 'key' => ROOT_STORAGE . '/AuthKey.p8'])));
    }

    public function testTestUrlIsIgnoredOutsideTestRun(): void
    {
        putenv('SVJ_PUSH_TEST');
        $this->apns([], ['url' => 'https://127.0.0.1:9']);
        $this->assertSame('https://api.push.apple.com', apns_config()['url']);
        putenv('SVJ_PUSH_TEST=1');
        $this->assertSame('https://127.0.0.1:9', apns_config()['url']);
        putenv('SVJ_PUSH_TEST');
    }

    public function testPayloadFitsLimit(): void
    {
        $emoji = str_repeat('👩‍👩‍👧‍👦', 100);
        foreach ([['title' => 'T', 'body' => 'Krátký', 'url' => 'https://dum.example/' . str_repeat('x', 5000)], ['title' => 'T', 'body' => str_repeat($emoji, 10), 'url' => 'https://dum.example/'],
            ['title' => 'T', 'body' => "\xff\xfe", 'url' => '/']] as $m) {
            $json = apns_payload($m, 1);
            $this->assertLessThanOrEqual(APNS_MAX_BYTES, strlen($json));
            $this->assertSame('T', json_decode($json, true)['aps']['alert']['title']);
        }
        $this->assertSame('Krátký', json_decode(apns_payload(['title' => 'T', 'body' => 'Krátký', 'url' => str_repeat('x', 5000)], 1), true)['aps']['alert']['body'], 'dlouhý odkaz nezkrátí text');
    }

    public function testPrivacyTextsNameApple(): void
    {
        $this->apns();
        $house = apns_privacy_house(PRIVACY_DEFAULT);
        $this->assertStringContainsString("\n- " . APNS_PRIVACY . "\nÚdaje se nepředávají nikomu dalšímu", $house);
        $this->assertSame($house, apns_privacy_house($house), 'nepřidá se dvakrát');
        $this->assertStringContainsString('nemohou přečíst. ' . APNS_PRIVACY, apns_privacy_dpa(PLATFORM_DPA));
        $this->assertStringEndsWith(APNS_PRIVACY . "\n", apns_privacy_house('Vlastní text domu.'));
        [$a] = self::residents();
        apns_register($a, self::t('aa'), 'iPhone Jany');
        $route = fn() => null;
        require_once dirname(__DIR__, 2) . '/app/routes_gdpr.php';
        $this->assertSame('iPhone Jany', gdpr_export($a)['zařízení s upozorněním do telefonu'][0]['zařízení']);
    }
}
