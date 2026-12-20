<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Styl Klasický / Glassy: výchozí z nastavení webu, volba návštěvníka (cookie) ho přebije, přepínač v patičce, CSS s pojistkami. */
final class GlassyUiTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['svj_ui']);
        q("DELETE FROM settings WHERE `key` = 'site_glass'");
        setting('__reset');
        parent::tearDown();
    }

    public function testDefaultFromSettingAndVisitorOverride(): void
    {
        unset($_COOKIE['svj_ui']);
        $this->assertSame('', ui_style(), 'výchozí je klasický');
        $this->assertStringNotContainsString('data-ui', theme_attr());
        q("INSERT INTO settings (`key`, value) VALUES ('site_glass', '1') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        $this->assertSame('glass', ui_style(), 'výbor zapnul glassy');
        $this->assertStringContainsString(' data-ui="glass"', theme_attr());
        $_COOKIE['svj_ui'] = 'classic';
        $this->assertSame('', ui_style(), 'návštěvník si vybral klasický');
        $_COOKIE['svj_ui'] = 'glass';
        q("UPDATE settings SET value = '0' WHERE `key` = 'site_glass'");
        setting('__reset');
        $this->assertSame('glass', ui_style(), 'návštěvník si vybral glassy');
        $_COOKIE['svj_ui'] = 'nesmysl';
        $this->assertSame('', ui_style());
    }

    public function testFooterSwitchAndSettings(): void
    {
        $_COOKIE['svj_ui'] = 'glass';
        $html = theme_switch();
        $this->assertStringContainsString('/vzhled/klasicky', $html);
        $this->assertMatchesRegularExpression('~/vzhled/glassy" rel="nofollow" aria-current="true">Glassy~', $html);
        $root = dirname(__DIR__, 2);
        $this->assertMatchesRegularExpression('~\(svetly\|tmavy\|system\|klasicky\|glassy\|vanoce\|bez-ozdob\|snih-malo\|snih-stredne\|snih-hodne\|svetla-zapnout\|svetla-vypnout\)~', (string) file_get_contents($root . '/index.php'));
        $this->assertStringContainsString('name="site_glass"', (string) file_get_contents($root . '/app/views/admin/settings.php'));
        $this->assertMatchesRegularExpression("~const BOOL_SETTINGS = \[[^]]*'site_glass'~", (string) file_get_contents($root . '/app/house_settings_lib.php'));
    }

    public function testCssHasFallbacks(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('@supports ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px)))', $css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-transparency: reduce\) \{\s*html\[data-ui="glass"\] body \{ background: var\(--bg\); \}/', $css);
    }
}
