<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kolize rezervací: stejná kontrola pro obyvatele i pro formulář správce (app/extra_lib.php, 12/2026). */
final class ReservationConflictTest extends TestCase
{
    private int $resource;
    private int $other;
    private array $user;
    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        q('INSERT INTO resources (name, note, active) VALUES (?,?,1)', ['Test kolize – sušárna', '']);
        $this->resource = (int) val("SELECT id FROM resources WHERE name = 'Test kolize – sušárna'");
        q('INSERT INTO resources (name, note, active) VALUES (?,?,1)', ['Test kolize – vozík', '']);
        $this->other = (int) val("SELECT id FROM resources WHERE name = 'Test kolize – vozík'");
        $this->user = one("SELECT * FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1");
        $this->day = date('Y-m-d', strtotime('+3 days'));
    }

    protected function tearDown(): void
    {
        q("DELETE FROM reservations WHERE resource_id IN (SELECT id FROM resources WHERE name LIKE 'Test kolize%')");
        q("DELETE FROM resources WHERE name LIKE 'Test kolize%'");
        parent::tearDown();
    }

    private function reserve(string $from, string $to, ?string $day = null, ?int $resource = null): int
    {
        q('INSERT INTO reservations (resource_id, user_id, res_date, time_from, time_to, note) VALUES (?,?,?,?,?,?)', [$resource ?? $this->resource, $this->user['id'], $day ?? $this->day, $from, $to, '']);
        return (int) val('SELECT MAX(id) FROM reservations');
    }

    public function testOverlapIsFoundWithTimeAndAuthor(): void
    {
        $id = $this->reserve('10:00', '12:00');
        $c = reservation_conflict($this->resource, $this->day, '11:00', '13:00');
        $this->assertNotNull($c, 'nahlášená chyba: 10–12 a 11–13 se překrývají');
        $this->assertSame($id, (int) $c['id']);
        $text = reservation_conflict_text($c);
        $this->assertStringContainsString('10:00–12:00', $text);
        $this->assertStringContainsString(cz_date($this->day), $text);
        $this->assertStringContainsString($this->user['name'], $text, 'chyba říká, kdo má prostor rezervovaný');
        foreach ([['09:00', '10:30'], ['10:30', '11:00'], ['09:00', '13:00'], ['10:00', '12:00']] as [$from, $to]) {
            $this->assertNotNull(reservation_conflict($this->resource, $this->day, $from, $to), $from . '–' . $to);
        }
    }

    public function testNoConflictNextToItOnOtherDayOrOtherResource(): void
    {
        $this->reserve('10:00', '12:00');
        $this->assertNull(reservation_conflict($this->resource, $this->day, '12:00', '13:00'), 'navazující rezervace se nepřekrývá');
        $this->assertNull(reservation_conflict($this->resource, $this->day, '08:00', '10:00'));
        $this->assertNull(reservation_conflict($this->resource, date('Y-m-d', strtotime($this->day . ' +1 day')), '10:00', '12:00'));
        $this->assertNull(reservation_conflict($this->other, $this->day, '10:00', '12:00'));
    }

    public function testEditedReservationDoesNotCollideWithItself(): void
    {
        $id = $this->reserve('10:00', '12:00');
        $this->assertNull(reservation_conflict($this->resource, $this->day, '10:30', '12:30', $id), 'úprava vlastního času');
        $second = $this->reserve('13:00', '14:00');
        $c = reservation_conflict($this->resource, $this->day, '11:00', '13:30', $second);
        $this->assertSame($id, (int) $c['id'], 'posun přes jinou rezervaci se stále zachytí');
    }

    public function testAdminFormAndResidentPageUseTheSameCheck(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString('reservation_conflict($rid, $d, $from, $to)', $src, 'obyvatel');
        $this->assertStringContainsString("\$slug === 'rezervace' && !\$errors && (\$clash = reservation_conflict((int) \$data['resource_id'], \$data['res_date'], \$data['time_from'], \$data['time_to'], \$id))", $src, 'správce');
        // Kontrola je před uložením: po chybě se neukládá a formulář dostane zadané hodnoty zpět.
        $check = strpos($src, 'reservation_conflict_text($clash)');
        $save = strpos($src, '$cols = array_keys($data);');
        $this->assertTrue($check !== false && $save !== false && $check < $save);
        $this->assertStringContainsString('$row = array_merge($row, $data);', $src);
    }
}
