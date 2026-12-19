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
        $this->assertStringContainsString('lpx-ai-short', $s, 'na úvodu jen tři body, podrobnosti má stránka o AI');
        $this->assertSame(0, substr_count($s, 'OAuth'), 'technické pojmy na úvodní stránce nejsou');
        $this->assertSame(1, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php'), 'OAuth'), 'jen v jednom odstavci pro ty, kdo je hledají');
    }

    /** Úvod říká, proč je web zdarma; částky placených edic jsou až v ceníku níže (rozhodnutí provozovatele 12/2026). */
    public function testHeroExplainsWhyFreeAndLeavesPricesToPricing(): void
    {
        $src = $this->src();
        $pos = strpos($src, 'class="lpx-hero-price"');
        $this->assertNotFalse($pos);
        $this->assertLessThan(strpos($src, 'id="povinnosti"'), $pos);
        $line = substr($src, $pos, 400);
        $this->assertStringContainsString('Proč je to zdarma?', $line);
        $this->assertStringContainsString('href="#cenik"', $line);
        $this->assertStringContainsString("edition_price(\$ek)", substr($src, strpos($src, 'id="cenik"')), 'částky se neopisují ručně');
    }

    /** Úvod říká přínos pro výbor a zmiňuje lhůtu 1. 1. 2027 (nadpis podle „co získám“, ne „co to je“). */
    public function testHeroSaysWhatTheCommitteeGets(): void
    {
        $src = $this->src();
        $this->assertStringContainsString('<h1>Web pro výbor SVJ zdarma. Pohlídá zákonné povinnosti výboru.</h1>', $src);
        $this->assertStringNotContainsString('class="lpx-lead"', $src, 'podnadpis zrušen 12/2026 – pod nadpisem je hledání SVJ, odstavec o edici Zdarma je pod úvodem');
        $this->assertLessThan(strpos($src, 'class="lpx-section lpx-freeduties'), strpos($src, '<h1>'));
        $this->assertStringContainsString('základ je zdarma', $src);
    }

    public function testOperatorIsAskedToIntroduceThemselves(): void
    {
        $t = operator_todo()['kdo-za-tim'];
        $this->assertStringContainsString('Prodej a kontakty → Kdo za tím stojí', implode(' ', $t['steps']));
        $this->assertStringContainsString('Vymyšlená doporučení nikdy', implode(' ', $t['steps']));
        $this->assertSame(about_has_content(), $t['ready'], 'stav pozná web sám');
    }
}
