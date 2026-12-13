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
    private array $settlements = [];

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
        foreach ($this->settlements as $sid) {
            foreach (all('SELECT filename FROM modf_settlement_items WHERE settlement_id = ?', [$sid]) as $f) {
                @unlink(UPLOAD_DIR . '/' . basename((string) $f['filename']));
            }
            q('DELETE FROM modf_settlement_items WHERE settlement_id = ?', [$sid]);
            q('DELETE FROM modf_settlements WHERE id = ?', [$sid]);
        }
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

    /** Uložený soubor, jak ho vrací store_upload(). */
    private function stored(string $orig): array
    {
        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name, "%PDF-1.4\n%test\n");
        return [$name, $orig, 15];
    }

    private function settlement(string $title, string $from, string $to): int
    {
        [$d, $err] = modf_settlement_validate(['title' => $title, 'period_from' => $from, 'period_to' => $to]);
        $this->assertSame([], $err);
        return $this->settlements[] = modf_settlement_save($d);
    }

    /** Vlastník s doručeným vyúčtováním ho v přehledu má – s odkazem na stránku Moje vyúčtování; cizí ani nedoručené ne. */
    /** Vyúčtování se v Mém bytě nabízí jen v edici, která ho má (stránka /vyuctovani je jinak zamčená). */
    public function testStatementBlockIsGatedByEdition(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/mujbyt_lib.php');
        $this->assertStringContainsString("function_exists('modf_items_for_user') && plan_has('vyuctovani')", $src);
    }

    public function testOwnerWithDeliveredStatementSeesOnlyHisOwn(): void
    {
        $other = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.active = 1 AND u.id <> ?
            AND uu.unit_id NOT IN (SELECT unit_id FROM user_units WHERE user_id = ?)
            AND u.id NOT IN (SELECT user_id FROM user_units WHERE unit_id IN (SELECT unit_id FROM user_units WHERE user_id = ?)) ORDER BY u.id LIMIT 1",
            [$this->owner['id'], $this->owner['id'], $this->owner['id']]);
        $this->assertNotNull($other, 'Ukázkový dům má druhého vlastníka s jinou jednotkou.');
        $otherUnit = (int) val('SELECT unit_id FROM user_units WHERE user_id = ? ORDER BY unit_id LIMIT 1', [$other['id']]);
        $this->assertNotSame($this->unit, $otherUnit);

        // Vlastní doručené vyúčtování (ve stejném vyúčtování je i soubor druhého vlastníka), cizí vyúčtování a novější koncept.
        $own = $this->settlement('Vyúčtování MB vlastní', '2026-01-01', '2026-06-30');
        $mine = modf_settlement_add_file($own, $this->stored('moje.pdf'), $this->unit);
        $foreign = modf_settlement_add_file($own, $this->stored('souseda.pdf'), $otherUnit);
        $cizi = $this->settlement('Vyúčtování MB cizí', '2026-01-01', '2026-07-31');
        $foreign2 = modf_settlement_add_file($cizi, $this->stored('souseda2.pdf'), $otherUnit);
        $draft = $this->settlement('Vyúčtování MB koncept', '2026-01-01', '2026-09-30');
        $pending = modf_settlement_add_file($draft, $this->stored('koncept.pdf'), $this->unit);
        $before = (int) ($this->row(mujbyt_data($this->owner))['statement']['id'] ?? 0);
        $this->assertNotContains($before, [(int) $mine['id'], (int) $pending['id']], 'před zveřejněním se vyúčtování neukazuje');
        $this->assertSame(2, modf_settlement_publish($own, '2026-07-15', '2026-12-01'));
        $this->assertSame(1, modf_settlement_publish($cizi, '2026-08-15', '2026-12-01'));

        $rows = mujbyt_data($this->owner);
        $st = $this->row($rows)['statement'];
        $this->assertNotNull($st, 'doručené vyúčtování je v přehledu');
        $this->assertSame((int) $mine['id'], (int) $st['id'], 'nejnovější doručené vyúčtování jednotky – koncept se nepočítá');
        $this->assertSame('Vyúčtování MB vlastní', $st['title']);
        $this->assertSame('2026-07-15', $st['delivered_on']);

        $html = $this->view(['rows' => $rows, 'tickets' => null]);
        $this->assertStringContainsString('<h3>Vyúčtování</h3>', $html);
        $this->assertStringContainsString('<p>Vyúčtování MB vlastní</p>', $html);
        $this->assertStringContainsString('<a href="' . url('/vyuctovani') . '#v' . (int) $mine['id'] . '">Otevřít vyúčtování</a>', $html);
        $this->assertSame(1, substr_count($html, 'Otevřít vyúčtování'), 'jeden odkaz – jen na vlastní vyúčtování');
        $this->assertStringNotContainsString('Vyúčtování MB cizí', $html);
        $this->assertStringNotContainsString('Vyúčtování MB koncept', $html);
        foreach ([$foreign, $foreign2, $pending] as $it) {
            $this->assertStringNotContainsString('#v' . (int) $it['id'] . '"', $html);
        }
        foreach ($rows as $r) {
            $this->assertNotSame($otherUnit, (int) $r['unit']['id']);
            $this->assertNotContains((int) ($r['statement']['id'] ?? 0), [(int) $foreign['id'], (int) $foreign2['id']]);
        }

        // Druhý vlastník vidí své (novější je to „cizí“), ne vyúčtování první jednotky.
        $otherRows = mujbyt_data($other);
        $otherHtml = $this->view(['rows' => $otherRows, 'tickets' => null]);
        $this->assertStringContainsString('#v' . (int) $foreign2['id'] . '">Otevřít vyúčtování</a>', $otherHtml);
        $this->assertStringNotContainsString('#v' . (int) $mine['id'] . '"', $otherHtml);
        $this->assertStringNotContainsString('Vyúčtování MB vlastní', $otherHtml);

        // Nájemník téže jednotky vyúčtování nedostane (je jen pro vlastníky).
        $this->assertNull($this->row(mujbyt_data(['kind' => 'tenant'] + $this->owner))['statement']);
    }
}
