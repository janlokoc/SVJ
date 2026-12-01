<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #11: doklad o doručení měsíční informace o spotřebě – kdo dostal upozornění a kdo si informaci otevřel. */
final class MeterNoticeProofTest extends TestCase
{
    public function testLogViewAndProtocol(): void
    {
        mnotice_ready();
        $unit = one('SELECT * FROM units ORDER BY id LIMIT 1');
        $user = one('SELECT * FROM users ORDER BY id LIMIT 1');
        $ym = '2031-01';
        q('DELETE FROM meter_notice_log WHERE ym = ?', [$ym]);
        q('DELETE FROM meter_notice_view WHERE ym = ?', [$ym]);
        q("INSERT INTO readings (unit_id, kind, meter_no, read_date, amount, source) VALUES (?, 'tv', 'T1', '2031-01-31', 10, 'api')", [$unit['id']]);
        try {
            $rows = mnotice_protocol($ym);
            $mine = array_values(array_filter($rows, fn($r) => (int) $r['unit']['id'] === (int) $unit['id']))[0];
            $this->assertFalse($mine['delivered']);
            mnotice_log($ym, (int) $user['id'], 'test@example.test', [(int) $unit['id']], true);
            mnotice_viewed((int) $user['id'], '2031-02-06 10:00:00');
            mnotice_viewed((int) $user['id'], '2031-02-09 10:00:00');
            $mine = array_values(array_filter(mnotice_protocol($ym), fn($r) => (int) $r['unit']['id'] === (int) $unit['id']))[0];
            $this->assertTrue($mine['delivered']);
            $this->assertSame('2031-02-06 10:00:00', $mine['recipients'][0]['viewed_at'], 'platí první otevření');
            $title = 'x';
            $rows = mnotice_protocol($ym);
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/doruceni/protocol.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('test@example.test', $html);
            $this->assertStringContainsString('§ 8a', $html);
        } finally {
            q("DELETE FROM readings WHERE read_date = '2031-01-31' AND meter_no = 'T1'");
            q('DELETE FROM meter_notice_log WHERE ym = ?', [$ym]);
            q('DELETE FROM meter_notice_view WHERE ym = ?', [$ym]);
        }
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('mnotice_log($ym', (string) file_get_contents($root . '/app/meters_lib.php'));
        $this->assertStringContainsString('mnotice_viewed((int) $u[\'id\'])', (string) file_get_contents($root . '/app/routes_extra.php'));
        $this->assertStringContainsString('/admin/odecty/protokol/', (string) file_get_contents($root . '/app/views/admin/meters.php'));
        $this->assertStringContainsString('require_admin();', (string) file_get_contents($root . '/app/ext/routes_doruceni.php'));
    }
}
