<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Založení jednotek na telefonu: podle počtu bytů a z API ČÚZK (app/cadastre_lib.php), bez zdvojení při pozdějším importu. */
final class JednotkyNaTelefonuTest extends TestCase
{
    private const ICO = '00025712';

    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('api_ready')) {
            api_ready();   // tabulky založit mimo transakci, ROLLBACK by je zrušil
        }
        db()->beginTransaction();
        q('DELETE FROM user_units');
        q('DELETE FROM units');
        $this->set('site_entrances', 'A');
        $this->set('cadastre_snapshot', '');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['CADASTRE_FAKE'], $GLOBALS['ARES_FAKE']);
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        setting('__reset');
        parent::tearDown();
    }

    private function set(string $k, string $v): void
    {
        q('DELETE FROM settings WHERE `key` = ?', [$k]);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
        setting('__reset');
    }

    private function units(): array
    {
        return array_map(fn($u) => $u['entrance'] . '/' . $u['number'] . ' ' . $u['share'], all('SELECT * FROM units ORDER BY entrance, id'));
    }

    private function text(array $rows): string
    {
        return "Vlastnické právo\tPodíl\n" . implode("\n", array_map(fn($r) => "Novák Jan, Zahradní 12, Brno\nJednotka: $r[0]\t$r[1]", $rows));
    }

    public function testCountCreatesFlatsAndSkipsExisting(): void
    {
        $this->assertSame(3, units_quick_create(['A' => ['1', '3']]));
        $this->assertSame(2, units_quick_create(['A' => ['1', '5']]), 'existující se přeskočí');
        $this->assertSame('byt', val("SELECT kind FROM units WHERE number = '1'"));
        $this->assertSame(4, units_quick_create(['B' => ['13', '14'], 'C' => ['', ''], 'D' => ['1', '2']]), 'prázdný vchod se vynechá');
    }

    public function testBadCountsCreateNothing(): void
    {
        foreach ([[], ['A' => ['', '']], ['A' => ['1', '0']], ['A' => ['1', '-3']], ['A' => ['5', '2']], ['A' => ['1', '201']], ['A' => ['1', '1e3']], ['A' => ['1', '3'], 'B' => ['x', '4']]] as $bad) {
            $this->assertIsString(units_quick_create($bad), json_encode($bad));
        }
        $this->assertSame([], $this->units());
    }

    public function testLaterImportFillsQuickFlatsInsteadOfDuplicating(): void
    {
        units_quick_create(['A' => ['1', '2']]);
        $r = cadastre_units_save(parse_cadastre($this->text([['1200/1', '1/2'], ['1200/2', '1/2']])));
        $this->assertSame(['new' => 0, 'updated' => 2, 'removed' => 0], $r);
        $this->assertSame(['A/1 1/2', 'A/2 1/2'], $this->units());
    }

    public function testHouseWithMoreNumbersKeepsAccountsOnTheSameFlat(): void
    {
        units_quick_create(['A' => ['1', '4']]);
        $id = (int) val("SELECT id FROM units WHERE number = '3'");
        $uid = (int) val('SELECT id FROM users LIMIT 1');
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$uid, $id]);
        $r = cadastre_units_save(parse_cadastre($this->text([['1200/1', '1/4'], ['1200/2', '1/4'], ['1201/3', '1/4'], ['1201/4', '1/4']])));
        $this->assertSame(0, $r['new']);
        $this->assertSame(['1200/1 1/4', '1200/2 1/4', '1201/3 1/4', '1201/4 1/4'], $this->units());
        $this->assertSame('1201', val('SELECT u.entrance FROM units u JOIN user_units x ON x.unit_id = u.id WHERE x.user_id = ?', [$uid]), 'účet zůstal u svého bytu');
    }

    public function testAmbiguousOrFilledFlatIsNeverRenamed(): void
    {
        units_quick_create(['A' => ['1', '2']]);
        q("UPDATE units SET owner_note = 'Dvořák Karel' WHERE number = '2'");
        // číslo 1 je v katastru dvakrát, číslo 2 už má vlastníka
        cadastre_units_save(parse_cadastre($this->text([['1200/1', '1/3'], ['1201/1', '1/3'], ['1201/2', '1/3']])));
        $this->assertContains('A/1 ', $this->units());
        $this->assertContains('A/2 ', $this->units());
    }

    private function fakeApi(array $cps = [1200], array $codes = []): void
    {
        $GLOBALS['ARES_FAKE'] = fn(string $p) => $p === '/ekonomicke-subjekty/' . self::ICO ? ['sidlo' => ['kodAdresnihoMista' => 25133616]] : null;
        $GLOBALS['CADASTRE_FAKE'] = function (string $p) use ($cps, $codes): array {
            if (isset($codes[$p])) {
                return [$codes[$p], null];
            }
            $unit = fn(int $n, string $use, int $c) => [200, ['data' => ['id' => 700 + $n, 'cisloJednotky' => $n, 'zpusobVyuziti' => ['kod' => 1, 'nazev' => $use], 'podilNaSpolecnychCastechDomu' => ['citatel' => $c, 'jmenovatel' => 100]]]];
            return match ($p) {
                '/Stavby/AdresniMisto/25133616' => [200, ['data' => ['id' => 9, 'cislaDomovni' => $cps, 'castObce' => ['kod' => 1, 'nazev' => 'Veveří'], 'jednotky' => [['id' => 703, 'cisloJednotky' => 3], ['id' => 701, 'cisloJednotky' => 1], ['id' => 702, 'cisloJednotky' => 2]]]]],
                '/Jednotky/701' => $unit(1, 'byt', 45),
                '/Jednotky/702' => $unit(2, 'garáž', 10),
                '/Jednotky/703' => $unit(3, 'jiný nebytový prostor', 45),
                default => [404, null],
            };
        };
    }

    public function testApiLoadsUnitsWithSharesAndKeepsOwners(): void
    {
        $this->fakeApi();
        units_quick_create(['A' => ['1', '1']]);
        q("UPDATE units SET owner_note = 'Dvořák Karel'");
        $r = cadastre_api_house(self::ICO);
        $this->assertTrue($r['ok'], $r['error'] ?? '');
        $this->assertSame(['1200/1', '1200/2', '1200/3'], array_keys($r['parsed']['units']));
        $this->assertSame(['byt', 'garaz', 'nebyt'], array_values(array_column($r['parsed']['units'], 'kind')));
        $this->assertEqualsWithDelta(1.0, $r['parsed']['total'], 1e-9);
        $this->assertSame('č. p. 1200, Veveří', $r['parsed']['meta']['stavba']);
        $this->assertSame(['new' => 2, 'updated' => 1, 'removed' => 0], cadastre_units_save($r['parsed']));
        $this->assertSame('Dvořák Karel', val("SELECT owner_note FROM units WHERE number = '1'"), 'API vlastníky nemá, zapsaní zůstanou');
        $this->assertNull(cadastre_snapshot(), 'bez vlastníků se snímek pro porovnání nemění');
    }

    public function testApiIsAllOrNothing(): void
    {
        foreach ([[[1200, 1201], []], [[1200], ['/Jednotky/702' => 429]], [[1200], ['/Stavby/AdresniMisto/25133616' => 404]], [[1200], ['/Stavby/AdresniMisto/25133616' => 0]]] as [$cps, $codes]) {
            $this->fakeApi($cps, $codes);
            $r = cadastre_api_house(self::ICO);
            $this->assertFalse($r['ok']);
            $this->assertStringContainsString('počet bytů', $r['error']);
        }
        $this->assertFalse(cadastre_api_house('123')['ok'], 'bez platného IČO se nikam nevolá');
        $this->assertFalse(cadastre_api_ready(), 'bez klíče se tlačítko nenabízí');
    }

    /** Rozhodnutí provozovatele 30. 12. 2026: dokud není klíč ke katastru, telefon jednotky nezakládá a odkáže na počítač. */
    public function testPhoneSendsToComputerWithoutKey(): void
    {
        $html = $this->page();
        $this->assertMatchesRegularExpression('/class="card form no-phone" id="z-textu"/', $html);
        $this->assertStringContainsString('class="card only-phone" id="na-pocitaci"', $html);
        $this->assertMatchesRegularExpression('/class="card form no-phone" id="podle-poctu"/', $html);
        $this->assertStringContainsString("btn-small no-phone\" href=\"<?= url('/admin/start/jdi/jednotky')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/start.php'));
        $this->assertStringContainsString('.no-phone { display: none !important; }', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'));
    }

    private function page(array $vars = []): string
    {
        $this->loginAs('admin');
        extract($vars + ['text' => '', 'parsed' => null, 'existing' => [], 'apiError' => '']);
        if (!function_exists('help_link')) {
            $route = static fn() => null;
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/admin/units_import.php';
        return (string) ob_get_clean();
    }

    public function testPageAsksForCountOnlyWhenHouseIsEmpty(): void
    {
        $html = $this->page();
        $this->assertStringContainsString('name="count"', $html);
        $this->assertStringNotContainsString('id="z-katastru"', $html);
        $this->set('site_entrances', 'A,B');
        $this->assertStringContainsString('name="od[B]"', $this->page());
        $this->assertStringNotContainsString('id="podle-poctu"', $this->page(['existing' => ['A/1' => ['share' => '', 'owner_note' => '']]]));
    }

    public function testApiPreviewDoesNotPretendToKnowOwners(): void
    {
        $this->fakeApi();
        $html = $this->page(['parsed' => cadastre_api_house(self::ICO)['parsed']]);
        $this->assertStringContainsString('name="source" value="api"', $html);
        $this->assertStringContainsString('Uložit 3 jednotek', $html);
        $this->assertStringNotContainsString('Vlastník dle evidence', $html);
    }

    public function testStartStepIsDoneAfterCountAndRemindsShares(): void
    {
        units_quick_create(['A' => ['1', '6']]);
        $s = start_steps()['jednotky'];
        $this->assertTrue($s['done']);
        $this->assertStringContainsString('Zbývají podíly a vlastníci', $s['problem']);
    }
}
