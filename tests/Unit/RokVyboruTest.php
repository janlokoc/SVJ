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
        $this->assertStringContainsString('Rok výboru na časové ose', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/_kokpit.php'));
    }
}
