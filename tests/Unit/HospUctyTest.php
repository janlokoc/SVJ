<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Hospodaření pro vlastníky (návrh 37): porovnání zveřejněných let a pohyby na účtech domu bez údajů o plátcích.
 */
final class HospUctyTest extends TestCase
{
    private const TABLES = ['bank_tx', 'bank_accounts', 'vyd_invoices', 'hosp_years', 'hosp_budget'];

    protected function setUp(): void
    {
        parent::setUp();
        bank_ready();
        fio_ready();
        vyd_ready();
        hosp_ready();
        foreach (self::TABLES as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM settings WHERE `key` = 'hosp_bank_public'");
        setting('__reset');
    }
    protected function tearDown(): void
    {
        foreach (self::TABLES as $t) {
            q("DELETE FROM $t");
        }
        q("DELETE FROM settings WHERE `key` = 'hosp_bank_public'");
        setting('__reset');
        parent::tearDown();
    }

    private function account(string $name = 'Provozní účet'): int
    {
        q('INSERT INTO bank_accounts (name, kind, balance, balance_at, active, created_at) VALUES (?,?,?,?,1,?)', [$name, 'provozni', 50000, '2026-12-05', '2025-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function tx(int $acc, string $date, float $amount, int $unit = 0, int $invoice = 0): void
    {
        static $n = 0;
        q('INSERT INTO bank_tx (tx_id, tx_date, amount, vs, counter_account, counter_name, message, unit_id, account_id, invoice_id, source, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            ['hu-' . (++$n) . '-' . bin2hex(random_bytes(3)), $date, $amount, '4812', '123456789/0800', 'Tajný Plátce', 'tajná zpráva pro příjemce', $unit, $acc, $invoice, 'test', '2025-01-01 00:00:00']);
    }
    private function invoice(string $cat, float $amount, string $issued, string $supplier = 'Teplárna Smyšlená a.s.'): int
    {
        q('INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, paid_on, approval, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$supplier, 'F-' . random_int(1000, 9999), $issued, $issued, $amount, $cat, 'paid', $issued, '', '2025-01-01 00:00:00']);
        return (int) db()->lastInsertId();
    }
    private function publish(int $y): void
    {
        hosp_year_put($y, ['status' => 'closed', 'snapshot' => hosp_report($y, ($y + 1) . '-02-01')]);
        $this->assertNull(hosp_publish($y, true));
    }

    public function testCompareNeedsTwoPublishedYears(): void
    {
        $this->invoice('energie', 4000, '2025-03-01');
        $this->publish(2025);
        $this->assertNull(hosp_compare(2025, hosp_published_years()));
    }

    public function testCompareShowsCategoriesAndChange(): void
    {
        $this->invoice('energie', 4000, '2024-03-01');
        $this->invoice('uklid', 1000, '2024-04-01');
        $this->invoice('energie', 5000, '2025-03-01');
        $this->invoice('opravy', 2500, '2025-05-01');
        $this->publish(2024);
        $this->publish(2025);
        $c = hosp_compare(2025, hosp_published_years());
        $this->assertNotNull($c);
        $this->assertSame([2024, 2025], $c['years']);
        $by = array_column($c['rows'], null, 'label');
        $this->assertEqualsWithDelta(4000.0, $by['Energie']['vals'][2024], 0.001);
        $this->assertEqualsWithDelta(5000.0, $by['Energie']['vals'][2025], 0.001);
        $this->assertSame(25, $by['Energie']['pct']);
        $this->assertSame(-100, $by['Úklid']['pct']);
        $this->assertNull($by['Opravy']['pct'], 'loni nula: procento nedává smysl');
        $this->assertArrayNotHasKey('Pojištění', $by, 'kategorie bez výdajů se nevypisuje');
        $this->assertEqualsWithDelta(7500.0, $c['expense']['vals'][2025], 0.001);
        $this->assertSame(50, $c['expense']['pct']);
        // Starší rok porovnává jen s lety před sebou; nezveřejněný rok se nebere.
        $this->assertNull(hosp_compare(2024, hosp_published_years()));
        $this->assertNull(hosp_compare(2026, hosp_published_years()));
    }

    public function testCompareTakesAtMostThreeYears(): void
    {
        foreach ([2022, 2023, 2024, 2025] as $y) {
            $this->invoice('energie', 1000 + $y, "$y-03-01");
            $this->publish($y);
        }
        $this->assertSame([2023, 2024, 2025], hosp_compare(2025, hosp_published_years())['years']);
    }

    public function testBankIsHiddenUntilCommitteeTurnsItOn(): void
    {
        $acc = $this->account();
        $this->tx($acc, '2026-03-05', 3200, 1);
        $this->assertFalse(hosp_bank_public(), 'výchozí stav je vypnuto');
        q("INSERT INTO settings (`key`, value) VALUES ('hosp_bank_public', '1')");
        setting('__reset');
        $this->assertTrue(hosp_bank_public());
    }

    public function testStatementShowsNoPayerData(): void
    {
        $acc = $this->account();
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $inv = $this->invoice('energie', 4000, '2026-03-01');
        $this->tx($acc, '2026-03-05', 3200, $unit);
        $this->tx($acc, '2026-03-06', 150.5);
        $this->tx($acc, '2026-03-10', -4000, 0, $inv);
        $this->tx($acc, '2026-03-12', -700);
        $this->tx($acc, '2026-04-01', 999, $unit);
        $this->assertSame(['2026-04', '2026-03'], hosp_bank_months());
        $s = hosp_bank_statement('2026-03');
        $this->assertCount(1, $s);
        $a = $s[0];
        $this->assertCount(4, $a['rows']);
        $this->assertEqualsWithDelta(3350.5, $a['in'], 0.001);
        $this->assertEqualsWithDelta(4700.0, $a['out'], 0.001);
        $labels = array_column($a['rows'], 'label');
        $this->assertSame(['Výdaj bez přiřazené faktury', 'Teplárna Smyšlená a.s.', 'Ostatní příjem', 'Platba vlastníka'], $labels);
        $this->assertSame('Energie', $a['rows'][1]['detail']);
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);
        foreach (['Tajný Plátce', 'tajná zpráva', '123456789', '4812', 'unit_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "do výstupu pro vlastníky nesmí $secret");
        }
        $this->assertSame([], hosp_bank_statement("2026-03' OR 1=1 --"));
        $this->assertSame([], hosp_bank_statement('2026-13'));
    }

    public function testRoutesAndViewsAreGuarded(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/ext/routes_hospodareni.php');
        $block = substr($routes, (int) strpos($routes, "'/hospodareni/ucty'"));
        $this->assertStringContainsString('require_login()', $block);
        $this->assertStringContainsString('hosp_bank_public()', $block);
        $this->assertStringContainsString('not_found()', $block);
        $this->assertStringContainsString("case 'bank_public'", $routes);
        $view = (string) file_get_contents($root . '/app/views/ext/hospodareni/ucty.php');
        foreach (['counter_name', 'counter_account', 'message', "['vs']"] as $col) {
            $this->assertStringNotContainsString($col, $view);
        }
        $this->assertStringContainsString('_compare.php', (string) file_get_contents($root . '/app/views/ext/hospodareni/public.php'));
    }
}
