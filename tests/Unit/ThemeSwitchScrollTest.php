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
        $this->assertStringContainsString("ev.target.closest('.theme-switch a')", $js);
        $this->assertStringContainsString("sessionStorage.setItem('vzhled-scroll'", $js);
        // Světlý / Tmavý / Podle zařízení se přepíná na místě bez načtení stránky (iPad: po načtení stránka odskočila k poli pro IČO).
        $this->assertStringContainsString('(svetly|tmavy|system)$/.exec(', $js);
        $this->assertStringContainsString("document.documentElement.removeAttribute('data-theme')", $js);
        $this->assertStringContainsString("fetch(a.href, { credentials: 'same-origin' })", $js);
        $this->assertStringContainsString("document.documentElement.scrollHeight - s.b, behavior: 'instant'", $js, 'bez plynulého „letu“ shora');
        $this->assertStringContainsString('s.p !== location.pathname', $js, 'jen tatáž stránka');
    }
}
