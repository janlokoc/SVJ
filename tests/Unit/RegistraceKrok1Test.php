<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #57: krok 1 registrace (Najděte své SVJ) – jen součty za den, bez hledaného textu a IČO:
 * otevření, hledání, bez výsledku, chyba ARES, výběr nalezeného SVJ, „není v rejstříku“, „Teď ne“, „Pošlete mu odkaz“.
 */
final class RegistraceKrok1Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        signup_stats_schema();
        pq('DELETE FROM signup_stats');
    }

    private function counts(): array
    {
        return array_column(signup_stats_summary(30)['step1'], 'n', 'key');
    }

    public function testAresOutcomesAreClassifiedWithoutStoringQuery(): void
    {
        signup_step1_ares(['ok' => true, 'results' => [['name' => 'SVJ Zahradní 12', 'ico' => '12345678']], 'total' => 1]);
        signup_step1_ares(['ok' => false, 'reason' => 'nenalezeno', 'error' => 'V ARES jsme nenašli žádné SVJ s „Tajná 5“ v názvu.']);
        signup_step1_ares(['ok' => false, 'reason' => 'neodpovida', 'error' => 'ARES teď neodpovídá.']);
        signup_step1_ares(['ok' => false, 'reason' => 'limit', 'error' => 'Hledali jste v ARES už mnohokrát.']);
        signup_step1_ares(['ok' => false, 'reason' => 'kratky', 'error' => 'Napište IČO, nebo aspoň tři písmena.']);
        $c = $this->counts();
        $this->assertSame(5, $c['hledani']);
        $this->assertSame(1, $c['nic']);
        $this->assertSame(2, $c['chyba'], 'nedostupný ARES i vyčerpaný limit');
        $kinds = implode(' ', array_column(pq('SELECT kind FROM signup_stats')->fetchAll(), 'kind'));
        $this->assertStringNotContainsString('Tajná', $kinds, 'hledaný text se neukládá');
        $this->assertDoesNotMatchRegularExpression('/\d{8}/', $kinds, 'IČO se neukládá');
    }

    public function testPreviewInStepOneIsCounted(): void
    {
        $ua = 'Mozilla/5.0 (Windows NT 10.0) Firefox/133.0';
        signup_step1_preview(['ok' => true, 'name' => 'SVJ Zahradní 12'], false, $ua);
        signup_step1_preview(['ok' => true, 'name' => 'SVJ Zahradní 12'], true, $ua);
        signup_step1_preview(['ok' => false], true, $ua);
        signup_step1_preview(['ok' => true, 'exists' => true], false, $ua);
        signup_step1_preview(['ok' => true], true, 'Googlebot/2.1');
        $c = $this->counts();
        $this->assertSame(2, $c['nahled'], 'dům, který už web má, náhled nemá');
        $this->assertSame(2, $c['hledani'], 'přímo zadané IČO je také hledání');
        $this->assertSame(1, $c['nic']);
    }

    public function testBeaconAcceptsOnlyKnownEventsFromPeople(): void
    {
        $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)';
        $this->assertTrue(signup_step1_beacon('rucne', $ua));
        $this->assertTrue(signup_step1_beacon('ted-ne', $ua));
        $this->assertFalse(signup_step1_beacon('cokoli', $ua), 'neznámá událost');
        $this->assertFalse(signup_step1_beacon('otevreni', $ua), 'otevření počítá jen server');
        $this->assertFalse(signup_step1_beacon('rucne', 'Googlebot/2.1'), 'roboti se nepočítají');
        $this->assertFalse(signup_step1_beacon('rucne', ''));
        $c = $this->counts();
        $this->assertSame(1, $c['rucne']);
        $this->assertSame(1, $c['ted-ne']);
    }

    public function testSummaryListsAllPointsInOrder(): void
    {
        signup_stat('k1:otevreni');
        signup_stat('k1:otevreni');
        signup_stat('k1:vyber');
        $s = signup_stats_summary(30)['step1'];
        $this->assertSame(['otevreni', 'hledani', 'nic', 'chyba', 'nahled', 'vyber', 'rucne', 'ted-ne', 'pro-vybor'], array_column($s, 'key'), 'všechny body i s nulami');
        $this->assertSame(2, $s[0]['n']);
        $this->assertSame(0, $s[1]['n']);
        $this->assertNotSame('', $s[0]['label']);
    }

    public function testWiredIntoSignupStatisticsAndConsole(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString("signup_stat('k1:otevreni')", (string) file_get_contents($root . '/app/ext/navstevnost_lib.php'));
        $this->assertStringContainsString("? 'k1:vyber' : 'nahled:registrace'", $site);
        $this->assertStringContainsString('signup_step1_preview(', $site);
        $this->assertStringContainsString("signup_stat('k1:pro-vybor')", $site);
        $this->assertStringContainsString('signup_step1_ares(', $site);
        $this->assertStringContainsString("'/registrace/krok1'", $site);
        $view = (string) file_get_contents($root . '/app/views/platform/signup.php');
        $this->assertStringContainsString("url('/registrace/ares') ?>?z=k1", $view);
        $this->assertStringContainsString('data-k1="rucne"', $view);
        $this->assertStringContainsString('data-k1="ted-ne"', $view);
        $this->assertStringContainsString('[data-k1]', (string) file_get_contents($root . '/assets/app.js'));
        $this->assertStringContainsString("'step1'", (string) file_get_contents($root . '/app/views/ext/navstevnost/console.php'));
        // ARES vrací důvod neúspěchu, aby se nemusel poznávat z textu hlášky.
        $this->assertSame('kratky', ares_search('ab')['reason'] ?? '');
        $this->assertSame('neplatne', ares_by_ico('12345678')['reason'] ?? '', 'IČO s chybným kontrolním součtem');
    }
}
