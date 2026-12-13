<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Kokpit provozovatele na Přehledu konzole (app/ext/konzole_kokpit_lib.php). */
final class KonzoleKokpitTest extends TestCase
{
    public function testCockpitShape(): void
    {
        $o = console_overview();
        $k = konzole_kokpit($o);
        foreach (['waiting', 'more', 'all', 'areas', 'path', 'auto'] as $key) {
            $this->assertArrayHasKey($key, $k);
        }
        $this->assertLessThanOrEqual(KONZOLE_KOKPIT_MAX, count($k['waiting']));
        $this->assertSame(array_keys(KONZOLE_KOKPIT_AREAS), array_keys($k['areas']));
        foreach (konzole_kokpit_items($o) as $it) {
            $this->assertArrayHasKey($it['area'], KONZOLE_KOKPIT_AREAS);
            $this->assertContains($it['level'], ['must', 'wait']);
            $this->assertStringStartsWith('/', $it['href']);
            $this->assertNotSame('', $it['title']);
        }
        $labels = array_column($k['path'], 'label');
        $this->assertSame(['Zkoušejí', 'Platí'], array_slice($labels, -2));
    }

    public function testUrgentItemsComeFirstAndAreasFollowThem(): void
    {
        pq("INSERT INTO payments (tenant, amount, months, status, created_at) VALUES ('kokpit-test', 990, 12, 'claimed', ?)", [date('Y-m-d H:i:s')]);
        try {
            $o = console_overview();
            $items = konzole_kokpit_items($o);
            $levels = array_column($items, 'level');
            $sorted = $levels;
            usort($sorted, fn($a, $b) => ($a === 'must' ? 0 : 1) <=> ($b === 'must' ? 0 : 1));
            $this->assertSame($sorted, $levels, 'nejdřív věci „Hned“');
            $titles = implode('|', array_column($items, 'title'));
            $this->assertStringContainsString('na potvrzení', $titles);
            $k = konzole_kokpit($o);
            $this->assertSame('must', $k['areas']['obchod']['level']);
            $this->assertSame('/platby', $k['areas']['obchod']['top']['href']);
        } finally {
            pq("DELETE FROM payments WHERE tenant = 'kokpit-test'");
        }
    }

    public function testLateAgentAndPendingReleaseAreShown(): void
    {
        agenti_ready();
        pq("INSERT INTO agent_runs (agent, status, summary, details, created_at) VALUES ('hlaseni', 'problem', 'Nejde <b>push</b>', '', ?)", [date('Y-m-d H:i:s')]);
        $id = (int) platform_db()->lastInsertId();
        try {
            $k = konzole_kokpit(console_overview());
            $this->assertSame('must', $k['areas']['provoz']['level']);
            $bad = array_values(array_filter($k['auto'], fn($a) => $a[0] === 'Agent Hlášení'));
            $this->assertSame('bad', $bad[0][1]);
            $kokpit = $k;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('Agent Hlášení hlásí problém', $html);
            $this->assertStringContainsString('Nejde &lt;b&gt;push&lt;/b&gt;', $html, 'text od agenta je escapovaný');
            $this->assertStringContainsString('Cesta k platícímu zákazníkovi', $html);
            $this->assertStringContainsString('Co běží samo', $html);
        } finally {
            pq('DELETE FROM agent_runs WHERE id = ?', [$id]);
        }
    }

    public function testOverviewShowsCockpitAndLoginLandsOnIt(): void
    {
        $root = dirname(__DIR__, 2);
        extract(console_overview());
        ob_start();
        require $root . '/app/views/platform/overview.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Kokpit provozovatele', $html);
        $this->assertSame(1, substr_count($html, 'Čeká na Vás'), 'seznam čekajících věcí jen jednou');
        $this->assertStringContainsString("redirect('/prehled');", (string) file_get_contents($root . '/app/platform_console.php'));
    }
}
