<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * AI blok G: kontext domu pro AI pomocníka (app/ext/aictx_lib.php), data domu pro asistenta (app/ext/asistdata_lib.php)
 * a chytřejší výběr úryvků (app/assistant_lib.php). Služba se nevolá – místo knihovny Anthropic FakeAssistantClient
 * z AssistantTest.php (samostatný proces, žádná síť).
 */
final class AiBlockGTest extends TestCase
{
    private const STANOVY = "Čl. 1 Název\nSpolečenství vlastníků jednotek Zahradní 12.\n\n"
        . "Čl. 12 Shromáždění\nShromáždění je usnášeníschopné, jsou-li přítomni vlastníci jednotek, kteří mají většinu všech hlasů. "
        . "K přijetí usnesení je třeba souhlasu nadpoloviční většiny hlasů přítomných vlastníků jednotek. Shromáždění se koná jednou ročně.\n\n"
        . "Čl. 13 Kvalifikovaná většina\nKe změně stanov a ke změně podílů na společných částech se vyžaduje souhlas tříčtvrtinové většiny hlasů přítomných vlastníků. "
        . "K přijetí usnesení je třeba souhlasu nadpoloviční většiny hlasů přítomných vlastníků jednotek.\n\n"
        . "Čl. 14 Rozhodování mimo zasedání\nNení-li shromáždění usnášeníschopné, může statutární orgán navrhnout rozhodnutí per rollam.\n\n"
        . "Čl. 20 Úklid\nÚklid společných prostor zajišťuje firma.";

    private static function signIn(int $id): void
    {
        $u = one('SELECT * FROM users WHERE id = ?', [$id]);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    private static function set(string $key, ?string $value): void
    {
        q('DELETE FROM settings WHERE `key` = ?', [$key]);
        if ($value !== null) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
        }
        setting('__reset');
    }

    private static function fakeSdk(): void
    {
        ini_set('error_log', ROOT_STORAGE . '/php-error.log');
        file_put_contents(ROOT_STORAGE . '/config.php', "<?php\nreturn ['platform' => ['domain' => 'test.invalid'], 'ai' => ['api_key' => 'sk-ant-secret-XYZ']];\n");
        self::aiCreditForProcess();   // AI se platí z kreditu služeb
        if (!class_exists(FakeAssistantClient::class, false)) {
            require_once __DIR__ . '/AssistantTest.php';
        }
        spl_autoload_register(function (string $class): void {
            if ($class === 'Anthropic\\Client') {
                class_alias(FakeAssistantClient::class, 'Anthropic\\Client');
            }
        }, true, true);
        FakeAssistantClient::$calls = [];
        FakeAssistantClient::$reply = ['stop' => 'end_turn', 'text' => 'Odpověď [1].'];
    }

    private static function stanovy(string $title = 'Stanovy společenství', string $content = self::STANOVY): int
    {
        q("INSERT INTO documents (title, category, visibility, original_name, content) VALUES (?, 'zakladni', 'public', 's.pdf', ?)", [$title, $content]);
        return (int) db()->lastInsertId();
    }

    // ---------- Pravidla hlasování ze stanov ----------

    public function testRulesExtractKeepsVotingSentencesWithArticle(): void
    {
        $r = aictx_rules_extract(self::STANOVY);
        $lines = explode("\n", $r);
        $this->assertSame('- Čl. 12: Shromáždění je usnášeníschopné, jsou-li přítomni vlastníci jednotek, kteří mají většinu všech hlasů.', $lines[0]);
        $this->assertStringContainsString('Čl. 13: Ke změně stanov a ke změně podílů na společných částech se vyžaduje souhlas tříčtvrtinové většiny', $r);
        $this->assertStringContainsString('Čl. 14: ', $r);
        $this->assertStringContainsString('per rollam', $r);
        $this->assertSame(1, substr_count($r, 'nadpoloviční většiny'), 'repeated sentence only once');
        $this->assertStringNotContainsString('Úklid', $r);
        $this->assertStringNotContainsString('jednou ročně', $r);
        $this->assertStringNotContainsString('Kvalifikovaná většina', $r, 'article heading alone is not a rule');
        $this->assertSame('', aictx_rules_extract("Čl. 1\nNic o hlasování."));
        $long = aictx_rules_extract(str_repeat("Čl. 5 X\nUsnesení se přijímá většinou hlasů číslo " . bin2hex(random_bytes(8)) . ".\n", 100));
        $this->assertLessThanOrEqual(AICTX_RULES_MAX, mb_strlen($long));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRulesAreCachedAndCommitteeVersionWins(): void
    {
        $this->assertSame('', aictx_rules()['text'], 'no statutes yet');
        self::stanovy('Stanovy s vyznačenými návrhy změn', "Čl. 9\nNávrh: usnesení se přijímá dvoutřetinovou většinou.");
        $id = self::stanovy();
        $r = aictx_rules();
        $this->assertFalse($r['manual']);
        $this->assertSame($id, $r['doc'], 'valid statutes preferred over a draft');
        $this->assertStringContainsString('Čl. 12:', $r['text']);
        $saved = json_decode(setting('ai_rules'), true);
        $this->assertSame(md5(self::STANOVY), $saved['hash'], 'extract cached in settings');

        q('UPDATE documents SET content = ? WHERE id = ?', [self::STANOVY . "\n\nČl. 30 Změna\nO rozpuštění společenství rozhoduje souhlas všech vlastníků.", $id]);
        $this->assertStringContainsString('souhlas všech', aictx_rules()['text'], 'recomputed after the statutes changed');

        aictx_rules_save("- Usnášeníschopnost: většina hlasů (Čl. 12)\r\n- Změna stanov: 3/4 přítomných (Čl. 13)");
        $r = aictx_rules();
        $this->assertTrue($r['manual']);
        $this->assertFalse($r['stale']);
        $this->assertSame("- Usnášeníschopnost: většina hlasů (Čl. 12)\n- Změna stanov: 3/4 přítomných (Čl. 13)", $r['text']);
        $this->assertStringContainsString('(zkontroloval výbor)', aictx_house());
        q('UPDATE documents SET content = ? WHERE id = ?', ['Čl. 1 Nové stanovy, usnesení většinou.', $id]);
        $r = aictx_rules();
        $this->assertTrue($r['stale'], 'committee is told the statutes changed');
        $this->assertStringContainsString('Změna stanov: 3/4', $r['text'], 'committee text kept');

        aictx_rules_save('  ');
        $this->assertFalse(aictx_rules()['manual'], 'empty text = back to automatic extract');
    }

    // ---------- Kontext domu pro pomocníka ----------

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHouseContextWithoutNamesAndPerTask(): void
    {
        self::stanovy();
        $h = aictx_house();
        $this->assertStringContainsString('Společenství: ' . site('full'), $h);
        $this->assertStringContainsString('Adresa domu: ' . setting('address'), $h);
        $this->assertStringContainsString('Počet jednotek: ' . (int) val('SELECT COUNT(*) FROM units'), $h);
        $this->assertStringContainsString('Funkce ve společenství: Předseda výboru, Místopředseda výboru, Člen výboru, ', $h, 'order as in the list of positions');
        $this->assertStringContainsString('Správa domu: Účetní: Účetnictví Domov s.r.o., tel. 541 000 111, ucetni@example.cz', $h);
        $this->assertStringContainsString('(výtah ze stanov, neověřený)', $h);
        foreach (all("SELECT name FROM users WHERE position <> ''") as $u) {
            $this->assertStringNotContainsString($u['name'], $h, 'no names in the shared context');
        }
        $this->assertSame($h, aictx_house(), 'stable text (prompt caching)');

        $this->assertSame(['house' => '', 'extra' => ''], aictx_for_task('polish'));
        $this->assertSame(['house' => '', 'extra' => ''], aictx_for_task('listing'));
        $draft = aictx_for_task('draft');
        $this->assertSame($h, $draft['house']);
        $this->assertSame('', $draft['extra'], 'no names, no majority note for a plain notice');

        $res = aictx_for_task('resolution');
        $this->assertStringContainsString(AICTX_NOTE_MARK, $res['extra']);
        $this->assertStringNotContainsString('Výborová', $res['extra']);
        $inv = aictx_for_task('invite');
        $chair = cm_members()[0];
        $this->assertStringContainsString($chair['name'] . ', ' . mb_strtolower(POSITIONS[$chair['position']]), $inv['extra'], 'invitation is signed');
        $this->assertStringContainsString(AICTX_NOTE_MARK, $inv['extra']);

        self::set('ai_house_context', '0');
        $this->assertSame(['house' => '', 'extra' => ''], aictx_for_task('invite'), 'switch off');
    }

    public function testSplitNote(): void
    {
        $this->assertSame(["Shromáždění schvaluje změnu stanov.\nShromáždění volí výbor.", 'Změna stanov potřebuje 3/4 přítomných (Čl. 13).'],
            aictx_split_note("Shromáždění schvaluje změnu stanov.\nShromáždění volí výbor.\n\n**UPOZORNĚNÍ:** Změna stanov potřebuje 3/4 přítomných (Čl. 13)."));
        $this->assertSame(['Text', ''], aictx_split_note('Text'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRunSendsCachedHouseBlockAndReturnsNote(): void
    {
        self::fakeSdk();
        self::stanovy();
        FakeAssistantClient::$reply = ['stop' => 'end_turn', 'text' => "Shromáždění vlastníků schvaluje změnu stanov v čl. 5.\nUPOZORNĚNÍ: Změna stanov vyžaduje tříčtvrtinovou většinu (Čl. 13)."];
        $r = ai_run('resolution', 'změna stanov – čl. 5');
        $this->assertSame(['text' => 'Shromáždění vlastníků schvaluje změnu stanov v čl. 5.', 'truncated' => false, 'note' => 'Změna stanov vyžaduje tříčtvrtinovou většinu (Čl. 13).'], $r);
        $call = end(FakeAssistantClient::$calls);
        $this->assertSame([['type' => 'text', 'text' => AI_SYSTEM], ['type' => 'text', 'text' => aictx_house(), 'cacheControl' => ['type' => 'ephemeral']]], $call['system'],
            'static rules first, house block marked for caching');
        $prompt = $call['messages'][0]['content'];
        $this->assertStringStartsWith(AI_TASKS['resolution'][1] . "\n\n", $prompt);
        $this->assertStringContainsString(AICTX_NOTE_MARK, $prompt);
        $this->assertStringNotContainsString('Společenství:', $prompt, 'house data only in the system block');

        // Uhlazení textu: žádný kontext domu, systémová zpráva jako dosud.
        FakeAssistantClient::$reply = ['stop' => 'end_turn', 'text' => "Text\nUPOZORNĚNÍ: nic"];
        $r = ai_run('polish', 'Text');
        $this->assertSame(AI_SYSTEM, end(FakeAssistantClient::$calls)['system']);
        $this->assertSame("Text\nUPOZORNĚNÍ: nic", $r['text'], 'note is split only where it was asked for');
        $this->assertArrayNotHasKey('note', $r);
        $this->assertSame(2, self::aiCharges());

        // AI zestručnění pravidel: jedno použití, výsledek se neukládá.
        FakeAssistantClient::$reply = ['stop' => 'end_turn', 'text' => '- Změna stanov: 3/4 (Čl. 13)'];
        $this->assertSame(['text' => '- Změna stanov: 3/4 (Čl. 13)', 'truncated' => false], aictx_rules_summarize(aictx_rules()['text']));
        $this->assertStringContainsString('Čl. 12', end(FakeAssistantClient::$calls)['messages'][0]['content']);
        $this->assertFalse(aictx_rules()['manual']);
        $this->assertSame(3, self::aiCharges());
        $this->assertStringStartsWith('Není z čeho vycházet', aictx_rules_summarize(' ')['error']);
    }

    // ---------- Záměr dotazu a data domu pro asistenta ----------

    public function testIntents(): void
    {
        $this->assertSame(['terminy'], asist_intents('Kdy je příští shromáždění?'));
        $this->assertSame(['spotreba'], asist_intents('Kolik jsem spotřeboval vody minulý měsíc?'));
        $this->assertSame([], asist_intents('Jak zadat odečet vodoměru?'), 'how-to question is not about own data');
        $this->assertSame(['zavady'], asist_intents('Jak to vypadá s mojí závadou?'));
        $this->assertSame([], asist_intents('Kam nahlásit závadu ve společných prostorách?'));
        $this->assertSame(['platby'], asist_intents('Mám nějaký nedoplatek?'));
        $this->assertSame(['platby'], asist_intents('Kolik platím zálohy?'));
        $this->assertSame([], asist_intents('Od kolika hodin platí noční klid?'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDataSourcesOnlyForOwnUnits(): void
    {
        $this->assertSame([], asist_data_sources('Kdy je příští shromáždění?'), 'visitors get nothing');
        $petr = 2;
        self::signIn($petr);
        $mine = my_unit_ids();
        $other = (int) val('SELECT id FROM units WHERE id NOT IN (' . implode(',', $mine) . ') ORDER BY id LIMIT 1');
        $m = fn(int $back) => date('Y-m-15', strtotime(date('Y-m-01') . " -$back months"));
        foreach ([[3, 100.0], [2, 104.5], [1, 110.0]] as [$back, $v]) {
            q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (?, 'sv', 'MOJE-1', ?, ?)", [$mine[0], $v, $m($back)]);
            q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (?, 'sv', 'CIZI-9', ?, ?)", [$other, $v * 7, $m($back)]);
        }
        ticket_ready();
        q("INSERT INTO tickets (user_id, subject, body, status) VALUES (?, 'Kape kohoutek', 'x', 'in_progress')", [$petr]);
        $tid = (int) db()->lastInsertId();
        q("INSERT INTO tickets (user_id, subject, body) VALUES (4, 'Cizí závada souseda', 'x')");
        ticket_log_add($tid, 'msg_admin', 'Instalatér přijde ve čtvrtek.', ['id' => 1, 'name' => 'Jana Výborová']);
        ticket_log_add($tid, 'note', 'Interní poznámka výboru', ['id' => 1, 'name' => 'Jana Výborová']);

        $s = asist_data_sources('Kolik jsem spotřeboval vody?');
        $this->assertSame('Vaše spotřeba a odečty', $s[0][0]);
        $this->assertSame('/odecty', $s[0][1]);
        $this->assertStringContainsString('4,5 m³', $s[0][2]);
        $this->assertStringContainsString('MOJE-1', $s[0][2]);
        $this->assertStringNotContainsString('CIZI-9', $s[0][2], 'other unit never included');

        $s = asist_data_sources('Jak je na tom moje závada?');
        $this->assertSame(['Vaše hlášení závad', '/zavady'], [$s[0][0], $s[0][1]]);
        $this->assertStringContainsString('„Kape kohoutek“ – stav: Řeší se', $s[0][2]);
        $this->assertStringContainsString('poslední zpráva výboru', $s[0][2]);
        $this->assertStringContainsString('Instalatér přijde ve čtvrtek.', $s[0][2]);
        $this->assertStringNotContainsString('Interní poznámka', $s[0][2], 'only what the resident sees');
        $this->assertStringNotContainsString('Cizí závada', $s[0][2]);
        $this->assertStringNotContainsString('Výborová', $s[0][2], 'no names');

        $s = asist_data_sources('Mám nějaký nedoplatek?');
        $this->assertSame(['Vaše platby a zálohy', '/platby'], [$s[0][0], $s[0][1]]);
        $this->assertStringContainsString('měsíční předpis záloh', $s[0][2]);
        foreach (all('SELECT * FROM units WHERE id NOT IN (' . implode(',', $mine) . ')') as $un) {
            $this->assertStringNotContainsString(unit_name($un) . ':', $s[0][2]);
        }

        $s = asist_data_sources('Kdy je příští shromáždění?');
        $this->assertSame(['Příští termíny', '/terminy'], [$s[0][0], $s[0][1]]);
        $this->assertStringContainsString('Shromáždění vlastníků', $s[0][2]);
        $this->assertSame('Vaše spotřeba a odečty', asist_data_sources('a minulý měsíc?', 'Kolik jsem spotřeboval vody?')[0][0], 'short follow-up uses the previous question');
        $this->assertSame([], asist_data_sources('Kde najdu stanovy?', 'Kolik jsem spotřeboval vody?'));

        // Bez funkce Platby nebo s vypnutými osobními daty se nic osobního neposílá.
        self::set('hidden_features', 'platby');
        $this->assertSame([], asist_data_sources('Mám nějaký nedoplatek?'));
        self::set('hidden_features', null);
        self::set('ai_assistant_data', '0');
        $this->assertSame([], asist_data_sources('Mám nějaký nedoplatek?'));
        $this->assertSame([], asist_data_sources('Jak je na tom moje závada?'));
        $this->assertSame('Příští termíny', asist_data_sources('Kdy je příští shromáždění?')[0][0], 'non-personal data still available');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTenantGetsNoPayments(): void
    {
        $tenant = (int) val("SELECT u.id FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.active = 1 LIMIT 1");
        $this->assertGreaterThan(0, $tenant);
        self::signIn($tenant);
        $this->assertSame([], asist_data_sources('Mám nějaký nedoplatek?'), 'payments are for owners only');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAskPutsOwnDataFirstAndCites(): void
    {
        self::fakeSdk();
        self::signIn(2);
        $r = assistant_ask('Mám nějaký nedoplatek?');
        $this->assertSame([1, 'Vaše platby a zálohy', '/platby'], array_slice($r['sources'][0], 0, 3));
        $last = end(FakeAssistantClient::$calls)['messages'][0]['content'];
        $this->assertStringContainsString("<podklady>\n[1] Vaše platby a zálohy\n- ", $last);
        $this->assertSame(range(1, count($r['sources'])), array_column($r['sources'], 0));
        $this->assertStringContainsString('href="' . e(url('/platby')) . '"', assistant_entry_html(['a' => 'Nedoplatek nemáte [1].', 'sources' => $r['sources']]));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDemoAnswersFromHouseDataWithoutAi(): void
    {
        self::fakeSdk();
        self::signIn(2);
        $GLOBALS['DEMO'] = true;
        $r = assistant_ask('Kdy je příští shromáždění?');
        $this->assertStringStartsWith('Ukázka:', $r['text']);
        $this->assertStringContainsString('Příští termíny [1]:', $r['text']);
        $this->assertStringContainsString('Shromáždění vlastníků', $r['text']);
        $this->assertSame([], FakeAssistantClient::$calls, 'no tokens on the demo site');
        $this->assertSame(0, self::aiCharges());
    }

    // ---------- Chytřejší hledání ----------

    public function testTermsSynonymsAndArticleRefs(): void
    {
        $t = assistant_terms('Můžu mít psa?');
        $this->assertSame(3, $t['psa']);
        $this->assertSame(1, $t['zvir']);
        $this->assertSame(3, assistant_terms('Jakou většinou se hlasuje?')['vetsin']);
        $this->assertSame(1, assistant_terms('Jakou většinou se hlasuje?')['usnas']);
        $this->assertArrayNotHasKey('jizdn', assistant_terms('Kolik to stojí?'), 'short synonym keys match exactly');
        $this->assertSame(['12'], assistant_article_refs('Co říká čl. 12 stanov?'));
        $this->assertSame(['XII', '5'], assistant_article_refs('článku xii a § 5'));
        $this->assertSame(['3'], assistant_article_refs('Článek 3'));
        $this->assertSame([], assistant_article_refs('Kdo je členem výboru 2026?'));
        $this->assertSame(1, assistant_count('uklid a klid', 'klid'), 'word start only');
        $this->assertGreaterThan(0.6, assistant_similar('Prosíme neodkládejte kočárky v chodbě domu.', 'Prosíme, neodkládejte kočárky v chodbě domu!'));
        $this->assertLessThan(0.2, assistant_similar('Kočárky v chodbě', 'Parkování ve dvoře'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testArticleReferenceSynonymsAndDedup(): void
    {
        $filler = implode("\n\n", array_map(fn($i) => "Čl. $i Ustanovení\nObecné ustanovení o správě domu číslo $i. " . str_repeat('Lorem ipsum dolor sit amet. ', 5), range(2, 11)));
        // Ukázkové stanovy mají od 12/2026 diakritiku a vlastní čl. 12 – test pracuje jen s vlastními stanovami.
        q("DELETE FROM documents WHERE title = 'Stanovy společenství'");
        self::stanovy('Stanovy', self::STANOVY . "\n\n" . $filler);
        $s = assistant_sources('Co říká čl. 12 stanov?');
        $this->assertSame('Stanovy', $s[0][1]);
        $this->assertStringStartsWith('Čl. 12 Shromáždění', $s[0][3], 'snippet starts at the referenced article');
        $this->assertStringNotContainsString('Čl. 13', $s[0][3], 'and ends before the next one');

        q("INSERT INTO documents (title, category, visibility, original_name, content) VALUES ('Domovní řád', 'zakladni', 'public', 'd.pdf', ?)",
            ["Čl. 7 Zvířata\nChov zvířat v bytě je dovolen, pokud neobtěžují sousedy.\n\nČl. 8 Klid\nNoční klid platí od 22 do 6 hodin."]);
        $s = assistant_sources('Můžu mít doma psa?');
        $this->assertNotEmpty($s, 'synonyms find „zvířata“ for „pes“');
        $this->assertSame('Domovní řád', $s[0][1]);
        $this->assertStringContainsString('Chov zvířat', $s[0][3]);

        $text = 'Prosíme, neodkládejte kola a kočárky v chodbě, překáží při úklidu a požárním zásahu.';
        q("INSERT INTO posts (title, body, visibility, published_at) VALUES ('Kočárky v chodbě', ?, 'public', ?)", [$text, date('Y-m-d')]);
        q("INSERT INTO documents (title, category, visibility, original_name, content) VALUES ('Oznámení kočárky', 'oznameni', 'public', 'o.pdf', ?)", [$text]);
        $s = assistant_sources('Kam s kočárky v chodbě?');
        $this->assertCount(1, array_filter($s, fn($x) => str_contains($x[3], 'požárním zásahu')), 'same text only once');

        // Dlouhý úryvek se zkrátí na věty s hledanými slovy.
        $long = "Čl. 40 Různé\n" . str_repeat('Obecná věta bez souvislosti s dotazem. ', 30) . 'Grilování na balkoně je zakázáno. Platí i pro elektrické grily. ' . str_repeat('Další obecná věta. ', 20);
        q("INSERT INTO documents (title, category, visibility, original_name, content) VALUES ('Pravidla', 'zakladni', 'public', 'p.pdf', ?)", [$long]);
        $s = assistant_sources('Smím grilovat na balkoně?');
        $p = array_values(array_filter($s, fn($x) => $x[1] === 'Pravidla'))[0][3];
        $this->assertStringContainsString('Čl. 40: Grilování na balkoně je zakázáno. Platí i pro elektrické grily.', $p);
        $this->assertLessThan(300, mb_strlen($p));
    }
}
