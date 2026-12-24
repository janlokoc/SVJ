<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Čísla v menu „tady něco čeká“ (app/ext/ceka_lib.php): zdroje, rozpočítání na stránky a výpis v menu. */
final class CekaTest extends TestCase
{
    private array $del = [];

    protected function setUp(): void
    {
        parent::setUp();
        ap_ready();
        q('DELETE FROM ap_state');
        unset($_SESSION['kokpit_bell'], $_SESSION['partner_menu']);
    }
    protected function tearDown(): void
    {
        foreach ($this->del as [$t, $id]) {
            q("DELETE FROM $t WHERE id = ?", [$id]);
        }
        q('DELETE FROM ap_state');
        unset($_SESSION['kokpit_bell'], $_SESSION['partner_menu'], $GLOBALS['BILLING']);
        parent::tearDown();
    }
    private function ins(string $table, array $row): int
    {
        q("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
        $id = (int) db()->lastInsertId();
        $this->del[] = [$table, $id];
        return $id;
    }
    private function keys(): array
    {
        return array_column(ap_items(), null, 'key');
    }

    public function testNewTicketIsListedOnceAndDisappearsWhenTaken(): void
    {
        ticket_ready();
        $id = $this->ins('tickets', ['user_id' => 1, 'subject' => 'Zkouška zvonku', 'body' => 'x', 'status' => 'new', 'created_at' => date('Y-m-d H:i:s')]);
        $k = $this->keys();
        $this->assertArrayHasKey('nov:' . $id, $k);
        $this->assertSame('week', $k['nov:' . $id]['level'], 'bez termínu se počítá do čísla');
        $this->assertArrayNotHasKey('tic:' . $id, $k, 'stejné hlášení není v seznamu dvakrát');
        q("UPDATE tickets SET status = 'in_progress' WHERE id = ?", [$id]);
        $this->assertArrayNotHasKey('nov:' . $id, $this->keys());
    }

    public function testDoneItemReturnsWhenAnotherArrives(): void
    {
        bank_ready();
        fio_ready();
        $tx = fn() => $this->ins('bank_tx', ['tx_id' => uniqid('t'), 'tx_date' => date('Y-m-d'), 'amount' => 100, 'unit_id' => 0]);
        $tx();
        $it = $this->keys()['ban:platby'];
        $this->assertSame('/admin/platby#banka', $it['href']);
        ap_set_state($it['key'], 'done', $it['sig']);
        $this->assertArrayNotHasKey('ban:platby', $this->keys());
        $tx();
        $this->assertArrayHasKey('ban:platby', $this->keys(), 'přibyla další platba');
    }

    public function testBillingItemFollowsTheYellowNotice(): void
    {
        $GLOBALS['BILLING'] = ['mode' => 'paid', 'days' => 30, 'until' => ap_add_days(date('Y-m-d'), 30)];
        $this->assertArrayNotHasKey('web:predplatne', $this->keys());
        $GLOBALS['BILLING'] = ['mode' => 'trial', 'days' => 3, 'until' => ap_add_days(date('Y-m-d'), 3)];
        $this->assertSame('/admin/predplatne', $this->keys()['web:predplatne']['href']);
    }

    /** Každý odkaz seznamu musí patřit k některé položce menu, jinak by číslo u Přehledu neodpovídalo součtu. */
    public function testEveryLinkBelongsToAMenuItem(): void
    {
        $src = '';
        foreach (glob(dirname(__DIR__, 2) . '/app/ext/*_lib.php') as $f) {
            $src .= file_get_contents($f);
        }
        preg_match_all("~(?:ap_item|ceka_item)\\([^\\n]*?'(/admin/[a-z0-9/-]+)~", $src, $m);
        $hrefs = array_keys(ADMIN_NAV_BASE);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $path) {
            $this->assertNotSame([], ceka_for_menu([rtrim($path, '/') => 1], array_merge($hrefs, array_keys($GLOBALS['EXT_ADMIN_NAV'] ?? []), ['/admin/spravce-domu', '/admin/predplatne'])), $path);
        }
    }

    public function testCountsGoToTheLongestMatchingPage(): void
    {
        $by = ceka_by_path([['href' => '/admin/kontakty#vybor'], ['href' => '/admin/vydaje/5'], ['href' => '/admin/vydaje?x=1'], ['href' => '/admin/insolvence']]);
        $this->assertSame(['/admin/kontakty' => 1, '/admin/vydaje' => 2, '/admin/rejstriky' => 1],
            ceka_for_menu($by, ['/admin', '/admin/kontakty', '/admin/vydaje', '/admin/rejstriky']));
        $this->assertSame([], ceka_for_menu(['/admin/vydajexy' => 1], ['/admin/vydaje']), 'jen celá část adresy');
        $this->assertSame('', ceka_badge(0));
        $this->assertStringContainsString('<span>99</span>', ceka_badge(250));
    }

    public function testBellCarriesMenuCountsThatAddUp(): void
    {
        $b = kokpit_bell(true);
        $this->assertSame($b['count'], array_sum($b['menu']));
        $idx = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertStringContainsString("check_csrf();\n    unset(\$_SESSION['kokpit_bell']);", $idx, 'po uložení se číslo přepočítá hned');
    }

    /** AI skládá doporučení z názvů položek: jméno člověka ani účtu v nich být nesmí. */
    public function testTitlesCarryNoNames(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/ceka_lib.php');
        preg_match_all("~(?:ceka_item|ap_item)\\('[^']+'(?: \\. [^,]+)?, '[^']+', ([^\\n]*?),~", $src, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $title) {
            $this->assertStringNotContainsString("['name']", $title);
        }
    }

    public function testMenusOfAllThreeWebsShowTheBadge(): void
    {
        $v = dirname(__DIR__, 2) . '/app/views/';
        $this->assertGreaterThanOrEqual(3, substr_count((string) file_get_contents($v . 'layout.php'), 'ceka_badge('));
        $this->assertGreaterThanOrEqual(3, substr_count((string) file_get_contents($v . '_app_nav.php'), 'ceka_badge('));
        $this->assertGreaterThanOrEqual(3, substr_count((string) file_get_contents($v . 'partner/layout.php'), 'ceka_badge('));
        $this->assertGreaterThanOrEqual(3, substr_count((string) file_get_contents($v . '_app_nav_pro.php'), 'ceka_badge('), 'telefon: lišta, Vše i nabídka oblasti');
    }

    public function testPartnerCountsUseTheCockpitItems(): void
    {
        $i = fn(string $area, string $href) => ['area' => $area, 'href' => $href];
        $n = partner_menu_counts(['id' => 7], [$i('hlaseni', '/domy/a/vstoupit?zavada=1'), $i('hlaseni', '/hlaseni'), $i('terminy', '/domy/a/vstoupit'), $i('fakturace', '/fakturace#platba'), $i('domy', '/zadosti')]);
        $this->assertSame(['/hlaseni' => 2, '/kalendar' => 1, '/fakturace' => 1, '/zadosti' => 1, '/prehled' => 5], $n);
        $this->assertSame($n, partner_menu_counts(['id' => 7]), 'podruhé z relace');
    }
}
