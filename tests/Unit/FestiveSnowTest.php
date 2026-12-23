<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** 12/2026: návštěvník si v patičce zvolí hustotu sněhu (málo / středně / hodně) a světýlka zvlášť. */
final class FestiveSnowTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['svj_snow'], $_COOKIE['svj_lights'], $_COOKIE['svj_festive'], $GLOBALS['FESTIVE_PAGE']);
        parent::tearDown();
    }

    public function testSnowDensityFromCookie(): void
    {
        $this->assertSame('mid', festive_snow());
        $_COOKIE['svj_snow'] = 'high';
        $this->assertSame('high', festive_snow());
        $this->assertStringContainsString('festive-snow festive-snow-high', festive_snow_html());
        $_COOKIE['svj_snow'] = 'low';
        $this->assertSame('low', festive_snow());
        $_COOKIE['svj_snow'] = '<script>';
        $this->assertSame('mid', festive_snow(), 'neznámá hodnota → výchozí');
    }

    public function testLightsCanBeOffSeparately(): void
    {
        $this->assertTrue(festive_lights_on());
        $_COOKIE['svj_lights'] = 'off';
        $this->assertFalse(festive_lights_on());
        $root = dirname(__DIR__, 2);
        foreach (['/app/views/layout.php', '/app/views/platform/site_layout.php'] as $f) {
            $v = (string) file_get_contents($root . $f);
            $this->assertStringContainsString('festive_lights_on()', $v, $f);
            $this->assertStringContainsString('festive_snow_html()', $v, $f);
        }
    }

    public function testFooterSwitchesAndRoutes(): void
    {
        $GLOBALS['FESTIVE_PAGE'] = true;
        $html = theme_switch();
        if (festive_period()) {
            foreach (['/vzhled/snih-malo', '/vzhled/snih-stredne', '/vzhled/snih-hodne', '/vzhled/svetla-vypnout'] as $u) {
                $this->assertStringContainsString($u, $html);
            }
        }
        $idx = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertStringContainsString('snih-malo|snih-stredne|snih-hodne|svetla-zapnout|svetla-vypnout', $idx);
        $this->assertStringContainsString("setcookie('svj_snow'", $idx);
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.festive-snow-low {', $css);
        $this->assertStringContainsString('.festive-snow-high::after {', $css);
    }

    /** Oprava: světýlka i se září se do pruhu vejdou (dřív je pruh široký 22 px a vysoký 22 px po stranách usekl). */
    public function testBulbsNotClipped(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.festive-chain { position: absolute; top: 0; bottom: 0; width: 96px;', $css);
        $this->assertStringContainsString('height: 56px; margin: -2px 0 -34px', $css, 'vodorovný řetěz: místo pro záři, bez posunu stránky');
    }

    /** Oprava: ozdoby srazily plynulost stránky na 16 snímků/s – animace jen transformací a průhledností, ne pozadím, stínem a filtrem. */
    public function testAnimationsStayOnCompositor(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        preg_match_all('~@keyframes festive-[a-z]+ \{[^\n]*~', $css, $m);
        $this->assertCount(2, $m[0]);
        foreach ($m[0] as $kf) {
            $this->assertDoesNotMatchRegularExpression('~background-position|box-shadow|filter~', $kf, $kf);
        }
        $this->assertDoesNotMatchRegularExpression('~\.festive-snow[^{]*\{[^}]*filter:~', $css, 'žádný stín přes celou obrazovku');
        $this->assertStringContainsString("str_repeat('<i></i>', 260)", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php'));
    }
}
