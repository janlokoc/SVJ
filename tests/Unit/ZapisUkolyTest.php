<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Úkoly ze zápisu (app/ext/zapisukoly_lib.php, AI blok H): úkoly z přijatých usnesení bez AI, návrh AI na klepnutí
 * (ořezaný vstup, jména bez kontaktů, kvóta, hlavní vypínač AI, žádná síť – náhradní klient), ukázka bez AI na demu.
 */
final class ZapisUkolyTest extends TestCase
{
    private array $positions = [];
    private array $userIds = [];
    private array $eventIds = [];

    private ?string $config = null;

    protected function setUp(): void
    {
        // Testy s AI běží v samostatném procesu a náhradního klienta potřebují dřív, než se poprvé načte nastavení serveru.
        if (str_starts_with($this->name(), 'testAi')) {
            $this->config = (string) file_get_contents(ROOT_STORAGE . '/config.php');
            self::fakeSdk();
        }
        parent::setUp();
        cm_ready();
        task_ready();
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
        foreach ($this->eventIds as $id) {
            q('DELETE FROM meeting_motions WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);
        }
        unset($GLOBALS['DEMO']);
        if ($this->config !== null) {
            file_put_contents(ROOT_STORAGE . '/config.php', $this->config);
        }
        parent::tearDown();
    }

    private function clean(): void
    {
        foreach (['cm_meetings', 'cm_items', 'cm_attendance', 'cm_votes', 'task_meta', 'task_items', 'task_notes', 'task_files'] as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM tasks WHERE source LIKE 'Schůze výboru%' OR source LIKE 'Usnesení%'");
    }

    private function person(string $name, string $position): int
    {
        q("INSERT INTO users (email, name, password_hash, role, kind, position) VALUES (?, ?, 'x', 'resident', 'owner', ?)",
            ['zu-' . bin2hex(random_bytes(4)) . '@example.cz', $name, $position]);
        return $this->userIds[] = (int) db()->lastInsertId();
    }

    /** Schůze výboru: bod 1 přijatý, bod 2 nepřijatý, bod 3 bez usnesení; průběh jednání v poznámkách. */
    private function meeting(): array
    {
        $a = $this->person('Alena Předsedová', 'predseda');
        $b = $this->person('Bohumil Místní', 'mistopredseda');
        $id = cm_create(['title' => 'Schůze výboru', 'meet_date' => '2026-12-10']);
        $att = cm_attendance($id)['members'];
        foreach ($att as $m) {
            cm_set_status($id, (int) $m['id'], 'present');
        }
        $i1 = cm_item_add($id, 'Oprava střechy', 'Nabídky tří firem', 'Výbor schvaluje opravu střechy firmou Krytina s.r.o.');
        $i2 = cm_item_add($id, 'Nový nátěr zábradlí', '', 'Výbor schvaluje nátěr zábradlí');
        cm_item_add($id, 'Různé', 'Stížnost na hluk');
        foreach ($att as $m) {
            cm_vote($i1, (int) $m['id'], 'yes');
            cm_vote($i2, (int) $m['id'], 'no');
        }
        q('UPDATE cm_meetings SET notes = ? WHERE id = ?', ["Paní Předsedová zajistí objednávku opravy do 15. 12. 2026.\nMístní pošle sousedům oznámení o hluku.\nDiskuse o parkování.", $id]);
        return [$id, $i1, $i2, $a, $b];
    }

    public function testResolutionsFromCommitteeMeetingWithoutAi(): void
    {
        [$id, $i1] = $this->meeting();
        $src = zu_source('schuze', $id);
        $this->assertSame('Schůze výboru 10. 12. 2026', $src['source']);
        $this->assertCount(3, $src['points']);
        $this->assertSame(['cm_item_id' => $i1], $src['points'][1]['link']);
        $this->assertCount(1, $src['resolutions'], 'jen přijaté usnesení');
        $this->assertSame('Výbor schvaluje opravu střechy firmou Krytina s.r.o.', $src['resolutions'][0]['title']);
        $this->assertFalse($src['resolutions'][0]['exists']);
        $this->assertStringContainsString("1. Oprava střechy\nNabídky tří firem\nNávrh usnesení: Výbor schvaluje opravu", $src['text']);
        $this->assertStringContainsString('Průběh jednání:', $src['text']);

        $this->assertSame(1, zu_create_resolutions($src, [0]));
        $task = one("SELECT t.*, m.cm_item_id FROM tasks t JOIN task_meta m ON m.task_id = t.id WHERE m.cm_item_id = ?", [$i1]);
        $this->assertSame('Výbor schvaluje opravu střechy firmou Krytina s.r.o.', $task['title']);
        $this->assertSame('Schůze výboru 10. 12. 2026: Oprava střechy', $task['source']);
        // Podruhé se už nenabízí ani nezaloží.
        $src = zu_source('schuze', $id);
        $this->assertTrue($src['resolutions'][0]['exists']);
        $this->assertSame(0, zu_create_resolutions($src, [0]));
        $this->assertNull(zu_source('schuze', 999999));
    }

    public function testResolutionsFromAssemblyMotions(): void
    {
        q("INSERT INTO events (title, event_date) VALUES ('Shromáždění vlastníků', '2026-11-20')");
        $ev = $this->eventIds[] = (int) db()->lastInsertId();
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Schvaluje rozpočet 2027', 'half', 1, 'closed', ?, '2026-11-20 19:00:00')", [$ev, json_encode(['passed' => true])]);
        $m1 = (int) db()->lastInsertId();
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Schvaluje výměnu oken', 'half', 2, 'closed', ?, '2026-11-20 19:10:00')", [$ev, json_encode(['passed' => false])]);
        q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, result, closed_at) VALUES (?, 'Volí výbor', 'half', 3, 'open', NULL, '')", [$ev]);
        $src = zu_source('shromazdeni', $ev, "Sem doplňte průběh jednání, přednesené zprávy a diskuzi.\nPředseda zajistí smlouvu.");
        $this->assertCount(3, $src['points']);
        $this->assertSame(['Schvaluje rozpočet 2027'], array_column($src['resolutions'], 'title'), 'jen uzavřené a přijaté');
        $this->assertSame('Předseda zajistí smlouvu.', $src['text'], 'zástupný text ze stránky se zahodí');
        $this->assertSame(1, zu_create_resolutions($src, [0, 5]));
        $this->assertSame('Usnesení shromáždění 20. 11. 2026 (Shromáždění vlastníků)', val('SELECT t.source FROM tasks t JOIN task_meta m ON m.task_id = t.id WHERE m.motion_id = ?', [$m1]));
    }

    public function testTrimAndParse(): void
    {
        $this->assertSame("a b\n\nc", zu_trim("a  \t b\r\n\n\n\nc"));
        $long = zu_trim(str_repeat('x', ZU_MAX_INPUT + 50));
        $this->assertSame(ZU_MAX_INPUT + 2, mb_strlen($long));
        $people = [['id' => 7, 'name' => 'Alena Předsedová'], ['id' => 8, 'name' => 'Bohumil Místní'], ['id' => 9, 'name' => 'Cyril Místní']];
        $this->assertSame(7, zu_person('Alena Předsedová', $people));
        $this->assertSame(7, zu_person('alena predsedova', $people));
        $this->assertSame(7, zu_person('Předsedová', $people), 'jednoznačné příjmení');
        $this->assertSame(0, zu_person('Místní', $people), 'dva lidé se stejným příjmením');
        $this->assertSame(0, zu_person('Neznámý Člověk', $people));
        $out = "- Objednat opravu střechy | Alena Předsedová | 2026-12-15 | 1\n2. Poslat oznámení o hluku | Bohumil Místní |  | 3\nZkontrolovat okapy | | 2026-13-40 | 9\nObjednat opravu střechy | | |\n\n";
        $this->assertSame([
            ['title' => 'Objednat opravu střechy', 'assignee_id' => 7, 'due_date' => '2026-12-15', 'point' => 1],
            ['title' => 'Poslat oznámení o hluku', 'assignee_id' => 8, 'due_date' => '', 'point' => 3],
            ['title' => 'Zkontrolovat okapy', 'assignee_id' => 0, 'due_date' => '', 'point' => 0],
        ], zu_parse($out, $people, 3));
        $this->assertSame([], zu_parse('ŽÁDNÉ', $people, 3));
        $this->assertCount(ZU_MAX_TASKS, zu_parse(implode("\n", array_map(fn($i) => "Úkol $i", range(1, 30))), $people, 0));
        $this->assertSame('2026-12-15', zu_date_in('do 15. 12. 2026', '2026-11-20'));
        $this->assertSame('2027-01-10', zu_date_in('nejpozději do 10.1.', '2026-11-20'), 'bez roku po datu jednání = další rok');
        $this->assertSame('', zu_date_in('bez termínu', '2026-11-20'));
    }

    public function testCreateCheckedRowsWithLinks(): void
    {
        [$id, $i1, , $a] = $this->meeting();
        $src = zu_source('schuze', $id);
        [$n, $errors] = zu_create($src, [
            ['on' => '1', 'title' => 'Objednat opravu', 'assignee_id' => (string) $a, 'due_date' => '2026-12-15', 'point' => '1'],
            ['title' => 'Nezaškrtnutý', 'point' => '2'],
            ['on' => '1', 'title' => '', 'point' => '0'],
            ['on' => '1', 'title' => 'Bez bodu', 'assignee_id' => '999999'],
        ]);
        $this->assertSame(1, $n);
        $this->assertCount(2, $errors);
        $t = task_get((int) val("SELECT id FROM tasks WHERE title = 'Objednat opravu'"));
        $this->assertSame($i1, (int) $t['cm_item_id']);
        $this->assertSame($a, (int) $t['assignee_id']);
        $this->assertSame('2026-12-15', $t['due_date']);
        $this->assertSame('Schůze výboru 10. 12. 2026', $t['source']);
        $this->assertFalse((bool) val("SELECT 1 FROM tasks WHERE title = 'Nezaškrtnutý'"));
    }

    public function testWithoutAiOnlyResolutionsAreOffered(): void
    {
        [$id] = $this->meeting();
        $this->assertFalse(ai_available(), 'v testech není klíč');
        $this->assertFalse(zu_ai_on());
        $this->assertSame(['error' => 'AI pomocník není na tomto webu zapnutý. Úkoly můžete založit z přijatých usnesení níže.'], zu_propose(zu_source('schuze', $id), task_people()));
        $this->loginAs('admin');
        $html = zu_buttons('schuze', $id);
        $this->assertStringNotContainsString('Navrhnout úkoly ze zápisu', $html);
        $this->assertStringContainsString('Úkoly z přijatých usnesení', $html);
    }

    public function testDemoBuildsProposalWithoutAi(): void
    {
        [$id, , , $a, $b] = $this->meeting();
        $GLOBALS['DEMO'] = true;
        $this->assertTrue(zu_ai_on(), 'na ukázce je tlačítko vidět');
        $r = zu_propose(zu_source('schuze', $id), task_people());
        $this->assertTrue($r['demo']);
        $this->assertSame([
            ['title' => 'Výbor schvaluje opravu střechy firmou Krytina s.r.o', 'assignee_id' => 0, 'due_date' => '', 'point' => 1],
            ['title' => 'Paní Předsedová zajistí objednávku opravy do 15. 12. 2026', 'assignee_id' => $a, 'due_date' => '2026-12-15', 'point' => 0],
            ['title' => 'Místní pošle sousedům oznámení o hluku', 'assignee_id' => $b, 'due_date' => '', 'point' => 0],
        ], array_map(fn($i) => ['title' => rtrim($i['title'], '.')] + $i, $r['items']));
        $this->loginAs('admin');
        $this->assertStringContainsString('Navrhnout úkoly ze zápisu', zu_buttons('schuze', $id));
        $this->assertSame([], \Tests\Unit\ZuFakeAiClient::$calls, 'nic se nevolalo');
    }

    public function testViewsHaveButtons(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("zu_buttons('schuze', \$id)", (string) file_get_contents($root . '/app/views/ext/vybor/detail.php'));
        $this->assertStringContainsString("zu_buttons('shromazdeni'", (string) file_get_contents($root . '/app/views/admin/minutes.php'));
        $this->assertStringContainsString('data-zu-minutes', (string) file_get_contents($root . '/assets/app.js'));
    }

    /** Samostatný proces: klíč a náhradní klient místo knihovny Anthropic (žádná síť). */
    private static function fakeSdk(): void
    {
        ini_set('error_log', ROOT_STORAGE . '/php-error.log');
        file_put_contents(ROOT_STORAGE . '/config.php', "<?php\nreturn ['platform' => ['domain' => 'test.invalid'], 'ai' => ['api_key' => 'sk-ant-test-zu']];\n");
        spl_autoload_register(function (string $class): void {
            if ($class === 'Anthropic\\Client') {
                class_alias(ZuFakeAiClient::class, 'Anthropic\\Client');
            }
        }, true, true);
        ZuFakeAiClient::$calls = [];
        ZuFakeAiClient::$reply = "Objednat opravu střechy | Alena Předsedová | 2026-12-15 | 1\nPoslat oznámení o hluku | Bohumil Místní | | 3";
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAiProposalTrimmedCountedAndCached(): void
    {
        [$id, , , $a, $b] = $this->meeting();
        q('UPDATE cm_meetings SET notes = ? WHERE id = ?', [str_repeat('Dlouhá diskuse. ', 1000), $id]);
        $this->assertTrue(zu_ai_on());
        $used = ai_used();
        $src = zu_source('schuze', $id);
        $r = zu_propose($src, task_people());
        $this->assertFalse($r['demo']);
        $this->assertSame([['title' => 'Objednat opravu střechy', 'assignee_id' => $a, 'due_date' => '2026-12-15', 'point' => 1],
            ['title' => 'Poslat oznámení o hluku', 'assignee_id' => $b, 'due_date' => '', 'point' => 3]], $r['items']);
        $this->assertCount(1, ZuFakeAiClient::$calls);
        $prompt = ZuFakeAiClient::$calls[0]['messages'][0]['content'];
        $this->assertStringStartsWith(ZU_INSTRUCTION, $prompt);
        $this->assertStringContainsString('Lidé, kteří mohou úkoly řešit: ', $prompt);
        $this->assertStringContainsString("Body programu:\n1. Oprava střechy", $prompt);
        $this->assertStringNotContainsString('@example.cz', $prompt, 'žádné e-maily');
        $this->assertLessThan(ZU_MAX_INPUT + 1500, mb_strlen($prompt), 'vstup je ořezaný');
        $this->assertSame($used + 1, ai_used());

        // Stejný zápis podruhé: z paměti relace, bez volání a bez započtení.
        $again = zu_propose($src, task_people());
        $this->assertTrue($again['cached']);
        $this->assertCount(1, ZuFakeAiClient::$calls);
        $this->assertSame($used + 1, ai_used());

        // Hlavní vypínač AI domu: nic se neposílá.
        q("INSERT INTO settings (`key`, value) VALUES ('ai_enabled', '0') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        unset($_SESSION['zu_cache']);
        $this->assertFalse(zu_ai_on());
        $this->assertArrayHasKey('error', zu_propose($src, task_people()));
        $this->assertCount(1, ZuFakeAiClient::$calls);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAiQuotaExhausted(): void
    {
        [$id] = $this->meeting();
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", ['ai_used_' . date('Y-m'), (string) ai_settings()['limit']]);
        setting('__reset');
        if (ai_settings()['limit'] === 0) {
            $this->markTestSkipped('edice bez limitu');
        }
        $this->assertStringStartsWith('Měsíční limit AI', zu_propose(zu_source('schuze', $id), task_people())['error']);
        $this->assertSame([], ZuFakeAiClient::$calls);
    }
}

/** Náhradní klient knihovny Anthropic: zapíše požadavek a vrátí připravený text (žádná síť). */
final class ZuFakeAiClient
{
    public static array $calls = [];
    public static string $reply = '';
    public object $beta;

    public function __construct(string $apiKey = '', ?string $baseUrl = null)
    {
        $this->beta = new \stdClass();
        $this->beta->messages = new class {
            public function create(mixed ...$args): object
            {
                ZuFakeAiClient::$calls[] = $args;
                return (object) ['stopReason' => 'end_turn', 'content' => [(object) ['type' => 'text', 'text' => ZuFakeAiClient::$reply]],
                    'usage' => (object) ['inputTokens' => 100, 'outputTokens' => 20]];
            }
        };
    }
}
