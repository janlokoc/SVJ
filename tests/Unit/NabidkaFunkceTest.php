<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nabídka funkce na zkoušku u práce, kterou výbor dělá: jedna, k věci, poctivá a odmítnutá se nevrací. */
final class NabidkaFunkceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        db()->beginTransaction();
        q("DELETE FROM settings WHERE `key` LIKE 'dash_hide_tip-%' OR `key` LIKE 'tip_pause_%'");
        start_setting('launched_at', '2027-01-05 10:00:00');
        $this->loginAs('admin');
        q("INSERT INTO suppliers (name, field, phone, email, note) VALUES ('Zkušební firma', '', '', '', '')");
    }

    protected function tearDown(): void
    {
        db()->rollBack();
        setting('__reset');
        parent::tearDown();
    }

    private static function free(): callable
    {
        return fn(string $f): string => 'available';
    }

    public function testEveryTipIsRealFeatureAndWorkingQuery(): void
    {
        foreach (FEATURE_TIPS as $page => $tips) {
            $this->assertNull(plan_feature_for($page), $page . ': nabízí se jen na stránce, kterou má dům ve Zdarma');
            foreach ($tips as [$feature, $sql, $min, $ask, $gain, $to, $forms]) {
                $this->assertArrayHasKey($feature, PLAN_FEATURES);
                $this->assertGreaterThan(0, $min);
                $this->assertGreaterThanOrEqual(0, (int) val($sql));
                $this->assertMatchesRegularExpression('~^/admin/[a-z0-9/-]*$~', $to, 'adresa musí projít kontrolou v /admin/predplatne/zkusit');
                $this->assertSame(str_contains($ask, '{n}'), $forms !== []);
                $this->assertStringEndsWith('.', $gain);
            }
        }
    }

    public function testOfferIsHonestAndOneAtATime(): void
    {
        $html = feature_tip_html('/admin/dodavatele', self::free());
        $this->assertSame(1, substr_count($html, 'class="feature-tip"'));
        $this->assertStringContainsString('name="feature" value="preplatky"', $html);
        $this->assertStringContainsString('Vyzkoušet ' . PLAN_TRIAL_DAYS . ' dní zdarma', $html);
        $this->assertStringContainsString('Nic neplatíte a nic se samo neobjedná.', $html);
        $this->assertStringContainsString('Ne, děkuji', $html);
    }

    public function testUsesHouseNumbers(): void
    {
        q('DELETE FROM tickets');
        $this->assertSame('', feature_tip_html('/admin/zavady', self::free()), 'bez závad není co nabízet');
        q("INSERT INTO tickets (subject, body) VALUES ('Světlo', 'x'), ('Dveře', 'x')");
        $this->assertStringContainsString('Máte 2 otevřené závady.', feature_tip_html('/admin/zavady', self::free()));
    }

    public function testRefusedDoesNotReturnButOtherWorkMayAsk(): void
    {
        $this->assertFalse(feature_tip_refuse('/admin/dodavatele', 'api'), 'odmítnout jde jen to, co stránka nabízí');
        $this->assertTrue(feature_tip_refuse('/admin/dodavatele', 'preplatky'));
        $this->assertNull(feature_tip('/admin/dodavatele', self::free()), 'na téže stránce je klid');
        $this->assertNotNull(feature_tip('/admin/jednotky', self::free()), 'u jiné práce se web zeptat smí');
        start_setting(feature_tip_pause_key('/admin/dodavatele'), date('Y-m-d'));
        $this->assertSame('smlouvy', feature_tip('/admin/dodavatele', self::free())[0], 'po přestávce jiná funkce, ne ta odmítnutá');
    }

    public function testNotOfferedWhenItMakesNoSense(): void
    {
        foreach (['on', 'trial', 'expired'] as $state) {
            $this->assertNull(feature_tip('/admin/jednotky', fn() => $state), $state);
        }
        $this->assertNull(feature_tip('/admin/nastaveni', self::free()));
        start_setting('launched_at', '');
        q('DELETE FROM mailings');
        $this->assertNull(feature_tip('/admin/jednotky', self::free()), 'před spuštěním výbor nerušit');
        start_setting('launched_at', '2027-01-05 10:00:00');
        q("UPDATE users SET role = 'kontrola' WHERE id = ?", [(int) user()['id']]);
        user(true);
        $this->assertNull(feature_tip('/admin/jednotky', self::free()), 'kontrolní komise funkce nezapíná');
    }

    public function testPlacedUnderHeading(): void
    {
        $page = '<div><header class="page-head"><h1>X</h1></header><p>obsah</p></div>';
        $this->assertSame($page, feature_tip_attach($page, '/admin/nastaveni'));
        $this->assertSame('<p>bez nadpisu</p>', feature_tip_attach('<p>bez nadpisu</p>', '/admin/jednotky'));
    }
}
