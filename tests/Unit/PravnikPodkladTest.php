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

        $this->assertTrue(udot_save('per-rollam', 'ne', 'Jen s kvalifikovaným podpisem.', self::K));
        $this->assertFalse(udot_save('per-rollam', 'ano', ''), 'účetní takový bod nemá');
        $this->assertFalse(udot_save('oprava', 'ano', '', self::K), 'právník nemá body účetní');
        udot_save_all(['zmena' => 'ano'], [UDOT_GENERAL => 'Doplnit pojištění.'], self::K);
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
                if (isset($it['link']) && $it['link'][0] !== 'srovnani') {
                    $this->assertTrue($it['link'][0] === '/pruvodce' || isset(PLATFORM_SEO_PAGES[$it['link'][0]]), "$id: veřejná stránka {$it['link'][0]}");
                }
            }
        }
        $this->assertCount($sum, udot_items(self::K), 'klíče bodů se neopakují');
        $this->assertArrayNotHasKey(UDOT_GENERAL, udot_items(self::K));
    }

    /** Právník posuzuje doslovné znění; když se text na webu změní, musí se změnit i tady. */
    public function testQuotesMatchTextsOnTheWeb(): void
    {
        $root = dirname(__DIR__, 2) . '/app/';
        $plain = fn(string $f) => preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('/<\?.*?\?>/s', '', (string) file_get_contents($root . $f)))));
        $sources = PLATFORM_TERMS . str_replace('**', '', PLATFORM_DPA) . DPAZ_R2_TEXT . DPAZ_TEXT . HYBRID_STATUTES_CLAUSE . STATUTE_CHECKS['edoruceni'][3] . dpaz_mail_text('2027-01-31')
            . $plain('help/hlasovani-per-rollam.php') . $plain('views/ext/potvrzeni/print.php') . $plain('views/ext/dopisweb/stranka.php') . $plain('views/ext/zmocneni/poll_print.php') . file_get_contents($root . 'ext/vymahani_lib.php');
        foreach (udot_items(self::K) as $id => $it) {
            foreach ($it['quote'] ?? [] as $q) {
                $this->assertNotSame('', $q, $id);
                if ($id === 'plna-moc') {   // jméno společenství a hlasování doplňuje web
                    $q = 'aby za mě o všech bodech hlasoval(a), a to i podpisem hlasovacího lístku.';
                }
                foreach (preg_split('/\s*…\.?\s*/u', $q, -1, PREG_SPLIT_NO_EMPTY) as $part) {
                    foreach ($id === 'vyzva' ? preg_split('/(?<=\.)\s/u', $part) : [$part] as $sentence) {
                        $this->assertStringContainsString($sentence, $sources, $id);
                    }
                }
            }
        }
    }

    public function testPagesShowItemsAndEscapeNotes(): void
    {
        udot_save('vyzva', 'ne', '<script>x</script>', self::K);
        $data = ['c' => UDOT_KINDS[self::K], 'sections' => udot_sections(self::K), 'answers' => udot_answers(self::K), 'p' => udot_progress(null, self::K)];
        $page = self::view('stranka', $data + ['action' => '/pro-pravnika/x']);
        $this->assertSame(count(udot_items(self::K)) + 1, substr_count($page, 'data-udot-item='));
        $this->assertStringContainsString('href="/pro-pravnika/x/srovnani"', $page);
        $this->assertStringContainsString('Nejsme si jistí', $page);
        $this->assertStringNotContainsString('účetnictví SVJ', $page);
        $this->assertStringNotContainsString('<script>x', $page);
        $console = self::view('console', $data + ['link' => '', 'doneAt' => '']);
        $this->assertStringNotContainsString('<script>x', $console);
        $this->assertStringNotContainsString('/srovnani"', $console, 'bez odkazu nejde srovnání otevřít');
        $this->assertSame('podpora', console_current('/podklad-pravnik')[0]);
        $this->assertArrayNotHasKey('/pro-pravnika', PLATFORM_SEO_PAGES);
    }
}
