<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Změna smlouvy o zpracování kvůli AI v účetním deníku: oznámení domům, 30 dní lhůta, znění před a po, zapnutí AI (app/ext/smlouva_ai_lib.php). */
final class SmlouvaAiTest extends TestCase
{
    private string $created = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->created = (string) tenant_row(TENANT)['created_at'];
        $this->clean();
        $this->createdAt('2026-01-01 10:00:00');
    }
    protected function tearDown(): void
    {
        $this->clean();
        $this->createdAt($this->created);
        parent::tearDown();
    }
    private function clean(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%'");
        pset('__reset');
    }
    private function createdAt(string $at): void
    {
        pq('UPDATE tenants SET created_at = ? WHERE slug = ?', [$at, TENANT]);
        tenant_row('__reset');
    }
    private function in(int $days): string
    {
        return date('Y-m-d', strtotime(($days < 0 ? '' : '+') . $days . ' days'));
    }

    public function testNothingChangesBeforeAnnouncement(): void
    {
        $this->assertFalse(dpaz_active());
        $this->assertFalse(ucd_ai_on());
        $this->assertSame(PLATFORM_DPA, dpaz_contract(PLATFORM_DPA));
        $this->assertSame(PRIVACY_DEFAULT, dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertFalse(operator_todo()['smlouva-ai']['ready']);
        $this->assertContains(TENANT, dpaz_waiting());
    }
    public function testAnnouncementStartsThirtyDays(): void
    {
        [$n, $left] = dpaz_announce();
        $this->assertGreaterThan(0, $n);
        $this->assertSame($this->in(30), dpaz_from());
        $m = array_values(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'Změna smlouvy')));
        $this->assertNotEmpty($m);
        $this->assertSame($this->in(0), dpaz_sent()[TENANT]);
        $this->assertFalse(dpaz_active(), 'před účinností AI neběží');
        $this->assertStringContainsString('Změna od ' . cz_date($this->in(30)), dpaz_contract(PLATFORM_DPA));
        $this->assertSame($left === 0, operator_todo()['smlouva-ai']['ready']);
        $count = count($this->mails());
        $this->assertSame(0, dpaz_announce()[0], 'podruhé už stejný dům nic nedostane');
        $this->assertCount($count, $this->mails());
        $this->assertStringContainsString('Číst nahrané dokumenty', dpaz_mail_text($this->in(30)));
    }
    public function testAfterThirtyDaysTheContractAndAiFollow(): void
    {
        pset_save('dpaz_from', $this->in(0));
        pset_save('dpaz_sent', (string) json_encode([TENANT => $this->in(-30)]));
        $this->assertTrue(dpaz_active());
        $c = dpaz_contract(PLATFORM_DPA);
        $this->assertStringContainsString('navrhnout údaje, ' . DPAZ_TEXT . ', text aktuality', $c);
        $this->assertStringNotContainsString('Změna od', $c);
        $this->assertSame($c, dpaz_contract($c), 'nedoplní se dvakrát');
        $this->assertStringContainsString(DPAZ_TEXT, dpaz_contract('Vlastní smlouva.'));
        $this->assertStringContainsString('textu odchozích plateb domu', dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertSame('Vlastní text výboru', dpaz_privacy('Vlastní text výboru'));
    }
    public function testHouseWithoutNoticeHasNoAi(): void
    {
        pset_save('dpaz_from', $this->in(-5));
        $this->assertFalse(dpaz_active(), 'oznámení nedostal');
        $this->assertSame(PLATFORM_DPA, dpaz_contract(PLATFORM_DPA));
        $this->assertContains(TENANT, dpaz_waiting());
        dpaz_announce();
        $this->assertSame($this->in(30), dpaz_house_from(TENANT), 'dodatečné oznámení má vlastní lhůtu');
        $this->assertSame($this->in(-5), dpaz_from());
        $this->assertFalse(dpaz_active());
    }
    public function testNewHouseAcceptedTheChangedContract(): void
    {
        pset_save('dpaz_from', $this->in(-1));
        $this->createdAt($this->in(-10) . ' 10:00:00');
        $this->assertTrue(dpaz_active());
        $this->assertNotContains(TENANT, dpaz_waiting());
    }
}
