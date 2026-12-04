<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Hlasování se nespouští potichu a pozvánka na shromáždění netvrdí, že došla všem:
 * – po založení hlasování správce vidí, že běží, že vlastníkům nic neodešlo, a další kroky (e-mail, lístky, listinné hlasy);
 * – pole „Patří ke shromáždění“ nabízí jen shromáždění;
 * – jednotky bez e-mailu vlastníka jsou vidět ve formuláři pozvánky i ve svolání a pozvánka bez nich není „hotová“;
 * – skupina „vlastníci“ neobsahuje účty bez jednotky; po odeslání pozvánky se správce vrací na svolání.
 */
final class HlasovaniPozvankyTest extends TestCase
{
    private array $users = [];
    private array $units = [];
    private array $events = [];
    private array $polls = [];
    private array $mailings = [];

    public static function setUpBeforeClass(): void
    {
        // Stránka shromáždění potřebuje funkce prezence a nápovědy; trasy se tu neregistrují.
        $route = function (): void {};
        if (!function_exists('presence')) {
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
        if (!function_exists('help_visible')) {
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        assembly_ready();
        $GLOBALS['METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        foreach ($this->mailings as $id) {
            q('DELETE FROM mailing_recipients WHERE mailing_id = ?', [$id]);
            q('DELETE FROM mailings WHERE id = ?', [$id]);
        }
        foreach ($this->polls as $id) {
            q('DELETE FROM polls WHERE id = ?', [$id]);
        }
        foreach ($this->events as $id) {
            q('DELETE FROM meeting_meta WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        foreach ($this->users as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        foreach ($this->units as $id) {
            q('DELETE FROM units WHERE id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function unit(string $number): int
    {
        q('INSERT INTO units (entrance, number, floor) VALUES (?,?,?)', ['Z', $number, '8']);
        return $this->units[] = (int) db()->lastInsertId();
    }
    private function person(int $unitId = 0, string $kind = 'owner', int $notify = 1, string $hash = 'x'): int
    {
        q('INSERT INTO users (email, name, password_hash, role, kind, active, email_notify) VALUES (?,?,?,?,?,1,?)',
            ['pozvanky-' . bin2hex(random_bytes(4)) . '@example.cz', 'Zkušební Osoba', $hash, 'resident', $kind, $notify]);
        $id = $this->users[] = (int) db()->lastInsertId();
        if ($unitId) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $unitId]);
        }
        return $id;
    }
    private function event(string $kind, int $days = 30): array
    {
        q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program, kind) VALUES (?,?,?,?,?,1,?,?)',
            [($kind === ASSEMBLY_KIND ? 'Shromáždění ' : 'Úklid domu ') . uniqid(), date('Y-m-d', strtotime('+' . $days . ' day')), '18:00', 'Sušárna', '', '', $kind]);
        $id = $this->events[] = (int) db()->lastInsertId();
        return one('SELECT * FROM events WHERE id = ?', [$id]);
    }
    private function poll(int $opensInDays = 0, ?int $eventId = null): array
    {
        q('INSERT INTO polls (title, opens_at, closes_at, online, threshold, event_id) VALUES (?,?,?,1,50,?)',
            ['Výměna dveří ' . bin2hex(random_bytes(3)), date('Y-m-d', time() + $opensInDays * 86400), date('Y-m-d', time() + ($opensInDays + 15) * 86400), $eventId]);
        $id = $this->polls[] = (int) db()->lastInsertId();
        q('INSERT INTO poll_items (poll_id, question) VALUES (?,?)', [$id, 'Shromáždění schvaluje výměnu dveří.']);
        return one('SELECT * FROM polls WHERE id = ?', [$id]);
    }
    private function view(string $view, array $data, string $path): string
    {
        $GLOBALS['PATH'] = $path;
        ob_start();
        render($view, $data);
        return (string) ob_get_clean();
    }
    private static function ids(array $rows): array
    {
        return array_map(fn($r) => (int) $r['id'], $rows);
    }

    // ---------- Vada 1: hlasování ----------

    public function testNewPollLeadsToNextStepsAndEditedBackToList(): void
    {
        $this->assertSame('/admin/hlasovani/7/vysledky?spusteno=1', poll_saved_path(7, true));
        $this->assertSame('/admin/hlasovani', poll_saved_path(7, false));
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_extra.php');
        $this->assertStringContainsString('redirect(poll_saved_path($id, $created))', $src, 'formulář hlasování po uložení použije poll_saved_path');
    }

    public function testNextStepsLinkOnlyExistingScreens(): void
    {
        $poll = $this->poll();
        $steps = poll_next_steps($poll);
        $this->assertSame(['Oznámit vlastníkům e-mailem', '/admin/zpravy/nova?hlasovani=' . $poll['id']], $steps[0]);
        $hrefs = array_column($steps, 1);
        if (function_exists('rollam_method')) {
            $this->assertContains('/admin/hlasovani/' . $poll['id'] . '/listky', $hrefs);
            $this->assertContains('/admin/hlasovani/' . $poll['id'] . '/listina', $hrefs);
            $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_rollam.php');
            $this->assertStringContainsString("'/admin/hlasovani/(\\d+)/listky'", $routes);
            $this->assertStringContainsString("'/admin/hlasovani/(\\d+)/listina'", $routes);
        } else {
            $this->assertContains('/admin/hlasovani/' . $poll['id'] . '/vysledky#hlasy', $hrefs);
        }
    }

    public function testResultsPageSaysRunningAndNothingSent(): void
    {
        $this->loginAs('admin');
        $poll = $this->poll();
        $data = ['title' => 'Výsledky', 'poll' => $poll, 'state' => poll_state($poll), 'results' => poll_results((int) $poll['id'])];
        $html = $this->view('admin/poll_results', $data + ['started' => true], '/admin/hlasovani/' . $poll['id'] . '/vysledky');
        $this->assertStringContainsString('Hlasování je uložené a právě probíhá', $html);
        $this->assertStringContainsString('Vlastníci ho po přihlášení na webu už vidí', $html);
        $this->assertStringContainsString('Vlastníkům zatím nic neodešlo', $html);
        foreach (poll_next_steps($poll) as [$label, $href]) {
            $this->assertStringContainsString('href="' . e(url($href)) . '">' . $label . '</a>', $html, $label);
        }
        $this->assertStringContainsString('id="hlasy"', $html);

        $html = $this->view('admin/poll_results', $data + ['started' => false], '/admin/hlasovani/' . $poll['id'] . '/vysledky');
        $this->assertStringNotContainsString('id="spusteno"', $html, 'při běžném otevření výsledků se rámeček neukazuje');

        $later = $this->poll(5);
        $html = $this->view('admin/poll_results', ['title' => 'Výsledky', 'poll' => $later, 'state' => poll_state($later), 'results' => poll_results((int) $later['id']), 'started' => true], '/admin/hlasovani');
        $this->assertStringContainsString('Hlasování je uložené, spustí se ' . cz_date($later['opens_at'], true), $html);
        $this->assertStringContainsString('Do té doby ho vlastníci na webu nevidí.', $html);
        $this->assertStringContainsString('Vlastníkům zatím nic neodešlo', $html);
    }

    public function testAnnounceMailIsPrefilledFromPoll(): void
    {
        $poll = $this->poll();
        [$subject, $body] = poll_announce_mail($poll);
        $this->assertSame('Hlasování: ' . $poll['title'], $subject);
        $this->assertStringContainsString(absolute_url('/hlasovani/' . $poll['id']), $body);
        $this->assertStringContainsString(cz_date($poll['closes_at'], true), $body);
        $this->assertLessThanOrEqual(150, mb_strlen(poll_announce_mail(['title' => str_repeat('Dlouhý název ', 20)] + $poll)[0]));
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php');
        $this->assertStringContainsString("\$_GET['hlasovani']", $src, 'formulář zprávy zná předvyplnění z hlasování');
    }

    public function testFormButtonSaysItStartsThePoll(): void
    {
        $this->loginAs('admin');
        $new = ['id' => 0, 'title' => '', 'body' => '', 'opens_at' => date('Y-m-d'), 'closes_at' => date('Y-m-d', time() + 15 * 86400), 'threshold' => 50, 'online' => 1, 'published' => 1, 'event_id' => null];
        $data = ['title' => 'Nové hlasování', 'itemsText' => '', 'hasVotes' => false, 'errors' => [], 'sharesBlock' => false, 'events' => poll_event_choices()];
        $html = $this->view('admin/poll_form', $data + ['poll' => $new], '/admin/hlasovani/nove');
        $this->assertStringContainsString('>Uložit a spustit hlasování</button>', $html);
        $this->assertStringContainsString('Uložením se hlasování spustí', $html);
        $this->assertStringContainsString('Web jim sám nic nepošle', $html);
        $this->assertStringNotContainsString('Uložit jako koncept', $html, 'hlasování nemá stav konceptu – tlačítko by nic neznamenalo');

        $poll = $this->poll();
        $html = $this->view('admin/poll_form', $data + ['poll' => $poll], '/admin/hlasovani/' . $poll['id']);
        $this->assertStringContainsString('>Uložit změny</button>', $html);
        $this->assertStringNotContainsString('Uložením se hlasování spustí', $html);
    }

    public function testEventSelectOffersOnlyAssemblies(): void
    {
        $assembly = $this->event(ASSEMBLY_KIND);
        $cleaning = $this->event('');
        $ids = self::ids(poll_event_choices());
        $this->assertContains((int) $assembly['id'], $ids);
        $this->assertNotContains((int) $cleaning['id'], $ids, 'úklid není shromáždění');
        foreach (poll_event_choices() as $ev) {
            $this->assertTrue(assembly_is((int) $ev['id']), $ev['title']);
        }
        $this->assertContains((int) $cleaning['id'], self::ids(poll_event_choices((int) $cleaning['id'])), 'už přiřazený termín z výběru nezmizí');
    }

    // ---------- Vada 2: pozvánka ----------

    public function testOwnersGroupSkipsAccountsWithoutUnit(): void
    {
        $unit = $this->unit('1');
        $withUnit = $this->person($unit, 'owner', 1, '!');       // založil správce, ještě se nepřihlásil – zprávy dostává
        $noUnit = $this->person(0, 'owner', 1, '!');             // účet vlastníka bez jednotky, pozvánku ještě nepřijal
        $tenantNoUnit = $this->person(0, 'tenant');

        $owners = self::ids(mail_recipients('owners'));
        $this->assertContains($withUnit, $owners);
        $this->assertNotContains($noUnit, $owners, 'vlastník bez jednotky do skupiny vlastníků nepatří');
        $this->assertNotContains($noUnit, self::ids(rcpt_users('owners', '')));
        foreach ($owners as $id) {
            $this->assertNotSame(0, (int) val('SELECT COUNT(*) FROM user_units WHERE user_id = ?', [$id]), 'účet #' . $id . ' má jednotku');
        }
        // Ostatní skupiny beze změny.
        $all = self::ids(mail_recipients('all'));
        $this->assertContains($noUnit, $all);
        $this->assertContains($tenantNoUnit, $all);
        $this->assertContains($noUnit, self::ids(rcpt_users('all', '')));
    }

    public function testUnitsWithoutOwnerEmail(): void
    {
        $empty = $this->unit('1');                       // bez účtu
        $tenantOnly = $this->unit('2');
        $this->person($tenantOnly, 'tenant');
        $muted = $this->unit('3');
        $this->person($muted, 'owner', 0);               // vlastník si zasílání vypnul
        $ok = $this->unit('4');
        $owner = $this->person($ok);

        $missing = self::ids(rcpt_units_without_email('owners'));
        foreach ([$empty, $tenantOnly, $muted] as $id) {
            $this->assertContains($id, $missing);
        }
        $this->assertNotContains($ok, $missing);
        $this->assertContains($tenantOnly, self::ids(rcpt_units_without_email('all')), 'e-mail nájemníkovi není e-mail vlastníkovi');
        // Už odeslaná zpráva: počítají se jen účty, kterým opravdu odešla.
        $this->assertContains($ok, self::ids(rcpt_units_without_email('owners', '', [])));
        $this->assertNotContains($ok, self::ids(rcpt_units_without_email('owners', '', [$owner])));

        $this->assertSame('', rcpt_no_email_text([]));
        $rows = fn(array $ids) => array_map(fn($id) => one('SELECT * FROM units WHERE id = ?', [$id]), $ids);
        $this->assertSame('1 jednotka nemá e-mail: ' . unit_prefix() . 'Z/1', rcpt_no_email_text($rows([$empty])));
        $this->assertStringStartsWith('3 jednotky nemají e-mail: ' . unit_prefix() . 'Z/1, ' . unit_prefix() . 'Z/2', rcpt_no_email_text($rows([$empty, $tenantOnly, $muted])));
        $this->assertStringStartsWith('5 jednotek nemá e-mail: ', rcpt_no_email_text($rows([$empty, $tenantOnly, $muted, $ok, $empty])));
    }

    public function testInviteFormWarnsAboutUnitsWithoutEmail(): void
    {
        $this->loginAs('admin');
        $this->unit('1');
        $ev = $this->event(ASSEMBLY_KIND);
        $ctx = assembly_mail_context((int) $ev['id']);
        $this->assertSame('/admin/shromazdeni/' . $ev['id'] . '#svolani', $ctx['back']);
        $this->assertContains($this->units[0], self::ids($ctx['missing']));
        $this->assertNull(assembly_mail_context((int) $this->event('')['id']), 'běžný termín není shromáždění');
        $this->assertNull(assembly_mail_context(0));

        $data = ['title' => 'Nová zpráva e-mailem', 'm' => ['subject' => $ev['title'], 'body' => 'Text', 'audience' => 'owners', 'scope' => '', 'run_at' => ''], 'errors' => [], 'notice' => null,
            'aiInvite' => '', 'nonce' => 'abc', 'counts' => [], 'rcptCounts' => rcpt_counts(), 'optedOut' => 0];
        $html = $this->view('admin/mailing_form', $data + ['invite' => $ctx], '/admin/zpravy/nova');
        $this->assertStringContainsString('<input type="hidden" name="termin" value="' . $ev['id'] . '">', $html);
        $this->assertStringContainsString(e(rcpt_no_email_text($ctx['missing'])), $html);
        $this->assertStringContainsString('těmto vlastníkům pozvánku vytiskněte a doručte jinak', $html);
        $this->assertStringContainsString(e(url('/admin/terminy/' . $ev['id'] . '/podklady?cast[]=program')), $html);

        $html = $this->view('admin/mailing_form', $data + ['invite' => null], '/admin/zpravy/nova');
        $this->assertStringNotContainsString('name="termin"', $html);
        $this->assertStringNotContainsString('id="bez-emailu"', $html);
    }

    public function testAfterSendingInviteAdminReturnsToConvocation(): void
    {
        $ev = $this->event(ASSEMBLY_KIND);
        $this->assertSame('/admin/shromazdeni/' . $ev['id'] . '#svolani', mailing_after_send_path(5, assembly_mail_context((int) $ev['id'])));
        $this->assertSame('/admin/zpravy/5', mailing_after_send_path(5, null));
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php');
        $this->assertStringContainsString('redirect(mailing_after_send_path($mailingId, $invite))', $src);
        $this->assertStringContainsString("assembly_mail_context((int) (\$_GET['termin'] ?? post('termin')))", $src, 'termín se přenáší i odesláním formuláře');
    }

    public function testConvocationDoesNotLookCompleteWhileUnitsLackEmail(): void
    {
        $admin = $this->loginAs('admin');
        $noMail = $this->unit('1');
        $this->person($this->unit('2'));
        $ev = $this->event(ASSEMBLY_KIND, 30);
        $id = (int) $ev['id'];
        $render = fn() => $this->view('ext/shromazdeni/admin_detail', ['title' => $ev['title'], 'ev' => $ev, 'o' => assembly_overview($ev), 'qr' => '', 'errors' => []], '/admin/shromazdeni/' . $id);
        $step = function (string $html): string {
            $this->assertSame(1, preg_match('~<li class="([^"]*)" id="pozvanka">(.*?)</li>~s', $html, $m));
            return $m[1] . '|' . $m[2];
        };

        $res = mailing_deliver(['subject' => $ev['title'] . ' ' . cz_date($ev['event_date']), 'body' => 'Zveme Vás.', 'audience' => 'owners', 'scope' => ''], (int) $admin['id']);
        $this->mailings[] = $res['id'];
        $reach = assembly_invite_reach($ev);
        $this->assertContains($noMail, self::ids($reach['missing']));
        $this->assertSame(count(all_units()), $reach['total']);
        $this->assertSame($reach['total'] - count($reach['missing']), $reach['reached']);
        $this->assertGreaterThan(0, $reach['reached']);

        $html = $render();
        $li = $step($html);
        $this->assertStringNotContainsString('is-done', explode('|', $li)[0], 'pozvánka není hotová, dokud jsou jednotky bez e-mailu');
        $this->assertStringContainsString('has-problem', $li);
        $this->assertStringContainsString('Odesláno e-mailem ' . $reach['reached'] . ' jednotkám z ' . $reach['total'], $li);
        $this->assertStringContainsString(e(rcpt_no_email_text($reach['missing'])), $li);
        $this->assertStringContainsString('těmto vlastníkům pozvánku vytiskněte a doručte jinak', $li);
        $this->assertStringContainsString('podklady?cast[]=program', $li);
        $this->assertStringContainsString('dní předem, e-mailem ale jen ' . $reach['reached'] . ' jednotkám z ' . $reach['total'], $html);
        $this->assertSame(0, preg_match('~<li class="st-step is-done"><span[^>]*>✓</span><div><h3>Lhůta~', $html), 'ani lhůta není zeleně splněná');

        // Doručení jinak zapsané výborem pozvánku uzavře; údaj o počtu jednotek zůstává.
        $this->assertNull(assembly_meta_save($id, date('Y-m-d'), 'do schránek'));
        $li = $step($render());
        $this->assertStringContainsString('is-done', explode('|', $li)[0]);
        $this->assertStringNotContainsString('has-problem', $li);
        $this->assertStringContainsString('Odesláno e-mailem ' . $reach['reached'] . ' jednotkám z ' . $reach['total'], $li);
    }

    public function testConvocationCompleteWhenEveryUnitHasOwnerEmail(): void
    {
        $ev = $this->event(ASSEMBLY_KIND);
        $all = array_map(fn($u) => (int) $u['id'], all_units());
        $owners = array_column(all("SELECT uu.user_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.kind = 'owner'"), 'user_id');
        foreach (rcpt_units_without_email('owners', '', $owners) as $un) {
            $this->person((int) $un['id']);
        }
        $this->assertSame([], rcpt_units_without_email('owners', '', array_merge($owners, $this->users)));
        $this->assertSame(count($all), count(all_units()));
        q('INSERT INTO mailings (subject, body, audience, tracked, sent_count) VALUES (?,?,?,0,?)', [$ev['title'], 'Text', 'owners', count($owners) + count($this->users)]);
        $mid = $this->mailings[] = (int) db()->lastInsertId();
        foreach (array_merge($owners, $this->users) as $uid) {
            q('INSERT INTO mailing_recipients (mailing_id, user_id, name, email, token, sent_ok) VALUES (?,?,?,?,?,1)', [$mid, $uid, 'Zkušební Osoba', 'osoba@example.cz', bin2hex(random_bytes(16))]);
        }
        $reach = assembly_invite_reach($ev);
        $this->assertSame([], $reach['missing']);
        $this->assertSame($reach['total'], $reach['reached']);
        $this->loginAs('admin');
        $html = $this->view('ext/shromazdeni/admin_detail', ['title' => $ev['title'], 'ev' => $ev, 'o' => assembly_overview($ev), 'qr' => '', 'errors' => []], '/admin/shromazdeni/' . $ev['id']);
        $this->assertMatchesRegularExpression('~<li class="st-step is-done" id="pozvanka">~', $html);
        $this->assertStringNotContainsString('nemá e-mail', $html);
        $this->assertStringNotContainsString('nemají e-mail', $html);
    }
}
