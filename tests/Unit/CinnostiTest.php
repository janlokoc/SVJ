<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Opakované činnosti s potvrzením QR (app/ext/cinnosti_lib.php): rozvrh, přiřazení potvrzení k nejbližšímu termínu,
 * PIN firmy jen jako hash, limit pokusů, neuhodnutelná adresa, zkrácená IP, chybějící potvrzení (e-mail jednou)
 * a co vidí obyvatelé.
 */
final class CinnostiTest extends TestCase
{
    private int $sid = 0;

    protected function setUp(): void
    {
        parent::setUp();
        cin_ready();
        foreach (['cin_tasks', 'cin_confirms', 'cin_alerts', 'cin_pins'] as $t) {
            q("DELETE FROM $t");
        }
        q('DELETE FROM cin_attempts');
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Úklid Vzor s.r.o.', 'úklid', '', 'uklid@example.cz', '')");
        $this->sid = (int) db()->lastInsertId();
    }

    protected function tearDown(): void
    {
        foreach (all('SELECT id FROM cin_tasks') as $t) {
            cin_delete((int) $t['id']);
        }
        q('DELETE FROM cin_pins');
        q('DELETE FROM cin_attempts');
        q('DELETE FROM suppliers WHERE id = ?', [$this->sid]);
    }

    private function task(array $over = []): array
    {
        [$d, $errors] = cin_input($over + ['title' => 'Úklid schodiště', 'place' => 'Vchod A', 'supplier_id' => (string) $this->sid, 'freq' => 'weekly', 'weekday' => '5',
            'monthday' => '1', 'start_date' => '2026-01-01', 'active' => '1', 'public_last' => '1']);
        $this->assertSame([], $errors);
        return cin_task(cin_save($d));
    }

    public function testInputValidation(): void
    {
        [, $errors] = cin_input(['title' => '', 'freq' => 'denne', 'supplier_id' => '0', 'start_date' => 'zítra']);
        $this->assertCount(4, $errors);
        [, $errors] = cin_input(['title' => 'Zeleň', 'freq' => 'weekly', 'weekday' => '9', 'supplier_id' => (string) $this->sid]);
        $this->assertSame(['Vyberte den v týdnu.'], $errors);
        [$d, $errors] = cin_input(['title' => 'Zeleň', 'freq' => 'monthly', 'weekday' => '5', 'monthday' => '31', 'supplier_id' => (string) $this->sid]);
        $this->assertSame([], $errors);
        $this->assertSame(31, $d['day'], 'u měsíční činnosti se bere den v měsíci');
    }

    public function testSchedule(): void
    {
        $weekly = ['freq' => 'weekly', 'day' => 5, 'start_date' => '2026-11-01'];
        $this->assertSame(['2026-11-06', '2026-11-13', '2026-11-20', '2026-11-27'], cin_occurrences($weekly, '2026-11-01', '2026-11-30'));
        $this->assertSame(['2026-11-13', '2026-11-20'], cin_occurrences(array_merge($weekly, ['start_date' => '2026-11-10']), '2026-11-01', '2026-11-20'), 'nejdřív od data začátku');
        $bi = ['freq' => 'biweekly', 'day' => 1, 'start_date' => '2026-11-02'];
        $this->assertSame(['2026-11-02', '2026-11-16', '2026-11-30'], cin_occurrences($bi, '2026-11-01', '2026-12-06'));
        $this->assertSame(['2026-11-16', '2026-11-30'], cin_occurrences($bi, '2026-11-10', '2026-12-06'), 'sudé týdny se počítají od začátku, ne od dotazu');
        $monthly = ['freq' => 'monthly', 'day' => 31, 'start_date' => '2026-01-01'];
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], cin_occurrences($monthly, '2026-01-01', '2026-03-31'), '31 = poslední den v měsíci');
        $this->assertSame('Každý týden – pátek', cin_schedule_label($weekly));
        $this->assertSame('Každý měsíc poslední den', cin_schedule_label($monthly));
        // Potvrzení se počítá k nejbližšímu termínu.
        $this->assertSame('2026-11-20', cin_due_for($weekly, '2026-11-19'), 've čtvrtek k pátku');
        $this->assertSame('2026-11-20', cin_due_for($weekly, '2026-11-22'), 'v neděli ještě k pátku');
        $this->assertSame('2026-11-27', cin_due_for($weekly, '2026-11-24'), 'v úterý už k dalšímu pátku');
        $this->assertSame('2026-11-27', cin_next_due($weekly, '2026-11-21'));
    }

    public function testTokenIsLongRandomAndRenewable(): void
    {
        $t = $this->task();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $t['token'], '160 bitů náhody');
        $this->assertSame((int) $t['id'], (int) cin_task_by_token($t['token'])['id']);
        $this->assertNull(cin_task_by_token(substr($t['token'], 0, 39)));
        $this->assertNull(cin_task_by_token(strtoupper($t['token'])));
        cin_token_renew((int) $t['id']);
        $this->assertNull(cin_task_by_token($t['token']), 'starý QR kód přestane platit');
        q('UPDATE cin_tasks SET active = 0 WHERE id = ?', [$t['id']]);
        $this->assertNull(cin_task_by_token(cin_task((int) $t['id'])['token']), 'vypnutá činnost QR nepřijme');
        $this->assertNotSame($t['token'], $this->task()['token']);
    }

    public function testPinIsHashedAndChecked(): void
    {
        $this->assertSame('PIN musí mít 4 až 8 číslic.', cin_pin_set($this->sid, '12a4'));
        $this->assertSame('PIN musí mít 4 až 8 číslic.', cin_pin_set($this->sid, '123'));
        $this->assertNull(cin_pin_set($this->sid, '4821'));
        $hash = (string) val('SELECT pin_hash FROM cin_pins WHERE supplier_id = ?', [$this->sid]);
        $this->assertStringNotContainsString('4821', $hash);
        $this->assertTrue(password_verify('4821', $hash));
        $this->assertTrue(cin_pin_check($this->sid, '4821'));
        $this->assertFalse(cin_pin_check($this->sid, '4822'));
        $this->assertFalse(cin_pin_check($this->sid + 1, '4821'), 'PIN jiné firmy ne');
    }

    public function testConfirmStoresTimeAndShortIpOnly(): void
    {
        $t = $this->task(['start_date' => '2026-11-01']);
        cin_pin_set($this->sid, '4821');
        $now = strtotime('2026-11-19 16:05:00');
        $r = cin_confirm($t, '4821', '  Rozbitá žárovka ve 3. patře ', null, '203.0.113.57', $now);
        $this->assertTrue($r['ok']);
        $this->assertSame('2026-11-20', $r['due']);
        $c = one('SELECT * FROM cin_confirms WHERE task_id = ?', [$t['id']]);
        $this->assertSame('2026-11-19 16:05:00', $c['done_at']);
        $this->assertSame('203.0.113.x', $c['ip'], 'IP jen zkráceně');
        $this->assertSame('Rozbitá žárovka ve 3. patře', $c['note']);
        $this->assertSame('2001:db8:85a3::', cin_ip_short('2001:db8:85a3:0:0:8a2e:370:7334'));
        $h = cin_history($t, '2026-11-01', '2026-11-27', '2026-11-25');
        $states = array_column($h, 'state', 'date');
        $this->assertSame(['2026-11-27' => 'planned', '2026-11-20' => 'done', '2026-11-13' => 'missing', '2026-11-06' => 'missing'], $states);
        // Potvrzeno až po termínu (v sobotu k pátku).
        cin_confirm($t, '4821', '', null, '203.0.113.57', strtotime('2026-11-14 09:00:00'));
        $this->assertSame('late', array_column(cin_history($t, '2026-11-01', '2026-11-27', '2026-11-25'), 'state', 'date')['2026-11-13']);
        $this->assertSame('2026-11-19 16:05:00', cin_last_confirm((int) $t['id'])['done_at']);
    }

    public function testConfirmationCountsOnlyNearTheTerm(): void
    {
        // Lhůty z návodu v nápovědě: týdně 3 dny, každý druhý týden 7 dní, měsíčně 15 dní od termínu.
        $weekly = ['freq' => 'weekly', 'day' => 5, 'start_date' => '2026-11-01'];
        $this->assertSame('2026-11-20', cin_due_for($weekly, '2026-11-23'), 'týdně: 3 dny po termínu');
        $bi = ['freq' => 'biweekly', 'day' => 1, 'start_date' => '2026-11-02'];
        $this->assertSame('2026-11-16', cin_due_for($bi, '2026-11-23'), 'každý druhý týden: 7 dní po termínu');
        $this->assertSame('2026-11-30', cin_due_for($bi, '2026-11-24'), 'blíž k dalšímu termínu');
        $monthly = ['freq' => 'monthly', 'day' => 1, 'start_date' => '2026-01-01'];
        $this->assertSame('2026-03-01', cin_due_for($monthly, '2026-03-15'), 'měsíčně: 14 dní po termínu');
        $this->assertSame(15, cin_half_period($monthly));
        $this->assertSame(7, cin_half_period($bi));
        $this->assertSame(3, cin_half_period($weekly));
    }

    public function testWrongPinIsLimited(): void
    {
        $t = $this->task();
        cin_pin_set($this->sid, '4821');
        for ($i = 0; $i < CIN_FAIL_IP; $i++) {
            $r = cin_confirm($t, '0000', '', null, '198.51.100.7');
            $this->assertFalse($r['ok']);
            $this->assertArrayNotHasKey('blocked', $r);
        }
        $r = cin_confirm($t, '4821', '', null, '198.51.100.7');
        $this->assertFalse($r['ok'], 'po limitu ani správný PIN z téže adresy');
        $this->assertTrue($r['blocked']);
        $this->assertTrue(cin_confirm($t, '4821', '', null, '198.51.100.8')['ok'], 'jiná adresa může');
        // Limit na činnost ze všech adres (zkoušení z mnoha adres).
        for ($i = 0; $i < CIN_FAIL_TASK; $i++) {
            cin_fail((int) $t['id'], '192.0.2.' . $i);
        }
        $this->assertTrue(cin_blocked((int) $t['id'], '192.0.2.250'));
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM cin_confirms WHERE task_id = ?', [$t['id']]), 'zapsalo se jen potvrzení z jiné adresy');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $this->assertFalse(login_blocked('nekdo@example.cz'), 'chybné PINy neblokují přihlašování obyvatel ze stejné sítě');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    public function testMissingConfirmationMailedOnceDayAfter(): void
    {
        $t = $this->task(['start_date' => '2026-11-01', 'title' => 'Úklid sklepů ' . bin2hex(random_bytes(2))]);
        cin_pin_set($this->sid, '4821');
        cin_confirm($t, '4821', '', null, '203.0.113.1', strtotime('2026-11-13 10:00:00'));
        $mine = fn() => array_values(array_filter($this->mails(), fn($m) => str_contains(quoted_printable_decode($m['body']), $t['title'])));
        $this->assertSame(1, cin_daily('2026-11-20'), 'chybí 6. 11. (13. 11. potvrzeno); 20. 11. je dnes, ještě se nehlásí');
        $this->assertSame(1, cin_daily('2026-11-21'), 'den po termínu 20. 11.');
        $sent = $mine();
        $body = quoted_printable_decode((string) end($sent)['body']);
        $this->assertStringContainsString('20. 11. 2026', $body);
        $this->assertStringNotContainsString('13. 11. 2026', $body);
        $this->assertSame(0, cin_daily('2026-11-22'), 'každý termín jen jednou');
        q('UPDATE cin_tasks SET active = 0 WHERE id = ?', [$t['id']]);
        $this->assertSame(0, cin_daily('2026-11-28'), 'vypnutá činnost se nehlídá');
    }

    public function testResidentsSeeOnlyPublicTasks(): void
    {
        $this->assertFalse(cin_public_visible());
        $this->task(['public_last' => null]);   // nezaškrtnuté políčko formulář neposílá
        $this->assertFalse(cin_public_visible(), 'bez volby „ukázat obyvatelům“ se stránka nenabízí');
        $this->task();
        $this->assertTrue(cin_public_visible());
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/cinnosti/residents.php');
        $this->assertStringNotContainsString("['note']", $v, 'obyvatelé nevidí poznámky');
        $this->assertStringNotContainsString('photo', $v, 'ani fotky');
    }

    public function testPublicPageRevealsMinimum(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/ext/cinnosti/confirm.php');
        $this->assertStringNotContainsString('supplier', $v, 'stránka bez přihlášení neukazuje firmu');
        $this->assertStringNotContainsString('cin_history', $v, 'ani historii');
        $this->assertStringContainsString('csrf_field()', $v);
        $r = (string) file_get_contents($root . '/app/ext/routes_cinnosti.php');
        $this->assertStringContainsString("'/hotovo/([a-f0-9]{40})'", $r);
        $this->assertStringContainsString("plan_has('cinnosti')", $r);
        $this->assertSame('cinnosti', plan_feature_for('/admin/cinnosti/3/tisk'));
        $this->assertSame('cinnosti', plan_feature_for('/uklid'));
        $this->assertNull(plan_feature_for('/hotovo/' . str_repeat('a', 40)), 'stránka z QR kontroluje edici sama (bez přesměrování na přihlášení)');
        $this->assertSame('standard', PLAN_FEATURES['cinnosti'][0]);
        // Fotka k potvrzení jen pro správce.
        $this->assertMatchesRegularExpression("~'/admin/cinnosti/foto/\(\\\\d\+\)', function \(int \\\$cid\) \{\s+require_admin\(\);~", $r);
    }

    public function testPhotoIsReencodedWithoutExif(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD není k dispozici');
        }
        $t = $this->task();
        cin_pin_set($this->sid, '4821');
        $img = imagecreatetruecolor(400, 300);
        $tmp = tempnam(sys_get_temp_dir(), 'cin');
        imagejpeg($img, $tmp);
        // Do JPEG vložíme blok EXIF s „GPS“ – po zpracování nesmí zůstat.
        $data = (string) file_get_contents($tmp);
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\0GPS-Brno";
        file_put_contents($tmp, substr($data, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($data, 2));
        $r = cin_confirm($t, '4821', '', $tmp, '203.0.113.9');
        @unlink($tmp);
        $this->assertTrue($r['ok']);
        $c = one('SELECT * FROM cin_confirms WHERE task_id = ?', [$t['id']]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.jpg$/', $c['photo']);
        $saved = (string) file_get_contents(cin_photo_dir() . '/' . $c['photo']);
        $this->assertStringNotContainsString('GPS-Brno', $saved);
        cin_delete((int) $t['id']);
        $this->assertFileDoesNotExist(cin_photo_dir() . '/' . $c['photo'], 'smazáním činnosti zmizí i fotky');
    }

    /** Funkce je pro jakéhokoli dodavatele, ne jen úklid – názvy v menu to musí říkat. */
    public function testNamesAreForAnySupplier(): void
    {
        $this->assertSame('Práce dodavatelů (QR)', $GLOBALS['EXT_ADMIN_NAV']['/admin/cinnosti'][0]);
        $this->assertSame('Práce v domě', $GLOBALS['EXT_RESIDENT_NAV']['/uklid'][0]);
        $this->assertStringNotContainsString('Úklid', PLAN_FEATURES['cinnosti'][1]);
    }
}
