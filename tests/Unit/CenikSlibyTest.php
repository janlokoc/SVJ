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

    /** Funkce v ceně edice je na kartě edice, jen když běží; jinak jen v oddílu „Zvažujeme“. */
    public function testIncludedFeatureIsOnEditionCardOnlyWhenLaunched(): void
    {
        foreach (['sso' => ['prihlaseni', 'i účtem Google'], 'insolvence' => ['insolvence', 'Hlídání insolvencí vlastníků']] as $key => [$planned, $text]) {
            $this->pset('beta_' . $key, 'off');
            $this->assertArrayHasKey($planned, planned_features(true));
            $this->assertStringNotContainsString($text, $this->editions(), $key);
            $this->pset('beta_' . $key, 'on');
            $this->assertArrayNotHasKey($planned, planned_features(true));
            $this->assertSame(1, substr_count($this->editions(), $text), $key);
        }
        $this->assertStringContainsString('prezenčně, online i hybridně', $this->editions());
    }

    private function editions(): string
    {
        $edView = 'landing';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_editions.php';
        return (string) ob_get_clean();
    }
}
