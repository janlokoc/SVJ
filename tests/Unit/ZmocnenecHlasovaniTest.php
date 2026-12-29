<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Plné moci u hlasování: zmocněnec hlasuje ze svého účtu, jen když ho výbor potvrdil, a za každou jednotku zvlášť (app/ext/zmocneni_lib.php). */
final class ZmocnenecHlasovaniTest extends TestCase
{
    private const UNITS = [2, 3, 4];
    private array $users = [];
    private int $event = 0;
    private int $poll = 0;
    private array $items = [];
    private array $saved = [];
    private ?string $beta = null;
    private array $noShare = [];

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('presence')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
        if (!function_exists('gdpr_export')) {
            $route = fn(...$a) => null;
            require_once dirname(__DIR__, 2) . '/app/routes_gdpr.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        assembly_ready();
        votelog_ready();
        grant_ready();
        hybrid_ready();
        rollam_ready();
        // Jednotky bez podílu po jiných testech: hlasuje se podle podílů, proto ho na dobu testu dostanou.
        $this->noShare = array_map('intval', array_column(all("SELECT id FROM units WHERE share = '' OR share IS NULL"), 'id'));
        foreach ($this->noShare as $id) {
            q("UPDATE units SET share = '1/100' WHERE id = ?", [$id]);
        }
        $r = pq('SELECT value FROM platform_settings WHERE key = ?', ['beta_' . HYBRID_BETA])->fetch();
        $this->beta = $r ? (string) $r['value'] : null;
        pset_save('beta_' . HYBRID_BETA, 'on');
        foreach (['hybrid_on' => '1', 'meeting_negative' => '0'] as $k => $v) {
            $this->saved[$k] = val('SELECT value FROM settings WHERE `key` = ?', [$k]);
            hybrid_setting_save($k, $v);
        }
        q("INSERT INTO events (title, event_date, event_time, place, note, rsvp, program, kind) VALUES (?,?,'18:00','Sušárna','',1,'',?)", ['Shromáždění PM', date('Y-m-d'), ASSEMBLY_KIND]);
        $this->event = (int) db()->lastInsertId();
        hybrid_event_store($this->event, ['hybrid_form' => 'hybridni', 'hybrid_video_url' => 'https://meet.jit.si/Zkouska', 'hybrid_statutes' => '1', 'hybrid_statutes_ref' => 'čl. VIII'], 1);
        q('INSERT INTO polls (title, body, opens_at, closes_at, threshold, online, published) VALUES (?,?,?,?,50,1,1)', ['Oprava střechy PM', '', date('Y-m-d', time() - 86400), date('Y-m-d', time() + 20 * 86400)]);
        $this->poll = (int) db()->lastInsertId();
        q('INSERT INTO poll_items (poll_id, question, sort) VALUES (?,?,0)', [$this->poll, 'Schvaluje se oprava střechy.']);
        $this->items[] = (int) db()->lastInsertId();
    }

    protected function tearDown(): void
    {
        foreach ($this->noShare as $id) {
            q("UPDATE units SET share = '' WHERE id = ?", [$id]);
        }
        grant_cleanup('event', $this->event);
        grant_cleanup('poll', $this->poll);
        q('DELETE FROM meeting_votes WHERE motion_id IN (SELECT id FROM meeting_motions WHERE event_id = ?)', [$this->event]);
        foreach (['hybrid_attendance', 'hybrid_events', 'event_presence', 'event_rsvp', 'meeting_inroom', 'meeting_motions', 'meeting_log'] as $t) {
            q("DELETE FROM $t WHERE event_id = ?", [$this->event]);
        }
        q('DELETE FROM events WHERE id = ?', [$this->event]);
        q('DELETE FROM poll_votes WHERE item_id = ?', [$this->items[0]]);
        q('DELETE FROM poll_items WHERE poll_id = ?', [$this->poll]);
        q('DELETE FROM polls WHERE id = ?', [$this->poll]);
        foreach (['rollam_records', 'rollam_pending', 'rollam_polls'] as $t) {
            q("DELETE FROM $t WHERE poll_id = ?", [$this->poll]);
        }
        foreach ($this->users as $id) {
            q('DELETE FROM rollam_identities WHERE user_id = ?', [$id]);
            q('DELETE FROM user_units WHERE user_id = ?', [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        foreach ($this->saved as $k => $v) {
            $v === null || $v === false ? q('DELETE FROM settings WHERE `key` = ?', [$k]) : hybrid_setting_save($k, (string) $v);
        }
        setting('__reset');
        $this->beta === null ? pq('DELETE FROM platform_settings WHERE key = ?', ['beta_' . HYBRID_BETA]) : pset_save('beta_' . HYBRID_BETA, $this->beta);
        pset('__reset');
        $this->users = $this->items = $this->saved = [];
        parent::tearDown();
    }

    private function user(string $name, array $units = [], string $kind = 'owner'): array
    {
        q("INSERT INTO users (email, name, password_hash, role, kind) VALUES (?,?,'x','resident',?)", ['pm' . bin2hex(random_bytes(5)) . '@example.cz', $name, $kind]);
        $id = (int) db()->lastInsertId();
        $this->users[] = $id;
        foreach ($units as $u) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $u]);
        }
        return one('SELECT * FROM users WHERE id = ?', [$id]);
    }
    private function admin(): array
    {
        return one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    }
    private function motion(): int
    {
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,'Návrh PM','half',1,'open','')", [$this->event]);
        return (int) db()->lastInsertId();
    }
    private function present(int $unit, string $mode, bool $phone = false, string $proxy = ''): void
    {
        q('INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,?,?,0,1,?)', [$this->event, $unit, $mode, $proxy, date('Y-m-d H:i:s')]);
        inroom_set($this->event, $unit, $phone);
    }
    private function confirm(string $scope, int $unit, array $proxy): ?string
    {
        return grant_confirm($scope, $scope === 'event' ? $this->event : $this->poll, $unit, (int) $proxy['id'], $proxy['name'], $this->admin());
    }
    private function pollRow(): array
    {
        return one('SELECT * FROM polls WHERE id = ?', [$this->poll]);
    }
    private function vote(array $user, int $unit, string $c = 'yes'): array
    {
        return rollam_begin($this->pollRow(), $user, $unit, [$this->items[0] => $c]);
    }
    private function view(string $file, array $data): string
    {
        extract($data);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $file . '.php';
        return (string) ob_get_clean();
    }

    // ---------- Potvrzení ----------

    public function testConfirmChecksAccountAndMailsProxy(): void
    {
        $owner = $this->user('Alena Vlastníková', [2]);
        $proxy = $this->user('Zdeněk Zástupce', [], 'tenant');
        $this->assertStringContainsString('plnou moc nepotřebuje', (string) $this->confirm('poll', 2, $owner), 'vlastník sám sebe nezastupuje');
        $this->assertNotNull(grant_confirm('event', $this->event, 2, 0, 'Bez Účtu', $this->admin()), 'na shromáždění je potřeba účet');
        $this->assertNotNull(grant_confirm('jine', $this->event, 2, (int) $proxy['id'], '', $this->admin()));
        $before = count($this->mails());
        $this->assertNull($this->confirm('event', 2, $proxy));
        $this->assertCount($before + 1, $this->mails());
        $this->assertNull($this->confirm('event', 2, $proxy));
        $this->assertCount($before + 1, $this->mails(), 'opakované potvrzení nový e-mail neposílá');
        $this->assertSame([2], grant_event_units($this->event, (int) $proxy['id']));
        $this->assertSame([], grant_event_units($this->event, (int) $owner['id']));
        q('UPDATE users SET active = 0 WHERE id = ?', [$proxy['id']]);
        $this->assertSame([], grant_event_units($this->event, (int) $proxy['id']), 'vypnutý účet nehlasuje');
    }

    public function testAccountIsPreselectedOnlyWhenNameIsUnique(): void
    {
        $a = $this->user('Řehoř Jedinečný');
        $this->assertSame((int) $a['id'], grant_match_account('Jedinečný Řehoř'));
        $this->assertSame(0, grant_match_account('Řehoř'));
        $this->user('Rehor Jedinecny');
        $this->assertSame(0, grant_match_account('Řehoř Jedinečný'), 'dva stejní: výbor vybere sám');
    }

    public function testChangeOfAttendanceRevokesGrant(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        $this->confirm('event', 2, $proxy);
        grant_event_sync($this->event, 2);
        $this->assertSame([2], grant_event_units($this->event, (int) $proxy['id']), 'beze změny platí dál');
        q("UPDATE event_rsvp SET proxy_name = 'Někdo Jiný' WHERE event_id = ? AND unit_id = 2", [$this->event]);
        grant_event_sync($this->event, 2);
        $this->assertSame([], grant_event_units($this->event, (int) $proxy['id']));
        $this->confirm('event', 2, $proxy);
        q("UPDATE event_rsvp SET status = 'yes', proxy_name = '' WHERE event_id = ? AND unit_id = 2", [$this->event]);
        grant_event_sync($this->event, 2);
        $this->assertNull(grant_get('event', $this->event, 2));
    }

    // ---------- Shromáždění ----------

    public function testProxyVotesFromPhoneForEachUnitSeparately(): void
    {
        $proxy = $this->user('Zdeněk Zástupce', [4]);
        $this->confirm('event', 2, $proxy);
        $this->confirm('event', 3, $proxy);
        $this->present(4, 'self', true);
        $this->present(2, 'proxy', true, 'Zdeněk Zástupce');
        $this->present(3, 'proxy', true, 'Zdeněk Zástupce');
        $m = $this->motion();
        $this->assertNotNull(grant_vote($this->event, $m, $proxy, 2, 'yes'), 'dokud předsedající hlasování nepustí');
        hybrid_live_set($this->event, $m, true);
        $this->assertNull(inroom_vote($this->event, $m, $proxy, 'abstain'));
        $this->assertNull(grant_vote($this->event, $m, $proxy, 2, 'yes'));
        $this->assertNull(grant_vote($this->event, $m, $proxy, 3, 'no'));
        $this->assertNotNull(grant_vote($this->event, $m, $proxy, 5, 'yes'), 'cizí jednotka');
        $this->assertSame([$m => [2 => 'yes', 3 => 'no']], grant_my_votes($this->event, (int) $proxy['id']));
        $this->assertSame([4], inroom_my_units($this->event, $proxy));
        $res = motion_result(one('SELECT * FROM meeting_motions WHERE id = ?', [$m]), presence($this->event));
        $this->assertSame(['yes' => 1, 'no' => 1, 'abstain' => 1], $res['count']);
        $this->assertSame(['yes' => 1, 'no' => 1, 'abstain' => 0], $res['byMode']['grant']);
        $w = fn(int $u) => share_value((string) val('SELECT share FROM units WHERE id = ?', [$u]));
        $this->assertEqualsWithDelta($w(2) / ($w(2) + $w(3) + $w(4)) * 100, $res['yes'], 1e-9, 'váha podílu zastoupené jednotky');
        $this->assertStringContainsString('zmocněnci ze svého účtu pro 1, proti 1', hybrid_motion_split($res));
        $lines = array_column(votelog_protocol($this->event)[0]['lines'], null, 'mode');
        $this->assertSame('Zdeněk Zástupce', $lines['grant']['proxy']);
        $this->assertSame('zmocněnec hlasoval ze svého účtu', $lines['grant']['how']);
        $this->assertSame(['phone' => 3, 'voted' => 3], inroom_progress($this->event, $m));
    }

    public function testPrincipalCannotVoteForUnitRepresentedByProxy(): void
    {
        $owner = $this->user('Alena Vlastníková', [2]);
        $proxy = $this->user('Zdeněk Zástupce');
        $this->confirm('event', 2, $proxy);
        $this->present(2, 'proxy', true);
        $m = $this->motion();
        hybrid_live_set($this->event, $m, true);
        $this->assertSame([], inroom_my_units($this->event, $owner));
        $this->assertNotNull(inroom_vote($this->event, $m, $owner, 'yes'));
        $this->assertNotNull(grant_vote($this->event, $m, $owner, 2, 'yes'));
        // Po odvolání plné moci zmocněnec hlasovat nemůže a jednotka se vrací ke kartám.
        grant_revoke('event', $this->event, 2);
        $this->assertNotNull(grant_vote($this->event, $m, $proxy, 2, 'yes'));
        $this->assertSame([], inroom_phone_units($this->event));
    }

    public function testUnconfirmedProxyVotesByCard(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        $this->present(2, 'proxy', true, 'Zdeněk Zástupce');
        $m = $this->motion();
        hybrid_live_set($this->event, $m, true);
        $this->assertSame([], inroom_phone_units($this->event));
        $this->assertNotNull(grant_vote($this->event, $m, $proxy, 2, 'yes'));
        $res = motion_result(one('SELECT * FROM meeting_motions WHERE id = ?', [$m]), presence($this->event));
        $this->assertArrayNotHasKey('grant', $res['byMode']);
        $this->assertSame('Zdeněk Zástupce', $res['units'][2]['proxy'], 'jméno zmocněnce je v protokolu i u karty');
    }

    public function testProxyJoinsOnlineAndLeaves(): void
    {
        $owner = $this->user('Alena Vlastníková', [2, 4]);
        $proxy = $this->user('Zdeněk Zástupce', [], 'tenant');
        $this->assertNotNull(hybrid_join_error($this->event, $proxy), 'bez potvrzené plné moci se nepřipojí');
        $this->confirm('event', 2, $proxy);
        $this->confirm('event', 3, $proxy);
        $this->assertNull(hybrid_join_error($this->event, $proxy));
        $this->assertSame([2, 3], hybrid_join($this->event, $proxy, 'login', '127.0.0.1'));
        $this->assertTrue(hybrid_is_online($this->event, $proxy));
        $p = presence($this->event);
        $this->assertSame(2, $p['counts']['proxy']);
        $this->assertSame(0, $p['missingDocs'], 'plnou moc výbor viděl při potvrzení');
        $this->assertSame([4], hybrid_join($this->event, $owner, 'login', '127.0.0.1'), 'vlastník jen za jednotku, kterou nikdo nezastupuje');
        $m = $this->motion();
        hybrid_live_set($this->event, $m, true);
        $this->assertNull(grant_vote($this->event, $m, $proxy, 2, 'no'));
        $this->assertSame(['online' => 3, 'voted' => 1], array_slice(hybrid_live_progress($this->event, $m), 0, 2));
        $this->assertSame(['phone' => 0, 'voted' => 0], inroom_progress($this->event, $m), 'online zmocněnec není v sále');
        $this->assertSame(1, hybrid_leave($this->event, $owner));
        $this->assertTrue(hybrid_is_online($this->event, $proxy), 'odchod vlastníka zmocněnce neodhlásí');
        $this->assertTrue(grant_close_remote($this->event, 3), 'do sálu přišel vlastník');
        $this->assertSame(1, hybrid_leave($this->event, $proxy));
        $this->assertFalse(hybrid_is_online($this->event, $proxy));
        $this->assertSame(0, presence($this->event)['counts']['proxy']);
        $this->assertSame(['Zdeněk Zástupce'], array_values(array_unique(array_filter(array_column(hybrid_attendance_log($this->event), 'proxy_name')))));
    }

    public function testMissingProxyDocumentIsInMinutesAndProtocolNamesProxy(): void
    {
        $this->present(2, 'proxy', false, 'Zdeněk Zástupce');
        $m = $this->motion();
        $p = presence($this->event);
        $ev = one('SELECT * FROM events WHERE id = ?', [$this->event]);
        $this->loginAs('admin');
        $html = $this->view('admin/minutes', ['ev' => $ev, 'att' => $p, 'motions' => meeting_motions($this->event, $p), 'polls' => [], 'docs' => []]);
        $this->assertStringContainsString('Plná moc nebyla doložena u 1 zastoupené jednotky.', $html);
        $html = $this->view('admin/vote_protocol', ['ev' => $ev, 'h' => null, 'protocol' => votelog_protocol($this->event), 'p' => $p]);
        $this->assertStringContainsString('<strong>Zdeněk Zástupce</strong>', $html);
        q('UPDATE event_presence SET proxy_ok = 1 WHERE event_id = ?', [$this->event]);
        $p = presence($this->event);
        $this->assertStringNotContainsString('nebyla doložena', $this->view('admin/minutes', ['ev' => $ev, 'att' => $p, 'motions' => [], 'polls' => [], 'docs' => []]));
    }

    // ---------- Hlasování mimo zasedání ----------

    /** Nájemník sám nehlasuje, ale jako potvrzený zmocněnec ano: dostane lístek za zastoupenou jednotku, ne větu, že hlasovat nemůže. */
    public function testTenantWhoRepresentsOwnerGetsBallot(): void
    {
        $tenant = $this->user('Nora Nájemnice', [], 'tenant');
        q("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash('Zkouska-2027', PASSWORD_DEFAULT), $tenant['id']]);
        $_SESSION['uid'] = (int) $tenant['id'];
        $_SESSION['pv'] = pw_fingerprint((string) val('SELECT password_hash FROM users WHERE id = ?', [$tenant['id']]));
        user(true);
        $page = function (): string {
            $represents = grant_units_rows(grant_unit_ids('poll', $this->poll, (int) $_SESSION['uid']));
            return $this->view('poll', ['poll' => $this->pollRow(), 'state' => 'open', 'items' => all('SELECT * FROM poll_items WHERE poll_id = ?', [$this->poll]), 'mine' => [],
                'represents' => $represents, 'myVotes' => [], 'errors' => [], 'results' => poll_results($this->poll), 'showResults' => false]);
        };
        try {
            $this->assertStringContainsString('Jako nájemník hlasovat nemůžete', $page());
            $this->assertNull($this->confirm('poll', 2, $tenant));
            $html = $page();
            $this->assertStringNotContainsString('Jako nájemník hlasovat nemůžete', $html);
            $this->assertStringContainsString('Hlasujete v zastoupení, na základě plné moci.', $html);
            $this->assertStringContainsString('name="unit_id" value="2"', $html);
        } finally {
            unset($_SESSION['uid'], $_SESSION['pv']);
            user(true);
        }
    }

    public function testPollProxyVotesOnlyAfterBoardConfirms(): void
    {
        $owner = $this->user('Alena Vlastníková', [2]);
        $proxy = $this->user('Zdeněk Zástupce', [], 'tenant');
        $poll = $this->pollRow();
        $this->assertNull(grant_poll_request($poll, 2, 'Zdeněk Zástupce', (int) $owner['id']));
        $this->assertSame([], grant_unit_ids('poll', $this->poll, (int) $proxy['id']));
        $this->assertSame([], grant_vote_meta($poll, 2, (int) $proxy['id']));
        $this->assertNull($this->confirm('poll', 2, $proxy));
        $this->assertSame([$this->poll], array_map(fn($p) => (int) $p['id'], grant_polls_waiting((int) $proxy['id'])));
        $this->assertSame('stored', $this->vote($proxy, 2, 'no')['status']);
        $rec = rollam_records($this->poll)[0];
        $this->assertSame('Zdeněk Zástupce', $rec['voter_name']);
        $this->assertStringStartsWith('v zastoupení vlastníka ', $rec['note']);
        $this->assertStringContainsString('plné moci potvrzené výborem ' . cz_date(date('Y-m-d')), $rec['note']);
        $this->assertTrue(rollam_chain_check($this->poll)['ok']);
        $this->assertSame([], grant_polls_waiting((int) $proxy['id']));
        $this->assertSame('error', $this->vote($owner, 2)['status'], 'za jednotku se hlasuje jednou');
        $this->assertNotNull(grant_poll_request($poll, 2, 'Někdo Jiný', (int) $owner['id']), 'po odhlasování už zmocněnce změnit nejde');
    }

    public function testRevokedGrantStopsVoteWaitingForCode(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        rollam_set_method($this->poll, 'email');
        $this->confirm('poll', 2, $proxy);
        $b = $this->vote($proxy, 2);
        $this->assertSame('code', $b['status']);
        $mails = $this->mails();
        preg_match('/(\d{6})/', mb_decode_mimeheader(end($mails)['subject']), $c);
        grant_revoke('poll', $this->poll, 2);
        $r = rollam_confirm($b['pending'], (int) $proxy['id'], $c[1]);
        $this->assertFalse($r['ok']);
        $this->assertSame([], rollam_unit_votes($this->poll, 2));
        // S platnou plnou mocí kód hlas uloží a v záznamu je, za koho.
        q('UPDATE rollam_pending SET sent_at = ? WHERE poll_id = ?', [date('Y-m-d H:i:s', time() - 120), $this->poll]);
        $this->confirm('poll', 2, $proxy);
        $b = $this->vote($proxy, 2);
        $mails = $this->mails();
        preg_match('/(\d{6})/', mb_decode_mimeheader(end($mails)['subject']), $c);
        $this->assertTrue(rollam_confirm($b['pending'], (int) $proxy['id'], $c[1])['ok']);
        $this->assertStringStartsWith('v zastoupení vlastníka', rollam_records($this->poll)[0]['note']);
    }

    public function testNewNameOrFileNeedsNewConfirmation(): void
    {
        $owner = $this->user('Alena Vlastníková', [2]);
        $proxy = $this->user('Zdeněk Zástupce');
        $this->confirm('poll', 2, $proxy);
        $this->assertNull(grant_poll_request($this->pollRow(), 2, 'Někdo Jiný', (int) $owner['id']));
        $this->assertSame('waiting', grant_get('poll', $this->poll, 2)['status']);
        $this->confirm('poll', 2, $proxy);
        grant_poll_file($this->poll, 2, [str_repeat('a', 32) . '.pdf', 'pm.pdf']);
        $this->assertSame([], grant_unit_ids('poll', $this->poll, (int) $proxy['id']));
        $this->assertSame('pm.pdf', grant_get('poll', $this->poll, 2)['file_name']);
    }

    public function testBankIdOfProxyMustMatchOwnAccountNotOwner(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        $unit = ['owner_note' => 'Alena Vlastníková'] + one('SELECT * FROM units WHERE id = 2');
        $person = fn(string $g, string $f) => ['sub' => $g . $f, 'given_name' => $g, 'family_name' => $f, 'birthdate' => ''];
        $this->assertNotNull(rollam_identity_check($proxy, $unit, $person('Alena', 'Vlastníková')), 'na účtu zmocněnce se neověřuje vlastník');
        $this->assertNull(rollam_identity_check($proxy, $unit, $person('Zdeněk', 'Zástupce')));
    }

    public function testPaperBallotSignedByProxy(): void
    {
        $in = ['unit_id' => 2, 'choice' => [$this->items[0] => 'yes'], 'signed_on' => date('Y-m-d'), 'received_on' => date('Y-m-d'), 'note' => 'schránka', 'proxy_name' => 'Zdeněk Zástupce'];
        $this->assertIsArray(rollam_paper_vote($this->pollRow(), $in, $this->admin()), 'bez potvrzení, že výbor plnou moc viděl');
        $this->assertIsInt(rollam_paper_vote($this->pollRow(), $in + ['proxy_ok' => true], $this->admin(), null, [str_repeat('b', 32) . '.pdf', 'pm.pdf']));
        $rec = rollam_records($this->poll)[0];
        $this->assertSame('Zdeněk Zástupce', $rec['voter_name']);
        $this->assertSame('vlastnoruční podpis zmocněnce na lístku', $rec['verified']);
        $this->assertStringContainsString('předložené plné moci; schránka', $rec['note']);
        $this->assertSame('pm.pdf', grant_get('poll', $this->poll, 2)['file_name']);
        $this->assertStringContainsString('Zdeněk Zástupce', $this->view('ext/rollam/protocol', rollam_protocol($this->poll)));
    }

    public function testNoProxyForPollsTiedToAssembly(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        q('UPDATE polls SET event_id = ? WHERE id = ?', [$this->event, $this->poll]);
        $this->assertNotNull($this->confirm('poll', 2, $proxy));
        $this->assertSame([], grant_vote_meta($this->pollRow(), 2, (int) $proxy['id']));
    }

    /** Stažení údajů: vlastník najde svou plnou moc, výbor (který je zapisuje za ostatní) cizí jména ve svém souboru nemá. */
    public function testPersonalDataExportOmitsProxiesEnteredForOthers(): void
    {
        $owner = $this->user('Alena Vlastníková', [2]);
        $proxy = $this->user('Zdeněk Zástupce');
        $board = $this->user('Výbor Zapisující');
        $this->assertNull(grant_poll_request(one('SELECT * FROM polls WHERE id = ?', [$this->poll]), 2, 'Zdeněk Zástupce', (int) $owner['id']));
        $this->assertNull(grant_confirm('event', $this->event, 3, (int) $proxy['id'], 'Zdeněk Zástupce', $board));
        $this->assertCount(1, gdpr_export((int) $owner['id'])['plné moci u hlasování']);
        $this->assertCount(1, gdpr_export((int) $proxy['id'])['plné moci u hlasování']);
        $this->assertSame([], gdpr_export((int) $board['id'])['plné moci u hlasování']);
    }

    public function testCleanupRemovesGrantsAndFiles(): void
    {
        $proxy = $this->user('Zdeněk Zástupce');
        $this->confirm('poll', 2, $proxy);
        $file = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $file, 'x');
        grant_poll_file($this->poll, 2, [$file, 'pm.pdf'], true);
        $this->assertNotSame([], grant_unit_ids('poll', $this->poll, (int) $proxy['id']));
        grant_cleanup('poll', $this->poll);
        $this->assertFileDoesNotExist(UPLOAD_DIR . '/' . $file);
        $this->assertSame([], grant_list('poll', $this->poll));
    }
}
