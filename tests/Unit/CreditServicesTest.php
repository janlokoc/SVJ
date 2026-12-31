<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Služby placené z kreditu podle edice: online shromáždění (app/ext/hybrid_lib.php – Premium v ceně, Standard 490 Kč za termín,
 * vrácení při přepnutí zpět) a co je v edicích bez příplatku (insolvence v Premium, SSO všude, export do účetnictví od Standardu).
 *
 * Edice webu „dum“ se čte jednou za proces (plan_tenant()), proto testy edice Standard běží v samostatném procesu
 * (ten má vlastní dočasnou kopii platformy – změny se nepřenesou do ostatních testů).
 */
final class CreditServicesTest extends TestCase
{
    private function prepare(string $edition): void
    {
        if ($edition !== 'premium') {
            pq("UPDATE tenants SET billing = 1, plan = ?, paid_until = ?, trial_ends = '' WHERE slug = 'dum'", [$edition, date('Y-m-d', strtotime('+100 day'))]);
        }
        pset_save('beta_' . HYBRID_BETA, 'on');
        pset_save('credit_low_h', '0');
        q("INSERT INTO settings (`key`, value) VALUES ('hybrid_on', '1') ON CONFLICT(`key`) DO UPDATE SET value = '1'");
        setting('__reset');
    }

    private function event(int $dayOffset = 10): int
    {
        q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program) VALUES (?,?,?,?,?,1,?)',
            ['Shromáždění ' . uniqid(), date('Y-m-d', strtotime(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' day')), '18:00', 'Sušárna', '', '']);
        return (int) db()->lastInsertId();
    }

    private static function online(string $form = 'online', string $url = 'https://meet.jit.si/Shromazdeni-test'): array
    {
        return ['hybrid_form' => $form, 'hybrid_video_url' => $url, 'hybrid_statutes' => '1', 'hybrid_statutes_ref' => 'čl. VIII odst. 4'];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOnlineMeetingFreeInStandardUnlessPriceSet(): void
    {
        $this->prepare('standard');
        $this->assertSame('standard', plan_edition());
        $this->assertTrue(hybrid_available());
        // Výchozí stav (11/2026): shromáždění online je v ceně i ve Standardu – nic se nestrhává.
        $this->assertFalse(hybrid_paid());
        $free = $this->event(12);
        $this->assertSame([], hybrid_event_check(self::online(), $free), 'bez kreditu jde online i ve Standardu');
        hybrid_event_store($free, self::online(), 1);
        $this->assertSame('online', hybrid_event($free)['form']);
        $this->assertSame(0, credit_balance_h(TENANT));
        // Kdyby provozovatel cenu v nastavení zavedl, platí se z kreditu jednou za termín.
        pset_save('price_online_meeting', '490');
        $this->assertTrue(hybrid_paid());
        $this->assertSame(49000, hybrid_price_h());
        $id = $this->event(10);

        // Bez kreditu formulář online formu odmítne (s odkazem na dobití ve formuláři).
        $err = hybrid_event_check(self::online(), $id);
        $this->assertCount(1, $err);
        $this->assertStringContainsString('490 Kč', str_replace("\u{a0}", ' ', $err[0]));
        $this->assertSame([], hybrid_event_check(self::online('prezencni', ''), $id), 'prezenční forma nic nestojí');
        ob_start();
        hybrid_form_fields($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Dobít kredit', $html);

        credit_add(TENANT, 100000, 'topup', 'test');
        $this->assertSame([], hybrid_event_check(self::online(), $id));
        hybrid_event_store($id, self::online(), 1);
        $this->assertSame('online', hybrid_event($id)['form']);
        $this->assertSame(51000, credit_balance_h(TENANT));
        $this->assertTrue(hybrid_charged($id));
        $this->assertSame([], hybrid_event_check(self::online('hybridni'), $id), 'zaplacený termín už kredit nepotřebuje');

        hybrid_event_store($id, self::online('hybridni', 'https://meet.jit.si/jina'), 1);
        $this->assertSame(51000, credit_balance_h(TENANT), 'jednou za termín');

        // Zpět na prezenční před začátkem, nikdo se nepřipojil → vrácení.
        hybrid_event_store($id, self::online('prezencni', ''), 1);
        $this->assertSame(100000, credit_balance_h(TENANT));
        $this->assertFalse(hybrid_charged($id));
        $last = credit_statement(TENANT, 1)[0];
        $this->assertSame(['online', 49000], [$last['kind'], (int) $last['delta_h']]);

        // Znovu online → znovu zaplaceno; když se už někdo připojil, při přepnutí zpět se nevrací.
        hybrid_event_store($id, self::online(), 1);
        $this->assertSame(51000, credit_balance_h(TENANT));
        hybrid_ready();
        q("INSERT INTO hybrid_attendance (event_id, unit_id, user_id, joined_at, verified) VALUES (?, 1, 1, ?, 'login')", [$id, date('Y-m-d H:i:s')]);
        hybrid_event_store($id, self::online('prezencni', ''), 1);
        $this->assertSame(51000, credit_balance_h(TENANT), 'někdo se připojil → bez vrácení');

        // Shromáždění, které už začalo, se nevrací.
        $past = $this->event(-1);
        hybrid_event_store($past, self::online(), 1);
        $this->assertSame(2000, credit_balance_h(TENANT));
        hybrid_event_store($past, self::online('prezencni', ''), 1);
        $this->assertSame(2000, credit_balance_h(TENANT), 'po začátku se nevrací');

        // Kredit nestačí (souběh): forma se nezmění, nic se nestrhne.
        $third = $this->event(20);
        hybrid_event_store($third, self::online(), 1);
        $this->assertSame('prezencni', hybrid_event($third)['form']);
        $this->assertSame(2000, credit_balance_h(TENANT));
    }

    /**
     * Edice Zdarma (12/2026): forma shromáždění nehraje roli. Online i hybridní forma jde u každého shromáždění bez placení;
     * edice omezuje jen počet shromáždění a hlasování za rok dohromady (plan_used_meetings).
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionCountsMeetingsAndPollsTogether(): void
    {
        $this->prepare('free');
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $this->assertSame('free', plan_edition());
        $this->assertTrue(hybrid_available(), 'online shromáždění je ve všech edicích');
        $first = $this->event(12);
        $second = $this->event(14);
        q('UPDATE events SET event_date = ? WHERE id IN (?, ?)', [date('Y') . '-12-31', $first, $second]);
        foreach ([$first, $second] as $id) {
            $this->assertFalse(hybrid_paid($id));
            $this->assertSame([], hybrid_event_check(self::online(), $id));
            hybrid_event_store($id, self::online(), 1);
            $this->assertSame('online', hybrid_event($id)['form'], 'i druhé shromáždění v roce může být online');
        }
        $this->assertSame(0, credit_balance_h(TENANT), 'nic se nestrhává');
        $this->assertStringNotContainsString('to už máte', $this->fields($second));

        // Společný limit: shromáždění (jakákoli forma) + hlasování mimo zasedání; hlasování u shromáždění ani náhradní shromáždění se nepočítá.
        assembly_ready();
        q("DELETE FROM polls WHERE opens_at >= ?", [date('Y-01-01')]);
        q("UPDATE events SET kind = '' WHERE substr(event_date, 1, 4) = ?", [date('Y')]);
        $this->assertSame(0, plan_used('polls'));
        assembly_set_kind($first, true);
        assembly_set_kind($second, true);
        $this->assertSame(2, plan_used('polls'), 'dvě shromáždění, prezenční i online');
        q("INSERT INTO polls (title, body, opens_at, closes_at, threshold, event_id) VALUES ('U shromáždění', '', ?, ?, 50, ?)", [date('Y-m-d'), date('Y-m-d', strtotime('+10 day')), $first]);
        $this->assertSame(2, plan_used('polls'), 'hlasování navázané na shromáždění je jeho součástí');
        $sub = $this->event(16);
        q('UPDATE events SET event_date = ? WHERE id = ?', [date('Y') . '-12-31', $sub]);
        assembly_set_kind($sub, true);
        q('INSERT INTO meeting_meta (event_id, notice_date, notice_how, updated_at, substitute_of) VALUES (?,?,?,?,?)', [$sub, '', '', date('Y-m-d H:i:s'), $first]);
        $this->assertSame(2, plan_used('polls'), 'náhradní shromáždění se nepočítá');
        $this->assertNull(plan_limit_error('polls'), 'třetí ještě jde');
        q("INSERT INTO polls (title, body, opens_at, closes_at, threshold) VALUES ('Per rollam', '', ?, ?, 50)", [date('Y-m-d'), date('Y-m-d', strtotime('+10 day'))]);
        $this->assertSame(3, plan_used('polls'));
        $err = (string) plan_limit_error('polls');
        $this->assertStringContainsString('3 shromáždění a hlasování za rok', $err);
    }

    /** Formulář termínu (část o formě shromáždění) pro daný termín. */
    private function fields(int $eventId): string
    {
        $h = hybrid_event($eventId);
        $jitsi = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/hybrid/_event_fields.php';
        return (string) ob_get_clean();
    }

    /** Veřejný ceník u online shromáždění cenu za další v edici Zdarma neuvádí, dokud ji provozovatel nenastaví. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPriceListDoesNotOfferPaidExtraMeeting(): void
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/credit/pricing_rows.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Služby z kreditu a doplňky', $html);
        $this->assertStringNotContainsString('Shromáždění online', $html);
        $this->assertStringNotContainsString('jedno v roce', $html);
    }

    public function testPremiumMeetingIsIncluded(): void
    {
        pq('DELETE FROM credit_ledger WHERE tenant = ?', [TENANT]);
        $saved = pq("SELECT value FROM platform_settings WHERE key = 'beta_" . HYBRID_BETA . "'")->fetchColumn();
        $hyb = val("SELECT value FROM settings WHERE `key` = 'hybrid_on'");
        $id = 0;
        try {
            $this->prepare('premium');
            $this->assertSame('premium', plan_edition());
            $this->assertFalse(hybrid_paid());
            $id = $this->event(5);
            $this->assertSame([], hybrid_event_check(self::online(), $id));
            hybrid_event_store($id, self::online(), 1);
            $this->assertSame('online', hybrid_event($id)['form']);
            $this->assertSame([], credit_statement(TENANT), 'v Premium se nic neplatí');
        } finally {
            q('DELETE FROM hybrid_events WHERE event_id = ?', [$id]);
            q('DELETE FROM events WHERE id = ?', [$id]);   // jiné testy (týdenní přehled) počítají nadcházející termíny
            $saved === false ? pq("DELETE FROM platform_settings WHERE key = 'beta_" . HYBRID_BETA . "'") : pset_save('beta_' . HYBRID_BETA, (string) $saved);
            pq("DELETE FROM platform_settings WHERE key = 'credit_low_h'");
            pset('__reset');
            $hyb === null || $hyb === false ? q("DELETE FROM settings WHERE `key` = 'hybrid_on'") : q("UPDATE settings SET value = ? WHERE `key` = 'hybrid_on'", [$hyb]);
            setting('__reset');
        }
    }

    // ---------- V ceně edic ----------

    public function testIncludedFeaturesByEdition(): void
    {
        // Export do účetnictví je od 12/2026 v Premium (napojení na jiné systémy); import jednotek zůstává ve všech edicích.
        $this->assertSame('premium', PLAN_FEATURES['ucetnictvi-export'][0]);
        $this->assertSame('ucetnictvi-export', plan_feature_for('/admin/ucetnictvi/export'));
        $this->assertNull(plan_feature_for('/admin/ucetnictvi'));
        $this->assertNull(plan_feature_for('/admin/ucetnictvi/import'));
        // Insolvence k Premium bez ceny, SSO jen podle betaprogramu. Propojení s dalšími bankami (PSD2) zrušeno 12/2026.
        $this->assertSame('premium', PLAN_FEATURES['platby'][0]);
        $this->assertArrayNotHasKey('bank-psd2', BETA_FEATURES);
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/app/ext/psd2_lib.php');
        $this->assertStringNotContainsString('PSD2', PLATFORM_DPA, 'zpracovatelská smlouva bez poskytovatele PSD2');
        $this->assertCount(3, PLATFORM_DPA_OLD, 'uložená smlouva s PSD2 i bez České pošty se sama nahradí novou');
        $this->assertArrayNotHasKey('rej_price_insolvence', REJ_PRICES);
        $this->assertArrayNotHasKey('sso', PLAN_FEATURES);
        foreach (['sms', 'exekuce', 'bankid', 'katastr', 'shromazdeni-online', 'insolvence', 'sso'] as $k) {
            $this->assertArrayHasKey($k, BETA_FEATURES, 'placené služby zůstávají v betaprogramu (výchozí stav vypnuto)');
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionCannotDownloadAccountingExport(): void
    {
        $this->prepare('free');
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '' WHERE slug = 'dum'");
        $this->assertSame('free', plan_edition());
        $this->assertFalse(plan_has('ucetnictvi-export'));
        $this->assertSame('available', plan_state('ucetnictvi-export'), 'jde vyzkoušet na 30 dní');
    }
}
