<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #51, krok 2: hlášení porušení domovního řádu u jednotky a písemná výstraha podle § 1184 občanského zákoníku
 * (důvod, upozornění na možnost návrhu na nařízení prodeje jednotky, lhůta nejméně 30 dnů; záznam doručení).
 */
final class VystrahaTest extends TestCase
{
    private int $unit = 0;

    protected function setUp(): void
    {
        parent::setUp();
        zadost_ready();
        warn_ready();
        $this->unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        q('DELETE FROM unit_warnings');
        q('DELETE FROM breach_links');
        q("DELETE FROM zadosti WHERE type = 'domovni-rad'");
    }

    protected function tearDown(): void
    {
        q('DELETE FROM unit_warnings');
        q('DELETE FROM breach_links');
        q("DELETE FROM zadosti WHERE type = 'domovni-rad'");
        parent::tearDown();
    }

    private function report(string $subject, string $at): int
    {
        q("INSERT INTO zadosti (unit_id, user_id, type, data, status, created_at) VALUES (0, 0, 'domovni-rad', ?, 'new', ?)",
            [json_encode(['subject' => $subject, 'where' => 'vchod A', 'text' => ''], JSON_UNESCAPED_UNICODE), $at]);
        return (int) db()->lastInsertId();
    }

    public function testLinkReportsToUnit(): void
    {
        $a = $this->report('Hluk po 22. hodině', '2026-11-02 08:00:00');
        $b = $this->report('Hosté kouří na chodbě', '2026-12-01 08:00:00');
        $this->assertSame('Hlášení neexistuje nebo není o porušení domovního řádu.', breach_link(999999, $this->unit, 'Jana'));
        $this->assertSame('Jednotka neexistuje.', breach_link($a, 999999, 'Jana'));
        $this->assertNull(breach_link($a, $this->unit, 'Jana'));
        $this->assertNull(breach_link($b, $this->unit, 'Jana'));
        $this->assertSame([$b, $a], array_map('intval', array_column(breach_reports($this->unit), 'id')), 'nejnovější první');
        $this->assertSame('Hluk po 22. hodině', breach_reports($this->unit)[1]['subject']);
        $this->assertSame($this->unit, breach_unit_of($a));
        $this->assertNull(breach_link($a, 0, 'Jana'), 'přiřazení jde zrušit');
        $this->assertSame(0, breach_unit_of($a));
        $this->assertCount(1, breach_reports($this->unit));
    }

    public function testWarningRules(): void
    {
        $this->assertSame('Napište, v čem vlastník porušuje povinnosti.', warn_create($this->unit, ' ', 30, 'Jana'));
        $this->assertSame('Lhůta k nápravě musí být nejméně 30 dnů (§ 1184 odst. 2).', warn_create($this->unit, 'Hluk', 20, 'Jana'));
        $id = warn_create($this->unit, 'Opakovaný noční hluk hostů krátkodobého pronájmu.', 30, 'Jana');
        $this->assertIsInt($id);
        $w = warn_get($id);
        $this->assertSame('', $w['delivered_on']);
        $this->assertSame('', warn_deadline($w));
        $this->assertSame('Zadejte datum doručení.', warn_delivered($id, 'včera'));
        q('UPDATE unit_warnings SET created_at = ? WHERE id = ?', ['2027-01-02 10:00:00', $id]);
        $this->assertSame('Výstraha nemohla být doručena dřív, než byla vystavena.', warn_delivered($id, '2027-01-01'));
        $this->assertNull(warn_delivered($id, '2027-01-04'));
        $this->assertSame('2027-02-03', warn_deadline(warn_get($id)), '30 dnů od doručení');

        $text = warn_text(warn_get($id));
        $this->assertStringContainsString('Opakovaný noční hluk', $text);
        $this->assertStringContainsString('30 dnů', $text);
        $this->assertStringContainsString('návrh na nařízení prodeje jednotky', $text);
        $this->assertStringContainsString('§ 1184', $text);
    }

    public function testDeadlineInWhatIsNeeded(): void
    {
        $id = warn_create($this->unit, 'Hluk', 30, 'Jana');
        q('UPDATE unit_warnings SET created_at = ? WHERE id = ?', ['2027-01-02 10:00:00', $id]);
        $this->assertSame([], ap_src_vystraha('2027-02-10'), 'nedoručená výstraha nemá lhůtu');
        warn_delivered($id, '2027-01-04');
        $this->assertSame([], ap_src_vystraha('2027-01-20'), 'před koncem lhůty nic');
        $items = ap_src_vystraha('2027-02-04');
        $this->assertCount(1, $items);
        $this->assertSame('/admin/jednotky/' . $this->unit . '#dodrzovani', $items[0]['href']);
        $this->assertStringContainsString('3. 2. 2027', $items[0]['why']);
        $this->assertStringContainsString('většina všech vlastníků', $items[0]['why']);
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/autopilot_lib.php');
        $this->assertStringContainsString("'ap_src_vystraha'", $src);
    }

    public function testUnitPanelPrintAndGdpr(): void
    {
        $this->loginAs('admin');
        $a = $this->report('<b>Hluk</b>', '2026-11-02 08:00:00');
        breach_link($a, $this->unit, 'Jana');
        $id = warn_create($this->unit, 'Hluk <script>', 30, 'Jana');
        $html = warn_unit_panel($this->unit);
        $this->assertStringContainsString('id="dodrzovani"', $html);
        $this->assertStringContainsString('&lt;b&gt;Hluk', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('/admin/jednotky/' . $this->unit . '/vystraha', $html);
        $this->assertStringContainsString('name="delivered_on"', $html, 'u nedoručené výstrahy jde zapsat doručení');

        $w = warn_get($id);
        $unit = one('SELECT * FROM units WHERE id = ?', [$this->unit]);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vystraha/print.php';
        $print = (string) ob_get_clean();
        $this->assertStringContainsString('Písemná výstraha', $print);
        $this->assertStringNotContainsString('<script>', $print);

        rental_ready();
        rental_set($this->unit, 'short', '+420 601 234 567', '2027-01-01', '');
        try {
            $names = array_column(gdpr_activities(), 0);
            $this->assertContains('Pronájem bytů a dodržování pravidel domu', $names);
        } finally {
            q('DELETE FROM unit_rental');
        }
        $this->assertNull(plan_feature_for('/admin/jednotky/' . $this->unit . '/vystraha'), 'zákonný postup – ve všech edicích');
    }
}
