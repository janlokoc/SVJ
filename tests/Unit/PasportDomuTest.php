<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Pasport domu a hlídání konce ověření měřidel, energetického průkazu a výročí pojištění (12/2026, část návrhu 36). */
final class PasportDomuTest extends TestCase
{
    protected function tearDown(): void
    {
        q("DELETE FROM settings WHERE `key` LIKE 'pas\\_%' ESCAPE '\\'");
        meter_info_ready();
        q("DELETE FROM meter_info WHERE meter_no LIKE 'PASTEST%'");
        q("DELETE FROM readings WHERE meter_no LIKE 'PASTEST%'");
        setting('__reset');
        parent::tearDown();
    }

    private function keys(array $items): array
    {
        return array_column($items, null, 'key');
    }

    public function testSaveCleansValues(): void
    {
        pasport_save(['rok_vystavby' => '1978', 'strecha_rok' => 'loni', 'podlazi' => '8', 'vchody' => '-2', 'konstrukce' => "  panelová \n T06B ", 'penb_do' => '2031-13-99x',
            'pojisteni_vyroci' => '2030-03-15', 'poznamka' => "řádek 1\nřádek 2", 'neznamy' => 'x', 'fasada' => ['pole']]);
        $p = pasport_get();
        $this->assertSame('1978', $p['rok_vystavby']);
        $this->assertSame('', $p['strecha_rok'], 'neplatný rok se neuloží');
        $this->assertSame('8', $p['podlazi']);
        $this->assertSame('', $p['vchody']);
        $this->assertSame('panelová T06B', $p['konstrukce']);
        $this->assertSame('', $p['penb_do']);
        $this->assertSame("řádek 1\nřádek 2", $p['poznamka']);
        $this->assertSame('', $p['fasada'], 'pole místo textu se neuloží');
        $this->assertArrayNotHasKey('neznamy', $p);
        $this->assertSame([5, count(pasport_fields())], pasport_progress());
    }

    public function testEnergyCertificateAndInsuranceAreWatched(): void
    {
        $this->assertSame([], ap_src_pasport('2031-05-10'), 'prázdný pasport nic nehlásí');
        pasport_save(['penb_do' => '2031-09-01', 'pojisteni_vyroci' => '2025-06-20', 'pojistovna' => 'Test pojišťovna']);
        $it = $this->keys(ap_src_pasport('2031-05-10'));
        $this->assertSame('2031-09-01', $it['pas:penb']['due']);
        $this->assertSame('2031-06-20', $it['pas:poj:2031-06-20']['due'], 'výročí se opakuje každý rok');
        $this->assertStringContainsString('Test pojišťovna', $it['pas:poj:2031-06-20']['why']);
        $this->assertSame('technika', kokpit_area($it['pas:penb']));
        $this->assertSame([], ap_src_pasport('2030-12-01'), 'průkaz za víc než půl roku a výročí za víc než 60 dní se nehlásí');
        $this->assertSame('2032-06-20', pasport_next_anniversary('2025-06-20', '2031-06-21'));
        $this->assertSame('late', $this->keys(ap_src_pasport('2031-09-02'))['pas:penb']['level']);
    }

    public function testExpiringMeterVerificationIsOneSummaryItem(): void
    {
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        foreach ([['PASTEST1', '2031-03-01'], ['PASTEST2', '2031-08-01'], ['PASTEST3', '2033-01-01'], ['PASTEST-BEZ-ODECTU', '2031-01-01']] as [$no, $until]) {
            meter_verified_save($no, $until);
            if ($no !== 'PASTEST-BEZ-ODECTU') {
                q('INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (?,?,?,?,?)', [$unit, 'sv', $no, 10, '2031-01-01']);
            }
        }
        $e = pasport_meter_expiry('2031-05-10');
        $this->assertSame(['late' => 1, 'soon' => 1, 'first' => '2031-03-01'], $e, 'měřidlo bez odečtu a měřidlo s ověřením za víc než půl roku se nepočítají');
        $items = ap_src_cejch('2031-05-10');
        if (ap_has('odecty') && feature_on('odecty')) {
            $this->assertCount(1, $items);
            $this->assertSame('Končí ověření měřidel (2)', $items[0]['title']);
            $this->assertSame('/admin/odecty/pripravenost', $items[0]['href']);
            $this->assertSame('technika', kokpit_area($items[0]));
        }
        $this->assertContains('ap_src_cejch', $this->sources());
        $this->assertContains('ap_src_pasport', $this->sources());
    }

    private function sources(): array
    {
        preg_match_all("/'(ap_src_[a-z]+)'/", (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/autopilot_lib.php'), $m);
        return $m[1];
    }

    public function testPageIsAdminOnlyAndEscapes(): void
    {
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_revkatalog.php');
        $this->assertMatchesRegularExpression('~\$pasportPage = function \(\) \{\s+\$admin = require_admin\(\);~', $r);
        pasport_save(['konstrukce' => '<script>x</script>', 'poznamka' => '</textarea><b>y']);
        $values = pasport_get(); $progress = pasport_progress(); $units = 24;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/revkatalog/pasport.php';
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('</textarea><b>y', $html);
        $this->assertStringContainsString('csrf', $html);
        foreach (pasport_fields() as $k => $_) {
            $this->assertStringContainsString('name="p[' . $k . ']"', $html);
        }
        $watch = array_column(kokpit_watch(), 1, 0);
        $this->assertSame('off', $watch['Energetický průkaz a pojištění domu'] ?? 'chybí', 'bez data v pasportu není co hlídat');
        pasport_save(['penb_do' => '2035-01-01']);
        $this->assertSame('on', array_column(kokpit_watch(), 1, 0)['Energetický průkaz a pojištění domu']);
        // Na časové ose roku jsou obě data z pasportu.
        pasport_save(['penb_do' => '2031-09-01', 'pojisteni_vyroci' => '2025-06-20']);
        $t = rok_timeline(2031, '2031-05-10');
        $this->assertContains('Konec platnosti energetického průkazu', array_column($t['months'][9]['items'], 'title'));
        $this->assertContains('Výročí pojištění domu', array_column($t['months'][6]['items'], 'title'));
    }
}
