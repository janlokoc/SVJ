<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Průvodce „Svolat shromáždění“ (app/ext/svolani_lib.php, app/ext/routes_svolani.php): lhůta pozvánky podle stanov
 * a upozornění na krátkou lhůtu, založení shromáždění jako běžného řádku events, obvyklé body programu, podklady
 * v event_documents, text pozvánky s povinným obsahem a rozeslání stejnou cestou jako Zprávy e-mailem.
 */
final class SvolaniTest extends TestCase
{
    private array $events = [];
    private array $docs = [];
    private array $posts = [];
    private static array $routes = [];

    public static function setUpBeforeClass(): void
    {
        $route = function (): void {};
        if (!function_exists('presence')) {
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';   // program_points(), MAJORITY
        }
        if (!function_exists('help_visible')) {
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $route = function (string $method, string $pattern, callable $handler): void {
            self::$routes[$method . ' ' . $pattern] = $handler;
        };
        require dirname(__DIR__, 2) . '/app/ext/routes_svolani.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        assembly_ready();
        $GLOBALS['METHOD'] = 'GET';
        q("DELETE FROM settings WHERE `key` = 'meeting_notice_days'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        foreach ($this->events as $id) {
            foreach (['meeting_meta', 'meeting_points', 'event_documents'] as $t) {
                q("DELETE FROM $t WHERE event_id = ?", [$id]);
            }
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        foreach ($this->docs as $id) {
            q('DELETE FROM documents WHERE id = ?', [$id]);
        }
        foreach ($this->posts as $id) {
            q('DELETE FROM post_documents WHERE post_id = ?', [$id]);
            q('DELETE FROM posts WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` = 'meeting_notice_days'");
        setting('__reset');
        $this->events = $this->docs = $this->posts = [];
        $_POST = $_GET = [];
        parent::tearDown();
    }

    private function when(array $in, int $days = 30): array
    {
        $in += ['title' => 'Shromáždění průvodce ' . uniqid(), 'event_date' => date('Y-m-d', strtotime("+$days days")), 'event_time' => '18:00', 'place' => 'Kočárkárna', 'note' => '', 'rsvp' => '1', 'notice_days' => '15'];
        $r = svolani_save_when($in, ['id' => 0, 'program' => (string) ($in['program'] ?? '')] + svolani_new(), 1);
        if ($r[0]) {
            $this->events[] = $r[0];
        }
        return $r;
    }

    private function doc(string $title, string $category = 'uzaverky'): int
    {
        q("INSERT INTO documents (title, category, visibility, original_name, size, doc_date) VALUES (?,?,'residents','x.pdf',10,?)", [$title, $category, date('Y-m-d')]);
        return $this->docs[] = (int) db()->lastInsertId();
    }

    private function page(string $key, array $args = []): string
    {
        $GLOBALS['PATH'] = '/admin/shromazdeni/svolat';
        ob_start();
        (self::$routes[$key])(...$args);
        return (string) ob_get_clean();
    }

    // ---------- Lhůta ----------

    public function testDeadlineDefaultsAndWarning(): void
    {
        $this->assertSame(15, svolani_notice_days(), 'výchozí lhůta podle stanov');
        $this->assertSame(date('Y-m-d', strtotime('2027-03-01 +30 days')), svolani_default_date('2027-03-01'), 'datum předvyplněné 30 dní dopředu');
        $d = svolani_deadline('2027-03-20', '2027-03-10');
        $this->assertSame(10, $d['days']);
        $this->assertTrue($d['short']);
        $this->assertStringContainsString('jen 10 dní', svolani_deadline_warning($d));
        $d = svolani_deadline('2027-03-25', '2027-03-10');
        $this->assertSame(15, $d['days']);
        $this->assertFalse($d['short'], '15 dní předem stačí');
        $this->assertTrue($d['law'], 'ale je to méně než 30 dní bez úpravy ve stanovách');
        $this->assertSame('2027-03-10', $d['latest']);
        $this->assertSame('', svolani_deadline_warning($d));
        // Delší lhůta podle stanov: posune předvyplněné datum i hranici upozornění a platí i na stránce shromáždění.
        $this->assertNull(svolani_notice_days_save('40'));
        $this->assertSame(40, svolani_notice_days());
        $this->assertSame(40, assembly_notice_days());
        $this->assertSame(date('Y-m-d', strtotime('2027-03-01 +40 days')), svolani_default_date('2027-03-01'));
        $this->assertTrue(svolani_deadline('2027-04-01', '2027-03-01')['short']);
        $this->assertSame(40, assembly_notice(['id' => 0, 'title' => 'x', 'event_date' => '2027-04-01'], [], ['notice_date' => ''])['need']);
        $this->assertNotNull(svolani_notice_days_save('10'), 'kratší než 15 dní web nepřijme');
        $this->assertNotNull(svolani_notice_days_save('abc'));
    }

    public function testNewPrefillIgnoresPastDateAndKeepsProgram(): void
    {
        $n = svolani_new(['datum' => '2001-01-01', 'program' => "- Zahájení\n- Závěr"]);
        $this->assertSame(svolani_default_date(), $n['event_date']);
        $this->assertSame(ASSEMBLY_KIND, $n['kind']);
        $this->assertSame(1, $n['rsvp']);
        $this->assertSame("- Zahájení\n- Závěr", $n['program']);
        $future = date('Y-m-d', strtotime('+45 days'));
        $this->assertSame($future, svolani_new(['datum' => $future])['event_date']);
    }

    // ---------- Krok 1 ----------

    public function testStepOneCreatesAssemblyRowAndWarnsOnShortDeadline(): void
    {
        [$id, $errors, $warning] = $this->when([], 10);
        $this->assertSame(0, $id, 'krátká lhůta: nic se neuloží');
        $this->assertSame([], $errors);
        $this->assertStringContainsString('jen 10 dní', $warning);
        [$id, $errors, $warning] = $this->when(['short_ok' => '1'], 10);
        $this->assertGreaterThan(0, $id, 'po potvrzení se uloží');
        $this->assertSame('', $warning);
        [$id, $errors] = $this->when(['program' => "- Zahájení shromáždění\n- Schválení účetní závěrky za rok 2026\n- Závěr"]);
        $this->assertSame([], $errors);
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $this->assertSame(ASSEMBLY_KIND, $ev['kind'], 'stejný řádek events jako formulář shromáždění');
        $this->assertSame('Kočárkárna', $ev['place']);
        $this->assertSame(1, (int) $ev['rsvp']);
        $this->assertTrue(assembly_is($id));
        $this->assertSame(['Zahájení shromáždění', 'Schválení účetní závěrky za rok 2026', 'Závěr'], array_column(assembly_points($id), 'title'), 'program z Co je potřeba rozdělený na body');
        // Úprava v kroku 1 nezaloží nový řádek.
        [$again] = svolani_save_when(['title' => 'Nový název', 'event_date' => $ev['event_date'], 'event_time' => '17:30', 'place' => 'Sušárna', 'rsvp' => '1', 'notice_days' => '15'], $ev, 1);
        $this->assertSame($id, $again);
        $this->assertSame('17:30', val('SELECT event_time FROM events WHERE id = ?', [$id]));
    }

    public function testStepOneRequiresPlaceTimeAndFutureDate(): void
    {
        [$id, $errors] = $this->when(['place' => '', 'event_time' => '']);
        $this->assertSame(0, $id);
        $this->assertContains('Vyplňte místo konání – pozvánka musí uvést místo.', $errors);
        $this->assertContains('Zadejte čas začátku ve tvaru 18:00 – pozvánka musí uvést čas.', $errors);
        [$id, $errors] = $this->when(['event_date' => date('Y-m-d', strtotime('-1 day'))]);
        $this->assertSame(0, $id);
        $this->assertNotSame([], $errors);
    }

    // ---------- Krok 2 ----------

    public function testTypicalPointsAndIncludeCheckbox(): void
    {
        $spring = svolani_typical_points('2027-05-10');
        $titles = array_column($spring, 'title');
        $this->assertContains('Zahájení a kontrola usnášeníschopnosti', $titles);
        $this->assertContains('Volba předsedajícího, zapisovatele a ověřovatele zápisu', $titles);
        $this->assertContains('Schválení účetní závěrky za rok 2026', $titles);
        $this->assertSame('Závěr', end($titles));
        $this->assertTrue($spring[2]['on'], 'na jaře je závěrka předem zaškrtnutá');
        $this->assertFalse(svolani_typical_points('2027-10-10')[2]['on'], 'na podzim ne');

        [$id] = $this->when([]);
        $rows = svolani_program_rows([], '2027-05-10');
        $in = svolani_points_post($rows);
        foreach ($rows as $i => $r) {
            $in['typical'][$i] = '1';
            if ($r['on']) {
                $in['include'][$i] = '1';
            }
        }
        $in['title'][] = 'Výměna oken';
        $in['vote'][count($rows)] = '1';
        $in['motion'][count($rows)] = 'Shromáždění schvaluje výměnu oken.';
        [$errors, $n] = svolani_save_program($id, $in);
        $this->assertSame([], $errors);
        $saved = assembly_points($id);
        $this->assertSame(count(array_filter($rows, fn($r) => $r['on'])) + 1, $n);
        $this->assertNotContains('Volba členů výboru', array_column($saved, 'title'), 'nezaškrtnutý obvyklý bod se vynechá');
        $titles = array_column($saved, 'title');
        $this->assertSame(['Různé a diskuze', 'Závěr'], array_slice($titles, -2), 'závěrečné body zůstanou na konci');
        $own = $saved[array_search('Výměna oken', $titles, true)];
        $this->assertSame(1, $own['vote'], 'vlastní bod se zařadí před diskuzi a závěr');
        $this->assertSame('Shromáždění schvaluje výměnu oken.', $own['motion']);
        // Uložený program: obvyklé body, které v něm nejsou, se nabídnou nezaškrtnuté.
        $rows2 = svolani_program_rows($saved, '2027-05-10');
        $this->assertCount(count($saved), array_filter($rows2, fn($r) => $r['on']));
        $this->assertContains('Volba členů výboru', array_column(array_filter($rows2, fn($r) => !$r['on']), 'title'));
        // Prázdný program pozvánka mít nesmí.
        [$errors] = svolani_save_program($id, ['title' => ['Zahájení'], 'typical' => ['1']]);
        $this->assertStringContainsString('aspoň jeden bod', $errors[0]);
        $this->assertCount($n, assembly_points($id), 'chybný formulář program nezměnil');
    }

    // ---------- Krok 3 ----------

    public function testDocsAreLinkedLikeEventDocumentsAndKeepMinutes(): void
    {
        [$id] = $this->when([]);
        $a = $this->doc('Účetní závěrka 2026');
        $minutes = $this->doc('Zápis ze shromáždění', 'zapisy');
        q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [$id, $minutes]);
        q("INSERT INTO units (entrance, number) VALUES ('Z', ?)", ['t' . bin2hex(random_bytes(2))]);
        $unitId = (int) db()->lastInsertId();
        q("INSERT INTO documents (title, category, visibility, original_name, size, unit_id) VALUES ('Byt', 'oznameni', 'residents', 'b.pdf', 1, ?)", [$unitId]);
        $this->docs[] = $unitDoc = (int) db()->lastInsertId();
        $new = svolani_save_docs($id, [$a, $unitDoc], [['abc.pdf', 'nabidka_okna.pdf', 1234]], 'owners', '2027-05-10');
        $this->docs = [...$this->docs, ...$new];
        $this->assertCount(1, $new);
        $d = one('SELECT * FROM documents WHERE id = ?', [$new[0]]);
        $this->assertSame('Nabidka okna', $d['title']);
        $this->assertSame('nabidky', $d['category'], 'kategorie podle názvu souboru');
        $this->assertSame('residents', $d['visibility']);
        $this->assertSame(1, (int) $d['owners_only'], 'Jen vlastníci');
        $linked = array_map('intval', array_column(all('SELECT document_id FROM event_documents WHERE event_id = ? ORDER BY document_id', [$id]), 'document_id'));
        $this->assertEqualsCanonicalizing([$a, $minutes, $new[0]], $linked, 'dokument jednotky se nepřipojí, zápis zůstane');
        $this->assertSame(['Nabidka okna', 'Účetní závěrka 2026'], array_column(svolani_docs($id), 'title'));
        svolani_save_docs($id, [], [], 'owners', '2027-05-10');
        $this->assertSame([], svolani_docs($id), 'odškrtnuté podklady se odpojí');
        $this->q1($id, $minutes);
    }

    private function q1(int $eventId, int $docId): void
    {
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM event_documents WHERE event_id = ? AND document_id = ?', [$eventId, $docId]));
    }

    // ---------- Krok 4 ----------

    public function testInviteBodyHasLegalContentAndSendUsesMailingPath(): void
    {
        $admin = $this->loginAs('admin');
        [$id] = $this->when(['program' => "- Zahájení\n- Schválení účetní závěrky za rok 2026\n- Závěr"]);
        $doc = $this->doc('Účetní závěrka 2026');
        svolani_save_docs($id, [$doc], [], 'owners', date('Y-m-d'));
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $subject = svolani_invite_subject($ev);
        $this->assertStringStartsWith($ev['title'], $subject, 'předmět začíná názvem – stránka shromáždění pozvánku pozná');
        $body = svolani_invite_body($ev);
        foreach (['Kočárkárna', '18:00', cz_date($ev['event_date'], true), 'Program:', '- Schválení účetní závěrky za rok 2026', 'Účetní závěrka 2026', '/shromazdeni/' . $id, 'plné moci'] as $part) {
            $this->assertStringContainsString($part, $body, $part);
        }
        $this->assertSame(['Místo konání' => true, 'Datum a čas' => true, 'Program (pořad zasedání)' => true, 'Bez nedoplněných míst [doplnit]' => true], svolani_invite_contains($ev, $body));
        $c = svolani_invite_contains($ev, "Zveme Vás. Volí se [doplnit].");
        $this->assertFalse($c['Místo konání']);
        $this->assertFalse($c['Program (pořad zasedání)']);
        $this->assertFalse($c['Bez nedoplněných míst [doplnit]']);

        $owners = rcpt_users('owners', '');
        $this->assertNull(svolani_send_error($ev, $body, count($owners)));
        $this->assertNotNull(svolani_send_error($ev, ' ', count($owners)));
        $this->assertStringContainsString('Žádný vlastník', (string) svolani_send_error($ev, $body, 0));
        $out = svolani_send($ev, $body, true, (int) $admin['id']);
        $this->posts[] = $out['post'];
        $this->assertSame(count($owners), $out['sent']);
        $mine = array_values(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), $ev['title'])));
        $this->assertEqualsCanonicalizing(array_column($owners, 'email'), array_column($mine, 'to'), 'pozvánka jen vlastníkům');
        $m = one('SELECT * FROM mailings WHERE id = ?', [$out['mailing']]);
        $this->assertSame($subject, $m['subject']);
        $this->assertSame(count($owners), (int) val('SELECT COUNT(*) FROM mailing_recipients WHERE mailing_id = ? AND sent_ok = 1', [$out['mailing']]));
        $this->assertCount(1, assembly_invite_mailings($ev), 'stránka shromáždění vidí rozeslanou pozvánku');
        $this->assertTrue(assembly_notice($ev)['ok'], '30 dní předem – lhůta dodržena');
        $p = one('SELECT * FROM posts WHERE id = ?', [$out['post']]);
        $this->assertStringStartsWith('Pozvánka: ' . $ev['title'], $p['title']);
        $this->assertSame('residents', $p['visibility']);
        $this->assertSame([$doc], array_map('intval', array_column(all('SELECT document_id FROM post_documents WHERE post_id = ?', [$out['post']]), 'document_id')));
        $this->assertTrue(svolani_done($ev)[4]);
        q('DELETE FROM mailing_recipients WHERE mailing_id = ?', [$out['mailing']]);
        q('DELETE FROM mailings WHERE id = ?', [$out['mailing']]);
    }

    public function testSendErrorWithoutSenderAddress(): void
    {
        [$id] = $this->when([]);
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $from = setting('mail_from');
        q("UPDATE settings SET value = '' WHERE `key` = 'mail_from'");
        setting('__reset');
        try {
            $this->assertStringContainsString('adresu odesílatele', (string) svolani_send_error($ev, 'Text', 3));
        } finally {
            q("UPDATE settings SET value = ? WHERE `key` = 'mail_from'", [$from]);
            setting('__reset');
        }
    }

    // ---------- Obrazovky ----------

    public function testWizardScreensRender(): void
    {
        $this->loginAs('admin');
        $html = $this->page('GET /admin/shromazdeni/svolat');
        $this->assertStringContainsString('Svolat shromáždění', $html);
        $this->assertStringContainsString('name="notice_days"', $html);
        $this->assertStringContainsString('value="' . svolani_default_date() . '"', $html, 'datum předvyplněné');
        $this->assertStringContainsString('/admin/napoveda/svolat-shromazdeni', $html, 'odkaz na návod');
        $this->assertStringContainsString('aria-current="step"', $html);
        [$id] = $this->when([]);
        $p2 = $this->page('GET /admin/shromazdeni/(\d+)/svolat/([1-4])', [$id, 2]);
        $this->assertStringContainsString('Zařadit do programu', $p2);
        $this->assertStringContainsString('Volba předsedajícího, zapisovatele a ověřovatele zápisu', $p2);
        $p3 = $this->page('GET /admin/shromazdeni/(\d+)/svolat/([1-4])', [$id, 3]);
        $this->assertStringContainsString('name="files[]"', $p3);
        $this->assertStringContainsString('enctype="multipart/form-data"', $p3);
        $p4 = $this->page('GET /admin/shromazdeni/(\d+)/svolat/([1-4])', [$id, 4]);
        $this->assertStringContainsString('Co pozvánka musí obsahovat', $p4);
        $this->assertStringContainsString('name="nonce"', $p4);
        $this->assertStringContainsString('Odeslat pozvánku', $p4);
        $this->assertStringNotContainsString('Krátká lhůta', $p4, '30 dní předem: bez upozornění');
        $this->assertArrayHasKey('svolat-shromazdeni', HELP);
        $this->assertFalse(HELP['svolat-shromazdeni'][2], 'návod pro správce');
    }

    public function testEntryPointsLeadToWizard(): void
    {
        $this->assertStringStartsWith('/admin/shromazdeni/svolat?', ap_meeting_url('2031-05-10'));
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("url('/admin/shromazdeni/svolat')", (string) file_get_contents($root . '/app/views/ext/shromazdeni/admin_list.php'));
        $this->assertStringContainsString("url('/admin/terminy/novy?druh=shromazdeni')", (string) file_get_contents($root . '/app/views/ext/shromazdeni/admin_list.php'), 'dosavadní formulář zůstává');
        $this->assertStringContainsString("url('/admin/shromazdeni/svolat')", (string) file_get_contents($root . '/app/views/admin/events.php'));
    }
}
