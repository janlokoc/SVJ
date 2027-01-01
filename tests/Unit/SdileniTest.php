<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Sdílení elektřiny (app/ext/sdileni_lib.php): čtení CSV z portálu EDC, kontrola součtů, přiřazení k bytům a co vidí obyvatel.
 * Skutečný soubor z portálu nemáme, sloupce jsou odhad z veřejných popisů. Všechna čísla jsou smyšlená.
 */
final class SdileniTest extends TestCase
{
    private const D = '859182400900000901';
    private const O1 = '859182400900000902';
    private const O2 = '859182400900000903';
    private array $units = [];
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        for ($i = 0; $i < 2; $i++) {
            q("INSERT INTO units (entrance, number, floor) VALUES ('E', ?, '1')", ['E' . bin2hex(random_bytes(2))]);
            $this->units[] = (int) db()->lastInsertId();
        }
    }
    protected function tearDown(): void
    {
        $this->clean();
        foreach ($this->units as $id) {
            q('DELETE FROM units WHERE id = ?', [$id]);
        }
        array_map('unlink', $this->files);
        parent::tearDown();
    }
    private function clean(): void
    {
        sdi_ready();
        foreach (['sdi_eans', 'sdi_months', 'sdi_ok'] as $t) {
            q('DELETE FROM ' . $t);
        }
        q("DELETE FROM settings WHERE `key` = 'sdi_price'");
        setting('__reset');
    }
    private function file(string $s): string
    {
        return file_put_contents($this->files[] = $f = (string) tempnam(sys_get_temp_dir(), 'sdi'), $s) === false ? '' : $f;
    }
    /** Soubor za $days dní od 1. 11. 2026, dva řádky denně: výrobna dodá 4 kWh a 3 rozdělí, byty dostanou 1 a 2. */
    private function csv(int $days = 30, string $o2 = '-5,00;-3,00'): string
    {
        $s = "\xEF\xBB\xBFDatum;Cas od;Cas do;IN-" . self::D . '-D;OUT-' . self::D . '-D;IN-' . self::O1 . '-O;OUT-' . self::O1 . '-O;IN-' . self::O2 . '-O;OUT-' . self::O2 . "-O\r\n";
        for ($d = 1; $d <= $days; $d++) {
            $s .= sprintf("%02d.11.2026;12:00;12:15;4,00;1,00;-2,00;-1,00;%s\r\n%02d.11.2026;23:45;00:00;0,00;0,00;-1,00;-1,00;-1,00;-1,00\r\n", $d, $o2, $d);
        }
        return $s;
    }
    private function parse(string $s): array|string
    {
        return sdi_parse($this->file($s));
    }

    public function testReadsTheGroupOverviewAndSumsItByMonth(): void
    {
        $p = $this->parse($this->csv());
        $this->assertIsArray($p, is_string($p) ? $p : '');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$p['from'], $p['to']]);
        $this->assertSame('D', $p['eans'][self::D]);
        $this->assertSame('O', $p['eans'][self::O1]);
        $this->assertEqualsWithDelta(120, $p['months'][self::D]['2026-11']['measured'], .001);
        $this->assertEqualsWithDelta(90, $p['months'][self::D]['2026-11']['shared'], .001);
        $this->assertEqualsWithDelta(30, $p['months'][self::O1]['2026-11']['shared'], .001);
        $this->assertEqualsWithDelta(60, $p['months'][self::O2]['2026-11']['shared'], .001);
        $this->assertSame(30, $p['months'][self::O2]['2026-11']['days']);
    }

    public function testReadsOtherLikelyLayouts(): void
    {
        $want = [self::D => 9.0, self::O1 => 3.0, self::O2 => 6.0];
        $rows = fn(string $sep, string $line) => implode("\n", array_map(fn($d) => "2026-11-0$d{$sep}12:00{$sep}$line", [1, 2, 3]));
        $layouts = [
            'dvojice' => 'Datum;Interval;' . self::D . '-D ' . self::O1 . '-O;' . self::D . '-D ' . self::O2 . "-O\n" . $rows(';', '1,00;2,00'),
            'dvojice na dvou řádcích bez přípon' => ';;' . self::D . ';' . self::D . "\nDatum;Interval;" . self::O1 . ';' . self::O2 . "\n" . $rows(';', '1.00;2.00'),
            'popisky jako na obrazovce portálu' => ";;Naměřená data;Výsledky vyhodnocení;Naměřená data;Výsledky vyhodnocení;Naměřená data;Výsledky vyhodnocení\nDatum;Interval;"
                . implode(';', [self::D, self::D, self::O1, self::O1, self::O2, self::O2]) . "\n" . $rows(';', '4;1;-2;-1;-5;-3'),
            'čárky a tečky' => 'Datum,Cas od,IN-' . self::D . '-D,OUT-' . self::D . '-D,IN-' . self::O1 . '-O,OUT-' . self::O1 . '-O,IN-' . self::O2 . '-O,OUT-' . self::O2 . "-O\n" . $rows(',', '4.00,1.00,-2.00,-1.00,-5.00,-3.00'),
        ];
        foreach ($layouts as $name => $s) {
            $p = $this->parse($s);
            $this->assertIsArray($p, $name . (is_string($p) ? ': ' . $p : ''));
            foreach ($want as $ean => $kwh) {
                $this->assertEqualsWithDelta($kwh, $p['months'][$ean]['2026-11']['shared'], .001, $name . ' ' . $ean);
                $this->assertSame((string) $ean === self::D ? 'D' : 'O', $p['eans'][$ean], $name);
            }
        }
        // Dvojice ve Windows-1250 z Excelu s háčky v záhlaví.
        $this->assertIsArray($this->parse((string) iconv('UTF-8', 'CP1250', $layouts['popisky jako na obrazovce portálu'])));
    }

    /** Kdyby sloupec OUT byl rovnou sdílené množství (EDC to nepopisuje), web to pozná podle součtů. */
    public function testRecognisesDirectlySharedAmounts(): void
    {
        $head = 'Datum;Cas od;IN-' . self::D . '-D;OUT-' . self::D . '-D;IN-' . self::O1 . '-O;OUT-' . self::O1 . '-O;IN-' . self::O2 . '-O;OUT-' . self::O2 . "-O\n";
        $p = $this->parse($head . str_repeat("01.11.2026;12:00;40;30;-20;-10;-50;-20\n", 3));
        $this->assertIsArray($p, is_string($p) ? $p : '');
        $this->assertEqualsWithDelta(90, $p['months'][self::D]['2026-11']['shared'], .001);
        $this->assertEqualsWithDelta(60, $p['months'][self::O2]['2026-11']['shared'], .001);
    }

    public function testRefusesWhatItDoesNotUnderstand(): void
    {
        $in = 'Datum;Cas od;IN-' . self::O1 . '-O;OUT-' . self::O1 . "-O\n";
        foreach ([
            '' => 'prázdný',
            "PK\x03\x04xlsx" => 'Excelu',
            "Datum;Platba\n01.11.2026;500\n" => 'nenašli sloupce',
            "jen text bez dat\n" => 'nenašli sloupce',
            "Datum;IN-8,59182E+17-O;OUT-8,59182E+17-O\n01.11.2026;1;1\n" => 'zkrátila',
            $in . "01.11.2026;12:00;chyba;1\n" => 'řádku 2',
            $in . "01.11.2026;12:00;10;100\n" => 'vyšší než naměřené',
            $in . "01.11.2026;12:00;;\n" => 'žádné hodnoty',
            'Datum;Cas od;IN-' . self::O1 . "-O\n01.11.2026;12:00;1\n" => 'chybí naměřené hodnoty nebo výsledky',
            'Datum;Cas od;Jalovina ' . self::O1 . "\n01.11.2026;12:00;1\n" => 'nerozumíme',
        ] as $s => $msg) {
            $r = $this->parse((string) $s);
            $this->assertIsString($r, $msg);
            $this->assertStringContainsString($msg, $r);
        }
        $this->assertSame([], sdi_months(), 'nic se neuložilo');
    }

    public function testResidentSeesOnlyTheirOwnFlat(): void
    {
        $r = sdi_save($this->parse($this->csv()));
        $this->assertSame([['2026-11'], [], 2], [$r['months'], $r['kept'], $r['new']]);
        $m = sdi_months()['2026-11'];
        $this->assertTrue($m['sits'] && $m['visible'] && $m['full']);
        $this->assertSame([120000, 90000, 90000], [$m['made'], $m['out'], $m['in']]);
        $this->assertSame([], sdi_for_units($this->units), 'bez přiřazení nikdo nic nevidí');
        $this->assertNull(sdi_settings_save([self::O1 => (string) $this->units[0], self::O2 => (string) $this->units[1]], '5,20'));
        [$x] = $all = sdi_for_units([$this->units[0]]);
        $this->assertCount(1, $all);
        $this->assertSame([$this->units[0], 30000, 90000], [$x['unit'], $x['months']['2026-11']['shared'], $x['months']['2026-11']['measured']]);
        $this->assertSame("156\u{a0}Kč", sdi_kc($x['total']));
        $this->assertEqualsCanonicalizing($this->units, array_keys(sdi_by_unit('2026-11')));
        // Obyvatel s číslem jednotky jako -1 nebo 0 by nesměl dostat nepřiřazené ani společné místo – takové jednotky nejsou.
        $this->assertSame([], sdi_for_units([]));
        q('DELETE FROM units WHERE id = ?', [$this->units[0]]);
        $this->assertSame(SDI_NO_UNIT, sdi_eans()[self::O1]['unit_id'], 'po smazání jednotky je místo zase volné');
    }

    public function testMonthThatDoesNotAddUpWaitsForTheCommittee(): void
    {
        sdi_save($this->parse($this->csv(30, '-5,00;-4,50')));
        sdi_settings_save([self::O1 => (string) $this->units[0]], '');
        $m = sdi_months()['2026-11'];
        $this->assertFalse($m['sits']);
        $this->assertFalse($m['visible']);
        $this->assertSame([], sdi_for_units([$this->units[0]]));
        q('INSERT INTO sdi_ok (ym, confirmed_at) VALUES (?,?)', ['2026-11', '2026-12-10 10:00:00']);
        $this->assertCount(1, sdi_for_units([$this->units[0]]), 'výbor čísla potvrdil');
        sdi_save($this->parse($this->csv(30, '-5,00;-4,50')));
        $this->assertSame([], sdi_for_units([$this->units[0]]), 'nový soubor chce nové potvrzení');
        sdi_save($this->parse($this->csv()));
        $this->assertCount(1, sdi_for_units([$this->units[0]]), 'opravený soubor sedí sám');
    }

    public function testShorterFileDoesNotReplaceAFullMonthAndUnitsStay(): void
    {
        sdi_save($this->parse($this->csv()));
        sdi_settings_save([self::O1 => (string) $this->units[0]], '4');
        $r = sdi_save($this->parse($this->csv(10)));
        $this->assertSame([[], ['2026-11'], 0], [$r['months'], $r['kept'], $r['new']]);
        $this->assertSame(90000, sdi_months()['2026-11']['in']);
        $this->assertSame($this->units[0], sdi_eans()[self::O1]['unit_id']);
        // Přehled dvojic naměřené hodnoty nemá: ty z prvního souboru zůstanou.
        $s = 'Datum;Cas od;' . self::D . '-D ' . self::O1 . "-O\n";
        for ($d = 1; $d <= 30; $d++) {
            $s .= sprintf("%02d.11.2026;12:00;1,00\n", $d);
        }
        sdi_save($this->parse($s));
        $this->assertSame(90000, sdi_by_unit('2026-11')[$this->units[0]]['measured']);
    }

    public function testSettingsAreValidated(): void
    {
        sdi_save($this->parse($this->csv(1)));
        foreach (['-1', 'pět', '900'] as $bad) {
            $this->assertStringContainsString('od 0 do 50', (string) sdi_settings_save([], $bad));
        }
        sdi_settings_save([self::O1 => '99999999', self::O2 => '0', self::D => (string) $this->units[0]], '');
        $e = sdi_eans();
        $this->assertSame([SDI_NO_UNIT, SDI_COMMON, SDI_NO_UNIT], [$e[self::O1]['unit_id'], $e[self::O2]['unit_id'], $e[self::D]['unit_id']]);
        $this->assertSame(0.0, sdi_price());
    }

    public function testEditionAndPages(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['sdileni'][0]);
        $this->assertSame('sdileni', plan_feature_for('/admin/odecty/sdileni/mista'));
        $this->assertNull(plan_feature_for('/admin/odecty'));
        $this->assertArrayNotHasKey('sdileni-elektriny', PLANNED_FEATURES, 'hotové už není ve Zvažujeme');
        $this->assertArrayNotHasKey('sdileni-elektriny', PLANNED_DETAILS);
        $this->assertContains('sdi_months', array_merge(...array_column($GLOBALS['EXT_BACKUP'], 'tables')), 'export dat domu');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_sdileni.php');
        $this->assertSame(substr_count($routes, "\$route("), substr_count($routes, 'require_admin();'), 'každá adresa je jen pro výbor');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/sdileni/admin.php');
        $this->assertSame(substr_count($view, 'method="post"'), substr_count($view, 'csrf_field()'));
    }
}
