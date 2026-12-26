<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Výpočet ročního vyúčtování (app/ext/rozuct_lib.php, rozuct_data_lib.php). Dům i čísla jsou smyšlené. */
final class RozuctovaniTest extends TestCase
{
    /** @return array{0: array, 1: array} výpočet s jednou službou a jednotky 1..n */
    private function calc(array $service, array $values, array $kinds = []): array
    {
        $units = $c = [];
        foreach ($values as $id => $v) {
            $units[$id] = ['id' => $id, 'entrance' => 'A', 'number' => (string) $id, 'kind' => $kinds[$id] ?? 'byt', 'share' => $v['share'] ?? ''];
            $c[$id] = $v + ['area' => 50.0, 'heat' => null, 'persons' => 2.0, 'r' => [], 'nr' => [], 'adv' => [], 'man' => []];
        }
        return [array_merge(rzu_blank(), ['services' => [1 => $service + ['name' => 'Služba', 'cost' => 100.0, 'method' => 'plocha', 'scope' => 'byty', 'base' => 50, 'with' => 0]], 'units' => $c]), $units];
    }
    private function costs(array $r): array
    {
        return array_map(fn($x) => $x['lines'][1]['cost'] ?? null, $r['rows']);
    }
    private function settlement(): int
    {
        [$d] = modf_settlement_validate(['title' => 'Vyúčtování ' . bin2hex(random_bytes(3)), 'period_from' => '2025-01-01', 'period_to' => '2025-12-31']);
        return modf_settlement_save($d);
    }

    public function testSplitAlwaysMatchesTheTotal(): void
    {
        $this->assertSame([1 => 3334, 2 => 3333, 3 => 3333], rzu_split(10000, [1 => 1.0, 2 => 1.0, 3 => 1.0]));
        mt_srand(7);
        for ($i = 0; $i < 60; $i++) {
            $w = array_map(fn() => mt_rand(0, 9999) / 100, range(1, mt_rand(2, 40))) + [99 => 1.0];
            $t = mt_rand(1, 99_999_999);
            $this->assertSame($t, array_sum(rzu_split($t, $w)));
        }
    }

    public function testMethodsAndScope(): void
    {
        [$c, $u] = $this->calc(['method' => 'plocha'], [1 => ['area' => 25.0], 2 => ['area' => 75.0], 3 => ['area' => 100.0]], [3 => 'garaz']);
        $this->assertSame([1 => 2500, 2 => 7500, 3 => null], $this->costs(rzu_compute($c, $u)), 'garáž úklid domu neplatí');
        $c['services'][1]['scope'] = 'vse';
        $this->assertSame([1 => 1250, 2 => 3750, 3 => 5000], $this->costs(rzu_compute($c, $u)));
        [$c, $u] = $this->calc(['method' => 'osoby'], [1 => ['persons' => 0.0], 2 => ['persons' => 1.5], 3 => ['persons' => 0.5]]);
        $this->assertSame([1 => 0, 2 => 7500, 3 => 2500], $this->costs(rzu_compute($c, $u)));
        [$c, $u] = $this->calc(['method' => 'podil'], [1 => ['share' => '1/4'], 2 => ['share' => '3/4']]);
        $this->assertSame([1 => 2500, 2 => 7500], $this->costs(rzu_compute($c, $u)));
        // Ohřev: 30 % plocha, 70 % vodoměry.
        [$c, $u] = $this->calc(['method' => 'tv_ohrev'], [1 => ['r' => ['tv' => 0.0]], 2 => ['r' => ['tv' => 10.0]]]);
        $this->assertSame([1 => 1500, 2 => 8500], $this->costs(rzu_compute($c, $u)));
    }

    public function testHeatStaysWithinLegalLimits(): void
    {
        $areas = array_fill_keys(range(1, 10), 50.0);
        $read = [1 => 0.0, 2 => 9000.0] + array_fill_keys(range(3, 10), 1000.0);
        $h = rzu_heat(10_000_000, 50, $areas, $read);
        $avg = 1_000_000;
        $this->assertSame('', $h['error']);
        $this->assertSame([1 => 'min', 2 => 'max'], [1 => $h['limited'][1], 2 => $h['limited'][2]]);
        $this->assertSame((int) (0.7 * $avg), $h['lines'][1]);
        $this->assertSame(2 * $avg, $h['lines'][2]);
        $this->assertSame(10_000_000, array_sum($h['lines']));
        foreach (range(4, 10) as $i) {
            $this->assertEqualsWithDelta($h['lines'][3], $h['lines'][$i], 1);
        }
        // Bez překročení se nic neupravuje.
        $h = rzu_heat(10_000, 50, [1 => 50.0, 2 => 50.0], [1 => 1.0, 2 => 1.2]);
        $this->assertSame([], $h['limited']);
        // Samé nuly: spotřební složka podle plochy.
        $this->assertSame([1 => 2500, 2 => 7500], rzu_heat(10_000, 50, [1 => 25.0, 2 => 75.0], [1 => 0.0, 2 => 0.0])['lines']);
    }

    public function testLimitsAreAppliedRepeatedly(): void
    {
        mt_srand(11);
        for ($i = 0; $i < 80; $i++) {
            $n = mt_rand(3, 30);
            $areas = $read = [];
            for ($k = 1; $k <= $n; $k++) {
                $areas[$k] = mt_rand(2500, 12000) / 100;
                $read[$k] = mt_rand(0, 3) ? mt_rand(0, 500000) / 100 : 0.0;
            }
            $total = mt_rand(5_000_000, 90_000_000);
            $h = rzu_heat($total, 50, $areas, $read);
            if ($h['error'] !== '') {
                continue;
            }
            $avg = $total / array_sum($areas);
            $this->assertSame($total, array_sum($h['lines']));
            foreach ($h['lines'] as $k => $v) {
                $this->assertGreaterThanOrEqual(0.7 * $avg * $areas[$k] - 1.1, $v);
                $this->assertLessThanOrEqual(2 * $avg * $areas[$k] + 1.1, $v);
            }
        }
    }

    /** Byt bez odečtu nese trojnásobek průměru ostatních na 1 m² (příloha č. 2 vyhlášky). */
    public function testUnitWithoutReadingPaysTripleAverage(): void
    {
        [$fixed, $left] = rzu_no_reading(600_000, [1 => 50.0, 2 => 50.0, 3 => 50.0, 4 => 50.0], [1 => true]);
        $this->assertSame([1 => 300_000], $fixed);
        $this->assertSame(300_000, $left, 'na tři ostatní zbývá po 100 000');
    }

    public function testChecksPointToTheMissingData(): void
    {
        [$c, $u] = $this->calc(['method' => 'sv', 'name' => 'Voda'], [1 => ['r' => ['sv' => 5.0]], 2 => []]);
        $r = rzu_compute($c, $u);
        $this->assertStringContainsString('chybí odečet u jednotek ' . unit_name($u[2]), $r['errors'][0][0]);
        $this->assertSame('odecet-sv', $r['errors'][0][1]);
        [$c, $u] = $this->calc(['method' => 'rucne'], [1 => ['man' => [1 => 60.0]], 2 => ['man' => [1 => 50.0]]]);
        $this->assertStringContainsString('nesedí s nákladem domu', rzu_compute($c, $u)['errors'][0][0]);
        [$c, $u] = $this->calc(['method' => 'rucne'], [1 => ['man' => [1 => 60.0]], 2 => ['man' => [1 => 40.01]]]);
        $this->assertSame([], rzu_compute($c, $u)['errors'], 'haléřové zaokrouhlení firmy nevadí');
        [$c, $u] = $this->calc(['name' => 'Rozúčtování tepla'], [1 => ['adv' => [1 => 10.0]]]);
        $this->assertStringContainsString('§ 7 odst. 4', rzu_compute($c, $u)['warnings'][0][0]);
    }

    public function testAdvancesResultAndRounding(): void
    {
        [$c, $u] = $this->calc(['cost' => 100.30], [1 => ['adv' => [1 => 100.0]], 2 => ['adv' => [1 => 20.0]]]);
        $r = rzu_compute($c, $u);
        $this->assertSame([1 => 5000, 2 => -3000], array_map(fn($x) => $x['result'], $r['rows']));
        $this->assertSame([1 => 15, 2 => 15], array_map(fn($x) => $x['rounding'], $r['rows']));
        $this->assertSame(110, rzu_next_advance(120_000), '100 Kč měsíčně + 5 % → 110');
        $this->assertSame(12, rzu_months(['period_from' => '2025-01-01', 'period_to' => '2025-12-31']));
    }

    public function testNumbersAndServices(): void
    {
        $this->assertSame(1234.56, rzu_num("1\u{a0}234,56 Kč"));
        $this->assertNull(rzu_num(' '));
        $this->assertFalse(rzu_num('-5'));
        $this->assertFalse(rzu_num('=1+1'));
        [$s, $e] = rzu_services_validate([1 => ['name' => 'Voda', 'cost' => '10', 'method' => 'sv', 'with' => 2], 2 => ['name' => 'Ohřev', 'cost' => 'x', 'method' => 'neni', 'with' => 2], 3 => ['name' => '']], [1 => [], 2 => []]);
        $this->assertCount(1, $e);
        $this->assertSame([1, 2], array_keys($s));
        $this->assertSame(['plocha', 0], [$s[2]['method'], $s[2]['with']]);
        $this->assertSame(2, $s[1]['with']);
    }

    public function testTableRoundTrip(): void
    {
        $units = array_column(all_units(), null, 'id');
        $c = array_merge(rzu_blank(), ['services' => rzu_default_services()]);
        foreach ($units as $id => $_) {
            $c['units'][$id] = ['area' => 40.5 + $id, 'heat' => null, 'persons' => null, 'r' => [], 'nr' => [], 'adv' => [], 'man' => []];
        }
        [$h, $rows] = rzu_csv_rows($c, $units);
        $id = array_key_first(array_filter($units, fn($x) => $x['kind'] !== 'garaz'));
        $i = array_search('Počet osob (osob)', $h, true);
        $this->assertNotFalse($i);
        foreach ($rows as &$r) {
            $r[$i] = $r[0] === unit_name($units[$id]) ? '2,5' : $r[$i];
        }
        unset($r);
        $rows[] = ['X/999', '1'];
        [$n, $count, $err] = rzu_table_import($c, acct_csv($h, $rows), $units);
        $this->assertSame(2.5, $n['units'][$id]['persons']);
        $this->assertSame($c['units'][$id]['area'], $n['units'][$id]['area']);
        $this->assertGreaterThan(1, $count);
        $this->assertStringContainsString('X/999', implode(' ', $err));
        $this->assertStringContainsString('žádný známý sloupec', rzu_table_import($c, "a;b\n1;2", $units)[2][0]);
    }

    public function testGenerateAddsPdfForEveryUnitAndUpdateRemovesIt(): void
    {
        $sid = $this->settlement();
        $c = rzu_start($sid);
        $units = array_column(all_units(), null, 'id');
        $c['services'] = [1 => ['name' => 'Úklid společných prostor', 'cost' => 12_345.67, 'method' => 'jednotka', 'scope' => 'vse', 'base' => 50, 'with' => 0]];
        foreach ($units as $id => $_) {
            $c['units'][$id]['adv'] = [1 => 100.0];
        }
        rzu_update($sid, $c);
        $this->assertSame(count($units), rzu_generate($sid));
        $this->assertSame(count($units), rzu_generate($sid), 'druhé vytvoření nahradí první');
        $items = modf_items($sid);
        $this->assertCount(count($units), $items);
        $this->assertSame([], modf_units_missing($sid));
        $pdf = (string) file_get_contents(UPLOAD_DIR . '/' . $items[0]['filename']);
        $this->assertStringStartsWith('%PDF-1.5', $pdf);
        $this->assertStringContainsString('Úklid společných prostor', pdf_text(UPLOAD_DIR . '/' . $items[0]['filename']));
        rzu_update($sid, rzu_get($sid));
        $this->assertSame([], modf_items($sid), 'po změně podkladů stará PDF neplatí');
        rzu_generate($sid);
        modf_settlement_publish($sid, date('Y-m-d'));
        $this->assertStringContainsString('zveřejněné', (string) rzu_generate($sid));
        $this->assertCount(count($units), modf_items($sid));
    }

    public function testPremiumOnlyForCalculation(): void
    {
        $this->assertSame('vyuctovani-vypocet', plan_feature_for('/admin/vyuctovani/5/vypocet/sloupec/osoby'));
        $this->assertSame('premium', PLAN_FEATURES['vyuctovani-vypocet'][0]);
        $this->assertNull(plan_feature_for('/admin/vyuctovani/5'), 'doručení zůstává ve všech edicích');
    }

    /** Záloha, kterou obrazovka neukazuje (služba dostala společnou zálohu), nesmí měnit výsledek. */
    public function testHiddenAdvanceIsIgnored(): void
    {
        $units = array_filter(array_column(all_units(), null, 'id'), fn($u) => $u['kind'] !== 'garaz');
        $sv = fn(string $n, int $with) => ['name' => $n, 'cost' => 1000.0, 'method' => 'jednotka', 'scope' => 'byty', 'base' => 50, 'with' => $with];
        $c = array_merge(rzu_blank(), ['services' => [1 => $sv('A', 0), 2 => $sv('B', 1)]]);
        foreach ($units as $id => $_) {
            $c['units'][$id] = ['adv' => [1 => 200.0, 2 => 999.0]];
        }
        $this->assertSame(20000 * count($units), rzu_compute($c, $units)['adv']);
    }

    public function testNumbersFromExcelAreAccepted(): void
    {
        $this->assertSame([12.3, 0.012, false, false, 1234.5], [rzu_num('12.300000000000001'), rzu_num('1.2E-2'), rzu_num('-5'), rzu_num('5x'), rzu_num('1 234,50 Kč')]);
    }

    /** Služba se závorkou v názvu a jednotka, kterou by Excel změnil na datum. */
    public function testTableKeepsServiceWithParenthesesAndDateLikeUnit(): void
    {
        $id = (int) array_key_first($all = array_column(all_units(), null, 'id'));
        $u = [$id => array_merge($all[$id], ['kind' => 'byt'])];
        $c = array_merge(rzu_blank(), ['services' => [1 => ['name' => 'Úklid (schodiště)', 'cost' => 1.0, 'method' => 'jednotka', 'scope' => 'byty', 'base' => 50, 'with' => 0]]]);
        [$h, $rows] = rzu_csv_rows($c, $u);
        $rows[0][1] = '500';
        $this->assertSame(500.0, rzu_table_import($c, acct_csv($h, $rows), $u)[0]['units'][$id]['adv'][1] ?? null);
        $this->assertSame($id, rzd_unit('č. ' . unit_name($u[$id]), $u));
    }

    public function testNewServiceDoesNotInheritDataOfDeletedOne(): void
    {
        $x = ['name' => 'A', 'cost' => 1.0, 'method' => 'jednotka', 'scope' => 'vse', 'base' => 50, 'with' => 0];
        $c = ['services' => [1 => $x, 5 => $x], 'units' => [7 => ['adv' => [1 => 10.0, 5 => 99.0], 'man' => [5 => 3.0]]], 'invoices' => [3 => 5, 4 => 1]] + rzu_blank();
        $c = rzu_services_set($c, [1 => $x]);
        $c = rzu_services_set($c, [1 => $x, 5 => $x]);
        $this->assertSame([[1 => 10.0], [], [4 => 1]], [$c['units'][7]['adv'], $c['units'][7]['man'], $c['invoices']]);
    }

    /** Byt bez odečtu teplé vody potřebuje plochu, i když ji žádná služba jinak nedělí. */
    public function testAreaColumnExistsWhenHotWaterReadingIsMissing(): void
    {
        $id = (int) array_key_first($all = array_column(all_units(), null, 'id'));
        $c = array_merge(rzu_blank(), ['services' => [1 => ['name' => 'Voda v teplé vodě', 'cost' => 1.0, 'method' => 'tv_voda', 'scope' => 'vse', 'base' => 50, 'with' => 0]]]);
        $this->assertArrayNotHasKey('plocha', rzu_columns($c));
        $c['units'][$id]['nr'] = ['tv' => true];
        $this->assertArrayHasKey('plocha', rzu_columns($c));
        $this->assertCount(count($all), rzu_column_units($c, 'plocha', $all));
    }

    public function testTableIsCreatedEvenWhenWritingIsLocked(): void
    {
        $pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA query_only = ON');
        rzu_ready($pdo);
        rzd_ready($pdo);
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM rzu_calc')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('PRAGMA query_only')->fetchColumn(), 'zámek zůstal');
    }

    /** Srovnání s minulým obdobím: jiná délka se přepočte, nedokončený výpočet se nesrovnává. */
    public function testPreviousCostsAreScaledAndSkippedWhenIncomplete(): void
    {
        $units = array_column(all_units(), null, 'id');
        $sv = ['name' => 'A', 'cost' => 1200.0 * count($units), 'method' => 'jednotka', 'scope' => 'vse', 'base' => 50, 'with' => 0];
        $prev = ['settlement' => ['period_from' => '2025-07-01', 'period_to' => '2025-12-31'], 'calc' => ['services' => [1 => $sv]] + rzu_blank()];
        $this->assertEqualsWithDelta(240000, rzu_prev_costs($prev, $units, 12)[array_key_first($units)], 1);
        $prev['calc']['services'][2] = ['method' => 'osoby'] + $sv;
        $this->assertNull(rzu_prev_costs($prev, $units, 12));
    }

    public function testForeignLettersInPdfAreNotQuestionMarks(): void
    {
        $this->assertSame(\PdfDoc::width('Nguyen', 10), \PdfDoc::width('Nguyễn', 10));
    }
}
