<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #8: passkeys (WebAuthn) – registrace a přihlášení se simulovaným autentizátorem (ES256 a RS256). */
final class PasskeyTest extends TestCase
{
    private static function cbor(mixed $v): string
    {
        $head = function (int $major, int $n): string {
            if ($n < 24) {
                return chr(($major << 5) | $n);
            }
            if ($n < 256) {
                return chr(($major << 5) | 24) . chr($n);
            }
            return chr(($major << 5) | 25) . pack('n', $n);
        };
        if (is_int($v)) {
            return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
        }
        if (is_string($v)) {
            return $head(preg_match('//u', $v) && !preg_match('/[\x00-\x08]/', $v) && strlen($v) < 40 && ctype_print($v) ? 3 : 2, strlen($v)) . $v;
        }
        if (is_array($v)) {
            $out = $head(5, count($v));
            foreach ($v as $k => $x) {
                $out .= self::cbor($k) . self::cbor($x);
            }
            return $out;
        }
        return "\xf6";
    }
    private static function bytes(string $b): string
    {
        return chr((2 << 5) | 24) . chr(strlen($b)) . $b;   // vždy bajtový řetězec (pro klíče)
    }

    /** Simulovaný autentizátor: [privátní klíč, COSE (CBOR), credId]. */
    private function authenticator(string $kind = 'ec'): array
    {
        if ($kind === 'ec') {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $d = openssl_pkey_get_details($key)['ec'];
            $cose = "\xa5" . self::cbor(1) . self::cbor(2) . self::cbor(3) . self::cbor(-7) . self::cbor(-1) . self::cbor(1)
                . self::cbor(-2) . self::bytes(str_pad($d['x'], 32, "\0", STR_PAD_LEFT)) . self::cbor(-3) . self::bytes(str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
        } else {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            $d = openssl_pkey_get_details($key)['rsa'];
            $n = $d['n'];
            $cose = "\xa4" . self::cbor(1) . self::cbor(3) . self::cbor(3) . self::cbor(-257) . self::cbor(-1) . chr((2 << 5) | 25) . pack('n', strlen($n)) . $n
                . self::cbor(-2) . self::bytes($d['e']);
        }
        return [$key, $cose, random_bytes(16)];
    }
    private function authData(int $flags, int $count, ?string $credId = null, ?string $cose = null, ?string $rpId = null): string
    {
        $ad = hash('sha256', $rpId ?? passkey_rp()['id'], true) . chr($flags) . pack('N', $count);
        if ($credId !== null) {
            $ad .= str_repeat("\0", 16) . pack('n', strlen($credId)) . $credId . $cose;
        }
        return $ad;
    }
    private function client(string $type, string $challenge, ?string $origin = null): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? passkey_rp()['origin']]);
    }
    private function register(array $u, array $auth, int $flags = 0x45): string
    {
        [, $cose, $credId] = $auth;
        $o = passkey_register_options($u);
        $att = "\xa3" . self::cbor('fmt') . self::cbor('none') . self::cbor('attStmt') . "\xa0" . self::cbor('authData')
            . (function ($b) { return chr((2 << 5) | 25) . pack('n', strlen($b)) . $b; })($this->authData($flags, 0, $credId, $cose));
        return passkey_register($u, b64u_enc($this->client('webauthn.create', $o['challenge'])), b64u_enc($att), 'Test');
    }
    private function login(array $auth, int $count, array $over = []): array|string
    {
        [$key, , $credId] = $auth;
        $o = passkey_login_options();
        $client = $this->client($over['type'] ?? 'webauthn.get', $over['challenge'] ?? $o['challenge'], $over['origin'] ?? null);
        $ad = $this->authData($over['flags'] ?? 0x05, $count, null, null, $over['rpId'] ?? null);
        openssl_sign($ad . hash('sha256', $client, true), $sig, $key, OPENSSL_ALGO_SHA256);
        return passkey_verify(b64u_enc($credId), b64u_enc($client), b64u_enc($ad), b64u_enc($over['sig'] ?? $sig));
    }

    public function testRegisterAndLoginEs256(): void
    {
        $u = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
        $auth = $this->authenticator('ec');
        $mails = count($this->mails());
        $this->assertSame('', $this->register($u, $auth));
        $this->assertCount($mails + 1, $this->mails(), 'e-mail o přidání passkey');
        $this->assertCount(1, array_filter(passkey_list((int) $u['id']), fn($k) => $k['cred_id'] === b64u_enc($auth[2])));
        $this->assertSame('Tuto passkey už web zná.', $this->register($u, $auth));

        $ok = $this->login($auth, 1);
        $this->assertIsArray($ok);
        $this->assertSame((int) $u['id'], (int) $ok['id']);
        // Útoky a chyby: stejné počítadlo (kopie klíče), cizí původ, cizí doména, bez ověření uživatele, podvržený podpis, opakovaná výzva.
        $this->assertIsString($this->login($auth, 1), 'počítadlo musí růst');
        $this->assertIsString($this->login($auth, 5, ['origin' => 'https://utocnik.example']));
        $this->assertIsString($this->login($auth, 6, ['rpId' => 'utocnik.example']));
        $this->assertIsString($this->login($auth, 7, ['flags' => 0x01]), 'bez UV');
        $this->assertIsString($this->login($auth, 8, ['sig' => str_repeat("\1", 70)]));
        $this->assertIsString($this->login($auth, 9, ['type' => 'webauthn.create']));
        $this->assertIsString($this->login($auth, 10, ['challenge' => b64u_enc(random_bytes(32))]));
        $o = passkey_login_options();
        unset($_SESSION['pk_login']);
        $this->assertIsString($this->login($auth, 11, ['challenge' => $o['challenge']]), 'výzva jen jednou');
        $this->assertIsArray($this->login($auth, 12));

        // Deaktivovaný uživatel se nepřihlásí; odebraná passkey nefunguje.
        $this->assertTrue(passkey_delete((int) $u['id'], b64u_enc($auth[2])));
        $this->assertIsString($this->login($auth, 13));
    }

    public function testRs256AndRejectWithoutUserVerification(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 ORDER BY id DESC LIMIT 1");
        $auth = $this->authenticator('rsa');
        $this->assertStringContainsString('neověřilo uživatele', $this->register($u, $auth, 0x41));
        $this->assertSame('', $this->register($u, $auth));
        $this->assertIsArray($this->login($auth, 0), 'zařízení bez počítadla (0) je v pořádku');
        q('UPDATE users SET active = 0 WHERE id = ?', [$u['id']]);
        try {
            $this->assertIsString($this->login($auth, 0));
        } finally {
            q('UPDATE users SET active = 1 WHERE id = ?', [$u['id']]);
            passkey_delete((int) $u['id'], b64u_enc($auth[2]));
        }
    }

    public function testFreshSessionRule(): void
    {
        $_SESSION['start'] = time();
        $this->assertFalse(passkey_needs_password());
        $_SESSION['start'] = time() - 3600;
        $this->assertTrue(passkey_needs_password());
        $u = one("SELECT * FROM users WHERE active = 1 ORDER BY id LIMIT 1");
        $this->assertStringContainsString('current_password', passkey_account_box($u));
        $this->assertStringContainsString('passkey_needs_password()', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_passkey.php'));
    }

    public function testDemoShowsExplanationOnly(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 ORDER BY id LIMIT 1");
        $GLOBALS['DEMO'] = true;
        try {
            $html = passkey_account_box($u);
        } finally {
            unset($GLOBALS['DEMO']);
        }
        $this->assertStringNotContainsString('data-passkey-register', $html);
        $this->assertStringContainsString('V ukázce', $html);
    }

    public function testCborRejectsTruncated(): void
    {
        $this->expectException(\RuntimeException::class);
        $pos = 0;
        passkey_cbor("\x5a\x00\x00\x10\x00ab", $pos);
    }

    public function testViewsAndRoutes(): void
    {
        $u = one("SELECT * FROM users WHERE active = 1 ORDER BY id LIMIT 1");
        $html = passkey_account_box($u);
        $this->assertStringContainsString('data-passkey-register', $html);
        $this->assertStringContainsString('passkey.js', $html);
        $this->assertFileExists(dirname(__DIR__, 2) . '/assets/passkey.js');
        $login = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/login.php');
        $this->assertStringContainsString('data-passkey-login', $login);
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_passkey.php');
        $this->assertStringContainsString("login_blocked('')", $routes);
        $this->assertContains('passkeys', backup_ext_tables());
    }
}
