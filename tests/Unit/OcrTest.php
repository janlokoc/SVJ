<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #25: rozpoznání textu skenů programem tesseract, je-li na serveru; jinak nic nevymýšlí a v konzoli ukáže, co chybí. */
final class OcrTest extends TestCase
{
    public function testToolsAndFallback(): void
    {
        $t = ocr_tools();
        $this->assertArrayHasKey('tesseract', $t);
        $this->assertArrayHasKey('pdftoppm', $t);
        if ($t['tesseract'] === '') {
            $this->assertSame('', ocr_text(__FILE__, 'png'), 'bez tesseractu prázdný text');
            $todo = operator_todo()['ocr'];
            $this->assertFalse($todo['ready']);
            $this->assertStringContainsString('tesseract', $todo['missing']);
        }
        $steps = implode(' ', operator_todo()['ocr']['steps'] ?? []);
        $this->assertStringContainsString('sdíleném webhostingu', $steps, 'úkol říká, že na sdíleném hostingu to nejde');
        $this->assertStringContainsString('shell_exec', $steps);
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/search_lib.php');
        $this->assertStringContainsString("-l ces+eng", $src, 'čeština');
        $this->assertStringContainsString("PDF_TEXT_VERSION . (ocr_tools()['tesseract'] !== '' ? '+ocr' : '')", $src, 'po doplnění OCR se dokumenty přečtou znovu');
    }

    public function testOcrRealIfAvailable(): void
    {
        if (ocr_tools()['tesseract'] === '' || !function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('tesseract na tomto stroji není');
        }
        $img = imagecreatetruecolor(900, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagestring($img, 5, 20, 80, 'STANOVY SPOLECENSTVI', imagecolorallocate($img, 0, 0, 0));
        $f = tempnam(sys_get_temp_dir(), 'ocr') . '.png';
        imagepng($img, $f);
        $this->assertStringContainsString('STANOVY', strtoupper(ocr_text($f, 'png')));
        @unlink($f);
    }
}
