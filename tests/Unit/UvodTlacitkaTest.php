<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Úvod (12/2026): méně opakovaných tlačítek „Založit web zdarma“ a nenápadná přichycená lišta na telefonu. */
final class UvodTlacitkaTest extends TestCase
{
    public function testStepsSectionHasNoSignupButton(): void
    {
        $l = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        $a = strpos($l, 'id="zacatek"');
        $steps = substr($l, $a, strpos($l, '</section>', $a) - $a);
        $this->assertStringNotContainsString('$cta()', $steps);
        $this->assertStringNotContainsString('/registrace', $steps);
    }

    public function testStickyBarOnlyWhenNoOtherSignupButtonAndScrollingUp(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString('a[href*="/registrace"], [data-final-cta]', $js);
        $this->assertStringContainsString('pastHero && up && seen.size === 0', $js);
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/ds-sluzba.css');
        $this->assertStringContainsString('.uv-sticky.is-shown { transform: none; }', $css);
        $this->assertStringContainsString('.uv-sticky { display: none; }', $css, 'na počítači lišta není');
        $this->assertStringContainsString('class="uv-sticky" data-sticky-cta hidden', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php'));
        $this->assertStringNotContainsString('body.has-sticky-cta', $css, 'lišta neposouvá obsah stránky');
    }

    /** Srovnání s konkurencí 12/2026: příklad ceny, řádek důvěry, video zpět na úvodu, výzva v popisu.
     *  Od nového vzhledu (maketa schválená 12/2026) řádek důvěry uzavírá stránku v černém závěru. */
    public function testLandingFromCompetitorComparison(): void
    {
        $l = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        $this->assertStringContainsString('Zdarma pro dům jakékoli velikosti', $l);
        $this->assertStringContainsString('Příklad: dům se 30 byty', $l);
        // Ceny jiných služeb na úvodu nejsou (rozhodnutí provozovatele 12/2026).
        $this->assertStringNotContainsString('s cenou za byt', $l);
        $this->assertStringNotContainsString('ceníků poskytovatelů', $l);
        $this->assertGreaterThan(strpos($l, 'id="otazky"'), strpos($l, 'id="duvera"'), 'řádek důvěry uzavírá stránku');
        foreach (['Data uložená v EU', 'Každé SVJ má vlastní oddělenou databázi', 'Úplnou zálohu webu stáhnete v každé edici, i ve Zdarma'] as $t) {
            $this->assertStringContainsString($t, $l);
        }
        $this->assertGreaterThan(strpos($l, 'id="ukazka"'), strrpos($l, '_video.php'), 'video o shromáždění je v oddílu Co web umí (video o založení je nahoře)');
        $this->assertStringContainsString('Založte web zdarma.', PLATFORM_SEO_PAGES['/'][1]);
    }
}
