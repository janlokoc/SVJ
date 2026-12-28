<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Papírové dopisy přes DopisOnline (app/ext/dopisy_lib.php): adresy, požadavek a odpovědi pošty, cena, kredit, výpadky a napojení na shromáždění. Síť nahrazuje falešná pošta. */
final class DopisyTest extends TestCase
{
    private int $ledger = 0;
    private int $event = 0;
    private int $unit = 0;
    private array $contact = [];
    private string $address = '';
    /** @var list<array{url: string, body: string}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        dopis_config(['user' => 'zkouska', 'password' => 'tajne-heslo']);
        pset_save('beta_dopisy', 'on');
        dopisy_ready();
        assembly_ready();
        $this->ledger = (int) pq('SELECT COALESCE(MAX(id), 0) FROM credit_ledger')->fetchColumn();
        $this->address = (string) setting('address');
        $this->set('address', 'Zahradní 12, 602 00 Brno');
        q('INSERT INTO events (title, event_date, event_time, place, note, program, kind) VALUES (?,?,?,?,?,?,?)', ['Shromáždění zkouška', date('Y-m-d', strtotime('+40 days')), '18:00', 'společenská místnost', '', '', ASSEMBLY_KIND]);
        $this->event = (int) db()->lastInsertId();
        $u = all_units()[0];
        $this->unit = (int) $u['id'];
        $this->contact = [$u['owner_contact'], $u['owner_note']];
        q('UPDATE units SET owner_contact = ?, owner_note = ? WHERE id = ?', ['Zkušební 5, 602 00 Brno', 'Jan Vzorový', $this->unit]);
    }
    protected function tearDown(): void
    {
        dopis_transport(null, true);
        array_map('unlink', glob(UPLOAD_DIR . '/dopis-*.pdf') ?: []);
        q('DELETE FROM letters');
        q('DELETE FROM events WHERE id = ?', [$this->event]);
        q('UPDATE units SET owner_contact = ?, owner_note = ? WHERE id = ?', [...$this->contact, $this->unit]);
        $this->set('address', $this->address);
        pq('DELETE FROM credit_ledger WHERE id > ?', [$this->ledger]);
        pq("DELETE FROM platform_settings WHERE key LIKE 'dopis_price%' OR key = 'beta_dopisy'");
        pset('__reset');
        dopis_config(false);
        parent::tearDown();
    }
    private function set(string $k, string $v): void
    {
        q('DELETE FROM settings WHERE `key` = ?', [$k]);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
        setting('__reset');
    }
    private static function ok(string $tracking = ''): array
    {
        return ['status' => 200, 'body' => '<?xml version="1.0" encoding="UTF-8"?><zakazka><chyby stav="0"></chyby><kod_objednavky>20261228_1</kod_objednavky><podaci_cislo>' . $tracking . '</podaci_cislo><datum_podani>2026-12-28</datum_podani></zakazka>'];
    }
    private static function error(int $status, int $code, string $text, string $order = ''): array
    {
        return ['status' => $status, 'body' => "<zakazka><chyby stav=\"1\"><prenos stav=\"1\"><chyba kod=\"$code\"><popis>$text</popis></chyba></prenos></chyby><kod_objednavky>$order</kod_objednavky><podaci_cislo>" . ($order !== '' ? 'RR1F' : '') . '</podaci_cislo><datum_podani>' . ($order !== '' ? '2026-12-28' : '') . '</datum_podani></zakazka>'];
    }
    private function post(array ...$replies): void
    {
        $this->calls = [];
        dopis_transport(function (string $m, string $url, array $h, ?string $body) use (&$replies): array {
            $this->calls[] = ['url' => $url, 'body' => (string) $body];
            return array_shift($replies) ?? self::ok();
        });
    }
    private function draft(array $row = [], array $in = [], string $kind = 'pozvanka'): array
    {
        $src = dopisy_source($kind, $this->event, true);
        $key = $this->unit . '-0';
        return dopisy_draft($src, $in + ['konec' => '1', 'type' => 'dop', 'body' => 'Zveme Vás na shromáždění.', 'r' => [$key => $row + ['on' => '1', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'city' => '602 00 Brno']]]);
    }
    private function credit(int $kc = 1000): void
    {
        credit_add(TENANT, $kc * 100, 'fix', 'test dopisy');
    }
    private function letter(): array
    {
        return one('SELECT * FROM letters ORDER BY id DESC LIMIT 1');
    }

    public function testAddressesFromUnitRecords(): void
    {
        $a = fn(string $contact, string $owner = 'Jan Vzorový') => dopis_unit_addresses(['owner_contact' => $contact, 'owner_note' => $owner]);
        $this->assertSame([['name' => 'Jan Vzorový', 'street' => 'Zahradní 12', 'zip' => '60200', 'city' => 'Brno']], $a('Zahradní 12, 602 00 Brno'));
        $this->assertSame('Eva Nová', $a('Eva Nová: Dlouhá 3, 11000 Praha 1')[0]['name']);
        $this->assertSame(['name' => 'Eva Nová', 'street' => 'Dlouhá 3', 'zip' => '11000', 'city' => 'Praha 1'], $a('Eva Nová, Dlouhá 3, 110 00 Praha 1')[0]);
        $two = $a("Eva Nová: Dlouhá 3, 110 00 Praha 1\nPetr Nový: Krátká 1, 602 00 Brno");
        $this->assertCount(2, $two, 'spoluvlastníci na různých adresách = dva dopisy');
        $same = $a("Eva Nová: Dlouhá 3, 110 00 Praha 1\nPetr Nový: Dlouhá 3, 110 00 Praha 1");
        $this->assertSame(['Eva Nová, Petr Nový'], array_column($same, 'name'), 'stejná adresa = jeden dopis');
        $this->assertSame('', $a('602 123 456')[0]['zip'], 'telefon není adresa');
        $this->assertCount(1, $a(''), 'bez adresy zůstane řádek k doplnění');
    }
    public function testAddressErrors(): void
    {
        $ok = ['name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'zip' => '60200', 'city' => 'Brno'];
        $this->assertSame('', dopis_address_error($ok));
        foreach ([['name' => ''], ['name' => str_repeat('á', 51)], ['street' => ''], ['street' => 'Zkušební'], ['street' => str_repeat('a', 45) . '1'], ['zip' => 'ABC'], ['city' => ''], ['city' => str_repeat('b', 51)]] as $bad) {
            $this->assertNotSame('', dopis_address_error($bad + $ok), json_encode($bad));
        }
        [$errors] = $this->draft(['city' => 'Brno']);
        $this->assertStringContainsString('602 00 Brno', implode(' ', $errors));
    }
    public function testXmlHasAddressCodesAndPdf(): void
    {
        $xml = simplexml_load_string(dopis_xml(['type' => 'dod', 'name' => "Jan & <Syn>\x01", 'street' => 'Zkušební 5', 'zip' => '60200', 'city' => 'Brno'], dopis_sender(), ['%PDF-a', '%PDF-b']));
        $this->assertSame(['100171', '51+1k+3', 'Jan & <Syn>', '60200', 'Zahradní 12'], [(string) $xml->typvyplatneho, (string) $xml->sluzby, (string) $xml->adrosoba, (string) $xml->adrpsc, (string) $xml->odsulice]);
        $this->assertSame('%PDF-b', base64_decode((string) $xml->soubory->soubor[1]->dataSoubor));
        $this->assertSame(['100195', '1k'], array_slice(DOPIS_TYPES['obyc'], 2));
        $this->assertSame(['100169', '51+1k'], array_slice(DOPIS_TYPES['dop'], 2));
    }
    public function testResponses(): void
    {
        $r = dopis_parse_response(...array_values(self::ok('RR123F')));
        $this->assertSame(['sent', 'RR123F', '2026-12-28'], [$r['state'], $r['tracking'], $r['date']]);
        $this->assertSame('sent', dopis_parse_response(...array_values(self::error(409, -35, 'Zásilka již existuje', '2026_1')))['state'], 'zdvojená zásilka = už u pošty je');
        $bad = dopis_parse_response(...array_values(self::error(400, -28, 'PSČ není validní')));
        $this->assertSame('failed', $bad['state']);
        $this->assertStringContainsString('PSČ není validní', $bad['error']);
        $this->assertSame('later', dopis_parse_response(...array_values(self::error(403, -8, 'heslo')))['state']);
        $this->assertSame('later', dopis_parse_response(429, '')['state']);
        foreach ([[0, ''], [500, '<html>'], [503, ''], [200, 'nesmysl']] as [$s, $b]) {
            $this->assertSame('unsure', dopis_parse_response($s, $b)['state']);
        }
    }
    public function testPriceBySheetsAndConsoleSetting(): void
    {
        $this->assertSame([3900, 9500, 13500], array_map('dopis_price_h', array_keys(DOPIS_TYPES)));
        $this->assertSame(4500, dopis_price_h('obyc', 3));
        credit_prices_save(['dopis_price_obyc_h' => '42,50']);
        $this->assertSame(4250, dopis_price_h('obyc'));
    }
    public function testPdfPagesAndLetter(): void
    {
        $pdf = dopis_letter_pdf('Pozvánka', str_repeat("Řádek dopisu s háčky a čárkami.\n", 90));
        $this->assertSame(3, $pdf->pageCount());
        $this->assertSame(3, dopis_pdf_pages($pdf->output()));
        $this->assertSame(0, dopis_pdf_pages('není PDF'));
        $this->assertSame(0, dopis_pdf_pages("%PDF-1.4\n1 0 obj << /Type /Page >> endobj trailer << /Encrypt 5 0 R >>"), 'zamčené PDF');
        $this->assertSame(2, dopis_pdf_pages("%PDF-1.5\n1 0 obj << /Type /ObjStm /N 2 >> stream\n" . gzcompress('<< /Type /Page >> << /Type/Page/X 1 >> << /Type /Pages >>') . "\nendstream endobj"));
    }
    public function testInviteBodyForPaper(): void
    {
        $body = dopis_invite_body(one('SELECT * FROM events WHERE id = ?', [$this->event]));
        $this->assertStringContainsString('společenská místnost', $body);
        $this->assertStringContainsString('v 18:00', $body);
        $this->assertStringContainsString('plné moci', $body);
        $this->assertStringNotContainsString('kliknutí', $body);
        $this->assertStringContainsString('[doplnit program]', $body);
        [$errors] = $this->draft([], ['body' => $body]);
        $this->assertStringContainsString('[doplnit', implode(' ', $errors), 'nedoplněný text neodejde');
    }
    public function testSendChargesCreditAndStoresTracking(): void
    {
        $this->credit();
        $before = credit_balance_h(TENANT);
        [$errors, $d] = $this->draft();
        $this->assertSame([], $errors);
        $this->assertNull(dopisy_queue($d, 1));
        $this->assertSame($before - 9500, credit_balance_h(TENANT));
        $this->post(self::ok('RR123F'));
        $this->assertSame(['sent' => 1, 'failed' => 0, 'left' => 0, 'error' => ''], dopisy_run());
        $l = $this->letter();
        $this->assertSame(['sent', 'RR123F', '2026-12-28', 'posta'], [$l['status'], $l['tracking'], $l['posted_on'], $l['provider']]);
        $this->assertSame('https://online.postservis.cz/dopisonline/donApi.php', $this->calls[0]['url']);
        $this->assertStringContainsString("name=\"duplicita\"\r\n\r\n1", $this->calls[0]['body']);
        dopisy_run();
        $this->assertCount(1, $this->calls, 'odeslaný dopis se neposílá znovu');
        $this->assertStringContainsString('1 jednotka', dopisy_summary('pozvanka', $this->event));
        $this->assertSame('2026-12-28', assembly_notice(one('SELECT * FROM events WHERE id = ?', [$this->event]), [])['sent'], 'dům, který zve jen dopisem, má zapsaný den odeslání');
        $this->assertStringNotContainsString('tajne-heslo', json_encode($l));
    }
    public function testNoCreditSendsNothing(): void
    {
        pq('INSERT INTO credit_ledger (tenant, at, delta_h, kind, note, by_whom, lot_id, expires_at, ref, qty) SELECT ?, ?, 0, \'fix\', \'\', \'\', 0, \'\', \'\', 0', [TENANT, date('Y-m-d H:i:s')]);
        [, $d] = $this->draft();
        $d['letters'][0]['price_h'] = credit_balance_h(TENANT) + 1;
        $before = credit_balance_h(TENANT);
        $this->assertStringContainsString('nestačí', (string) dopisy_queue($d, 1));
        $this->assertSame([$before, 0], [credit_balance_h(TENANT), dopisy_waiting()]);
    }
    public function testRejectedLetterReturnsCredit(): void
    {
        $this->credit();
        $before = credit_balance_h(TENANT);
        dopisy_queue($this->draft()[1], 1);
        $this->post(self::error(400, -28, 'PSČ není validní'));
        $this->assertSame(1, dopisy_run()['failed']);
        $this->assertSame([$before, 'failed'], [credit_balance_h(TENANT), $this->letter()['status']]);
        $this->assertSame([], dopisy_by_unit('pozvanka', $this->event), 'neodeslaný dopis jde poslat znovu');
    }
    public function testTimeoutIsRetriedWithSameFileName(): void
    {
        $this->credit();
        dopisy_queue($this->draft()[1], 1);
        $paid = credit_balance_h(TENANT);
        $this->post(['status' => 0, 'body' => ''], self::error(409, -35, 'Zásilka již existuje', '2026_1'));
        $r = dopisy_run();
        $this->assertSame([0, 1], [$r['sent'], $r['left']]);
        $this->assertSame('unsure', $this->letter()['status']);
        $this->assertFalse(dopis_cancel((int) $this->letter()['id']), 'nejistý dopis zrušit nejde, mohl odejít');
        $this->assertSame(1, dopisy_run()['sent']);
        preg_match_all('/filename="([^"]+)"/', $this->calls[0]['body'] . $this->calls[1]['body'], $m);
        $this->assertSame($m[1][0], $m[1][1]);
        $this->assertSame([$paid, 'RR1F'], [credit_balance_h(TENANT), $this->letter()['tracking']], 'zaplaceno jednou');
    }
    public function testBadLoginKeepsLetterAndStops(): void
    {
        $this->credit();
        dopisy_queue($this->draft()[1], 1);
        dopisy_queue($this->draft()[1], 1);
        $this->post(self::error(403, -8, 'Nepodařilo se ověřit'));
        $this->assertSame(2, dopisy_run()['left']);
        $this->assertCount(1, $this->calls);
        $this->assertSame('queued', $this->letter()['status']);
        $before = credit_balance_h(TENANT);
        $id = (int) $this->letter()['id'];
        $this->assertTrue(dopis_cancel($id));
        $this->assertFalse(dopis_cancel($id));
        $this->assertSame($before + 9500, credit_balance_h(TENANT), 'vráceno jen jednou');
    }
    public function testInterruptedRunBecomesUnsure(): void
    {
        $this->credit();
        dopisy_queue($this->draft()[1], 1);
        q("UPDATE letters SET status = 'sending', claimed_at = ?", [date('Y-m-d H:i:s', time() - 600)]);
        $this->post(self::ok());
        $this->assertSame(1, dopisy_run()['sent']);
        q("UPDATE letters SET status = 'sending', claimed_at = ?", [date('Y-m-d H:i:s')]);
        $this->assertSame(0, dopisy_run()['sent'], 'dopis, který právě odesílá jiný běh, se nechá být');
    }
    public function testDraftIgnoresForeignRowsAndTruncatedForm(): void
    {
        $src = dopisy_source('pozvanka', $this->event, true);
        [$errors, $d] = dopisy_draft($src, ['konec' => '1', 'body' => 'x', 'r' => ['999999-0' => ['on' => '1', 'name' => 'X', 'street' => 'Y 1', 'city' => '602 00 Brno']]]);
        $this->assertSame([], $d['letters']);
        $this->assertNotSame([], $errors);
        [$errors] = $this->draft([], ['konec' => '']);
        $this->assertStringContainsString('nedorazil celý', implode(' ', $errors));
        $this->assertNull(dopisy_source('vyuctovani', 999999));
        $this->assertNull(dopisy_source('jine', 1));
    }
    public function testSettlementSendsUnitFileAfterPublishing(): void
    {
        modf_ready();
        q("INSERT INTO modf_settlements (title, period_from, period_to, published_at, delivery_date, note, created_at) VALUES ('Vyúčtování zkouška', '2025-01-01', '2025-12-31', '', '', '', '2026-01-01')");
        $sid = (int) db()->lastInsertId();
        $file = 'dopisy-test-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $file, dopis_letter_pdf('Vyúčtování', str_repeat("řádek\n", 120))->output());
        try {
            q("INSERT INTO modf_settlement_items (settlement_id, unit_id, filename, original_name, size, uploaded_at) VALUES (?,?,?,?,?,?)", [$sid, $this->unit, $file, 'a.pdf', 1, '2026-01-01']);
            $this->assertStringContainsString('zveřejněte', dopisy_source('vyuctovani', $sid, true)['closed']);
            q("UPDATE modf_settlements SET published_at = '2026-01-02', delivery_date = '2026-01-02' WHERE id = ?", [$sid]);
            $src = dopisy_source('vyuctovani', $sid, true);
            $this->assertSame(['', 'dop', [$this->unit . '-0']], [$src['closed'], $src['type'], array_keys($src['rows'])], 'jen jednotky se souborem, předvybraný doporučený');
            $row = $src['rows'][$this->unit . '-0'];
            $this->assertSame([[$file], 2], [$row['files'], $row['sheets']]);
            [$errors, $d] = dopisy_draft($src, ['konec' => '1', 'r' => [$row['key'] => ['on' => '1', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'city' => '60200 Brno']]]);
            $this->assertSame([[], 9800], [$errors, $d['total_h']]);
            file_put_contents(UPLOAD_DIR . '/' . $file, 'poškozený soubor');
            $this->assertNotSame('', dopisy_source('vyuctovani', $sid, true)['rows'][$row['key']]['problem']);
        } finally {
            q('DELETE FROM modf_settlement_items WHERE settlement_id = ?', [$sid]);
            q('DELETE FROM modf_settlements WHERE id = ?', [$sid]);
            @unlink(UPLOAD_DIR . '/' . $file);
        }
    }
    public function testStagingNeverSendsAndFeatureNeedsAccount(): void
    {
        $this->assertSame(['log', 'posta'], [dopis_provider(true), dopis_provider(false)]);
        $this->assertTrue(beta_ready('dopisy'));
        dopis_config([]);
        $this->assertFalse(dopis_configured());
        $this->assertStringContainsString('není nastavená', (string) dopisy_queue($this->draft()[1], 1));
        pq("DELETE FROM platform_settings WHERE key = 'beta_dopisy'");
        pset('__reset');
        $this->assertSame('off', beta_stage('dopisy'), 'výchozí stav je vypnuto');
        $this->assertStringContainsString('Česká pošta', PLATFORM_DPA);
    }
    /** Stránka Funkce neslíbí dopisy, dokud je provozovatel nespustil pro všechny. */
    public function testCatalogPromisesLettersOnlyWhenLaunched(): void
    {
        $it = array_values(array_filter(array_merge(...array_values(require __DIR__ . '/../../app/catalog_data.php')), fn($i) => $i['key'] === 'dopisy'))[0];
        foreach (['off' => false, 'beta' => false, 'on' => true] as $stage => $shown) {
            pset_save('beta_dopisy', $stage);
            pset('__reset');
            $this->assertSame($shown, catalog_item_live($it), $stage);
        }
        $ready = $GLOBALS['BETA_READY_ALL'] ?? null;
        $GLOBALS['BETA_READY_ALL'] = false;
        try {
            dopis_config([]);
            $this->assertFalse(catalog_item_live($it), 'spuštěno, ale bez přístupů k poště');
        } finally {
            $GLOBALS['BETA_READY_ALL'] = $ready;
        }
        $this->assertTrue(catalog_item_live(['key' => 'sms']));
    }
    public function testReceiptOnlyForRegisteredLetter(): void
    {
        $this->post(['status' => 200, 'body' => '%PDF-1.4 listek'], ['status' => 200, 'body' => '<chyba/>']);
        $this->assertNull(dopis_receipt(['provider' => 'log', 'tracking' => 'RR1F']));
        $this->assertSame('%PDF-1.4 listek', dopis_receipt(['provider' => 'posta', 'tracking' => 'RR1F']));
        $this->assertNull(dopis_receipt(['provider' => 'posta', 'tracking' => 'RR1F']));
    }
    public function testDailyDeletesOldLettersWithFiles(): void
    {
        $this->credit();
        dopisy_queue($this->draft()[1], 1);
        $this->post(self::ok());
        dopisy_run();
        $file = UPLOAD_DIR . '/' . json_decode($this->letter()['files'], true)[0];
        $this->assertFileExists($file);
        $this->set('dopisy_used', '1');
        q('UPDATE letters SET created_at = ?', [date('Y-m-d H:i:s', strtotime('-5 years'))]);
        dopisy_daily();
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM letters'));
        $this->assertFileDoesNotExist($file);
        q("DELETE FROM settings WHERE `key` = 'dopisy_used'");
        setting('__reset');
    }
    /** Vlastní PDF jako po nahrání: [soubor => ['name', 'sheets']]. */
    private function upload(int $lines = 5, string $name = 'pozvanka-druzstva.pdf'): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dop');
        file_put_contents($tmp, dopis_letter_pdf('Příloha', str_repeat("řádek\n", $lines))->output());
        $r = dopis_attachment_store($tmp, $name, 'rename');
        $this->assertIsArray($r);
        return [$r['file'] => ['name' => $r['name'], 'sheets' => $r['sheets']]];
    }
    public function testOwnPdfAndProxyGoInOneEnvelope(): void
    {
        $this->credit();
        $up = $this->upload(120);
        $file = array_key_first($up);
        $src = dopisy_source('pozvanka', $this->event, true);
        $in = ['konec' => '1', 'type' => 'obyc', 'body' => 'Zveme Vás.', 'proxy' => '1', 'att' => [$file, 'dopis-cizi.pdf', '../../config.php'],
            'r' => [$this->unit . '-0' => ['on' => '1', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'city' => '602 00 Brno']]];
        [$errors, $d] = dopisy_draft($src, $in, $up);
        $this->assertSame([[], 1, 4, 3900 + 3 * 300], [$errors, count($d['attach']), $d['letters'][0]['sheets'], $d['total_h']], 'dopis 1, příloha 2 listy, plná moc 1; cizí soubor se nepřiloží');
        $this->assertNull(dopisy_queue($d, 1));
        $files = json_decode($this->letter()['files'], true);
        $this->assertSame([3, $file], [count($files), $files[1]]);
        $this->post(self::ok());
        dopisy_run();
        $this->assertSame(3, substr_count($this->calls[0]['body'], '<dataSoubor>'));
        [$errors, $d] = dopisy_draft($src, ['body' => '', 'proxy' => ''] + $in, $up);
        $this->assertSame([[], null, 2], [$errors, $d['body'], $d['letters'][0]['sheets']], 'hotové PDF jde poslat bez textu z webu');
        [$errors] = dopisy_draft($src, ['body' => '', 'att' => []] + $in, $up);
        $this->assertStringContainsString('vlastní PDF', implode(' ', $errors));
        $big = $this->upload(800);
        $this->assertStringContainsString('nejvýš 8', implode(' ', dopisy_draft($src, ['att' => array_keys($big)] + $in, $big)[0]));
        @unlink(UPLOAD_DIR . '/' . $file);
        $before = credit_balance_h(TENANT);
        $this->assertNotNull(dopisy_queue(dopisy_draft($src, $in, $up)[1], 1), 'chybějící příloha dopis zastaví');
        $this->assertSame($before, credit_balance_h(TENANT));
    }
    public function testOwnLetterAndTemplates(): void
    {
        $src = dopisy_source('vlastni', 0, true);
        $this->assertNull(dopisy_source('vlastni', 5));
        $row = [$this->unit . '-0' => ['on' => '1', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'city' => '602 00 Brno']];
        [$errors, $d] = dopisy_draft($src, ['konec' => '1', 'subject' => 'Odečty', 'body' => 'Text', 'proxy' => '1', 'settlement' => '1', 'r' => $row]);
        $this->assertSame([[], 'Odečty', false, null], [$errors, $d['subject'], $d['proxy'], $d['settlement']]);
        $this->assertStringContainsString('předmět', implode(' ', dopisy_draft($src, ['konec' => '1', 'body' => 'Text', 'r' => $row])[0]));
        foreach (DOPIS_TEMPLATES as [$name, $subject, $body]) {
            $this->assertStringContainsString('[doplnit', implode(' ', dopisy_draft($src, ['konec' => '1', 'subject' => $subject, 'body' => $body, 'r' => $row])[0]), $name);
        }
    }
    public function testInviteWithSettlementCountsForBoth(): void
    {
        modf_ready();
        q("INSERT INTO modf_settlements (title, period_from, period_to, published_at, delivery_date, note, created_at) VALUES ('Vyúčtování s pozvánkou', '2025-01-01', '2025-12-31', '2099-01-02', '2099-01-02', '', '2099-01-01')");
        $sid = (int) db()->lastInsertId();
        $file = 'vyuctovani-test-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $file, dopis_letter_pdf('Vyúčtování', 'řádek')->output());
        try {
            q('INSERT INTO modf_settlement_items (settlement_id, unit_id, filename, original_name, size, uploaded_at) VALUES (?,?,?,?,?,?)', [$sid, $this->unit, $file, 'a.pdf', 1, '2026-01-01']);
            $this->assertContains($sid, array_map('intval', array_column(dopis_settlement_choices(), 'id')));
            $this->credit();
            $other = (int) all_units()[1]['id'];
            $row = ['on' => '1', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'city' => '602 00 Brno'];
            [$errors, $d] = dopisy_draft(dopisy_source('pozvanka', $this->event, true), ['konec' => '1', 'type' => 'dop', 'body' => 'Zveme Vás.', 'settlement' => (string) $sid, 'r' => [$this->unit . '-0' => $row, $other . '-0' => $row]]);
            $this->assertSame([[], [2, 1], [false, true]], [$errors, array_column($d['letters'], 'sheets'), array_column($d['letters'], 'no_settlement')]);
            $this->assertNull(dopisy_queue($d, 1));
            $this->assertSame([$this->unit], array_keys(dopisy_by_unit('vyuctovani', $sid)), 'vyúčtování má jen jednotka, která ho v obálce dostala');
            $this->assertCount(2, dopisy_by_unit('pozvanka', $this->event));
            $l = one('SELECT files FROM letters WHERE unit_id = ?', [$other]);
            $this->assertStringNotContainsString($file, $l['files'], 'cizí vyúčtování se do obálky nedostane');
            q('UPDATE letters SET created_at = ?', [date('Y-m-d H:i:s', strtotime('-5 years'))]);
            $this->set('dopisy_used', '1');
            q("UPDATE letters SET status = 'sent'");
            dopisy_daily();
            $this->assertFileExists(UPLOAD_DIR . '/' . $file, 'soubor vyúčtování úklid dopisů nemaže');
        } finally {
            q("DELETE FROM settings WHERE `key` = 'dopisy_used'");
            q('DELETE FROM modf_settlement_items WHERE settlement_id = ?', [$sid]);
            q('DELETE FROM modf_settlements WHERE id = ?', [$sid]);
            @unlink(UPLOAD_DIR . '/' . $file);
        }
    }
    public function testAttachmentChecksAndCleanup(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dop');
        file_put_contents($tmp, 'není pdf');
        $this->assertIsString(dopis_attachment_store($tmp, 'dopis.docx', 'rename'));
        $this->assertIsString(dopis_attachment_store($tmp, 'dopis.pdf', 'rename'));
        @unlink($tmp);
        $page = fn(string $box) => "%PDF-1.4\n1 0 obj << /Type /Page /MediaBox [$box] >> endobj";
        $this->assertSame(['', ''], [dopis_pdf_error($page('0 0 595.28 841.89')), dopis_pdf_error($page('0 0 842 595'))]);
        $this->assertStringContainsString('A4', dopis_pdf_error($page('0 0 612 1008')));
        $this->assertSame(1, dopis_proxy_pdf(one('SELECT * FROM events WHERE id = ?', [$this->event]))->pageCount());
        $file = UPLOAD_DIR . '/' . array_key_first($this->upload());
        dopisy_files_cleanup();
        $this->assertFileExists($file);
        touch($file, time() - 3 * 86400);
        dopisy_files_cleanup();
        $this->assertFileDoesNotExist($file, 'soubor z nedokončeného formuláře');
    }
}
