<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Samoodečet obyvatele: poslední známý stav, potvrzení nižšího stavu a smazání vlastního dnešního odečtu (12/2026). */
final class ReadingSelfTest extends TestCase
{
    private string $meter;
    private int $unit;
    private array $user;

    protected function setUp(): void
    {
        parent::setUp();
        meters_ready();
        $this->meter = 'S-' . bin2hex(random_bytes(4));
        $this->user = $this->loginAs('resident');
        $this->unit = (int) val("SELECT id FROM units WHERE entrance = 'B' AND number = '4'");
        q("DELETE FROM readings WHERE unit_id = ? AND kind IN ('sv', 'itn', 'plyn')", [$this->unit]);
    }

    protected function tearDown(): void
    {
        q("DELETE FROM readings WHERE unit_id = ? AND kind IN ('sv', 'itn', 'plyn')", [$this->unit]);
        q("DELETE FROM reading_history WHERE unit_id = ? AND kind IN ('sv', 'itn', 'plyn')", [$this->unit]);
        $_POST = [];
        parent::tearDown();
    }

    private function reading(float $amount, string $date, array $more = []): int
    {
        $r = $more + ['kind' => 'sv', 'meter_no' => '', 'user_id' => null, 'source' => 'manual', 'created_at' => date('Y-m-d H:i:s')];
        q('INSERT INTO readings (unit_id, kind, meter_no, amount, read_date, user_id, note, source, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$this->unit, $r['kind'], $r['meter_no'], $amount, $date, $r['user_id'], '', $r['source'], $r['created_at']]);
        return (int) val('SELECT MAX(id) FROM readings');
    }

    private static function ago(int $days): string
    {
        return date('Y-m-d', strtotime("-$days days"));
    }

    private function view(array $data): string
    {
        extract($data + ['units' => [$this->unit => 'B/4'], 'remote' => [], 'manualKinds' => ['sv' => 'Studená voda'], 'rows' => [], 'errors' => [], 'monthly' => [], 'overview' => []]);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/readings.php';
        return (string) ob_get_clean();
    }

    public function testLowerReadingIsReportedWithPreviousValue(): void
    {
        $this->reading(300, self::ago(60));
        $this->reading(312.4, self::ago(30));
        $prev = reading_lower_than($this->unit, 'sv', '', 100.0, date('Y-m-d'));
        $this->assertNotNull($prev, 'nahlášená chyba: 100 po 312,4 se nesmí uložit bez dotazu');
        $this->assertEqualsWithDelta(312.4, (float) $prev['amount'], 1e-9);
        $this->assertSame(self::ago(30), $prev['read_date']);
        $this->assertNull(reading_lower_than($this->unit, 'sv', '', 312.4, date('Y-m-d')), 'stejný stav je v pořádku');
        $this->assertNull(reading_lower_than($this->unit, 'sv', '', 320.0, date('Y-m-d')));
        $this->assertNull(reading_lower_than($this->unit, 'sv', '', 305.0, self::ago(45)), 'doplněný starší odečet se porovnává s tehdejším stavem');
        $this->assertNotNull(reading_lower_than($this->unit, 'sv', '', 290.0, self::ago(45)));
        $this->assertNull(reading_lower_than($this->unit, 'plyn', '', 1.0, date('Y-m-d')), 'první odečet měřidla');
    }

    public function testIndicatorsAndOtherMetersAreNotCompared(): void
    {
        $this->reading(800, self::ago(30), ['kind' => 'itn']);
        $this->assertFalse(reading_cumulative('itn'));
        $this->assertTrue(reading_cumulative('sv'));
        $this->assertNull(reading_lower_than($this->unit, 'itn', '', 5.0, date('Y-m-d')), 'indikátory topení se po odečtu nulují');
        // Dvě měřidla téhož druhu: se známým číslem se porovnává jen s tímtéž měřidlem.
        $this->reading(500, self::ago(20), ['meter_no' => $this->meter . 'A']);
        $this->reading(40, self::ago(10), ['meter_no' => $this->meter . 'B']);
        $this->assertNull(reading_lower_than($this->unit, 'sv', $this->meter . 'B', 45.0, date('Y-m-d')));
        $this->assertNotNull(reading_lower_than($this->unit, 'sv', $this->meter . 'A', 45.0, date('Y-m-d')));
        // Nové (vyměněné) měřidlo s dosud neznámým číslem: dotaz přijde, obyvatel ho potvrdí.
        $this->assertNotNull(reading_lower_than($this->unit, 'sv', $this->meter . 'C', 0.5, date('Y-m-d')));
    }

    public function testLastKnownReadingPerMeter(): void
    {
        $this->reading(300, self::ago(60));
        $this->reading(312.4, self::ago(30));
        $this->reading(77, self::ago(5), ['meter_no' => $this->meter]);
        $this->reading(9, self::ago(900), ['kind' => 'plyn']);
        $last = readings_last_known([$this->unit], ['sv', 'plyn']);
        $this->assertCount(2, $last, 'dva vodoměry; plynoměr bez odečtu za dva roky se neuvádí');
        $byMeter = array_column($last, null, 'meter_no');
        $this->assertEqualsWithDelta(312.4, (float) $byMeter['']['amount'], 1e-9);
        $this->assertSame(self::ago(30), $byMeter['']['read_date']);
        $this->assertEqualsWithDelta(77.0, (float) $byMeter[$this->meter]['amount'], 1e-9);
        $this->assertSame([], readings_last_known([$this->unit], ['el']));
        $this->assertSame([], readings_last_known([], ['sv']));
        $this->assertSame([], readings_last_known([$this->unit], []));
    }

    public function testFormShowsLastReadingAndAsksBeforeSavingLowerOne(): void
    {
        $this->reading(312.4, self::ago(30));
        $_POST = ['unit_id' => (string) $this->unit, 'kind' => 'sv', 'amount' => '100', 'read_date' => date('Y-m-d')];
        $html = $this->view(['lastKnown' => readings_last_known([$this->unit], ['sv']), 'lower' => null]);
        $this->assertStringContainsString('Poslední známý stav', $html);
        $this->assertStringContainsString('<strong>312,4</strong> m³ <span>k ' . cz_date(self::ago(30)) . '</span>', $html);
        $this->assertStringNotContainsString('confirm_lower', $html, 'bez nižšího stavu se na nic neptá');

        $html = $this->view(['lastKnown' => [], 'lower' => reading_lower_than($this->unit, 'sv', '', 100.0, date('Y-m-d'))]);
        $this->assertStringContainsString('Minule bylo 312,4 (' . cz_date(self::ago(30)) . '). Opravdu je stav nižší?', $html);
        $this->assertStringContainsString('<input type="checkbox" name="confirm_lower" value="1">', $html);
        $this->assertStringContainsString('name="amount" id="reading-amount" inputmode="decimal" value="100"', $html, 'zadaná hodnota zůstává');
        $this->assertStringContainsString('<option value="' . $this->unit . '" selected>', $html, 'zvolená jednotka zůstává');
        $this->assertStringNotContainsString('Poslední známý stav', $html);

        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString("if (!\$errors && post('confirm_lower') !== '1') {", $src, 'bez potvrzení se nižší stav kontroluje');
        $this->assertStringContainsString('if (!$errors && !$lower) {', $src, 'ukládá se jen bez dotazu nebo po potvrzení');
        $this->assertStringContainsString("'lower' => \$lower, 'lastKnown' => \$self ? readings_last_known(\$mine, array_keys(\$manualKinds)) : []", $src);
    }

    public function testOnlyOwnManualReadingFromTodayCanBeDeleted(): void
    {
        $me = (int) $this->user['id'];
        $other = (int) val('SELECT id FROM users WHERE id <> ? ORDER BY id LIMIT 1', [$me]);
        $base = ['user_id' => $me, 'source' => 'manual', 'created_at' => date('Y-m-d') . ' 08:00:00'];
        $this->assertTrue(reading_own_deletable($base, $me));
        $this->assertFalse(reading_own_deletable(['created_at' => self::ago(1) . ' 23:59:59'] + $base, $me), 'včerejší už ne');
        $this->assertFalse(reading_own_deletable(['user_id' => null] + $base, $me), 'odečet zapsaný správcem');
        $this->assertFalse(reading_own_deletable(['user_id' => $other] + $base, $me), 'cizí odečet');
        $this->assertFalse(reading_own_deletable(['source' => 'api'] + $base, $me), 'dálkový odečet');
        $this->assertFalse(reading_own_deletable(['source' => 'import'] + $base, $me), 'import od odečtové firmy');
        $this->assertFalse(reading_own_deletable($base, 0));

        $old = $this->reading(310, self::ago(30), ['user_id' => $me, 'created_at' => self::ago(30) . ' 10:00:00']);
        $admin = $this->reading(311, self::ago(2));
        $api = $this->reading(312, self::ago(1), ['source' => 'api']);
        $foreign = $this->reading(313, date('Y-m-d'), ['user_id' => $other]);
        foreach ([$old, $admin, $api, $foreign, 0] as $id) {
            $this->assertFalse(reading_delete_own($id, $me));
        }
        $this->assertSame(4, (int) val("SELECT COUNT(*) FROM readings WHERE unit_id = ? AND kind = 'sv'", [$this->unit]));
        $this->assertSame(0, (int) val("SELECT COUNT(*) FROM reading_history WHERE unit_id = ? AND kind = 'sv'", [$this->unit]));
    }

    public function testDeletingOwnReadingKeepsHistoryAndAudit(): void
    {
        $me = (int) $this->user['id'];
        $id = $this->reading(100, date('Y-m-d'), ['user_id' => $me]);
        $auditFrom = (int) val('SELECT COALESCE(MAX(id), 0) FROM audit_log');
        $this->assertTrue(reading_delete_own($id, $me));
        $this->assertNull(one('SELECT id FROM readings WHERE id = ?', [$id]));
        $h = one('SELECT * FROM reading_history WHERE reading_id = ?', [$id]);
        $this->assertEqualsWithDelta(100.0, (float) $h['old_amount'], 1e-9, 'původní hodnota je dohledatelná');
        $this->assertNull($h['new_amount']);
        $this->assertSame('deleted', $h['new_source']);
        $this->assertSame($me, (int) $h['user_id']);
        $a = one('SELECT * FROM audit_log WHERE id > ? ORDER BY id DESC LIMIT 1', [$auditFrom]);
        $this->assertSame('Smazání vlastního odečtu', $a['action']);
        $this->assertStringContainsString('stav 100', $a['detail']);
        $this->assertFalse(reading_delete_own($id, $me), 'podruhé už není co mazat');
    }

    public function testListOffersDeleteOnlyForOwnTodayReading(): void
    {
        $me = (int) $this->user['id'];
        $mine = $this->reading(100, date('Y-m-d'), ['user_id' => $me]);
        $admin = $this->reading(90, self::ago(3));
        $rows = all("SELECT r.*, u.name author FROM readings r LEFT JOIN users u ON u.id = r.user_id WHERE r.unit_id = ? AND r.kind = 'sv' ORDER BY r.id", [$this->unit]);
        $html = $this->view(['rows' => $rows]);
        $this->assertStringContainsString('/odecty/' . $mine . '/smazat', $html);
        $this->assertStringContainsString('data-confirm="Smazat tento odečet?"', $html);
        $this->assertStringNotContainsString('/odecty/' . $admin . '/smazat', $html);
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString("\$route('POST', '/odecty/(\\d+)/smazat'", $src);
        $this->assertStringContainsString('reading_delete_own($id, (int) $u[\'id\'])', $src);
        // Odečet zadaný obyvatelem nese čas zadání z PHP (ne z databáze), aby „dnes“ sedělo s časovým pásmem webu.
        $this->assertStringContainsString("mb_substr(post('note'), 0, 255), date('Y-m-d H:i:s')]", $src);
    }
}
