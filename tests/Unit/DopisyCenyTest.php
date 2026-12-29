<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Hlídání cen České pošty (app/ext/dopisy_ceny_lib.php): zjištění z odpovědi pošty, upozornění, návrh, oznámení domům a platnost za 30 dní. */
final class DopisyCenyTest extends TestCase
{
    private int $ledger = 0;
    private string $contact = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = (int) pq('SELECT COALESCE(MAX(id), 0) FROM credit_ledger')->fetchColumn();
        $this->contact = pset('contact_email');
        pset_save('contact_email', 'provozovatel@example.cz');
        dopis_config(['user' => 'zkouska', 'password' => 'tajne']);
    }
    protected function tearDown(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dopis_%'");
        pset_save('contact_email', $this->contact);
        pq('DELETE FROM credit_ledger WHERE id > ?', [$this->ledger]);
        dopis_transport(null, true);
        dopis_config(false);
        pset('__reset');
        parent::tearDown();
    }
    /** Dopis přijatý poštou za danou cenu. */
    private function send(string $type, int $sheets, string $cost, string $state = '0'): array
    {
        dopis_transport(fn() => ['status' => 200, 'body' => "<zakazka><chyby stav=\"$state\"></chyby><kod_objednavky>2027_1</kod_objednavky><podaci_cislo></podaci_cislo><datum_podani>2027-01-04</datum_podani><cena>$cost</cena></zakazka>"]);
        return dopis_transmit(['id' => 1, 'files' => '[]', 'provider' => 'posta', 'type' => $type, 'sheets' => $sheets, 'send_key' => 'x', 'name' => 'Jan Vzorový', 'street' => 'Zkušební 5', 'zip' => '60200', 'city' => 'Brno'],
            ['name' => 'SVJ', 'street' => 'Zahradní 12', 'zip' => '60200', 'city' => 'Brno']);
    }
    private function mailsTo(string $to): array
    {
        return array_values(array_filter($this->mails(), fn($m) => $m['to'] === $to));
    }

    public function testCostParsing(): void
    {
        $this->assertSame([2927, 8846, 2600, 0, 0], [dopis_cost_parse('29.27 Kč'), dopis_cost_parse('88,46'), dopis_cost_parse('26 Kč'), dopis_cost_parse(' Kč'), dopis_cost_parse('zdarma')]);
    }
    public function testSamePriceIsQuiet(): void
    {
        $this->assertSame('sent', $this->send('obyc', 1, '29.27 Kč')['state']);
        $this->send('obyc', 3, '33.77 Kč');   // skutečná odpověď pošty za tři listy
        $this->send('obyc', 1, ' Kč');
        $this->assertSame([], dopis_cost_changes());
        $this->assertSame('', dopis_price_next_text());
    }
    public function testTestEnvironmentPricesAreIgnored(): void
    {
        dopis_config(['user' => 'zkouska', 'password' => 'tajne', 'url' => 'https://online.test.postservis.cz']);
        $this->send('dop', 1, '65.97 Kč');
        $this->assertSame([], dopis_cost_changes());
    }
    public function testChangeNotifiesOnceAndNeverChangesPriceItself(): void
    {
        $this->send('obyc', 2, '36.52 Kč');   // o 5 Kč víc
        $this->assertSame(3427, dopis_cost_changes()['obyc']['h']);
        $this->send('obyc', 1, '34.27 Kč');
        $m = $this->mailsTo('provozovatel@example.cz');
        $this->assertCount(1, $m, 'jedna změna = jeden e-mail');
        $this->assertStringContainsString('Česká pošta změnila cenu', mb_decode_mimeheader($m[0]['subject']));
        $this->assertSame(1, console_counts()['postcost']);
        $this->assertSame(3900, dopis_price_h('obyc'), 'cena pro domy se sama nezmění');
        $this->assertSame(4400, dopis_price_suggest('obyc', 3427));
        $this->send('obyc', 1, '29.27 Kč');
        $this->assertSame([], dopis_cost_changes(), 'původní cena změnu zruší');
    }
    public function testIncreaseIsAnnouncedAndStartsAfterThirtyDays(): void
    {
        credit_add(TENANT, 100000, 'fix', 'test');
        credit_charge(TENANT, 3900, 'dopis', 'test');
        dopis_cost_note('obyc', 1, 3427, '2027-01-04');
        $this->assertStringContainsString('od 1 do', dopis_price_change(['obyc' => 0])[0]);
        $this->assertCount(1, dopis_cost_changes(), 'chybná cena nic nezmění');
        [$err, $from, $n] = dopis_price_change(['obyc' => 4400]);
        $this->assertSame(1, $n, 'oznámení dostane jen dům, který dopisy posílá');
        $this->assertNotEmpty(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'Změna ceny dopisů')));
        $this->assertSame(['', date('Y-m-d', strtotime('+30 days'))], [$err, $from]);
        $this->assertSame(3900, dopis_price_h('obyc'));
        $this->assertStringContainsString("44\u{a0}Kč", dopis_price_next_text());
        $row = array_values(array_filter(credit_price_list(), fn($r) => $r['key'] === 'dopisy'))[0];
        $this->assertStringContainsString('podle ceníku České pošty', $row['desc'], 'změnu ukáže i ceník');
        $this->assertSame([], dopis_cost_changes());
        dopis_cost_note('dop', 1, 9000, '2027-01-05');
        $this->assertStringContainsString('už je ohlášená', dopis_price_change(['dop' => 11000])[0]);
        dopis_price_daily();
        $this->assertSame(3900, dopis_price_h('obyc'), 'před termínem platí stará cena');
        pset_save('dopis_price_next', (string) json_encode(['from' => date('Y-m-d'), 'prices' => ['dopis_price_obyc_h' => 4400]]));
        dopis_price_daily();
        $this->assertSame([4400, null], [dopis_price_h('obyc'), dopis_price_next()]);
    }
    public function testDecreaseAppliesAtOnceAndKeepingPriceOnlyConfirmsCost(): void
    {
        dopis_cost_note('dop', 1, 7727, '2027-01-04');
        $this->assertSame(date('Y-m-d'), dopis_price_change(['dop' => 9000])[1]);
        $this->assertSame(9000, dopis_price_h('dop'));
        dopis_cost_note('dod', 1, 12000, '2027-01-04');
        $this->assertSame(['', '', 0], dopis_price_change(['dod' => 13500]));
        $this->assertSame([12000, 13500, null], [dopis_cost_h('dod'), dopis_price_h('dod'), dopis_price_next()]);
    }
    public function testPublicTextsFollowThePrice(): void
    {
        $this->assertStringContainsString("39\u{a0}Kč za obyčejný", planned_features(true)['dopisy'][2]);
        pset_save('dopis_price_obyc_h', '4400');
        $this->assertStringContainsString("44\u{a0}Kč za obyčejný", planned_features(true)['dopisy'][2]);
        $this->assertStringNotContainsString('{dopis_', (string) json_encode(dopis_price_fill([PLANNED_FEATURES, PLANNED_DETAILS])));
    }
}
