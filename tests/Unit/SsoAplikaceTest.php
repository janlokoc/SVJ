<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once __DIR__ . '/ModISsoCase.php';

/**
 * Přihlášení přes Google v aplikaci pro iPhone: přihlášení proběhne v systémovém okně (jiná relace), do webu v aplikaci se předá
 * jednorázovým tokenem vázaným na verifier (S256). Testy na zneužití: zachycený token, podstrčené přihlášení, záměna s běžným tokem.
 */
final class SsoAplikaceTest extends ModISsoCase
{
    private const APP_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 SpolecnyWebApp/1.0 (ios)';
    private const SAFARI_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        user(true);
        $_SERVER['HTTP_USER_AGENT'] = self::APP_UA;
    }
    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_REFERER']);
        $_SESSION = [];
        user(true);
        parent::tearDown();
    }

    private static function challenge(string $verifier): string
    {
        return b64url(hash('sha256', $verifier, true));
    }
    /** Projde přihlášení u falešného Googlu v systémovém okně; vrátí token z návratové adresy do aplikace. */
    private function appToken(string $verifier, string $tenant = 'dum'): string
    {
        [$q, $flow] = $this->begin('google', 'site', ['tenant' => $tenant, 'app_challenge' => self::challenge($verifier)]);
        $this->fakeGoogle(fn() => self::googleClaims($flow));
        $r = sso_callback('google', ['state' => $q['state'], 'code' => 'k']);
        $this->assertMatchesRegularExpression('~^spolecnyweb://prihlaseni\?dum=http%3A%2F%2Fdum\.test\.invalid&token=[a-f0-9]{64}\z~', sso_handoff_url($r['flow'], $r['token']));
        return $r['token'];
    }
    private static function handFile(string $token): string
    {
        return ROOT_STORAGE . '/sso/hand-' . hash('sha256', $token) . '.json';
    }

    public function testChallengeFromUrl(): void
    {
        $ok = self::challenge(str_repeat('a', 43));
        $this->assertSame($ok, sso_app_challenge(['aplikace' => 'ios', 'challenge' => $ok]));
        $this->assertNull(sso_app_challenge([]), 'běžné přihlášení v prohlížeči');
        $this->assertNull(sso_app_challenge(['aplikace' => 'ios']), 'bez challenge dosavadní cesta');
        $this->assertNull(sso_app_challenge(['challenge' => $ok]), 'bez aplikace dosavadní cesta');
        foreach (['', 'abc', $ok . 'A', substr($ok, 1), $ok . "\n", $ok . '=', strtr($ok, [$ok[5] => '+']), str_repeat('A', 42) . 'B', [$ok]] as $bad) {
            try {
                sso_app_challenge(['aplikace' => 'ios', 'challenge' => $bad]);
                $this->fail('neplatná challenge prošla: ' . json_encode($bad));
            } catch (\SsoError $e) {
                $this->assertStringContainsString('neplatný požadavek', $e->getMessage());
            }
        }
    }

    /** App Store 4.8: v aplikaci se cizí účet nabídne, jen když je mezi nimi Apple. V prohlížeči se nic nemění. */
    public function testAppOffersGoogleOnlyTogetherWithApple(): void
    {
        $this->assertArrayHasKey('apple', sso_available('site'));
        $this->assertStringContainsString('/prihlaseni/sso/google"', sso_buttons('site'));
        $this->assertStringContainsString('/prihlaseni/sso/apple"', sso_buttons('site'));
        unset($GLOBALS['SSO_CONFIG']['apple']);
        $this->assertArrayNotHasKey('apple', sso_available('site'));
        $this->assertSame('', sso_buttons('site'));
        $_SERVER['HTTP_USER_AGENT'] = self::SAFARI_UA;
        $this->assertStringContainsString('/prihlaseni/sso/google"', sso_buttons('site'));
    }
    /** Apple se v aplikaci začíná stejně jako Google: challenge zůstane na serveru a relace prohlížeče se nepoužije. */
    public function testAppleStartsFromAppToo(): void
    {
        $c = self::challenge(str_repeat('v', 50));
        [$q, $flow] = $this->begin('apple', 'site', ['app_challenge' => $c]);
        $this->assertSame('form_post', $q['response_mode']);
        $this->assertSame($c, $flow['app_challenge']);
        $this->assertArrayNotHasKey('sso_flows', $_SESSION);
    }

    public function testVerifierRules(): void
    {
        // Příklad z RFC 7636, příloha B.
        $this->assertTrue(sso_app_verifier_ok('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'));
        foreach ([str_repeat('a', 42), str_repeat('a', 129), str_repeat('a', 43) . "\n", str_repeat('a', 42) . '/', ''] as $bad) {
            $this->assertFalse(sso_app_verifier_ok($bad, self::challenge($bad)), 'mimo RFC 7636 §4.1');
        }
        $this->assertTrue(sso_app_verifier_ok(str_repeat('a~._-', 25) . 'abc', self::challenge(str_repeat('a~._-', 25) . 'abc')), '128 znaků');
        $this->assertFalse(sso_app_verifier_ok(str_repeat('a', 43), ''));
    }

    public function testStartKeepsChallengeOnServerAndOutOfBrowserSession(): void
    {
        $c = self::challenge(str_repeat('v', 50));
        [$q, $flow] = $this->begin('google', 'site', ['app_challenge' => $c]);
        $this->assertSame($c, $flow['app_challenge']);
        $this->assertStringNotContainsString($c, $q['_url'], 'challenge aplikace se poskytovateli neposílá');
        $this->assertArrayNotHasKey('sso_flows', $_SESSION, 'dosavadní cesta přes relaci tok nedokončí');
        [, $flow] = $this->begin('google');
        $this->assertArrayNotHasKey('app_challenge', $flow, 'běžný tok beze změny');
        foreach ([['partner', []], ['console', []], ['site', ['mode' => 'link', 'uid' => 1]]] as [$ctx, $opts]) {
            try {
                sso_start('google', $ctx, $opts + ['app_challenge' => $c]);
                $this->fail('tok aplikace jen pro přihlášení na web domu: ' . $ctx);
            } catch (\SsoError) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSignInInAppWithoutSharedSession(): void
    {
        $v = str_repeat('Abc-1', 10);
        $token = $this->appToken($v);
        $_SESSION = [];   // web v aplikaci má jinou relaci než systémové okno
        $h = sso_handoff_take($token, 'site', 'dum', $v);
        $this->assertSame('jana.test@example.org', $h['identity']['email']);
        $this->assertSame('', $h['after'], 'kam pokračovat, ví jen relace webu v aplikaci');
        $this->assertNull(sso_handoff_take($token, 'site', 'dum', $v), 'jen jednou');
    }

    public function testInterceptedTokenAloneIsUseless(): void
    {
        $v = str_repeat('x', 43);
        foreach ([null, '', str_repeat('y', 43), self::challenge($v)] as $wrong) {
            $token = $this->appToken($v);
            // Ani relace, která by tok náhodou znala, verifier nenahradí.
            $_SESSION['sso_flows'] = [json_decode((string) file_get_contents(self::handFile($token)), true)['flow']];
            $this->assertNull(sso_handoff_take($token, 'site', 'dum', $wrong));
            $this->assertFileDoesNotExist(self::handFile($token));
            $this->assertNull(sso_handoff_take($token, 'site', 'dum', $v), 'špatný pokus token spotřeboval');
        }
    }

    public function testForcedLoginIsRefused(): void
    {
        $attacker = str_repeat('u', 43);
        $victim = str_repeat('o', 43);
        $this->assertNull(sso_handoff_take($this->appToken($attacker), 'site', 'dum', $victim), 'útočníkův token s verifierem z aplikace oběti');
        // Celý odkaz i s verifierem útočníka otevřený v běžném prohlížeči.
        $_SERVER['HTTP_USER_AGENT'] = self::SAFARI_UA;
        $token = $this->appToken($attacker);
        $this->assertNull(sso_handoff_take($token, 'site', 'dum', $attacker));
        $this->assertFileDoesNotExist(self::handFile($token));
        // Totéž v aplikaci, kde už je někdo přihlášený: na jiný účet se nepřepne.
        $_SERVER['HTTP_USER_AGENT'] = self::APP_UA;
        $token = $this->appToken($attacker);
        $u = $this->makeUser('app.' . bin2hex(random_bytes(3)) . '@example.org');
        $_SESSION = ['t' => TENANT, 'uid' => (int) $u['id'], 'pv' => pw_fingerprint($u['password_hash']), 'start' => time(), 'seen' => time()];
        $this->assertSame((int) $u['id'], (int) (user(true)['id'] ?? 0));
        $this->assertNull(sso_handoff_take($token, 'site', 'dum', $attacker));
    }

    /** Připravený odkaz (token i verifier útočníka), na který odhlášený uživatel klepne na stránce otevřené v aplikaci. */
    public function testPreparedLinkTappedInsideAppIsRefused(): void
    {
        $v = str_repeat('u', 43);
        foreach ([['HTTP_SEC_FETCH_SITE' => 'same-origin'], ['HTTP_SEC_FETCH_SITE' => 'same-site'], ['HTTP_SEC_FETCH_SITE' => 'cross-site'],
            ['HTTP_REFERER' => 'http://dum.test.invalid/diskuse']] as $headers) {
            $token = $this->appToken($v);
            $_SERVER = $headers + $_SERVER;
            $this->assertNull(sso_handoff_take($token, 'site', 'dum', $v), json_encode($headers));
            $this->assertFileDoesNotExist(self::handFile($token));
            unset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_REFERER']);
        }
        $_SERVER['HTTP_SEC_FETCH_SITE'] = 'none';   // adresu otevřela sama aplikace
        $this->assertNotNull(sso_handoff_take($this->appToken($v), 'site', 'dum', $v));
    }

    public function testOrdinaryTokenDoesNotPassWithVerifier(): void
    {
        [$q, $flow] = $this->begin('google');
        $this->fakeGoogle(fn() => self::googleClaims($flow));
        $token = sso_callback('google', ['state' => $q['state'], 'code' => 'k'])['token'];
        $this->assertNull(sso_handoff_take($token, 'site', 'dum', str_repeat('z', 43)));
        $this->assertNull(sso_handoff_take($token, 'site', 'dum'), 'spotřebovaný');
        // Podvržený záznam bez challenge, ani s prázdným verifierem.
        [$q, $flow] = $this->begin('google');
        $this->fakeGoogle(fn() => self::googleClaims($flow));
        $this->assertNull(sso_handoff_take(sso_callback('google', ['state' => $q['state'], 'code' => 'k'])['token'], 'site', 'dum', ''));
    }

    public function testOtherHouseContextAndExpiry(): void
    {
        $v = str_repeat('k', 60);
        $this->assertNull(sso_handoff_take($this->appToken($v), 'site', 'jiny', $v), 'jiný dům');
        $this->assertNull(sso_handoff_take($this->appToken($v), 'partner', '', $v), 'partnerský portál');
        $this->assertNull(sso_handoff_take($this->appToken($v), 'console', '', $v), 'konzole');
        $token = $this->appToken($v);
        $h = json_decode((string) file_get_contents(self::handFile($token)), true);
        $this->assertLessThanOrEqual(time() + 120, $h['expires']);
        file_put_contents(self::handFile($token), json_encode(['expires' => time() - 1] + $h));
        $this->assertNull(sso_handoff_take($token, 'site', 'dum', $v), 'po 2 minutách');
        // I kdyby záznam nesl místo konzole, verifier tam nepustí.
        $token = $this->appToken($v);
        file_put_contents(self::handFile($token), json_encode(['ctx' => 'console'] + $h));
        $this->assertNull(sso_handoff_take($token, 'console', '', $v));
    }

    public function testCancelFailureAndExpiredFlowReturnToAppWithError(): void
    {
        $c = self::challenge(str_repeat('v', 43));
        $err = 'spolecnyweb://prihlaseni?dum=http%3A%2F%2Fdum.test.invalid&chyba=1';
        $before = count(glob(ROOT_STORAGE . '/sso/hand-*') ?: []);
        [$q] = $this->begin('google', 'site', ['app_challenge' => $c]);
        $r = sso_callback('google', ['state' => $q['state'], 'error' => 'access_denied']);
        $this->assertSame($err, sso_handoff_url($r['flow'], $r['token']), 'zrušeno u Googlu');
        [$q] = $this->begin('google', 'site', ['app_challenge' => $c]);
        $this->fakeHttp([]);
        $r = sso_callback('google', ['state' => $q['state'], 'code' => 'k']);
        $this->assertSame($err, sso_handoff_url($r['flow'], $r['token']), 'Google odpověděl chybou');
        [$q, $flow] = $this->begin('google', 'site', ['app_challenge' => $c]);
        sso_store_put('flow-' . explode('.', $q['state'])[0], ['created' => time() - SSO_FLOW_TTL - 1] + $flow);
        $r = sso_callback('google', ['state' => $q['state'], 'code' => 'k']);
        $this->assertSame($err, sso_handoff_url($r['flow'], $r['token']), 'přihlášení trvalo příliš dlouho');
        $this->assertCount($before, glob(ROOT_STORAGE . '/sso/hand-*') ?: [], 'při chybě žádný token nevznikne');
        $this->expectException(\SsoError::class);
        sso_callback('google', ['state' => $q['state'], 'code' => 'k']);
    }

    public function testAppIsRecognisedOnlyByItsUserAgent(): void
    {
        $this->assertTrue(sso_app_client());
        foreach ([self::SAFARI_UA, '', 'SpolecnyWebApp/1.0 (ios)x', self::APP_UA . ' Safari', 'X SpolecnyWebApp/1.0 (android)'] as $ua) {
            $_SERVER['HTTP_USER_AGENT'] = $ua;
            $this->assertFalse(sso_app_client(), $ua);
        }
    }

    public function testLinkingInAppPointsToBrowser(): void
    {
        $u = $this->makeUser('appbox.' . bin2hex(random_bytes(3)) . '@example.org');
        $box = sso_account_box('site', (int) $u['id']);
        $this->assertStringNotContainsString('/propojit', $box, 'v aplikaci by Google propojení odmítl');
        $this->assertStringContainsString('v prohlížeči', $box);
        $_SERVER['HTTP_USER_AGENT'] = self::SAFARI_UA;
        $this->assertStringContainsString('/muj-ucet/sso/google/propojit', sso_account_box('site', (int) $u['id']));
        $this->assertStringContainsString('Safari', sso_message('app_link', 'google'));
        $this->assertStringContainsString('v aplikaci', sso_message('app', ''));
    }
}
