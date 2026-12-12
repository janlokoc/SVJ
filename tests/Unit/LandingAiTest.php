<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úvodní stránka služby: AI jako hlavní výhoda – hned pod úvodem, zvlášť pro výbor a pro obyvatele, s limity a kredity. */
final class LandingAiTest extends TestCase
{
    public function testAiIsShortOnLandingAndFullOnItsPage(): void
    {
        $root = dirname(__DIR__, 2);
        $s = (string) file_get_contents($root . '/app/views/platform/landing.php');
        // Úvod je od 12/2026 kratší: AI má tři body a odkaz, podrobnosti jsou na stránce /umela-inteligence.
        $this->assertLessThan(strpos($s, 'lpx-section lpx-meeting'), strpos($s, 'id="ai"'), 'AI před samostatnou sekcí shromáždění');
        $this->assertLessThan(strpos($s, 'id="odecty"'), strpos($s, 'lpx-hero-steps'), 'kroky shromáždění jsou v úvodu pod videem');
        foreach (['Autopilot: co je potřeba', 'Jednou měsíčně', 'nepoužívá se k trénování', '1 kredit = 1 Kč', 'AI je ve všech edicích', "url('/umela-inteligence')"] as $t) {
            $this->assertStringContainsString($t, $s);
        }
        $ai = (string) file_get_contents($root . '/app/views/ext/pricing/ai.php');
        foreach (['Pro výbor', 'Pro obyvatele', 'Aktuality v jejich jazyce', 'Havárie poznáme hned', 'Jednou měsíčně AI napíše'] as $t) {
            $this->assertStringContainsString($t, $ai);
        }
        $this->assertStringNotContainsString('každý týden', $ai, 'doporučení AI je měsíční');
    }

    /** Vlastní AI přes MCP a otevřené API jsou výhoda popsaná na stránce o AI (z úvodu přesunuto 12/2026). */
    public function testOwnAiViaMcpAndApi(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php');
        foreach (['id="vlastni-ai"', 'MCP server', 'Claude nebo ChatGPT', 'Osobní údaje obyvatel nedostane', 'OAuth 2.1', "url('/api')"] as $t) {
            $this->assertStringContainsString($t, $s);
        }
        $this->assertSame('standard', PLAN_FEATURES['api'][0] ?? null, 'štítek „Standard i Premium“ odpovídá edici funkce');
    }
}
