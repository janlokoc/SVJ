<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Formuláře výboru bez nápovědy (audit 12/2026):
 * – Hlasování: spuštění i oznámení e-mailem jedním krokem (poll_mail_out stejnou cestou jako aktualita), výchozí lhůta
 *   a většina podle zákona (§ 1211 odst. 3, § 1214 OZ) a náhled, jak hlasování uvidí vlastník.
 * – Faktura: soubor a AI na začátku formuláře (bez kreditu ai_budget_note), jedno pole dodavatele s našeptávačem
 *   z evidence, v seznamu jeden filtr a jeden souhrn podle kategorií.
 */
final class FormulareVyboruTest extends TestCase
{
    private array $polls = [];
    private array $suppliers = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('help_link')) {
            $route = fn() => null;
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $GLOBALS['METHOD'] = 'GET';
        vyd_ready();
        q('DELETE FROM vyd_invoices');
    }
    protected function tearDown(): void
    {
        foreach ($this->polls as $id) {
            q('DELETE FROM poll_items WHERE poll_id = ?', [$id]);
            q('DELETE FROM polls WHERE id = ?', [$id]);
        }
        foreach ($this->suppliers as $id) {
            q('DELETE FROM suppliers WHERE id = ?', [$id]);
        }
        q('DELETE FROM vyd_invoices');
        parent::tearDown();
    }

    private function makePoll(int $opensInDays = 0, int $closesInDays = 15): array
    {
        q('INSERT INTO polls (title, body, opens_at, closes_at, online, threshold) VALUES (?,?,?,?,1,50)',
            ['Zateplení střechy ' . bin2hex(random_bytes(3)), 'Podklady jsou v Dokumentech.', date('Y-m-d', strtotime(sprintf('%+d day', $opensInDays))), date('Y-m-d', strtotime(sprintf('%+d day', $closesInDays)))]);
        $id = $this->polls[] = (int) db()->lastInsertId();
        q('INSERT INTO poll_items (poll_id, question) VALUES (?,?)', [$id, 'Shromáždění schvaluje zateplení střechy.']);
        return one('SELECT * FROM polls WHERE id = ?', [$id]);
    }
    private function view(string $view, array $data, string $path): string
    {
        $GLOBALS['PATH'] = $path;
        ob_start();
        render($view, $data);
        return (string) ob_get_clean();
    }
    private function supplier(string $name): int
    {
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES (?, 'úklid', '', '', '')", [$name]);
        return $this->suppliers[] = (int) db()->lastInsertId();
    }
    private function mailsFor(string $title): array
    {
        return array_values(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), $title)));
    }

    // ---------- Hlasování ----------

    public function testDefaultsFollowLaw(): void
    {
        $d = poll_defaults('2026-12-20');
        $this->assertSame('2026-12-20', $d['opens_at']);
        $this->assertSame('2027-01-04', $d['closes_at'], '15 dní (§ 1211 odst. 3 OZ)');
        $this->assertSame(50, $d['threshold'], 'většina všech hlasů (§ 1214 OZ), ne hranice usnášeníschopnosti z Nastavení');
        $this->assertSame(1, $d['announce'], 'oznámení e-mailem je předem zaškrtnuté');
        $this->assertSame([], rollam_warnings($d), 'výchozí hodnoty nevyvolají upozornění na lhůtu ani většinu');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString(': poll_defaults();', $routes);
        $this->assertStringNotContainsString("'threshold' => setting_int('quorum_percent'", $routes);
    }

    public function testQuestionsStripBulletsAndNumbers(): void
    {
        $this->assertSame(['Schvaluje se A.', 'Schvaluje se B.', 'Pověřuje výbor.'], poll_questions("- Schvaluje se A.\n\n2) **Schvaluje se B.**\n • Pověřuje výbor.  "));
        $this->assertSame([], poll_questions(" \n "));
    }

    public function testAnnounceMailGoesToOwnersOnceViaMailing(): void
    {
        $admin = $this->loginAs('admin');
        $poll = $this->makePoll();
        $out = poll_mail_out((int) $poll['id'], (int) $admin['id']);
        $this->assertNull($out['error']);
        $owners = array_column(rcpt_users('owners', ''), 'email');
        $this->assertGreaterThan(0, count($owners));
        $this->assertSame(count($owners), $out['sent']);
        $mine = $this->mailsFor($poll['title']);
        $this->assertEqualsCanonicalizing($owners, array_column($mine, 'to'), 'jen vlastníkům, každému jednou');
        $body = quoted_printable_decode($mine[0]['body']);
        $this->assertStringContainsString(absolute_url('/hlasovani/' . $poll['id']), $body);
        $this->assertStringContainsString(cz_date($poll['closes_at'], true), $body);
        $m = one('SELECT * FROM mailings WHERE subject = ?', ['Hlasování: ' . $poll['title']]);
        $this->assertSame('owners', $m['audience'], 'zpráva je v historii E-mailů');
        $this->assertSame((int) $admin['id'], (int) $m['sent_by']);
    }

    public function testAnnounceStopsWithoutSenderOrForClosedPoll(): void
    {
        $admin = $this->loginAs('admin');
        $closed = $this->makePoll(-20, -2);
        $out = poll_mail_out((int) $closed['id'], (int) $admin['id']);
        $this->assertSame(0, $out['sent']);
        $this->assertStringContainsString('skončilo', (string) $out['error']);
        $poll = $this->makePoll();
        $from = setting('mail_from');
        q("UPDATE settings SET value = '' WHERE `key` = 'mail_from'");
        setting('__reset');
        try {
            $out = poll_mail_out((int) $poll['id'], (int) $admin['id']);
            $this->assertStringContainsString('adresu odesílatele', (string) $out['error']);
        } finally {
            q("UPDATE settings SET value = ? WHERE `key` = 'mail_from'", [$from]);
            setting('__reset');
        }
        $this->assertSame([], $this->mailsFor($poll['title']));
        $this->assertSame([], $this->mailsFor($closed['title']));
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/komunikace_lib.php');
        $this->assertStringContainsString("plan_limit_error('mails', count(rcpt_users('owners', '')))", $lib, 'limit e-mailů edice');
    }

    public function testFormStartsAndAnnouncesInOneStep(): void
    {
        $this->loginAs('admin');
        $data = ['title' => 'Nové hlasování', 'itemsText' => '', 'hasVotes' => false, 'errors' => [], 'sharesBlock' => false, 'events' => poll_event_choices()];
        $html = $this->view('admin/poll_form', $data + ['poll' => poll_defaults()], '/admin/hlasovani/nove');
        $this->assertMatchesRegularExpression('~<input type="checkbox" name="announce" value="1" checked> <span>Oznámit e-mailem vlastníkům~', $html);
        $this->assertStringContainsString('formaction="' . url('/admin/hlasovani/nahled') . '" formtarget="_blank" formnovalidate>Náhled pro vlastníka</button>', $html);
        $this->assertStringContainsString('§ 1211 odst. 3', $html);
        $this->assertStringContainsString('value="50"', $html);
        // Úprava: zaškrtávátko se nenabízí (oznámení jde ze seznamu kroků), náhled ano.
        $poll = $this->makePoll();
        $html = $this->view('admin/poll_form', $data + ['poll' => $poll], '/admin/hlasovani/' . $poll['id']);
        $this->assertStringNotContainsString('name="announce"', $html);
        $this->assertStringContainsString(url('/admin/hlasovani/nahled?id=' . $poll['id']), $html);

        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString("if (\$created && \$poll['announce'] && function_exists('poll_mail_out')) {", $routes);
        $this->assertStringContainsString('redirect(poll_saved_path($id, $created, $announced));', $routes);
        $this->assertStringContainsString("\$route('POST', '/admin/hlasovani/nahled'", $routes);
    }

    public function testResultsPageAfterAnnounceDropsMailStep(): void
    {
        $this->loginAs('admin');
        $poll = $this->makePoll();
        $this->assertSame('/admin/hlasovani/7/vysledky?spusteno=1&oznameno=1', poll_saved_path(7, true, true));
        $this->assertSame('/admin/hlasovani/7/vysledky?spusteno=1', poll_saved_path(7, true, false));
        $this->assertNotContains('Oznámit vlastníkům e-mailem', array_column(poll_next_steps($poll, true), 0));
        $data = ['title' => 'Výsledky', 'poll' => $poll, 'state' => poll_state($poll), 'results' => poll_results((int) $poll['id']), 'started' => true];
        $html = $this->view('admin/poll_results', $data + ['announced' => true], '/admin/hlasovani/' . $poll['id'] . '/vysledky');
        $this->assertStringContainsString('Oznámení e-mailem odešlo vlastníkům.', $html);
        $this->assertStringNotContainsString('Vlastníkům zatím nic neodešlo', $html);
        $this->assertStringNotContainsString('/admin/zpravy/nova?hlasovani=', $html);
        $html = $this->view('admin/poll_results', $data + ['announced' => false], '/admin/hlasovani/' . $poll['id'] . '/vysledky');
        $this->assertStringContainsString('Vlastníkům zatím nic neodešlo', $html);
    }

    public function testPreviewShowsOwnerViewWithoutSaving(): void
    {
        $this->loginAs('admin');
        $poll = ['id' => 0, 'title' => 'Výměna <oken>', 'body' => 'Okna dosluhují.', 'opens_at' => date('Y-m-d'), 'closes_at' => date('Y-m-d', strtotime('+15 day')), 'online' => 1, 'event_id' => null];
        $html = $this->view('admin/poll_preview', ['title' => 'Náhled hlasování', 'poll' => $poll, 'state' => poll_state($poll), 'questions' => ['Schvaluje se <b>výměna</b>.', 'Pověřuje výbor.']], '/admin/hlasovani/nahled');
        $this->assertStringContainsString('Náhled – takto hlasování uvidí vlastník', $html);
        $this->assertStringContainsString('Výměna &lt;oken&gt;', $html, 'escapování');
        $this->assertStringContainsString('Schvaluje se &lt;b&gt;výměna&lt;/b&gt;.', $html);
        $this->assertStringContainsString('hlasování mimo zasedání (per rollam)', $html);
        $this->assertSame(count(CHOICES) * 2, substr_count($html, 'type="radio" name="nahled['));
        $this->assertStringContainsString('type="button" disabled>Odeslat hlas</button>', $html);
        $start = (int) strpos($html, 'Náhled – takto');
        $this->assertStringNotContainsString('<form', substr($html, $start, (int) strpos($html, 'Opravu po odeslání') - $start), 'náhled nic neodesílá');
    }

    // ---------- Faktura ----------

    public function testSupplierNameFromEvidenceLinksSupplier(): void
    {
        $sid = $this->supplier('Úklid Hvězda s.r.o.');
        $base = ['number' => 'F-1', 'issued_on' => '2026-11-02', 'due_on' => '', 'amount' => '1 000', 'category' => 'uklid', 'status' => 'unpaid'];
        [$d, $err] = vyd_validate($base + ['supplier_name' => '  úklid  hvězda s.r.o. '], '2026-11-28');
        $this->assertSame([], $err);
        $this->assertSame($sid, $d['supplier_id'], 'název z našeptávače = dodavatel z evidence');
        $this->assertSame('', $d['supplier_name']);
        [$d] = vyd_validate($base + ['supplier_name' => 'Pan Novák, zahradník'], '2026-11-28');
        $this->assertSame(0, $d['supplier_id'], 'nový název = jiný dodavatel');
        $this->assertSame('Pan Novák, zahradník', $d['supplier_name']);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM suppliers WHERE name = ?', ['Pan Novák, zahradník']), 'do evidence se nepřidá');
        [, $err] = vyd_validate($base + ['supplier_name' => ''], '2026-11-28');
        $this->assertContains('Vyberte dodavatele, nebo vyplňte jeho název.', $err);
        $this->assertSame(0, vyd_supplier_match('Úklid'), 'jen celý název');
    }

    public function testResavingOldInvoiceKeepsApproval(): void
    {
        $sid = $this->supplier('Výtahy Vzor a.s.');
        // Starší faktura z dvou polí: dodavatel z evidence a k tomu ještě text.
        [$d] = vyd_validate(['supplier_id' => (string) $sid, 'supplier_name' => 'Výtahy', 'number' => 'V-1', 'issued_on' => '2026-11-02', 'amount' => '5 000', 'category' => 'revize'], '2026-11-28');
        $d['supplier_name'] = 'Výtahy';
        [$id] = vyd_save($d);
        q("UPDATE vyd_invoices SET approval = 'approved', approved_name = 'Jana' WHERE id = ?", [$id]);
        $old = vyd_get($id);
        [$d2] = vyd_validate(['supplier_name' => vyd_supplier_label($old), 'number' => 'V-1', 'issued_on' => '2026-11-02', 'amount' => '5 000', 'category' => 'revize'], '2026-11-28');
        vyd_save($d2, $id);
        $this->assertSame('approved', vyd_get($id)['approval'], 'stejný dodavatel z jednoho pole schválení nezruší');
    }

    public function testInvoiceFormStartsWithFileAndHasOneSupplierField(): void
    {
        $this->loginAs('admin');
        $sid = $this->supplier('Úklid Hvězda s.r.o.');
        $data = ['title' => 'Nová faktura', 'v' => vyd_blank(), 'id' => 0, 'errors' => [], 'aiNote' => null, 'aiFile' => null, 'suppliers' => modf_suppliers(),
            'repairs' => [], 'contracts' => [], 'canApprove' => true, 'approvers' => []];
        $html = $this->view('ext/vydaje/form', $data, '/admin/vydaje/nova');
        $form = substr($html, (int) strpos($html, '<form method="post" enctype'));
        $this->assertLessThan(strpos($form, 'name="supplier_name"'), strpos($form, 'type="file" name="file"'), 'soubor faktury je na začátku formuláře');
        $this->assertStringNotContainsString('name="supplier_id"', $form, 'žádné druhé pole dodavatele');
        $this->assertStringNotContainsString('nebo jiný dodavatel', $form);
        $this->assertStringContainsString('list="vyd-suppliers"', $form);
        $this->assertStringContainsString('<option value="Úklid Hvězda s.r.o."></option>', $form);
        $this->assertStringContainsString('údaje můžete vyplnit i ručně', $form);
        // Upravovaná faktura ukáže dodavatele z evidence jeho názvem.
        $v = ['supplier_id' => $sid, 'supplier_name' => ''] + vyd_blank();
        $html = $this->view('ext/vydaje/form', ['v' => $v] + $data, '/admin/vydaje/nova');
        $this->assertStringContainsString('name="supplier_name" value="Úklid Hvězda s.r.o."', $html);
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/vydaje/form.php');
        $this->assertStringContainsString("ai_budget_note('AI z nahrané faktury vyčte", $view, 'bez kreditu web řekne, co by AI udělala');
        $this->assertLessThan(strpos($view, 'name="supplier_name"'), strpos($view, 'Vyplnit z faktury pomocí AI'), 'AI je nahoře u souboru');
    }

    public function testListHasOneFilterAndOneSummary(): void
    {
        $this->loginAs('admin');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/vydaje/list.php');
        $this->assertStringNotContainsString('dash-chart', $view, 'souhrn podle kategorií jen tabulkou, bez druhého grafu');
        $this->assertStringContainsString('<table class="table" data-no-filters>', $view, 'tabulka faktur nemá druhé filtry podle sloupců');
        $this->assertSame(3, substr_count($view, 'data-autosubmit'), 'Rok, Kategorie a Stav se použijí hned po výběru');
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("if (!table.hasAttribute('data-no-filters')) cols.forEach(", $js);
        $this->assertFalse(function_exists('vyd_chart'));
    }
}
