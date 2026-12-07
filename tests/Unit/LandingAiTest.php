<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úvodní stránka služby: AI jako hlavní výhoda – hned pod úvodem, zvlášť pro výbor a pro obyvatele, s limity a kredity. */
final class LandingAiTest extends TestCase
{
    public function testAiSectionFirstWithBothAudiences(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        // Shromáždění je s videem součástí úvodu (12/2026); samostatná sekce (jen bez videa) je až za AI.
        $this->assertLessThan(strpos($s, 'lpx-section lpx-meeting'), strpos($s, 'id="ai"'), 'AI hned pod úvodem');
        $this->assertLessThan(strpos($s, 'id="odecty"'), strpos($s, 'lpx-hero-steps'), 'kroky shromáždění jsou v úvodu pod videem');
        foreach (['Pro výbor', 'Pro obyvatele', 'Autopilot: co je potřeba', 'Aktuality v jejich jazyce', 'Havárie poznáme hned', 'nepoužívá se k trénování', '1 kredit = 1 Kč', 'AI je ve všech edicích'] as $t) {
            $this->assertStringContainsString($t, $s);
        }
    }

    /** Vlastní AI přes MCP a otevřené API jsou na úvodní stránce jako výhoda (12/2026). */
    public function testOwnAiViaMcpAndApi(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        foreach (['id="vlastni-ai"', 'MCP server', 'Claude nebo ChatGPT', 'Osobní údaje obyvatel nedostane', 'OAuth 2.1', "url('/api')"] as $t) {
            $this->assertStringContainsString($t, $s);
        }
        $this->assertSame('standard', PLAN_FEATURES['api'][0] ?? null, 'štítek „Standard i Premium“ odpovídá edici funkce');
    }
}
