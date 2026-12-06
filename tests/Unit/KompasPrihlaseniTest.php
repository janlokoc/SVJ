<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kompas – přihlášení bez hesla (app/ext/kompaspk_lib.php): zůstat přihlášen, odkaz pro dítě, otisk prstu / obličej. Smyšlená data. */
final class KompasPrihlaseniTest extends TestCase
{
    private int $acc;
    private int $kid;

    protected function setUp(): void
    {
        parent::setUp();
        kompas_exam_schema();
        kompas_pk_schema();
        kompas_pdo()->exec('DELETE FROM kompas_accounts');
        [$acc] = kompas_register('rodic@example.test', 'modry-slon-skace-42', 'modry-slon-skace-42');
        $this->acc = (int) $acc;
        $this->kid = (int) kompas_child_add($this->acc, 'Kuba', 70)[0];
    }

    public function testRememberTokenIsStoredOnlyAsHashAndExpires(): void
    {
        $now = 1_800_000_000;
        $cookie = kompas_remember_issue($this->acc, null, $now);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{18}:[0-9a-f]{64}$/', $cookie);
        [$selector, $token] = explode(':', $cookie);
        $row = kq('SELECT * FROM kompas_remember WHERE selector = ?', [$selector])->fetch();
        $this->assertNotSame($token, $row['token_hash'], 'v databázi nesmí být kód sám');
        $this->assertStringNotContainsString($token, json_encode($row));

        $this->assertSame(['account' => $this->acc, 'child' => null], kompas_remember_check($cookie, $now + 86400 * KOMPAS_REMEMBER_DAYS - 1));
        $this->assertNull(kompas_remember_check($cookie, $now + 86400 * KOMPAS_REMEMBER_DAYS + 1), 'po 30 dnech neplatí');
        $this->assertNull(kompas_remember_check($selector . ':' . str_repeat('0', 64), $now), 'cizí kód ke známému selektoru');
        $this->assertNull(kompas_remember_check('', $now));
        $this->assertNull(kompas_remember_check("x' OR 1=1 --", $now));

        kompas_remember_forget($cookie);
        $this->assertNull(kompas_remember_check($cookie, $now), 'odhlášení kód zruší');
    }

    public function testNewPasswordSignsOutRememberedDevices(): void
    {
        $cookie = kompas_remember_issue($this->acc);
        $token = kompas_reset_request('rodic@example.test');
        $this->assertNotNull($token);
        $this->assertNull(kompas_reset_apply((string) $token, 'zeleny-jezek-pise-77', 'zeleny-jezek-pise-77'));
        $this->assertNull(kompas_remember_check($cookie));
    }

    public function testChildLinkLogsInOnlyThatChildAndCanBeReplacedOrRevoked(): void
    {
        [$other] = kompas_register('jiny@example.test', 'modry-slon-skace-42', 'modry-slon-skace-42');
        $this->assertNull(kompas_child_link_new((int) $other, $this->kid), 'cizí účet odkaz k dítěti nevytvoří');

        $t1 = kompas_child_link_new($this->acc, $this->kid);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $t1);
        $this->assertSame(0, (int) kq('SELECT COUNT(*) FROM kompas_child_links WHERE token_hash = ?', [$t1])->fetchColumn(), 'jen otisk');
        $this->assertSame(['account' => $this->acc, 'child' => $this->kid], kompas_child_link_find((string) $t1));
        $this->assertArrayHasKey($this->kid, kompas_child_links($this->acc));
        $this->assertSame([], kompas_child_links((int) $other));
        $this->assertNull(kompas_child_link_find(str_repeat('a', 40)));
        $this->assertNull(kompas_child_link_find('../' . $t1));

        // Zařízení dítěte: zapamatované přihlášení nese číslo profilu.
        $device = kompas_remember_issue($this->acc, $this->kid);
        $parent = kompas_remember_issue($this->acc);
        $this->assertSame(['account' => $this->acc, 'child' => $this->kid], kompas_remember_check($device));

        // Nový odkaz: starý přestane platit a dětská zařízení se odhlásí; rodičovo zůstává.
        $mark = kompas_child_link_mark($this->kid);
        $this->assertNotSame('', $mark);
        $t2 = kompas_child_link_new($this->acc, $this->kid);
        $this->assertNotSame($t1, $t2);
        $this->assertNotSame($mark, kompas_child_link_mark($this->kid), 'otevřená stránka dítěte se starým odkazem přestane platit');
        $this->assertNull(kompas_child_link_find((string) $t1));
        $this->assertNull(kompas_remember_check($device));
        $this->assertNotNull(kompas_remember_check($parent));

        $device = kompas_remember_issue($this->acc, $this->kid);
        kompas_child_link_revoke((int) $other, $this->kid);
        $this->assertNotNull(kompas_child_link_find((string) $t2), 'cizí účet odkaz nezruší');
        kompas_child_link_revoke($this->acc, $this->kid);
        $this->assertNull(kompas_child_link_find((string) $t2));
        $this->assertNull(kompas_remember_check($device));
        $this->assertSame([], kompas_child_links($this->acc));
        $this->assertSame('', kompas_child_link_mark($this->kid));
    }

    public function testDeletingProfileOrAccountRemovesLinksDevicesAndKeys(): void
    {
        $t = kompas_child_link_new($this->acc, $this->kid);
        $device = kompas_remember_issue($this->acc, $this->kid);
        kompas_child_delete($this->acc, $this->kid);
        $this->assertNull(kompas_child_link_find((string) $t));
        $this->assertNull(kompas_remember_check($device));

        $parent = kompas_remember_issue($this->acc);
        $this->assertSame('', $this->register($this->authenticator()));
        kompas_account_delete($this->acc);
        $this->assertNull(kompas_remember_check($parent));
        foreach (['kompas_passkeys', 'kompas_remember', 'kompas_child_links'] as $table) {
            $this->assertSame(0, (int) kq("SELECT COUNT(*) FROM $table")->fetchColumn(), $table);
        }
    }

    // ---------- otisk prstu / obličej (simulovaný autentizátor) ----------

    private static function cbor(int|string $v): string
    {
        if (is_int($v)) {
            return $v >= 0 ? chr($v) : chr((1 << 5) | (-1 - $v));
        }
        return chr((3 << 5) | strlen($v)) . $v;
    }
    private static function bytes(string $b): string
    {
        return chr((2 << 5) | 24) . chr(strlen($b)) . $b;
    }
    private function authenticator(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $d = openssl_pkey_get_details($key)['ec'];
        $cose = "\xa5" . self::cbor(1) . self::cbor(2) . self::cbor(3) . self::cbor(-7) . self::cbor(-1) . self::cbor(1)
            . self::cbor(-2) . self::bytes(str_pad($d['x'], 32, "\0", STR_PAD_LEFT)) . self::cbor(-3) . self::bytes(str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
        return [$key, $cose, random_bytes(16)];
    }
    private function authData(int $flags, int $count, ?string $credId = null, ?string $cose = null, ?string $rpId = null): string
    {
        $ad = hash('sha256', $rpId ?? kompas_pk_rp()['id'], true) . chr($flags) . pack('N', $count);
        return $credId === null ? $ad : $ad . str_repeat("\0", 16) . pack('n', strlen($credId)) . $credId . $cose;
    }
    private function client(string $type, string $challenge, ?string $origin = null): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? kompas_pk_rp()['origin']]);
    }
    private function register(array $auth, int $flags = 0x45, ?int $account = null): string
    {
        [, $cose, $credId] = $auth;
        $acc = kompas_account($account ?? $this->acc);
        $o = kompas_pk_register_options($acc);
        $ad = $this->authData($flags, 0, $credId, $cose);
        $att = "\xa3" . self::cbor('fmt') . self::cbor('none') . self::cbor('attStmt') . "\xa0" . self::cbor('authData') . chr((2 << 5) | 25) . pack('n', strlen($ad)) . $ad;
        return kompas_pk_register($acc, b64u_enc($this->client('webauthn.create', $o['challenge'])), b64u_enc($att), '');
    }
    private function login(array $auth, int $count, array $over = []): int|string
    {
        [$key, , $credId] = $auth;
        $o = kompas_pk_login_options();
        $client = $this->client($over['type'] ?? 'webauthn.get', $over['challenge'] ?? $o['challenge'], $over['origin'] ?? null);
        $ad = $this->authData($over['flags'] ?? 0x05, $count, null, null, $over['rpId'] ?? null);
        openssl_sign($ad . hash('sha256', $client, true), $sig, $key, OPENSSL_ALGO_SHA256);
        return kompas_pk_verify(b64u_enc($credId), b64u_enc($client), b64u_enc($ad), b64u_enc($over['sig'] ?? $sig));
    }

    public function testPasskeyRegisterLoginAndAttacks(): void
    {
        $acc = kompas_account($this->acc);
        $o = kompas_pk_register_options($acc);
        $this->assertSame('required', $o['authenticatorSelection']['userVerification']);
        $this->assertSame(kompas_pk_rp()['id'], $o['rp']['id']);
        $this->assertStringNotContainsString((string) $this->acc, b64u_dec($o['user']['id']), 'číslo účtu se zařízení nesvěřuje v čitelné podobě');

        $auth = $this->authenticator();
        $this->assertNotSame('', $this->register($auth, 0x41), 'bez ověření uživatele (otisk, obličej, PIN) se zařízení nepřidá');
        $this->assertSame('', $this->register($auth));
        $this->assertNotSame('', $this->register($auth), 'stejné zařízení podruhé');
        $list = kompas_pk_list($this->acc);
        $this->assertCount(1, $list);
        $this->assertSame([b64u_enc($auth[2])], array_column(kompas_pk_register_options($acc)['excludeCredentials'], 'id'));

        $this->assertSame($this->acc, $this->login($auth, 1));
        $this->assertNotSame('', kompas_pk_list($this->acc)[0]['last_used']);
        $this->assertIsString($this->login($auth, 1), 'počítadlo musí růst (kopie klíče)');
        $this->assertIsString($this->login($auth, 5, ['origin' => 'https://utocnik.example']));
        $this->assertIsString($this->login($auth, 6, ['rpId' => 'utocnik.example']));
        $this->assertIsString($this->login($auth, 7, ['flags' => 0x01]), 'bez ověření uživatele');
        $this->assertIsString($this->login($auth, 8, ['sig' => str_repeat("\1", 70)]));
        $this->assertIsString($this->login($auth, 9, ['type' => 'webauthn.create']));
        $this->assertIsString($this->login($auth, 10, ['challenge' => b64u_enc(random_bytes(32))]));
        $o = kompas_pk_login_options();
        unset($_SESSION['kpk_login']);
        $this->assertIsString($this->login($auth, 11, ['challenge' => $o['challenge']]), 'výzva platí jen jednou');
        $this->assertIsString($this->login($this->authenticator(), 1), 'neznámé zařízení');
        $this->assertSame($this->acc, $this->login($auth, 12));

        // Cizí účet zařízení neodebere; po odebrání vlastníkem přihlášení nejde.
        [$other] = kompas_register('jiny@example.test', 'modry-slon-skace-42', 'modry-slon-skace-42');
        kompas_pk_delete((int) $other, b64u_enc($auth[2]));
        $this->assertCount(1, kompas_pk_list($this->acc));
        kompas_pk_delete($this->acc, b64u_enc($auth[2]));
        $this->assertIsString($this->login($auth, 13));
    }

    public function testPasskeyLimitPerAccount(): void
    {
        for ($i = 0; $i < KOMPAS_PK_MAX; $i++) {
            $this->assertSame('', $this->register($this->authenticator()));
        }
        $this->assertStringContainsString((string) KOMPAS_PK_MAX, $this->register($this->authenticator()));
    }

    public function testRoutesAndViews(): void
    {
        $root = dirname(__DIR__, 2);
        $site = file_get_contents($root . '/app/ext/site_kompas.php');
        // Dítě přihlášené odkazem nesmí k účtu, profilům sourozenců, stažení ani mazání dat.
        $this->assertStringContainsString("['/kompas/profil', '/kompas/profily', '/kompas/export', '/kompas/otisk/novy-volby']", $site);
        $this->assertStringContainsString("hash_equals(\$mark, (string) (\$_SESSION['kompas_kid_mark']", $site, 'zrušený odkaz odhlásí i otevřenou stránku');
        $this->assertMatchesRegularExpression('~\^/kompas/dite/\(\[0-9a-f\]\{40\}\)\$~', $site);
        $this->assertStringContainsString('kompas_remember_forget((string) ($_COOKIE[KOMPAS_REMEMBER_COOKIE]', $site, 'odhlášení ruší i zapamatování');
        $this->assertGreaterThanOrEqual(4, substr_count($site, 'session_regenerate_id(true)'));
        $login = file_get_contents($root . '/app/views/ext/kompas/login.php');
        $this->assertStringContainsString('name="zustat"', $login);
        $this->assertStringContainsString('data-kpk="login"', $login);
        $profiles = file_get_contents($root . '/app/views/ext/kompas/profiles.php');
        $this->assertStringContainsString('value="odkaz-novy"', $profiles);
        $this->assertStringContainsString('data-kpk="register"', $profiles);
        $this->assertStringContainsString("empty(\$k['kid'])", file_get_contents($root . '/app/views/ext/kompas/layout.php'));
        $js = file_get_contents($root . '/assets/kompas.js');
        $this->assertStringContainsString('navigator.credentials.get', $js);
        $this->assertStringContainsString('navigator.credentials.create', $js);
    }
}
