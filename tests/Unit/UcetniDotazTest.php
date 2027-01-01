<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Podklad pro účetní (app/ext/ucetnidotaz_lib.php): odkaz, odpovědi a součty smyšleného příkladu. */
final class UcetniDotazTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        udot_schema();
        pq('DELETE FROM accountant_answers');
        pset_save('udot_code', '');
        pset_save('udot_done_at', '');
    }
    private static function view(string $name, array $data): string
    {
        extract($data);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/podklad/' . $name . '.php';
        return (string) ob_get_clean();
    }

    public function testLinkWorksOnlyWithCurrentCode(): void
    {
        $this->assertSame('', udot_link());
        $this->assertFalse(udot_code_ok(''), 'bez vytvořeného odkazu je stránka zavřená');
        udot_code_new();
        $old = udot_code();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $old);
        $this->assertTrue(udot_code_ok($old));
        $this->assertStringEndsWith('/pro-ucetni/' . $old, udot_link());
        udot_code_new();
        $this->assertFalse(udot_code_ok($old), 'starý odkaz přestal platit');
    }

    public function testAnswersAreSavedChangedAndCleared(): void
    {
        $this->assertFalse(udot_save('neexistuje', 'ano', ''));
        $this->assertTrue(udot_save('predpis-opravy', 'ne', " Používáme 951.\r\nDůvod: stanovy. "));
        $this->assertSame(['ne', "Používáme 951.\nDůvod: stanovy."], array_slice(array_values(udot_answers()['predpis-opravy']), 1, 2));
        udot_save('predpis-opravy', 'ano', '');
        udot_save('format', 'cokoli', 'POHODA');
        udot_save('format', '', str_repeat('á', UDOT_NOTE_MAX + 5));
        $this->assertSame(UDOT_NOTE_MAX, mb_strlen(udot_answers()['format']['note']));
        udot_save(UDOT_GENERAL, 'ano', 'Pokladna');
        $this->assertSame('', udot_answers()[UDOT_GENERAL]['answer']);
        $this->assertSame(['total' => count(udot_items()), 'done' => 2, 'ano' => 1, 'ne' => 0, 'note' => 1], udot_progress(), 'poznámka k celku se do počtu bodů nepočítá');
        udot_save('format', '', ' ');
        $this->assertArrayNotHasKey('format', udot_answers());
        udot_save_all(['oprava' => 'ne', 'sprava' => ['x']], ['oprava' => 'jinak']);
        $this->assertSame('jinak', udot_answers()['oprava']['note']);
        $this->assertArrayNotHasKey('sprava', udot_answers());
    }

    public function testOperatorGetsOneMailPerHour(): void
    {
        $prev = pset('contact_email');
        pset_save('contact_email', 'provoz@example.cz');
        $before = count($this->mails());
        $this->assertFalse(operator_todo()['podklad-ucetni']['ready']);
        udot_finish();
        udot_finish();
        $this->assertTrue(operator_todo()['podklad-ucetni']['ready']);
        pset_save('contact_email', $prev);
        $this->assertCount($before + 1, $this->mails());
    }

    public function testDataIsComplete(): void
    {
        $sum = 0;
        foreach (udot_sections() as $s) {
            $sum += count($s['items']);
            foreach ($s['items'] as $id => $it) {
                $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $id);
                $this->assertNotSame('', $it['title']);
                foreach ($it['entries'] ?? [] as [$what, $md, $d, $kc]) {
                    foreach ([$md, $d] as $a) {
                        $this->assertTrue(in_array($a, ['5xx', '6xx'], true) || ucd_account_ok($a), "$id: účet $a");
                    }
                    $this->assertGreaterThan(0, $kc);
                }
                foreach ($it['table'] ?? [] as $row) {
                    $this->assertCount(count($it['table'][0]), $row, $id);
                }
            }
        }
        $this->assertCount($sum, udot_items(), 'klíče bodů se neopakují');
        $this->assertArrayNotHasKey(UDOT_GENERAL, udot_items());
    }

    /** Rozvaha a výkaz zisku a ztráty v podkladu musí vyjít ze zápisů celého roku. */
    public function testYearExampleGivesTheStatements(): void
    {
        $items = udot_items();
        $ledger = ucd_ledger(array_map(fn($e) => ['md' => $e[1], 'd' => $e[2], 'amount' => $e[3]], $items['cely-rok']['entries']));
        $profit = 0;
        $expected = ['rozvaha' => [], 'vysledovka' => []];
        foreach ($ledger as $acc => $s) {
            $acc = (string) $acc;
            if (abs($s['balance']) < 0.005) {
                continue;
            }
            $pl = in_array($acc[0], ['5', '6'], true);
            $profit -= $pl ? $s['balance'] : 0;
            $expected[$pl ? 'vysledovka' : 'rozvaha'][$acc] = $s['balance'];
        }
        $this->assertEqualsWithDelta(1000, $profit, 0.005);
        $this->assertArrayNotHasKey('961', $expected['rozvaha'], 'počáteční stavy jsou vyrovnané');
        foreach (['rozvaha', 'vysledovka'] as $k) {
            $shown = [];
            $sum = [0, 0];
            foreach (array_slice($items[$k]['table'], 1) as [$name, $left, $right]) {
                if ($name === 'Celkem') {
                    $this->assertSame($sum, [$left, $right], $k);
                    continue;
                }
                $sum = [$sum[0] + (int) $left, $sum[1] + (int) $right];
                if (preg_match('/^\d/', $name)) {
                    $shown[explode(' ', $name)[0]] = (float) ((int) $left - (int) $right);
                } else {
                    $this->assertEqualsWithDelta($profit, $right, 0.005);
                }
            }
            ksort($shown, SORT_STRING);
            ksort($expected[$k], SORT_STRING);
            $this->assertEquals($expected[$k], $shown, $k);
        }
    }

    public function testPagesShowItemsAndEscapeNotes(): void
    {
        udot_save('oprava', 'ne', '<script>x</script>');
        $data = ['c' => UDOT_KINDS['ucetni'], 'sections' => udot_sections(), 'answers' => udot_answers(), 'p' => udot_progress(), 'general' => UDOT_GENERAL, 'archive' => []];
        $page = self::view('stranka', $data + ['action' => '/pro-ucetni/x']);
        $this->assertSame(count(udot_items()) + 1, substr_count($page, 'data-udot-item='));
        $this->assertStringContainsString('name="a[oprava]" value="ne" checked', $page);
        $this->assertStringNotContainsString('<script>x', $page);
        $this->assertStringNotContainsString('<script>x', self::view('console', $data + ['link' => 'https://example.cz/pro-ucetni/x', 'doneAt' => '']));
        $this->assertSame('podpora', console_current('/podklad-ucetni')[0]);
    }

    public function testPageIsNotPublic(): void
    {
        $this->assertArrayNotHasKey('/pro-ucetni', PLATFORM_SEO_PAGES);
    }
}
