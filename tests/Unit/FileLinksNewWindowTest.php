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
        $this->assertStringContainsString('?stahnout" download target="_blank" rel="noopener"', (string) file_get_contents($root . '/app/views/_doclist.php'));
        $this->assertStringContainsString('target="_blank" rel="noopener">Stáhnout</a>', (string) file_get_contents($root . '/app/views/file_view.php'));
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("e.target.closest('a[href*=\"/soubor/\"]')", $js, 'všechny přímé odkazy na soubory');
        $this->assertStringContainsString('[?&]nahled', $js, 'náhled uvnitř webu zůstává ve stejném okně');
    }
}
