<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Korespondenční adresy vlastníků (app/ext/adresy_lib.php): čtení evidence, komu která adresa patří a co se předvybere. */
final class AdresyTest extends TestCase
{
    private array $unit = [];
    private array $snapshot = [];

    protected function setUp(): void
    {
        parent::setUp();
        adr_ready();
        $this->unit = all_units()[0];
        $this->snapshot = all('SELECT * FROM settings WHERE `key` = ?', ['cadastre_snapshot']);
    }
    protected function tearDown(): void
    {
        q('DELETE FROM owner_addresses');
        q('UPDATE units SET owner_note = ?, owner_contact = ? WHERE id = ?', [$this->unit['owner_note'], $this->unit['owner_contact'], $this->unit['id']]);
        q('DELETE FROM settings WHERE `key` = ?', ['cadastre_snapshot']);
        foreach ($this->snapshot as $s) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$s['key'], $s['value']]);
        }
        setting('__reset');
        parent::tearDown();
    }
    private function rows(string $owner, string $contact): array
    {
        q('UPDATE units SET owner_note = ?, owner_contact = ? WHERE id = ?', [$owner, $contact, $this->unit['id']]);
        return adr_rows(['owner_note' => $owner, 'owner_contact' => $contact] + $this->unit, adr_context());
    }
    private function save(string $name, string $street, string $source = 'vlastnik', int $user = 7): void
    {
        adr_save((int) $this->unit['id'], $source, ['name' => $name, 'street' => $street, 'zip' => '61600', 'city' => 'Brno'], $user);
    }
    private static function pick(array $row): string
    {
        return $row['options'][$row['adr']]['street'] ?? '';
    }

    public function testReadsEvidence(): void
    {
        $a = fn(string $s) => array_map(fn($r) => [$r['name'], $r['street'], $r['zip'], $r['city']], adr_evidence($s));
        $this->assertSame([['', 'Zahradní 12', '60200', 'Brno']], $a('Zahradní 12, 602 00 Brno'));
        $this->assertSame([['Eva Nová', 'Dlouhá 3', '11000', 'Praha 1']], $a('Eva Nová: Dlouhá 3, 11000 Praha 1'));
        $this->assertSame([['Nová Eva', 'Dlouhá 3', '61500', 'Brno']], $a('Nová Eva, Dlouhá 3, Židenice, 61500 Brno'), 'řádek z katastru s částí obce');
        $this->assertSame([['Nový Petr a Nová Eva', 'Lhotka 5', '67905', 'Křtiny']], $a('SJ Nový Petr a Nová Eva, č. p. 5, Lhotka, 67905 Křtiny'));
        $this->assertCount(2, $a('SJ Nový Petr a Nová Eva, Dlouhá 3, 61500 Brno | Nová Eva, Krátká 1, 60200 Brno'), 'manželé s různou adresou');
        $this->assertSame([], $a("602 123 456\nnekdo@example.cz"));
    }
    public function testSamePerson(): void
    {
        foreach ([['Jan Novák', 'Novák Jan'], ['Ing. Jan Novák, Ph.D.', 'Jan Novak'], ['Eva Nová', 'SJ Nový Petr a Nová Eva'], ['Stavby s.r.o.', 'STAVBY s.r.o.']] as [$a, $b]) {
            $this->assertTrue(adr_same_person($a, $b), "$a = $b");
        }
        foreach ([['Jan Novák', 'Petr Novák'], ['Novák', 'Jan Novák'], ['', 'Jan Novák'], ['', '']] as [$a, $b]) {
            $this->assertFalse(adr_same_person($a, $b), "$a != $b");
        }
    }
    public function testCorrespondenceAddressWinsOtherwiseCadastre(): void
    {
        $row = $this->rows('Jan Vzorový', 'Zkušební 5, 602 00 Brno')[0];
        $this->assertSame(['Zkušební 5', true, 'evidence'], [self::pick($row), $row['ask'], $row['source']], 'bez korespondenční platí ta z katastru');
        $this->save('Jan Vzorový', 'Lesní 7');
        $row = $this->rows('Vzorový Jan', 'Zkušební 5, 602 00 Brno')[0];
        $this->assertSame(['Lesní 7', false, 'vlastnik'], [self::pick($row), $row['ask'], $row['source']]);
        $this->assertContains('Zkušební 5', array_column($row['options'], 'street'), 'katastr zůstává na výběr');
        $this->assertSame('', self::pick($this->rows('Jan Vzorový; Eva Nová', 'Jan Vzorový: Zkušební 5, 602 00 Brno')[1]), 'spoluvlastník bez adresy nezmizí a adresa domu se sama nevybere');
    }
    public function testFormerOwnersAddressIsNotOffered(): void
    {
        $this->save('Jan Vzorový', 'Lesní 7');
        $row = $this->rows('Eva Nová', 'Eva Nová: Dlouhá 3, 602 00 Brno')[0];
        $this->assertNotContains('Lesní 7', array_column($row['options'], 'street'));
        $this->assertSame(['Jan Vzorový'], array_column(adr_overview()['lost'], 'name'), 'výbor se o ní dozví');
        q('UPDATE owner_addresses SET at = ?', ['2020-01-01 00:00:00']);
        adr_cleanup();
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM owner_addresses'));
    }
    public function testSharedAddressIsOneLetterAndSplitsWhenOneMoves(): void
    {
        $both = "Eva Nová: Dlouhá 3, 602 00 Brno\nPetr Nový: Dlouhá 3, 602 00 Brno";
        $this->assertSame(['Eva Nová, Petr Nový'], array_column($this->rows('Eva Nová; Petr Nový', $both), 'name'));
        $this->assertCount(1, $this->rows('Eva Nová; Petr Nový', 'Dlouhá 3, 602 00 Brno'), 'adresa beze jména patří oběma');
        $this->save('Eva Nová', 'Lesní 7');
        $this->assertSame(['Lesní 7', 'Dlouhá 3'], array_map(self::pick(...), $this->rows('Eva Nová; Petr Nový', $both)));
    }
    public function testNewestWinsAndCommitteeCanCorrect(): void
    {
        $this->save('Jan Vzorový', 'Lesní 7');
        q('UPDATE owner_addresses SET at = ?', ['2026-01-01 00:00:00']);
        $this->save('Jan Vzorový', 'Nová 1', 'vybor', 1);
        $this->save('Vzorový Jan', 'Nová 2', 'vybor', 1);
        $this->assertSame(2, (int) val('SELECT COUNT(*) FROM owner_addresses'), 'výbor má k jménu jednu adresu');
        $this->assertSame('Nová 2', self::pick($this->rows('Jan Vzorový', '')[0]));
        adr_forget((int) $this->unit['id'], 'Jan Vzorový');
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM owner_addresses'));
    }
    public function testCadastreImportIsMarkedAndKeepsCorrespondenceAddress(): void
    {
        $line = 'Vzorový Jan, Zkušební 5, 60200 Brno';
        cadastre_snapshot_save(['units' => ['1/1' => ['owner_note' => 'Vzorový Jan', 'share' => '1/1', 'owner_contact' => $line]]]);
        $row = $this->rows('Vzorový Jan', $line)[0];
        $this->assertStringContainsString('z katastru, nejspíš trvalá', $row['options'][$row['adr']]['label']);
        $row = $this->rows('Vzorový Jan', 'Vzorový Jan: Zkušební 6, 602 00 Brno')[0];
        $this->assertSame('z evidence jednotek', $row['options'][$row['adr']]['label'], 'ručně upravený řádek není z katastru');
        $this->assertStringNotContainsString('Zkušební', (string) setting('cadastre_snapshot'));
    }
    public function testOverviewCountsMissing(): void
    {
        $this->rows('Jan Vzorový; Eva Nová', '');
        $before = adr_overview();
        $this->save('Eva Nová', 'Lesní 7');
        $after = adr_overview();
        $this->assertSame([$before['people'], $before['missing'] - 1], [$after['people'], $after['missing']]);
    }
    public function testInputAndOwnerOnly(): void
    {
        $this->assertSame(['60200', ''], [adr_input(['street' => 'Lesní 7', 'city' => '602 00 Brno'], 'Jan')[0]['zip'], adr_input(['street' => 'Lesní 7', 'city' => '602 00 Brno'], str_repeat('a', 60))[1]]);
        $this->assertNotSame('', adr_input(['street' => 'Lesní', 'city' => 'Brno'], 'Jan')[1]);
        $this->assertNotSame('', adr_input(['street' => ['x'], 'city' => ['y']], 'Jan')[1]);
        $owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' LIMIT 1");
        $this->assertTrue(adr_can($owner));
        $this->assertFalse(adr_can(['kind' => 'tenant'] + $owner));
        adr_save_mine($owner, ['street' => 'Lesní 7', 'zip' => '61600', 'city' => 'Brno']);
        $this->assertSame('Lesní 7', adr_mine((int) $owner['id'])['street']);
        $this->assertSame(count(user_unit_ids((int) $owner['id'])), (int) val('SELECT COUNT(*) FROM owner_addresses'));
        $this->assertNotContains((int) $owner['id'], array_map('intval', array_column(adr_to_ask(), 'id')), 'kdo adresu zadal, toho se neptáme');
    }
    public function testDeletedAccountTakesItsAddress(): void
    {
        $owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' LIMIT 1");
        $a = ['street' => 'Lesní 7', 'zip' => '61600', 'city' => 'Brno'];
        adr_save_mine($owner, $a);
        adr_save((int) user_unit_ids((int) $owner['id'])[0], 'vybor', ['name' => 'Jiný Člověk'] + $a, (int) $owner['id']);
        account_links_delete((int) $owner['id']);
        $this->assertSame(['vybor'], array_column(all('SELECT source FROM owner_addresses'), 'source'));
    }
    public function testAsksEachOwnerOnce(): void
    {
        $n = count(adr_to_ask());
        $this->assertGreaterThan(0, $n);
        $this->assertSame($n, adr_ask());
        $this->assertSame(0, adr_ask());
    }
}
