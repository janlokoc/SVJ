<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Rok výboru na časové ose: úkoly, roční povinnosti, revize a JMHZ po měsících se stavem (12/2026). */
final class RokVyboruTest extends TestCase
{
    private array $maint = [];
    private array $tasks = [];

    protected function tearDown(): void
    {
        foreach ($this->maint as $id) {
            q('DELETE FROM maintenance WHERE id = ?', [$id]);
        }
        foreach ($this->tasks as $id) {
            q('DELETE FROM tasks WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` = 'ap_jmhz'");
        setting('__reset');
        parent::tearDown();
    }

    private function find(array $t, int $month, string $title): ?array
    {
        foreach ($t['months'][$month]['items'] as $it) {
            if ($it['title'] === $title) {
                return $it;
            }
        }
        return null;
    }

    public function testTasksDutiesAndRevisionsLandInMonthsWithState(): void
    {
        task_ready();
        $today = '2031-05-10';
        [$dutyTitle, $dutyDue] = ap_calendar_items(2031)['vyuctovani'];
        foreach ([['Rok test hotovo', '2031-02-10', 1], ['Rok test po termínu', '2031-04-02', 0], ['Rok test plán', '2031-09-01', 0], [$dutyTitle, $dutyDue, 1]] as [$title, $due, $done]) {
            q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', [$title, '', '', $due, $done, 'test', '2031-01-01 00:00:00']);
            $this->tasks[] = (int) val('SELECT MAX(id) FROM tasks');
        }
        q('INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES (?,?,?,?,?,?)', ['Rok test výtah', '', '2031-03-05', 3, '2031-06-05', '']);
        $this->maint[] = (int) val('SELECT MAX(id) FROM maintenance');

        $t = rok_timeline(2031, $today);
        $this->assertCount(12, $t['months']);
        $this->assertSame('done', $this->find($t, 2, 'Rok test hotovo')['state']);
        $this->assertSame('late', $this->find($t, 4, 'Rok test po termínu')['state']);
        $this->assertSame('plan', $this->find($t, 9, 'Rok test plán')['state']);
        $this->assertSame('done', $this->find($t, 3, 'Revize: Rok test výtah')['state']);
        $this->assertSame('plan', $this->find($t, 6, 'Revize: Rok test výtah')['state']);
        $this->assertTrue($t['months'][5]['current']);
        $this->assertSame('late', $t['months'][4]['worst'], 'nejhorší stav měsíce určuje barvu na ose');
        // Povinnost založená jako úkol je na ose jednou (jako úkol), nezaložená jako „nehlídá se“.
        $duty = array_values(array_filter($t['months'][4]['items'], fn($i) => $i['title'] === $dutyTitle));
        $this->assertCount(1, $duty);
        $this->assertSame('done', $duty[0]['state']);
        $this->assertSame('todo', $this->find($t, 9, ap_calendar_items(2031)['pojisteni'][0])['state']);
        $this->assertSame(array_sum($t['counts']), array_sum(array_map(fn($m) => count($m['items']), $t['months'])));
    }

    public function testJmhzOnlyWhenRewardsArePaid(): void
    {
        $t = rok_timeline(2031, '2031-05-10');
        $this->assertNull($this->find($t, 7, 'JMHZ za červen'));
        q("INSERT INTO settings (`key`, value) VALUES ('ap_jmhz', '1') ON CONFLICT(`key`) DO UPDATE SET value = '1'");
        setting('__reset');
        $t = rok_timeline(2031, '2031-05-10');
        $this->assertSame('plan', $this->find($t, 7, 'JMHZ za červen')['state']);
        $this->assertSame('2031-07-20', $this->find($t, 7, 'JMHZ za červen')['due']);
        $this->assertSame('past', $this->find($t, 2, 'JMHZ za leden')['state']);
        $this->assertSame('JMHZ za prosinec', $t['months'][1]['items'][array_key_last($t['months'][1]['items'])]['title'] ?? $this->find($t, 1, 'JMHZ za prosinec')['title']);
    }

    /** Položky JMHZ na ose (zdroj „Odměny výboru“) po měsících. */
    private function jmhz(array $t): array
    {
        $out = [];
        foreach ($t['months'] as $mth => $m) {
            foreach ($m['items'] as $it) {
                if ($it['kind'] === 'Odměny výboru') {
                    $out[$mth][] = $it;
                }
            }
        }
        return $out;
    }

    /** Dům, který v profilu uvede, že vyplácí odměny výboru: dvanáct hlášení JMHZ s termínem 20. dne a stavem podle „dneška“. */
    public function testJmhzTwelveMonthsWithStateByToday(): void
    {
        ap_ready();
        $saved = [];
        foreach (all("SELECT `key`, value FROM settings WHERE `key` LIKE 'prof\\_%' ESCAPE '\\' OR `key` = 'ap_jmhz'") as $r) {
            $saved[$r['key']] = $r['value'];
        }
        $state = all("SELECT * FROM ap_state WHERE item_key LIKE 'jmhz:%'");
        try {
            q("DELETE FROM ap_state WHERE item_key LIKE 'jmhz:%'");
            // Vypnuto (výbor odpověděl, že odměny nevyplácí): na ose není ani jedno hlášení.
            profil_save(['odmeny' => 'ne'] + profil_get());
            $this->assertSame('0', setting('ap_jmhz', '0'));
            $this->assertSame([], $this->jmhz(rok_timeline(2027, '2027-06-25')));

            // Zapnuto v profilu domu (stejná cesta jako formulář).
            profil_save(['odmeny' => 'ano'] + profil_get());
            $this->assertSame('1', setting('ap_jmhz', '0'));
            $today = '2027-06-25';
            $t = rok_timeline(2027, $today);
            $j = $this->jmhz($t);
            $this->assertSame(range(1, 12), array_keys($j), 'hlášení v každém měsíci');
            foreach ($j as $mth => $items) {
                $this->assertCount(1, $items, 'jedno hlášení za měsíc');
                $it = $items[0];
                $this->assertSame(sprintf('2027-%02d-20', $mth), $it['due'], 'termín je 20. den měsíce');
                $this->assertSame('JMHZ za ' . AP_MONTHS[($mth + 10) % 12], $it['title'], 'hlášení je za předchozí měsíc');
                $this->assertSame('/admin/autopilot', $it['href']);
                // Minulé měsíce proběhly, aktuální po 20. dni bez „Vyřízeno“ je po termínu, budoucí jsou plánované.
                $this->assertSame($mth < 6 ? 'past' : ($mth === 6 ? 'late' : 'plan'), $it['state'], $it['title']);
            }
            $this->assertSame('JMHZ za prosinec', $j[1][0]['title']);
            $this->assertSame('late', $t['months'][6]['worst']);

            // V den termínu a před ním je hlášení aktuálního měsíce ještě plánované.
            foreach (['2027-06-20', '2027-06-01'] as $d) {
                $this->assertSame('plan', $this->jmhz(rok_timeline(2027, $d))[6][0]['state'], $d);
            }
            // Výbor ho v „Co je potřeba“ označil jako vyřízené: už není po termínu.
            $open = ap_src_jmhz($today)[0];
            $this->assertSame(['jmhz:2027-05', '2027-06-20', 'late'], [$open['key'], $open['due'], $open['level']]);
            $this->assertTrue(ap_set_state($open['key'], 'done', $open['sig'], 'Test', $today));
            $this->assertSame('past', $this->jmhz(rok_timeline(2027, $today))[6][0]['state']);
            // Další měsíc je nové hlášení – vyřízení minulého ho neskryje.
            $july = $this->jmhz(rok_timeline(2027, '2027-07-21'));
            $this->assertSame(['past', 'late', 'plan'], [$july[6][0]['state'], $july[7][0]['state'], $july[8][0]['state']]);

            // Pohled na jiný rok, než je „dnes“: minulý rok celý proběhl, příští je celý plánovaný.
            $this->assertSame(['past'], array_values(array_unique(array_map(fn($i) => $i[0]['state'], $this->jmhz(rok_timeline(2027, '2028-02-10'))))));
            $this->assertSame(['plan'], array_values(array_unique(array_map(fn($i) => $i[0]['state'], $this->jmhz(rok_timeline(2028, $today))))));
            // Povinnost platí od 1. 4. 2026: v roce 2026 jsou hlášení až od dubna.
            $this->assertSame(range(4, 12), array_keys($this->jmhz(rok_timeline(2026, '2026-12-10'))));

            profil_save(['odmeny' => 'ne'] + profil_get());
            $this->assertSame([], $this->jmhz(rok_timeline(2027, $today)), 'po vypnutí hlášení z osy zmizí');
        } finally {
            q("DELETE FROM ap_state WHERE item_key LIKE 'jmhz:%'");
            foreach ($state as $r) {
                unset($r['id']);
                q('INSERT INTO ap_state (' . implode(', ', array_keys($r)) . ') VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')', array_values($r));
            }
            q("DELETE FROM settings WHERE `key` LIKE 'prof\\_%' ESCAPE '\\' OR `key` = 'ap_jmhz'");
            foreach ($saved as $k => $v) {
                q('INSERT INTO settings (`key`, value) VALUES (?, ?)', [$k, $v]);
            }
            setting('__reset');
        }
    }

    public function testPageIsAdminOnlyAndEscapes(): void
    {
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_autopilot.php');
        $this->assertMatchesRegularExpression("~'/admin/autopilot/rok', function \\(\\) \\{\\s+require_admin\\(\\);~", $r);
        task_ready();
        q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', ['<b>x</b> rok', '', '', '2031-08-08', 0, 'test', '2031-01-01 00:00:00']);
        $this->tasks[] = (int) val('SELECT MAX(id) FROM tasks');
        $t = rok_timeline(2031, '2031-05-10');
        $thisYear = 2031;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/autopilot/rok.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt; rok', $html);
        $this->assertStringNotContainsString('<b>x</b> rok', $html);
        $this->assertSame(12, substr_count($html, '<section class="rok-month'));
        // Skutečná osa: linka roku, 12 měsíců, značka „dnes“ a jeden bod za každou položku, odkazující na ni v seznamu.
        $ax = rok_axis($t);
        $this->assertCount(12, $ax['months']);
        $this->assertNotNull($ax['today']);
        $this->assertSame(array_sum($t['counts']), count($ax['dots']));
        $this->assertSame(count($ax['dots']), substr_count($html, '<circle class="rok-dot '));
        $this->assertStringContainsString('class="rok-osa-line"', $html);
        $this->assertStringContainsString('>dnes</text>', $html);
        foreach ($ax['dots'] as $d) {
            $this->assertStringContainsString('id="i' . $d['n'] . '"', $html);
            $this->assertGreaterThanOrEqual(ROK_AXIS['x0'], $d['x']);
            $this->assertLessThanOrEqual(ROK_AXIS['x0'] + ROK_AXIS['len'], $d['x']);
        }
        // Body se stejným datem se neskládají přes sebe.
        $seen = [];
        foreach ($ax['dots'] as $d) {
            $this->assertArrayNotHasKey($d['x'] . '|' . $d['y'], $seen);
            $seen[$d['x'] . '|' . $d['y']] = true;
        }
        $this->assertNull(rok_axis(rok_timeline(2030, '2031-05-10'))['today'], 'v jiném roce značka dnes není');
        // Rok výboru otevírá záložka stránky Co je potřeba (12/2026), ne tlačítko na přehledu.
        $this->assertContains('/admin/autopilot/rok', array_column(ADMIN_HUBS, 1, 0)['Co je potřeba']);
        $this->assertSame('Rok výboru', $GLOBALS['EXT_ADMIN_NAV']['/admin/autopilot/rok'][0]);
        $this->assertSame('prehled', admin_area_of('/admin/autopilot/rok'));
    }
}
