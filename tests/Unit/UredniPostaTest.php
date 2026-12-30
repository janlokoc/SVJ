<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úřední pošta (app/ext/uredniposta_lib.php): zpráva z datové schránky (.zfo), lhůty, shrnutí od AI a připomínání. AI se nevolá. */
final class UredniPostaTest extends TestCase
{
    private const QUOTE = 'Námitky lze uplatnit do 10 dnů ode dne doručení tohoto oznámení.';
    private array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('help_link')) {
            $route = function (): void {};   // trasy se jen načtou kvůli funkcím
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $this->wipe();
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        $this->wipe();
        parent::tearDown();
    }
    private function wipe(): void
    {
        upo_ready();
        foreach (all('SELECT id FROM upo_msgs') as $m) {
            upo_delete((int) $m['id']);
        }
    }
    /** Podepsaná zpráva ve tvaru, jaký popisuje dokumentace webových služeb datových schránek. */
    private function zfo(string $id = '1234567', string $pre = '', string $root = 'dmReturnedMessage'): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . $pre . '<q:R xmlns:q="http://isds.czechpoint.cz/v20/message"><q:' . $root . '><p:dmDm xmlns:p="http://isds.czechpoint.cz/v20"><p:dmID>' . $id . '</p:dmID>'
            . '<p:dmSender>Městský úřad Vzorov</p:dmSender><p:dmAnnotation>Oznámení &lt;b&gt;řízení&lt;/b&gt;</p:dmAnnotation><p:dmSenderRefNumber>MUV/77</p:dmSenderRefNumber><p:dmFiles>'
            . '<p:dmFile dmFileDescr="../../oznameni.csv"><p:dmEncodedContent>' . base64_encode("Oznámení o řízení\n" . self::QUOTE . "\n") . '</p:dmEncodedContent></p:dmFile>'
            . '<p:dmFile dmFileDescr="skript.php"><p:dmEncodedContent>' . base64_encode('<?php echo 1;') . '</p:dmEncodedContent></p:dmFile>'
            . '</p:dmFiles></p:dmDm><q:dmDeliveryTime>2027-01-04T09:00:00.000+01:00</q:dmDeliveryTime><q:dmAcceptanceTime>2027-01-05T23:30:00.000Z</q:dmAcceptanceTime></q:' . $root . '></q:R>';
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $crt = openssl_csr_sign(openssl_csr_new(['commonName' => 'zkouska'], $key), null, $key, 1);
        [$in, $out] = [tempnam(sys_get_temp_dir(), 'upo'), tempnam(sys_get_temp_dir(), 'upo')];
        file_put_contents($in, $xml);
        openssl_cms_sign($in, $out, $crt, $key, [], OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER);
        $data = (string) file_get_contents($out);
        unlink($in);
        unlink($out);
        return $data;
    }
    private function fake(array $x): void
    {
        $GLOBALS['AIF_FAKE'] = function (string $system, string $prompt) use ($x): array {
            $this->prompts[] = $prompt;
            return isset($x['error']) ? $x : ['text' => json_encode($x, JSON_UNESCAPED_UNICODE)];
        };
    }
    private function letter(array $in = []): int
    {
        $r = upo_create([['dopis-' . bin2hex(random_bytes(3)) . '.csv', 'Dopis ' . bin2hex(random_bytes(6)) . "\n" . self::QUOTE . "\n"]], $in);
        $this->assertIsArray($r);
        return $r['id'];
    }

    public function testZfoGivesMetadataAndFiles(): void
    {
        $r = upo_create([['zprava.zfo', $this->zfo()]], ['subject' => 'tohle neplatí', 'delivered_on' => '2020-01-01'], 'Jana');
        $this->assertIsArray($r);
        $m = upo_get($r['id']);
        $this->assertSame(['1234567', 'Městský úřad Vzorov', 'MUV/77', 'Oznámení <b>řízení</b>', '2027-01-04'], [$m['ds_id'], $m['sender'], $m['ref_no'], $m['subject'], $m['arrived_on']]);
        $this->assertSame('2027-01-06', $m['delivered_on'], 'čas v UTC se převádí na český den');
        $names = array_column(upo_files($r['id']), 'original_name');
        $this->assertSame(['zprava.zfo', 'oznameni.csv'], $names, 'cesta v názvu přílohy se zahodí a nepovolený typ se neuloží');
        $this->assertStringContainsString('skript.php', implode(' ', $r['warn']), 'vynechanou přílohu web pojmenuje');
        $again = upo_create([['jinak.zfo', $this->zfo()]], []);
        $this->assertTrue($again['dup']);
        $this->assertSame($r['id'], $again['id'], 'stejná zpráva se nezaloží dvakrát');
    }
    public function testBadZfoIsRefused(): void
    {
        $this->assertIsString(upo_create([['x.zfo', 'nesmysl']], []));
        $this->assertIsString(upo_zfo($this->zfo('1', '<!DOCTYPE q [<!ENTITY a "b">]>')), 'soubor s DOCTYPE se nečte');
        $signed = $this->zfo();
        $this->assertIsString(upo_zfo(str_replace('Vzorov', 'Vzoruv', $signed)), 'změněný obsah nesedí k podpisu');
        $this->assertIsString(upo_create([['a.zfo', $signed], ['b.zfo', $signed]], []), 'každá zpráva zvlášť');
        $this->assertSame([], upo_list('open'));
    }
    public function testDeadlinesAreCountedByWeb(): void
    {
        $this->assertSame('2027-01-15', upo_deadline('2027-01-05', 10, 'd'));
        $this->assertSame('2027-01-19', upo_deadline('2027-01-05', 2, 't'));
        $this->assertSame('2027-02-28', upo_deadline('2027-01-31', 1, 'm'), 'kratší měsíc končí posledním dnem');
        $this->assertSame('2028-01-15', upo_deadline('2027-12-15', 1, 'm'));
        $this->assertSame('2027-01-11', upo_deadline('2027-01-08', 1, 'pd'));
        $this->assertSame('', upo_deadline('', 10, 'd'));
        $this->assertSame('2027-01-18', upo_fiction('2027-01-07'), '10. den je neděle, platí pondělí');
        $this->assertSame('1 den, 3 dny, 10 dnů', implode(', ', [upo_count(1, 'd'), upo_count(3, 'd'), upo_count(10, 'd')]));
    }
    public function testAiReadsAndWaitsForConfirmation(): void
    {
        $id = $this->letter(['delivered_on' => '2026-12-01']);
        $this->fake(['summary' => 'Úřad oznamuje řízení.', 'sender' => 'Městský úřad Vzorov', 'subject' => 'Nástavba', 'steps' => ['Podat námitky', ['x']], 'deadlines' => [
            ['what' => 'Podat námitky', 'count' => 10, 'unit' => 'd', 'from' => 'doruceni', 'quote' => self::QUOTE], ['what' => 'Vymyšlená', 'date' => '2027-01-15', 'quote' => 'Tohle ve zprávě není.'], ['what' => 'bez délky'], 'nesmysl']]);
        $this->assertNull(upo_ai_read($id));
        $this->assertStringContainsString(self::QUOTE, $this->prompts[0], 'text přílohy jde do dotazu');
        $m = upo_get($id);
        $this->assertSame(['Městský úřad Vzorov', 'Nástavba', ''], [$m['sender'], $m['subject'], $m['deadline']], 'AI doplní prázdné údaje, termín sama nenastaví');
        $p = upo_proposals($m);
        $this->assertCount(2, $p);
        $this->assertSame(['2026-12-11', true], [$p[0]['due'], $p[0]['found']]);
        $this->assertSame(['2027-01-15', false], [$p[1]['due'], $p[1]['found']], 'na smyšlenou citaci web upozorní');
        $m['delivered_on'] = '';
        $this->assertSame('', upo_proposals($m)[0]['due'], 'bez dne doručení web datum nehádá');
    }
    public function testAiErrorKeepsMessage(): void
    {
        $id = $this->letter(['subject' => 'Dopis']);
        $this->fake(['error' => 'Služba AI teď neodpovídá.']);
        $this->assertSame('Služba AI teď neodpovídá.', upo_ai_read($id));
        $this->fake(['summary' => '']);
        $this->assertIsString(upo_ai_read($id));
        $this->assertSame([], upo_get($id)['ai']);
    }
    public function testConfirmedDeadlineIsWatchedAndRemindedOnce(): void
    {
        $id = $this->letter(['subject' => 'Výzva úřadu', 'delivered_on' => '2026-12-01']);
        $today = '2027-02-01';
        $mine = fn(string $day) => array_values(array_filter(ap_src_posta($day), fn($i) => str_contains(json_encode($i, JSON_UNESCAPED_UNICODE), 'Výzva úřadu')));
        $this->assertStringContainsString('Projít úřední zprávu', json_encode($mine($today), JSON_UNESCAPED_UNICODE), 'neposouzená zpráva se připomíná');
        $this->assertIsString(upo_watch($id, '1. 2. 2027', ''));
        $this->assertNull(upo_watch($id, '2027-02-20', 'Podat námitky'));
        $this->assertStringContainsString('Odpovědět úřadu', json_encode($mine($today), JSON_UNESCAPED_UNICODE));
        $this->assertSame([], $mine('2027-01-01'), 'vzdálený termín nezahlcuje');
        $this->assertSame(0, upo_daily('2027-02-10'));
        $this->assertSame(1, upo_daily('2027-02-17'));
        $this->assertSame(0, upo_daily('2027-02-18'), 'podruhé až den předem');
        $this->assertSame(1, upo_daily('2027-02-19'));
        $this->assertSame(0, upo_daily('2027-02-19'));
        $this->assertStringContainsString('Podat námitky', quoted_printable_decode(str_replace('=\\r\\n', '', $this->mails()[0]['body'])));
        upo_watch($id, '2027-02-25', '');
        upo_set_status($id, 'done', 'Jana');
        $this->assertSame(0, upo_daily('2027-02-24'), 'vyřízená zpráva se nepřipomíná');
        $this->assertSame([], $mine('2027-02-24'));
    }
    public function testEditionAndPriceList(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['uredni-posta'][0]);
        $this->assertSame('Premium', PLANNED_FEATURES['datova-schranka'][2], 'automatické stahování patří do Premium');
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_editions.php');
        $this->assertSame(2, substr_count($src, "'Úřední pošta"), 'v plném i krátkém ceníku');
    }
    public function testViewsEscapeAndDeleteRemovesFiles(): void
    {
        $r = upo_create([['zprava.zfo', $this->zfo()]], []);
        $file = UPLOAD_DIR . '/' . upo_files($r['id'])[1]['filename'];
        $this->assertFileExists($file);
        $view = function (string $name, array $vars): string {
            extract($vars);
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/uredniposta/' . $name . '.php';
            return (string) ob_get_clean();
        };
        $m = upo_get($r['id']);
        $html = $view('list', ['open' => upo_list('open'), 'done' => [], 'today' => '2027-01-10']) . $view('detail', ['m' => $m, 'files' => upo_files($r['id']), 'proposals' => [], 'today' => '2027-01-10']);
        $this->assertStringNotContainsString('<b>řízení', $html);
        $this->assertStringContainsString('&lt;b&gt;řízení', $html);
        upo_delete($r['id']);
        $this->assertFileDoesNotExist($file);
        $this->assertNull(upo_get($r['id']));
    }
}
