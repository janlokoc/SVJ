<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #1: připravenost na dálkové odečty 2027 – stav po jednotkách, ověření měřidel, kontrolní seznam. */
final class MeterReadinessTest extends TestCase
{
    public function testRemoteDetectionAndExpiry(): void
    {
        $unit = one('SELECT * FROM units ORDER BY id DESC LIMIT 1');
        q("INSERT INTO readings (unit_id, kind, meter_no, read_date, amount, source) VALUES (?, 'tv', 'RT-1', '2031-01-31', 5, 'api')", [$unit['id']]);
        q("INSERT INTO readings (unit_id, kind, meter_no, read_date, amount, source) VALUES (?, 'teplo', 'RT-2', '2031-01-20', 5, '')", [$unit['id']]);
        try {
            meter_verified_save('RT-1', '2031-04-30');
            $r = meter_readiness('2031-02-10');
            $mine = array_values(array_filter($r['units'], fn($u) => (int) $u['unit']['id'] === (int) $unit['id']))[0];
            $by = array_column($mine['meters'], null, 'meter_no');
            $this->assertTrue($by['RT-1']['remote'], 'data od odečtové firmy');
            $this->assertFalse($by['RT-2']['remote'], 'ruční zápis není dálkový');
            $this->assertSame('manual', $mine['status']);
            $this->assertContains('RT-1', array_column($r['expiring'], 'meter_no'), 'ověření končí do 6 měsíců');
            meter_verified_save('RT-1', '');
            $this->assertSame('', meter_readiness('2031-02-10')['units'][array_search($mine, $r['units'])]['meters'][0]['verified_until'] ?? '');
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/pripravenost/page.php';
            $this->assertStringContainsString('406/2000', (string) ob_get_clean());
        } finally {
            q("DELETE FROM readings WHERE meter_no IN ('RT-1', 'RT-2')");
            meter_verified_save('RT-1', '');
        }
    }
}
