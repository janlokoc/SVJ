<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Veřejný ceník (12/2026): sloupec Zdarma slibuje jen služby z kreditu, které opravdu běží, a funkce ze „Zvažujeme“
 * se neopakují v tabulce služeb (dřív kontrola katastru slíbená i „zvažujeme“, přihlášení přes Google dvakrát).
 */
final class CenikSlibyTest extends TestCase
{
    private array $saved = [];

    private function pset(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->saved)) {
            $r = pq('SELECT value FROM platform_settings WHERE key = ?', [$key])->fetch();
            $this->saved[$key] = $r ? (string) $r['value'] : null;
        }
        pset_save($key, $value);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $k => $v) {
            $v === null ? pq('DELETE FROM platform_settings WHERE key = ?', [$k]) : pset_save($k, $v);
        }
        pset('__reset');
        parent::tearDown();
    }

    public function testFreeEditionPromisesOnlyLaunchedCreditServices(): void
    {
        $this->pset('beta_katastr', 'off');
        $this->pset('beta_sms', 'on');
        $this->assertNotContains('kontrola katastru', credit_services_live());
        $this->assertNotContains('katastr', credit_services_live(true));
        $this->assertContains('SMS', credit_services_live());
        $this->assertArrayHasKey('katastr', planned_features(true), 'nespuštěný katastr je v oddílu Zvažujeme');
        $this->pset('beta_katastr', 'beta');
        $this->assertNotContains('kontrola katastru', credit_services_live(), 'beta (jen vybrané domy) se veřejně neslibuje');
        $this->pset('beta_katastr', 'on');
        $this->assertContains('kontrola katastru', credit_services_live());
        $this->pset('beta_sms', 'off');
        $this->assertNotContains('SMS', credit_services_live());
        $ed = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_editions.php');
        $this->assertStringContainsString("implode(', ', credit_services_live())", $ed);
        $this->assertStringNotContainsString('SMS, kontrola katastru', $ed);
        $this->assertStringNotContainsString('kontroly katastru', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/pricing.php'));
    }

    public function testNotLaunchedFeatureIsOnlyUnderConsidered(): void
    {
        $this->pset('beta_sso', 'off');
        $this->assertArrayHasKey('prihlaseni', planned_features(true));
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/credit/pricing_rows.php';
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('Přihlášení přes Google', $html, 'je jen v oddílu Zvažujeme, ne podruhé v tabulce');
        $this->pset('beta_sso', 'on');
        $this->assertArrayNotHasKey('prihlaseni', planned_features(true));
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/credit/pricing_rows.php';
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('~Přihlášení přes Google, Microsoft a Facebook</strong></td>~', $html, 'spuštěné jen v tabulce, bez štítku');
    }
}
