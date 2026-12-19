<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #50 (první krok): případ vymáhání dluhu u jednotky – kroky, výzva před podáním návrhu (§ 142a o. s. ř.)
 * a hlídání promlčení nejstarší neuhrazené platby (§ 629 odst. 1 a § 623 občanského zákoníku).
 */
final class VymahaniTest extends TestCase
{
    private int $unit = 0;

    protected function setUp(): void
    {
        parent::setUp();
        ledger_ready();
        vym_ready();
        $this->unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        q('DELETE FROM debt_events');
        q("DELETE FROM ledger_docs WHERE source = 'test-vym'");
        foreach ([['2024-01-15', 1500, 0], ['2024-02-15', 1500, 0], ['2023-12-15', 1500, 1500]] as $i => [$due, $amount, $paid]) {
            q("INSERT INTO ledger_docs (unit_id, vs, kind, source, ext_id, number, doc_date, due_date, text, amount, paid, items, imported_at) VALUES (?, '', 'receivable', 'test-vym', ?, '', ?, ?, 'Zálohy', ?, ?, '[]', ?)",
                [$this->unit, 'v' . $i, $due, $due, $amount, $paid, date('Y-m-d H:i:s')]);
        }
    }

    protected function tearDown(): void
    {
        q('DELETE FROM debt_events');
        q("DELETE FROM ledger_docs WHERE source = 'test-vym'");
        parent::tearDown();
    }

    public function testOldestUnpaidAndPrescription(): void
    {
        $this->assertSame('2024-01-15', vym_oldest_due($this->unit), 'zaplacená starší platba se nepočítá');
        $this->assertSame('2027-01-15', vym_prescription_date('2024-01-15'), 'tři roky od splatnosti');
        $this->assertSame('', vym_prescription_date(''));
    }

    public function testEventsValidateAndStopPrescription(): void
    {
        $this->assertSame('Vyberte, co se stalo.', vym_add_event($this->unit, 'hack', '2026-12-01', ''));
        $this->assertSame('Zadejte datum.', vym_add_event($this->unit, 'vyzva', '1. 12. 2026', ''));
        $this->assertSame('Napište poznámku.', vym_add_event($this->unit, 'poznamka', '2026-12-01', ' '));
        $this->assertSame('Jednotka neexistuje.', vym_add_event(999999, 'vyzva', '2026-12-01', ''));

        $c = vym_case($this->unit, '2026-12-18');
        $this->assertFalse($c['stopped']);
        $this->assertSame('2027-01-15', $c['prescribes']);

        $this->assertIsInt(vym_add_event($this->unit, 'vyzva', '2026-12-15', 'doporučeně'));
        $c = vym_case($this->unit, '2026-12-18');
        $this->assertStringContainsString('nejdřív za 7 dnů', $c['next'], '§ 142a: návrh až po 7 dnech');
        $this->assertStringContainsString('platebního rozkazu', vym_case($this->unit, '2026-12-23')['next']);

        $this->assertIsInt(vym_add_event($this->unit, 'podani', '2026-12-20', ''));
        $c = vym_case($this->unit, '2026-12-21');
        $this->assertTrue($c['stopped'], 'po podání návrhu promlčecí lhůta neběží (§ 648)');
        $this->assertSame('', $c['next']);
        $this->assertCount(2, $c['events']);
        vym_delete_event($this->unit, (int) $c['events'][0]['id']);
        $this->assertCount(1, vym_events($this->unit));
    }

    public function testPrescriptionWatchInWhatIsNeeded(): void
    {
        $this->enablePayments();
        $key = 'vym:' . $this->unit . ':2024-01-15';
        $this->assertNotContains($key, array_column(ap_src_vymahani('2026-06-01'), 'key'), 'víc než půl roku předem ne');
        $items = array_column(ap_src_vymahani('2026-12-18'), null, 'key');
        $this->assertArrayHasKey($key, $items);
        $this->assertSame('soon', $items[$key]['level']);
        $this->assertStringContainsString('15. 1. 2027', $items[$key]['why']);
        $this->assertSame('/admin/platby/vymahani/' . $this->unit, $items[$key]['href']);
        $this->assertSame('late', array_column(ap_src_vymahani('2027-02-01'), null, 'key')[$key]['level']);
        vym_add_event($this->unit, 'podani', '2026-12-20', '');
        $this->assertNotContains($key, array_column(ap_src_vymahani('2026-12-21'), 'key'), 'podaný návrh promlčení zastaví');
        $this->assertContains('ap_src_vymahani', $this->sources());
    }

    public function testNoticeTextAndViews(): void
    {
        q("INSERT INTO unit_accounts (unit_id, prescribed, balance, vs) VALUES (?, 1500, -3000, '1201') ON CONFLICT(unit_id) DO UPDATE SET balance = -3000, vs = '1201'", [$this->unit]);
        $c = vym_case($this->unit, '2026-12-18');
        $t = vym_notice_text($c, 3);
        $this->assertStringContainsString('do 7 dnů od doručení', $t, 'lhůta ve výzvě nejméně 7 dnů');
        $this->assertStringContainsString('variabilní symbol 1201', $t);
        $this->assertStringContainsString('15. 1. 2024', $t);

        $this->loginAs('admin');
        $today = '2026-12-18';
        $error = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vymahani/case.php';
        $html = (string) ob_get_clean();
        foreach (['§ 629 odst. 1', '§ 623', '§ 648', '§ 142a', 'Nejde o právní radu', '15. 1. 2027'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('již upozornili', $t, 'bez upomínky výzva netvrdí, že upozornění odešlo');
        $text = '<b>Výzva</b>' . "\r\n\r\nOdstavec";   // z formuláře přicházejí konce řádků CRLF
        $addressee = '<script>x</script>';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vymahani/notice_print.php';
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringContainsString('&lt;b&gt;Výzva', $html);
        $this->assertStringContainsString('<p>Odstavec</p>', $html, 'odstavce oddělené CRLF se rozdělí');
        $this->assertSame('platby', plan_feature_for('/admin/platby/vymahani/' . $this->unit), 'vymáhání je součást Plateb na jednotku');
    }

    /** Krok 2: balíček podkladů pro návrh na platební rozkaz (usnesení, pohledávky, platby, upomínky, kroky). */
    public function testPackageForPaymentOrder(): void
    {
        sentlog_ready();
        $unit = one('SELECT * FROM units WHERE id = ?', [$this->unit]);
        q("INSERT INTO ledger_docs (unit_id, vs, kind, source, ext_id, number, doc_date, due_date, text, amount, paid, items, imported_at) VALUES (?, '', 'payment', 'test-vym', 'p1', '', '2024-01-20', '', 'Platba', 800, 0, '[]', ?)", [$this->unit, date('Y-m-d H:i:s')]);
        q("INSERT INTO events (title, event_date) VALUES ('Shromáždění vlastníků 2023', '2023-05-10')");
        $eventId = (int) db()->lastInsertId();
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Shromáždění schvaluje výši záloh na správu domu a fond oprav', 'simple', 1, 'closed', '{\"passed\":true}', '2023-05-10 19:00:00')", [$eventId]);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Shromáždění schvaluje výši záloh – neprošlo', 'simple', 2, 'closed', '{\"passed\":false}', '2023-05-10 19:05:00')", [$eventId]);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Volba výboru', 'simple', 3, 'closed', '{\"passed\":true}', '2023-05-10 19:10:00')", [$eventId]);
        q("INSERT INTO mail_log (at, to_addr, subject, ok) VALUES ('2026-11-02 08:00:00', 'dluznik@example.cz', ?, 1)", ['Nedoplatek – ' . unit_name($unit) . ' – Test']);
        q("INSERT INTO mail_log (at, to_addr, subject, ok) VALUES ('2026-11-03 08:00:00', 'jiny@example.cz', 'Nedoplatek – 99/99 – Test', 1)");
        vym_add_event($this->unit, 'vyzva', '2026-12-01', 'doporučeně');
        try {
            $p = vym_package($this->unit, '2026-12-18');
            $this->assertSame(['Shromáždění schvaluje výši záloh na správu domu a fond oprav'], array_column($p['resolutions'], 'title'), 'jen přijatá usnesení o zálohách');
            $this->assertSame('2023-05-10', $p['resolutions'][0]['date']);
            $this->assertSame(['2024-01-15', '2024-02-15'], array_column($p['receivables'], 'due_date'), 'jen neuhrazené, od nejstarší');
            $this->assertEquals(3000.0, $p['principal'], 'jistina = součet neuhrazených částek po splatnosti');
            $this->assertCount(1, $p['payments']);
            $this->assertSame(['2026-11-02 08:00:00'], array_column($p['reminders'], 'at'), 'jen upomínky této jednotky');
            $this->assertSame(['vyzva'], array_column($p['events'], 'kind'));

            $this->loginAs('admin');
            $c = vym_case($this->unit, '2026-12-18');
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/vymahani/package.php';
            $html = (string) ob_get_clean();
            foreach (['Podklady pro návrh na vydání platebního rozkazu', account_money(3000), '15. 1. 2024', 'fond oprav', '2. 11. 2026', '1. 12. 2026', 'Úroky z prodlení', 'Nejde o právní radu'] as $needle) {
                $this->assertStringContainsString($needle, $html);
            }
            $this->assertStringNotContainsString('jiny@example.cz', $html);
        } finally {
            q("DELETE FROM meeting_motions WHERE event_id = ?", [$eventId]);
            q('DELETE FROM events WHERE id = ?', [$eventId]);
            q("DELETE FROM mail_log WHERE subject LIKE 'Nedoplatek – %Test'");
        }
    }

    private function enablePayments(): void
    {
        if (!ap_has('platby') || !feature_on('platby')) {
            $this->markTestSkipped('Platby na jednotku nejsou v ukázkovém domě dostupné.');
        }
    }

    private function sources(): array
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/autopilot_lib.php');
        preg_match('/\$sources = \[(.*?)\];/s', $src, $m);
        preg_match_all("/'(ap_src_[a-z_]+)'/", $m[1] ?? '', $mm);
        return $mm[1];
    }
}
