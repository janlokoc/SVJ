<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Neobvyklá spotřeba vody z dálkových odečtů (app/ext/spotreba_lib.php): pravidlo (násobek mediánu + nejmenší denní
 * spotřeba), denní i měsíční odečty, upozornění vlastníkovi jen s účtem a souhlasem, správcům vždy, každé jen jednou,
 * nastavení a vypnutí. Data jsou smyšlená.
 */
final class SpotrebaTest extends TestCase
{
    private int $unit = 0;
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        spot_ready();
        q('DELETE FROM spot_alerts');
        foreach (array_keys(SPOT_DEFAULTS) as $k) {
            q('DELETE FROM settings WHERE `key` = ?', [$k]);
        }
        setting('__reset');
        q("INSERT INTO units (entrance, number, floor) VALUES ('B', ?, '2')", ['S' . bin2hex(random_bytes(2))]);
        $this->unit = (int) db()->lastInsertId();
    }

    protected function tearDown(): void
    {
        q('DELETE FROM readings WHERE unit_id = ?', [$this->unit]);
        q('DELETE FROM spot_alerts');
        foreach ($this->users as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q('DELETE FROM units WHERE id = ?', [$this->unit]);
        foreach (array_keys(SPOT_DEFAULTS) as $k) {
            q('DELETE FROM settings WHERE `key` = ?', [$k]);
        }
        setting('__reset');
    }

    private function user(string $kind, int $notify = 1, string $hash = 'x'): string
    {
        $email = 'spot-' . bin2hex(random_bytes(4)) . '@example.cz';
        q("INSERT INTO users (email, name, password_hash, role, kind, email_notify) VALUES (?, 'Petr Kapka', ?, 'resident', ?, ?)", [$email, $hash, $kind, $notify]);
        $id = (int) db()->lastInsertId();
        $this->users[] = $id;
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $this->unit]);
        return $email;
    }
    /** Denní odečty studené vody: $uses = spotřeba v jednotlivých dnech (m³), poslední den = $end. */
    private function daily(array $uses, string $end, string $kind = 'sv'): void
    {
        $amount = 100.0;
        $day = date('Y-m-d', strtotime($end . ' -' . count($uses) . ' days'));
        q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date, note) VALUES (?, ?, 'V-77', ?, ?, '')", [$this->unit, $kind, $amount, $day]);
        foreach ($uses as $u) {
            $amount += $u;
            $day = date('Y-m-d', strtotime($day . ' +1 day'));
            q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date, note) VALUES (?, ?, 'V-77', ?, ?, '')", [$this->unit, $kind, $amount, $day]);
        }
    }

    /** Upozornění jen pro jednotku testu (ukázková data domu se do výsledku nepočítají). */
    private function mine(array $found): array
    {
        return array_values(array_filter($found, fn($f) => $f['unit_id'] === $this->unit));
    }

    public function testRuleOnIntervals(): void
    {
        $rows = fn(array $pairs) => array_map(fn($p) => ['read_date' => $p[0], 'amount' => $p[1]], $pairs);
        $normal = [['2026-11-01', 10], ['2026-11-02', 10.2], ['2026-11-03', 10.4], ['2026-11-04', 10.55], ['2026-11-05', 10.75]];
        $this->assertSame(0.2, round(spot_median([0.2, 0.15, 0.2, 0.25]), 3));
        $this->assertNull(spot_check($rows($normal), 3, 0.3), 'obvyklá spotřeba');
        $leak = [...$normal, ['2026-11-06', 11.75]];
        $a = spot_check($rows($leak), 3, 0.3);
        $this->assertNotNull($a, '1 m³ za den proti obvyklým 0,2 m³');
        $this->assertSame('2026-11-06', $a['to']);
        $this->assertEqualsWithDelta(1.0, $a['rate'], 1e-9);
        $this->assertEqualsWithDelta(0.2, $a['median'], 1e-9);
        $this->assertNull(spot_check($rows($leak), 6, 0.3), 'vyšší násobek: neohlásí');
        $this->assertNull(spot_check($rows($leak), 3, 1.5), 'vyšší nejmenší spotřeba: neohlásí');
        $this->assertNull(spot_check($rows([['2026-11-01', 1], ['2026-11-02', 1], ['2026-11-03', 9]]), 3, 0.3), 'málo dat');
        // Prázdný byt (medián 0) a trvalý průtok 0,4 m³ za den.
        $empty = [['2026-11-01', 5], ['2026-11-02', 5], ['2026-11-03', 5], ['2026-11-04', 5], ['2026-11-05', 5.4]];
        $this->assertNotNull(spot_check($rows($empty), 3, 0.3));
        // Výměna vodoměru (pokles stavu) není spotřeba.
        $swap = [...$normal, ['2026-11-06', 0.1]];
        $this->assertNull(spot_check($rows($swap), 3, 0.3));
        // Měsíční odečty: porovnání s posledními 6 měsíci (30 dní by nestačilo).
        $monthly = [['2026-04-30', 100], ['2026-05-31', 106], ['2026-06-30', 112], ['2026-07-31', 118], ['2026-08-31', 124], ['2026-09-30', 130], ['2026-10-31', 166]];
        $m = spot_check($rows($monthly), 3, 0.3);
        $this->assertNotNull($m, '36 m³ za měsíc proti obvyklým 6 m³');
        $this->assertSame('2026-10-01', date('Y-m-d', strtotime($m['from'] . ' +1 day')));
    }

    public function testOwnerWithConsentAndAdminsAreNotifiedOnce(): void
    {
        $today = date('Y-m-d');
        $owner = $this->user('owner');
        $noConsent = $this->user('owner', 0);
        $tenant = $this->user('tenant');
        $invited = $this->user('owner', 1, NO_PASSWORD);
        $this->daily([0.2, 0.18, 0.22, 0.2, 0.19, 0.21, 1.4], $today);
        $found = $this->mine(spot_scan($today));
        $this->assertCount(1, $found);
        $this->assertSame(1, $found[0]['owners']);
        $to = array_column($this->mails(), 'to');
        $this->assertContains($owner, $to);
        $this->assertNotContains($noConsent, $to, 'bez souhlasu s upozorněními ne');
        $this->assertNotContains($tenant, $to, 'nájemník ne (upozornění je pro vlastníka)');
        $this->assertNotContains($invited, $to, 'bez účtu (nepřijatá pozvánka) ne');
        foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
            $this->assertContains($a['email'], $to, 'správci vždy');
        }
        $ownerMail = array_values(array_filter($this->mails(), fn($m) => $m['to'] === $owner))[0];
        $body = quoted_printable_decode($ownerMail['body']);
        $this->assertStringContainsString('1,4 m³ za den', str_replace("\u{a0}", ' ', $body));
        $this->assertStringContainsString('V-77', $body);
        $this->assertSame([], $this->mine(spot_scan($today)), 'stejný úsek jen jednou');
        $row = spot_recent(1)[0];
        $this->assertSame($this->unit, (int) $row['unit_id']);
        $this->assertSame(1, (int) $row['owners']);
    }

    public function testSettingsAndSwitchOff(): void
    {
        $this->assertSame(['on' => true, 'factor' => 3.0, 'min' => 0.3, 'owner' => true], spot_settings(), 'výchozí pravidlo');
        $this->assertNotNull(spot_settings_save(['on' => '1', 'factor' => '1', 'min' => '0,3']));
        $this->assertNotNull(spot_settings_save(['on' => '1', 'factor' => '3', 'min' => '-1']));
        $this->assertNull(spot_settings_save(['on' => '1', 'factor' => '4,5', 'min' => '0,5']));
        $this->assertSame(['on' => true, 'factor' => 4.5, 'min' => 0.5, 'owner' => false], spot_settings());
        $owner = $this->user('owner');
        $this->daily([0.2, 0.2, 0.2, 0.2, 0.2, 0.2, 1.4], date('Y-m-d'));
        $found = $this->mine(spot_scan());
        $this->assertCount(1, $found);
        $this->assertNotContains($owner, array_column($this->mails(), 'to'), 'upozorňování vlastníků vypnuté');
        q('DELETE FROM spot_alerts');
        $this->assertNull(spot_settings_save(['factor' => '3', 'min' => '0,3']));
        $this->assertFalse(spot_settings()['on']);
        $this->assertSame([], spot_scan(), 'vypnuté hlídání nic neposílá');
    }

    public function testOldDataAndOtherMetersIgnored(): void
    {
        $this->daily([0.2, 0.2, 0.2, 0.2, 0.2, 0.2, 1.4], date('Y-m-d', strtotime('-20 days')));
        $this->assertSame([], $this->mine(spot_scan()), 'odečty starší než 7 dní se už nehlásí');
        q('DELETE FROM readings WHERE unit_id = ?', [$this->unit]);
        $this->daily([2, 2, 2, 2, 2, 2, 30], date('Y-m-d'), 'teplo');
        $this->assertSame([], $this->mine(spot_scan()), 'jen vodoměry');
    }

    public function testWiring(): void
    {
        $this->assertContains('spot_daily', $GLOBALS['EXT_DAILY']);
        $this->assertSame('odecty', plan_feature_for('/admin/odecty/upozorneni'), 'nastavení patří k funkci Odečty (Standard)');
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/spotreba/admin.php');
        $this->assertStringContainsString('medián', $v, 'pravidlo je popsané na obrazovce');
        $list = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/crud_list.php');
        $this->assertStringContainsString("url('/admin/odecty/upozorneni')", $list, 'odkaz z Odečtů');
    }
}
