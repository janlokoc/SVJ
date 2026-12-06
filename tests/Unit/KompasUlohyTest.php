<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kompas – banka úloh (app/ext/kompas_ulohy.php): tvar každé úlohy a správnost počítaných úloh. */
final class KompasUlohyTest extends TestCase
{
    public function testEveryQuestionIsWellFormed(): void
    {
        $bank = kompas_bank();
        $this->assertGreaterThanOrEqual(120, count($bank));
        $perSubject = ['M' => 0, 'CJ' => 0];
        foreach ($bank as $id => $q) {
            $this->assertSame($id, $q['id']);
            $this->assertMatchesRegularExpression('/^(m|c|p)-\d{2}$|^g-[a-z]+-\d+$/', $id);
            $this->assertArrayHasKey($q['s'], KOMPAS_SUBJECTS, $id);
            if (kompas_is_open($q)) {
                $this->assertSame([], $q['a'], $id);
                $this->assertNotEmpty($q['o']['accept'], $id);
                $this->assertTrue(kompas_open_ok($q['o'], (string) $q['o']['accept'][0]), "$id: vlastní správná odpověď musí projít");
                $this->assertTrue(kompas_open_ok($q['o'], $q['o']['accept'][0] . ' ' . $q['o']['unit']), "$id: s jednotkou také");
                $this->assertFalse(kompas_open_ok($q['o'], '987654'), $id);
            } else {
                $this->assertCount(4, $q['a'], $id);
                $this->assertCount(4, array_unique($q['a']), "$id: možnosti se nesmějí opakovat");
                $this->assertContains($q['c'], [0, 1, 2, 3], $id);
            }
            if (isset($q['f'])) {
                $this->assertStringStartsWith('<svg class="kf"', $q['f'], $id);
                $this->assertDoesNotMatchRegularExpression('/\sstyle=|<style|<script|\son[a-z]+=|href=/i', $q['f'], "$id: obrázek bez stylů, skriptů a odkazů");
                $this->assertDoesNotMatchRegularExpression('/^<svg[^>]*\s(width|height)=/', $q['f'], "$id: kořen bez pevné velikosti");
            }
            foreach (['t', 'q', 'h', 'e'] as $k) {
                $this->assertNotSame('', trim($q[$k]), "$id: chybí $k");
            }
            $perSubject[$q['s']]++;
        }
        $this->assertGreaterThanOrEqual(30, $perSubject['CJ']);
        $this->assertGreaterThanOrEqual(30, $perSubject['M']);
    }

    public function testGeneratedAnswersAreComputedCorrectly(): void
    {
        $bank = kompas_bank();
        $right = fn(string $id): string => kompas_right_text($bank[$id]);
        $this->assertSame('28', $right('g-proc-1'));             // 20 % ze 140
        foreach ($bank as $id => $q) {
            $val = (float) str_replace([',', ' '], ['.', ''], (string) preg_replace('/[^\d, ]+$/u', '', $right($id)));
            if (preg_match('/^Kolik je (\d+) % z (\d+)\?$/', $q['q'], $m)) {
                $this->assertEqualsWithDelta($m[2] * $m[1] / 100, $val, 0.001, $id);
            } elseif (preg_match('/^Zboží za (\d+) Kč zlevnilo o (\d+) %/', $q['q'], $m)) {
                $this->assertEqualsWithDelta($m[1] * (100 - $m[2]) / 100, $val, 0.001, $id);
            } elseif (preg_match('/^Vyřeš rovnici (\d+)x \+ (\d+) = (\d+)\.$/', $q['q'], $m) && str_starts_with($id, 'g-')) {
                $this->assertEqualsWithDelta(($m[3] - $m[2]) / $m[1], $val, 0.001, $id);
            } elseif (preg_match('~^Kolik je (\d+)/(\d+) z (\d+)\?$~', $q['q'], $m) && str_starts_with($id, 'g-')) {
                $this->assertEqualsWithDelta($m[3] / $m[2] * $m[1], $val, 0.001, $id);
            } elseif (preg_match('/^Kolik minut je ([\d,]+) hodiny\?$/', $q['q'], $m) && str_starts_with($id, 'g-')) {
                $this->assertEqualsWithDelta((float) str_replace(',', '.', $m[1]) * 60, $val, 0.001, $id);
            } elseif (preg_match('/^Rozděl (\d+) v poměru (\d+) : (\d+)\. Jak velká je druhá/', $q['q'], $m)) {
                $this->assertEqualsWithDelta($m[1] / ($m[2] + $m[3]) * $m[3], $val, 0.001, $id);
                $this->assertGreaterThan((int) $m[2], (int) $m[3], "$id: druhá část má být větší");
            } elseif (preg_match('/^Obdélník je (\d+) cm dlouhý a (\d+) cm široký\. Jaký má (obvod|obsah)\?$/', $q['q'], $m) && str_starts_with($id, 'g-')) {
                $this->assertEqualsWithDelta($m[3] === 'obvod' ? 2 * ($m[1] + $m[2]) : $m[1] * $m[2], $val, 0.001, $id);
                $this->assertNotSame($m[1], $m[2], "$id: obdélník se stejnými stranami je čtverec");
            } elseif (str_starts_with($id, 'g-')) {
                $this->fail("$id: počítaná úloha bez kontroly výsledku");
            }
        }
    }

    public function testHandmadeAnswersSpotCheck(): void
    {
        $bank = kompas_bank();
        $right = fn(string $id): string => kompas_right_text($bank[$id]);
        foreach (['m-01' => '200 Kč', 'm-04' => '6', 'm-10' => '5/6', 'm-12' => '5/9', 'm-13' => '2/5', 'm-14' => '5', 'm-17' => '29', 'm-18' => '81 cm²', 'm-19' => '10 cm',
            'm-26' => '2 km', 'm-29' => '420 Kč', 'm-30' => '18', 'm-31' => '3', 'm-32' => '−4', 'm-33' => '36', 'm-36' => '50 %',
            'c-03' => 'Děti běžely domů.', 'c-07' => 'i', 'c-15' => 'Mně se to líbí.', 'c-16' => 'výjimka', 'c-18' => '2. pád', 'c-22' => 'čtyři', 'c-36' => 'se dvěma kamarády',
            'c-13' => 'mýdlo, mlýnek' /* na kávu je mlýnek, ne mlýn */] as $id => $exp) {
            $this->assertSame($exp, $right($id), $id);
        }
    }
}
