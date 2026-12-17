<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Přímé odkazy na soubory se v telefonu otevírají v samostatném okně (u webu z plochy by jinak nebyla cesta zpět). */
final class FileLinksNewWindowTest extends TestCase
{
    public function testDownloadLinksOpenInNewWindow(): void
    {
        $root = dirname(__DIR__, 2);
        // Šipka a tlačítko Stáhnout nemají pevně nové okno: Safari na iPhonu by PDF v nové kartě jen zobrazilo (oprava 17. 12. 2026).
        $this->assertStringContainsString('?stahnout" download title="Stáhnout soubor"', (string) file_get_contents($root . '/app/views/_doclist.php'));
        $this->assertStringNotContainsString('target="_blank" rel="noopener">Stáhnout</a>', (string) file_get_contents($root . '/app/views/file_view.php'));
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("e.target.closest('a[href*=\"/soubor/\"]')", $js, 'všechny přímé odkazy na soubory');
        $this->assertStringContainsString('[?&]nahled', $js, 'náhled uvnitř webu zůstává ve stejném okně');
        $this->assertStringContainsString("(a.hasAttribute('download') || /[?&]stahnout", $js, 'stažení v prohlížeči ve stejném okně');
        $this->assertStringContainsString("&& !fromHome) return;", $js, 'web z plochy dál otevírá stažení v samostatném okně');
    }
}
