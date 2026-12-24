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
        foreach (['waiting', 'rest', 'more', 'all', 'path', 'auto'] as $key) {
            $this->assertArrayHasKey($key, $k);
        }
        $this->assertArrayNotHasKey('areas', $k, 'karty oblastí se semaforem jsou zrušené');
        $this->assertLessThanOrEqual(KONZOLE_KOKPIT_MAX, count($k['waiting']));
        $this->assertSame($k['all'], count($k['waiting']) + count($k['rest']));
        $this->assertSame(count($k['rest']), $k['more']);
        foreach (konzole_kokpit_items($o) as $it) {
            $this->assertArrayHasKey($it['area'], CONSOLE_AREAS, 'položka patří do oblasti menu');
            $this->assertContains($it['level'], ['must', 'wait']);
            $this->assertStringStartsWith('/', $it['href']);
            $this->assertNotSame('', $it['title']);
        }
        $labels = array_column($k['path'], 'label');
        $this->assertSame(['Zkoušejí', 'Platí'], array_slice($labels, -2));
    }

    public function testUrgentItemsComeFirst(): void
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
            $pay = array_values(array_filter($items, fn($i) => str_contains($i['title'], 'na potvrzení')))[0];
            $this->assertSame(['obchod', 'must', '/platby'], [$pay['area'], $pay['level'], $pay['href']]);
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
            $agent = array_values(array_filter(konzole_kokpit_items(console_overview()), fn($i) => $i['title'] === 'Agent Hlášení hlásí problém'))[0];
            $this->assertSame(['provoz', 'must'], [$agent['area'], $agent['level']]);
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
        foreach (['kok-area', 'Nejnovější weby', '<h2>Provoz</h2>', 'V pořádku</span>'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, 'opakující se blok zrušen: ' . $gone);
        }
        foreach (['Cesta k platícímu zákazníkovi', 'Co běží samo', 'Služba v číslech', 'Nasazování', 'Servisní okno'] as $kept) {
            $this->assertStringContainsString($kept, $html);
        }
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
        $this->assertStringNotContainsString('je potřeba zařídit', implode('|', array_column(konzole_kokpit_items(console_overview()), 'title')),
            'dlouhodobé úkoly nejsou mezi věcmi „Čeká na Vás“');
        $kokpit = $k;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('ve frontě', $html, 'fronta je jen v menu, Přehled ukazuje to, co čeká teď');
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

    /** Jedno číslo všude: nadpis Čeká na Vás = počet položek; čísla v položkách = odznaky v menu (console_counts()). */
    public function testCountsAreTheSameInHeadingItemsAndMenu(): void
    {
        pq("INSERT INTO payments (tenant, amount, months, status, created_at) VALUES ('kokpit-test', 990, 12, 'claimed', ?)", [date('Y-m-d H:i:s')]);
        pq("INSERT INTO payments (tenant, amount, months, status, created_at) VALUES ('kokpit-test', 990, 12, 'claimed', ?)", [date('Y-m-d H:i:s')]);
        try {
            $c = console_counts();
            $this->assertGreaterThanOrEqual(2, $c['claimed']);
            $k = konzole_kokpit(console_overview());
            $all = array_merge($k['waiting'], $k['rest']);
            $titles = array_column($all, 'title');
            $this->assertContains(konzole_kokpit_n($c['claimed'], 'platba čeká', 'platby čekají', 'plateb čeká') . ' na potvrzení', $titles,
                'stejné číslo jako odznak Platby a faktury v menu');
            $urgentTodos = count(array_filter($all, fn($i) => str_starts_with($i['href'], '/zarizeni#')));
            $this->assertSame($c['todo'], $urgentTodos, 'naléhavých úkolů je v seznamu tolik, kolik ukazuje odznak Co je potřeba zařídit');
            $kokpit = $k;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
            $html = (string) ob_get_clean();
            $this->assertMatchesRegularExpression('~Čeká na Vás <span class="admin-count is-due"[^>]*>' . $k['all'] . '</span>~', $html);
            $this->assertSame($k['all'], substr_count($html, 'class="kok-due"'), 'v seznamu je tolik položek, kolik říká nadpis');
        } finally {
            pq("DELETE FROM payments WHERE tenant = 'kokpit-test'");
        }
    }

    public function testCalmCockpitSaysOneSentence(): void
    {
        $kokpit = ['waiting' => [], 'rest' => [], 'more' => 0, 'all' => 0, 'path' => [], 'auto' => [], 'version' => ''];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Vše v pořádku, nic nečeká.', $html);
        $this->assertStringNotContainsString('admin-count', $html);
    }

    public function testMoreItemsAreBehindShowMore(): void
    {
        $item = konzole_kokpit_item('podpora', 'wait', 'Položka', 'Proč', '/navrhy');
        $kokpit = ['waiting' => array_fill(0, KONZOLE_KOKPIT_MAX, $item), 'rest' => [$item, $item], 'more' => 2, 'all' => KONZOLE_KOKPIT_MAX + 2, 'path' => [], 'auto' => [], 'version' => ''];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_kokpit.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<summary>Další položky (2)</summary>', $html);
        $this->assertSame(KONZOLE_KOKPIT_MAX + 2, substr_count($html, 'class="kok-due"'));
    }

    /** Tlačítko s názvem stránky nahoře na telefonu otevírá menu; dvě obsluhy klepnutí ho otevřely a hned zavřely (hlášení 24. 12. 2026). */
    public function testMenuButtonHasExactlyOneClickHandler(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $from = (int) strpos($js, "const btn = document.querySelector('.admin-toggle')");
        $block = substr($js, $from, (int) strpos($js, '})();', $from) - $from);
        $this->assertSame(1, substr_count($block, "btn.addEventListener('click'"));
        $this->assertStringContainsString("setOpen(!nav.classList.contains('is-open'))", $block);
    }
}
