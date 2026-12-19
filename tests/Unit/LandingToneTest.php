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
        $this->assertStringContainsString('lpx-ai-line', $s, 'na úvodu AI jednou větou, podrobnosti má stránka o AI');
        $this->assertSame(0, substr_count($s, 'OAuth'), 'technické pojmy na úvodní stránce nejsou');
        $this->assertSame(1, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php'), 'OAuth'), 'jen v jednom odstavci pro ty, kdo je hledají');
    }

    /** Důvod, proč je web zdarma, je v ceníku na úvodu; částky placených edic jsou jen tam (rozhodnutí provozovatele 12/2026). */
    public function testWhyFreeIsInPricingAndPricesComeFromCode(): void
    {
        $src = $this->src();
        $price = substr($src, strpos($src, 'id="cenik"'));
        $this->assertStringContainsString('<h3>Proč je to zdarma?</h3>', $price);
        $this->assertStringContainsString('Provoz platí domy', $price);
        $hero = substr($src, 0, strpos($src, 'id="povinnosti"'));
        $this->assertStringNotContainsString('edition_price(', $hero, 'úvod nemluví o cenách placených edic');
        $this->assertStringContainsString("edition_price(\$ek)", $price, 'částky se neopisují ručně');
        $this->assertStringContainsString('bez DPH', $price);
    }

    /** Úvod říká přínos pro výbor a zmiňuje lhůtu 1. 1. 2027 (nadpis podle „co získám“, ne „co to je“). */
    public function testHeroSaysWhatTheCommitteeGets(): void
    {
        $src = $this->src();
        $this->assertStringContainsString('<h1>Web pro výbor SVJ. Zdarma.</h1>', $src);
        // Od 12/2026 (nový úvod schválený provozovatelem) je pod nadpisem jedna věta s povinnostmi a pak hned hledání SVJ.
        $this->assertSame(1, substr_count($src, 'class="lpx-lead"'));
        $this->assertLessThan(strpos($src, 'data-hero-form'), strpos($src, 'class="lpx-lead"'));
        $this->assertLessThan(strpos($src, 'class="lpx-section lpx-freeduties'), strpos($src, '<h1>'));
        $this->assertStringContainsString('bez časového omezení', $src);
    }

    public function testOperatorIsAskedToIntroduceThemselves(): void
    {
        $t = operator_todo()['kdo-za-tim'];
        $this->assertStringContainsString('Prodej a kontakty → Kdo za tím stojí', implode(' ', $t['steps']));
        $this->assertStringContainsString('Vymyšlená doporučení nikdy', implode(' ', $t['steps']));
        $this->assertSame(about_has_content(), $t['ready'], 'stav pozná web sám');
    }
}
