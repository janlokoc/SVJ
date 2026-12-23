<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Vzhled webu domu od 12/2026 (rozhodnutí provozovatele): šablony a styl Glassy zanikly, web má jeden vzhled
 * a deset barevných variant. Edice Zdarma má jednu barvu (Les), dalších devět je od edice Standard; žádná není jen v Premium.
 * Nahrazuje PremiumLookTest (prémiové šablony a barvy).
 */
final class LookVariantsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const TEN = ['les', 'more', 'cihla', 'grafit', 'svestka', 'nebe', 'oliva', 'petrolej', 'pulnoc', 'malina'];

    private static function edition(string $edition): void
    {
        pq("DELETE FROM feature_trials WHERE tenant = 'dum'");
        if ($edition === 'free') {
            pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        } else {
            pq("UPDATE tenants SET billing = 1, plan = ?, paid_until = ?, trial_ends = '' WHERE slug = 'dum'", [$edition, date('Y-m-d', strtotime('+100 day'))]);
        }
    }

    private static function look(string $value): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('site_look', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$value]);
        setting('__reset');
    }

    public function testTenVariantsAndNoTemplates(): void
    {
        $this->assertSame(self::TEN, array_keys(LOOKS));
        $this->assertSame(self::TEN, array_keys(LOOK_COLORS));
        $this->assertSame(['klasik'], array_keys(STYLES), 'šablony zanikly – zůstává jeden vzhled');
        $this->assertSame('klasik', site_style_used());
        $this->assertSame('', ui_style(), 'styl Glassy zanikl');
        $this->assertStringNotContainsString('data-ui', theme_attr());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionAlwaysGetsLes(): void
    {
        self::edition('free');
        $this->assertFalse(plan_has('sablony'));
        foreach ([...self::TEN, '', 'neznama', 'LES', "les' OR 1"] as $v) {
            self::look($v);
            $this->assertSame('les', site_look_used(), 'Zdarma: ' . $v);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardGetsAnyOfTenAndUnknownFallsBackToLes(): void
    {
        self::edition('standard');
        $this->assertTrue(plan_has('sablony'));
        foreach (self::TEN as $v) {
            self::look($v);
            $this->assertSame($v, site_look_used(), 'Standard: ' . $v);
        }
        foreach (['', 'neznama', 'modern', 'LES'] as $v) {
            self::look($v);
            $this->assertSame('les', site_look_used(), 'neznámá hodnota: ' . $v);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPremiumGetsAnyOfTen(): void
    {
        self::edition('premium');
        foreach (self::TEN as $v) {
            self::look($v);
            $this->assertSame($v, site_look_used(), 'Premium: ' . $v);
        }
        self::look('neznama');
        $this->assertSame('les', site_look_used());
    }

    /** Vlastní barva návštěvníka (23. 12. 2026): jen pro něj, jen od Standardu; barva domu, ikony a PDF se nemění. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testVisitorCanPickOwnColourFromStandard(): void
    {
        self::edition('standard');
        self::look('more');
        unset($_COOKIE['svj_look']);
        $this->assertSame('more', look_visitor(), 'bez volby barva domu');
        foreach (['', 'neznama', '"><script>'] as $bad) {
            $_COOKIE['svj_look'] = $bad;
            $this->assertSame('more', look_visitor());
        }
        $_COOKIE['svj_look'] = 'malina';
        $this->assertSame('malina', look_visitor());
        $this->assertSame('more', site_look_used(), 'barva domu zůstává');
        $html = theme_switch(true);
        $this->assertSame(10, substr_count($html, 'class="tset-dot"'));
        $this->assertMatchesRegularExpression('~data-look="malina"[^>]*/vzhled/barva-malina"[^>]*aria-current="true"~', $html);
        $this->assertMatchesRegularExpression('~data-look="more"[^>]*/vzhled/barva-domu"~', $html, 'barva domu volbu ruší');
    }

    /** Zdarma: barvy se nenabízejí a neplatí ani volba uložená z dřívější placené edice. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testVisitorColourIsIgnoredInFreeEdition(): void
    {
        $_COOKIE['svj_look'] = 'malina';
        self::edition('free');
        $this->assertSame('les', look_visitor(), 'Zdarma: ani uložená volba neplatí');
        unset($_COOKIE['svj_look']);
        $this->assertStringNotContainsString('tset-dot', theme_switch(), 'web služby, konzole a portál barvy nenabízejí');
        $layout = (string) file_get_contents(self::ROOT . '/app/views/layout.php');
        $this->assertStringContainsString("theme_switch(plan_has('sablony'), ", $layout);
        $this->assertStringContainsString("isset(LOOKS[\$look]) ? \$look : ''", (string) file_get_contents(self::ROOT . '/index.php'), 'server uloží jen známou barvu');
    }

    /** Server ve Zdarma barvu neuloží (ani podvrženou); dřív zvolená zůstává uložená a vrátí se s edicí Standard. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionDoesNotSaveAnotherColour(): void
    {
        self::edition('free');
        $this->loginAs('admin');
        self::look('les');
        $r = house_settings_save(['sekce' => 'vzhled', 'site_look' => 'malina', 'site_lang' => 'cs'], [], 'vzhled');
        $this->assertSame([], $r['errors']);
        $this->assertSame('les', setting('site_look'), 'jiná barva než Les se ve Zdarma neuloží');
        $this->assertSame('les', site_look_used());
        self::look('more');   // barva z dřívější placené edice nebo zkoušky
        house_settings_save(['sekce' => 'vzhled', 'site_look' => 'les', 'site_lang' => 'cs'], [], 'vzhled');
        $this->assertSame('more', setting('site_look'), 'uložená barva se ve Zdarma nepřepisuje');
        $this->assertSame('les', site_look_used(), 'web ji ale nepoužije');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardSavesColourAndIgnoresTemplateAndGlassy(): void
    {
        self::edition('standard');
        $this->loginAs('admin');
        q("DELETE FROM settings WHERE `key` IN ('site_style', 'site_glass')");
        setting('__reset');
        house_settings_save(['sekce' => 'vzhled', 'site_look' => 'petrolej', 'site_style' => 'cedule', 'site_glass' => '1', 'site_lang' => 'cs'], [], 'vzhled');
        setting('__reset');
        $this->assertSame('petrolej', setting('site_look'));
        $this->assertSame('petrolej', site_look_used());
        $this->assertSame('', setting('site_style'), 'šablona se už neukládá');
        $this->assertSame('', setting('site_glass'), 'Glassy se už neukládá');
        house_settings_save(['sekce' => 'vzhled', 'site_look' => 'neznama', 'site_lang' => 'cs'], [], 'vzhled');
        $this->assertSame('les', setting('site_look'), 'neznámá hodnota → Les');
        $this->assertNotContains('site_style', SETTING_KEYS);
        $this->assertNotContains('site_glass', SETTING_KEYS);
    }

    public function testSettingsViewOffersOnlyColours(): void
    {
        $v = (string) file_get_contents(self::ROOT . '/app/views/admin/settings.php');
        $this->assertStringContainsString("\$lookFree && \$k !== 'les' ? ' disabled' : ''", $v, 've Zdarma jde zvolit jen Les');
        $this->assertStringContainsString("site_look_used() === \$k ? ' checked'", $v, 'zaškrtnuté je to, co web opravdu používá');
        $this->assertStringContainsString("Dalších devět barev a vlastní logo jsou od edice Standard – <a href=\"<?= url('/admin/predplatne') ?>#funkce\">", $v);
        $this->assertStringContainsString('data-look="<?= $k ?>"', $v, 'vzorník bere barvu z proměnných varianty');
        foreach (['site_style', 'site_glass', 'Glassy', 'Šablona', 'plan-tag">Premium', '_mini.php', 'PREMIUM_'] as $gone) {
            $this->assertStringNotContainsString($gone, $v, $gone);
        }
        $this->assertFileDoesNotExist(self::ROOT . '/app/views/platform/_mini.php');
    }

    /** Každá varianta má světlou i tmavou definici a text na tlačítku je čitelný (WCAG AA, 4,5 : 1). */
    public function testEveryVariantHasLightAndDarkPrimaryWithReadableText(): void
    {
        $css = (string) file_get_contents(self::ROOT . '/assets/style.css');
        $vars = function (string $selector) use ($css): array {
            $this->assertSame(1, substr_count($css, $selector . ' {'), $selector);
            preg_match('~' . preg_quote($selector, '~') . ' \{([^}]*)\}~', $css, $m);
            preg_match_all('~(--[a-z-]+): (#[0-9a-f]{6});~', $m[1], $v);
            return array_combine($v[1], $v[2]);
        };
        foreach (self::TEN as $k) {
            $light = $vars("\n[data-look=\"$k\"]");
            $this->assertSame(LOOK_COLORS[$k], $light['--primary'], "$k: LOOK_COLORS (ikona aplikace, theme-color) = světlá --primary");
            $darkAuto = $vars("  :root:not([data-theme=\"light\"])[data-look=\"$k\"], :root:not([data-theme=\"light\"]) [data-look=\"$k\"]");
            $darkSet = $vars("\n:root[data-theme=\"dark\"][data-look=\"$k\"], :root[data-theme=\"dark\"] [data-look=\"$k\"]");
            $this->assertSame($darkAuto, $darkSet, "$k: tmavý režim podle zařízení i podle volby návštěvníka je stejný");
            foreach (['světlý' => [$light, '#f5f5f7', '#ffffff'], 'tmavý' => [$darkSet, '#000000', '#1c1c1e']] as $mode => [$v, $bg, $surface]) {
                foreach (['--primary', '--primary-hover', '--on-primary', '--soft'] as $name) {
                    $this->assertArrayHasKey($name, $v, "$k / $mode: $name");
                }
                $this->assertGreaterThanOrEqual(4.5, self::contrast($v['--primary'], $v['--on-primary']), "$k / $mode: text na tlačítku");
                $this->assertGreaterThanOrEqual(4.5, self::contrast($v['--primary-hover'], $v['--on-primary']), "$k / $mode: text na tlačítku pod myší");
                $this->assertGreaterThanOrEqual(4.5, self::contrast($v['--primary'], $bg), "$k / $mode: odkaz na pozadí stránky");
                $this->assertGreaterThanOrEqual(4.5, self::contrast($v['--primary'], $surface), "$k / $mode: odkaz na kartě");
                $this->assertGreaterThanOrEqual(4.5, self::contrast($v['--primary'], $v['--soft']), "$k / $mode: barva na světlé ploše varianty");
            }
        }
        $this->assertStringNotContainsString('data-style', $css);
        $this->assertStringNotContainsString('data-ui="glass"', $css);
        foreach (['Figtree', 'Fraunces', 'Archivo', 'Atkinson', 'font-stretch'] as $font) {
            $this->assertStringNotContainsString($font, $css, $font . ': web má jedno písmo (Inter)');
        }
        // Vzorník nemá barvy natvrdo – bere je z proměnných varianty.
        $this->assertStringContainsString('.look-swatch i { display: block; width: 18px; height: 26px; background: var(--primary); }', $css);
        $this->assertDoesNotMatchRegularExpression('~\.look-[a-z]+ \.look-swatch~', $css);
        $this->assertDoesNotMatchRegularExpression('~(^|[\s,}])\.mini[\s.{-]~', $css, 'náhledy šablon jsou pryč');
    }

    /** Ikona aplikace, barva lišty prohlížeče i manifest berou barvu, kterou web opravdu používá. */
    public function testAppColourFollowsUsedVariant(): void
    {
        $this->assertStringContainsString('app_icon_png(LOOK_COLORS[site_look_used()] ?? LOOK_COLORS[\'les\']', (string) file_get_contents(self::ROOT . '/app/routes_push.php'));
        $this->assertStringContainsString('$color = LOOK_COLORS[site_look_used()] ?? LOOK_COLORS[\'les\'];', (string) file_get_contents(self::ROOT . '/app/routes_public.php'),
            'manifest: dřív site(\'look\') – ve Zdarma by lišta měla jinou barvu než web');
        $png = app_icon_png(LOOK_COLORS['malina']);
        $im = imagecreatefromstring($png);
        $this->assertSame(hexdec(substr(LOOK_COLORS['malina'], 1)), imagecolorat($im, 2, 2) & 0xFFFFFF);
    }

    /** E-maily: bezpatkové systémové písmo a neutrální barvy nového vzhledu, žádná barva šablony natvrdo. */
    public function testMailHtmlUsesSystemFontAndNeutralColours(): void
    {
        $html = mail_text_html("Dobrý den,\n\nodkaz: https://example.cz/a.");
        $this->assertStringContainsString('font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif', $html);
        $this->assertStringContainsString('color:#1d1d1f', $html);
        [, $h] = build_mail('Zpráva výboru.', null);
        $this->assertStringContainsString(MAIL_BASE_STYLE . ';max-width:600px', $h);
        $this->assertStringContainsString('color:#6e6e73;border-top:1px solid #d2d2d7', $h);
        foreach (['Georgia', 'serif;', '#1b2622', '#1d5446', '#ddd5c3'] as $old) {
            $this->assertStringNotContainsString($old, str_replace('sans-serif;', '', $html . $h), $old);
        }
    }

    /** Záznam o změně nastavení ukáže název barvy; stará nastavení šablony zůstávají čitelná jako text. */
    public function testAuditShowsColourName(): void
    {
        $this->assertSame('barvy webu: „Moře“ → „Malina“', audit_detail_text('Změna nastavení', 'site_look: „more“ → „malina“'));
        $this->assertSame('styl webu: „modern“ → „klasik“', audit_detail_text('Změna nastavení', 'site_style: „modern“ → „klasik“'));
    }

    private static function contrast(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            $c = array_map(function (int $v): float {
                $s = $v / 255;
                return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
            }, sscanf(ltrim($hex, '#'), '%02x%02x%02x'));
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$hi, $lo] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];
        return ($hi + 0.05) / ($lo + 0.05);
    }
}
