<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Potvrzení před nevratnými kroky říkají, co se stane: smazání jednotky vyjmenuje, co s ní zmizí (units_attached,
 * unit_delete_confirm), zápis provedení revize se ptá a ukazuje jednotku u „Opakovat po“, objednávka edice má shrnutí
 * s cenou bez DPH (billing_order_confirm).
 */
final class ConfirmSummariesTest extends TestCase
{
    private int $unitId = 0;
    private int $mid = 0;
    private ?string $vatSaved = null;
    private bool $vatTouched = false;

    protected function tearDown(): void
    {
        if ($this->unitId) {
            q('DELETE FROM units WHERE id = ?', [$this->unitId]);
        }
        if ($this->mid) {
            q('DELETE FROM maintenance WHERE id = ?', [$this->mid]);
        }
        if ($this->vatTouched) {
            if ($this->vatSaved === null) {
                pq("DELETE FROM platform_settings WHERE key = 'vat_payer'");
                pset('__reset');
            } else {
                pset_save('vat_payer', $this->vatSaved);
            }
        }
        parent::tearDown();
    }

    private function vatPayer(string $value): void
    {
        if (!$this->vatTouched) {
            $v = pq("SELECT value FROM platform_settings WHERE key = 'vat_payer'")->fetchColumn();
            $this->vatSaved = $v === false ? null : (string) $v;
            $this->vatTouched = true;
        }
        pset_save('vat_payer', $value);
    }

    private function unit(string $share = '1/20'): array
    {
        q('INSERT INTO units (entrance, number, share) VALUES (?,?,?)', ['A', 'T' . bin2hex(random_bytes(3)), $share]);
        $this->unitId = (int) db()->lastInsertId();
        return one('SELECT * FROM units WHERE id = ?', [$this->unitId]);
    }

    /** Společenství z testů jako web bez zaplacené edice, slev a kreditu. */
    private function plainTenant(): array
    {
        return ['paid_until' => '', 'credit' => 0, 'welcome_used' => 1, 'plan' => 'free', 'trial_ends' => '', 'trial_plan' => ''] + tenant_row(TENANT);
    }

    public function testPlural(): void
    {
        $this->assertSame('1 měsíc', cz_plural(1, 'měsíc', 'měsíce', 'měsíců'));
        $this->assertSame('2 měsíce', cz_plural(2, 'měsíc', 'měsíce', 'měsíců'));
        $this->assertSame('4 měsíce', cz_plural(4, 'měsíc', 'měsíce', 'měsíců'));
        $this->assertSame('5 měsíců', cz_plural(5, 'měsíc', 'měsíce', 'měsíců'));
        $this->assertSame('12 měsíců', cz_plural(12, 'měsíc', 'měsíce', 'měsíců'));
    }

    // ---------- Smazání jednotky ----------

    public function testUnitWithNothingAttachedKeepsShortQuestion(): void
    {
        $un = $this->unit('');
        $this->assertArrayNotHasKey($this->unitId, units_attached());
        $this->assertSame('Opravdu smazat jednotku ' . unit_name($un) . '?', unit_delete_confirm($un, [], true));
    }

    public function testDeleteConfirmListsWhatDisappears(): void
    {
        $un = $this->unit('1/20');
        $user = one('SELECT id FROM users ORDER BY id LIMIT 1');
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance) VALUES (?,?,?)', [$this->unitId, 1500, -3200]);
        foreach (['2026-09-30', '2026-10-31', '2026-11-30'] as $i => $d) {
            q("INSERT INTO readings (unit_id, kind, amount, read_date) VALUES (?, 'sv', ?, ?)", [$this->unitId, 10 + $i, $d]);
        }
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$user['id'], $this->unitId]);

        $a = units_attached()[$this->unitId];
        $this->assertSame(['prescribed' => 1500.0, 'balance' => -3200.0, 'readings' => 3, 'users' => 1], $a);

        $msg = unit_delete_confirm($un, $a, true);
        $this->assertStringStartsWith('Smazat jednotku ' . unit_name($un) . '? Smaže se s ní i předpis plateb (1 500 Kč), evidovaný nedoplatek 3 200 Kč, 3 odečty a podíl 5 % – součet podílů domu pak nebude 100 %.', $msg);
        $this->assertStringContainsString('odpojí 1 účet na webu (účty samotné zůstanou)', $msg);
        $this->assertStringNotContainsString('nebude 100', unit_delete_confirm($un, $a, false), 'bez úplného součtu podílů se o 100 % nemluví');

        // Seznam jednotek dá shrnutí do potvrzení u tlačítka Smazat.
        $units = [$un];
        $people = [];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/admin/units.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-confirm="' . e(unit_delete_confirm($un, $a, shares_full())) . '"', $html);

        // Tvrzení odpovídá tomu, co smazání opravdu udělá: předpis, odečty i vazba na účet zmizí, účet zůstane.
        q('DELETE FROM units WHERE id = ?', [$this->unitId]);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM unit_accounts WHERE unit_id = ?', [$this->unitId]));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM readings WHERE unit_id = ?', [$this->unitId]));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM user_units WHERE unit_id = ?', [$this->unitId]));
        $this->assertNotNull(one('SELECT id FROM users WHERE id = ?', [$user['id']]));
    }

    public function testDeleteConfirmOtherCases(): void
    {
        $un = $this->unit('');
        $this->assertStringContainsString('evidovaný přeplatek 250 Kč', unit_delete_confirm($un, ['balance' => 250.0]));
        $this->assertStringContainsString('Smaže se s ní i 2 hlasy v hlasováních a 5 přihlášek na shromáždění.', unit_delete_confirm($un, ['votes' => 2, 'rsvp' => 5]));
        $this->assertStringContainsString('2 záznamy o klíčích zůstanou bez jednotky.', unit_delete_confirm($un, ['keys' => 2]));
        $this->assertStringNotContainsString('Smaže se s ní', unit_delete_confirm($un, ['keys' => 2]));
        $doc = unit_delete_confirm($un, ['documents' => 2, 'readings' => 4]);
        $this->assertStringContainsString('má 2 přiřazené dokumenty', $doc);
        $this->assertStringContainsString('smazat ji nepůjde', $doc, 'jednotku s dokumenty smazání odmítne');
    }

    public function testSharesFullFollowsSumOfShares(): void
    {
        $sum = array_sum(array_map(fn($s) => share_value((string) $s), array_column(all('SELECT share FROM units'), 'share')));
        $this->assertSame(abs($sum - 1) < 0.0005, shares_full());
        // Další jednotka s podílem součet změní: z neúplného na 100 %, nebo ze 100 % pryč.
        if ($sum < 0.999) {
            $this->unit(number_format((1 - $sum) * 100, 6, ',', '') . ' %');
            $this->assertTrue(shares_full());
        } else {
            $this->unit('1/2');
            $this->assertFalse(shares_full());
        }
    }

    // ---------- Revize ----------

    public function testRevisionListShowsUnitAndAsksBeforeMarkingDone(): void
    {
        $this->loginAs('admin');
        q("INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date) VALUES ('Revize pokusná', '', '2026-10-01', 12, '2027-10-01')");
        $this->mid = (int) db()->lastInsertId();
        $slug = 'revize';
        $def = crud_defs()['revize'];
        $rows = [one('SELECT * FROM maintenance WHERE id = ?', [$this->mid])];
        $rows[] = ['id' => 999001, 'interval_months' => 3, 'title' => 'Čtvrtletní'] + $rows[0];
        $rows[] = ['id' => 999002, 'interval_months' => 0, 'title' => 'Jednorázová'] + $rows[0];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/admin/crud_list.php';
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('~<td data-label="Opakovat po">12 měsíců\s*</td>~u', $html);
        $this->assertMatchesRegularExpression('~<td data-label="Opakovat po">3 měsíce\s*</td>~u', $html);
        $this->assertMatchesRegularExpression('~<td data-label="Opakovat po">\s*</td>~u', $html, 'bez opakování zůstane buňka prázdná');
        $this->assertStringContainsString('class="done-form" data-confirm-done="12"', $html);
        $this->assertStringContainsString('<div class="table-wrap"><table class="table">', $html, 'široká tabulka se dá posunout');
        $this->assertStringContainsString('class="t-actions t-stack"', $html);

        $root = dirname(__DIR__, 2);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("'Zapsat provedení' + what + ' ke dni '", $js);
        $this->assertStringContainsString("' Příští termín se posune na '", $js);
        $this->assertStringContainsString('data-confirm-done', $js);
        $this->assertStringContainsString('.t-stack > * { display: block;', (string) file_get_contents($root . '/assets/style.css'));
    }

    // ---------- Objednávka edice ----------

    public function testOrderConfirmSummarisesEditionPeriodAndPrice(): void
    {
        $t = $this->plainTenant();
        $q = billing_order_quote($t, 'standard');
        $this->assertSame(edition_price('standard', $t) + (int) array_sum(array_column($q['addons'], 'price')), $q['amount']);
        $this->assertSame(0, $q['credit'] + $q['welcome'] + $q['discount']);

        $this->vatPayer('0');
        $msg = billing_order_confirm($t, 'standard');
        $this->assertStringStartsWith('Objednat edici Standard na 1 rok? Cena ' . money_czk($q['amount']) . ' (konečná cena, nejsme plátci DPH)', $msg);
        $this->assertStringNotContainsString('připočte DPH', $msg, 'neplátce DPH nic nepřipočítává');
        $this->assertStringContainsString('edice se zapne po připsání platby', $msg);

        $this->vatPayer('1');
        $msg = billing_order_confirm($t, 'standard');
        $this->assertStringContainsString('Cena ' . money_czk($q['amount']) . ' bez DPH', $msg);
        $this->assertStringContainsString('Na faktuře se k ceně připočte DPH ' . vat_rate_now() . "\u{a0}%.", $msg);
        $this->assertStringStartsWith('Prodloužit edici Standard na 1 rok?', billing_order_confirm($t, 'standard', true));

        // Sleva z kreditu se ve shrnutí odečte stejně jako v objednávce.
        $withCredit = billing_order_quote(['credit' => 100] + $t, 'standard');
        $this->assertSame($q['amount'] - 100, $withCredit['amount']);
        $this->assertStringContainsString('slevu z kreditu ' . money_czk(100), billing_order_confirm(['credit' => 100] + $t, 'standard'));
    }

    public function testOrderConfirmMentionsUnitsWhenPriceDependsOnThem(): void
    {
        $t = $this->plainTenant();
        $units = tenant_unit_count($t);
        $sur = edition_surcharge('premium', $units);
        $msg = billing_order_confirm($t, 'premium');
        if ($sur > 0) {
            $this->assertStringContainsString('dům má ' . $units . ' jednotek, v ceně je přirážka ' . money_czk($sur), $msg);
        } else {
            $this->assertStringNotContainsString('přirážka', $msg);
        }
    }

    public function testViewsCarryOrderConfirmAndTrialExplanation(): void
    {
        $root = dirname(__DIR__, 2);
        $ed = (string) file_get_contents($root . '/app/views/platform/_editions.php');
        $this->assertStringContainsString('data-confirm="<?= e(billing_order_confirm($t, $ek', $ed);
        $bill = (string) file_get_contents($root . '/app/views/admin/billing.php');
        $this->assertStringContainsString('zapne na zkoušku jen tu jednu funkci', $bill);
        $this->assertStringContainsString('zapne na zkoušku celou edici', $bill);
    }
}
