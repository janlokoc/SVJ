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

    /**
     * Dům opravdu v edici Zdarma (ne podvržený stav 'plan'): kokpit se vykreslí bez varování PHP, u hlídání mimo edici
     * je „není ve Vaší edici“, položky funkcí mimo edici nejsou v „Čeká na Vás“ a čtyři oblasti zůstávají.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFreeEditionHouseRendersWithoutPaidFeatures(): void
    {
        $today = '2026-12-10';
        $old = pq("SELECT billing, plan, paid_until, trial_ends FROM tenants WHERE slug = 'dum'")->fetch(\PDO::FETCH_ASSOC);
        $jmhz = val("SELECT value FROM settings WHERE `key` = 'ap_jmhz'");
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        pq("DELETE FROM feature_trials WHERE tenant = 'dum'");
        $m = $t = $z = 0;
        $errors = [];
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$errors): bool {
            $errors[] = $msg . ' (' . basename($file) . ':' . $line . ')';
            return true;
        });
        try {
            $this->assertSame('free', plan_edition());
            $this->assertTrue(plan_has('revize') && plan_has('ukoly'), 'revize a úkoly jsou od 12/2026 i v edici Zdarma');
            foreach (['vydaje', 'smlouvy', 'platby', 'vyuctovani', 'odecty', 'schuze-vyboru'] as $f) {
                $this->assertFalse(plan_has($f), $f . ' není v edici Zdarma');
            }
            q("DELETE FROM settings WHERE `key` = 'ap_jmhz'");
            setting('__reset');
            // Po termínu: revize a úkol (od 12/2026 v každé edici) a stará závada.
            q("INSERT INTO maintenance (title, contractor, interval_months, next_date) VALUES ('Kokpit Zdarma revize', '', 12, '2026-11-01')");
            $m = (int) db()->lastInsertId();
            task_ready();
            q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', ['Kokpit Zdarma úkol', '', '', '2026-11-05', 0, 'test', '2026-10-01 00:00:00']);
            $t = (int) db()->lastInsertId();
            ticket_ready();
            q("INSERT INTO tickets (subject, body, status, created_at, updated_at) VALUES ('Kokpit Zdarma závada', 'Nesvítí světlo.', 'new', '2026-11-01 10:00:00', '2026-11-01 10:00:00')");
            $z = (int) db()->lastInsertId();

            $k = kokpit($today);
            $this->assertNotNull($k, 'přehled „Co je potřeba“ je i v edici Zdarma');
            $html = $this->view($k);
            $this->assertSame([], $errors, 'vykreslení kokpitu v edici Zdarma bez varování PHP');

            // Co web hlídá: funkce mimo edici mají stav 'plan' a v obrazovce „není ve Vaší edici“.
            $watch = array_column($k['watch'], 1, 0);
            foreach (['Faktury', 'Smlouvy', 'Nedoplatky', 'Vyúčtování služeb', 'Neobvyklá spotřeba vody', 'Schůze výboru', 'Ověření (cejch) měřidel'] as $label) {
                $this->assertSame('plan', $watch[$label] ?? null, $label);
            }
            foreach (['Revize a kontroly', 'Nálezy z revizí', 'Úkoly výboru'] as $label) {
                $this->assertSame('on', $watch[$label] ?? null, $label . ' hlídá web i v edici Zdarma');
            }
            $this->assertSame('on', $watch['Závady a možné havárie'], 'závady hlídá web v každé edici');
            $this->assertContains($watch['Hlášení o odměnách výboru (JMHZ)'], ['off', 'na'], 'připomínka JMHZ na edici nezávisí');
            $plan = count(array_filter($watch, fn($s) => $s === 'plan'));
            $this->assertSame($plan, substr_count($html, 'není ve Vaší edici'));
            foreach ($k['watch'] as [$label, $state, $what]) {
                if ($state === 'plan') {
                    $this->assertStringContainsString('<strong>' . e($label) . '</strong> <small class="muted">není ve Vaší edici</small>', $html);
                    $this->assertStringNotContainsString(e($what), $html, 'u funkce mimo edici se netvrdí, co web hlídá');
                }
            }

            // „Čeká na Vás“ i oblasti: jen to, co edice má.
            $all = array_column(ap_items($today), 'key');
            $this->assertContains('rev:' . $m, $all, 'revize po termínu čeká na výbor i v edici Zdarma');
            $this->assertContains('ukol:' . $t, $all);
            $this->assertContains('tic:' . $z, array_column($k['waiting'], 'key'), 'závada po lhůtě na výbor čeká i v edici Zdarma');
            foreach ($k['waiting'] as $it) {
                $this->assertNotContains($it['source'], ['Faktura', 'Smlouva', 'Platby', 'Schůze výboru', 'Spotřeba'], $it['title']);
            }
            $this->assertStringContainsString('Kokpit Zdarma revize', $html);
            $this->assertStringContainsString('Závada: Kokpit Zdarma závada', $html);

            $this->assertSame(array_keys(KOKPIT_AREAS), array_keys($k['areas']));
            $this->assertSame(4, substr_count($html, 'class="card kok-area"'), 'čtyři oblasti zůstávají');
            foreach ($k['areas'] as $a) {
                $this->assertStringContainsString('<strong>' . e($a['label']) . '</strong>', $html);
            }
            $this->assertSame($k['counts']['all'], array_sum(array_column($k['areas'], 'count')));
            $this->assertGreaterThanOrEqual(1, $k['areas']['technika']['count']);
        } finally {
            restore_error_handler();
            q('DELETE FROM maintenance WHERE id = ?', [$m]);
            q('DELETE FROM tasks WHERE id = ?', [$t]);
            q('DELETE FROM tickets WHERE id = ?', [$z]);
            if ($jmhz !== null && $jmhz !== false) {
                q("INSERT INTO settings (`key`, value) VALUES ('ap_jmhz', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$jmhz]);
            }
            setting('__reset');
            pq('UPDATE tenants SET billing = ?, plan = ?, paid_until = ?, trial_ends = ? WHERE slug = ?', [$old['billing'], $old['plan'], $old['paid_until'], $old['trial_ends'], 'dum']);
        }
    }
}
