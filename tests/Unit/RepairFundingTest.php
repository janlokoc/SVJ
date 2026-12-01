<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #14: financování opravy úvěrem nebo bezúročným úvěrem NZÚ ve výhledu fondu oprav. */
final class RepairFundingTest extends TestCase
{
    private function settings(): array
    {
        return ['balance' => 100000.0, 'balance_date' => '2026-12-31', 'mode' => 'shares', 'monthly' => 10000.0, 'years' => 10, 'inflation' => 0.0, 'published' => false];
    }

    public function testInterestFreeLoanSpreadsCost(): void
    {
        $r = ['title' => 'Zateplení', 'year' => 2028, 'cost' => 1000000, 'priority' => 1, 'status' => 'planned', 'note' => '',
            'funding' => 'nzu', 'loan_amount' => 800000, 'loan_years' => 8, 'loan_rate' => 0.0];
        $p = modf_fund_projection($this->settings(), [$r], 10);
        $y = array_column($p['years'], null, 'year');
        $this->assertSame(200000.0, $y[2028]['cost'], 'Z fondu jen část bez úvěru.');
        $this->assertSame(100000.0, $y[2029]['cost'], 'Splátka 800 000 / 8 let.');
        $this->assertSame(100000.0, $y[2029]['repay']);
        $this->assertSame(100000.0, $y[2035]['cost'], 'Splátky jen do konce horizontu výhledu.');
        // Bez úvěru by fond šel do mínusu, s bezúročným úvěrem ne.
        $without = modf_fund_projection($this->settings(), [['funding' => 'fund'] + $r], 10);
        $this->assertNotNull($without['first_negative']);
        $this->assertNull($p['first_negative']);
    }

    public function testAnnuity(): void
    {
        $this->assertEqualsWithDelta(100000.0, modf_loan_payment(1000000, 10, 0), 0.001);
        // 1 000 000 Kč na 10 let při 5 % ročně: anuita ≈ 129 504,57 Kč.
        $this->assertEqualsWithDelta(129504.57, modf_loan_payment(1000000, 10, 5), 0.01);
        $this->assertSame(0.0, modf_loan_payment(0, 10, 5));
    }

    public function testValidateAndSave(): void
    {
        $base = ['title' => 'Fotovoltaika', 'year' => (int) date('Y') + 1, 'cost' => '500000', 'priority' => 2, 'status' => 'planned', 'note' => ''];
        [, $err] = modf_repair_validate($base + ['funding' => 'nzu', 'loan_amount' => '600000', 'loan_years' => '10']);
        $this->assertNotEmpty($err, 'Úvěr nesmí převýšit náklady.');
        [$d, $err] = modf_repair_validate($base + ['funding' => 'nzu', 'loan_amount' => '400000', 'loan_years' => '10', 'loan_rate' => '4']);
        $this->assertSame([], $err);
        $this->assertSame(0.0, $d['loan_rate'], 'NZÚ je bezúročný.');
        $id = modf_repair_save($d);
        $row = array_values(array_filter(modf_repairs(), fn($r) => (int) $r['id'] === $id))[0];
        $this->assertSame('nzu', $row['funding']);
        $this->assertSame(400000, $row['loan_amount']);
        [$d2] = modf_repair_validate($base + ['funding' => 'fund', 'loan_amount' => '400000']);
        modf_repair_save($d2, $id);
        $row = array_values(array_filter(modf_repairs(), fn($r) => (int) $r['id'] === $id))[0];
        $this->assertSame('fund', $row['funding']);
        q('DELETE FROM modf_repairs WHERE id = ?', [$id]);
    }

    public function testNewModuleTablesAreBackedUp(): void
    {
        $t = backup_ext_tables();
        foreach (['modf_repair_funding', 'brigades', 'brigade_signups', 'gallery_albums', 'gallery_photos', 'event_series', 'meter_info', 'meter_notice_log'] as $table) {
            $this->assertContains($table, $t);
        }
    }
}
