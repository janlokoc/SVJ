<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Můj byt (návrh 34): přehled obyvatele za jeho jednotku se stejnými pravidly viditelnosti jako jednotlivé stránky. */
final class MujBytTest extends TestCase
{
    private array $owner;
    private int $unit;
    private string $hidden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $this->unit = (int) val('SELECT unit_id FROM user_units WHERE user_id = ? ORDER BY unit_id LIMIT 1', [$this->owner['id']]);
        $this->hidden = setting('hidden_features');
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$this->unit]);
        q("INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?, 3200, -1500, '1201', ?, '')", [$this->unit, date('Y-m-d')]);
        q("DELETE FROM readings WHERE unit_id = ? AND meter_no = 'TEST-MB'", [$this->unit]);
        q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (?, 'sv', 'TEST-MB', 10.5, '2026-10-31'), (?, 'sv', 'TEST-MB', 12.25, '2026-11-30')", [$this->unit, $this->unit]);
    }

    protected function tearDown(): void
    {
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$this->unit]);
        q("DELETE FROM readings WHERE unit_id = ? AND meter_no = 'TEST-MB'", [$this->unit]);
        $this->set($this->hidden);
        parent::tearDown();
    }

    private function set(string $v): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('hidden_features', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$v]);
        setting('__reset');
    }

    private function view(array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/mujbyt/page.php';
        return (string) ob_get_clean();
    }

    private function row(array $rows): array
    {
        foreach ($rows as $r) {
            if ((int) $r['unit']['id'] === $this->unit) {
                return $r;
            }
        }
        $this->fail('jednotka vlastníka v přehledu chybí');
    }

    public function testOwnerSeesOwnUnitOnly(): void
    {
        $rows = mujbyt_data($this->owner);
        $mine = array_map('intval', user_unit_ids((int) $this->owner['id']));
        $this->assertSame($mine, array_values(array_intersect($mine, array_map(fn($r) => (int) $r['unit']['id'], $rows))));
        $this->assertCount(count($mine), $rows, 'jen jednotky přihlášeného');
        $r = $this->row($rows);
        if ($r['payOn']) {
            $this->assertSame(3200.0, $r['account']['prescribed']);
            $this->assertLessThanOrEqual(-1500.0 + 0.001 + (float) (bank_paid_since()[$this->unit] ?? 0), $r['account']['balance']);
        }
        $sv = array_values(array_filter($r['readings'], fn($x) => $x['kind'] === 'sv'));
        $this->assertCount(1, $sv, 'u každého měřidla jen poslední odečet');
        $this->assertGreaterThanOrEqual('2026-11-30', $sv[0]['read_date']);

        $html = $this->view(['rows' => $rows, 'tickets' => 2]);
        $this->assertStringContainsString(e(unit_name($r['unit'])), $html);
        $this->assertStringContainsString(url('/odecty'), $html);
        $this->assertStringContainsString('otevřená hlášení:', $html);
        if ($r['payOn']) {
            $this->assertStringContainsString('Zaplatit QR kódem', $html);
        }

        // Jiný obyvatel bez jednotky nevidí nic.
        $this->assertSame([], mujbyt_data(['id' => 999999, 'kind' => 'owner']));
        $this->assertStringContainsString('není přiřazena žádná jednotka', $this->view(['rows' => [], 'tickets' => null]));
    }

    public function testHiddenSectionsStayHidden(): void
    {
        $this->set('platby,odecty');
        $r = $this->row(mujbyt_data($this->owner));
        $this->assertFalse($r['payOn']);
        $this->assertNull($r['account'], 'vypnutá sekce Platby se neukáže ani tady');
        $this->assertSame([], $r['readings']);
        $html = $this->view(['rows' => [$r], 'tickets' => null]);
        $this->assertStringNotContainsString(url('/platby'), $html);
        $this->assertStringNotContainsString(url('/odecty'), $html);

        // Vyúčtování je jen pro vlastníky – nájemník ho v přehledu nemá.
        $tenant = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.active = 1 ORDER BY u.id LIMIT 1");
        if ($tenant) {
            foreach (mujbyt_data($tenant) as $tr) {
                $this->assertNull($tr['statement']);
            }
        }
        $this->assertSame('Můj byt', $GLOBALS['EXT_RESIDENT_NAV']['/muj-byt'][0]);
        $this->assertStringContainsString('require_login()', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_mujbyt.php'));
    }
}
