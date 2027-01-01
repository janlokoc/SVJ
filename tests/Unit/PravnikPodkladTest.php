<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Podklad pro právníka (app/ext/ucetnidotaz_lib.php, druh 'pravnik'): vlastní odkaz a odpovědi, citace shodné s texty na webu. */
final class PravnikPodkladTest extends TestCase
{
    private const K = 'pravnik';

    protected function setUp(): void
    {
        parent::setUp();
        udot_schema();
        foreach (UDOT_KINDS as $c) {
            pq('DELETE FROM ' . $c['table']);
            pset_save($c['set'] . '_code', '');
            pset_save($c['set'] . '_done_at', '');
            pset_save($c['done'] ?? $c['set'] . '_done_at', '');
        }
    }
    private static function view(string $name, array $data): string
    {
        extract($data);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/podklad/' . $name . '.php';
        return (string) ob_get_clean();
    }

    public function testLinkAndAnswersAreSeparateFromAccountant(): void
    {
        udot_code_new(self::K);
        $code = udot_code(self::K);
        $this->assertStringEndsWith('/pro-pravnika/' . $code, udot_link(self::K));
        $this->assertTrue(udot_code_ok($code, self::K));
        $this->assertFalse(udot_code_ok($code), 'odkaz pro právníka neotevře podklad pro účetní');
        $this->assertFalse(udot_code_ok('', self::K));
        $this->assertSame('', udot_link());

        $this->assertTrue(udot_save('k2-smlouva', 'ne', 'Smyšlená poznámka.', self::K));
        $this->assertFalse(udot_save('k2-smlouva', 'ano', ''), 'účetní takový bod nemá');
        $this->assertFalse(udot_save('oprava', 'ano', '', self::K), 'právník nemá body účetní');
        udot_save_all(['k2-zasady' => 'ano'], [udot_general(self::K) => 'Poznámka k celku.'], self::K);
        $this->assertSame(['total' => count(udot_items(self::K)), 'done' => 2, 'ano' => 1, 'ne' => 1, 'note' => 0], udot_progress(null, self::K));
        $this->assertSame([], udot_answers());
    }

    public function testFinishMailsOperatorAndClosesTask(): void
    {
        $prev = pset('contact_email');
        pset_save('contact_email', 'provoz@example.cz');
        $before = count($this->mails());
        $this->assertFalse(operator_todo()['podklad-pravnik']['ready']);
        udot_finish(self::K);
        udot_finish(self::K);
        $this->assertTrue(operator_todo()['podklad-pravnik']['ready']);
        $this->assertFalse(operator_todo()['podklad-ucetni']['ready']);
        pset_save('contact_email', $prev);
        $this->assertCount($before + 1, $this->mails());
    }

    public function testDataIsComplete(): void
    {
        $sum = 0;
        foreach (udot_sections(self::K) as $s) {
            $sum += count($s['items']);
            foreach ($s['items'] as $id => $it) {
                $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $id);
                $this->assertNotSame([], $it['text'], $id);
                $this->assertStringEndsWith('?', $it['question'] ?? UDOT_KINDS[self::K]['question'], $id);
                if (isset($it['link']) && $it['link'][0] !== 'smlouva') {
                    $this->assertTrue($it['link'][0] === '/pruvodce' || isset(PLATFORM_SEO_PAGES[$it['link'][0]]), "$id: veřejná stránka {$it['link'][0]}");
                }
            }
        }
        $this->assertCount($sum, udot_items(self::K), 'klíče bodů se neopakují');
        $this->assertArrayNotHasKey(UDOT_GENERAL, udot_items(self::K));
    }

    /** Druhé kolo (1/2027): stejný odkaz, nové body nesmí vypadat jako zodpovězené a první odpovědi zůstanou v konzoli. */
    public function testSecondRoundKeepsLinkAndFirstAnswers(): void
    {
        udot_code_new(self::K);
        $link = udot_link(self::K);
        $now = date('Y-m-d H:i:s');
        foreach ([['zasady', 'ne', 'Stará poznámka <b>x</b>'], [UDOT_GENERAL, '', 'Stará poznámka k celku']] as [$item, $answer, $note]) {
            pq('INSERT INTO lawyer_answers (item, answer, note, updated_at) VALUES (?, ?, ?, ?)', [$item, $answer, $note, $now]);
        }
        pset_save('pdot_done_at', '2027-01-01 23:03:00');
        $old = array_merge(...array_map(fn($s) => array_keys($s[1]), require dirname(__DIR__, 2) . '/app/pravnik_kolo1_data.php'));
        $this->assertCount(40, array_unique($old));
        $this->assertSame([], array_intersect($old, array_keys(udot_items(self::K))), 'nové body mají nové klíče');
        $this->assertSame(0, udot_progress(null, self::K)['done']);
        $this->assertSame('', udot_done_at(self::K));
        $this->assertFalse(operator_todo()['podklad-pravnik']['ready'], 'úkol je znovu otevřený');
        $this->assertSame($link, udot_link(self::K));
        $answers = udot_answers(self::K);
        $data = ['c' => UDOT_KINDS[self::K], 'sections' => udot_sections(self::K), 'answers' => $answers, 'p' => udot_progress(null, self::K), 'general' => udot_general(self::K), 'archive' => udot_archive(self::K, $answers)];
        $this->assertStringNotContainsString('Stará poznámka', self::view('stranka', $data + ['action' => '/x']));
        $console = self::view('console', $data + ['link' => $link, 'doneAt' => '']);
        $this->assertStringContainsString('První kolo', $console);
        $this->assertStringContainsString('20. Zásady ochrany osobních údajů', $console);
        $this->assertStringContainsString('Stará poznámka &lt;b&gt;', $console);
        $this->assertStringContainsString('Stará poznámka k celku', $console);
        $this->assertSame([], udot_archive('ucetni', $answers));
    }

    /** Citace bez slova „Návrh“ v názvu musí být doslova na webu; návrh smlouvy se jako platný neukazuje. */
    public function testQuotesMatchTextsOnTheWeb(): void
    {
        $root = dirname(__DIR__, 2) . '/app/';
        $sources = PLATFORM_TERMS . preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('/<\?.*?\?>/s', '', (string) file_get_contents($root . 'views/ext/potvrzeni/print.php')))));
        foreach (udot_items(self::K) as $id => $it) {
            foreach (str_starts_with($it['title'], 'Návrh') ? [] : ($it['quote'] ?? []) as $q) {
                $this->assertStringContainsString($q, $sources, $id);
            }
        }
        $draft = require $root . 'pravnik_navrh_smlouvy.php';
        $this->assertSame(6, preg_match_all('/^## \d\. /m', $draft));
        $this->assertStringContainsString(DPAZ_TEXT, $draft);
        $this->assertStringContainsString(strtok(DPAZ_R2_TEXT, '.') . '.', $draft);   // návrh odstavec zpřesňuje, platné znění se bez oznámení nemění
        $this->assertStringContainsString('a kdyby pozbyl platnosti, standardními smluvními doložkami', $draft);
        $this->assertStringContainsString('Zatím neplatí', (string) file_get_contents($root . 'ext/site_ucetnidotaz.php'));
    }

    public function testPagesShowItemsAndEscapeNotes(): void
    {
        udot_save('k2-kredit', 'ne', '<script>x</script>', self::K);
        $data = ['c' => UDOT_KINDS[self::K], 'sections' => udot_sections(self::K), 'answers' => udot_answers(self::K), 'p' => udot_progress(null, self::K), 'general' => udot_general(self::K), 'archive' => []];
        $page = self::view('stranka', $data + ['action' => '/pro-pravnika/x']);
        $this->assertSame(count(udot_items(self::K)) + 1, substr_count($page, 'data-udot-item='));
        $this->assertStringContainsString('href="/pro-pravnika/x/smlouva"', $page);
        $this->assertStringContainsString('Nejsme si jistí', $page);
        $this->assertStringNotContainsString('účetnictví SVJ', $page);
        $this->assertStringNotContainsString('<script>x', $page);
        $console = self::view('console', $data + ['link' => '', 'doneAt' => '']);
        $this->assertStringNotContainsString('<script>x', $console);
        $this->assertStringNotContainsString('/smlouva"', $console, 'bez odkazu nejde návrh otevřít');
        $this->assertSame('podpora', console_current('/podklad-pravnik')[0]);
        $this->assertArrayNotHasKey('/pro-pravnika', PLATFORM_SEO_PAGES);
    }
}
