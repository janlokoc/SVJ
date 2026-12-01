<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** 12/2026: vánoční ozdoby i na úvodní stránce služby – svislé řetězy vlevo a vpravo vedle textu, sníh, vypnutí v patičce. */
final class FestiveLandingTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['FESTIVE_PAGE']);
        parent::tearDown();
    }

    public function testLandingFlagEnablesOnlyInPeriod(): void
    {
        $GLOBALS['FESTIVE_PAGE'] = true;
        $this->assertTrue(festive_available('2026-12-15'));
        $this->assertTrue(festive_available('2027-01-06'));
        $this->assertFalse(festive_available('2027-01-07'));
        unset($GLOBALS['FESTIVE_PAGE']);
        $this->assertFalse(festive_available('2026-12-15') && !defined('TENANT'));
    }

    public function testDemoSitesAlwaysFestiveInPeriod(): void
    {
        $GLOBALS['DEMO'] = true;
        try {
            $this->assertTrue(festive_available('2026-12-24'));
            $this->assertFalse(festive_available('2026-11-30'));
        } finally {
            $GLOBALS['DEMO'] = false;
        }
    }

    public function testLandingHasVerticalChainsOnBothSides(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString("\$GLOBALS['FESTIVE_PAGE'] = true;", $v, 'všechny stránky webu služby');
        $this->assertStringContainsString('festive-chain festive-chain-left', $v);
        $this->assertStringContainsString('festive-chain festive-chain-right', $v);
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('.festive-chain { position: absolute; top: 0; bottom: 0;', $css);
        $this->assertStringContainsString('flex-direction: column', $css);
        $this->assertStringContainsString('body.lp { position: relative; }', $css, 'řetěz je přichycený ke stránce, posouvá se s ní');
        $this->assertStringContainsString('@media (max-width: 1279px) { .festive-chain { display: none; } }', $css);
    }
}
