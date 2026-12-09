<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Úvodní stránka nemá působit jako vygenerovaná šablona (námitka provozovatele 12/2026): žádné malé nadpisy velkými
 * písmeny nad každou sekcí, žádná mřížka karet se štítky edic v sekci AI, odborné pojmy jen jednou v odstavci o vlastní AI.
 */
final class LandingToneTest extends TestCase
{
    private function src(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
    }

    public function testOnlyTheLegalDeadlineHasAnEyebrow(): void
    {
        preg_match_all('/class="lpx-eyebrow([^"]*)"/', $this->src(), $m);
        $this->assertSame([' lpx-law'], $m[1], 'jediný štítek nad nadpisem je termín zákonné povinnosti');
    }

    public function testAiSectionIsShortListNotTaggedCardGrid(): void
    {
        $s = $this->src();
        $this->assertStringNotContainsString('lpx-ai-tag', $s);
        $this->assertStringNotContainsString('Co jinde nemají', $s);
        $this->assertStringContainsString('class="lpx-ai-list"', $s);
        $this->assertSame(1, substr_count($s, 'OAuth'), 'technické pojmy jen v jednom odstavci pro ty, kdo je hledají');
    }

    /** Cena hned v úvodu (12/2026): všechny edice z edition_price(), bez DPH, odkaz na srovnání níž na stránce. */
    public function testPricesAreInTheHero(): void
    {
        $src = $this->src();
        $pos = strpos($src, 'class="lpx-hero-price"');
        $this->assertNotFalse($pos);
        $this->assertLessThan(strpos($src, 'lpx-hero-steps'), $pos, 'cena je v úvodu, ne až u ceníku');
        $line = substr($src, $pos, 500);
        $this->assertStringContainsString('edition_price($ek)', $line, 'částky se neopisují ručně');
        $this->assertStringContainsString('ceny bez DPH', $line);
        $this->assertStringContainsString('href="#cenik"', $line);
        $this->assertStringContainsString('id="cenik"', $src);
    }

    public function testOperatorIsAskedToIntroduceThemselves(): void
    {
        $t = operator_todo()['kdo-za-tim'];
        $this->assertStringContainsString('Obchod → Kdo za tím stojí', implode(' ', $t['steps']));
        $this->assertStringContainsString('Vymyšlená doporučení nikdy', implode(' ', $t['steps']));
        $this->assertSame(about_has_content(), $t['ready'], 'stav pozná web sám');
    }
}
