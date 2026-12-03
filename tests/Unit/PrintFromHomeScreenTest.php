<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Chyba z 12/2026: ve webu přidaném na plochu iPhonu tlačítko Vytisknout nic neudělalo (window.print() tam nefunguje)
 * a otevření v Safari z aplikace také ne. Místo tisku se v telefonu připraví PDF (assets/pdf.js) ke sdílení / tisku.
 */
final class PrintFromHomeScreenTest extends TestCase
{
    public function testIosHomeScreenMakesPdf(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['app.js', 'stitky.js'] as $f) {
            $js = (string) file_get_contents($root . '/assets/' . $f);
            $this->assertMatchesRegularExpression('/iPhone\|iPad\|iPod.*standalone/s', $js, "$f pozná aplikaci z plochy na iOS");
            $this->assertStringContainsString('pdf.js', $js, "$f načte výrobu PDF");
            $this->assertStringContainsString("/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1", $js, "$f pozná i iPad (hlásí se jako Mac) – chyba 12/2026");
            $this->assertStringContainsString('svjMakePdf()', $js);
            $this->assertStringContainsString('Vytvořit PDF', $js, 'tlačítko říká, co udělá');
        }
        $pdf = (string) file_get_contents($root . '/assets/pdf.js');
        $this->assertStringContainsString('window.svjMakePdf = function', $pdf);
        $this->assertStringContainsString("/Filter /DCTDecode", $pdf, 'skládá PDF se stránkami A4');
        $this->assertStringContainsString('navigator.share({ files: [file]', $pdf, 'sdílení → Tisk / Uložit');
        $this->assertStringContainsString("vendor/modern-screenshot.js", $pdf);
        $this->assertStringContainsString('prázdnou stránku vynechat', $pdf, 'iPad 12/2026: vysoký prázdný panel přidával prázdnou stránku');
        $this->assertFileExists($root . '/assets/vendor/modern-screenshot.js');
        $this->assertFileExists($root . '/assets/vendor/modern-screenshot-LICENSE.txt', 'licence převzaté knihovny');
        $this->assertStringContainsString('.pdf-overlay', (string) file_get_contents($root . '/assets/style.css'));
        $this->assertStringContainsString('data-pdf-margin0', (string) file_get_contents($root . '/app/views/ext/stitky/print.php'), 'štítky bez okrajů');
    }
}
