<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/** Druhá kopie záloh v úložišti (app/ext/kopie_lib.php): šifrování age, podpis požadavků, kroky, úklid a lhůta z oznámení domům. */
final class KopieZalohTest extends TestCase
{
    /** Obsah náhradního úložiště a rozdělaná odesílání. */
    private array $s3 = [];
    private array $uploads = [];
    private int $fail = 0;
    private string $created = '';
    private static string $secret = '';

    protected function setUp(): void
    {
        if (str_starts_with($this->name(), 'testStep')) {
            self::$secret = random_bytes(32);
            self::writeConfig(['zaloha_r2' => ['account' => str_repeat('a1', 16), 'bucket' => 'zkouska-zaloh', 'key_id' => 'klic', 'secret' => 'tajne', 'age' => self::bech(sodium_crypto_scalarmult_base(self::$secret))]]);
        }
        parent::setUp();
        $this->clean();
        $this->created = (string) tenant_row(TENANT)['created_at'];
        $this->createdAt('2026-01-01 10:00:00');
        $GLOBALS['KOPIE_HTTP'] = $this->fake(...);
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['KOPIE_HTTP']);
        $this->createdAt($this->created);
        $this->clean();
        parent::tearDown();
    }
    private function clean(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key LIKE 'kopie_%'");
        pset('__reset');
        array_map('unlink', glob(ROOT_STORAGE . '/tmp/kopie*') ?: []);
    }
    private function createdAt(string $at): void
    {
        pq('UPDATE tenants SET created_at = ? WHERE slug = ?', [$at, TENANT]);
        tenant_row('__reset');
    }
    private function fake(string $method, string $name, array $q, string $body): array
    {
        if ($this->fail > 0 && --$this->fail === 0) {
            return [503, '', '', 0];
        }
        if ($method === 'GET' && $name === '') {
            $x = '';
            foreach ($this->s3 as $k => $v) {
                $x .= "<Contents><Key>$k</Key><Size>" . strlen($v) . '</Size></Contents>';
            }
            return [200, "<ListBucketResult>$x</ListBucketResult>", '', 0];
        }
        if (isset($q['uploads'])) {
            $this->uploads['u1'] = [];
            return [200, '<R><UploadId>u1</UploadId></R>', '', 0];
        }
        if ($method === 'PUT' && isset($q['partNumber'])) {
            $this->uploads[$q['uploadId']][(int) $q['partNumber']] = $body;
            return [200, '', '"' . md5($body) . '"', 0];
        }
        if ($method === 'POST') {
            preg_match_all('~<ETag>"(\w+)"</ETag>~', $body, $m);
            $this->assertSame(array_map('md5', array_values($this->uploads['u1'])), $m[1]);
            $this->s3[$name] = implode('', $this->uploads['u1']);
            return [200, '', '', 0];
        }
        if ($method === 'DELETE') {
            unset($this->s3[$name]);
            return [204, '', '', 0];
        }
        if ($method === 'PUT') {
            $this->s3[$name] = $body;
        }
        return [200, $this->s3[$name] ?? '', '', 0];
    }
    private static function bech(string $raw): string
    {
        $a = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $bits = implode('', array_map(fn($c) => str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT), str_split($raw)));
        $d = array_map(fn($b) => (int) bindec(str_pad($b, 5, '0')), str_split($bits, 5));
        $chk = 1;
        foreach (array_merge([3, 3, 3, 0, 1, 7, 5], $d, [0, 0, 0, 0, 0, 0]) as $v) {
            $top = $chk >> 25;
            $chk = (($chk & 0x1ffffff) << 5) ^ $v;
            foreach ([0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3] as $i => $g) {
                $chk ^= ($top >> $i) & 1 ? $g : 0;
            }
        }
        for ($i = 0; $i < 6; $i++) {
            $d[] = (($chk ^ 1) >> (5 * (5 - $i))) & 31;
        }
        return 'age1' . implode('', array_map(fn($v) => $a[$v], $d));
    }
    /** Rozšifruje podle specifikace age-encryption.org/v1 (nezávisle na age_encrypt_file). */
    private static function decrypt(string $s, string $secret): string
    {
        self::assertSame(1, preg_match('~^(age-encryption\.org/v1\n-> X25519 (\S+)\n(\S+)\n---) (\S+)\n~', $s, $m));
        $eph = base64_decode($m[2]);
        $wrap = hash_hkdf('sha256', sodium_crypto_scalarmult($secret, $eph), 32, 'age-encryption.org/v1/X25519', $eph . sodium_crypto_scalarmult_base($secret));
        $fk = sodium_crypto_aead_chacha20poly1305_ietf_decrypt(base64_decode($m[3]), '', str_repeat("\0", 12), $wrap);
        self::assertSame(base64_decode($m[4]), hash_hmac('sha256', $m[1], hash_hkdf('sha256', $fk, 32, 'header'), true));
        $body = substr($s, strlen($m[0]));
        $key = hash_hkdf('sha256', $fk, 32, 'payload', substr($body, 0, 16));
        $parts = str_split(substr($body, 16), 65552);
        $out = '';
        foreach ($parts as $i => $p) {
            $x = sodium_crypto_aead_chacha20poly1305_ietf_decrypt($p, '', "\0\0\0" . pack('J', $i) . ($i === count($parts) - 1 ? "\1" : "\0"), $key);
            self::assertNotFalse($x, 'část ' . $i);
            $out .= $x;
        }
        return $out;
    }
    private function notice(int $daysAgo): void
    {
        pset_save('dpaz_r2_from', date('Y-m-d', strtotime(($daysAgo - 30) * -1 . ' days')));
        pset_save('dpaz_r2_sent', (string) json_encode([TENANT => date('Y-m-d', strtotime("-$daysAgo days"))]));
    }

    public function testAgeFile(): void
    {
        $secret = random_bytes(32);
        $key = self::bech(sodium_crypto_scalarmult_base($secret));
        $this->assertSame(sodium_crypto_scalarmult_base($secret), age_recipient($key));
        $this->assertNull(age_recipient(substr($key, 0, -1) . ($key[61] === 'q' ? 'p' : 'q')), 'překlep v klíči');
        $this->assertNull(age_recipient('AGE-SECRET-KEY-1XYZ'));
        $f = ROOT_STORAGE . '/tmp/kopie-test';
        @mkdir(dirname($f), 0775, true);
        foreach ([0, 10, 65536, 131072, 200000] as $n) {
            $data = $n ? random_bytes($n) : '';
            file_put_contents($f, $data);
            age_encrypt_file($f, $f . '.age', $key);
            $this->assertSame($data, self::decrypt((string) file_get_contents($f . '.age'), $secret), $n . ' bajtů');
        }
    }
    /** Příklady podpisu z dokumentace Amazon S3 (Signature Calculations, GET Bucket Lifecycle a List Objects). */
    public function testSignature(): void
    {
        $c = ['key_id' => 'AKIAIOSFODNN7EXAMPLE', 'secret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY'];
        foreach ([['fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', ['lifecycle' => '']], ['34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7', ['max-keys' => '2', 'prefix' => 'J']]] as [$sig, $q]) {
            $this->assertStringEndsWith('Signature=' . $sig, kopie_sign($c, 'examplebucket.s3.amazonaws.com', 'GET', '/', $q, hash('sha256', ''), '20130524T000000Z', 'us-east-1')[2]);
        }
    }
    public function testOffWithoutConfig(): void
    {
        $this->notice(31);
        $this->assertNull(kopie_config());
        $this->assertSame('vypnuto', kopie_step());
        $this->assertSame('', kopie_problem());
        $this->assertFalse(operator_todo()['zalohy-r2']['ready']);
        $this->assertNotNull(kopie_try());
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStepWaitsForNotice(): void
    {
        $this->assertSame('vypnuto', kopie_step(), 'bez oznámení');
        $this->notice(5);
        $this->assertSame('vypnuto', kopie_step(), 'běží lhůta');
        $this->assertSame([], $this->s3);
        $this->assertNull(kopie_try(), 'úložiště jde vyzkoušet hned');
        $this->assertSame([], $this->s3, 'zkušební soubor se smazal');
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStepStartsAtOnceWithRecordedConsent(): void
    {
        $this->assertSame('vypnuto', kopie_step());
        dpaz_r2_record([TENANT]);
        $this->assertTrue(kopie_on());
        $this->assertNotContains(TENANT, kopie_excluded());
        for ($i = 0; ($r = kopie_step()) === 'dál' && $i < 50; $i++);
        $this->assertSame('hotovo', $r);
        $this->assertSame('', kopie_problem());
        $this->assertStringContainsString('Cloudflare', dpaz_platform_privacy(PLATFORM_PRIVACY));
        dpaz_r2_forget(TENANT);
        $this->assertContains(TENANT, kopie_excluded());
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStepsMakeOneCopyADay(): void
    {
        $this->notice(31);
        $old = 'zaloha-' . date('Y-m-d', strtotime('-40 days')) . '.zip.age';
        $keep = 'zaloha-' . date('Y-m-d', strtotime('-3 days')) . '.zip.age';
        $this->s3 = [$old => 'x', $keep => 'y', 'cizi.txt' => 'z'];
        $this->assertSame('dál', kopie_step(), 'sestavení');
        $this->assertSame([], glob(ROOT_STORAGE . '/tmp/zaloha-*.zip'), 'nezašifrovaná záloha nezůstane');
        $this->fail = 2;
        try {
            kopie_step();
            $this->fail('výpadek úložiště měl vyhodit chybu');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }
        $this->assertStringContainsString('503', pset('kopie_error'));
        for ($i = 0; ($r = kopie_step()) === 'dál' && $i < 50; $i++);
        $this->assertSame('hotovo', $r, 'pokračuje, kde přestal');
        $name = 'zaloha-' . date('Y-m-d') . '.zip.age';
        $this->assertSame(['cizi.txt', $keep, $name], array_values(array_intersect(['cizi.txt', $old, $keep, $name], array_keys($this->s3))));
        $zip = self::decrypt($this->s3[$name], self::$secret);
        file_put_contents($f = ROOT_STORAGE . '/tmp/kopie-kontrola.zip', $zip);
        $z = new \ZipArchive();
        $this->assertTrue($z->open($f));
        $this->assertNotFalse($z->locateName('storage/config.php'));
        $names = implode("\n", array_map(fn($i) => $z->getNameIndex($i), range(0, $z->numFiles - 1)));
        $this->assertStringContainsString('storage/tenants/' . TENANT . '/', $names);
        $z->close();
        $this->assertSame(2, kopie_state()['count']);
        $this->assertSame('', pset('kopie_error'));
        $this->assertSame('hotovo', kopie_step(), 'podruhé ten den nic');
        $this->assertSame('', kopie_problem());
        pset_save('kopie_state', (string) json_encode(['at' => time() - 60 * 3600] + kopie_state()));
        pset_save('dpaz_r2_from', date('Y-m-d', strtotime('-10 days')));
        $this->assertNotSame('', kopie_problem(), 'dva dny bez kopie');
        $this->assertContains('Druhá kopie záloh nevzniká', array_column(konzole_kokpit_items(console_overview()), 'title'));
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStepLeavesOutHousesWithoutNotice(): void
    {
        pset_save('dpaz_r2_from', date('Y-m-d', strtotime('-1 day')));
        pset_save('dpaz_agreed_' . TENANT, date('Y-m-d'));
        $this->assertContains(TENANT, kopie_excluded(), 'souhlas s AI v deníku se záloh netýká');
        for ($i = 0; ($r = kopie_step()) === 'dál' && $i < 50; $i++);
        $this->assertSame('hotovo', $r);
        file_put_contents($f = ROOT_STORAGE . '/tmp/kopie-kontrola.zip', self::decrypt((string) end($this->s3), self::$secret));
        $z = new \ZipArchive();
        $z->open($f);
        for ($i = 0; $i < $z->numFiles; $i++) {
            $this->assertStringNotContainsString('tenants/' . TENANT . '/', (string) $z->getNameIndex($i));
        }
        $z->close();
        $this->assertGreaterThan(0, kopie_state()['excluded']);
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLeavesOutRemovedHousesAndSharedMail(): void
    {
        $leave = kopie_leave([]);
        $this->assertFalse($leave('tenants/' . TENANT . '/a.sqlite'));
        $this->assertTrue($leave('tenants/zruseny-dum/a.sqlite'), 'složka po zrušeném webu');
        $this->assertFalse($leave('inbound/inbound-1.sqlite'));
        $this->assertFalse($leave('config.php'));
        $leave = kopie_leave([TENANT]);
        $this->assertTrue($leave('tenants/' . TENANT . '/a.sqlite'));
        $this->assertTrue($leave('inbound/inbound-1.sqlite'), 'schránka je společná všem domům');
        $this->assertFalse($leave('config.php'));
    }

    /** Workflow běží ze stagingu a volá produkci: adresa, kterou produkce ještě nemá, nesmí shodit denní úlohy (31. 12. 2026). */
    public function testWorkflowToleratesProductionWithoutCopy(): void
    {
        $w = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/denni-ulohy.yml');
        $step = substr($w, (int) strpos($w, 'name: Druhá kopie záloh'));
        $this->assertStringContainsString('= "404" ]; then', $step);
        $this->assertLessThan(strpos($step, 'for i in'), strpos($step, '= "404" ]; then'));
    }
}
