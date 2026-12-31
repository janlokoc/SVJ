<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Zkouška Premium se nabídne velkým tlačítkem až po spuštění webu a jen domu ve Zdarma, který ji ještě neměl. */
final class NabidkaPremiumTest extends TestCase
{
    /** Řádek domu, jak ho vrací databáze platformy (sloupce, které o nabídce rozhodují). */
    private const DUM = ['slug' => 'dum', 'billing' => 1, 'demo' => 0, 'trial_used' => '', 'trial_plan' => '', 'trial_ends' => '', 'plan' => '',
        'paid_until' => '', 'partner_billing' => 0, 'partner_status' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        db()->beginTransaction();
        q('DELETE FROM mailings');
        q("DELETE FROM settings WHERE `key` IN ('launched_at', 'onb_hidden') OR `key` LIKE 'dash_hide_premium%'");
        setting('__reset');
        $this->loginAs('admin');
    }

    protected function tearDown(): void
    {
        db()->rollBack();
        setting('__reset');
        parent::tearDown();
    }

    public function testOfferedOnlyAfterLaunch(): void
    {
        $this->assertSame('', edition_trial_offer(self::DUM), 'před spuštěním výbor nerušit');
        start_setting('launched_at', '2027-01-05 10:00:00');
        $html = edition_trial_offer(self::DUM);
        $this->assertStringContainsString('Vyzkoušejte Premium na ' . PLAN_TRIAL_DAYS . ' dní zdarma', $html);
        $this->assertStringContainsString('action="' . url('/admin/predplatne/zkouska-edice') . '"', $html);
        $this->assertStringContainsString('name="edition" value="premium"', $html);
        $this->assertStringContainsString('Nic neplatíte.', $html);
    }

    public function testNotOfferedWhenItMakesNoSense(): void
    {
        start_setting('launched_at', '2027-01-05 10:00:00');
        $ahead = date('Y-m-d', strtotime('+30 day'));
        foreach ([
            'zkoušku už měl' => ['trial_used' => '2027-01-01 10:00:00'],
            'zkouška běží (dopis)' => ['trial_used' => '2027-01-01 10:00:00', 'trial_plan' => 'premium', 'trial_ends' => $ahead],
            'zaplacený Standard' => ['plan' => 'standard', 'paid_until' => $ahead],
            'web bez placení' => ['billing' => 0],
            'ukázka' => ['demo' => 1],
            'platí správcovská firma' => ['partner_billing' => 1, 'partner_status' => 'active'],
        ] as $why => $change) {
            $this->assertSame('', edition_trial_offer(array_merge(self::DUM, $change)), $why);
        }
        $this->assertSame('', edition_trial_offer(null));
        q("UPDATE users SET role = 'kontrola' WHERE id = ?", [(int) user()['id']]);
        user(true);
        $this->assertSame('', edition_trial_offer(self::DUM), 'kontrolní komise edici nezapíná');
    }

    public function testHidingWorksOnOverviewOnly(): void
    {
        start_setting('launched_at', '2027-01-05 10:00:00');
        $this->assertStringContainsString('Příště nezobrazovat', edition_trial_offer(self::DUM, true));
        $this->assertArrayHasKey('premium', DASH_NOTICES);
        dash_hide('premium');
        $this->assertSame('', edition_trial_offer(self::DUM, true));
        $this->assertNotSame('', edition_trial_offer(self::DUM), 'na stránce Spuštění webu zůstává');
    }
}
