<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Bezplatné čtení papírů a dokladů a ochrana proti vyčerpání zakládáním mnoha webů (app/ext/ai_zdarma_lib.php). */
final class AiZdarmaTest extends TestCase
{
    private const ICO = '00000019';   // smyšlené, jen platná kontrolní číslice
    private array $settings = [];
    private array $platform = [];
    private array $tenant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = ['ico' => setting('ico'), 'verify_pending' => setting('verify_pending'), 'ai_free_ne' => ''];
        foreach (['ai_op_cap', 'contact_email', 'ai_free_alert', 'ai_op_mczk_' . date('Y-m'), 'ai_free_mczk_' . date('Y-m-d'), 'hlp_free_' . TENANT] as $k) {
            $this->platform[$k] = pset($k);
        }
        $this->tenant = tenant_row(TENANT);
        pq('DELETE FROM ai_free');
        start_setting('ico', self::ICO);
        start_setting('verify_pending', '');
        pset_save('ai_op_cap', '500');
        pset_save('contact_email', 'provoz@example.cz');
        pset_save('ai_free_alert', '');
        pset_save('ai_op_mczk_' . date('Y-m'), '0');
        $GLOBALS['ARES_FAKE'] = fn(): array => ['ico' => self::ICO, 'obchodniJmeno' => 'SVJ Zahradní 12', 'pravniForma' => '145'];
        $GLOBALS['AIF_FAKE'] = fn(): array => ['text' => '{}'];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ARES_FAKE'], $GLOBALS['AIF_FAKE']);
        foreach ($this->settings as $k => $v) {
            start_setting($k, $v);
        }
        foreach ($this->platform as $k => $v) {
            $v === '' ? pq('DELETE FROM platform_settings WHERE key = ?', [$k]) : pset_save($k, $v);
        }
        pset('__reset');
        pq('DELETE FROM ai_free');
        $this->owner($this->tenant['owner_email'], (int) $this->tenant['partner_id'], $this->tenant['partner_status']);
        parent::tearDown();
    }

    private function owner(string $email, int $partner = 0, string $status = ''): void
    {
        pq('UPDATE tenants SET owner_email = ?, partner_id = ?, partner_status = ? WHERE slug = ?', [$email, $partner, $status, TENANT]);
    }

    /** Založí v evidenci jiné domy téhož zakladatele nebo sítě. */
    private function others(int $n, string $founder, string $net, string $at = ''): void
    {
        for ($i = 0; $i < $n; $i++) {
            pq('INSERT INTO ai_free (slug, ico, founder, net, at) VALUES (?,?,?,?,?)', ['jiny-' . $i, '9000000' . $i, $founder === '' ? '' : ai_free_hash($founder), $net === '' ? '' : ai_free_hash($net), $at ?: date('Y-m-d H:i:s')]);
        }
    }

    public function testPagesThenCreditAndFailureIsGivenBack(): void
    {
        $free = [];
        $GLOBALS['AIF_FAKE'] = function () use (&$free): array {
            $free[] = !empty($GLOBALS['AI_OPERATOR_PAYS']);
            return ['text' => '{}'];
        };
        $this->assertSame(PAP_FREE_PAGES, pap_free_left());
        $this->assertNull(pap_quota_error(), 'dům bez kreditu může číst');
        pap_ai('x', [], PAP_FREE_PAGES - 1);
        $this->assertSame(1, pap_free_left());
        pap_ai('x', [], 5);   // poslední skupina se dočte celá zdarma
        pap_ai('x', [], 1);
        $this->assertSame([true, true, false], $free);
        $this->assertSame([0, HLP_FREE_DOCS], [pap_free_left(), hlp_free_left()], 'papíry a doklady se počítají zvlášť');
        $GLOBALS['AIF_FAKE'] = fn(): array => ['error' => 'Služba AI teď neodpovídá.'];
        hlp_ai('x', []);
        $this->assertSame(HLP_FREE_DOCS, hlp_free_left(), 'nepovedené čtení se nepočítá');
        $this->assertArrayNotHasKey('AI_FREE_READING', $GLOBALS);
    }

    public function testOncePerIco(): void
    {
        pap_ai('x', [], 4);
        start_setting('ico', '00000027');
        $this->assertSame(PAP_FREE_PAGES - 4, pap_free_left(), 'změna IČO nic nevrátí');
        start_setting('ico', self::ICO);
        pq("UPDATE ai_free SET slug = 'smazany-web'");
        $this->assertSame(PAP_FREE_PAGES - 4, pap_free_left(), 'znovu založený web pokračuje tam, kde smazaný skončil');
        pap_ai('x', [], 1);
        $this->assertSame([TENANT, 5], array_values(pq('SELECT slug, pages FROM ai_free')->fetch(\PDO::FETCH_ASSOC)));
        pq("INSERT INTO tenants (slug, name, title, created_at) VALUES ('druhy-web', 'x', 'x', '2026-12-30 10:00:00')");
        try {
            pq("UPDATE ai_free SET slug = 'druhy-web'");
            $this->assertSame(0, pap_free_left());
            $this->assertStringContainsString('jiný web', ai_free_note('pages'));
        } finally {
            pq("DELETE FROM tenants WHERE slug = 'druhy-web'");
        }
    }

    public function testNeedsConfirmedMailAndRealHouse(): void
    {
        start_setting('ico', '');
        $this->assertSame(0, pap_free_left());
        $this->assertStringContainsString('IČO', ai_free_note('pages'));
        start_setting('ico', self::ICO);
        start_setting('verify_pending', 'otisk|a@example.cz');
        $this->assertStringContainsString('potvrďte svůj e-mail', ai_free_note('docs'));
        start_setting('verify_pending', '');
        $GLOBALS['ARES_FAKE'] = fn(): array => ['ico' => self::ICO, 'obchodniJmeno' => 'Jiná firma', 'pravniForma' => '112'];
        $paid = null;
        $GLOBALS['AIF_FAKE'] = function () use (&$paid): array {
            $paid = !empty($GLOBALS['AI_OPERATOR_PAYS']);
            return ['text' => '{}'];
        };
        pap_ai('x', [], 1);
        $this->assertFalse($paid, 'firma, která není SVJ, zdarma nečte');
        $this->assertStringContainsString('ARES', ai_free_note('pages'));
        start_setting('ai_free_ne', '');
        $GLOBALS['ARES_FAKE'] = fn() => null;
        pap_ai('x', [], 1);
        $this->assertTrue($paid, 'nedostupný ARES poctivý dům nezastaví');
    }

    public function testManyHousesOfOneFounderOrNetwork(): void
    {
        $this->owner('Jan.Novak+svj4@gmail.com');
        $this->others(AI_FREE_FOUNDER_HOUSES, 'jannovak@gmail.com', '');
        $before = count($this->mails());
        $this->assertSame(0, pap_free_left());
        $this->assertStringContainsString('nejvýš tři domy', ai_free_note('pages'));
        $this->assertSame($before + 1, count($this->mails()), 'provozovatel dostane jeden e-mail denně');
        $this->assertStringContainsString(TENANT, ai_free_alert_today());
        $this->owner('Jan.Novak+svj4@gmail.com', 1, 'active');
        $this->assertSame(PAP_FREE_PAGES, pap_free_left(), 'domy schválené správcovské firmy se nepočítají');

        pq('DELETE FROM ai_free');
        $this->owner('nekdo@example.cz');
        $this->others(AI_FREE_FOUNDER_HOUSES, '', ai_free_net(client_ip()));
        $this->assertSame(0, pap_free_left(), 'střídání e-mailů z jedné sítě nepomůže');
        pq('UPDATE ai_free SET at = ?', [date('Y-m-d H:i:s', strtotime('-31 days'))]);
        $this->assertSame(PAP_FREE_PAGES, pap_free_left());
        pap_ai('x', [], 1);
        $this->assertSame(1, (int) pq("SELECT COUNT(*) FROM ai_free WHERE net <> ''")->fetchColumn(), 'otisky sítí se po 30 dnech mažou');
    }

    public function testOneDayCannotUseUpTheMonth(): void
    {
        $GLOBALS['AI_FREE_READING'] = true;
        ai_free_track(49000);
        $this->assertSame(PAP_FREE_PAGES, pap_free_left());
        $this->assertSame('', ai_free_alert_today());
        ai_free_track(1000);
        unset($GLOBALS['AI_FREE_READING']);
        $this->assertSame([0, 0], [pap_free_left(), hlp_free_left()], 'desetina stropu 500 Kč');
        $this->assertStringContainsString('zítra', ai_free_note('pages'));
        $this->assertStringContainsString('denní díl', ai_free_alert_today());
        $this->assertNull(ai_op_error(), 'ostatní AI zdarma jede dál');
        pset_save('ai_op_cap', '0');
        $this->assertSame((float) AI_FREE_DAY_CZK, ai_free_day_cap(), 'denní strop platí i bez měsíčního');
    }

    public function testNoRawPersonalDataIsKept(): void
    {
        $this->owner('nekdo@example.cz');
        pap_ai('x', [], 1);
        $row = (string) json_encode(pq('SELECT * FROM ai_free')->fetch());
        $this->assertStringNotContainsString('nekdo', $row);
        $this->assertStringNotContainsString(client_ip(), $row);
        $this->assertSame(ai_free_net('2001:db8:1:2:3::4'), ai_free_net('2001:db8:1:2:ffff::1'), 'IPv6 podle /64');
    }

    /** Otisky se mažou každý den, i když mezitím nikdo zdarma nečte; lhůty odpovídají zásadám ochrany údajů. */
    public function testFingerprintsExpireDaily(): void
    {
        foreach (['novy' => '-29 days', 'mesicni' => '-31 days', 'rocni' => '-13 months'] as $slug => $age) {
            pq('INSERT INTO ai_free (slug, ico, founder, net, pages, at) VALUES (?,?,?,?,?,?)', [$slug, $slug, 'f', 'n', 3, date('Y-m-d H:i:s', strtotime($age))]);
        }
        $last = pset('last_daily');
        pset_save('last_daily', '');
        platform_daily();
        pset_save('last_daily', $last);
        $rows = array_column(pq('SELECT slug, founder, net, pages FROM ai_free')->fetchAll(\PDO::FETCH_ASSOC), null, 'slug');
        $this->assertSame(['f', 'n'], [$rows['novy']['founder'], $rows['novy']['net']]);
        $this->assertSame(['f', ''], [$rows['mesicni']['founder'], $rows['mesicni']['net']]);
        $this->assertSame(['', '', 3], [$rows['rocni']['founder'], $rows['rocni']['net'], (int) $rows['rocni']['pages']]);
        $this->assertStringContainsString('Otisk IP adresy u čtení zdarma 30 dní, otisk e-mailu 1 rok', PLATFORM_PRIVACY);
    }

    /** Co dům v hlídači přečetl před zavedením evidence, zůstává započítané. */
    public function testOldCounterIsCarriedOver(): void
    {
        pset_save('hlp_free_' . TENANT, (string) (HLP_FREE_DOCS - 1));
        $this->assertSame(1, hlp_free_left());
        hlp_ai('x', []);
        $this->assertSame(0, hlp_free_left());
    }

    /** PDF, které počet stran neprozradí, se nesmí tvářit jako jedna stránka. */
    public function testScanWithHiddenPageCountIsEstimated(): void
    {
        $name = bin2hex(random_bytes(8)) . '.pdf';
        file_put_contents(UPLOAD_DIR . '/' . $name, '%PDF-1.7 ' . str_repeat('x', 900000));
        try {
            $this->assertSame(5, pap_input([['filename' => $name, 'original_name' => 'sken.pdf']])['pages'] ?? null);
        } finally {
            unlink(UPLOAD_DIR . '/' . $name);
        }
    }
}
