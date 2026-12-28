<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Změna provozovatele z plátce DPH (firma v obchodním rejstříku) na neplátce (podnikatel v živnostenském rejstříku). */
final class ProvozovatelZmenaTest extends TestCase
{
    private const KEYS = ['op_name', 'op_address', 'op_ico', 'op_dic', 'op_register', 'op_phone', 'hosting_note', 'vat_payer', 'vat_rate', 'invoice_due_days', 'invoice_note', 'account', 'recipient'];

    /** @var array<string, string> */
    private array $snap = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $k) {
            $this->snap[$k] = pset($k);
        }
        foreach (['op_name' => 'Vzorová firma s.r.o.', 'op_address' => 'Ulice 1, Praha', 'op_ico' => '12345678', 'op_dic' => 'CZ12345678', 'op_register' => 'C 1, Městský soud v Praze',
            'vat_payer' => '1', 'vat_rate' => '21', 'invoice_due_days' => '14', 'invoice_note' => ''] as $k => $v) {
            pset_save($k, $v);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->snap as $k => $v) {
            pset_save($k, $v);
        }
    }

    private function operatorPost(): array
    {
        return ['op_name' => 'Jana Vzorová', 'op_address' => 'Vzorová 2, Praha', 'op_ico' => '87654321', 'op_dic' => '', 'op_phone' => '',
            'op_register' => 'Fyzická osoba zapsaná v živnostenském rejstříku', 'hosting_note' => ''];
    }

    public function testSwitchToNonPayer(): void
    {
        // DIČ plátce smazat nejde, dokud je zaškrtnutý plátce.
        $this->assertNotSame([], console_settings_save($this->operatorPost(), 'provozovatel')['errors']);
        $this->assertSame('CZ12345678', pset('op_dic'));

        $r = console_settings_save(['vat_rate' => '21', 'invoice_due_days' => '14', 'invoice_note' => ''], 'faktury');
        $this->assertSame([], $r['errors']);
        $this->assertFalse(vat_payer());
        $this->assertSame('Dodavatel není plátcem DPH.', pset('invoice_note'), 'poznámka se doplní sama');
        $this->assertContains('Plátce DPH', array_column(launch_checklist(), 0), 'zbylé DIČ u neplátce web připomene');

        $this->assertSame([], console_settings_save($this->operatorPost(), 'provozovatel')['errors']);
        $this->assertSame('', operator()['dic']);
        $this->assertSame('Jana Vzorová', operator()['name']);
        $this->assertNotContains('Plátce DPH', array_column(launch_checklist(), 0), 'neplátci bez DIČ nic nechybí');
        $this->assertSame('Nejsme plátci DPH, ceny jsou konečné.', vat_note());
        $this->assertSame(0, vat_rate_now());
    }

    public function testPayerKeepsEmptyNote(): void
    {
        console_settings_save(['vat_payer' => 'on', 'vat_rate' => '21', 'invoice_due_days' => '14', 'invoice_note' => 'Dodavatel není plátcem DPH.'], 'faktury');
        $this->assertTrue(vat_payer());
        $this->assertSame('', pset('invoice_note'));
    }

    public function testOwnNoteIsKept(): void
    {
        console_settings_save(['vat_rate' => '21', 'invoice_due_days' => '14', 'invoice_note' => 'Děkujeme.'], 'faktury');
        $this->assertSame('Děkujeme.', pset('invoice_note'));
    }
}
