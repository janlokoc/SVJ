<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úzká nabídka „Měsíční informace o spotřebě: zařídíme to za Vás“ – proklik a založený web se počítají zvlášť (12/2026). */
final class NabidkaSpotrebaTest extends TestCase
{
    protected function tearDown(): void
    {
        signup_stats_schema();
        pq("DELETE FROM signup_stats WHERE kind LIKE 'nabidka:%' AND day = '2031-02-02'");
        parent::tearDown();
    }

    public function testClicksAndSitesAreCountedPerOffer(): void
    {
        $this->assertArrayHasKey('spotreba', SIGNUP_OFFERS);
        signup_stat('nabidka:spotreba:klik', '2031-02-02');
        signup_stat('nabidka:spotreba:klik', '2031-02-02');
        signup_stat('nabidka:spotreba:web', '2031-02-02');
        $n = [];
        foreach (pq("SELECT kind, n FROM signup_stats WHERE day = '2031-02-02'") as $r) {
            $n[$r['kind']] = (int) $r['n'];
        }
        $this->assertSame(2, $n['nabidka:spotreba:klik']);
        $this->assertSame(1, $n['nabidka:spotreba:web']);
        $offers = signup_stats_summary(30)['offers'];
        $this->assertSame(['label', 'clicks', 'sites'], array_keys($offers[0]));
    }

    public function testPageOffersItAndSignupOnlyAcceptsKnownOffer(): void
    {
        $root = dirname(__DIR__, 2) . '/app/';
        $page = (string) file_get_contents($root . 'views/ext/pricing/consumption.php');
        $this->assertStringContainsString("url('/registrace?nabidka=spotreba')", $page);
        $this->assertStringContainsString('id="zaridime"', $page);
        $this->assertStringContainsString('ročně<?= bez_dph() ?>', $page, '„bez DPH“ jen u plátce');
        $this->assertStringContainsString('PLAN_TRIAL_DAYS', $page, 'délka zkoušky z konstanty, ne napevno');
        $site = (string) file_get_contents($root . 'platform_site.php');
        $this->assertStringContainsString("isset(SIGNUP_OFFERS[\$_GET['nabidka']])", $site, 'neznámá nabídka z adresy se nezapočítá');
        $this->assertSame(2, substr_count($site, "signup_stat('nabidka:' . \$signupOffer . ':web')"), 'založený web se počítá u obou cest registrace');
        $this->assertStringContainsString("\$of['label']", (string) file_get_contents($root . 'views/ext/navstevnost/console.php'));
    }
}
