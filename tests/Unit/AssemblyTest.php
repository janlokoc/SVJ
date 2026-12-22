<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/**
 * Shromáždění jako samostatná část webu (app/ext/shromazdeni_lib.php, app/ext/routes_shromazdeni.php): označení shromáždění
 * v events.kind a převod dosavadních, program po bodech, skupiny hlasovacích karet podle podílů, kontrola počtů karet,
 * výsledek při hlasování kartami, mobilem v sále i jmenovitě, obrazovky v administraci a pro obyvatele, dosavadní adresy.
 */
final class AssemblyTest extends TestCase
{
    private array $events = [];
    private array $shares = [];
    private array $users = [];
    private static array $routes = [];

    public static function setUpBeforeClass(): void
    {
        $collect = function (string $method, string $pattern, callable $handler): void {
            self::$routes[$method . ' ' . $pattern] = $handler;
        };
        $route = function (): void {};
        if (!function_exists('presence')) {
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
        if (!function_exists('help_visible')) {
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        if (!function_exists('member_event_page')) {
            require_once dirname(__DIR__, 2) . '/app/routes_member.php';
        }
        $route = $collect;
        require dirname(__DIR__, 2) . '/app/ext/routes_shromazdeni.php';
        // Prezence na místě (dosavadní adresa /admin/terminy/{id}/prezence-na-miste): funkce souboru už jsou načtené,
        // proto se z něj vezme jen zápis trasy.
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_presence.php');
        $start = strpos($src, "\$route('GET', '/admin/terminy/(\\d+)/prezence-na-miste'");
        $code = substr($src, $start, strpos($src, "\n});", $start) + 4 - $start);
        eval('$route = $collect; ' . $code);
    }

    protected function setUp(): void
    {
        parent::setUp();
        assembly_ready();
        hybrid_ready();
        votelog_ready();
        $GLOBALS['METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        foreach ($this->events as $id) {
            foreach (['event_presence', 'meeting_inroom', 'meeting_meta', 'meeting_points', 'event_rsvp'] as $t) {
                q("DELETE FROM $t WHERE event_id = ?", [$id]);
            }
            foreach (all('SELECT id FROM meeting_motions WHERE event_id = ?', [$id]) as $m) {
                q('DELETE FROM meeting_votes WHERE motion_id = ?', [$m['id']]);
                q('DELETE FROM meeting_card_tally WHERE motion_id = ?', [$m['id']]);
                q('DELETE FROM hybrid_live WHERE motion_id = ?', [$m['id']]);
            }
            q('DELETE FROM meeting_motions WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        foreach ($this->shares as $id => $share) {
            q('UPDATE units SET share = ? WHERE id = ?', [$share, $id]);
        }
        foreach ($this->users as $id) {
            q('DELETE FROM user_units WHERE user_id = ?', [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q('DELETE FROM meeting_card_groups');
        $this->events = $this->shares = $this->users = [];
        unset($GLOBALS['PATH']);
        parent::tearDown();
    }

    private function assembly(int $dayOffset = 0, string $program = ''): int
    {
        q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program, kind) VALUES (?,?,?,?,?,1,?,?)',
            ['Shromáždění test ' . uniqid(), date('Y-m-d', strtotime(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' day')), '18:00', 'Sušárna', '', $program, ASSEMBLY_KIND]);
        return $this->events[] = (int) db()->lastInsertId();
    }

    /** Podíly jednotek pro test: vybrané jednotky dostanou dané podíly, ostatní 1/1000 (dům je pak usnášeníschopný). */
    private function shares(array $byUnit): void
    {
        foreach (all_units() as $u) {
            $this->shares[(int) $u['id']] ??= (string) $u['share'];
            q('UPDATE units SET share = ? WHERE id = ?', [$byUnit[(int) $u['id']] ?? '1/1000', $u['id']]);
        }
        q('DELETE FROM meeting_card_groups');
    }

    private function present(int $eventId, int $unitId, string $mode = 'self', bool $phone = false): void
    {
        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,?,'',0,1,?)", [$eventId, $unitId, $mode, date('Y-m-d H:i:s')]);
        inroom_set($eventId, $unitId, $phone);
    }

    private function motion(int $eventId, string $majority = 'half'): array
    {
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,?,?,1,'open','')", [$eventId, 'Návrh ' . uniqid(), $majority]);
        return one('SELECT * FROM meeting_motions WHERE id = ?', [(int) db()->lastInsertId()]);
    }

    private function owner(array $unitIds): array
    {
        q('INSERT INTO users (email, name, password_hash, role, kind) VALUES (?,?,?,?,?)', ['s' . bin2hex(random_bytes(5)) . '@example.cz', 'Vlastník Mobil', 'x', 'resident', 'owner']);
        $id = $this->users[] = (int) db()->lastInsertId();
        foreach ($unitIds as $u) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $u]);
        }
        return one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function page(string $key, array $args = [], string $path = '/admin'): string
    {
        $GLOBALS['PATH'] = $path;
        ob_start();
        (self::$routes[$key])(...$args);
        return (string) ob_get_clean();
    }

    // ---------- Druh termínu a převod ----------

    public function testReadyMarksExistingAssembliesOnce(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("CREATE TABLE events (id INTEGER PRIMARY KEY, title TEXT NOT NULL DEFAULT '', rsvp INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec('CREATE TABLE meeting_motions (id INTEGER PRIMARY KEY, event_id INTEGER)');
        $pdo->exec('CREATE TABLE event_presence (event_id INTEGER, unit_id INTEGER)');
        $pdo->exec('CREATE TABLE polls (id INTEGER PRIMARY KEY, event_id INTEGER)');
        $pdo->exec("INSERT INTO events (id, title, rsvp) VALUES (1, 'Úklid sklepa', 0), (2, 'Výroční schůze', 1), (3, 'Řádné shromáždění vlastníků', 0),
            (4, 'Hlasování o oknech', 0), (5, 'Prezence bez přihlášek', 0), (6, 'Per rollam k termínu', 0), (7, 'Odečty vodoměrů', 0)");
        $pdo->exec('INSERT INTO meeting_motions (event_id) VALUES (4)');
        $pdo->exec('INSERT INTO event_presence (event_id, unit_id) VALUES (5, 1)');
        $pdo->exec('INSERT INTO polls (event_id) VALUES (6)');
        assembly_ready($pdo);
        $kinds = $pdo->query('SELECT id, kind FROM events ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame(['1' => '', '2' => 'shromazdeni', '3' => 'shromazdeni', '4' => 'shromazdeni', '5' => 'shromazdeni', '6' => 'shromazdeni', '7' => ''], array_map('strval', $kinds + []));
        foreach (['meeting_meta', 'meeting_points', 'meeting_card_groups', 'meeting_card_tally', 'meeting_inroom'] as $t) {
            $this->assertNotFalse($pdo->query("SELECT 1 FROM sqlite_master WHERE name = '$t'")->fetchColumn(), $t);
        }
        // Druhé zavolání (nové spojení) už nic nepřevádí – ručně změněný druh zůstane.
        $pdo->exec("UPDATE events SET kind = '' WHERE id = 2");
        assembly_ready($pdo);
        $this->assertSame('', $pdo->query('SELECT kind FROM events WHERE id = 2')->fetchColumn());
    }

    public function testKindListAndEventPath(): void
    {
        $a = $this->assembly(5);
        $past = $this->assembly(-30);
        q("INSERT INTO events (title, event_date, rsvp, kind) VALUES ('Úklid', ?, 0, '')", [date('Y-m-d', strtotime('+3 days'))]);
        $plain = $this->events[] = (int) db()->lastInsertId();
        $this->assertTrue(assembly_is($a));
        $this->assertFalse(assembly_is($plain));
        $this->assertSame('/shromazdeni/' . $a, assembly_event_path($a));
        $this->assertSame('/terminy/' . $plain, assembly_event_path($plain));
        $l = assembly_list();
        $this->assertContains($a, array_map('intval', array_column($l['upcoming'], 'id')));
        $this->assertContains($past, array_map('intval', array_column($l['past'], 'id')));
        $this->assertNotContains($plain, array_map('intval', array_column([...$l['upcoming'], ...$l['past']], 'id')));
        assembly_set_kind($plain, true);
        $this->assertTrue(assembly_is($plain));
    }

    public function testNoticeDeadlineFromMailingOrPosting(): void
    {
        $id = $this->assembly(20);
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $n = assembly_notice($ev, [], ['notice_date' => '']);
        $this->assertNull($n['ok']);
        $this->assertSame(date('Y-m-d', strtotime('+5 days')), $n['deadline'], '15 dní přede dnem konání');
        $this->assertTrue(assembly_notice($ev, [['sent_at' => date('Y-m-d H:i:s')]], ['notice_date' => ''])['ok'], 'rozesláno 20 dní předem');
        $late = assembly_notice($ev, [], ['notice_date' => date('Y-m-d', strtotime('+10 days'))]);
        $this->assertFalse($late['ok']);
        $this->assertSame(10, $late['days']);
        $this->assertNotNull(assembly_meta_save($id, '2026-13-45', ''), 'neplatné datum');
        $this->assertNull(assembly_meta_save($id, date('Y-m-d'), 'nástěnka'));
        $this->assertSame('nástěnka', assembly_meta($id)['notice_how']);
        $this->assertSame('na-miste', assembly_current_step(['event_date' => date('Y-m-d')]));
        $this->assertSame('po', assembly_current_step(['event_date' => '2000-01-01']));
        $this->assertSame('svolani', assembly_current_step(['event_date' => date('Y-m-d', strtotime('+40 days'))]));
    }

    // ---------- Program po bodech ----------

    public function testTextProgramIsConvertedToPoints(): void
    {
        $id = $this->assembly(10, "- Zahájení shromáždění\n- Schválení účetní závěrky za rok 2026\nPodklady jsou v Dokumentech.\nSchvaluje se účetní závěrka za rok 2026.\n- Diskuze");
        $pts = assembly_points($id);
        $this->assertSame(['Zahájení shromáždění', 'Schválení účetní závěrky za rok 2026', 'Diskuze'], array_column($pts, 'title'));
        $this->assertSame([0, 1, 0], array_column($pts, 'vote'), 'hlasování jako výchozí návrh podle program_points()');
        $this->assertSame('Podklady jsou v Dokumentech.', $pts[1]['body']);
        $this->assertSame('Schvaluje se účetní závěrka za rok 2026.', $pts[1]['motion']);
        $this->assertCount(3, assembly_points($id), 'převádí se jen jednou');
        // Kandidáti na návrhy a podklady k tisku berou body, o kterých se hlasuje, se zněním návrhu usnesení.
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $this->assertSame([['Schvaluje se účetní závěrka za rok 2026.', true, 'half']], array_values(array_filter(meeting_program_candidates($ev), fn($c) => $c[1])));
        $this->assertSame([['Schvaluje se účetní závěrka za rok 2026.', '']], meeting_pack_motions($ev));
    }

    public function testPointsSaveComposesProgramText(): void
    {
        $id = $this->assembly(10);
        [$errors, $n] = assembly_points_save($id, ['title' => ['Volba výboru', '', 'Zahájení'], 'vote' => [0 => '1'], 'body' => ['Kandidáti jsou na nástěnce.', '', ''],
            'motion' => ['Shromáždění volí členy výboru.', '', ''], 'majority' => ['two_thirds', 'half', 'half'], 'order' => ['2', '', '1']]);
        $this->assertSame([], $errors);
        $this->assertSame(2, $n, 'prázdný řádek se vynechá');
        $pts = assembly_points($id);
        $this->assertSame(['Zahájení', 'Volba výboru'], array_column($pts, 'title'), 'pořadí podle čísla');
        $this->assertSame('two_thirds', $pts[1]['majority']);
        $this->assertSame("- Zahájení\n- Volba výboru\nKandidáti jsou na nástěnce.\nNávrh usnesení: Shromáždění volí členy výboru.", (string) val('SELECT program FROM events WHERE id = ?', [$id]));
        // Pozvánka e-mailem (předvyplněná zpráva) obsahuje program po bodech.
        $this->assertStringContainsString('"\\n\\nProgram:\\n" . assembly_points_text($pts)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php'));
        [$errors] = assembly_points_save($id, ['title' => [''], 'body' => ['text bez názvu']]);
        $this->assertNotEmpty($errors);
        $this->assertCount(2, assembly_points($id), 'při chybě se nic nezmění');
    }

    // ---------- Skupiny karet ----------

    public function testGroupsProposedFromShares(): void
    {
        $units = [['id' => 1, 'share' => '141/2500'], ['id' => 2, 'share' => '282/5000'], ['id' => 3, 'share' => '100/2500'], ['id' => 4, 'share' => '141/2500'], ['id' => 5, 'share' => '']];
        $g = card_groups_propose($units);
        $this->assertSame(['0', '0.04', '0.0564'], array_map('strval', array_keys($g)), 'stejný podíl = jedna skupina, od nejmenšího');
        $this->assertSame(['A', 'B', 'C'], array_column($g, 'label'));
        $this->assertCount(3, array_unique(array_column($g, 'color')));
        $this->assertSame('A2', card_letter(26));
        $this->assertSame('card-c-e9c400', card_color_class('#e9c400'));
        $this->assertSame('card-c-7d8590', card_color_class('#123456'), 'neznámá barva → šedá');
    }

    public function testGroupsSyncKeepsNamesAndRejectsDuplicates(): void
    {
        $u = all_units();
        $this->shares([(int) $u[0]['id'] => '7/100', (int) $u[1]['id'] => '7/100']);
        $groups = card_groups();
        $seven = array_values(array_filter($groups, fn($g) => $g['share'] === '7/100'))[0];
        $this->assertCount(2, $seven['units']);
        $other = array_values(array_filter($groups, fn($g) => $g['share'] !== '7/100'))[0];
        $this->assertNotNull(card_groups_save([$seven['id'] => 'Velké', $other['id'] => 'velké'], []), 'stejný název dvakrát');
        $this->assertNull(card_groups_save([$seven['id'] => 'Velké'], [$seven['id'] => '#2a9d3f']));
        // Nový podíl dostane novou skupinu, dosavadní název a barva zůstanou.
        q('UPDATE units SET share = ? WHERE id = ?', ['9/100', $u[2]['id']]);
        card_groups_sync();
        $groups = card_groups();
        $this->assertSame('Velké', $groups[$seven['id']]['label']);
        $this->assertSame('#2a9d3f', $groups[$seven['id']]['color']);
        $this->assertCount(1, array_filter($groups, fn($g) => $g['share'] === '9/100'));
        $this->assertSame((int) $seven['id'], card_unit_groups()[(int) $u[0]['id']]['id']);
    }

    // ---------- Počty karet a výsledek ----------

    public function testCountValidation(): void
    {
        $voters = [5 => ['n' => 3, 'label' => 'A'], 6 => ['n' => 0, 'label' => 'B']];
        $this->assertSame([], card_tally_errors([5 => ['yes' => '2', 'no' => '1', 'abstain' => '0']], $voters));
        $this->assertSame([], card_tally_errors([5 => ['yes' => '', 'no' => '', 'abstain' => '']], $voters), 'prázdné = 0');
        $this->assertStringContainsString('Skupina A: zvednutých karet (4)', card_tally_errors([5 => ['yes' => '2', 'no' => '2', 'abstain' => '0']], $voters)[0]);
        $this->assertStringContainsString('celá čísla', card_tally_errors([5 => ['yes' => '-1', 'no' => '0', 'abstain' => '0']], $voters)[0]);
        $this->assertNotEmpty(card_tally_errors([6 => ['yes' => '1', 'no' => '0', 'abstain' => '0']], $voters), 'skupina bez karet v sále');
    }

    /** Karty po skupinách + mobil v sále: váhy podle podílů, zbytek karet „nehlasoval“ = zdržel se, mobil se do karet nepočítá. */
    public function testWeightedResultWithCardsAndPhone(): void
    {
        $u = array_map(fn($x) => (int) $x['id'], all_units());
        [$a1, $a2, $b1, $b2, $b3, $ph] = array_slice($u, 0, 6);
        $this->shares([$a1 => '1/100', $a2 => '1/100', $b1 => '3/100', $b2 => '3/100', $b3 => '3/100', $ph => '5/100']);
        $id = $this->assembly(0);
        $this->present($id, $a1);
        $this->present($id, $a2, 'proxy');
        foreach ([$b1, $b2, $b3] as $b) {
            $this->present($id, $b);
        }
        $this->present($id, $ph, 'self', true);
        $m = $this->motion($id);
        $p = presence($id);
        $this->assertTrue($p['quorate']);
        $voters = card_voters($id, $p);
        $ga = card_unit_groups()[$a1]['id'];
        $gb = card_unit_groups()[$b1]['id'];
        $this->assertSame(2, $voters[$ga]['n'], 'osobně i zmocněnec zvedají kartu');
        $this->assertSame(3, $voters[$gb]['n']);
        $this->assertSame(0, $voters[card_unit_groups()[$ph]['id']]['n'], 'kdo hlasuje mobilem, kartu nezvedá');

        // Mobilem hlasuje vlastník přihlášený na webu, jen u návrhu puštěného k hlasování.
        $owner = $this->owner([$ph]);
        $this->assertNotNull(inroom_vote($id, (int) $m['id'], $owner, 'no'), 'hlasování ještě nebylo puštěno');
        $this->assertSame(['ok', 'Návrh je puštěný na mobily. Vlastníci ho uvidí na stránce shromáždění do několika sekund.'], assembly_voting_action($id, (int) $m['id'], 'phone-on', ['seconds' => '60'], 1));
        $this->assertNull(inroom_vote($id, (int) $m['id'], $owner, 'no'));
        // Prezenční shromáždění bez videohovoru: hlasování mobilem v sále nepotřebuje online ani hybridní formu.
        $this->assertFalse(function_exists('hybrid_remote') && hybrid_remote($id), 'prezenční forma, nikdo na dálku');
        $this->assertStringContainsString('Prezenční s hlasováním mobilem', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/hybrid/_event_fields.php'), 'formulář to výboru vysvětlí');
        $this->assertSame([(int) $m['id'] => 'no'], inroom_my_votes($id, $owner));
        $this->assertNotNull(inroom_vote($id, (int) $m['id'], $this->owner([$b1]), 'yes'), 'kdo hlasuje kartou, mobilem nehlasuje');

        assembly_voting_action($id, (int) $m['id'], 'cards-on', [], 1);
        $this->assertSame([], card_tally((int) $m['id']), 'karty zapnuté, zatím bez počtů');
        $this->assertSame(['error', 'Skupina ' . $voters[$ga]['label'] . ': zvednutých karet (3) je víc, než kolik je v sále karet této skupiny (2). Přepočítejte je, nebo opravte prezenci.'],
            assembly_voting_action($id, (int) $m['id'], 'cards-save', ['c' => [$ga => ['yes' => 2, 'no' => 1, 'abstain' => 0]]], 1));
        $this->assertSame('ok', assembly_voting_action($id, (int) $m['id'], 'cards-save', ['c' => [$ga => ['yes' => '1', 'no' => '1', 'abstain' => '0'], $gb => ['yes' => '2', 'no' => '0', 'abstain' => '0']]], 1)[0]);

        $r = motion_result($m, presence($id));
        // Přítomno 1+1+3+3+3+5 = 16; pro 1·1 + 2·3 = 7, proti 1·1 + 5 (mobil) = 6, zdržel se 1 nezvednutá karta skupiny B = 3.
        $this->assertEqualsWithDelta(7 / 16 * 100, $r['yes'], 1e-6);
        $this->assertEqualsWithDelta(6 / 16 * 100, $r['no'], 1e-6);
        $this->assertEqualsWithDelta(3 / 16 * 100, $r['abstain'], 1e-6);
        $this->assertSame(['yes' => 3, 'no' => 2, 'abstain' => 1], $r['count']);
        $this->assertSame(['yes' => 3, 'no' => 1, 'abstain' => 0, 'none' => 1], $r['byMode']['cards']);
        $this->assertSame(['yes' => 0, 'no' => 1, 'abstain' => 0], $r['byMode']['phone']);
        $this->assertFalse($r['passed'], '43,75 % není nadpoloviční většina');
        $this->assertSame('card', $r['units'][$b1]['choice']);
        $this->assertSame('phone', $r['units'][$ph]['via']);
        $this->assertSame(1, $r['cards'][$gb]['none']);
        $split = hybrid_motion_split($r);
        $this->assertStringContainsString('kartami po skupinách pro 3, proti 1, zdrželo se 0, nehlasovalo 1', $split);
        $this->assertStringContainsString('mobilem v sále pro 0, proti 1', $split);
        $lines = assembly_cards_lines($r);
        $this->assertStringContainsString('Skupina ' . $voters[$gb]['label'] . ' (podíl 3/100, karet v sále 3): pro 2, proti 0, zdržel se 0, nehlasoval 1.', implode(' ', $lines));

        // Další karta pro → 10/16 = 62,5 % → přijato.
        assembly_voting_action($id, (int) $m['id'], 'cards-save', ['c' => [$ga => ['yes' => '1', 'no' => '1', 'abstain' => '0'], $gb => ['yes' => '3', 'no' => '0', 'abstain' => '0']]], 1);
        $r = motion_result($m, presence($id));
        $this->assertEqualsWithDelta(62.5, $r['yes'], 1e-6);
        $this->assertTrue($r['passed']);

        // Zmocněnec odešel: počty skupiny A už nesedí → výsledek neplatí, dokud se nepřepočítají.
        q('DELETE FROM event_presence WHERE event_id = ? AND unit_id = ?', [$id, $a2]);
        $r = motion_result($m, presence($id));
        $this->assertSame([$voters[$ga]['label']], $r['cardsOver']);
        $this->assertFalse($r['passed']);
        $this->assertStringStartsWith('Počty karet nesedí', motion_verdict($r));

        // Zpět na jmenovité hlasování: počty se smažou, hlas mobilem zůstává.
        assembly_voting_action($id, (int) $m['id'], 'cards-off', [], 1);
        $this->assertNull(card_tally((int) $m['id']));
        $r = motion_result($m, presence($id));
        $this->assertArrayNotHasKey('cards', $r);
        $this->assertSame('no', $r['units'][$ph]['choice']);
        // Protokol hlasování uvádí způsob.
        $lines = array_column(votelog_protocol($id)[0]['lines'], 'how', 'mode');
        $this->assertSame('hlasoval(a) mobilem v sále', $lines['phone']);
    }

    /** Bez karet a mobilů zůstává výsledek stejný jako dřív (jmenovité hlasování, rozpad site/online). */
    public function testNamedVotingUnchanged(): void
    {
        $u = array_map(fn($x) => (int) $x['id'], all_units());
        $this->shares([$u[0] => '1/10', $u[1] => '1/10']);
        $id = $this->assembly(0);
        $this->present($id, $u[0]);
        $this->present($id, $u[1]);
        $m = $this->motion($id);
        q("INSERT INTO meeting_votes (motion_id, unit_id, choice) VALUES (?,?,'no')", [$m['id'], $u[1]]);
        $r = motion_result($m, presence($id));
        $this->assertSame(['site' => ['yes' => 0, 'no' => 1, 'abstain' => 1], 'online' => ['yes' => 0, 'no' => 0, 'abstain' => 0]], $r['byMode']);
        $this->assertSame('', hybrid_motion_split($r));
        $this->assertSame([], assembly_cards_lines($r));
    }

    // ---------- Obrazovky a adresy ----------

    public function testAdminScreensRender(): void
    {
        $this->loginAs('admin');
        $id = $this->assembly(3, "- Zahájení\n- Schválení rozpočtu");
        $html = $this->page('GET /admin/shromazdeni', [], '/admin/shromazdeni');
        $this->assertStringContainsString('<h1>Shromáždění</h1>', $html);
        $this->assertStringContainsString('/admin/shromazdeni/' . $id . '"', $html);
        $this->assertMatchesRegularExpression('~<header class="page-head[^"]*">(?:(?!</header>).)*href="' . preg_quote(url('/admin/napoveda/shromazdeni'), '~') . '"~s', $html, 'nápověda u nadpisu');
        $this->assertMatchesRegularExpression('~href="[^"]*/admin/shromazdeni" aria-current="page"~', $html, 'v menu je zvýrazněná položka Shromáždění');

        $html = $this->page('GET /admin/shromazdeni/(\d+)', [$id], '/admin/shromazdeni/' . $id);
        foreach (['1</span> Svolání', 'Před shromážděním', 'Na místě', 'Po shromáždění', 'Schválení rozpočtu', '/admin/zpravy/nova?termin=' . $id, '/admin/terminy/' . $id . '/prezence-na-miste',
            '/admin/terminy/' . $id . '/podklady', '/admin/terminy/' . $id . '/zapis', '/admin/shromazdeni/' . $id . '/program', 'Lhůta 15 dní', '<svg'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertMatchesRegularExpression('~<header class="page-head[^"]*">(?:(?!</header>).)*href="' . preg_quote(url('/admin/napoveda/shromazdeni'), '~') . '"~s', $html);

        $GLOBALS['METHOD'] = 'GET';
        $html = $this->page('GET /admin/shromazdeni/(\d+)/program', [$id], '/admin/shromazdeni/' . $id . '/program');
        $this->assertStringContainsString('value="Schválení rozpočtu"', $html);
        $this->assertStringContainsString('name="motion[1]"', $html);
        $html = $this->page('GET /admin/shromazdeni/skupiny', [], '/admin/shromazdeni/skupiny');
        $this->assertStringContainsString('card-badge', $html);
    }

    /** Dosavadní adresa prezence funguje dál a ukazuje volbu mobil/karta a přepnutí na karty. */
    public function testOldPresenceUrlStillRendersWithNewControls(): void
    {
        $this->loginAs('admin');
        $u = array_map(fn($x) => (int) $x['id'], all_units());
        $id = $this->assembly(0);
        $this->present($id, $u[0], 'self', true);
        $this->present($id, $u[1]);
        $m = $this->motion($id);
        $html = $this->page('GET /admin/terminy/(\d+)/prezence-na-miste', [$id], '/admin/terminy/' . $id . '/prezence-na-miste');
        $this->assertStringContainsString('hlasuje mobilem', $html);
        $this->assertStringContainsString('value="cards-on"', $html);
        $this->assertStringContainsString('Mobilem v sále hlasuje 1 jednotka', $html);
        $this->assertStringContainsString('/admin/shromazdeni/' . $id . '">← Shromáždění', $html);
        $this->assertMatchesRegularExpression('~href="[^"]*/admin/shromazdeni" aria-current="page"~', $html, 'prezence patří do sekce Shromáždění');
        card_mode_set((int) $m['id'], true);
        $html = $this->page('GET /admin/terminy/(\d+)/prezence-na-miste', [$id], '/admin/terminy/' . $id . '/prezence-na-miste');
        $this->assertStringContainsString('data-card-group="1"', $html, 'jedna karta v sále (druhá jednotka hlasuje mobilem)');
        $this->assertStringNotContainsString('class="motion-votes"', $html, 'při kartách se jednotky neklikají jmenovitě');
    }

    public function testResidentPages(): void
    {
        $this->loginAs('resident');
        $id = $this->assembly(2);
        $past = $this->assembly(-10);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?,?,?,1,'closed',?,?)",
            [$past, 'Oprava střechy', 'half', json_encode(['passed' => true, 'yes' => 80.0, 'no' => 20.0, 'abstain' => 0.0, 'yesOfAll' => 40.0, 'basis' => 'present', 'label' => 'nadpoloviční většina přítomných']), date('Y-m-d H:i:s')]);
        $html = $this->page('GET /shromazdeni', [], '/shromazdeni');
        $this->assertStringContainsString('/shromazdeni/' . $id . '"', $html);
        $this->assertStringContainsString('přijato 1 z 1 usnesení', $html);
        $this->assertMatchesRegularExpression('~href="[^"]*/shromazdeni"[^>]*>Shromáždění</a>~', $html, 'položka v menu Pro obyvatele');
        $html = $this->page('GET /shromazdeni/(\d+)', [$past], '/shromazdeni/' . $past);
        $this->assertStringContainsString('Přijato:</strong> Oprava střechy', $html);
        $this->assertStringContainsString('← Shromáždění', $html);
    }

    public function testOldUrlsRedirectOrStay(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_member.php');
        $this->assertStringContainsString("redirect('/shromazdeni/' . \$id)", $src, '/terminy/{id} shromáždění vede na /shromazdeni/{id}');
        // Podstránky shromáždění v administraci zůstávají na dosavadních adresách.
        $all = '';
        foreach (['routes_presence.php', 'routes_admin.php', 'routes_more.php', 'routes_extra.php', 'ext/routes_podklady.php', 'ext/routes_hybrid.php'] as $f) {
            $all .= file_get_contents(dirname(__DIR__, 2) . '/app/' . $f);
        }
        foreach (['prezence-na-miste', 'ucast', 'zapis', 'podklady', 'prezence', 'protokol-hlasovani'] as $sub) {
            $this->assertStringContainsString("'/admin/terminy/(\\d+)/$sub'", $all, $sub);
        }
        $this->assertSame(['Shromáždění', ['/admin/shromazdeni', '/admin/shromazdeni-online']], ADMIN_HUBS[0]);
        $this->assertContains('/admin/shromazdeni', HELP['shromazdeni'][3]);
    }

    public function testBackupCoversModuleTables(): void
    {
        $tables = [];
        foreach ($GLOBALS['EXT_BACKUP'] as $m) {
            if (($m['ready'] ?? '') === 'assembly_ready') {
                $tables = $m['tables'];
            }
        }
        $this->assertSame(['meeting_meta', 'meeting_points', 'meeting_card_groups', 'meeting_card_tally', 'meeting_inroom', 'meeting_unit_merge'], $tables);
        $id = $this->assembly(1, '- Bod jedna');
        assembly_points($id);
        $data = backup_data();
        $this->assertContains($id, array_map('intval', array_column($data['tables']['meeting_points'], 'event_id')));
        $this->assertSame(ASSEMBLY_KIND, array_column($data['tables']['events'], 'kind', 'id')[$id]);
    }

    // ---------- Když shromáždění není usnášeníschopné (návrh 33) ----------

    public function testFailedQuorumOffersSubstituteMeetingAndPerRollam(): void
    {
        $units = all_units();
        [$a, $b] = [(int) $units[0]['id'], (int) $units[1]['id']];
        $this->shares([$a => '41/100', $b => '59/100'] + array_fill_keys(array_map(fn($u) => (int) $u['id'], array_slice($units, 2)), '1/100000'));
        $id = $this->assembly(-1, "- Zahájení\n- Schválení účetní závěrky\n- Volba člena výboru");
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $this->assertFalse(assembly_failed_quorum($ev, null), 'bez prezence web nic netvrdí');
        $this->present($id, $a);
        $p = presence($id);
        $this->assertFalse($p['quorate'], '41 % není většina všech hlasů');
        $this->assertSame(50, $p['threshold']);
        $this->assertTrue(assembly_failed_quorum($ev, $p));
        $this->assertFalse(assembly_failed_quorum(['event_date' => date('Y-m-d', strtotime('+3 day'))] + $ev, $p), 'před shromážděním se postup nenabízí');

        // Rozhodnutí mimo zasedání o týchž záležitostech: body, o kterých se mělo hlasovat, lhůta 15 dnů, nezveřejněné.
        $pre = assembly_rollam_prefill($ev, '2026-12-12');
        $this->assertSame('2026-12-27', $pre['closes_at']);
        $this->assertSame(0, $pre['published']);
        $this->assertSame($id, $pre['event_id']);
        $this->assertSame(count(assembly_vote_points($id)), count(array_filter(explode("\n", $pre['items']))));
        $this->assertStringContainsString('§ 1211 odst. 1', $pre['body']);

        // Náhradní shromáždění: jen s potvrzením stanov a s datem v budoucnu; převezme program.
        $this->assertIsString(assembly_substitute_create($ev, date('Y-m-d', strtotime('+20 day')), '18:00', false));
        $this->assertIsString(assembly_substitute_create($ev, date('Y-m-d'), '18:00', true));
        $this->assertIsString(assembly_substitute_create($ev, date('Y-m-d', strtotime('+20 day')), '25:00', true));
        $new = assembly_substitute_create($ev, date('Y-m-d', strtotime('+20 day')), '19:00', true);
        $this->assertIsInt($new);
        $this->events[] = $new;
        $this->assertTrue(assembly_is($new));
        $this->assertSame($id, assembly_substitute_of($new));
        $this->assertSame($new, (int) assembly_substitute_for($id)['id']);
        $this->assertSame(array_column(assembly_points($id), 'title'), array_column(assembly_points($new), 'title'));
        $this->assertSame('19:00', (string) val('SELECT event_time FROM events WHERE id = ?', [$new]));
        $this->assertStringStartsWith('Náhradní shromáždění: ', (string) val('SELECT title FROM events WHERE id = ?', [$new]));

        // Náhradní shromáždění je usnášeníschopné od 40 % všech hlasů (§ 1210); běžné se stejnou účastí ne.
        $this->present($new, $a);
        $pn = presence($new);
        $this->assertSame(ASSEMBLY_SUBSTITUTE_PERCENT, $pn['threshold']);
        $this->assertTrue($pn['quorate']);
        $this->assertSame([40, true], assembly_quorum($new, 40.0), 'právě 40 % stačí');
        $this->assertSame([40, false], assembly_quorum($new, 39.9));
        $this->assertSame([50, false], assembly_quorum($id, 50.0), 'běžné shromáždění potřebuje víc než polovinu');
        $this->assertIsString(assembly_substitute_create(one('SELECT * FROM events WHERE id = ?', [$new]), date('Y-m-d', strtotime('+40 day')), '', true), 'náhradní k náhradnímu nejde');

        // Stránka shromáždění nabídne další postup jen u neusnášeníschopného.
        $o = assembly_overview($ev);
        $this->assertTrue($o['failed']);
        $view = function (array $ev, array $o): string {
            $qr = ''; $errors = [];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/shromazdeni/admin_detail.php';
            return (string) ob_get_clean();
        };
        $html = $view($ev, $o);
        $this->assertStringContainsString('id="co-dal"', $html);
        $this->assertStringContainsString('ze-shromazdeni=' . $id, $html);
        $this->assertStringContainsString('Založeno:', $html, 'už založené náhradní shromáždění se nenabízí znovu');
        $evNew = one('SELECT * FROM events WHERE id = ?', [$new]);
        $htmlNew = $view($evNew, assembly_overview($evNew));
        $this->assertStringNotContainsString('id="co-dal"', $htmlNew);
        $this->assertStringContainsString('náhradní shromáždění</strong>', $htmlNew);
    }

    public function testHelpArticleCoversFailedQuorumAndDetailLinksToIt(): void
    {
        if (!function_exists('help_visible')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $root = dirname(__DIR__, 2);
        $article = (string) file_get_contents($root . '/app/help/shromazdeni.php');
        $this->assertStringContainsString('<h2 id="neusnasenischopne">', $article);
        $this->assertStringContainsString('href="#neusnasenischopne"', $article, 'oddíl o prezenci na nový oddíl odkazuje');
        $this->assertStringContainsString("help_fig('shromazdeni-nahradni.jpg'", $article);
        $this->assertFileExists($root . '/assets/help/shromazdeni-nahradni.jpg');
        $this->assertNotFalse(getimagesize($root . '/assets/help/shromazdeni-nahradni.jpg'), 'snímek je platný obrázek');
        // Čísla v návodu odpovídají kódu: 40 % u náhradního shromáždění, lhůta 15 dní u hlasování mimo zasedání.
        $this->assertStringContainsString('alespoň ' . ASSEMBLY_SUBSTITUTE_PERCENT . ' % všech hlasů', $article);
        $this->assertStringContainsString('o 15 dní později', $article);
        $this->assertSame('2026-12-27', assembly_rollam_prefill(['id' => 0, 'title' => 'x', 'event_date' => '2026-12-10'], '2026-12-12')['closes_at']);
        $this->assertStringContainsString('<strong>Neověřeno</strong>', substr($article, (int) strpos($article, 'id="neusnasenischopne"')), 'právní část je označena jako neověřená');

        // Odkaz s kotvou: jen bezpečná kotva, bez kotvy se nic nemění.
        $this->assertStringContainsString('href="' . url('/admin/napoveda/shromazdeni') . '#neusnasenischopne"', help_link('shromazdeni', 'Návod', 'neusnasenischopne'));
        $this->assertStringNotContainsString('#', help_link('shromazdeni', 'Návod'));
        $this->assertStringNotContainsString('#', help_link('shromazdeni', 'Návod', '"><script>'));

        // Rámeček „Co dál?“ u neusnášeníschopného shromáždění vede přímo na oddíl návodu.
        $units = all_units();
        $a = (int) $units[0]['id'];
        $this->shares([$a => '41/100', (int) $units[1]['id'] => '59/100'] + array_fill_keys(array_map(fn($u) => (int) $u['id'], array_slice($units, 2)), '1/100000'));
        $id = $this->assembly(-1, "- Zahájení\n- Schválení účetní závěrky");
        $this->present($id, $a);
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        $o = assembly_overview($ev);
        $qr = ''; $errors = [];
        ob_start();
        require $root . '/app/views/ext/shromazdeni/admin_detail.php';
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('~<section class="card assembly-next" id="co-dal">(?:(?!</section>).)*href="' . preg_quote(url('/admin/napoveda/shromazdeni'), '~') . '#neusnasenischopne"~s', $html);
    }

    /** Prezence: uložení jdou za sebou – jméno zmocněnce a plná moc hned po sobě nesmí poslat dva souběžné požadavky. */
    public function testPresenceSavesAreQueued(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString('const queued = () => { chain = chain.then(save, save); };', $js);
        $this->assertStringContainsString("proxy.querySelectorAll('input').forEach((i) => i.addEventListener('change', queued));", $js);
        $this->assertStringNotContainsString("addEventListener('change', save));", $js);
    }
}
