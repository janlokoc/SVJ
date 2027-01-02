<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dopisy výborům z konzole (app/ext/posta_lib.php): seznam adres, potvrzení, odeslání a úklid. Síť nahrazuje falešná pošta. */
final class PostaTest extends TestCase
{
    private array $prev = [];
    private int $calls = 0;
    private string $last = '';

    protected function setUp(): void
    {
        parent::setUp();
        posta_ready();
        pq('DELETE FROM operator_letters');
        pq('DELETE FROM operator_batches');
        dopis_config(['user' => 'zkouska', 'password' => 'tajne']);
        $this->prev = [pset('op_name'), pset('op_address')];
        pset_save('op_name', 'Provozovatel Vzorový');
        pset_save('op_address', 'Zkušební 1, 602 00 Brno');
        $this->calls = 0;
    }
    protected function tearDown(): void
    {
        foreach (posta_batches() as $b) {
            @unlink(UPLOAD_DIR . '/' . $b['file']);
        }
        pq('DELETE FROM operator_letters');
        pq('DELETE FROM operator_batches');
        pset_save('op_name', $this->prev[0]);
        pset_save('op_address', $this->prev[1]);
        dopis_transport(null, true);
        dopis_config(false);
        parent::tearDown();
    }
    private function reply(int $status, string $body): void
    {
        dopis_transport(function (string $m, string $url, array $h, ?string $b) use ($status, $body): array {
            $this->calls++;
            $this->last = (string) $b;
            return ['status' => $status, 'body' => $body];
        });
    }
    private const OK = '<zakazka><chyby stav="0"></chyby><kod_objednavky>2026_1</kod_objednavky><podaci_cislo></podaci_cislo><datum_podani>2026-12-28</datum_podani></zakazka>';
    private const CSV = "\xEF\xBB\xBFNázev;K rukám;Ulice;Město;PSČ;Země\nSpolečenství vlastníků Zahradní 12;Výbor společenství;Zahradní 12;Brno;602 00;Česká republika\nSVJ Vzorová 3;;Vzorová 3;Olomouc;77900;\n";
    private function draft(string $csv = self::CSV): int
    {
        [$err, $id] = posta_draft('Zkouška', 'obyc', dopis_letter_pdf('Dopis', 'Text')->output(), $csv);
        $this->assertSame('', $err);
        return $id;
    }

    public function testCsvColumnsNamesAndErrors(): void
    {
        [$err, $rows] = posta_parse_csv(self::CSV);
        $this->assertSame(['', 2], [$err, count($rows)]);
        $this->assertSame(['company' => 'Společenství vlastníků Zahradní 12', 'name' => 'Výbor společenství', 'street' => 'Zahradní 12', 'zip' => '60200', 'city' => 'Brno', 'ico' => '', 'greeting' => '', 'problem' => ''], $rows[0]);
        $this->assertSame('SVJ Zahradní 12, 14, 16, Brno', posta_company('Společenství vlastníků jednotek domu Zahradní 12, 14, 16, Brno'));
        $this->assertSame('SVJ Zahradní 910/15, Brno-Střed', posta_company('Společenství vlastníků pro dům Zahradní 910/15, Brno-Střed'));
        $this->assertStringContainsString('sloupců', posta_parse_csv("a;b\n1;2\n")[0]);
        $this->assertStringContainsString('UTF-8', posta_parse_csv("N\xE1zev;Ulice\n")[0]);
        $head = "Název,Ulice,Město,PSČ,Země\n";
        $p = array_column(posta_parse_csv($head . "SVJ A,Dlouhá 1,Brno,60200,\nSVJ B,Dlouhá 1,Brno,602 00,\nSVJ C,Dlouhá,Brno,60200,\nSVJ D,Dlouhá 4,Košice,04001,Slovensko\n" . str_repeat('x', 51) . ",Dlouhá 5,Brno,60200,\n")[1], 'problem');
        $this->assertSame('', $p[0]);
        $this->assertStringContainsString('dvakrát', $p[1]);
        $this->assertStringContainsString('číslo domu', $p[2]);
        $this->assertStringContainsString('České republice', $p[3]);
        $this->assertStringContainsString('50 znaků', $p[4]);
    }
    public function testNothingLeavesBeforeConfirmation(): void
    {
        $this->reply(200, self::OK);
        $id = $this->draft();
        posta_run();
        posta_daily();
        $this->assertSame(0, $this->calls);
        dopis_config([]);
        $this->assertStringContainsString('účet', posta_confirm($id));
        dopis_config(['user' => 'zkouska', 'password' => 'tajne']);
        $this->assertSame('', posta_confirm($id));
        $this->assertNotSame('', posta_confirm($id), 'druhé kliknutí nic neudělá');
        $this->assertSame(['sent' => 2, 'failed' => 0, 'left' => 0, 'error' => ''], posta_run());
        $this->assertStringContainsString('<odsfirma>Provozovatel Vzorový</odsfirma>', $this->last);
        $this->assertStringContainsString('<adrfirma>SVJ Vzorová 3</adrfirma>', $this->last);
        posta_run();
        $this->assertSame(2, $this->calls, 'odeslaný dopis se neposílá znovu');
        $this->assertFalse(posta_delete($id), 'odeslanou zásilku smazat nejde');
    }
    public function testBadAddressIsSkippedAndRepeatIsRefused(): void
    {
        $this->reply(200, self::OK);
        $id = $this->draft("Název;Ulice;Město;PSČ\nSVJ A;Dlouhá 1;Brno;60200\nSVJ B;Dlouhá;Brno;60200\n");
        posta_confirm($id);
        $this->assertSame(1, posta_run()['sent']);
        $this->assertSame(['draft', 'sent'], array_column(posta_batch($id)['letters'], 'status'));
        $again = posta_batch($this->draft("Název;Ulice;Město;PSČ\nSVJ A;Dlouhá 1;Brno;602 00\n"));
        $this->assertStringContainsString('už dopis šel', $again['letters'][0]['problem']);
        $this->assertNotSame('', posta_confirm((int) $again['id']));
    }
    public function testOutageKeepsLettersAndDailyFinishes(): void
    {
        $id = $this->draft();
        posta_confirm($id);
        $this->reply(0, '');
        $this->assertSame([0, 2], [posta_run()['sent'], (int) posta_batches()[0]['waiting']]);
        $this->reply(200, self::OK);
        posta_daily();
        $this->assertSame(2, (int) posta_batches()[0]['sent']);
    }
    /** Připomínka příspěvku: až po opravdové zásilce, ne po zkušebním dopisu sobě; „Hotovo“ ji schová na obou místech. */
    public function testFacebookPostReminderAfterCampaign(): void
    {
        $todo = fn(): array => operator_todo()['prispevek-dopisy'];
        $page = function (int $id): string {
            [$batch, $sender, $ready] = [posta_batch($id), posta_sender(), true];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/dopisy/console_batch.php';
            return (string) ob_get_clean();
        };
        try {
            $this->assertTrue($todo()['parked'], 'před odesláním nečeká');
            $this->reply(200, self::OK);
            $one = $this->draft(implode("\n", array_slice(explode("\n", self::CSV), 0, 2)) . "\n");
            posta_confirm($one);
            posta_run();
            $this->assertSame(1, $this->calls);
            $this->assertTrue($todo()['parked'], 'zkušební dopis sobě připomínku nespustí');
            $this->assertStringNotContainsString('id="prispevek"', $page($one));

            $all = $this->draft("Název;Ulice;Město;PSČ\nSVJ Vzorová 5;Vzorová 5;Brno;60200\nSVJ Vzorová 7;Vzorová 7;Brno;60200\n");
            $this->assertStringNotContainsString('id="prispevek"', $page($all), 'návrh ještě neodešel');
            posta_confirm($all);
            posta_run();
            $this->assertSame([false, true, false], [$todo()['parked'], $todo()['priority'], $todo()['ready']]);
            $this->assertStringContainsString('Přišel Vám od nás dopis?', $page($all));
            $this->assertStringNotContainsString('id="prispevek"', $page($one));
            pset_save('todo_done_prispevek-dopisy', '1');
            $this->assertTrue($todo()['ready']);
            $this->assertStringNotContainsString('id="prispevek"', $page($all));
            pset_save('todo_done_prispevek-dopisy', '');
            pq("UPDATE operator_letters SET provider = 'log'");
            $this->assertTrue($todo()['parked'], 'zkouška bez pošty se nepočítá');
        } finally {
            pq("DELETE FROM platform_settings WHERE key = 'todo_done_prispevek-dopisy'");
            pset('__reset');
        }
    }
    public function testDeleteAndRetention(): void
    {
        $id = $this->draft();
        $file = UPLOAD_DIR . '/' . posta_batch($id)['file'];
        $this->assertFileExists($file);
        $this->assertTrue(posta_delete($id));
        $this->assertFileDoesNotExist($file);
        $id = $this->draft();
        pq('UPDATE operator_batches SET created_at = ?', [date('Y-m-d H:i:s', strtotime('-13 months'))]);
        posta_daily();
        $this->assertNull(posta_batch($id));
        $this->assertStringContainsString('PDF', posta_draft('x', 'obyc', 'text', self::CSV)[0]);
    }
}
