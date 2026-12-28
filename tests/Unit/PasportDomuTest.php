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

    public function testInsuredAmountIsParsedOrKept(): void
    {
        foreach (['231 000 000 Kč' => 231e6, '231.000.000,-' => 231e6, "231\u{a0}mil. Kč" => 231e6, '231,5 mil' => 231.5e6, '231000000' => 231e6, '1,2 mld. Kč' => 1.2e9, '95 milionů Kč' => 95e6,
            '231' => null, 'podle smlouvy' => null, '231 mil. dům, 1 mil. odpovědnost' => null, '' => null, '1.2.3' => null, '-5 mil' => null] as $in => $out) {
            $this->assertSame($out, pasport_money((string) $in), (string) $in);
        }
        pasport_save(['pojistna_castka' => '231 mil. Kč', 'pojistna_rok' => '2015']);
        $this->assertSame("231\u{a0}000\u{a0}000\u{a0}Kč", pasport_get()['pojistna_castka']);
        pasport_save(['pojistna_castka' => '  dle   přílohy č. 2 ']);
        $this->assertSame('dle přílohy č. 2', pasport_get()['pojistna_castka'], 'co přečíst nejde, zůstane');
    }

    /** Návrh #61: přepočet podle indexu ČSÚ (158,8 ve 3. čtvrtletí 2026 proti 100,0 v roce 2015). */
    public function testInsuredAmountAgainstBuildingPrices(): void
    {
        $g = pasport_insurance_gap(['pojistna_castka' => '100 mil. Kč', 'pojistna_rok' => '2015']);
        $this->assertSame([100e6, 2015, 59, 159e6], [$g['amount'], $g['year'], $g['pct'], $g['now']]);
        $this->assertSame(8, pasport_insurance_gap(['pojistna_castka' => '100 mil. Kč', 'pojistna_rok' => '2024'])['pct']);
        foreach ([['100 mil. Kč', ''], ['100 mil. Kč', '1999'], ['100 mil. Kč', '2026'], ['neznámá', '2015'], ['', '2015']] as [$a, $y]) {
            $this->assertNull(pasport_insurance_gap(['pojistna_castka' => $a, 'pojistna_rok' => $y]), $a . '/' . $y);
        }
        $this->assertSame(range(2012, 2025), array_keys(PASPORT_INDEX), 'řada bez mezer');
        // Připomínka výročí i stránka pasportu mají stejnou větu a dotaz pojišťovně.
        pasport_save(['pojisteni_vyroci' => '2025-06-20', 'pojistna_castka' => '100 mil. Kč', 'pojistna_rok' => '2015', 'pojistovna' => '<b>Test']);
        $why = $this->keys(ap_src_pasport('2031-05-10'))['pas:poj:2031-06-20']['why'];
        $this->assertStringContainsString("o 59\u{a0}%", $why);
        $this->assertStringContainsString("159\u{a0}000\u{a0}000\u{a0}Kč", $why);
        $html = $this->page();
        $this->assertStringContainsString('id="pojistna-castka-dnes"', $html);
        $this->assertStringContainsString('ne ocenění domu', $html);
        $this->assertStringContainsString('§ 2854', $html);
        $this->assertStringNotContainsString('<b>Test', $html);
        pasport_save(['pojistna_castka' => '100 mil. Kč']);
        $this->assertStringContainsString('Doplňte rok', $this->page());
        pasport_save(['pojistna_castka' => '100 mil. Kč', 'pojistna_rok' => '2005']);
        $this->assertStringContainsString('od roku 2012', $this->page());
    }

    private function page(): string
    {
        $values = pasport_get(); $progress = pasport_progress(); $units = 24;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/revkatalog/pasport.php';
        return (string) ob_get_clean();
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
