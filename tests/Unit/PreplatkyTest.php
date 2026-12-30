<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Hlídač přeplatků (app/ext/preplatky_lib.php). AI se nevolá – $GLOBALS['AIF_FAKE'] vrátí připravenou odpověď. */
final class PreplatkyTest extends TestCase
{
    protected function setUp(): void
    {
        hlp_ready();
        $this->clean();
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        $this->clean();
    }
    private function clean(): void
    {
        foreach (hlp_docs() as $d) {
            hlp_doc_delete($d);
        }
        q('DELETE FROM hlp_states');
    }
    private function inv(string $id, string $date, array $o = []): array
    {
        $o += ['firm' => 'Úklid Vzor s.r.o.', 'service' => 'uklid', 'number' => $id, 'net' => null, 'gross' => null, 'months' => 0, 'kind' => 'faktura', 'more' => []];
        return hlp_row($id, 'soubor', $o['kind'], $o['firm'], $o['service'], $o['number'], $date, $o['net'], $o['gross'], $o['months'], $o['more']);
    }
    private function kinds(array $rows): array
    {
        return array_column(hlp_findings($rows), 'kind');
    }

    public function testLiftSampleMatchesItsSummary(): void
    {
        $v = array_merge(...array_values(HLP_VYTAH_CENY));
        sort($v);
        $n = count($v);
        $this->assertSame([$n, count(HLP_VYTAH_CENY)], [HLP_VYTAH['n'], HLP_VYTAH['contracts']]);
        $this->assertEquals(hlp_median($v), HLP_VYTAH['median']);
        $this->assertSame([$v[intdiv($n, 4)], $v[intdiv(3 * $n, 4)]], [HLP_VYTAH['q1'], HLP_VYTAH['q3']]);
    }

    public function testRiseAgainstLastYear(): void
    {
        $f = hlp_findings([$this->inv('a', '2025-11-30', ['net' => 5000.0, 'months' => 1]), $this->inv('b', '2026-11-30', ['net' => 6000.0, 'months' => 1])]);
        $this->assertSame('zdrazeni', $f[0]['kind']);
        $this->assertEquals(12000, $f[0]['year']);
        $this->assertStringContainsString('20 %', $f[0]['title']);
        $this->assertSame([], $this->kinds([$this->inv('a', '2025-11-30', ['net' => 5000.0, 'months' => 1]), $this->inv('b', '2026-11-30', ['net' => 5200.0, 'months' => 1])]), 'do 5 % se nehlásí');
        $this->assertSame([], $this->kinds([$this->inv('a', '2025-11-30', ['net' => 5000.0, 'service' => 'energie']), $this->inv('b', '2026-11-30', ['net' => 9000.0, 'service' => 'energie'])]), 'energie závisí na spotřebě');
    }

    public function testNetAndGrossAreNeverMixed(): void
    {
        $this->assertSame([], $this->kinds([$this->inv('a', '2025-11-30', ['net' => 5000.0, 'months' => 1]), $this->inv('b', '2026-11-30', ['gross' => 6050.0, 'months' => 1])]));
    }

    public function testChangedBillingPeriodIsNotARise(): void
    {
        $this->assertSame([], $this->kinds([$this->inv('a', '2025-11-30', ['gross' => 5000.0]), $this->inv('b', '2026-11-30', ['gross' => 15000.0])]));
    }

    public function testInvoiceAboveContract(): void
    {
        $c = $this->inv('s', '2025-01-01', ['kind' => 'smlouva', 'gross' => 5000.0, 'months' => 1]);
        $f = hlp_findings([$c, $this->inv('b', '2026-11-30', ['gross' => 5600.0, 'months' => 1])]);
        $this->assertSame(['smlouva', 7200.0], [$f[0]['kind'], $f[0]['year']]);
        $this->assertStringNotContainsString('Ověřte', hlp_letter($f[0]), 'rada výboru do dopisu dodavateli nepatří');
        $any = ['any' => true] + $c;
        $this->assertSame([], $this->kinds([$any, $this->inv('b', '2026-11-30', ['gross' => 6050.0, 'months' => 1])]), 'smlouva bez údaje o DPH: rozdíl může být jen daň');
        $this->assertSame(['smlouva'], $this->kinds([$any, $this->inv('b', '2026-11-30', ['gross' => 7000.0, 'months' => 1])]));
    }

    public function testDoubleBilling(): void
    {
        $same = ['firm' => 'Vzor a.s.', 'service' => 'revize', 'gross' => 3000.0, 'number' => 'F-1'];
        $f = hlp_findings([$this->inv('a', '2026-03-01', $same), $this->inv('b', '2026-04-01', ['firm' => 'VZOR, a. s.', 'number' => 'f1'] + $same)]);
        $this->assertSame(['dvakrat', 3000.0, 0.0], [$f[0]['kind'], $f[0]['once'], $f[0]['year']]);
        $p = ['gross' => 3000.0, 'months' => 1, 'more' => ['from' => '2026-03-01', 'to' => '2026-03-31']];
        $this->assertSame(['dvakrat'], $this->kinds([$this->inv('a', '2026-04-01', $p), $this->inv('b', '2026-04-20', $p)]));
    }

    public function testExpensiveLift(): void
    {
        $r = $this->inv('v', '2026-11-30', ['firm' => 'Výtahy Vzor', 'service' => 'vytah', 'net' => 18000.0, 'months' => 3, 'more' => ['lifts' => 2]]);
        $f = hlp_findings([$r]);
        $this->assertSame('vytah', $f[0]['kind']);
        $this->assertEquals((3000 - HLP_VYTAH['median']) * 24, $f[0]['year']);
        $this->assertSame([], $this->kinds([['net' => 6000.0] + $r]), 'běžná cena se nehlásí');
        $this->assertSame([], $this->kinds([['lifts' => 0] + $r]), 'bez počtu výtahů se neporovnává');
    }

    public function testClosedFindingReturnsOnlyWithNewPrice(): void
    {
        $old = $this->inv('a', '2025-11-30', ['net' => 5000.0, 'months' => 1]);
        $key = fn(string $id, string $date, float $net) => hlp_findings([$old, $this->inv($id, $date, ['net' => $net, 'months' => 1])])[0]['key'];
        $this->assertSame($key('b', '2026-11-30', 6000.0), $key('c', '2026-12-30', 6000.0));
        $this->assertNotSame($key('b', '2026-11-30', 6000.0), $key('c', '2026-12-30', 6500.0));
    }

    public function testTotalCountsOneServiceOnce(): void
    {
        $f = ['supplier' => 'Výtahy', 'service' => 'vytah'];
        $this->assertSame(5000.0, hlp_total([$f + ['year' => 5000.0], $f + ['year' => 3000.0]]));
    }

    public function testFirmNamesMatchWithoutLegalForm(): void
    {
        $this->assertSame(hlp_firm('Výtahy Vzor, spol. s r.o.'), hlp_firm('VYTAHY VZOR s. r. o.'));
        $this->assertNotSame(hlp_firm('Vzor Praha'), hlp_firm('Vzor Brno'));
    }

    public function testUploadIsReadConfirmedAndCompared(): void
    {
        $reply = fn(array $o) => json_encode($o + ['kind' => 'faktura', 'supplier' => 'Úklid Ukázka', 'service' => 'uklid', 'net' => 5000, 'period_from' => '2025-11-01', 'period_to' => '2025-11-30', 'date' => '2025-11-30', 'number' => 'U1']);
        $n = 0;
        $GLOBALS['AIF_FAKE'] = function () use (&$n, $reply): array {
            return ['text' => $reply($n++ ? ['net' => 6000, 'number' => 'U2', 'date' => '2026-11-30', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30'] : [])];
        };
        $this->assertNull(hlp_doc_add('jedna.csv', 'Faktura jedna za úklid domu'));
        $this->assertNull(hlp_doc_add('dva.csv', 'Faktura dva za úklid domu'));
        $this->assertStringContainsString('už tu je', (string) hlp_doc_add('kopie.csv', 'Faktura dva za úklid domu'));
        $this->assertSame([1, 1, []], hlp_read_waiting(), 'jeden doklad na požadavek, delší hosting utne');
        $this->assertSame([1, 0, []], hlp_read_waiting());
        $mine = fn() => array_values(array_filter(hlp_open(), fn($f) => $f['supplier'] === 'Úklid Ukázka'));
        $this->assertSame([], $mine(), 'nepotvrzený opis se neporovnává');
        $in = array_column(array_map(fn($d) => ['id' => $d['id'], 'd' => $d['data']], hlp_docs('navrh')), 'd', 'id');
        $this->assertSame([2, []], hlp_confirm($in));
        $f = $mine();
        $this->assertSame('zdrazeni', $f[0]['kind']);
        $this->assertStringContainsString('Přeplatky', implode('|', array_column(ap_src_preplatky('2026-12-30'), 'source')));
        hlp_close($f[0], 'vyreseno', 4000);
        $this->assertSame([[], 4000], [$mine(), hlp_saved()]);
    }

    public function testIncompleteDocumentWaits(): void
    {
        $GLOBALS['AIF_FAKE'] = fn(): array => ['text' => json_encode(['kind' => 'faktura', 'supplier' => 'Vzor', 'net' => 100])];
        hlp_doc_add('bezdata.csv', 'Doklad bez data vystavení');
        hlp_read_waiting();
        $d = hlp_docs('navrh')[0];
        [$n, $err] = hlp_confirm([$d['id'] => $d['data']]);
        $this->assertSame(0, $n);
        $this->assertStringContainsString('Doplňte datum', $err[0]);
        $this->assertCount(1, hlp_docs('navrh'));
    }

    private const DOC = ['kind' => 'faktura', 'supplier' => 'Úklid Asistent', 'number' => 'A1', 'date' => '2026-11-30', 'service' => 'uklid', 'net' => 5000];

    public function testOwnAssistantSendsTranscriptsForReview(): void
    {
        $key = ['id' => 1, 'name' => API_COSTS_KEY, 'scope_list' => ['costs:write'], 'scopes' => 'costs:write'];
        $this->assertSame(['submit_cost_documents'], array_column(api_mcp_tools($key), 'name'), 'klíč nesmí nic jiného');
        $r = api_mcp_call($key, 'submit_cost_documents', ['documents' => [self::DOC, self::DOC, ['kind' => 'jine'] + self::DOC, 'nesmysl', ['supplier' => ''] + self::DOC]]);
        $this->assertSame([1, [2, 3, 4, 5]], [$r['structuredContent']['saved'], array_column($r['structuredContent']['errors'], 'row')]);
        $this->assertSame(0, api_mcp_call($key, 'submit_cost_documents', ['documents' => [self::DOC]])['structuredContent']['saved'], 'opakování nic nezdvojí');
        $this->assertCount(1, hlp_docs('navrh'), 'čeká na potvrzení výborem');
        $this->assertSame([], array_filter(hlp_rows(), fn($x) => $x['supplier'] === 'Úklid Asistent'));
        $this->assertSame([1, []], hlp_confirm(array_column(hlp_docs(), 'data', 'id')));
        $this->assertArrayHasKey('/cost-documents', api_openapi()['paths']);
    }

    public function testOneTaskKeysHaveOnlyKnownNarrowScopes(): void
    {
        $this->assertSame(['costs:write'], API_ONE_TASK_KEYS[API_COSTS_KEY]);
        foreach (API_ONE_TASK_KEYS as $scopes) {
            $this->assertSame([], array_diff($scopes, array_keys(API_SCOPES)));
        }
        [, $plain] = api_key_create(API_COSTS_KEY, API_ONE_TASK_KEYS[API_COSTS_KEY], '', 1);
        $this->assertSame(['costs:write'], array_values(api_authenticate($plain, '192.0.2.5')['scope_list']));
        api_key_revoke((int) api_task_key(API_COSTS_KEY)['id']);
        $this->assertNull(api_task_key(API_COSTS_KEY));
    }

    public function testFirstAnalysisIsPaidByOperatorOnceAndWithinCap(): void
    {
        $k = 'hlp_free_' . TENANT;
        $cap = pset('ai_op_cap');
        $spent = 'ai_op_mczk_' . date('Y-m');
        $old = pset($spent);
        $paid = [];
        $GLOBALS['AIF_FAKE'] = function () use (&$paid): array {
            $paid[] = !empty($GLOBALS['AI_OPERATOR_PAYS']) && ($GLOBALS['AI_MODEL_FORCE'] ?? '') === AI_FREE_MODEL;
            return ['text' => '{}'];
        };
        try {
            pset_save($k, (string) (HLP_FREE_DOCS - 1));
            pset_save('ai_op_cap', '500');
            pset_save($spent, '0');
            $this->assertSame(1, hlp_free_left());
            hlp_ai('x', []);
            hlp_ai('x', []);
            $this->assertSame([[true, false], 0], [$paid, hlp_free_left()], 'poslední doklad zdarma, další z kreditu domu');
            $this->assertArrayNotHasKey('AI_OPERATOR_PAYS', $GLOBALS);
            pset_save($k, '0');
            pset_save($spent, '500000');
            $this->assertSame(0, hlp_free_left(), 'měsíční strop provozovatele platí i tady');
            ai_operator_pays(fn() => $this->assertStringContainsString('vyčerpaná', (string) ai_quota_error()));
            pset_save($spent, '0');
            $GLOBALS['AIF_FAKE'] = fn(): array => ['error' => 'Služba AI teď neodpovídá.'];
            hlp_ai('x', []);
            $this->assertSame(HLP_FREE_DOCS, hlp_free_left(), 'nepovedené volání se nepočítá');
        } finally {
            pq('DELETE FROM platform_settings WHERE key = ?', [$k]);
            pset_save('ai_op_cap', $cap);
            pset_save($spent, $old);
        }
    }

    public function testCleanKeepsOnlyKnownValues(): void
    {
        $c = hlp_clean(['kind' => 'x', 'service' => 'x', 'net' => '1 250,50', 'gross' => -5, 'date' => '2026-02-31', 'period_from' => '2026-05-01', 'period_to' => '2026-04-01', 'lifts' => 999, 'supplier' => ['a']]);
        $this->assertSame(['jine', 'jine', 1250.5, null, '', '', 50, ''], [$c['kind'], $c['service'], $c['net'], $c['gross'], $c['date'], $c['period_from'], $c['lifts'], $c['supplier']]);
    }
}
