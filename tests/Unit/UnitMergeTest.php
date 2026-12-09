<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Sloučení jednotek pro hlasování (app/ext/shromazdeni_lib.php): byt a garáž téhož vlastníka mají na shromáždění
 * jeden řádek prezence se součtem podílů, jeden hlas, jednu kartu a jeden hlasovací lístek.
 */
final class UnitMergeTest extends TestCase
{
    private array $events = [];
    private array $saved = [];
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('presence')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
        assembly_ready();
        hybrid_ready();
        q('DELETE FROM meeting_unit_merge');
    }

    protected function tearDown(): void
    {
        foreach ($this->events as $id) {
            foreach (['event_presence', 'meeting_inroom'] as $t) {
                q("DELETE FROM $t WHERE event_id = ?", [$id]);
            }
            foreach (all('SELECT id FROM meeting_motions WHERE event_id = ?', [$id]) as $m) {
                q('DELETE FROM meeting_votes WHERE motion_id = ?', [$m['id']]);
            }
            q('DELETE FROM meeting_motions WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        foreach ($this->saved as $id => $u) {
            q('UPDATE units SET share = ?, owner_note = ?, kind = ? WHERE id = ?', [$u['share'], $u['owner_note'], $u['kind'], $id]);
        }
        foreach ($this->users as $id) {
            q('DELETE FROM user_units WHERE user_id = ?', [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q('DELETE FROM meeting_unit_merge');
        q('DELETE FROM meeting_card_groups');
        $this->events = $this->saved = $this->users = [];
        parent::tearDown();
    }

    /** Tři jednotky s danými údaji, ostatní 1/100 a bez vlastníka z katastru. */
    private function units(array $set): array
    {
        $ids = array_map(fn($u) => (int) $u['id'], all_units());
        foreach (all_units() as $u) {
            $this->saved[(int) $u['id']] ??= $u;
            q("UPDATE units SET share = '1/100', owner_note = '' WHERE id = ?", [$u['id']]);
        }
        $out = [];
        foreach (array_values($set) as $i => [$share, $owner, $kind]) {
            q('UPDATE units SET share = ?, owner_note = ?, kind = ? WHERE id = ?', [$share, $owner, $kind, $ids[$i]]);
            $out[] = $ids[$i];
        }
        q('DELETE FROM meeting_card_groups');
        return $out;
    }

    private function assembly(): int
    {
        q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program, kind) VALUES (?,?,?,?,?,1,?,?)',
            ['Shromáždění test ' . uniqid(), date('Y-m-d'), '18:00', 'Sušárna', '', '', ASSEMBLY_KIND]);
        return $this->events[] = (int) db()->lastInsertId();
    }

    public function testShareSum(): void
    {
        $this->assertSame('153/2500', share_sum(['141/2500', '12/2500']));
        $this->assertSame('3/10', share_sum(['1/5', '1/10']));
        $this->assertSame('7/100', share_sum(['7/100']));
        $this->assertSame('30%', share_sum(['1/5', '10 %']));
    }

    public function testMergeValidation(): void
    {
        [$byt, $garaz, $jiny] = $this->units([['10/100', 'Novák Petr', 'byt'], ['1/100', 'Novák Petr', 'garaz'], ['5/100', 'Svobodová Eva', 'byt']]);
        $this->assertNotNull(unit_merge_add($byt, $byt), 'sama se sebou ne');
        $this->assertNull(unit_merge_add($garaz, $byt));
        $this->assertSame([$garaz => $byt], unit_merge_map());
        $this->assertNotNull(unit_merge_add($jiny, $garaz), 'připojená jednotka nemůže být hlavní');
        $this->assertNotNull(unit_merge_add($byt, $jiny), 'hlavní jednotka se nepřipojuje k jiné');

        // Během shromáždění (prezence a neuzavřený návrh) se sloučení měnit nesmí.
        $id = $this->assembly();
        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,'self','',0,1,?)", [$id, $byt, date('Y-m-d H:i:s')]);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,?,'half',1,'open','')", [$id, 'Návrh']);
        $this->assertTrue(unit_merge_locked());
        $this->assertNotNull(unit_merge_remove($garaz));
        $this->assertSame([$garaz => $byt], unit_merge_map());
        q("UPDATE meeting_motions SET status = 'closed' WHERE event_id = ?", [$id]);
        $this->assertFalse(unit_merge_locked());
        $this->assertNull(unit_merge_remove($garaz));
        $this->assertSame([], unit_merge_map());
    }

    public function testSuggestByOwnerFromCadastre(): void
    {
        [$byt, $garaz] = $this->units([['10/100', 'Novák  Petr', 'byt'], ['1/100', 'novák petr', 'garaz'], ['5/100', 'Svobodová Eva', 'byt']]);
        $s = unit_merge_suggest();
        $this->assertCount(1, $s);
        $this->assertSame($byt, (int) $s[0]['primary']['id'], 'hlavní je byt');
        $this->assertSame([$garaz], array_map(fn($u) => (int) $u['id'], $s[0]['units']));
        unit_merge_add($garaz, $byt);
        $this->assertSame([], unit_merge_suggest(), 'sloučené už se nenavrhují');
    }

    public function testPresenceAndVoteCountMergedUnitsOnce(): void
    {
        [$byt, $garaz, $jiny] = $this->units([['10/100', 'Novák Petr', 'byt'], ['2/100', 'Novák Petr', 'garaz'], ['5/100', 'Svobodová Eva', 'byt']]);
        $id = $this->assembly();
        $before = presence($id);
        unit_merge_add($garaz, $byt);
        $p = presence($id);
        $this->assertCount(count($before['rows']) - 1, $p['rows'], 'garáž nemá vlastní řádek');
        $row = array_values(array_filter($p['rows'], fn($r) => (int) $r['id'] === $byt))[0];
        $this->assertSame('12/100', $row['share']);
        $this->assertSame('10/100', $row['share_own']);
        $this->assertStringContainsString(' + garáž ', voter_name($row));
        $this->assertEqualsWithDelta($before['total'] ?? 0, $p['total'] ?? 0, 1e-9, 'celkový počet hlasů se nemění');

        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,'self','',0,1,?)", [$id, $byt, date('Y-m-d H:i:s')]);
        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,'self','',0,1,?)", [$id, $jiny, date('Y-m-d H:i:s')]);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,?,'half',1,'open','')", [$id, 'Návrh']);
        $m = one('SELECT * FROM meeting_motions WHERE id = ?', [(int) db()->lastInsertId()]);
        q("INSERT INTO meeting_votes (motion_id, unit_id, choice) VALUES (?,?,'yes')", [$m['id'], $byt]);
        q("INSERT INTO meeting_votes (motion_id, unit_id, choice) VALUES (?,?,'no')", [$m['id'], $jiny]);
        $r = motion_result($m, presence($id));
        // Přítomno 12 + 5 = 17; pro 12 (byt i garáž jedním hlasem), proti 5.
        $this->assertEqualsWithDelta(12 / 17 * 100, $r['yes'], 1e-6);
        $this->assertSame(1, $r['count']['yes']);
    }

    public function testCardGroupsAndOwnerUnitsUseMergedShare(): void
    {
        [$byt, $garaz] = $this->units([['10/100', 'Novák Petr', 'byt'], ['2/100', 'Novák Petr', 'garaz']]);
        unit_merge_add($garaz, $byt);
        $voting = voting_units();
        $this->assertNotContains($garaz, array_map(fn($u) => (int) $u['id'], $voting));
        $groups = card_unit_groups();
        $this->assertArrayNotHasKey($garaz, $groups, 'garáž nemá vlastní kartu');
        $this->assertSame([$byt], unit_vote_ids([$garaz]));
        $this->assertSame([$byt], unit_vote_ids([$byt, $garaz]));

        q('INSERT INTO users (email, name, password_hash, role, kind) VALUES (?,?,?,?,?)', ['m' . bin2hex(random_bytes(5)) . '@example.cz', 'Vlastník Garáže', 'x', 'resident', 'owner']);
        $uid = $this->users[] = (int) db()->lastInsertId();
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$uid, $garaz]);
        $user = one('SELECT * FROM users WHERE id = ?', [$uid]);
        $this->assertSame([$byt], array_map(fn($u) => (int) $u['id'], hybrid_user_units($user)), 'vlastník garáže hlasuje online za sloučený byt');
    }

    public function testMergePageRenders(): void
    {
        [$byt, $garaz] = $this->units([['10/100', 'Novák Petr', 'byt'], ['2/100', 'Novák Petr', 'garaz']]);
        $html = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/shromazdeni/merge.php');
        $this->assertStringContainsString('csrf_field()', $html);
        $GLOBALS['PATH'] = '/admin/shromazdeni/slouceni';
        ob_start();
        render('ext/shromazdeni/merge', ['title' => 'Sloučení jednotek pro hlasování', 'voters' => [], 'units' => all_units(), 'map' => [],
            'suggest' => unit_merge_suggest(), 'locked' => false, 'errors' => []]);
        $out = (string) ob_get_clean();
        unset($GLOBALS['PATH']);
        $this->assertStringContainsString('Návrhy podle vlastníků', $out);
        $this->assertStringContainsString('value="' . $byt . '"', $out);
    }
}
