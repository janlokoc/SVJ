<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nálezy z revizí (app/ext/revize_lib.php): kontrola formuláře, uložení a odstranění nálezu, protokol jako dokument
 * kategorie „Revize a technická dokumentace“ jen pro přihlášené, připomínky správcům před termínem a po něm (každá jednou),
 * počty do přehledu administrace.
 */
final class RevizeNalezyTest extends TestCase
{
    private int $mid = 0;
    private int $sid = 0;

    protected function setUp(): void
    {
        parent::setUp();
        revf_ready();
        q('DELETE FROM revf_findings');
        q('DELETE FROM revf_protocols');
        q("INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date) VALUES ('Revize výtahu', 'Výtahy Test s.r.o.', '2026-10-01', 12, '2027-10-01')");
        $this->mid = (int) db()->lastInsertId();
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Elektro Pokus s.r.o.', 'elektro', '+420 600 000 001', 'pokus@example.cz', '')");
        $this->sid = (int) db()->lastInsertId();
    }

    protected function tearDown(): void
    {
        q('DELETE FROM revf_findings');
        foreach (all('SELECT * FROM revf_protocols') as $p) {
            delete_document((int) $p['document_id']);
        }
        q('DELETE FROM revf_protocols');
        q('DELETE FROM maintenance WHERE id = ?', [$this->mid]);
        q('DELETE FROM suppliers WHERE id = ?', [$this->sid]);
        q("DELETE FROM settings WHERE `key` = 'revf_days'");
        setting('__reset');
    }

    private function finding(array $over = []): int
    {
        [$d, $errors] = revf_input($over + ['description' => 'Chybí kryt rozvaděče ve strojovně', 'severity' => 'zavazna', 'due_date' => '2026-12-15', 'supplier_id' => (string) $this->sid]);
        $this->assertSame([], $errors);
        return revf_save($this->mid, $d);
    }

    public function testInputValidation(): void
    {
        [, $errors] = revf_input(['description' => '', 'severity' => 'x', 'due_date' => '2026-02-30', 'supplier_id' => '999999']);
        $this->assertCount(4, $errors);
        [$d, $errors] = revf_input(['description' => 'Uvolněná svorka', 'severity' => 'drobna', 'status' => 'done', 'done_date' => date('Y-m-d', strtotime('+3 days'))]);
        $this->assertNotEmpty($errors, 'odstranění v budoucnu se odmítne');
        [$d, $errors] = revf_input(['description' => 'Uvolněná svorka', 'severity' => 'drobna', 'status' => 'done']);
        $this->assertSame([], $errors);
        $this->assertSame(date('Y-m-d'), $d['done_date'], 'odstraněný bez data = dnes');
        [$d] = revf_input(['description' => 'x', 'severity' => 'drobna', 'status' => 'open', 'done_date' => '2026-01-01']);
        $this->assertSame('', $d['done_date'], 'otevřený nález nemá datum odstranění');
    }

    public function testSaveCloseAndCounts(): void
    {
        $today = date('Y-m-d');
        $late = $this->finding(['due_date' => date('Y-m-d', strtotime('-2 days'))]);
        $this->finding(['due_date' => '']);
        $this->assertSame(['open' => 2, 'overdue' => 1], revf_counts($today));
        $rows = revf_findings('open');
        $this->assertSame('Elektro Pokus s.r.o.', $rows[0]['supplier']);
        $this->assertSame('Revize výtahu', $rows[0]['revize']);
        $this->assertSame('overdue', revf_state($rows[0], $today));
        $this->assertStringContainsString('po termínu odstranění: <strong>1</strong>', revf_dashboard_html());
        $this->assertFalse(revf_close($late, date('Y-m-d', strtotime('+1 day'))), 'datum v budoucnu ne');
        $this->assertTrue(revf_close($late));
        $this->assertFalse(revf_close($late), 'už odstraněný');
        $this->assertSame(['open' => 1, 'overdue' => 0], revf_counts($today));
        $this->assertCount(2, revf_findings('all', $this->mid));
        $this->assertSame([$this->mid => 1], array_intersect_key(revf_open_by_revision(), [$this->mid => 1]));
    }

    public function testRemindersBeforeAndAfterDueOncePerPhase(): void
    {
        $today = '2026-12-10';
        $soon = $this->finding(['due_date' => '2026-12-15', 'description' => 'Doplnit značení hlavního vypínače']);
        $this->finding(['due_date' => '2026-12-31', 'description' => 'Daleký termín']);
        $mine = fn() => array_values(array_filter($this->mails(), fn($m) => str_contains(quoted_printable_decode($m['body']), 'značení hlavního vypínače')));
        $this->assertSame(1, revf_daily($today));
        $first = $mine();
        $this->assertNotEmpty($first);
        $admins = (int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1");
        $this->assertCount($admins, $first, 'každému správci jeden e-mail');
        $this->assertStringNotContainsString('Daleký termín', quoted_printable_decode($first[0]['body']), 'termín za 21 dní ještě ne');
        $this->assertSame(0, revf_daily('2026-12-12'), 'před termínem jen jednou');
        $this->assertSame(1, revf_daily('2026-12-16'), 'den po termínu znovu');
        $all = $this->mails();
        $this->assertStringContainsString('po termínu odstranění', quoted_printable_decode((string) end($all)['body']));
        $this->assertSame(0, revf_daily('2026-12-17'));
        // Nový termín = nové připomínky.
        [$d] = revf_input(['description' => 'Doplnit značení hlavního vypínače', 'severity' => 'zavazna', 'due_date' => '2026-12-20', 'supplier_id' => (string) $this->sid]);
        revf_save($this->mid, $d, $soon);
        $this->assertSame(1, revf_daily('2026-12-17'));
        $this->assertTrue(revf_close($soon, date('Y-m-d')));
        $this->assertSame(0, revf_daily('2026-12-21'), 'odstraněný se nepřipomíná');
    }

    public function testProtocolIsTechnicalDocumentForLoggedInOnly(): void
    {
        $tmp = UPLOAD_DIR . '/' . bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($tmp, "%PDF-1.4\n% test\n");
        $m = one('SELECT * FROM maintenance WHERE id = ?', [$this->mid]);
        $pid = revf_protocol_add($m, [basename($tmp), 'zprava-vytah.pdf', 17], '2026-10-01');
        $doc = one('SELECT d.* FROM documents d JOIN revf_protocols p ON p.document_id = d.id WHERE p.id = ?', [$pid]);
        $this->assertSame('technicke', $doc['category']);
        $this->assertSame('residents', $doc['visibility'], 'protokol nevidí veřejnost');
        $this->assertStringContainsString('Revize výtahu', $doc['title']);
        $this->assertCount(1, revf_protocols($this->mid));
        $fid = $this->finding(['protocol_id' => (string) $pid]);
        $this->assertSame($pid, (int) val('SELECT protocol_id FROM revf_findings WHERE id = ?', [$fid]));
        $this->assertFalse(revf_protocol_delete($this->mid + 1000, $pid), 'protokol jiné revize ne');
        $this->assertTrue(revf_protocol_delete($this->mid, $pid));
        $this->assertNull(one('SELECT id FROM documents WHERE id = ?', [(int) $doc['id']]));
        $this->assertFileDoesNotExist($tmp);
        $this->assertSame(0, (int) val('SELECT protocol_id FROM revf_findings WHERE id = ?', [$fid]), 'nález zůstane');
    }

    public function testProtocolOfOtherRevisionIsNotLinked(): void
    {
        revf_ready();
        q('INSERT INTO revf_protocols (maintenance_id, document_id, done_date, created_at) VALUES (?, 0, ?, ?)', [$this->mid + 1000, '2026-01-01', date('Y-m-d H:i:s')]);
        $foreign = (int) db()->lastInsertId();
        $fid = $this->finding(['protocol_id' => (string) $foreign]);
        $this->assertSame(0, (int) val('SELECT protocol_id FROM revf_findings WHERE id = ?', [$fid]));
    }

    public function testRoutesAndViewsWired(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertSame('revize', plan_feature_for('/admin/revize/nalezy'), 'nálezy patří k placené funkci Revize');
        $this->assertSame('revize', plan_feature_for('/admin/revize/3/nalezy'));
        $list = (string) file_get_contents($root . '/app/views/admin/crud_list.php');
        $this->assertStringContainsString("/nalezy') ?>\">Protokoly a nálezy", $list);
        $dash = (string) file_get_contents($root . '/app/views/admin/dashboard.php');
        $this->assertStringContainsString("EXT_DASHBOARD", $dash);
        $this->assertContains('revf_daily', $GLOBALS['EXT_DAILY']);
        $r = (string) file_get_contents($root . '/app/ext/routes_revize.php');
        $this->assertSame(substr_count($r, '$route('), substr_count($r, 'require_admin()') + 1, 'každá adresa jen pro správce (jedna sdílená obsluha pro GET i POST)');
    }
}
