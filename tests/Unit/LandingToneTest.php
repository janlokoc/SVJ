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
        $src = $this->src();
        $this->assertSame(1, preg_match_all('/class="[a-z]+-eyebrow[^"]*"/', $src), 'jediný štítek nad nadpisem je termín zákonné povinnosti');
        $this->assertStringContainsString('<?php if ($tTag !== \'\'): ?><p class="uv-eyebrow"><?= e($tTag) ?></p><?php endif ?>', $src);
        $this->assertSame(1, substr_count($src, "'Povinné od 1. 1. 2027'"), 'štítek má jen dlaždice odečtů');
    }

    public function testAiSectionIsShortListNotTaggedCardGrid(): void
    {
        $s = $this->src();
        $this->assertStringNotContainsString('lpx-ai-tag', $s);
        $this->assertStringNotContainsString('Co jinde nemají', $s);
        $this->assertSame(1, substr_count($s, 'class="uv-tile is-ai" id="ai"'), 'na úvodu má AI jednu dlaždici, podrobnosti má stránka o AI');
        $this->assertSame(0, substr_count($s, 'OAuth'), 'technické pojmy na úvodní stránce nejsou');
        $this->assertSame(1, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pricing/ai.php'), 'OAuth'), 'jen v jednom odstavci pro ty, kdo je hledají');
    }

    /** Důvod, proč je web zdarma, je hned v úvodu; částky placených edic jsou jen v ceníku a úvod neslibuje cenu bez ohledu na velikost domu (rozhodnutí provozovatele 12/2026). */
    public function testWhyFreeIsInPricingAndPricesComeFromCode(): void
    {
        $src = $this->src();
        $price = substr($src, strpos($src, 'id="cenik"'));
        $hero = substr($src, 0, strpos($src, 'id="povinnosti"'));
        $this->assertStringContainsString('<strong>Proč je to zdarma?</strong>', $hero);
        $this->assertStringContainsString('Provoz platí domy', $hero);
        $this->assertSame(1, substr_count($src, 'Proč je to zdarma?'));
        $this->assertStringContainsString('Pohlídá zákonné povinnosti výboru', $price);
        $this->assertStringNotContainsString('nezávisí na počtu bytů', $src, 'ceník má přirážku za jednotky nad paušál');
        $this->assertStringContainsString("price_size_note('standard')", $price);
        $this->assertStringNotContainsString('edition_price(', $hero, 'úvod nemluví o cenách placených edic');
        $this->assertStringContainsString("edition_price(\$ek)", $price, 'částky se neopisují ručně');
        $this->assertStringContainsString('ročně<?= bez_dph() ?>', $price, '„bez DPH“ jen u plátce');
    }

    /** Úvod říká přínos pro výbor a zmiňuje lhůtu 1. 1. 2027 (nadpis podle „co získám“, ne „co to je“). */
    public function testHeroSaysWhatTheCommitteeGets(): void
    {
        $src = $this->src();
        $this->assertStringContainsString('<h1>Výbor děláte po práci. <span>Web Vám pomůže zdarma.</span></h1>', $src);
        // Od 12/2026 (nový úvod schválený provozovatelem) je pod nadpisem jedna věta s povinnostmi a pak hned hledání SVJ.
        $this->assertSame(1, substr_count($src, 'class="uv-lead"'));
        $this->assertLessThan(strpos($src, 'data-hero-form'), strpos($src, 'class="uv-lead"'));
        $this->assertLessThan(strpos($src, 'class="uv-sec uv-dark" id="povinnosti"'), strpos($src, '<h1>'));
        $this->assertStringContainsString('bez časového omezení', $src);
    }

    public function testOperatorIsAskedToIntroduceThemselves(): void
    {
        $t = operator_todo()['kdo-za-tim'];
        $this->assertStringContainsString('Prodej a kontakty → Kdo za tím stojí', implode(' ', $t['steps']));
        $this->assertStringContainsString('Vymyšlená doporučení nikdy', implode(' ', $t['steps']));
        $this->assertSame(about_has_content(), $t['ready'], 'stav pozná web sám');
    }

    /** Zadání provozovatele 24. 12. 2026: první věta je o člověku ve výboru a dlaždice začínají situací z domu; co web dělá, je hned pod ní. */
    public function testPageStartsWithThePersonAndScenesNotWithFeatureNames(): void
    {
        $src = $this->src();
        preg_match('~<h1>(.*?)</h1>~s', $src, $m);
        $this->assertStringStartsWith('Výbor děláte', $m[1] ?? '');
        foreach (["'Pro výbor', 'rok", "'Pro obyvatele', 'muj", '<h3>Umělá inteligence</h3>', '<h2>Co web umí</h2>'] as $name) {
            $this->assertStringNotContainsString($name, $src);
        }
        foreach (['web sečte podíly', 'Obyvatelé dostanou e-mail se svou spotřebou', 'Shromáždění a rozhodování podrobně', 'Co přesně musí SVJ splnit'] as $fact) {
            $this->assertStringContainsString($fact, $src, 'pod situací je vždy konkrétně, co web udělá');
        }
        $this->assertLessThan(strpos($src, 'id="povinnosti"'), strpos($src, 'id="ukazka"'), 'nejdřív potíže z domu, pak zákonné povinnosti');
        $this->assertDoesNotMatchRegularExpression('~(příběh|zkušenost) (zákazníka|klienta)~ui', $src, 'vymyšlená doporučení nikdy');
    }
}
