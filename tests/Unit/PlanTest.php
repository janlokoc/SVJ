<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Edice, limity, zkoušení funkcí a beta program (app/plan_lib.php).
 *
 * Edice aktuálního webu („dum“) se čte z řádku společenství jednou za proces (statická cache v plan_tenant()),
 * proto testy jiné edice než Premium běží v samostatném procesu: nejdřív upraví řádek „dum“, pak se poprvé ptají na edici.
 */
final class PlanTest extends TestCase
{
    /** @var array<string, ?string> uložené hodnoty nastavení služby (null = v tabulce nebyly) */
    private array $savedPsets = [];

    protected function tearDown(): void
    {
        foreach ($this->savedPsets as $key => $old) {
            if ($old === null) {
                pq('DELETE FROM platform_settings WHERE key = ?', [$key]);
                pset('__reset');
            } else {
                pset_save($key, $old);
            }
        }
        $this->savedPsets = [];
        parent::tearDown();
    }

    private function setPset(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->savedPsets)) {
            $v = pq('SELECT value FROM platform_settings WHERE key = ?', [$key])->fetchColumn();
            $this->savedPsets[$key] = $v === false ? null : (string) $v;
        }
        pset_save($key, $value);
    }

    private function clearPset(string $key): void
    {
        if (!array_key_exists($key, $this->savedPsets)) {
            $v = pq('SELECT value FROM platform_settings WHERE key = ?', [$key])->fetchColumn();
            $this->savedPsets[$key] = $v === false ? null : (string) $v;
        }
        pq('DELETE FROM platform_settings WHERE key = ?', [$key]);
        pset('__reset');
    }

    /** Nastaví edici webu „dum“ (jen v izolovaném procesu – před prvním dotazem na edici). */
    private function setDumEdition(string $edition): void
    {
        if ($edition === 'free') {
            pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        } else {
            pq("UPDATE tenants SET billing = 1, plan = ?, paid_until = ?, trial_ends = '' WHERE slug = 'dum'", [$edition, date('Y-m-d', strtotime('+100 day'))]);
        }
    }

    // ---------- Konstanty ----------

    public function testEditionConstantsAreConsistent(): void
    {
        $this->assertSame(['free', 'standard', 'premium'], array_keys(EDITIONS));
        $this->assertSame(array_keys(EDITIONS), array_keys(EDITION_RANK));
        $this->assertLessThan(EDITION_RANK['standard'], EDITION_RANK['free']);
        $this->assertLessThan(EDITION_RANK['premium'], EDITION_RANK['standard']);
        $this->assertSame(60, PLAN_TRIAL_DAYS, 'od 12/2026 zkouška 60 dní');
        foreach (array_keys(PLAN_LIMIT_DEFAULTS) as $edition) {
            $this->assertArrayHasKey($edition, EDITIONS);
            $this->assertSame(array_keys(PLAN_LIMITS), array_values(array_intersect(array_keys(PLAN_LIMITS), array_keys(PLAN_LIMIT_DEFAULTS[$edition]))));
            foreach (PLAN_LIMIT_DEFAULTS[$edition] as $key => $value) {
                $this->assertSame((string) $value, PLATFORM_DEFAULTS['lim_' . $edition . '_' . $key], "lim_{$edition}_{$key}");
            }
        }
    }

    public function testPlanFeaturesShape(): void
    {
        $this->assertNotEmpty(PLAN_FEATURES);
        foreach (PLAN_FEATURES as $key => $f) {
            $this->assertCount(4, $f, $key);
            $this->assertContains($f[0], ['standard', 'premium'], "$key: nejnižší edice nesmí být Zdarma");
            $this->assertNotSame('', $f[1]);
            $this->assertNotSame('', $f[2]);
            if ($f[3] !== null) {
                $this->assertNotFalse(@preg_match($f[3], ''), "$key: neplatný regulární výraz");
            }
        }
        foreach (array_keys(PLAN_MOVED) as $moved) {
            $this->assertSame('premium', PLAN_FEATURES[$moved][0], "$moved byl přesunut do Premium");
        }
    }

    public function testPlanFeatureFor(): void
    {
        $this->assertSame('klice', plan_feature_for('/admin/klice'));
        $this->assertSame('klice', plan_feature_for('/admin/klice/5'));
        $this->assertNull(plan_feature_for('/admin/ankety/5'), 'ankety jsou ve všech edicích');
        $this->assertSame('platby', plan_feature_for('/admin/platby'));
        $this->assertSame('rezervace', plan_feature_for('/prostory'));
        $this->assertNull(plan_feature_for('/admin/terminy/12/zapis'), 'zápis ze shromáždění je od 12/2026 ve všech edicích');
        $this->assertNull(plan_feature_for('/asistent'), 'AI asistent je od 2027 ve všech edicích (za kredity)');
        $this->assertNull(plan_feature_for('/admin/terminy/12'));
        $this->assertNull(plan_feature_for('/anketyx'));
        $this->assertNull(plan_feature_for('/aktuality'));
        $this->assertNull(plan_feature_for('/'));
    }

    public function testEditionPrice(): void
    {
        $this->assertSame(0, edition_price('free'));
        $this->assertSame(pset_int('price_standard', 0, 1000000), edition_price('standard'));
        $this->setPset('price_premium', '7000');
        $this->assertSame(7000, edition_price('premium'));
        $this->setPset('price_premium', '99999999');
        $this->assertSame(1000000, edition_price('premium'), 'cena je shora omezená');
        $this->setPset('price_premium', 'nesmysl');
        $this->assertSame((int) PLATFORM_DEFAULTS['price_premium'], edition_price('premium'));
    }

    // ---------- Web „dum“: Premium bez placení ----------

    public function testUnmanagedBillingTenantIsPremiumWithEverything(): void
    {
        $this->assertTrue(plan_managed());
        $this->assertSame('premium', plan_edition());
        foreach (array_keys(PLAN_FEATURES) as $feature) {
            $this->assertSame('on', plan_state($feature), $feature);
            $this->assertTrue(plan_has($feature), $feature);
        }
        $this->assertSame('on', plan_state('neexistujici-funkce'));
        $this->assertFalse(plan_trial_start('platby'), 'funkci, která je v edici, nejde zkoušet');
        $this->assertArrayNotHasKey('platby', plan_trials(true));
    }

    public function testPremiumLimits(): void
    {
        $this->assertSame(0, plan_limit('admins'));
        $this->assertSame(0, plan_limit('users'));
        $this->assertSame(pset_int('lim_premium_storage', 0, 10000000), plan_limit_of('premium', 'storage'));
        $this->assertSame(pset_int('lim_standard_admins', 0, 10000000), plan_limit_of('standard', 'admins'));
        $this->assertSame(plan_limit_of('premium', 'storage') + storage_extra_mb(plan_tenant()), plan_limit('storage'));
        $this->assertNull(plan_limit_error('admins', 1000), 'bez limitu žádná chyba');
        $this->assertNull(plan_limit_error('storage', 1));
        $err = plan_limit_error('storage', 10000000);
        $this->assertIsString($err);
        $this->assertStringStartsWith('Úložiště je plné', $err);
        $this->assertStringContainsString('MB', $err);
    }

    public function testPlanLimitChangesWithSetting(): void
    {
        $this->setPset('lim_premium_admins', '1');
        $this->assertSame(1, plan_limit('admins'));
        $used = plan_used('admins');
        $this->assertGreaterThanOrEqual(1, $used, 'ukázkový dům má aspoň jednoho správce');
        $err = plan_limit_error('admins');
        $this->assertIsString($err);
        $this->assertStringContainsString('Edice Premium má limit 1 správců webu', $err);
        $this->assertStringContainsString('na edici Premium', $err, 'z Premium vede doporučení zase na Premium');
    }

    public function testPlanUsed(): void
    {
        $this->assertSame((int) val('SELECT COUNT(*) FROM users WHERE active = 1'), plan_used('users'));
        $this->assertSame((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"), plan_used('admins'));
        $used = plan_used('polls');   // nejdřív: založí i tabulku náhradních shromáždění
        // Limit sčítá letošní shromáždění a hlasování mimo ně; podle dne spuštění může shromáždění ukázky spadnout do nového roku.
        $assemblies = (int) val("SELECT COUNT(*) FROM events WHERE kind = 'shromazdeni' AND substr(event_date, 1, 4) = ? AND id NOT IN (SELECT event_id FROM meeting_meta WHERE substitute_of > 0)", [date('Y')]);
        $polls = (int) val("SELECT COUNT(*) FROM polls WHERE opens_at >= ? AND (event_id IS NULL OR event_id NOT IN (SELECT id FROM events WHERE kind = 'shromazdeni'))", [date('Y-01-01')]);
        $this->assertSame($assemblies + $polls, $used);
        $this->assertSame((int) ceil(plan_storage_mb()), plan_used('storage'));
        $this->assertGreaterThanOrEqual(0, plan_used('mails'));
        $this->assertSame(0, plan_used('neznamy-limit'));
    }

    // ---------- Beta program ----------

    public function testBetaStageValues(): void
    {
        $this->clearPset('isir_enabled');
        foreach (['off', 'beta', 'on'] as $stage) {
            $this->setPset('beta_insolvence', $stage);
            $this->assertSame($stage, beta_stage('insolvence'));
            $this->assertSame($stage === 'beta', beta_is('insolvence'));
        }
        $this->assertSame('on', beta_stage('neznama-funkce'), 'neznámá funkce není v beta programu');
        $this->assertFalse(beta_is('neznama-funkce'));
    }

    public function testBetaLegacyFallback(): void
    {
        $this->clearPset('beta_insolvence');
        $this->clearPset('isir_enabled');
        $this->assertSame('off', beta_stage('insolvence'));
        $this->setPset('isir_enabled', '1');
        $this->assertSame('on', beta_stage('insolvence'), 'starý přepínač isir_enabled = 1 znamená spuštěno');
        $this->setPset('isir_enabled', '0');
        $this->assertSame('off', beta_stage('insolvence'));
        // Nová hodnota má přednost před starým přepínačem.
        $this->setPset('isir_enabled', '1');
        $this->setPset('beta_insolvence', 'off');
        $this->assertSame('off', beta_stage('insolvence'));
        // Neplatná hodnota se ignoruje a rozhoduje starý přepínač.
        $this->setPset('beta_insolvence', 'nesmysl');
        $this->assertSame('on', beta_stage('insolvence'));
    }

    public function testBetaVisibleForPremium(): void
    {
        $this->assertTrue(beta_premium());
        $this->clearPset('isir_enabled');
        $this->setPset('beta_insolvence', 'off');
        $this->assertFalse(beta_visible('insolvence'));
        $this->setPset('beta_insolvence', 'beta');
        $this->assertTrue(beta_visible('insolvence'));
        $this->setPset('beta_insolvence', 'on');
        $this->assertTrue(beta_visible('insolvence'));
    }

    // ---------- Jiné edice (samostatný proces) ----------

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardEditionFeaturesAndTrials(): void
    {
        $this->setDumEdition('standard');
        $this->assertSame('standard', plan_edition());
        $this->assertSame('on', plan_state('klice'));
        $this->assertSame('on', plan_state('odecty'));
        $this->assertSame('available', plan_state('platby'), 'Premium funkce jde ve Standardu vyzkoušet');
        $this->assertFalse(plan_has('platby'));

        $this->assertTrue(plan_trial_start('platby'));
        $trial = plan_trials()['platby'];
        $this->assertSame(date('Y-m-d'), $trial['started']);
        $this->assertSame(date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day')), $trial['ends']);
        $this->assertSame('trial', plan_state('platby'));
        $this->assertTrue(plan_has('platby'));
        $this->assertFalse(plan_trial_start('platby'), 'každou funkci jde vyzkoušet jen jednou');

        // Skončená zkouška: jen pro čtení.
        pq('INSERT INTO feature_trials (tenant, feature, started, ends) VALUES (?,?,?,?)', ['dum', 'vydaje', date('Y-m-d', strtotime('-40 day')), date('Y-m-d', strtotime('-1 day'))]);
        plan_trials(true);
        $this->assertSame('expired', plan_state('vydaje'));
        $this->assertFalse(plan_has('vydaje'));
        $this->assertFalse(plan_trial_start('vydaje'));
        $this->assertSame('on', plan_state('rezervace'), 'rezervace jsou od 2027 ve Standardu');
        $this->assertSame('on', plan_state('plan-oprav'), 'plán oprav je od 2027 ve Standardu');

        // Zkouška končící dnes ještě běží.
        $this->assertSame('on', plan_state('jazyky'), 'jazykové verze jsou od 12/2026 ve Standardu');
        trial_set('dum', 'api', date('Y-m-d'));
        plan_trials(true);
        $this->assertSame('trial', plan_state('api'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardEditionLimitsAndBeta(): void
    {
        $this->setDumEdition('standard');
        $this->assertSame(pset_int('lim_standard_admins', 0, 10000000), plan_limit('admins'));
        $err = plan_limit_error('users', 100000);
        $this->assertIsString($err);
        $this->assertStringContainsString('Edice Standard má limit', $err);
        $this->assertStringContainsString('na edici Premium', $err);
        $this->assertSame(plan_used('users') <= plan_limit('users'), plan_limit_error('users', 0) === null);

        // Beta funkce vidí jen Premium; spuštěnou vidí všichni.
        $this->assertFalse(beta_premium());
        pq('DELETE FROM platform_settings WHERE key = ?', ['isir_enabled']);
        pset_save('beta_insolvence', 'beta');
        $this->assertFalse(beta_visible('insolvence'));
        $this->assertTrue(beta_is('insolvence'));
        pset_save('beta_insolvence', 'on');
        $this->assertTrue(beta_visible('insolvence'));
        pset_save('beta_insolvence', 'off');
        $this->assertFalse(beta_visible('insolvence'));
    }

    /** Od 12/2026: základ odečtů (import, spotřeba, měsíční upozornění, doklad) je i ve Zdarma; Standard přidává automatický příjem, hlídání a samoodečty. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMeterReadingsBasicsAreFree(): void
    {
        $this->setDumEdition('free');
        foreach (['/odecty', '/admin/odecty', '/admin/odecty/dalkove', '/admin/odecty/meridla', '/admin/odecty/protokol/2026-11', '/admin/odecty/pripravenost', '/admin/odecty/export'] as $path) {
            $this->assertNull(plan_feature_for($path), $path . ' patří do všech edic');
        }
        $this->assertSame('odecty', plan_feature_for('/admin/odecty/upozorneni'), 'hlídání neobvyklé spotřeby je ve Standardu');
        $this->assertFalse(plan_has('odecty'), 've Zdarma není automatický příjem ani samoodečty');
        $this->assertSame('available', plan_state('odecty'), 'rozšíření jde vyzkoušet');

        $root = dirname(__DIR__, 2);
        $extra = (string) file_get_contents($root . '/app/routes_extra.php');
        $this->assertStringContainsString("\$self = !function_exists('plan_has') || plan_has('odecty')", $extra, 'samoodečty obyvatel hlídá edice');
        $this->assertStringContainsString("'manualKinds' => !\$self ? []", $extra);
        $meters = (string) file_get_contents($root . '/app/routes_meters.php');
        $this->assertStringContainsString("\$do === 'token' && !plan_has('odecty')", $meters, 'automatický příjem nejde ve Zdarma zapnout');
        $layout = (string) file_get_contents($root . '/app/views/layout.php');
        $this->assertStringNotContainsString("'odecty' => '/odecty'", $layout, 'Odečty se obyvatelům ve Zdarma neschovávají z menu');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEdition(): void
    {
        $this->setDumEdition('free');
        $this->assertSame('free', plan_edition());
        $this->assertSame('available', plan_state('klice'));
        $this->assertSame('available', plan_state('platby'));
        $this->assertFalse(plan_has('klice'));
        $this->assertTrue(plan_has('ankety'), 'ankety jsou i v edici Zdarma');
        $this->assertSame(pset_int('lim_free_users', 0, 10000000), plan_limit('users'));
        $err = plan_limit_error('users', 100000);
        $this->assertIsString($err);
        $this->assertStringContainsString('Edice Zdarma má limit', $err);
        $this->assertStringContainsString('na edici Standard', $err, 'ze Zdarma vede doporučení na Standard');
        $this->assertFalse(beta_premium());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardPaidBeforeMoveKeepsMovedFeatures(): void
    {
        $this->setDumEdition('standard');
        $until = date('Y-m-d', strtotime('+100 day'));
        pq("INSERT INTO payments (tenant, vs, amount, months, status, created_at, paid_at, period_from, period_to, kind, item) VALUES ('dum', '1', 2990, 12, 'paid', ?, ?, ?, ?, 'service', 'standard')",
            ['2026-01-10 10:00:00', '2026-01-10 10:00:00', '2026-01-10', $until]);
        $this->assertTrue(plan_kept('platby'));
        $this->assertSame('on', plan_state('platby'), 'Standard zaplacený před přesunem má funkci do konce období');
        $this->assertSame('on', plan_state('rezervace'));
        $this->assertFalse(plan_kept('vydaje'), 'nepřesunutá funkce se neponechává');
        $this->assertSame('available', plan_state('vydaje'));
    }

    /** AI v ceně snížená ceníkem 2027: kdo zaplatil před změnou, má staré použití do konce zaplaceného období. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAiLimitKeptForPeriodPaidBeforeChange(): void
    {
        $this->setDumEdition('standard');
        $this->assertSame(0, plan_ai_kept());
        $this->assertSame(0, ai_settings()['limit'], 'od 12/2026 není AI v ceně edice');
        $until = date('Y-m-d', strtotime('+100 day'));
        pq("INSERT INTO payments (tenant, vs, amount, months, status, created_at, paid_at, period_from, period_to, kind, item) VALUES ('dum', '2', 1990, 12, 'paid', ?, ?, ?, ?, 'service', 'standard')",
            ['2026-06-10 10:00:00', '2026-06-10 10:00:00', '2026-06-10', $until]);
        $this->assertSame(30, plan_ai_kept());
        $this->assertSame(30, ai_settings()['limit'], 'zaplaceno před změnou: 30 použití do konce období');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardPaidAfterMoveDoesNotKeep(): void
    {
        $this->setDumEdition('standard');
        $until = date('Y-m-d', strtotime('+100 day'));
        pq("INSERT INTO payments (tenant, vs, amount, months, status, created_at, paid_at, period_from, period_to, kind, item) VALUES ('dum', '1', 2990, 12, 'paid', ?, ?, ?, ?, 'service', 'standard')",
            ['2026-11-23 10:00:00', '2026-11-23 10:00:00', '2026-11-23', $until]);
        $this->assertFalse(plan_kept('platby'));
        $this->assertSame('available', plan_state('platby'));
    }
}
