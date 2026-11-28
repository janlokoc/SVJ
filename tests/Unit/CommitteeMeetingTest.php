<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Schůze výboru (app/ext/vybor_lib.php): účast členů výboru, usnášeníschopnost, hlasování o usneseních většinou přítomných,
 * pozvánka e-mailem, zveřejnění zápisu, návrhy do programu z úkolů, zápis k tisku a kontrolní komise jen pro čtení.
 */
final class CommitteeMeetingTest extends TestCase
{
    private array $positions = [];
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        cm_ready();
        task_ready();
        // Výbor sestavíme jen z vlastních smyšlených osob; dosavadní funkce v ukázkovém domě se po testu vrátí.
        $this->positions = array_column(all("SELECT id, position FROM users WHERE position <> ''"), 'position', 'id');
        q("UPDATE users SET position = ''");
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        foreach ($this->userIds as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        foreach ($this->positions as $id => $p) {
            q('UPDATE users SET position = ? WHERE id = ?', [$p, $id]);
        }
        unset($GLOBALS['AUDIT_READONLY']);
        parent::tearDown();
    }

    private function clean(): void
    {
        foreach (['cm_meetings', 'cm_items', 'cm_attendance', 'cm_votes', 'task_meta', 'task_items', 'task_notes', 'task_files'] as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM tasks WHERE title LIKE 'TEST %'");
        q("DELETE FROM documents WHERE title LIKE 'Zápis ze schůze výboru%'");
    }

    private function person(string $name, string $position, string $role = 'resident', string $email = ''): int
    {
        q("INSERT INTO users (email, name, password_hash, role, kind, position) VALUES (?, ?, 'x', ?, 'owner', ?)",
            [$email !== '' ? $email : 'vybor-' . bin2hex(random_bytes(4)) . '@example.cz', $name, $role, $position]);
        return $this->userIds[] = (int) db()->lastInsertId();
    }

    /** Výbor o třech členech, schůze s nimi v účasti. */
    private function meeting(): array
    {
        $this->person('Alena Předsedová', 'predseda');
        $this->person('Bohumil Místní', 'mistopredseda');
        $this->person('Cyril Členský', 'clen_vyboru');
        $id = cm_create(['title' => 'Schůze výboru', 'meet_date' => '2026-12-10', 'meet_time' => '18:00', 'place' => 'Společenská místnost', 'online_url' => 'https://meet.example.cz/vybor']);
        $att = [];
        foreach (cm_attendance($id)['members'] as $a) {
            $att[$a['name']] = (int) $a['id'];
        }
        return [$id, $att];
    }

    private function decodedMails(): array
    {
        return array_map(fn($m) => ['to' => $m['to'], 'subject' => mb_decode_mimeheader($m['subject']), 'body' => str_replace("\r\n", "\n", quoted_printable_decode($m['body']))], $this->mails());
    }

    public function testMembersAreSnapshottedIntoAttendance(): void
    {
        $this->person('Kontrolorka Komisní', 'clen_kk');
        [$id, $att] = $this->meeting();
        $a = cm_attendance($id);
        $this->assertSame(3, $a['total'], 'jen členové výboru, ne kontrolní komise');
        $this->assertSame('Alena Předsedová', $a['members'][0]['name'], 'předseda první');
        $this->assertSame('Předseda výboru', $a['members'][0]['label']);
        $this->assertSame(0, $a['present']);
        $this->assertFalse($a['quorate']);
        // Nově zvolený člen se do připravované schůze doplní, nikdo se nezdvojí.
        $this->person('Dana Nová', 'clen_vyboru');
        cm_sync_members($id);
        cm_sync_members($id);
        $this->assertSame(4, cm_attendance($id)['total']);
    }

    public function testQuorumAndMajorityOfPresentMembers(): void
    {
        [$id, $att] = $this->meeting();
        $item = cm_item_add($id, 'Oprava střechy', 'Tři nabídky', 'Výbor schvaluje nabídku firmy Střechy s.r.o.');
        cm_set_status($id, $att['Alena Předsedová'], 'present');
        $this->assertFalse(cm_attendance($id)['quorate'], '1 ze 3 nestačí');
        cm_set_status($id, $att['Bohumil Místní'], 'present');
        cm_set_status($id, $att['Cyril Členský'], 'excused');
        $this->assertTrue(cm_attendance($id)['quorate'], '2 ze 3 je většina');

        $this->assertFalse(cm_vote($item, $att['Cyril Členský'], 'yes'), 'omluvený nehlasuje');
        $this->assertTrue(cm_vote($item, $att['Alena Předsedová'], 'yes'));
        $r = cm_result($item);
        $this->assertFalse($r['passed'], '1 hlas pro ze 2 přítomných není většina');
        $this->assertSame('nepřijato', $r['verdict']);
        cm_vote($item, $att['Bohumil Místní'], 'yes');
        $r = cm_result($item);
        $this->assertTrue($r['passed']);
        $this->assertSame(['yes' => 2, 'no' => 0, 'abstain' => 0], $r['count']);
        cm_vote($item, $att['Bohumil Místní'], 'abstain');
        $r = cm_result($item);
        $this->assertFalse($r['passed'], 'zdržení se je jako hlas proti většině');
        $this->assertSame(['Bohumil Místní'], $r['names']['abstain']);
        // Prázdná volba hlas smaže.
        cm_vote($item, $att['Bohumil Místní'], '');
        $this->assertSame(1, cm_result($item)['voted']);
        // Když člen odejde (už není přítomen), jeho hlas se smaže.
        cm_vote($item, $att['Bohumil Místní'], 'yes');
        cm_set_status($id, $att['Bohumil Místní'], 'absent');
        $r = cm_result($item);
        $this->assertSame(1, $r['count']['yes']);
        $this->assertFalse($r['quorate']);
        $this->assertStringContainsString('není usnášeníschopný', $r['verdict']);
        $this->assertFalse(cm_set_status($id, $att['Alena Předsedová'], 'nesmysl'));
    }

    public function testGuestsDoNotVote(): void
    {
        [$id, $att] = $this->meeting();
        $g = cm_add_guest($id, 'Petr Host', 'správce domu');
        $this->assertGreaterThan(0, $g);
        $this->assertSame(0, cm_add_guest($id, '   '));
        $item = cm_item_add($id, 'Různé', '', 'Výbor bere na vědomí.');
        $this->assertFalse(cm_vote($item, $g, 'yes'));
        $a = cm_attendance($id);
        $this->assertCount(1, $a['guests']);
        $this->assertSame(3, $a['total'], 'host se do počtu členů nepočítá');
    }

    public function testValidation(): void
    {
        [, $errors] = cm_validate(['meet_date' => '2026-13-40']);
        $this->assertContains('Zadejte datum schůze.', $errors);
        [, $errors] = cm_validate(['meet_date' => '2026-12-01', 'meet_time' => '25:00', 'online_url' => 'javascript:alert(1)']);
        $this->assertCount(2, $errors);
        [$d, $errors] = cm_validate(['meet_date' => '2026-12-01', 'online_url' => 'https://teams.example.cz/x']);
        $this->assertSame([], $errors);
        $this->assertSame('Schůze výboru', $d['title'], 'výchozí název');
    }

    public function testInvitationGoesToAdminsAndPeopleWithPosition(): void
    {
        $this->person('Kontrolorka Komisní', 'clen_kk', 'kontrola', 'kk-test@example.cz');
        $this->person('Obyčejný Soused', '', 'resident', 'soused-test@example.cz');
        [$id] = $this->meeting();
        cm_item_add($id, 'Rozpočet na příští rok');
        cm_item_add($id, 'Úklid sklepů');
        $expected = count(cm_invitees());
        $this->assertSame($expected, cm_invite($id));
        $mails = $this->decodedMails();
        $to = array_column($mails, 'to');
        $this->assertContains('kk-test@example.cz', $to, 'člen kontrolní komise s funkcí');
        $this->assertNotContains('soused-test@example.cz', $to, 'obyvatel bez funkce ne');
        foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $admin) {
            $this->assertContains($admin['email'], $to, 'správce webu');
        }
        $this->assertStringContainsString('Pozvánka na schůzi výboru 10. 12. 2026', $mails[0]['subject']);
        $body = $mails[0]['body'];
        $this->assertStringContainsString('čtvrtek 10. prosince 2026 v 18:00', $body);
        $this->assertStringContainsString('Kde: Společenská místnost', $body);
        $this->assertStringContainsString('https://meet.example.cz/vybor', $body);
        $this->assertStringContainsString("1. Rozpočet na příští rok\n2. Úklid sklepů", $body);
        $this->assertNotSame('', cm_get($id)['invited_at']);
    }

    public function testProposalsFromTasksAreOfferedAndScheduledOnce(): void
    {
        [$id] = $this->meeting();
        $t = task_save(['title' => 'TEST Výměna zámků', 'note' => 'Poptat zámečníka', 'due_date' => '', 'source' => '', 'assignee_id' => 0, 'remind_days' => 3, 'done' => 0]);
        $this->assertSame([], task_proposals());
        task_propose($t, true);
        $this->assertSame([$t], array_map('intval', array_column(task_proposals(), 'id')));
        $item = cm_item_add($id, 'TEST Výměna zámků', '', '', $t);
        $this->assertSame([], task_proposals(), 'zařazený návrh se už nenabízí');
        $this->assertSame($item, (int) task_meta($t)['cm_scheduled']);
        // Bod smazaný z programu: návrh se nabídne znovu.
        task_unschedule($item);
        $this->assertCount(1, task_proposals());
        cm_item_add($id, 'TEST Výměna zámků', '', '', $t);
        cm_delete($id);
        $this->assertCount(1, task_proposals(), 'po smazání schůze se návrh vrací');
        $this->assertNull(cm_get($id));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM cm_attendance WHERE meeting_id = ?', [$id]));
    }

    public function testPublishCreatesDocumentForResidents(): void
    {
        [$id] = $this->meeting();
        $doc = cm_publish($id, ['0123456789abcdef0123456789abcdef.pdf', 'zapis.pdf', 1234]);
        $d = one('SELECT * FROM documents WHERE id = ?', [$doc]);
        $this->assertSame('Zápis ze schůze výboru 10. 12. 2026', $d['title']);
        $this->assertSame('zapisy', $d['category']);
        $this->assertSame('residents', $d['visibility']);
        $this->assertSame($doc, (int) cm_get($id)['doc_id']);
        $before = cm_attendance($id)['total'];
        $this->person('Eva Pozdější', 'clen_vyboru');
        cm_sync_members($id);
        $this->assertSame($before, cm_attendance($id)['total'], 'zveřejněný zápis se už nemění');
    }

    public function testNextMeeting(): void
    {
        $this->assertNull(cm_next());
        cm_create(['meet_date' => date('Y-m-d', strtotime('-3 days'))]);
        $soon = cm_create(['meet_date' => date('Y-m-d', strtotime('+5 days'))]);
        cm_create(['meet_date' => date('Y-m-d', strtotime('+40 days'))]);
        $this->assertSame($soon, (int) cm_next()['id']);
    }

    public function testPrintedMinutesContainAttendanceAndResolutions(): void
    {
        [$id, $att] = $this->meeting();
        $this->person('Petr Neaktivní', '');
        cm_add_guest($id, 'Petr Host', 'správce domu');
        cm_set_status($id, $att['Alena Předsedová'], 'present');
        cm_set_status($id, $att['Bohumil Místní'], 'present');
        cm_set_status($id, $att['Cyril Členský'], 'excused');
        $item = cm_item_add($id, 'Oprava střechy', 'Projednány tři nabídky.', 'Výbor schvaluje nabídku firmy Střechy s.r.o.');
        cm_item_add($id, 'Různé <b>');
        cm_vote($item, $att['Alena Předsedová'], 'yes');
        cm_vote($item, $att['Bohumil Místní'], 'no');
        $t = task_save(['title' => 'TEST Objednat opravu', 'note' => '', 'due_date' => '2027-01-15', 'source' => '', 'assignee_id' => 0, 'remind_days' => 3, 'done' => 0], 0, ['cm_item_id' => $item]);
        q("UPDATE tasks SET assignee = 'Alena Předsedová' WHERE id = ?", [$t]);
        $m = cm_get($id);
        $a = cm_attendance($id);
        $items = cm_items($id);
        $results = [];
        foreach ($items as $it) {
            $results[(int) $it['id']] = cm_result((int) $it['id'], $a);
        }
        $tasks = [$item => [one('SELECT t.id, t.title, t.assignee, t.due_date FROM tasks t WHERE id = ?', [$t])]];
        $att = $a;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vybor/minutes.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Zápis ze schůze výboru', $html);
        $this->assertStringContainsString('Přítomni členové výboru: Alena Předsedová (předseda výboru), Bohumil Místní (místopředseda výboru)', $html);
        $this->assertStringContainsString('Omluveni: Cyril Členský', $html);
        $this->assertStringContainsString('Hosté: Petr Host (správce domu)', $html);
        $this->assertStringContainsString('<strong>je usnášeníschopný</strong>', $html);
        $this->assertStringContainsString('pro 1, proti 1, zdržel se 0', $html);
        $this->assertStringContainsString('Proti: Bohumil Místní', $html);
        $this->assertStringContainsString('<strong>nebylo přijato</strong>', $html);
        $this->assertStringContainsString('TEST Objednat opravu – Alena Předsedová, termín 15. 1. 2027', $html);
        $this->assertStringContainsString('<strong>Usnesení k bodu 1:</strong>', $html);
        q("UPDATE tasks SET title = 'TEST Objednat opravu s.r.o.' WHERE id = ?", [$t]);
        $tasks = [$item => [one('SELECT t.id, t.title, t.assignee, t.due_date FROM tasks t WHERE id = ?', [$t])]];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/vybor/minutes.php';
        $this->assertStringNotContainsString('s.r.o..', (string) ob_get_clean(), 'tečka za úkolem se nezdvojí');
        $this->assertStringContainsString('Různé &lt;b&gt;', $html, 'text se escapuje');
        $this->assertStringContainsString('data-print', $html);
        $this->assertStringNotContainsString('Petr Neaktivní', $html);
    }

    public function testAuditCommitteeSeesDetailReadOnly(): void
    {
        [$id, $att] = $this->meeting();
        cm_item_add($id, 'Oprava střechy', '', 'Výbor schvaluje opravu.');
        cm_set_status($id, $att['Alena Předsedová'], 'present');
        $render = function (bool $ro) use ($id): string {
            $m = cm_get($id);
            $att = cm_attendance($id);
            $items = cm_items($id);
            $results = [];
            foreach ($items as $it) {
                $results[(int) $it['id']] = cm_result((int) $it['id'], $att);
            }
            $tasks = [];
            $proposals = [];
            $invitees = cm_invitees();
            $doc = null;
            $users = [];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/vybor/detail.php';
            return (string) ob_get_clean();
        };
        $admin = $render(false);
        $this->assertStringContainsString('name="do" value="vote"', $admin);
        $this->assertStringContainsString('name="do" value="invite"', $admin);
        $this->assertStringContainsString('/admin/ukoly/novy?bod=', $admin);
        $this->assertSame(substr_count($admin, '<form method="post"'), substr_count($admin, 'name="_csrf"'), 'každý formulář má token');
        $ro = $render(true);
        $this->assertStringNotContainsString('<form method="post"', $ro, 'kontrolní komise nemá žádný formulář');
        $this->assertStringContainsString('jen pro čtení', $ro);
        $this->assertStringContainsString('Oprava střechy', $ro);
        $this->assertStringContainsString('Zápis k tisku', $ro);
    }

    public function testRoutesRequireAdminAndFeatureIsInStandard(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_vybor.php');
        $this->assertSame(substr_count($src, '$route('), substr_count($src, 'require_admin();'), 'každá adresa ověřuje správce (kontrolní komise jen GET)');
        $this->assertSame('standard', PLAN_FEATURES['schuze-vyboru'][0]);
        $this->assertSame('schuze-vyboru', plan_feature_for('/admin/schuze-vyboru/5/zapis'));
        $this->assertSame(['Schůze výboru', 'Provoz domu'], $GLOBALS['EXT_ADMIN_NAV']['/admin/schuze-vyboru']);
        foreach (glob(dirname(__DIR__, 2) . '/app/views/ext/vybor/*.php') as $f) {
            $s = (string) file_get_contents($f);
            $this->assertSame(substr_count($s, '<form method="post"'), substr_count($s, 'csrf_field()'), basename($f));
        }
    }

    public function testReadOnlyAuditDoesNotCreateTablesThroughQ(): void
    {
        // Tabulky zakládá *_ready() přímo přes PDO – i při prvním otevření kontrolní komisí (q() zápisy blokuje).
        $GLOBALS['AUDIT_READONLY'] = true;
        $pdo = new \PDO('sqlite::memory:');
        cm_ready($pdo);
        $this->assertSame('cm_meetings', $pdo->query("SELECT name FROM sqlite_master WHERE name = 'cm_meetings'")->fetchColumn());
        cm_ready($pdo);   // podruhé nic
        unset($GLOBALS['AUDIT_READONLY']);
    }
}
