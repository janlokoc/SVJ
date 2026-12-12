<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Konzole → Nastavení služby: dlouhá stránka rozdělená do záložek. Jeden formulář zůstává (skryté části se odesílají
 * také, nic se neztratí); každá část patří do existující záložky, každá záložka má obsah; odkazy z kontrolního
 * seznamu (#provozovatel, #platby…) a přesměrování (#isir, #beta, #prenos, #ai-test) míří na prvky uvnitř části.
 */
final class ConsoleSettingsTabsTest extends TestCase
{
    public function testEveryPartBelongsToATabAndAnchorsResolve(): void
    {
        $root = dirname(__DIR__, 2);
        $s = (string) file_get_contents($root . '/app/views/platform/settings.php');
        // Části jsou záložky konzole v hlavičce (jedna řada, chyba 12/2026: dvě řady záložek nad sebou, „Ceník“ dvakrát).
        $lay = (string) file_get_contents($root . '/app/views/platform/layout.php');
        $tabs = [1 => array_values(array_filter(array_map(fn($it) => $it[4], CONSOLE_AREAS['nastaveni'][2])))];
        $this->assertCount(8, $tabs[1], 'osm částí nastavení v levém menu konzole');
        $this->assertStringNotContainsString('set-tabs', $s, 'na stránce už není druhá řada záložek');
        $this->assertStringContainsString(' data-set-tabs', $lay);
        preg_match_all('~data-group="([a-z]+)"~', $s, $groups);
        $this->assertSame([], array_diff($groups[1], $tabs[1]), 'část bez záložky');
        $this->assertSame([], array_diff($tabs[1], $groups[1]), 'prázdná záložka');
        $this->assertSame(1, substr_count($s, '<form method="post" class="card form" id="set-form">'), 'jeden formulář pro všechny části');
        // Všechna pole hlavního formuláře jsou uvnitř části (vykreslená stránka, rozbor přes DOM).
        preg_match_all("~\\\$v\\['([a-z0-9_]+)'~", $s . file_get_contents($root . '/app/views/ext/pricing/settings.php'), $keys);
        $v = [];
        foreach (array_unique($keys[1]) as $k) {
            $v[$k] = pset($k);
        }
        foreach (EDITIONS as $ek => $en) {
            foreach (PLAN_LIMITS as $lk => $lim) {
                $v['lim_' . $ek . '_' . $lk] = '0';
            }
        }
        $errors = [];
        $src = $s;
        ob_start();
        require $root . '/app/views/platform/settings.php';
        $html = (string) ob_get_clean();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $html);
        $xp = new \DOMXPath($dom);
        $fields = $xp->query('//form[@id="set-form"]//*[self::input or self::textarea or self::select][not(@type="hidden")]');
        $this->assertGreaterThan(40, $fields->length);
        $loose = $xp->query('//form[@id="set-form"]//*[self::input or self::textarea or self::select][not(@type="hidden")][not(ancestor::*[contains(concat(" ", @class, " "), " set-part ")])]');
        $this->assertSame(0, $loose->length, 'pole mimo záložky by nebylo vidět');
        foreach ($xp->query('//*[contains(concat(" ", @class, " "), " set-part ")]') as $part) {
            $this->assertContains($part->getAttribute('data-group'), $tabs[1]);
        }
        foreach (['provozovatel', 'platby', 'faktury', 'kontakt', 'isir', 'beta', 'prenos', 'ai-test', 'podminky'] as $id) {
            $this->assertMatchesRegularExpression('~id="' . $id . '"~', $src, $id);
        }
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("form.addEventListener('invalid'", $js, 'chyba v jiné záložce ji otevře');
        $this->assertStringContainsString("document.querySelector('[data-set-tabs]')", $js);
    }

    /** Chyba 12/2026: limity AI (lim_*_ai) ve formuláři už nejsou, braly se jako prázdné a nastavení nešlo uložit. */
    public function testSettingsMissingInFormKeepStoredValue(): void
    {
        $in = platform_settings_input(['service_name' => '  Společný WEB ', 'lim_free_users' => '60']);
        $this->assertSame('Společný WEB', $in['service_name']);
        $this->assertSame('60', $in['lim_free_users']);
        foreach (['lim_free_ai', 'lim_standard_ai', 'lim_premium_ai'] as $k) {
            $this->assertArrayHasKey($k, PLATFORM_DEFAULTS);
            $this->assertSame(pset($k), $in[$k], $k . ': pole ve formuláři není, zůstává uložená hodnota');
            $this->assertTrue(ctype_digit($in[$k]), $k . ' projde kontrolou celého čísla');
        }
        $this->assertSame('', platform_settings_input(['op_dic' => ''])['op_dic'], 'vymazané pole se uloží prázdné');
        // Každé číselné nastavení, které kontrola vyžaduje, buď formulář posílá, nebo má uloženou číselnou hodnotu.
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/settings.php');
        $this->assertStringNotContainsString('lim_<?= $ek ?>_ai', $view);
        $this->assertStringContainsString('platform_settings_input($_POST)', (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_console.php'));
    }
}
