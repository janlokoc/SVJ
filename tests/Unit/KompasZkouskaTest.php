<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kompas – testy naostro (app/ext/kompaszk_lib.php): stavba jako u jednotné přijímací zkoušky a bodování podle jejích pravidel. Smyšlená data. */
final class KompasZkouskaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        kompas_exam_schema();
        kompas_pdo()->exec('DELETE FROM kompas_accounts');
    }

    private function child(): int
    {
        [$acc] = kompas_register('rodic@example.test', 'modry-slon-skace-42', 'modry-slon-skace-42');
        return (int) kompas_child_add((int) $acc, 'Kuba', 70)[0];
    }

    /** Odpovědi, které dají plný počet bodů ve všech strojově hodnocených úlohách. */
    private static function perfect(array $t): array
    {
        $a = [];
        foreach ($t['items'] as $it) {
            $n = $it['n'];
            $a[$n] = match ($it['type']) {
                'choice' => $it['correct'],
                'dich' => array_map(fn($p) => $p['correct'] ? 'A' : 'N', array_values($it['parts'])),
                'match' => array_column($it['parts'], 'correct'),
                'order' => $it['correct'],
                'open' => array_map(fn($p) => !empty($p['words']) ? implode(', ', array_slice($p['words'], 0, (int) $p['pts'])) : (string) $p['accept'][0], array_values($it['parts'])),
                default => null,
            };
        }
        return $a;
    }

    public function testEveryMockTestCopiesTheRealExamFormat(): void
    {
        $files = glob(__DIR__ . '/../../app/ext/kompas_testy/*.php');
        $this->assertGreaterThanOrEqual(2, count($files));
        foreach ($files as $f) {
            $t = require $f;
            $this->assertSame(basename($f, '.php'), $t['id']);
            $this->assertSame([], kompas_exam_problems($t), $t['id']);
            $this->assertSame(KOMPAS_FORMAT[$t['subject']]['items'], count($t['items']), $t['id']);
            $this->assertSame(50, array_sum(array_column($t['items'], 'max')), $t['id']);
        }
        $this->assertEqualsCanonicalizing(['M', 'CJ'], array_keys(array_count_values(array_column(kompas_exams(), 'subject'))), 'aspoň jeden test z každého předmětu');
        $m = kompas_exam('m9-01');
        $types = array_count_values(array_column($m['items'], 'type'));
        $this->assertSame(11, ($types['open'] ?? 0) + ($types['wide'] ?? 0), 'matematika: 11 otevřených úloh');
        $this->assertSame(5, ($types['choice'] ?? 0) + ($types['dich'] ?? 0) + ($types['match'] ?? 0), 'matematika: 5 uzavřených úloh');
        $this->assertSame(70, $m['minutes']);
        $this->assertSame(60, kompas_exam('c9-01')['minutes']);
    }

    public function testFormatCheckCatchesBrokenTest(): void
    {
        $t = kompas_exam('m9-01');
        $t['items'][0]['max']++;
        $this->assertNotSame([], kompas_exam_problems($t));
        $t = kompas_exam('c9-01');
        array_pop($t['items']);
        $this->assertNotSame([], kompas_exam_problems($t));
        $t = kompas_exam('m9-01');
        $t['items'][0]['figure'] = '<svg style="x"></svg>';
        $this->assertStringContainsString('obrázek', implode(' ', kompas_exam_problems($t)));
    }

    public function testPerfectAnswersGiveFullPointsAndBlankGivesZero(): void
    {
        foreach (kompas_exams() as $t) {
            $self = [];
            foreach ($t['items'] as $it) {
                if ($it['type'] === 'wide') {
                    $self[$it['n']] = array_column($it['parts'], 'pts');
                }
            }
            $r = kompas_score_exam($t, self::perfect($t), $self);
            $this->assertSame(50, $r['score'], $t['id']);
            $this->assertFalse($r['pending']);
            $this->assertSame(50, array_sum(array_column($r['topics'], 'max')));
            $blank = kompas_score_exam($t, []);
            $this->assertSame(0, $blank['score'], $t['id'] . ': bez odpovědí 0 bodů, nikdy záporné');
            $this->assertSame((bool) array_filter($t['items'], fn($i) => $i['type'] === 'wide'), $blank['pending']);
        }
    }

    public function testChoiceIsAllOrNothing(): void
    {
        $it = ['type' => 'choice', 'max' => 2, 'options' => ['a', 'b', 'c', 'd', 'e'], 'correct' => 3];
        $this->assertSame(2, kompas_score_item($it, 3)['pts']);
        $this->assertSame(2, kompas_score_item($it, '3')['pts']);
        $this->assertSame(0, kompas_score_item($it, 2)['pts']);
        $this->assertSame(0, kompas_score_item($it, null)['pts']);
        $this->assertSame(0, kompas_score_item($it, '')['pts']);
    }

    public function testDichotomousBundleIsScoredAsWhole(): void
    {
        $m = ['type' => 'dich', 'max' => 4, 'labels' => ['A', 'N'], 'score' => [3 => 4, 2 => 2], 'parts' => [['correct' => true], ['correct' => false], ['correct' => true]]];
        $this->assertSame(4, kompas_score_item($m, ['A', 'N', 'A'])['pts']);
        $this->assertSame(2, kompas_score_item($m, ['A', 'N', 'N'])['pts']);
        $this->assertSame(2, kompas_score_item($m, ['A', 'N'])['pts'], 'chybějící podúloha = chyba');
        $this->assertSame(0, kompas_score_item($m, ['A', 'A', 'N'])['pts'], 'jedna správně = 0 bodů');
        $c = ['type' => 'dich', 'max' => 2, 'labels' => ['A', 'N'], 'score' => [4 => 2, 3 => 1], 'parts' => [['correct' => true], ['correct' => true], ['correct' => false], ['correct' => true]]];
        $this->assertSame([2, 1, 0], [kompas_score_item($c, ['A', 'A', 'N', 'A'])['pts'], kompas_score_item($c, ['A', 'A', 'N', 'N'])['pts'], kompas_score_item($c, ['A', 'N', 'A', 'A'])['pts']]);
    }

    public function testMatchingPerPartAndOrderingAllOrNothing(): void
    {
        $m = ['type' => 'match', 'max' => 6, 'per' => 2, 'options' => array_fill_keys(['A', 'B', 'C', 'D', 'E', 'F'], 'x'), 'parts' => [['correct' => 'C'], ['correct' => 'E'], ['correct' => 'A']]];
        $this->assertSame(6, kompas_score_item($m, ['C', 'E', 'A'])['pts']);
        $this->assertSame(4, kompas_score_item($m, ['c', 'E', 'B'])['pts']);
        $this->assertSame(0, kompas_score_item($m, [])['pts']);
        $o = ['type' => 'order', 'max' => 3, 'correct' => 'DAFBEC'];
        $this->assertSame(3, kompas_score_item($o, 'DAFBEC')['pts']);
        $this->assertSame(3, kompas_score_item($o, ['d', 'a', 'f', 'b', 'e', 'c'])['pts']);
        $this->assertSame(0, kompas_score_item($o, 'DAFBCE')['pts'], 'dvě zaměněné části = 0 bodů, nikdy 1 nebo 2');
    }

    public function testOpenAnswersAcceptEquivalentNotation(): void
    {
        $exact = ['accept' => ['4/3'], 'numeric' => false, 'pts' => 1];
        $this->assertTrue(kompas_open_ok($exact, ' 4 / 3 '));
        $this->assertFalse(kompas_open_ok($exact, '8/6'), 'zlomek v základním tvaru se vyžaduje přesně');
        $num = ['accept' => ['0,5'], 'numeric' => true, 'pts' => 1, 'unit' => 'km'];
        foreach (['0,5', '0.50', '1/2', '0,5 km', '0,5km.'] as $ok) {
            $this->assertTrue(kompas_open_ok($num, $ok), $ok);
        }
        $this->assertFalse(kompas_open_ok($num, '5'));
        $this->assertFalse(kompas_open_ok($num, ''));
        $expr = ['accept' => ['(3x-4)^2'], 'pts' => 1];
        $this->assertTrue(kompas_open_ok($expr, '(3X − 4)²'));
        $this->assertTrue(kompas_open_ok(['accept' => ['76'], 'pts' => 1], '76°'));
        $this->assertTrue(kompas_open_ok(['accept' => ['2x+5', '5+2x'], 'pts' => 1], '5 + 2·x'));
        $this->assertSame(1.5, kompas_number('3/2'));
        $this->assertNull(kompas_number('abc'));
        $this->assertNull(kompas_number('1/0'));
    }

    public function testWordListSubtractsMissingAndExtraWords(): void
    {
        $p = ['words' => ['ale', 'a', 'že'], 'pts' => 3];
        $this->assertSame([3, 0], kompas_words_score($p, 'že, A, ale'));
        $this->assertSame([2, 1], kompas_words_score($p, 'ale, a'), 'chybějící slovo je chyba');
        $this->assertSame([1, 2], kompas_words_score($p, 'ale, a, protože'), 'chybí jedno a jedno je navíc = dvě chyby');
        $this->assertSame([2, 1], kompas_words_score($p, 'ale, a, že, nebo'), 'slovo navíc je chyba');
        $this->assertSame([0, 3], kompas_words_score($p, ''));
        $this->assertSame([1, 2], kompas_words_score($p, 'ale, a, ze'), 'bez háčku je to jiné slovo: správné chybí a špatné je navíc');
        $this->assertSame([0, 2], kompas_words_score(['words' => ['Praha'], 'pts' => 1, 'exact_case' => true], 'praha'));
    }

    public function testWideItemsWaitForSelfScoring(): void
    {
        $it = ['type' => 'wide', 'max' => 4, 'parts' => [['pts' => 2], ['pts' => 2]]];
        $r = kompas_score_item($it, null);
        $this->assertTrue($r['pending']);
        $this->assertSame(0, $r['pts']);
        $r = kompas_score_item($it, null, [2, 1]);
        $this->assertFalse($r['pending']);
        $this->assertSame(3, $r['pts']);
        $this->assertSame(4, kompas_score_item($it, null, [9, 2])['pts'], 'víc než maximum podúlohy přidělit nejde');
        $this->assertTrue(kompas_score_item($it, null, [2])['pending']);
    }

    public function testTimedAttemptSaveSubmitAndDeadline(): void
    {
        $cid = $this->child();
        $t = kompas_exam('m9-01');
        $this->assertNull(kompas_attempt_start($cid, 'neexistuje'));
        $id = (int) kompas_attempt_start($cid, 'm9-01', 1000);
        $this->assertSame($id, kompas_attempt_start($cid, 'm9-01', 1500), 'rozdělaný test se nezakládá znovu a čas běží dál');
        $a = kompas_attempt($cid, $id);
        $this->assertSame(1000 + 70 * 60, (int) $a['deadline']);
        $this->assertTrue(kompas_attempt_save($a, self::perfect($t) + [99 => 'x'], 2000));
        $this->assertArrayNotHasKey(99, kompas_attempt($cid, $id)['answers'], 'ukládají se jen úlohy, které test má');
        $this->assertFalse(kompas_attempt_save($a, [], (int) $a['deadline'] + KOMPAS_GRACE + 1), 'po limitu se odpovědi nepřijmou');
        kompas_attempt_close(kompas_attempt($cid, $id), 3000);
        $a = kompas_attempt($cid, $id);
        $wide = array_sum(array_map(fn($i) => $i['type'] === 'wide' ? $i['max'] : 0, $t['items']));
        $this->assertSame(50 - $wide, (int) $a['score'], 'před vlastním obodováním bez bodů za postupové úlohy');
        $this->assertFalse(kompas_attempt_save($a, [], 3100), 'po odevzdání už nejde měnit');
        $self = [];
        foreach ($t['items'] as $it) {
            if ($it['type'] === 'wide') {
                $self[$it['n']] = array_column($it['parts'], 'pts');
            }
        }
        kompas_attempt_self($a, $self + [1 => [5]]);
        $a = kompas_attempt($cid, $id);
        $this->assertSame(50, (int) $a['score']);
        $this->assertArrayNotHasKey(1, $a['self'], 'body si lze přidělit jen u široce otevřených úloh');
        $this->assertSame(50, array_sum(array_column($a['topics'], 'pts')));

        // Vypršený neodevzdaný pokus se při dalším startu uzavře sám a založí se nový.
        $c = (int) kompas_attempt_start($cid, 'c9-01', 1000);
        $c2 = (int) kompas_attempt_start($cid, 'c9-01', 1000 + 60 * 60 + KOMPAS_GRACE + 5);
        $this->assertNotSame($c, $c2);
        $old = kompas_attempt($cid, $c);
        $this->assertSame([1, 0], [(int) $old['late'], (int) $old['score']]);

        [$other] = kompas_register('jiny@example.test', 'modry-slon-skace-42', 'modry-slon-skace-42');
        $this->assertNull(kompas_attempt((int) kompas_child_add((int) $other, 'Ema')[0], $id), 'cizí dítě pokus nevidí');
    }

    public function testOfficialCatalogueLinksOnlyAndPointEntry(): void
    {
        $list = kompas_official_list();
        $this->assertGreaterThanOrEqual(40, count($list));
        foreach ($list as $ref => $o) {
            $this->assertMatchesRegularExpression('/^(m|cj)9-20\d\d-[rn][12]$/', $ref);
            $this->assertStringStartsWith('/files/', $o['ts'], $ref);
            $this->assertTrue($o['max'] === [] || (array_sum($o['max']) === 50 && count($o['max']) === KOMPAS_FORMAT[$o['s']]['items']), $ref);
        }
        $this->assertStringStartsWith('https://prijimacky.cermat.cz/files/', kompas_official_url($list['m9-2026-r1']['ts']));
        $src = (string) file_get_contents(__DIR__ . '/../../app/ext/kompas_oficialni.php');
        $this->assertStringNotContainsString("'q'", $src);
        $this->assertLessThan(20000, strlen($src), 'jen odkazy a body – žádná převzatá zadání ani klíče');

        $cid = $this->child();
        $max = $list['m9-2026-r1']['max'];
        $pts = [];
        foreach ($max as $i => $m) {
            $pts[$i + 1] = (string) $m;
        }
        $this->assertNotNull(kompas_official_add($cid, 'neni', '2026-11-01', $pts, '', '2026-12-06'));
        $this->assertNotNull(kompas_official_add($cid, 'm9-2026-r1', '2026-12-07', $pts, '', '2026-12-06'), 'datum v budoucnosti');
        $this->assertStringContainsString('úlohy 1', (string) kompas_official_add($cid, 'm9-2026-r1', '2026-11-01', [1 => (string) ($max[0] + 1)] + $pts, '', '2026-12-06'));
        $this->assertNotNull(kompas_official_add($cid, 'm9-2026-r1', '2026-11-01', array_slice($pts, 0, 5, true), '', '2026-12-06'), 'chybějící úlohy');
        $pts[1] = '0';
        $this->assertNull(kompas_official_add($cid, 'm9-2026-r1', '2026-11-01', $pts, '', '2026-12-06'));
        $this->assertSame(50 - $max[0], (int) kompas_official_results($cid)[0]['score']);
        $this->assertNotNull(kompas_official_add($cid, 'm9-2024-r1', '2026-11-02', [], '51', '2026-12-06'));
        $this->assertNull(kompas_official_add($cid, 'm9-2024-r1', '2026-11-02', [], '31', '2026-12-06'), 'bez seznamu bodů se zapisuje součet');
        kompas_official_delete($cid, (int) kompas_official_results($cid)[1]['id']);
        $this->assertCount(1, kompas_official_results($cid));
    }

    public function testResultsTrendTopicsAndChart(): void
    {
        $cid = $this->child();
        $this->assertSame([], kompas_exam_results($cid));
        $this->assertSame('', kompas_chart_exams([], 70));
        kompas_test_add($cid, '2026-10-03', '20', '26', 'ze školy', '2026-12-06');
        $list = kompas_official_list();
        $pts = [];
        foreach ($list['cj9-2026-r1']['max'] as $i => $m) {
            $pts[$i + 1] = (string) $m;
        }
        kompas_official_add($cid, 'cj9-2026-r1', '2026-11-01', $pts, '', '2026-12-06');
        $t = kompas_exam('m9-01');
        $id = (int) kompas_attempt_start($cid, 'm9-01', strtotime('2026-11-20 10:00:00'));
        kompas_attempt_save(kompas_attempt($cid, $id), self::perfect($t), strtotime('2026-11-20 10:30:00'));
        kompas_attempt_close(kompas_attempt($cid, $id), strtotime('2026-11-20 11:00:00'));
        $res = kompas_exam_results($cid);
        $this->assertSame(['rucne', 'rucne', 'oficialni', 'cvicny'], array_column($res, 'kind'));
        $this->assertTrue($res[3]['pending'], 'cvičný test čeká na obodování postupových úloh');
        $tr = kompas_exam_trend($res);
        $this->assertSame([2, 50, 24], [$tr['CJ']['count'], $tr['CJ']['last'], $tr['CJ']['prev_diff']]);
        $this->assertSame($tr['M']['last'] + 50, $tr['total']);
        $this->assertNull(kompas_exam_trend([])['total']);
        $topics = kompas_exam_topics($cid);
        $this->assertArrayHasKey('M', $topics);
        $this->assertSame(0, reset($topics['M'])['pct'], 'nejslabší téma první (neobodované konstrukce)');
        $ex = kompas_export((int) kq('SELECT account_id FROM kompas_children WHERE id = ?', [$cid])->fetchColumn());
        $this->assertCount(1, $ex['profily'][0]['cvicne_testy'], 'stažení dat obsahuje i cvičné a oficiální testy');
        $this->assertCount(1, $ex['profily'][0]['oficialni_testy']);
        $svg = kompas_chart_exams($res, 70);
        $this->assertStringContainsString('cíl 35', $svg);
        $this->assertStringContainsString('ČJ 50', $svg);
        $this->assertSame(4, substr_count($svg, '<circle'));
        $this->assertStringNotContainsString('style=', $svg);
    }

    public function testRoutesAndViewsStayWithinContentRules(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../app/ext/site_kompas.php');
        $this->assertStringContainsString('kompas_attempt($cid, (int) $m[1])', $src, 'pokus se hledá jen u přihlášeného dítěte');
        $this->assertStringContainsString("http_response_code(204)", $src);
        $js = (string) file_get_contents(__DIR__ . '/../../assets/kompas.js');
        $this->assertStringNotContainsString('innerHTML', $js);
        foreach (glob(__DIR__ . '/../../app/views/ext/kompas/*.php') as $f) {
            $this->assertDoesNotMatchRegularExpression('/\sstyle="|<script(?![^>]*src=)|\son[a-z]+="/', (string) file_get_contents($f), basename($f) . ': CSP nepovoluje vložené styly a skripty');
        }
        foreach (glob(__DIR__ . '/../../app/ext/kompas_testy/*.php') as $f) {
            $this->assertDoesNotMatchRegularExpression('/CERMAT|Jend/u', (string) file_get_contents($f), basename($f));
        }
    }
}
