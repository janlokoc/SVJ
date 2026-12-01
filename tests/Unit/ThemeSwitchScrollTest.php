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
        $this->assertStringContainsString("document.documentElement.scrollHeight - s.b, behavior: 'instant'", $js, 'bez plynulého „letu“ shora');
        $this->assertStringContainsString('s.p !== location.pathname', $js, 'jen tatáž stránka');
    }
}
