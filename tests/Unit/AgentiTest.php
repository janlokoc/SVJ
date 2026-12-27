<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Agenti: zápis běhů, přehled, vydání ke schválení tlačítkem (GitHub se v testech nevolá), MCP nástroje a stránka v konzoli. */
final class AgentiTest extends TestCase
{
    private const SHA = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';

    protected function tearDown(): void
    {
        unset($GLOBALS['RELEASE_HTTP'], $GLOBALS['RELEASE_CONFIG']);
        pq("DELETE FROM agent_releases");
        pq("DELETE FROM agent_runs");
        parent::tearDown();
    }

    public function testRunsAreValidatedAndListed(): void
    {
        $this->assertIsString(agent_run_add('neznamy', 'ok', 'x'));
        $this->assertIsString(agent_run_add('stavitel', 'divny', 'x'));
        $this->assertIsString(agent_run_add('stavitel', 'ok', '   '));
        $id = agent_run_add('stavitel', 'needs_you', 'Postavil jsem návrh #33.', 'Podrobnosti.');
        $this->assertIsInt($id);
        $this->assertSame('Postavil jsem návrh #33.', agent_runs('stavitel')[0]['summary']);
        $this->assertSame([], agent_runs('hlidaci'));
        $o = agents_overview();
        $this->assertEqualsCanonicalizing(array_keys(AGENTS), array_keys($o));
        $this->assertFalse($o['stavitel']['never']);
        $this->assertFalse($o['stavitel']['late']);
        $this->assertTrue($o['hlidaci']['never']);
        $this->assertSame(1, agents_waiting(), 'běh „čeká na Vás“ se počítá do menu');
    }

    public function testNextRunIsComputedInPragueTime(): void
    {
        $sat = strtotime('2026-12-12 12:00:00 Europe/Prague');   // sobota
        $this->assertSame('Ne 13. 12. 01:13', agent_next_run(AGENTS['stavitel'], $sat));
        $this->assertSame('Po 14. 12. 02:37', agent_next_run(AGENTS['pruzkum'], $sat), 'pondělní agent');
        $this->assertSame('St 16. 12. 03:41', agent_next_run(AGENTS['zpetna-vazba'], $sat));
        $this->assertSame('So 12. 12. 15:47', agent_next_run(AGENTS['hlaseni'], $sat), 'čtyři běhy denně: příští je nejbližší');
        $this->assertSame('Ne 13. 12. 07:47', agent_next_run(AGENTS['hlaseni'], strtotime('2026-12-12 20:00:00 Europe/Prague')));
    }

    public function testEveryAgentHasDescriptionAndRulesFile(): void
    {
        foreach (AGENTS as $slug => $a) {
            foreach (['name', 'role', 'every', 'times', 'doc', 'reads', 'writes'] as $k) {
                $this->assertNotEmpty($a[$k], "$slug.$k");
            }
            $this->assertFileExists(dirname(__DIR__, 2) . '/docs/' . $a['doc'] . '.md');
            $this->assertSame(array_keys(AGENT_RUN_STATUS), array_keys(agent_run_counts($slug)));
        }
    }

    public function testLateAgentIsFlagged(): void
    {
        agent_run_add('vydani', 'ok', 'Nic k vydání.');
        pq("UPDATE agent_runs SET created_at = ? WHERE agent = 'vydani'", [date('Y-m-d H:i:s', time() - 72 * 3600)]);
        $this->assertTrue(agents_overview()['vydani']['late']);
    }

    /** Hlášení 27. 12. 2026: jeden vynechaný noční běh svítil jako porucha, ráno i každá noční pauza agenta Hlášení. */
    public function testOneSkippedRunIsNotAnOutage(): void
    {
        $missed = fn(string $a, string $last, string $now) => agent_missed_runs(AGENTS[$a], $last, strtotime($now . ' Europe/Prague'));
        $this->assertSame(1, $missed('stavitel', '2026-12-26 01:14:00', '2026-12-27 16:09'));
        $this->assertSame(1, $missed('vydani', '2026-12-26 06:37:17', '2026-12-27 16:09'));
        $this->assertSame(2, $missed('stavitel', '2026-12-26 01:14:00', '2026-12-28 03:14'), 'druhý vynechaný běh už je výpadek');
        $this->assertSame(1, $missed('stavitel', '2026-12-26 01:14:00', '2026-12-28 02:30'), 'běh může ještě dobíhat');
        $this->assertSame(0, $missed('hlaseni', '2026-12-26 19:49:13', '2026-12-27 07:48'), 'noční pauza není zpoždění');
        $this->assertSame(2, $missed('hlaseni', '2026-12-26 19:49:13', '2026-12-27 13:48'));
        $this->assertSame(0, $missed('pruzkum', '2026-12-21 02:50:00', '2026-12-28 12:00'), 'týdenní agent má den rezervu');
        $this->assertSame(1, $missed('pruzkum', '2026-12-21 02:50:00', '2026-12-29 03:00'));
        foreach (AGENTS as $slug => $a) {
            $this->assertSame($a['dow'] === null ? 2 : 1, $a['misses'], $slug);
        }
    }

    /** „Beru na vědomí“ zhasne upozornění u daného běhu, další běh se posuzuje znovu. */
    public function testAcknowledgedRunStopsAlerting(): void
    {
        $id = agent_run_add('stavitel', 'needs_you', 'Čekám na podklad.');
        $this->assertSame(1, agents_waiting());
        $this->assertSame(['Agent Stavitel čeká na Vás'], $this->kokpitTitles());
        $this->assertTrue(agent_run_seen($id));
        $this->assertFalse(agent_run_seen($id), 'podruhé už ne');
        $this->assertSame(0, agents_waiting());
        $this->assertSame([], $this->kokpitTitles());
        $this->assertNull(agents_overview()['stavitel']['stuck']);
        $this->assertSame('needs_you', agent_runs('stavitel')[0]['status'], 'záznam se nepřepisuje');
        $bad = agent_run_add('stavitel', 'problem', 'Testy neprošly.');
        $this->assertSame(['Agent Stavitel hlásí problém'], $this->kokpitTitles(), 'nový běh upozorní znovu');
        agent_run_seen($bad);
        $this->assertSame([], $this->kokpitTitles());
        $this->assertFalse(agent_run_seen(agent_run_add('stavitel', 'ok', 'Hotovo.')));
    }

    /** Agent Vydání nečeká, jakmile je o vydání rozhodnuto; otázka bez vydání na stránce zůstane. */
    public function testDecidedReleaseNoLongerWaits(): void
    {
        $id = release_prepare(self::SHA, 'Souhrn', '', 'bez nálezů', '');
        agent_run_add('vydani', 'needs_you', 'Vydání ke schválení.');
        $this->assertSame('needs_you', agents_overview()['vydani']['stuck']['kind']);
        $this->assertSame(1, agents_waiting(), 'vydání se počítá jednou');
        release_reject($id, '');
        $this->assertNull(agents_overview()['vydani']['stuck']);
        $this->assertSame(0, agents_waiting());
        pq('DELETE FROM agent_releases');
        $this->assertSame('needs_you', agents_overview()['vydani']['stuck']['kind']);
    }

    /** Názvy položek o agentech v „Čeká na Vás“ na Přehledu konzole. */
    private function kokpitTitles(): array
    {
        return array_values(array_filter(array_column(konzole_kokpit_items(console_overview()), 'title'), fn($t) => str_starts_with($t, 'Agent ')));
    }

    public function testReleaseNeedsFullShaAndSecurityResult(): void
    {
        $this->assertIsString(release_prepare('abc123', 'Souhrn', '', 'bez nálezů', ''));
        $this->assertIsString(release_prepare(self::SHA, 'Souhrn', '', '', ''), 'bez výsledku bezpečnostní kontroly ne');
        $this->assertIsInt(release_prepare(self::SHA, 'Souhrn', "A\nB", 'bez nálezů', '1869 prošlo'));
        $this->assertSame(self::SHA, release_pending()['sha']);
        $second = release_prepare(str_repeat('b', 40), 'Novější', '', 'bez nálezů', '');
        $this->assertIsInt($second);
        $this->assertSame($second, (int) release_pending()['id'], 'nové vydání nahradí čekající');
        $this->assertSame(1, (int) pq("SELECT COUNT(*) FROM agent_releases WHERE status = 'superseded'")->fetchColumn());
    }

    public function testMailSubjectHasNoLineBreaks(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/agenti_lib.php');
        $this->assertStringContainsString("preg_replace('/\\s+/', ' ', \$summary)", $src, 'předmět e-mailu bez zalomení (injekce hlaviček)');
        $this->assertIsInt(release_prepare(self::SHA, "Souhrn\r\nBcc: x@example.com", '', 'bez nálezů', ''));
    }

    public function testApproveCallsGithubWorkflowWithApprovedShaOnly(): void
    {
        $id = release_prepare(self::SHA, 'Souhrn', '', 'bez nálezů', '');
        $calls = [];
        $GLOBALS['RELEASE_HTTP'] = function (string $m, string $u, ?array $b) use (&$calls) {
            $calls[] = [$m, $u, $b];
            return [204, ''];
        };
        $this->assertStringContainsString('není nastavené', (string) release_approve($id), 'bez tokenu v config.php se nic nevolá');
        $this->assertSame([], $calls);

        $GLOBALS['RELEASE_CONFIG'] = ['repo' => 'vlastnik/repo', 'github_token' => 'tajny'];
        try {
            $this->assertTrue(release_config()['ok']);
            $this->assertNull(release_approve($id));
            $this->assertSame('POST', $calls[0][0]);
            $this->assertSame('https://api.github.com/repos/vlastnik/repo/actions/workflows/vydani.yml/dispatches', $calls[0][1]);
            $this->assertSame(['ref' => 'main', 'inputs' => ['sha' => self::SHA]], $calls[0][2]);
            $this->assertNull(release_pending());
            $this->assertStringContainsString('už není', (string) release_approve($id), 'podruhé ne');
            $this->assertCount(1, $calls);
            $this->assertNull(release_done(self::SHA, true, 'Produkce běží.'));
            $this->assertSame('deployed', pq('SELECT status FROM agent_releases WHERE id = ?', [$id])->fetchColumn());
        } finally {
            unset($GLOBALS['RELEASE_CONFIG']);
        }
    }

    public function testGithubRefusalIsReported(): void
    {
        $id = release_prepare(self::SHA, 'Souhrn', '', 'bez nálezů', '');
        $GLOBALS['RELEASE_HTTP'] = fn() => [404, ''];
        $GLOBALS['RELEASE_CONFIG'] = ['repo' => 'a/b', 'github_token' => 'x'];
        try {
            $this->assertStringContainsString('HTTP 404', (string) release_approve($id));
            $this->assertSame('failed', pq('SELECT status FROM agent_releases WHERE id = ?', [$id])->fetchColumn());
        } finally {
            unset($GLOBALS['RELEASE_CONFIG']);
        }
    }

    public function testRejectKeepsReleaseOnStaging(): void
    {
        $id = release_prepare(self::SHA, 'Souhrn', '', 'bez nálezů', '');
        release_reject($id, 'Počkat po víkendu.');
        $this->assertNull(release_pending());
        $this->assertSame('rejected', pq('SELECT status FROM agent_releases WHERE id = ?', [$id])->fetchColumn());
        $this->assertNotNull(release_done(self::SHA, true), 'nenasazované vydání se neuzavře');
    }

    public function testMenuPageAndMcpTools(): void
    {
        $this->assertContains('/agenti', array_map(fn($i) => $i[0], CONSOLE_AREAS['podpora'][2]));
        $mcp = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_mcp.php');
        foreach (['report_run', 'list_agent_runs', 'prepare_release', 'finish_release', 'list_releases', 'add_finding', 'get_statistics'] as $tool) {
            $this->assertStringContainsString("'name' => '$tool'", $mcp);
            $this->assertStringContainsString("case '$tool':", $mcp);
        }
        release_prepare(self::SHA, 'Vydání <b>test</b>', "Změna A", 'bez nálezů', '');
        agent_run_add('hlaseni', 'ok', 'Vyřízeno 3 hlášení.');
        $agents = agents_overview(); $runs = agent_runs('', 25); $pending = release_pending(); $releases = release_list(8);
        $cfg = release_config(); $live = false;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/agenti/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<h1>Agenti</h1>', $html);
        $this->assertStringContainsString('Nasadit do produkce', $html);
        $this->assertStringContainsString('Vydání &lt;b&gt;test&lt;/b&gt;', $html, 'výstup je escapovaný');
        $this->assertStringContainsString('Vyřízeno 3 hlášení.', $html);
        $this->assertStringContainsString('disabled', $html, 'bez tokenu je tlačítko neaktivní');
    }

    /** Každý agent má vlastní sekci: co dělá a nedělá, na čem se zasekl a jen své běhy. */
    public function testEachAgentHasOwnSection(): void
    {
        agent_run_add('stavitel', 'ok', 'Postaven návrh A.');
        agent_run_add('stavitel', 'needs_you', 'Návrh <i>B</i> je nejasný.', 'Chybí rozhodnutí o ceně.');
        agent_run_add('hlidaci', 'ok', 'Bez nálezů.');
        $agents = agents_overview(); $pending = null; $releases = []; $cfg = release_config(); $live = false;
        $this->assertSame('needs_you', $agents['stavitel']['stuck']['kind']);
        $this->assertNull($agents['hlidaci']['stuck']);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/agenti/console.php';
        $html = (string) ob_get_clean();
        foreach (AGENTS as $slug => $a) {
            $this->assertStringContainsString('id="agent-' . $slug . '"', $html);
            $this->assertNotSame('', $a['not'], $slug);
        }
        $this->assertSame(count(AGENTS), substr_count($html, '<dt>Nedělá</dt>'));
        $st = substr($html, strpos($html, 'id="agent-stavitel"'), strpos($html, 'id="agent-pruzkum"') - strpos($html, 'id="agent-stavitel"'));
        $this->assertStringContainsString('agent-stuck', $st);
        $this->assertStringContainsString('Beru na vědomí', $st);
        $this->assertStringContainsString('Návrh &lt;i&gt;B&lt;/i&gt; je nejasný.', $st, 'výstup je escapovaný');
        $this->assertStringContainsString('Chybí rozhodnutí o ceně.', $st);
        $this->assertStringNotContainsString('Bez nálezů.', $st, 'běhy jiných agentů se nemíchají');
        $hl = substr($html, strpos($html, 'id="agent-hlidaci"'));
        $this->assertStringContainsString('Nic nevázne', substr($hl, 0, strpos($hl, '</section>')));
    }

    /** Tlačítko selhalo, ale commit se nasadil jinou cestou: vydání jde uzavřít jako nasazené. */
    public function testFailedReleaseCanBeClosedAsDeployedAndHintNamesCause(): void
    {
        $sha = str_repeat('c', 40);
        $id = release_prepare($sha, 'Vydání C', '', 'bez nálezů', '');
        pq("UPDATE agent_releases SET status = 'failed' WHERE id = ?", [$id]);
        $this->assertIsString(release_done($sha, false), 'neúspěch jde zapsat jen k nasazovanému vydání');
        $this->assertNull(release_done($sha, true, 'Nasazeno ručně.'));
        $this->assertSame('deployed', pq('SELECT status FROM agent_releases WHERE id = ?', [$id])->fetchColumn());
        $this->assertStringContainsString('repozitář nevidí', release_http_hint(404));
        $this->assertStringContainsString('Actions: Read and write', release_http_hint(403));
    }

    public function testFindingBecomesAutoReportOnce(): void
    {
        $this->assertIsString(agent_finding_add('', 'x'));
        $this->assertIsString(agent_finding_add('Titul', 'x', 'https://example.com/'), 'jen adresy služby');
        $id = agent_finding_add('Nález ' . self::SHA, 'Na /cenik chybí popis.', 'https://staging.spolecnyweb.cz/cenik');
        $this->assertIsInt($id);
        $r = rq('SELECT * FROM reports WHERE id = ?', [$id])->fetch();
        $this->assertSame('auto', $r['type']);
        $this->assertStringContainsString('Na /cenik chybí popis.', $r['body']);
        $this->assertSame($id, agent_finding_add('Nález ' . self::SHA, 'Znovu.'), 'stejný nález se neotevře podruhé');
        $this->assertSame(2, (int) rq('SELECT hits FROM reports WHERE id = ?', [$id])->fetchColumn());
        rq('DELETE FROM reports WHERE id = ?', [$id]);
    }

    public function testStatisticsToolHasNoHouseNames(): void
    {
        $house = house_visits_summary(30);
        unset($house['rows']);
        $json = json_encode(['visits' => visits_summary(30), 'funnel' => visits_funnel(30), 'house' => $house, 'interest' => interest_counts()], JSON_UNESCAPED_UNICODE);
        $this->assertJson((string) $json);
        $mcp = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_mcp.php');
        $this->assertStringContainsString("unset(\$house['rows'])", $mcp, 'řádky po domech se ven nevracejí');
    }

    /** Každý agent má soubor pravidel a ten odkazuje na společná pravidla; schvalování nasazení je v CLAUDE.md. */
    public function testEveryAgentHasRules(): void
    {
        $root = dirname(__DIR__, 2);
        $files = ['hlaseni' => 'agent-hlaseni', 'hlidaci' => 'agent-hlidaci', 'zpetna-vazba' => 'agent-zpetna-vazba', 'pruzkum' => 'agent-zlepsovani', 'stavitel' => 'agent-stavitel', 'vydani' => 'agent-vydani'];
        $this->assertEqualsCanonicalizing(array_keys(AGENTS), array_keys($files));
        $overview = (string) file_get_contents($root . '/docs/agenti.md');
        foreach ($files as $slug => $f) {
            $txt = (string) file_get_contents($root . '/docs/' . $f . '.md');
            $this->assertNotSame('', $txt, $f);
            $this->assertStringContainsString('docs/' . $f . '.md', $overview, $f . ' je v přehledu');
            $this->assertMatchesRegularExpression('/report_run|docs\/agenti\.md/', $txt, $f);
        }
        $this->assertStringContainsString('vydani.yml', (string) file_get_contents($root . '/CLAUDE.md'));
        $this->assertStringContainsString('nikdy', mb_strtolower((string) file_get_contents($root . '/docs/agent-vydani.md')));
    }

    public function testReleaseWorkflowGuards(): void
    {
        $y = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/vydani.yml');
        foreach (['workflow_dispatch', 'merge-base --is-ancestor origin/main', 'vendor/bin/phpunit', 'composer audit', 'gh workflow run nasazeni.yml --ref main', '[0-9a-f]{40}'] as $k) {
            $this->assertStringContainsString($k, $y, $k);
        }
        $this->assertStringNotContainsString('--force', $y);
        $this->assertStringNotContainsString('-f ', $y);
    }

    /** „Čeká na Vás“ počítá jen poslední běh každého agenta; starší běhy a běhy agenta Vydání ne. */
    public function testWaitingCountsOnlyLatestRunPerAgent(): void
    {
        pq("DELETE FROM agent_releases");
        $old = date('Y-m-d H:i:s', time() - 3600);
        $new = date('Y-m-d H:i:s');
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('stavitel','needs_you','starý',?)", [$old]);
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('stavitel','needs_you','nový',?)", [$new]);
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('pruzkum','needs_you','čeká',?)", [$old]);
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('hlaseni','needs_you','vyřešeno',?)", [$old]);
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('hlaseni','ok','hotovo',?)", [$new]);
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('vydani','needs_you','vydání',?)", [$new]);
        $this->assertSame(2, agents_waiting(), 'stavitel + průzkum; hlášení vyřešeno pozdějším během, vydání se počítá jen přes čekající vydání');
        pq("INSERT INTO agent_runs (agent, status, summary, created_at) VALUES ('hlidaci','needs_you','starší než týden',?)", [date('Y-m-d H:i:s', time() - 8 * 86400)]);
        $this->assertSame(2, agents_waiting(), 'běh starší než 7 dní se nepočítá');
    }

    /** Kontrola spojení řekne, co přesně je špatně, nic nespouští a token nevypíše. */
    public function testReleaseCheckNamesTheCause(): void
    {
        $calls = [];
        $codes = [];
        $GLOBALS['RELEASE_HTTP'] = function (string $m, string $u, ?array $b) use (&$calls, &$codes) {
            $calls[] = $m . ' ' . $u;
            return [array_shift($codes), '{"full_name":"Vlastnik/Repo"}'];
        };
        try {
            $GLOBALS['RELEASE_CONFIG'] = ['repo' => 'https://github.com/a/b', 'github_token' => 'tajny-token'];
            [$ok, $msg] = release_check();
            $this->assertFalse($ok);
            $this->assertStringContainsString('nemá tvar vlastník/název', $msg);
            $this->assertSame([], $calls, 'se špatným názvem se GitHub nevolá');

            // Vzor zkopírovaný z návodu: řekne to rovnou, GitHub se nevolá a tlačítko vydání zůstane vypnuté.
            $GLOBALS['RELEASE_CONFIG'] = ['repo' => 'vlastnik/repozitar', 'github_token' => 'tajny-token'];
            [$ok, $msg] = release_check();
            $this->assertFalse($ok);
            $this->assertStringContainsString('vzorový název', $msg);
            $this->assertSame([], $calls);
            $this->assertFalse(release_config()['ok']);

            $GLOBALS['RELEASE_CONFIG'] = ['repo' => 'vlastnik/repo', 'github_token' => 'tajny-token'];
            foreach ([[[404], 'špatně název'], [[401], 'neplatný'], [[200, 404], 'Actions: Read and write']] as [$seq, $needle]) {
                $codes = $seq;
                [$ok, $msg] = release_check();
                $this->assertFalse($ok);
                $this->assertStringContainsString($needle, $msg);
                $this->assertStringNotContainsString('tajny-token', $msg);
            }
            $codes = [200, 200];
            [$ok, $msg] = release_check();
            $this->assertTrue($ok);
            $this->assertStringContainsString('Vlastnik/Repo', $msg);
            foreach ($calls as $c) {
                $this->assertStringStartsWith('GET ', $c, 'kontrola jen čte');
            }
            $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/agenti/console.php');
            $this->assertStringContainsString("url('/agenti/spojeni')", $view);
        } finally {
            unset($GLOBALS['RELEASE_HTTP'], $GLOBALS['RELEASE_CONFIG']);
        }
    }

    /** Co je v produkci, konzole ke schválení nenabízí (hlášení 24. 12. 2026: tlačítko selhalo na vydání schváleném v chatu). */
    public function testReleaseAlreadyInProductionClosesItself(): void
    {
        pq('DELETE FROM agent_releases');
        $sha = str_repeat('a1', 20);
        $newer = str_repeat('b2', 20);
        $f = (string) tempnam(sys_get_temp_dir(), 'commity');
        $GLOBALS['RELEASE_DEPLOYED_FILE'] = $f;
        try {
            $id = release_prepare($sha, 'Vydání', 'změny', 'bez nálezů', 'ok');
            $this->assertIsInt($id);
            $this->assertSame($id, (int) (release_pending()['id'] ?? 0), 'dokud v produkci není, čeká');
            file_put_contents($f, $newer . "\n" . $sha . "\n");
            $this->assertNull(release_pending());
            $row = release_list(1)[0];
            $this->assertSame('deployed', $row['status']);
            $this->assertStringContainsString('jinou cestou', $row['note']);
            $GLOBALS['RELEASE_HTTP'] = function () { $this->fail('GitHub se nesmí volat'); };
            $this->assertStringContainsString('už v produkci je', (string) release_approve($id));
            $this->assertStringContainsString('už v produkci je', (string) release_prepare($newer, 'Vydání', '', 'bez nálezů', ''));
            pq("UPDATE agent_releases SET status = 'failed', note = 'chyba' WHERE id = ?", [$id]);
            $this->assertSame('deployed', release_list(1)[0]['status'], 'selhané tlačítko se opraví také');
            pq("UPDATE agent_releases SET status = 'rejected' WHERE id = ?", [$id]);
            $this->assertSame('rejected', release_list(1)[0]['status'], 'rozhodnutí provozovatele se nepřepisuje');
        } finally {
            unset($GLOBALS['RELEASE_DEPLOYED_FILE'], $GLOBALS['RELEASE_HTTP']);
            @unlink($f);
            pq('DELETE FROM agent_releases');
        }
        $wf = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/nasazeni.yml');
        $this->assertStringContainsString('if [ "$GITHUB_REF_NAME" = main ]; then git log --format=%H -300 > ../nasazeni/app/nasazene_commity.txt; fi', $wf, 'seznam má jen produkce');
    }
}
