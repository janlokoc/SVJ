<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Patička webu služby: odkazy seskupené do sloupců (dřív jeden dlouhý řádek, špatně se v něm hledalo). */
final class PlatformFooterTest extends TestCase
{
    public function testFooterLinksAreGrouped(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringNotContainsString('footer-links', $s);
        preg_match_all('~<h2 class="footer-head">([^<]+)</h2>~', $s, $m);
        $this->assertSame(['Funkce', 'Služba', 'Pro výbory SVJ', 'Nejste SVJ?', 'Smlouvy a bezpečnost', 'Kontakt a podpora'], $m[1]);
        foreach (['/cenik', '/registrace', '/podminky', '/ochrana-udaju', '/zpracovani-udaju', '/bezpecnost', '/hlaseni', '/sprava', '/funkce', '/pro-spravce'] as $path) {
            $this->assertStringContainsString("url('$path')", $s, $path);
            $this->assertContains(trim($path, '/'), PLATFORM_PATHS, $path . ' je stránka služby');
        }
        $this->assertStringContainsString('<div class="wrap footer-bottom"><?= theme_switch() ?></div>', $s);
        $this->assertStringContainsString('.footer-cols {', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css'));
    }

    /** Na počítači je pět sloupců v jedné řadě: šestá skupina by spadla pod Funkce, proto jsou dvě krátké pod sebou. */
    public function testDesktopFooterFitsOneRow(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertMatchesRegularExpression('~<div class="footer-stack">(?:(?!footer-stack|Smlouvy).)*Pro výbory SVJ(?:(?!Smlouvy).)*Nejste SVJ\?(?:(?!<h2).)*</ul></div>\s*</div>~su', $s);
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.footer-cols { display: grid; grid-template-columns: repeat(5,', $css);
        $this->assertStringContainsString('.footer-stack { display: grid;', $css);
    }
}
