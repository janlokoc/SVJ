<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Styl Klasický / Glassy zanikl s novým vzhledem (12/2026): web má jeden styl, přepínač v patičce nabízí jen světlý / tmavý /
 * podle zařízení (a v období vánoční výzdobu). Staré adresy /vzhled/klasicky a /vzhled/glassy jen vrátí návštěvníka zpět.
 */
final class GlassyUiTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_COOKIE['svj_ui']);
        q("DELETE FROM settings WHERE `key` = 'site_glass'");
        setting('__reset');
        parent::tearDown();
    }

    public function testStyleIsAlwaysDefault(): void
    {
        unset($_COOKIE['svj_ui']);
        $this->assertSame('', ui_style());
        // Ani dřívější nastavení výboru, ani stará cookie návštěvníka styl nezmění.
        q("INSERT INTO settings (`key`, value) VALUES ('site_glass', '1') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        $this->assertSame('', ui_style(), 'dřívější volba výboru už neplatí');
        $_COOKIE['svj_ui'] = 'glass';
        $this->assertSame('', ui_style(), 'stará cookie návštěvníka už neplatí');
        $this->assertStringNotContainsString('data-ui', theme_attr());
    }

    public function testFooterSwitchHasNoStyleGroup(): void
    {
        $_COOKIE['svj_ui'] = 'glass';
        $html = theme_switch();
        $this->assertStringNotContainsString('/vzhled/klasicky', $html);
        $this->assertStringNotContainsString('/vzhled/glassy', $html);
        $this->assertStringNotContainsString('Glassy', $html);
        $this->assertStringNotContainsString('aria-label="Styl"', $html);
        // Přepínače Tmavý režim a Podle zařízení (23. 12. 2026) umí všechny tři stavy; bez skriptu jsou to obyčejné odkazy.
        unset($_COOKIE['svj_theme']);
        $html = theme_switch();
        $this->assertMatchesRegularExpression('~data-tset="dark" role="switch" aria-checked="false" href="[^"]*/vzhled/tmavy"~', $html);
        $this->assertMatchesRegularExpression('~data-tset="auto" role="switch" aria-checked="true" href="[^"]*/vzhled/svetly"~', $html);
        $_COOKIE['svj_theme'] = 'dark';
        $html = theme_switch();
        unset($_COOKIE['svj_theme']);
        $this->assertMatchesRegularExpression('~data-tset="dark" role="switch" aria-checked="true" href="[^"]*/vzhled/svetly"~', $html);
        $this->assertMatchesRegularExpression('~data-tset="auto" role="switch" aria-checked="false" href="[^"]*/vzhled/system"~', $html);
        $this->assertSame(2 + (festive_available() ? (festive_on() ? 2 : 1) : 0), substr_count($html, 'role="switch"'), 'mimo vánoční období jen dva přepínače');
        $this->assertStringNotContainsString(' style=', $html, 'CSP: žádné vložené styly');
    }

    public function testOldAddressesOnlyRedirectBack(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        // Staré adresy zůstávají mezi obslouženými (záložky, odkazy z e-mailů), ale nic už nenastavují.
        $this->assertMatchesRegularExpression('~\(svetly\|tmavy\|system\|klasicky\|glassy\|vanoce\|bez-ozdob\|snih-malo\|snih-stredne\|snih-hodne\|svetla-zapnout\|svetla-vypnout\|barva-\[a-z\]\{3,10\}\)~', $index);
        $this->assertStringNotContainsString('ui_set(', $index, 'adresa /vzhled/glassy už styl nenastavuje');
        $this->assertStringContainsString("in_array(\$tm[2], ['klasicky', 'glassy'], true)", $index);
    }

    public function testHouseStylesheetHasNoGlass(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/ds-dum.css');
        $this->assertStringNotContainsString('data-ui', $css);
        $this->assertStringNotContainsString('data-style', $css, 'šablony zanikly – vzhled se liší jen barvou (data-look)');
    }
}
