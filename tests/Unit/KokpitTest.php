<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kokpit výboru: položky „Co je potřeba“ po oblastech se stavem, co čeká na výbor a co web hlídá (12/2026). */
final class KokpitTest extends TestCase
{
    private array $ids = [];

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            q('DELETE FROM maintenance WHERE id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function view(array $kokpit): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/admin/_kokpit.php';
        return (string) ob_get_clean();
    }

    public function testItemsLandInAreasWithWorstLevel(): void
    {
        $it = fn(string $key, string $source, string $level) => ['key' => $key, 'source' => $source, 'level' => $level, 'title' => 'x', 'why' => '', 'due' => '', 'href' => '/admin'];
        $this->assertSame('technika', kokpit_area($it('rev:1', 'Revize', 'late')));
        $this->assertSame('finance', kokpit_area($it('nedoplatky', 'Platby', 'soon')));
        $this->assertSame('finance', kokpit_area($it('vyu:3', 'Zákonná lhůta', 'week')), 'vyúčtování patří do financí');
        $this->assertSame('rozhodovani', kokpit_area($it('shromazdeni', 'Zákonná lhůta', 'soon')));
        $this->assertSame('lide', kokpit_area($it('zad:pending', 'Žádosti obyvatel', 'soon')));
        foreach (KOKPIT_SOURCE_AREA as $area) {
            $this->assertArrayHasKey($area, KOKPIT_AREAS);
            $this->assertArrayHasKey($area, ADMIN_AREAS);
        }

        q("INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES ('Kokpit test revize', '', NULL, 12, ?, '')", [date('Y-m-d', strtotime('-10 day'))]);
        $this->ids[] = (int) db()->lastInsertId();
        $k = kokpit();
        $this->assertNotNull($k);
        $this->assertSame(array_keys(KOKPIT_AREAS), array_keys($k['areas']));
        $this->assertSame($k['counts']['all'], array_sum(array_column($k['areas'], 'count')), 'každá položka je právě v jedné oblasti');
        if (plan_has('revize')) {
            $this->assertSame('late', $k['areas']['technika']['level'], 'revize po termínu obarví Technickou správu');
            $this->assertNotEmpty($k['waiting']);
            $this->assertNotContains('soon', array_column($k['waiting'], 'level'), '„Čeká na Vás“ jsou jen věci po termínu a tento týden');
        }
        $this->assertLessThanOrEqual(6, count($k['waiting']));

        $html = $this->view($k);
        $this->assertStringContainsString('Čeká na Vás', $html);
        $this->assertStringContainsString('Co web hlídá za Vás', $html);
        $this->assertStringContainsString('Web sám nic neodesílá', $html);
        foreach ($k['areas'] as $a) {
            $this->assertStringContainsString(e($a['label']), $html);
        }
    }

    public function testWatchListSaysWhatIsOffAndWhy(): void
    {
        $w = kokpit_watch();
        $this->assertGreaterThanOrEqual(12, count($w));
        foreach ($w as [$label, $state, $what]) {
            $this->assertContains($state, ['on', 'plan', 'off'], $label);
            $this->assertNotSame('', $what);
        }
        $k = ['counts' => ['all' => 0, 'late' => 0, 'week' => 0, 'soon' => 0], 'waiting' => [], 'waitingMore' => 0, 'weekly' => false, 'weeklyWeek' => '',
            'areas' => ['finance' => ['label' => 'Finance', 'icon' => 'wallet', 'href' => '/admin/platby', 'level' => 'ok', 'count' => 0, 'top' => null]],
            'watch' => [['Faktury', 'plan', 'x'], ['Nedoplatky', 'off', 'y'], ['Revize a kontroly', 'on', 'termíny']]];
        $html = $this->view($k);
        $this->assertStringContainsString('Tento týden nic nehoří.', $html);
        $this->assertStringContainsString('není ve Vaší edici', $html);
        $this->assertStringContainsString('vypnuto', $html);
        $this->assertStringContainsString('Týdenní e-mail správcům je vypnutý.', $html);
        $this->assertStringContainsString('Nic k řešení.', $html);
        $dash = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/_dash.php');
        $this->assertStringContainsString('$todo && empty($kokpit)', $dash, 'karta Co je potřeba se s kokpitem neopakuje');
    }
}
