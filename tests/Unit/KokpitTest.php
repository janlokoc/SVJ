<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Jeden seznam „Co čeká“ (12/2026, dříve kokpit výboru): přehled administrace ukáže pět nejnaléhavějších položek
 * z Co je potřeba a nic dalšího neopakuje; co web hlídá a průvodce nastavením jsou na stránce Co je potřeba.
 */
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

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function view(array $kokpit): string
    {
        ob_start();
        require $this->root() . '/app/views/admin/_kokpit.php';
        return (string) ob_get_clean();
    }

    private function addOverdueRevisions(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            q("INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES (?, '', NULL, 12, ?, '')", ['Co čeká test revize ' . $i, date('Y-m-d', strtotime('-' . (10 + $i) . ' day'))]);
            $this->ids[] = (int) db()->lastInsertId();
        }
    }

    public function testTopFiveMostUrgentWithLinkToAll(): void
    {
        $this->assertSame('technika', kokpit_area(['key' => 'rev:1', 'source' => 'Revize']));
        $this->assertSame('finance', kokpit_area(['key' => 'vyu:3', 'source' => 'Zákonná lhůta']), 'vyúčtování patří do financí');
        $this->addOverdueRevisions(6);
        $k = kokpit();
        $this->assertNotNull($k);
        $items = ap_items();
        $this->assertSame(array_slice($items, 0, 5), $k['waiting'], 'pět nejnaléhavějších v pořadí stránky Co je potřeba');
        $this->assertSame(max(0, count($items) - 5), $k['waitingMore']);
        $this->assertSame(count($items), $k['counts']['all']);
        $this->assertArrayNotHasKey('areas', $k, 'karty oblastí jen opakovaly položky – nejsou');
        if (plan_has('revize')) {
            $this->assertSame('late', $k['waiting'][0]['level'], 'po termínu první');
            $this->assertTrue(kokpit_shows($k, 'Revize'));
        }
        $this->assertFalse(kokpit_shows($k, 'Neexistující zdroj'));
        $this->assertFalse(kokpit_shows(null, 'Revize'));

        $html = $this->view($k);
        $this->assertStringContainsString('<h2 id="kok-h">Co čeká</h2>', $html);
        $this->assertSame(count($k['waiting']), substr_count($html, '<li><span class="light'));
        $this->assertStringContainsString('href="' . url('/admin/autopilot') . '">Vše v Co je potřeba (' . $k['counts']['all'] . ')</a>', $html);
        $this->assertStringContainsString('a dalších ' . $k['waitingMore'], $html);
        foreach (['kok-area', 'Co web hlídá za Vás', 'Rok výboru'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function testSoonItemsFillTheListAndEmptyStateSaysSo(): void
    {
        $k = ['counts' => ['all' => 1, 'late' => 0, 'week' => 0, 'soon' => 1], 'waitingMore' => 0,
            'waiting' => [['key' => 'x', 'source' => 'Revize', 'title' => 'Revize <výtahu>', 'why' => 'Blíží se.', 'due' => '2027-01-11', 'href' => '/admin/revize', 'level' => 'soon']]];
        $html = $this->view($k);
        $this->assertStringContainsString('Brzy · 11. 1. 2027', $html, 'když nic nehoří, ukáže se i to, co přijde brzy');
        $this->assertStringContainsString('Revize &lt;výtahu&gt;', $html);
        $this->assertStringNotContainsString('a dalších', $html);
        $html = $this->view(['counts' => ['all' => 0, 'late' => 0, 'week' => 0, 'soon' => 0], 'waiting' => [], 'waitingMore' => 0]);
        $this->assertStringContainsString('Nic nečeká – výbor má hotovo.', $html);
    }

    /** Přehled: rychlé akce první, pak Co čeká; žádný další seznam se stejnými položkami. */
    public function testDashboardHasQuickActionsFirstAndNoRepeatedLists(): void
    {
        $view = (string) file_get_contents($this->root() . '/app/views/admin/dashboard.php');
        $this->assertLessThan(strpos($view, "require __DIR__ . '/_kokpit.php'"), strpos($view, 'dsh-actions'), 'rychlé akce nad Co čeká');
        $this->assertLessThan(strpos($view, 'storage-probe'), strpos($view, 'dsh-actions'), 'rychlé akce jsou první pod nadpisem');
        foreach (['onboarding_summary', 'planned_features', '/admin/pruvodce', 'kok-areas'] as $gone) {
            $this->assertStringNotContainsString($gone, $view);
        }
        $this->assertStringContainsString("'cin_dashboard_html'", $view, 'chybějící potvrzení prací je položka Co je potřeba');
        $dash = (string) file_get_contents($this->root() . '/app/views/admin/_dash.php');
        foreach (['Nejbližší termíny', "url('/admin/ukoly')", 'dsh-todo-h', '>Co je potřeba<'] as $gone) {
            $this->assertStringNotContainsString($gone, $dash);
        }
        $this->assertStringContainsString("\$inv && !\$shown('Faktura')", $dash, 'neuhrazené faktury se neopakují, je-li faktura v Co čeká');
        $this->assertStringContainsString("\$money && !\$shown('Platby')", $dash);
        $this->assertStringContainsString("!\$shown('Revize', 'Nález z revize')", $dash);
        $this->assertStringContainsString("\$tk && !\$shown('Závada', 'Havárie')", $dash);
    }

    /** Ukazatel faktur zmizí, když je faktura v Co čeká, a vrátí se, když tam není. */
    public function testInvoiceTileHiddenWhenInvoiceIsListed(): void
    {
        $this->loginAs('admin');
        $dash = ['today' => date('Y-m-d'), 'tickets' => null, 'money' => null, 'fund' => null, 'revize' => null, 'people' => null, 'comms' => null, 'polls' => null, 'water' => null, 'ai' => null,
            'invoices' => ['unpaid' => 1, 'unpaid_sum' => 8400.0, 'late' => 1, 'pending' => 0, 'year_total' => 0.0, 'cats' => []]];
        $render = function (?array $kokpit) use ($dash): string {
            ob_start();
            require $this->root() . '/app/views/admin/_dash.php';
            return (string) ob_get_clean();
        };
        $fak = ['key' => 'fak:1', 'source' => 'Faktura', 'title' => 'Splatnost', 'why' => '', 'due' => '', 'href' => '/admin/vydaje/1', 'level' => 'late'];
        $this->assertStringNotContainsString('Neuhrazené faktury', $render(['waiting' => [$fak], 'counts' => [], 'waitingMore' => 0]));
        $this->assertStringContainsString('Neuhrazené faktury', $render(['waiting' => [], 'counts' => [], 'waitingMore' => 0]));
        $this->assertStringContainsString('Neuhrazené faktury', $render(null));
    }

    public function testWatchListSaysWhatIsOffAndWhy(): void
    {
        $w = kokpit_watch();
        $this->assertGreaterThanOrEqual(12, count($w));
        foreach ($w as [$label, $state, $what]) {
            $this->assertContains($state, ['on', 'plan', 'off'], $label);
            $this->assertNotSame('', $what);
        }
    }

    /** Co je potřeba: záložky Rok výboru a Statistiky správy, Nastavení webu (průvodce), dokud není hotový, a Co web hlídá. */
    public function testCoJePotrebaHoldsSetupAndWatch(): void
    {
        $this->loginAs('admin');
        $render = function (?array $onb, array $watch): string {
            $items = []; $counts = ['all' => 0, 'late' => 0, 'week' => 0, 'soon' => 0]; $on = true; $ro = false; $calendarYear = 0;
            $brief = null; $briefOn = false; $briefSet = false; $summary = null; $weekly = true; $ticketDays = 7;
            ob_start();
            require $this->root() . '/app/views/ext/autopilot/index.php';
            return (string) ob_get_clean();
        };
        $step = fn(string $k, bool $imp) => ['key' => $k, 'title' => 'Krok ' . $k, 'href' => '/admin/nastaveni', 'important' => $imp];
        $onb = ['done' => 9, 'total' => 14, 'waiting' => array_map(fn($i) => $step((string) $i, $i < 2), range(0, 5)), 'hidden' => false];
        $html = $render($onb, [['Faktury', 'plan', 'x'], ['Nedoplatky', 'off', 'y'], ['Revize a kontroly', 'on', 'termíny']]);
        $this->assertStringContainsString('<h2 id="ap-onb-h">Nastavení webu</h2>', $html);
        $this->assertStringContainsString('Hotovo 9 z 14 kroků', $html);
        $this->assertSame(5, substr_count($html, '>Krok '), 'nejvýš pět čekajících kroků');
        $this->assertStringContainsString('a dalších 1', $html);
        $this->assertStringContainsString('href="' . url('/admin/pruvodce') . '">Celý průvodce nastavením', $html);
        $this->assertStringContainsString('Co web hlídá za Vás', $html);
        $this->assertStringContainsString('není ve Vaší edici', $html);
        $this->assertStringContainsString('<strong>Nedoplatky</strong> <small class="muted">vypnuto</small>', $html);
        $this->assertStringContainsString('Web sám nic neodesílá', $html);
        $this->assertStringContainsString('Nastavení upozornění', $html);
        $this->assertStringNotContainsString('Rok výboru na časové ose', $html, 'Rok výboru je záložka, ne tlačítko');

        $done = $render(['done' => 14, 'total' => 14, 'waiting' => [], 'hidden' => false], []);
        $this->assertStringNotContainsString('Nastavení webu', $done, 'hotový průvodce zmizí');
        $this->assertStringNotContainsString('Co web hlídá za Vás', $render(null, []));
        $hidden = $render(['hidden' => true] + $onb, []);
        $this->assertStringNotContainsString('ap-onb-h', $hidden);
        $this->assertStringContainsString('otevřít průvodce', $hidden, 'skrytý průvodce jde otevřít odkazem');
    }

    /** Průvodce nastavením má drobečky a oblast Přehled, ale v menu není (ADMIN_MENU_HIDDEN). */
    public function testSetupGuideIsNotASeparateMenuList(): void
    {
        $this->assertContains('/admin/pruvodce', ADMIN_MENU_HIDDEN);
        $this->assertSame('prehled', admin_area_of('/admin/pruvodce'));
        foreach (ADMIN_HUBS as [$label, $members]) {
            $this->assertNotContains('/admin/pruvodce', $members, $label);
        }
        $this->assertStringContainsString('array_flip(ADMIN_MENU_HIDDEN)', (string) file_get_contents($this->root() . '/app/views/layout.php'));
    }

    /**
     * Dům opravdu v edici Zdarma: Co čeká se vykreslí bez varování PHP a položky funkcí mimo edici v něm nejsou.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFreeEditionHouseRendersWithoutPaidFeatures(): void
    {
        $today = '2026-12-10';
        $old = pq("SELECT billing, plan, paid_until, trial_ends FROM tenants WHERE slug = 'dum'")->fetch(\PDO::FETCH_ASSOC);
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        pq("DELETE FROM feature_trials WHERE tenant = 'dum'");
        $m = $z = 0;
        $errors = [];
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$errors): bool {
            $errors[] = $msg . ' (' . basename($file) . ':' . $line . ')';
            return true;
        });
        try {
            $this->assertSame('free', plan_edition());
            q("INSERT INTO maintenance (title, contractor, interval_months, next_date) VALUES ('Kokpit Zdarma revize', '', 12, '2026-11-01')");
            $m = (int) db()->lastInsertId();
            ticket_ready();
            q("INSERT INTO tickets (subject, body, status, created_at, updated_at) VALUES ('Kokpit Zdarma závada', 'Nesvítí světlo.', 'new', '2026-11-01 10:00:00', '2026-11-01 10:00:00')");
            $z = (int) db()->lastInsertId();

            $k = kokpit($today);
            $this->assertNotNull($k, 'Co čeká je i v edici Zdarma');
            $html = $this->view($k);
            $this->assertSame([], $errors, 'vykreslení v edici Zdarma bez varování PHP');
            foreach ($k['waiting'] as $it) {
                $this->assertNotContains($it['source'], ['Faktura', 'Smlouva', 'Platby', 'Schůze výboru', 'Spotřeba'], $it['title']);
            }
            $keys = array_column($k['waiting'], 'key');
            $this->assertTrue(in_array('rev:' . $m, $keys, true) || in_array('tic:' . $z, $keys, true) || $k['waitingMore'] > 0);
            $this->assertStringContainsString('Vše v Co je potřeba', $html);
            $watch = array_column(kokpit_watch(), 1, 0);
            $this->assertSame('plan', $watch['Faktury']);
            $this->assertSame('on', $watch['Revize a kontroly']);
        } finally {
            restore_error_handler();
            q('DELETE FROM maintenance WHERE id = ?', [$m]);
            q('DELETE FROM tickets WHERE id = ?', [$z]);
            pq('UPDATE tenants SET billing = ?, plan = ?, paid_until = ?, trial_ends = ? WHERE slug = ?', [$old['billing'], $old['plan'], $old['paid_until'], $old['trial_ends'], 'dum']);
        }
    }
}
