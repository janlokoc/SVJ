<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Napojení na programy: přehled na veřejných stránkách a sběr požadavků (INTEGRATIONS, integration_request_add). */
final class IntegrationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['REMOTE_ADDR'] = '192.0.2.' . random_int(1, 250);
    }

    protected function tearDown(): void
    {
        pq("DELETE FROM integration_requests WHERE ip LIKE '192.0.2.%'");
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        parent::tearDown();
    }

    public function testStatusList(): void
    {
        $this->assertSame('done', INTEGRATIONS['pohoda'][1]);
        $this->assertSame('consider', INTEGRATIONS['domus'][1]);
        $this->assertSame('consider', INTEGRATIONS['integri'][1]);
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_integrations.php');
        $this->assertStringContainsString("'zvažujeme'", $view);
        // U zvažovaných napojení je výzva ozvat se, kdyby právě ono rozhodlo o založení webu, s odkazem na formulář.
        $this->assertStringContainsString('rozhodlo o tom, že si web založíte', INTEGRATIONS['domus'][2]);
        $this->assertStringContainsString('href="#napojeni-pozadavek"', $view);
        $this->assertStringContainsString('id="napojeni-pozadavek"', $view);
        foreach (['for_managers', 'features'] as $f) {
            $this->assertStringContainsString("_integrations.php", (string) file_get_contents(dirname(__DIR__, 2) . "/app/views/platform/$f.php"), $f);
        }
        $this->assertContains('napojeni', PLATFORM_PATHS, 'adresu nejde zabrat jako název webu');
    }

    public function testRequestValidationAndLimit(): void
    {
        $this->assertSame('Vyberte program.', integration_request_add('nic', '', '', ''));
        $this->assertStringContainsString('o jaký program', (string) integration_request_add('other', ' ', '', ''));
        $this->assertStringContainsString('E-mail', (string) integration_request_add('domus', '', '', 'spatne'));
        $this->assertNull(integration_request_add('domus', '', 'Předpisy a saldo', 'spravce@example.cz'));
        $this->assertNull(integration_request_add('other', 'Programko', '', ''));
        $row = pq('SELECT * FROM integration_requests WHERE ip = ? ORDER BY id DESC LIMIT 1', [$_SERVER['REMOTE_ADDR']])->fetch();
        $this->assertSame(['other', 'Programko'], [$row['program'], $row['other']]);
        for ($i = 0; $i < 3; $i++) {
            $this->assertNull(integration_request_add('ides', '', '', ''));
        }
        $this->assertStringContainsString('několik požadavků', (string) integration_request_add('ides', '', '', ''), 'nejvýš 5 za den z adresy');
    }

    /** Funkce, které nejsou hotové, web neslibuje (12/2026): „zvažujeme“ místo „již brzy“ a výzva ozvat se, kdyby právě ona rozhodla o založení webu. */
    public function testUnfinishedFeaturesAreConsideredNotPromised(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['/app/views/platform/pricing.php', '/app/views/admin/billing.php', '/app/views/platform/_feature.php', '/app/views/ext/credit/pricing_rows.php'] as $f) {
            $src = (string) file_get_contents($root . $f);
            $this->assertStringNotContainsString('již brzy', $src, $f);
            $this->assertStringNotContainsString('Na těchto funkcích pracujeme', $src, $f);
            $this->assertStringContainsString('zvažujeme', $src, $f);
        }
        // Zvažované funkce jsou v administraci jen na stránce Předplatné, ne na Přehledu (12/2026).
        $this->assertStringNotContainsString('planned_features()', (string) file_get_contents($root . '/app/views/admin/dashboard.php'));
        $this->assertStringContainsString('planned_features()', (string) file_get_contents($root . '/app/views/admin/billing.php'));
        $this->assertStringContainsString('rozhodla o tom, že si web založíte', (string) file_get_contents($root . '/app/views/platform/pricing.php'));
        $this->assertStringContainsString('Rozhodla by právě tato funkce o tom, že si web založíte?', (string) file_get_contents($root . '/app/views/platform/_feature.php'));
    }
}
