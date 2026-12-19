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
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.lpx-sticky.is-shown { transform: none; }', $css);
        $this->assertStringNotContainsString('body.has-sticky-cta', $css, 'lišta neposouvá obsah stránky');
    }
}
