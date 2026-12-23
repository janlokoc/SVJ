<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Oprava: přepnutí vzhledu v patičce (Vánoce, sníh, tmavý…) načetlo stránku znovu a skočilo nahoru – vrací se na místo. */
final class ThemeSwitchScrollTest extends TestCase
{
    public function testScrollIsRestoredInstantly(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("ev.target.closest('[data-theme-menu] a')", $js);
        $this->assertStringContainsString("sessionStorage.setItem('vzhled-scroll'", $js);
        // Světlý / Tmavý / Podle zařízení se přepíná na místě bez načtení stránky (iPad: po načtení stránka odskočila k poli pro IČO).
        $this->assertStringContainsString('(svetly|tmavy|system)$/.exec(', $js);
        $this->assertStringContainsString("root.removeAttribute('data-theme')", $js);
        $this->assertStringContainsString("fetch(a.href, { credentials: 'same-origin' })", $js);
        // Adresa se bere před přepnutím – jinak by se uložila opačná volba a po načtení stránky by se vzhled vrátil.
        $this->assertStringContainsString("href = a.href;", $js);
        $this->assertStringContainsString("fetch(href, { credentials: 'same-origin' })", $js);
        // Kruhové odkrytí jen tam, kde ho prohlížeč umí a návštěvník nemá omezený pohyb.
        $this->assertMatchesRegularExpression("~!document\.startViewTransition \|\| matchMedia\('\(prefers-reduced-motion: reduce\)'\)\.matches\) \{ apply\(\); return; \}~", $js);
        // I Vánoce, sníh a světýlka se přepínají bez načtení stránky: převezmou se jen ozdoby a nabídka voleb.
        $this->assertStringContainsString("'.festive-lights, .festive-chain, .festive-snow'", $js);
        $this->assertStringContainsString("new DOMParser().parseFromString(html, 'text/html')", $js);
        $this->assertStringContainsString("m.innerHTML = menu.innerHTML", $js);
        $this->assertStringContainsString("document.documentElement.scrollHeight - s.b, behavior: 'instant'", $js, 'bez plynulého „letu“ shora');
        $this->assertStringContainsString('s.p !== location.pathname', $js, 'jen tatáž stránka');
    }
}
