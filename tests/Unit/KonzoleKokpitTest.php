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

    /** 12/2026: odznak Podpora a vývoj počítá jen to, co čeká na akci teď; dlouhodobé úkoly jsou „ve frontě“. */
    public function testSupportBadgeCountsOnlyUrgentAndMatchesOverview(): void
    {
        $c = console_counts();
        $this->assertSame(operator_todo_urgent(), $c['todo']);
        $this->assertSame(operator_todo_queue(), $c['todo_queue']);
        $this->assertSame(operator_todo_open(), $c['todo'] + $c['todo_queue']);
        $this->assertGreaterThan(0, $c['todo_queue'], 'v testech nic nastavené není – dlouhodobé úkoly čekají');
        $this->assertSame($c['reports'] + $c['todo'] + $c['proposals'] + $c['agents'], console_area_due('podpora', $c), 'fronta se nepočítá');
        $k = konzole_kokpit(console_overview());
        $this->assertSame(console_area_due('podpora', $c), $k['areas']['podpora']['due'], 'Přehled ukazuje stejné číslo jako menu');
        $this->assertSame($c['todo_queue'], $k['areas']['podpora']['queue']);
        $this->assertStringNotContainsString('je potřeba zařídit', implode('|', array_column(konzole_kokpit_items(console_overview()), 'title')),
            'dlouhodobé úkoly nejsou mezi věcmi „Čeká na Vás“');
        $kokpit = $k;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString($c['todo_queue'] . ' ve frontě', $html);
        $this->assertStringNotContainsString('celkem', $html);
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/layout.php');
        $this->assertStringContainsString('console_area_due($ak, $counts)', $layout);
        $this->assertStringContainsString('ve frontě', $layout);
    }

    public function testUrgentTodoIsCountedInBadge(): void
    {
        $key = OPERATOR_TODO_PRIORITY[0];
        $was = pset('todo_done_' . $key);
        try {
            pset_save('todo_done_' . $key, '');
            $this->assertSame(1, console_counts()['todo']);
            pset_save('todo_done_' . $key, '1');
            $this->assertSame(0, console_counts()['todo']);
        } finally {
            pset_save('todo_done_' . $key, $was);
        }
    }
}
