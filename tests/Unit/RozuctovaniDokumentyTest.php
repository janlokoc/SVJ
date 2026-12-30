<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Podklady k vyúčtování z dokumentů (app/ext/rozuct_ai_lib.php). Služba AI se nevolá, $GLOBALS['AIF_FAKE'] vrací připravenou odpověď. */
final class RozuctovaniDokumentyTest extends TestCase
{
    private array $s;
    private array $c;
    private array $units;
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $sid = modf_settlement_save(['title' => 'Zkouška dokumentů', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'delivery_date' => '', 'note' => '']);
        $this->s = modf_settlement($sid);
        rzu_start($sid);
        $this->c = rzu_get($sid);
        $this->units = array_column(all_units(), null, 'id');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        modf_settlement_delete((int) $this->s['id']);
        parent::tearDown();
    }

    private function fake(array|string $reply): void
    {
        $GLOBALS['AIF_FAKE'] = function (string $system, string $prompt, int $max, array $attach) use ($reply): array {
            $this->calls[] = [$prompt, $attach];
            return is_string($reply) ? ['error' => $reply] : ['text' => json_encode($reply, JSON_UNESCAPED_UNICODE)];
        };
    }

    private function data(array $d): array
    {
        return rzd_clean($d, $this->c);
    }

    /** Nahraný dokument projde čtením, návrhem i vložením; soubor po smazání vyúčtování nezůstane. */
    public function testDocumentGoesFromUploadToCalculation(): void
    {
        $sid = (int) $this->s['id'];
        $names = array_map('unit_name', $this->units);
        $this->assertNull(rzd_add($sid, 'odecty.csv', "Jednotka;Stav\n1;2"));
        $this->assertStringContainsString('už tu je', (string) rzd_add($sid, 'kopie.csv', "Jednotka;Stav\n1;2"));
        $this->assertStringContainsString('nepřečte', (string) rzd_add($sid, 'x.exe', 'MZ'));
        $this->fake(['kind' => 'odecty', 'costs' => [['service' => 4, 'name' => 'Vodné', 'amount' => 60000]], 'cols' => ['odecet-sv:od', 'odecet-sv:do'],
            'rows' => array_map(fn($n) => [$n, 100, 112.5], array_values($names))]);
        [$n, $left, $err] = rzd_read_waiting($this->s, $this->c, $this->units);
        $this->assertSame([1, 0, []], [$n, $left, $err]);
        $this->assertStringContainsString("1;2", $this->calls[0][0]);
        $docs = rzd_docs($sid);
        $file = UPLOAD_DIR . '/' . $docs[0]['filename'];
        $this->assertFileExists($file);
        $m = rzd_merge($this->s, $this->c, $this->units, $docs);
        [$c, $ns, $nv] = rzd_apply($this->c, $m, array_map(fn($x) => $x['service'], $m['costs']), array_keys(array_filter($m['cols'], fn($x) => $x['on'])));
        $this->assertSame([1, count($this->units)], [$ns, $nv]);
        $this->assertSame(60000.0, $c['services'][4]['cost']);
        $this->assertSame(12.5, rzu_cell($c, 'odecet-sv', (int) array_key_first($this->units)), 'rozdíl stavů spočítá web');
        modf_settlement_delete($sid);
        $this->assertFileDoesNotExist($file);
        $this->assertSame([], rzd_docs($sid));
    }

    /** Dokument jde do AI bez jmen vlastníků; PDF celé, ne jen jeho text. */
    public function testPdfIsSentWholeAndPromptHasNoNames(): void
    {
        $this->fake(['kind' => 'jine']);
        rzd_add((int) $this->s['id'], 'faktura.pdf', "%PDF-1.4\n%%EOF");
        $r = rzd_read_waiting($this->s, $this->c, $this->units);
        $this->assertSame('document', $this->calls[0][1][0]['type']);
        $this->assertStringContainsString('Vodné i stočné patří ke stejné službě', $this->calls[0][0], 'zkouška se skutečnou AI 30. 12. 2026: stočné zůstávalo nepřiřazené');
        foreach (all('SELECT name FROM users') as $u) {
            $this->assertStringNotContainsString($u['name'], $this->calls[0][0]);
        }
        $this->assertStringContainsString('nejsou náklady', $r[2][0]);
        $this->assertSame('chyba', rzd_docs((int) $this->s['id'])[0]['state']);
    }

    /** Výpadek služby AI: dokument zůstane čekat a další se nezkouší. */
    public function testServiceFailureKeepsDocumentsWaiting(): void
    {
        $this->fake('Služba AI teď neodpovídá.');
        rzd_add((int) $this->s['id'], 'a.csv', 'a;1');
        rzd_add((int) $this->s['id'], 'b.csv', 'b;2');
        [$n, $left] = rzd_read_waiting($this->s, $this->c, $this->units);
        $this->assertSame([0, 2], [$n, $left]);
        $this->assertCount(1, $this->calls);
    }

    /** Hosting dlouhý požadavek utne chybou 500 (30. 12. 2026): jedno odeslání přečte jeden dokument a stránka pokračuje sama. */
    public function testOneDocumentPerRequestAndPageContinues(): void
    {
        $sid = (int) $this->s['id'];
        $this->fake(['kind' => 'faktura', 'costs' => [['service' => 4, 'name' => 'Vodné', 'amount' => 100]]]);
        foreach (['a', 'b', 'c'] as $x) {
            rzd_add($sid, $x . '.csv', $x . ';1');
        }
        $this->assertSame([1, 2, []], rzd_read_waiting($this->s, $this->c, $this->units));
        $this->assertCount(1, $this->calls);
        $view = function (): string {
            $wait = count(array_filter(rzd_docs((int) $this->s['id']), fn($d) => $d['state'] === 'ceka'));
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/rozuct/_cteni.php';
            return (string) ob_get_clean();
        };
        $this->assertStringNotContainsString('data-autoread', $view(), 'po otevření stránky se nic neplatí samo');
        $_GET['cteni'] = '1';
        try {
            $this->assertStringContainsString('data-autoread', $view());
            rzd_read_waiting($this->s, $this->c, $this->units);
            $this->assertSame([1, 0, []], rzd_read_waiting($this->s, $this->c, $this->units));
        } finally {
            unset($_GET['cteni']);
        }
    }

    public function testUnitLabelsAreMatchedOnlyWhenUnambiguous(): void
    {
        $u = [1 => ['entrance' => 'A', 'number' => '3', 'kind' => 'byt'], 2 => ['entrance' => 'B', 'number' => '3', 'kind' => 'byt'], 3 => ['entrance' => 'C', 'number' => '14', 'kind' => 'byt']];
        $u = array_map(fn($x) => $x + $this->units[array_key_first($this->units)], $u);
        $this->assertSame(1, rzd_unit('byt A/03', $u));
        $this->assertSame(2, rzd_unit('B - 3', $u));
        $this->assertSame(3, rzd_unit('č. C/14', $u));
        $this->assertSame(3, rzd_unit('14', $u));
        $this->assertNull(rzd_unit('3', $u), 'číslo je ve dvou vchodech');
        $this->assertNull(rzd_unit('A/99', $u));
    }

    /** Garáž nebo nebytový prostor se stejným číslem se nepřičte bytu. */
    public function testGarageAndNonResidentialAreNotTakenForFlat(): void
    {
        $base = $this->units[array_key_first($this->units)];
        $u = [1 => ['entrance' => 'A', 'number' => '3', 'kind' => 'byt'] + $base, 2 => ['entrance' => 'G', 'number' => '3', 'kind' => 'garaz'] + $base];
        $flat = [1 => $u[1]];
        $this->assertNull(rzd_unit('Nebytový prostor A/3', $flat));
        $this->assertNull(rzd_unit('Garáž 3', $flat));
        $this->assertSame(1, rzd_unit('Byt 3', $u));
        $this->assertSame(2, rzd_unit('Garáž 3', $u));
        $this->assertNull(rzd_unit('3', $u));
        $id = (int) array_key_first($this->units);
        $name = unit_name($this->units[$id]);
        [$v, $unknown] = rzd_unit_values($this->s, $this->c, $this->units, $this->data(['cols' => ['castka-1'], 'rows' => [[$name, 1000], ['Nebytový prostor ' . $name, 200]]]));
        $this->assertSame(1000.0, $v['castka-1']['values'][$id]);
        $this->assertSame(['Nebytový prostor ' . $name], $unknown);
    }

    /** Faktura přesahující zúčtovací období dostane výhradu a sama se do výpočtu nenabídne. */
    public function testInvoiceReachingOutsidePeriodIsNotPreselected(): void
    {
        $doc = fn(string $from, string $to) => ['id' => 1, 'state' => 'navrh', 'original_name' => 'f.pdf', 'data' => $this->data(['kind' => 'faktura', 'from' => $from, 'to' => $to, 'costs' => [['service' => 7, 'name' => 'Elektřina', 'amount' => 22391.9]]])];
        $d = $doc('2024-07-01', '2025-06-30');
        $this->assertStringContainsString('mimo zúčtovací období', implode(' ', rzd_warnings($this->s, $d, [$d])));
        $this->assertSame(0, rzd_merge($this->s, $this->c, $this->units, [$d])['costs']['1-0']['service']);
        $d = $doc('2025-01-01', '2026-01-03');
        $this->assertSame([], rzd_warnings($this->s, $d, [$d]), 'pár dnů navíc nevadí');
        $d = $doc('2025-03-01', '2025-03-31');
        $this->assertSame([], rzd_warnings($this->s, $d, [$d]), 'měsíční faktura');
    }

    /** Víc vodoměrů se sečte, měsíční záloha vynásobí, rozdílné plochy se nepřevezmou, součet se porovná s dokumentem. */
    public function testValuesAreCombinedAndChecked(): void
    {
        [$a, $b] = array_slice(array_keys($this->units), 0, 2);
        $na = unit_name($this->units[$a]);
        $nb = unit_name($this->units[$b]);
        [$v, $unknown] = rzd_unit_values($this->s, $this->c, $this->units, $this->data(['cols' => ['odecet-tv', 'zaloha-4:mesic', 'plocha', 'vymyslený'],
            'rows' => [[$na, 5, 250, 50, 9], [$na, 7, null, 51, 9], [$nb, 0, 100, 60, 9], ['Z/99', 3, 1, 1, 1]], 'totals' => ['odecet-tv' => 15, 'zaloha-4:mesic' => 999]]));
        $this->assertSame([$a => 12.0, $b => 0.0], $v['odecet-tv']['values']);
        $this->assertSame([], $v['odecet-tv']['warn'], 'součet v dokumentu zahrnuje i neznámou jednotku');
        $this->assertSame([$a => 3000.0, $b => 1200.0], $v['zaloha-4']['values']);
        $this->assertStringContainsString('nesedí', $v['zaloha-4']['warn'][0]);
        $this->assertSame([$b => 60.0], $v['plocha']['values']);
        $this->assertStringContainsString('různé hodnoty', $v['plocha']['warn'][0]);
        $this->assertSame(['Z/99'], $unknown);
    }

    /** Faktura z jiného roku a dvakrát nahraná faktura se samy nezapočítají. */
    public function testDuplicateAndForeignPeriodAreNotPreselected(): void
    {
        $doc = fn(int $id, array $d) => ['id' => $id, 'original_name' => "f$id.pdf", 'state' => 'navrh', 'data' => $this->data($d + ['kind' => 'faktura', 'costs' => [['service' => 5, 'name' => 'Úklid', 'amount' => 1000]]])];
        $m = rzd_merge($this->s, $this->c, $this->units, [$doc(1, ['number' => 'F1']), $doc(2, ['number' => 'F1']), $doc(3, ['number' => 'F2', 'from' => '2023-01-01', 'to' => '2023-12-31']), $doc(4, ['number' => 'F3'])]);
        $this->assertSame([5, 0, 0, 5], array_column($m['costs'], 'service'));
        [$c] = rzd_apply($this->c, $m, array_map(fn($x) => $x['service'], $m['costs']), []);
        $this->assertSame(2000.0, $c['services'][5]['cost'], 'doklady jedné služby se sečtou');
        foreach ($m['costs'] as &$x) {
            $x['was'] = $x['service'];
        }
        unset($x);
        [$c] = rzd_apply($c, $m, array_map(fn() => 6, $m['costs']), []);
        $this->assertSame([0.0, 4000.0], [$c['services'][5]['cost'], $c['services'][6]['cost']], 'přesunuté doklady nezůstanou u původní služby');
    }

    /** Co už výbor zapsal jinak, se samo nepřepíše. */
    public function testDifferentExistingValueIsNotOverwrittenSilently(): void
    {
        $id = (int) array_key_first($this->units);
        rzu_cell_set($this->c, 'osoby', $id, 2.0);
        $d = [['id' => 1, 'original_name' => 'e.pdf', 'state' => 'navrh', 'data' => $this->data(['cols' => ['osoby'], 'rows' => [[unit_name($this->units[$id]), 4]]])]];
        $x = rzd_merge($this->s, $this->c, $this->units, $d)['cols']['1-osoby'];
        $this->assertSame([[$id], false], [$x['over'], $x['on']]);
    }

    public function testCleanDropsUnknownServicesAndNonsense(): void
    {
        $d = $this->data(['kind' => 'virus', 'costs' => [['service' => 99, 'name' => 'X', 'amount' => '1 500,50'], ['service' => 1, 'amount' => 'moc'], 'text'], 'cols' => 'x', 'rows' => 'y', 'from' => '2025-99-99']);
        $this->assertSame(['jine', '', 0, 1500.5, 1], [$d['kind'], $d['from'], $d['costs'][0]['service'], $d['costs'][0]['amount'], count($d['costs'])]);
    }
}
