<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Štítky na zvonky a schránky (app/ext/stitky_lib.php): jména z evidence, nájemník, ruční text a vynechání,
 * pořadí a filtr vchodu, rozložení na arch, kalibrace, ořezové značky, CSS v mm a limit šablon v edici Zdarma.
 */
final class StitkyTest extends TestCase
{
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        stitky_ready();
        q('DELETE FROM label_templates');
        q('DELETE FROM label_overrides');
    }

    protected function tearDown(): void
    {
        q('DELETE FROM label_templates');
        q('DELETE FROM label_overrides');
        foreach ($this->units as $id) {
            q('DELETE FROM user_units WHERE unit_id = ?', [$id]);
            q('DELETE FROM units WHERE id = ?', [$id]);
        }
        q("DELETE FROM users WHERE email LIKE 'stitky-%@example.cz'");
        parent::tearDown();
    }

    private function unit(string $entrance, string $number, string $floor, string $owner): int
    {
        q('INSERT INTO units (entrance, number, floor, owner_note) VALUES (?,?,?,?)', [$entrance, $number, $floor, $owner]);
        return $this->units[] = (int) db()->lastInsertId();
    }
    private function account(int $unit, string $name, string $kind): void
    {
        q("INSERT INTO users (email, name, password_hash, role, kind) VALUES (?,?,?,'resident',?)", ['stitky-' . bin2hex(random_bytes(3)) . '@example.cz', $name, NO_PASSWORD, $kind]);
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [(int) db()->lastInsertId(), $unit]);
    }
    /** Jmenovky jen pro jednotky založené v testu (ukázkový dům má vlastní). */
    private function mine(array $t): array
    {
        return array_values(array_filter(stitky_labels($t), fn($l) => in_array($l['unit_id'], $this->units, true)));
    }

    public function testPeopleParsing(): void
    {
        $this->assertSame([['first' => 'Petr', 'last' => 'Novák'], ['first' => 'Marie', 'last' => 'Nováková']], stitky_people('Novák Petr a Nováková Marie (SJM)'));
        $this->assertSame([['first' => 'Jana', 'last' => 'Výborová']], stitky_people('Ing. Výborová Jana, Ph.D.'));
        $this->assertSame([['first' => 'Jana', 'last' => 'Nováková']], stitky_people('Jana Nováková', 'jmeno'));
        $this->assertSame([['first' => 'Pavel', 'last' => 'Marek'], ['first' => 'Eva', 'last' => 'Marková']], stitky_people("Marek Pavel (1/2); Marková Eva (1/2)"));
        $this->assertSame([['first' => '', 'last' => 'Lipová 12 s.r.o.']], stitky_people('Lipová 12 s.r.o.'));
        $this->assertSame([['first' => 'Petr', 'last' => 'Novák']], stitky_people('Novák Petr; Novák Petr'), 'stejná osoba jednou');
        $this->assertSame([], stitky_people(''));
        // Katastr píše společné jmění manželů předponou „SJ“ / „SJM“ – na jmenovku nepatří (dřív vznikalo „SJ, Nováková“).
        $this->assertSame([['first' => 'Petr', 'last' => 'Novák'], ['first' => 'Marie', 'last' => 'Nováková']], stitky_people('SJ Novák Petr a Nováková Marie'));
        $this->assertSame([['first' => 'Petr', 'last' => 'Novák'], ['first' => 'Marie', 'last' => 'Nováková']], stitky_people('SJM Novák Petr a Nováková Marie'));
    }

    /** Rodina jedním jménem: pravidla české přechýlení, bez AI. */
    public function testFamilyName(): void
    {
        $t = stitky_normalize([]);
        $f = fn(string $owners) => stitky_format(stitky_people($owners), $t);
        $this->assertSame('Novákovi', $f('SJ Novák Petr a Nováková Marie'));
        $this->assertSame('Svobodovi', $f('Svoboda Jan a Svobodová Eva'));
        $this->assertSame('Šimkovi', $f('Šimek Karel a Šimková Jana'));
        $this->assertSame('Němcovi', $f('Němec Ota; Němcová Iva'));
        $this->assertSame('Havlovi', $f('Havel Petr a Havlová Olga'));
        $this->assertSame('Černí', $f('Černý Jan a Černá Eva'));
        $this->assertSame('Novákovi', $f('Nováková Eva a Nováková Jana'), 'matka a dcera');
        $this->assertSame('Jirků', $f('Jirků Jan a Jirků Eva'), 'nesklonné příjmení');
        $this->assertSame('Novák, Dvořáková', $f('Novák Petr a Dvořáková Eva'), 'různá příjmení zůstanou');
        $this->assertSame('Novák', $f('Novák Petr; Novák Jan'), 'dva muži: bez ženské podoby nic nenavrhne');
        $this->assertSame('Dvořáková-Procházková, Procházka', $f('Dvořáková-Procházková Eva a Procházka Jan'));
        $this->assertSame('Novák', $f('Novák Petr'), 'jeden vlastník');
        $this->assertSame('Petr a Marie Novákovi', stitky_format(stitky_people('Novák Petr a Nováková Marie'), stitky_normalize(['names' => 'cele'])));
        $this->assertSame('Novák', stitky_format(stitky_people('Novák Petr a Nováková Marie'), stitky_normalize(['all' => '0'])), 'jen první vlastník');
    }

    public function testFormatModes(): void
    {
        $p = stitky_people('Novák Petr a Nováková Marie');
        $t = stitky_normalize([]);
        $this->assertSame('Novákovi', stitky_format($p, $t), 'výchozí: rodina jedním jménem');
        $this->assertSame('Novák, Nováková', stitky_format($p, stitky_normalize(['family' => '0'])));
        $this->assertSame('Novák', stitky_format($p, stitky_normalize(['all' => '0'])));
        $this->assertSame('Petr a Marie Novákovi', stitky_format($p, stitky_normalize(['names' => 'cele'])));
        $this->assertSame('Petr Novák, Marie Nováková', stitky_format($p, stitky_normalize(['names' => 'cele', 'family' => '0'])));
        $this->assertSame('', stitky_format($p, stitky_normalize(['names' => 'zadne'])));
        $this->assertSame('Dvořák', stitky_format(stitky_people('Dvořák Tomáš a Dvořák Jan'), $t), 'stejné příjmení jednou');
    }

    public function testNormalizeClampsValues(): void
    {
        $t = stitky_normalize(['name' => '  ', 'w' => '62,5', 'h' => '-3', 'cols' => '99', 'rows' => '0', 'font' => 'comic', 'size' => '200', 'ox' => '-1,5', 'entrance' => 'Z', 'start' => '999', 'bold' => '0']);
        $this->assertSame('Zvonkové tablo', $t['name']);
        $this->assertSame(62.5, $t['w']);
        $this->assertSame(5.0, $t['h']);
        $this->assertSame(10, $t['cols']);
        $this->assertSame(1, $t['rows']);
        $this->assertSame('sans', $t['font']);
        $this->assertSame(48, $t['size']);
        $this->assertSame(-1.5, $t['ox']);
        $this->assertSame('*', $t['entrance'], 'neznámý vchod = všechny');
        $this->assertSame(10, $t['start'], 'start nejvýš počet štítků na archu');
        $this->assertSame(0, $t['bold']);
    }

    public function testLabelsFromEvidenceTenantOverrideAndSkip(): void
    {
        $a = $this->unit('A', '901', '9', 'Novák Petr a Nováková Marie (SJM)');
        $b = $this->unit('A', '902', '9', 'Dvořák Tomáš');
        $c = $this->unit('A', '903', '9', '');
        $this->account($b, 'Lukáš Černý', 'tenant');
        $this->account($c, 'Hana Procházková', 'owner');

        $t = stitky_normalize(['family' => '0']);
        $l = array_column($this->mine($t), null, 'unit_id');
        $this->assertSame('Novák, Nováková', $l[$a]['text']);
        $this->assertSame('Dvořák', $l[$b]['text'], 'bez volby nájemníka vlastník');
        $this->assertSame('Procházková', $l[$c]['text'], 'prázdná evidence → účet vlastníka');

        $l = array_column($this->mine(stitky_normalize(['tenant' => '1', 'family' => '0'])), null, 'unit_id');
        $this->assertSame('Černý', $l[$b]['text'], 'u jednotky s nájemníkem nájemník');
        $this->assertTrue($l[$b]['tenant']);
        $this->assertSame('Novák, Nováková', $l[$a]['text'], 'bez nájemníka zůstává vlastník');

        stitky_overrides_save([$a, $b], [$a => '  Nováková ', $b => ''], [$b => '1']);
        $l = array_column($this->mine($t), null, 'unit_id');
        $this->assertSame('Nováková', $l[$a]['text']);
        $this->assertSame('Novák, Nováková', $l[$a]['auto'], 'evidence zůstává vidět');
        $this->assertTrue($l[$b]['skip']);
        $print = array_column(stitky_print_labels($t, $this->mine($t)), 'unit_id');
        $this->assertNotContains($b, $print, 'vynechaná jednotka se netiskne');
        $this->assertContains($a, $print);

        // Uložení jen viditelných jednotek nesmaže ruční text jinde.
        stitky_overrides_save([$c], [], []);
        $this->assertSame('Nováková', stitky_overrides()[$a]['text']);
        stitky_overrides_save([$a, $b], [], []);
        $this->assertSame([], array_intersect_key(stitky_overrides(), [$a => 1, $b => 1]));
    }

    public function testOrderAndEntranceFilter(): void
    {
        $x1 = $this->unit('A', '911', '1', 'Alfa Jan');
        $x2 = $this->unit('A', '910', '3', 'Beta Jan');
        $y1 = $this->unit('B', '905', '2', 'Gama Jan');
        $ids = fn(array $t) => array_column($this->mine($t), 'unit_id');
        $this->assertSame([$x2, $x1, $y1], $ids(stitky_normalize(['order' => 'vchod'])));
        $this->assertSame([$y1, $x2, $x1], $ids(stitky_normalize(['order' => 'cislo'])));
        $this->assertSame([$x1, $y1, $x2], $ids(stitky_normalize(['order' => 'patro'])));
        $this->assertSame([$x2, $y1, $x1], $ids(stitky_normalize(['order' => 'patro_desc'])));
        $only = $this->mine(['entrance' => 'B'] + stitky_normalize([]));
        $this->assertSame([$y1], array_column($only, 'unit_id'));
    }

    public function testSheetsStartPositionAndCss(): void
    {
        $t = stitky_normalize(['cols' => '2', 'rows' => '2', 'start' => '3', 'w' => '70', 'h' => '20', 'ml' => '10', 'mt' => '15', 'gx' => '5', 'gy' => '2', 'ox' => '1,5', 'oy' => '-1']);
        $labels = array_map(fn($i) => ['text' => 'L' . $i], range(1, 4));
        $sheets = stitky_sheets($t, $labels);
        $this->assertCount(2, $sheets);
        $this->assertNull($sheets[0][0]);
        $this->assertNull($sheets[0][1]);
        $this->assertSame('L1', $sheets[0][2]['text']);
        $this->assertSame('L3', $sheets[1][0]['text']);
        $this->assertNull($sheets[1][3]);
        $this->assertSame([], stitky_sheets($t, []));

        $this->assertSame([11.5, 14.0], stitky_pos($t, 0), 'okraj + kalibrace');
        $this->assertSame([86.5, 36.0], stitky_pos($t, 3), 'druhý sloupec a řádek s mezerami');
        $css = stitky_css($t);
        $this->assertStringContainsString('@page { size: A4 portrait; margin: 0; }', $css);
        $bare = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout_bare.php');
        $this->assertGreaterThan(strpos($bare, "asset('style.css')"), strpos($bare, "HEAD_EXTRA"), 'styl archu za style.css – jinak vyhrají okraje běžného tisku (oprava 12/2026)');
        $this->assertStringContainsString('.stitky-l { width: 70mm; height: 20mm;', $css);
        $this->assertStringContainsString('.stitky-l.p3 { left: 86.5mm; top: 36mm; }', $css);
        $this->assertStringNotContainsString('<', $css);
    }

    public function testCropMarksOnlyWhereMarginAllows(): void
    {
        $t = stitky_normalize(['cols' => '3', 'rows' => '14', 'w' => '60', 'h' => '18', 'ml' => '15', 'mt' => '22,5', 'gx' => '0', 'gy' => '0']);
        $marks = stitky_marks($t);
        // Bez mezer: 4 svislé hrany × nahoře a dole, 15 vodorovných hran × vlevo a vpravo.
        $this->assertCount(4 * 2 + 15 * 2, $marks);
        foreach ($marks as [$x, $y, $w, $h]) {
            $this->assertGreaterThanOrEqual(0, $x);
            $this->assertGreaterThanOrEqual(0, $y);
            $this->assertLessThanOrEqual(5, max($w, $h));
            // Značka nezasahuje do plochy štítků (15–195 × 22,5–274,5 mm).
            $inside = $x + $w > 15 && $x < 195 && $y + $h > 22.5 && $y < 274.5;
            $this->assertFalse($inside, "značka $x/$y");
        }
        $this->assertSame([], stitky_marks(stitky_normalize(['marks' => '0'])));
        $this->assertCount(0, stitky_marks(stitky_normalize(['ml' => '1', 'mt' => '1', 'cols' => '2', 'rows' => '2', 'w' => '104', 'h' => '147,5'])), 'bez okraje žádné značky');
    }

    public function testWarningsWhenSheetOverflows(): void
    {
        $this->assertSame([], stitky_warnings(stitky_normalize([])));
        $w = stitky_warnings(stitky_normalize(['cols' => '4', 'w' => '60', 'ml' => '15']));
        $this->assertCount(1, $w);
        $this->assertStringContainsString('šířku archu A4 o 45 mm', $w[0]);
    }

    public function testFreeEditionHasOneTemplate(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['stitky'][0]);
        $this->assertNull(PLAN_FEATURES['stitky'][3], 'štítky samotné jsou ve všech edicích');
        $this->assertTrue(stitky_can_add());
        $id = stitky_save(0, ['name' => 'Zvonky']);
        $this->assertIsInt($id);
        $this->assertTrue(stitky_can_add(), 'ukázkový dům má Premium – další šablona jde');
        $id2 = stitky_save(0, ['name' => 'Schránky', 'w' => '70', 'number' => '1']);
        $this->assertIsInt($id2);
        $this->assertSame(70.0, stitky_template($id2)['w']);
        $this->assertSame(1, stitky_template($id2)['number']);
        $this->assertSame(['Zvonky', 'Schránky'], array_column(stitky_templates(), 'name'));
        $this->assertSame($id, stitky_save($id, ['name' => 'Zvonky A']));
        $this->assertSame('Zvonky A', stitky_template($id)['name']);
        stitky_delete($id2);
        $this->assertNull(stitky_template($id2));
        $this->assertIsString(stitky_save(99999, []), 'neexistující šablona');

    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFreeEditionAllowsOneTemplate(): void
    {
        $old = pq("SELECT billing, plan, paid_until, trial_ends FROM tenants WHERE slug = 'dum'")->fetch(\PDO::FETCH_ASSOC);
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        try {
            $this->assertSame('free', plan_edition());
            $this->assertTrue(stitky_can_add(), 'první šablona i ve Zdarma');
            $id = stitky_save(0, ['name' => 'Zvonky']);
            $this->assertIsInt($id);
            $this->assertFalse(stitky_can_add());
            $this->assertStringContainsString('jednu šablonu', (string) stitky_save(0, ['name' => 'Schránky']));
            $this->assertSame($id, stitky_save($id, ['name' => 'Zvonky A']), 'stávající šablonu upravit jde');
        } finally {
            pq('UPDATE tenants SET billing = ?, plan = ?, paid_until = ?, trial_ends = ? WHERE slug = ?', [$old['billing'], $old['plan'], $old['paid_until'], $old['trial_ends'], 'dum']);
            q('DELETE FROM label_templates');
        }
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $r = (string) file_get_contents($root . '/app/ext/routes_stitky.php');
        $this->assertSame(5, substr_count($r, 'require_admin();'), 'všechny adresy jen pro správce (komise jen čte)');
        $v = (string) file_get_contents($root . '/app/views/ext/stitky/admin.php');
        $this->assertSame(substr_count($v, '<form'), substr_count($v, 'csrf_field()'));
        $this->assertStringContainsString('jen se souhlasem obyvatele', $v);
        $this->assertStringContainsString('name="skip[', $v);
        $this->assertStringContainsString('/admin/jednotky/stitky', (string) file_get_contents($root . '/app/views/admin/units.php'));
        $p = (string) file_get_contents($root . '/app/views/ext/stitky/print.php');
        $this->assertStringNotContainsString('style=', $p, 'CSP: žádné vložené styly');
    }
}
