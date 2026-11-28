<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Čtení textu z PDF pro vyhledávání (11/2026: Stanovy se ve výsledcích ukazovaly jako rozsypané znaky).
 * Písma odkazem (/Font 13 0 R – LibreOffice), proudy v ASCII85, objekty v objektových proudech a pojistka proti nesmyslům.
 */
final class PdfTextFontsTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/pdf/' . $name);
    }

    public function testFontDictionaryByReference(): void
    {
        $t = pdf_text_builtin($this->fixture('fonty-odkazem.pdf'));
        $this->assertStringContainsString('Stanovy společenství vlastníků', $t);
        $this->assertStringContainsString('Žluťoučký kůň úpěl ďábelské ódy', $t);
    }

    public function testAscii85Streams(): void
    {
        $t = pdf_text_builtin($this->fixture('ascii85.pdf'));
        $this->assertStringContainsString('e-mailovou adresu', $t);
        $this->assertSame('Ahoj', pdf_ascii85('<~6"k1O~>'));
        $this->assertSame('Stanovy SVJ', pdf_ascii85(';flGcDg$CK;cZK~>'), 'neúplná poslední skupina');
    }

    public function testFontInObjectStream(): void
    {
        // Písmo i jeho slovník jsou v objektovém proudu, převodní tabulka (ToUnicode) zvlášť.
        $cmap = "beginbfchar\n<01> <0053>\n<02> <0074>\n<03> <0061>\n<04> <006E>\n<05> <006F>\n<06> <0076>\n<07> <0079>\nendbfchar";
        $objs = ['5 0 obj << /Type /Font /Subtype /TrueType /BaseFont /AAAAAA+Test /ToUnicode 6 0 R >> endobj', '7 0 obj << /F1 5 0 R >> endobj'];
        $body = "<< /Type /Font /Subtype /TrueType /BaseFont /AAAAAA+Test /ToUnicode 6 0 R >>\n<< /F1 5 0 R >>";
        $first = strlen("5 0 7 72 ");
        $hdr = '5 0 7 ' . strlen("<< /Type /Font /Subtype /TrueType /BaseFont /AAAAAA+Test /ToUnicode 6 0 R >>\n") . ' ';
        $hdr = str_pad($hdr, $first);
        $os = gzcompress($hdr . $body);
        $content = "BT /F1 12 Tf <01020304050607> Tj ET";
        $pdf = "%PDF-1.5\n"
            . "1 0 obj << /Type /ObjStm /N 2 /First $first /Filter /FlateDecode /Length " . strlen($os) . " >>\nstream\n$os\nendstream\nendobj\n"
            . "6 0 obj << /Length " . strlen($cmap) . " >>\nstream\n$cmap\nendstream\nendobj\n"
            . "8 0 obj << /Type /Page /Resources << /Font 7 0 R >> /Contents 9 0 R >>\nendobj\n"
            . "9 0 obj << /Length " . strlen($content) . " >>\nstream\n$content\nendstream\nendobj\n%%EOF";
        $this->assertSame('Stanovy', trim(pdf_text_builtin($pdf)));
        unset($objs);
    }

    public function testGarbledLinesAreDropped(): void
    {
        $garbage = 'u µ o v ½ ~ š o ( } v v _ o } U - mail ovou ad resu) iv) _ o } v l } À v _ Z } · š µ U v l š Œ É u i _ É š ‰ } µ l ì } À';
        $ok = 'Oznámení se doručuje na e-mailovou adresu člena společenství.';
        $this->assertSame($ok, pdf_text_sane($garbage . "\n" . $ok));
        $this->assertSame('Čl. 5 a 6', pdf_text_sane('Čl. 5 a 6'), 'krátké řádky zůstávají');
        $this->assertSame('3', PDF_TEXT_VERSION, 'PDF se po opravě přečtou znovu');
    }
}
