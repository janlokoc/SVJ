<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Žádosti a formuláře (app/ext/zadosti_lib.php): podání, kontrola, schválení se zápisem do evidence, vrácení, upozornění. */
final class ZadostiTest extends TestCase
{
    private array $owner;
    private array $tenant;
    private int $unit;
    private array $admin;
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        zadost_ready();
        if ((int) val('SELECT COUNT(*) FROM push_subs') > 0) {
            $this->markTestSkipped('push subscriptions present – push_notify() would contact a push service');
        }
        $this->tenant = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $this->unit = (int) val('SELECT unit_id FROM user_units WHERE user_id = ?', [$this->tenant['id']]);
        $this->owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.kind = 'owner' AND u.active = 1 ORDER BY u.id LIMIT 1", [$this->unit]);
        $this->admin = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
        $this->saved = [
            'phone' => val('SELECT phone FROM users WHERE id = ?', [$this->owner['id']]),
            'contact' => val('SELECT owner_contact FROM units WHERE id = ?', [$this->unit]),
            'acc' => one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$this->unit]),
        ];
        q('DELETE FROM zadosti');
        q('DELETE FROM zadost_files');
        q('DELETE FROM unit_facts');
        q("DELETE FROM settings WHERE `key` = 'zadosti_enabled'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        q('UPDATE users SET phone = ? WHERE id = ?', [$this->saved['phone'], $this->owner['id']]);
        q('UPDATE units SET owner_contact = ? WHERE id = ?', [$this->saved['contact'], $this->unit]);
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$this->unit]);
        if ($a = $this->saved['acc']) {
            q('INSERT INTO unit_accounts (' . implode(',', array_keys($a)) . ') VALUES (' . implode(',', array_fill(0, count($a), '?')) . ')', array_values($a));
        }
        q('DELETE FROM zadosti');
        q('DELETE FROM unit_facts');
        q("DELETE FROM settings WHERE `key` = 'zadosti_enabled'");
        setting('__reset');
        parent::tearDown();
    }

    /** Zachycené e-maily s dekódovaným předmětem a tělem. */
    private function decoded(): array
    {
        return array_map(fn($m) => ['to' => $m['to'], 'subject' => mb_decode_mimeheader($m['subject']), 'body' => quoted_printable_decode(str_replace("=\r\n", '', $m['body']))], $this->mails());
    }

    private function approve(int|string $id): array
    {
        $this->assertIsInt($id, (string) $id);
        $this->assertTrue(zadost_decide($id, 'approve', '', $this->admin));
        return zadost_get($id);
    }

    public function testTenantSeesOnlyAllowedTypes(): void
    {
        $owner = array_keys(zadost_types_for($this->owner));
        $tenant = array_keys(zadost_types_for($this->tenant));
        $this->assertSame(array_keys(ZADOST_TYPES), $owner, 'vlastník s jednotkou smí vše');
        foreach (['adresa', 'podnajem', 'zaloha', 'ucet'] as $k) {
            $this->assertNotContains($k, $tenant, "nájemník nemůže: $k");
        }
        foreach (['telefon', 'osoby', 'dokumenty', 'obecny'] as $k) {
            $this->assertContains($k, $tenant);
        }
        $this->assertSame('Tuto žádost podat nemůžete.', zadost_create($this->tenant, 'zaloha', $this->unit, ['amount' => '1000']));
    }

    public function testValidation(): void
    {
        $this->assertStringContainsString('Vyplňte pole „Počet osob v bytě“', (string) zadost_create($this->owner, 'osoby', $this->unit, ['from' => '2026-12-01']));
        $this->assertStringContainsString('celé číslo', (string) zadost_create($this->owner, 'osoby', $this->unit, ['persons' => '3,5', 'from' => '2026-12-01']));
        $this->assertStringContainsString('Číslo účtu není platné', (string) zadost_create($this->owner, 'ucet', $this->unit, ['account' => '124/0800']));
        $this->assertStringContainsString('Telefonní číslo není platné', (string) zadost_create($this->owner, 'telefon', 0, ['phone' => 'abc']));
        $this->assertStringContainsString('Konec podnájmu je dřív', (string) zadost_create($this->owner, 'podnajem', $this->unit, ['tenant' => 'Firma s.r.o.', 'from' => '2026-12-01', 'to' => '2026-11-01', 'persons' => '2']));
        $this->assertStringContainsString('Přiložte aspoň jeden dokument', (string) zadost_create($this->owner, 'dokumenty', $this->unit, ['subject' => 'Smlouva']));
        $this->assertSame('Vyberte svou jednotku.', zadost_create($this->owner, 'osoby', 999999, ['persons' => '2', 'from' => '2026-12-01']), 'cizí jednotka');
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM zadosti'), 'nic se neuložilo');
    }

    public function testApproveWritesToEvidenceAndNotifies(): void
    {
        $id = zadost_create($this->owner, 'osoby', $this->unit, ['persons' => '3', 'from' => '2026-12-01']);
        $this->assertIsInt($id);
        $mails = $this->decoded();
        $this->assertNotEmpty(array_filter($mails, fn($m) => str_starts_with($m['subject'], 'Nová žádost obyvatele: Počet osob v bytě')), 'výbor dostal e-mail');
        $this->assertSame(1, zadost_pending());
        $this->assertSame('—', zadost_current(zadost_get($id)));
        $z = $this->approve($id);
        $this->assertSame('approved', $z['status']);
        $this->assertSame(3, (int) unit_facts($this->unit)['persons']);
        $this->assertSame('2026-12-01', unit_facts($this->unit)['persons_from']);
        $this->assertStringContainsString('počet osob', $z['applied']);
        $this->assertSame((int) $this->admin['id'], (int) $z['decided_by']);
        $this->assertNotEmpty(array_filter($this->decoded(), fn($m) => $m['to'] === $this->owner['email'] && str_contains($m['subject'], 'Žádost schválena')), 'obyvatel dostal e-mail');
        $this->assertFalse(zadost_decide($id, 'approve', '', $this->admin), 'vyřízenou žádost nejde schválit znovu');
        $this->assertStringContainsString('Počet osob', ($GLOBALS['EXT_UNIT_PANELS'][array_key_last($GLOBALS['EXT_UNIT_PANELS'])])($this->unit), 'panel u jednotky');
    }

    public function testEachTypeAppliesCorrectly(): void
    {
        $this->approve(zadost_create($this->owner, 'telefon', 0, ['phone' => '601 234 567']));
        $this->assertSame(phone_clean('601 234 567'), val('SELECT phone FROM users WHERE id = ?', [$this->owner['id']]));

        q('UPDATE units SET owner_contact = ? WHERE id = ?', ["Jiný Vlastník: Ulice 1, Brno\n" . $this->owner['name'] . ': Stará 5, Praha', $this->unit]);
        $this->approve(zadost_create($this->owner, 'adresa', $this->unit, ['address' => "Nová 7\n602 00 Brno"]));
        $this->assertSame("Jiný Vlastník: Ulice 1, Brno\n" . $this->owner['name'] . ': Nová 7, 602 00 Brno', val('SELECT owner_contact FROM units WHERE id = ?', [$this->unit]), 'řádek vlastníka nahrazen, ostatní zůstaly');

        $this->approve(zadost_create($this->owner, 'zaloha', $this->unit, ['amount' => '2 450,50']));
        $this->assertEqualsWithDelta(2450.5, (float) val('SELECT prescribed FROM unit_accounts WHERE unit_id = ?', [$this->unit]), 0.001);

        $this->approve(zadost_create($this->owner, 'ucet', $this->unit, ['account' => '19-2000145399/0800']));
        $this->assertSame('19-2000145399/0800', unit_facts($this->unit)['refund_account']);

        $this->approve(zadost_create($this->owner, 'podnajem', $this->unit, ['tenant' => 'Jana Ukázková', 'from' => '2026-12-01', 'to' => '', 'persons' => '2']));
        $this->assertSame('Jana Ukázková, od 1. 12. 2026, osob 2', unit_facts($this->unit)['sublet']);

        $z = $this->approve(zadost_create($this->tenant, 'obecny', 0, ['subject' => 'Kolo do sklepa', 'text' => 'Mohu si dát kolo do kočárkárny?']));
        $this->assertSame('', $z['applied'], 'obecný požadavek nic nezapisuje');
        $this->assertStringStartsWith('Vyřízeno', zadost_status_label($z));
        $this->assertSame('Obecný požadavek: Kolo do sklepa', zadost_title($z));
    }

    public function testReturnNeedsNoteAndDoesNotApply(): void
    {
        $id = zadost_create($this->owner, 'ucet', $this->unit, ['account' => '19-2000145399/0800']);
        $this->assertFalse(zadost_decide($id, 'return', '  ', $this->admin), 'bez poznámky ne');
        $this->assertTrue(zadost_decide($id, 'return', 'Účet musí být na jméno vlastníka.', $this->admin));
        $z = zadost_get($id);
        $this->assertSame('returned', $z['status']);
        $this->assertSame('', unit_facts($this->unit)['refund_account'], 'vrácená žádost nic nezapsala');
        $this->assertNotEmpty(array_filter($this->decoded(), fn($m) => str_contains($m['subject'], 'Žádost vrácena') && str_contains($m['body'], 'Účet musí být na jméno vlastníka.')));
    }

    public function testAutopilotAndPartnerLink(): void
    {
        $this->assertSame([], ap_src_requests('2026-12-01'));
        zadost_create($this->owner, 'osoby', $this->unit, ['persons' => '2', 'from' => '2026-12-01']);
        $items = ap_src_requests(date('Y-m-d'));
        $this->assertCount(1, $items);
        $this->assertSame('/admin/zadosti', $items[0]['href']);
        $_GET = ['zadost' => '5'];
        $this->assertSame('/admin/zadosti/5', partner_next());
        $this->assertTrue(partner_next_ok('/admin/zadosti/5'));
        $this->assertTrue(partner_next_ok('/admin/zadosti'));
        $this->assertFalse(partner_next_ok('/admin/zadosti/5/x'));
        zadost_setting('zadosti_enabled', '0');
        $this->assertFalse(zadost_enabled());
        $this->assertSame([], ap_src_requests(date('Y-m-d')), 'vypnutá funkce se v úkolech neukazuje');
    }

    /** Návrh #51: krátkodobý pronájem (turisté) – druh pronájmu a kontakt pro výbor, přehled pronajímaných bytů. */
    public function testShortTermRentalNotice(): void
    {
        rental_ready();
        q('DELETE FROM unit_rental');
        try {
            $this->assertStringContainsString('kontakt', (string) zadost_create($this->owner, 'podnajem', $this->unit, ['kind' => 'short', 'from' => '2027-01-01', 'contact' => '']));
            $this->assertStringContainsString('Kdo v bytě bydlí', (string) zadost_create($this->owner, 'podnajem', $this->unit, ['kind' => 'long', 'tenant' => '', 'from' => '2027-01-01', 'persons' => '2']));
            $this->assertIsString(zadost_create($this->owner, 'podnajem', $this->unit, ['kind' => 'hack', 'tenant' => 'X', 'from' => '2027-01-01', 'persons' => '1']));

            $z = $this->approve(zadost_create($this->owner, 'podnajem', $this->unit, ['kind' => 'short', 'from' => '2027-01-01', 'contact' => '+420 601 234 567 (správce pronájmu)']));
            $this->assertSame('approved', $z['status']);
            $this->assertContains(['Druh pronájmu', 'Krátkodobý pronájem (turisté, ubytování)'], zadost_rows($z), 'druh se ukazuje česky, ne jako interní hodnota');
            $r = rental_get($this->unit);
            $this->assertSame('short', $r['kind']);
            $this->assertSame('+420 601 234 567 (správce pronájmu)', $r['contact']);
            $this->assertStringContainsString('Krátkodobý pronájem', unit_facts($this->unit)['sublet']);
            $this->assertSame([$this->unit], array_map('intval', array_column(rental_list('short'), 'unit_id')));
            $this->loginAs('admin');
            $rows = [];
            $f = 'cekaji';
            $pending = 0;
            $enabled = true;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/zadosti/admin.php';
            $html = (string) ob_get_clean();
            foreach (['Krátkodobě pronajímané byty', '+420 601 234 567', '§ 1177', '§ 1184', 'nejméně 30 dnů'] as $needle) {
                $this->assertStringContainsString($needle, $html);
            }

            // Dlouhodobý nájem bez kontaktu (dosavadní formulář bez volby druhu) zůstává funkční a krátkodobý příznak zruší.
            $this->approve(zadost_create($this->owner, 'podnajem', $this->unit, ['tenant' => 'Jana Ukázková', 'from' => '2027-02-01', 'to' => '', 'persons' => '2']));
            $this->assertSame('long', rental_get($this->unit)['kind']);
            $this->assertSame([], rental_list('short'));
            $this->assertSame('Jana Ukázková, od 1. 2. 2027, osob 2', unit_facts($this->unit)['sublet']);
        } finally {
            q('DELETE FROM unit_rental');
        }
    }
}
