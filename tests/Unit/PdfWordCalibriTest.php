<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Oprava 12/2026: stanovy z Wordu (Calibri, Identity-H) se četly bez písmen „t“ a bez celých vět. Příčiny:
 * ToUnicode s rozsahem se seznamem (<0A> <0B> [<0074> <0165>]), obsah stránky rozdělený do více proudů (písmo nastavené
 * v prvním, text ve druhém), stránky uložené v jiném pořadí (PDF pro web) a řádek s českými jednopísmennými slovy.
 */
final class PdfWordCalibriTest extends TestCase
{
    private function pdf(): string
    {
        $cmap = "/CIDInit /ProcSet findresource begin\nbegincmap\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n"
            . "3 beginbfchar\n<0003> <0020>\n<0010> <0053>\n<0011> <006F>\nendbfchar\n"
            . "1 beginbfrange\n<019A> <019B> [<0074> <0165>]\nendbfrange\n"
            . "1 beginbfrange\n<0020> <0021> <0061>\nendbfrange\nendcmap\n";
        $s1 = "BT\n/F2 10 Tf\n1 0 0 1 70 700 Tm\n";
        $s2 = "[<0010019A0020019A>] TJ\nET\nBT\n/F2 10 Tf\n[<0011000301C0>] TJ ET\n";   // „Stat“, pak „o “
        $s3 = "BT\n/F1 10 Tf\n[(Strana jedna: v s k z o u a i \\247 9)] TJ\nET\n";
        $objs = [
            1 => "<</Type/Catalog/Pages 2 0 R>>",
            2 => "<</Type/Pages/Kids[9 0 R 3 0 R]/Count 2>>",
            3 => "<</Type/Page/Parent 2 0 R/Resources<</Font<</F2 6 0 R>>>>/Contents[4 0 R 5 0 R]>>",
            4 => "<</Length " . strlen($s1) . ">>stream\n$s1\nendstream",
            5 => "<</Length " . strlen($s2) . ">>stream\n$s2\nendstream",
            6 => "<</Type/Font/Subtype/Type0/BaseFont/ABC+Calibri/Encoding/Identity-H/ToUnicode 7 0 R>>",
            7 => "<</Length " . strlen($cmap) . ">>stream\n$cmap\nendstream",
            9 => "<</Type/Page/Parent 2 0 R/Resources<</Font<</F1 10 0 R>>>>/Contents 8 0 R>>",
            8 => "<</Length " . strlen($s3) . ">>stream\n$s3\nendstream",
            10 => "<</Type/Font/Subtype/TrueType/BaseFont/Calibri/Encoding/WinAnsiEncoding>>",
        ];
        $out = "%PDF-1.7\n";
        foreach ($objs as $n => $b) {
            $out .= "$n 0 obj\n$b\nendobj\n";
        }
        return $out . "%%EOF\n";
    }

    public function testCalibriWordPdf(): void
    {
        $t = pdf_text_builtin($this->pdf());
        $this->assertStringContainsString('Stat', $t, 'bfrange se seznamem: „t“ (0074)');
        $this->assertStringContainsString('o', $t);
        $this->assertStringContainsString('v s k z o u a i § 9', $t, 'řádek s jednopísmennými slovy zůstane');
        $this->assertLessThan(strpos($t, 'Stat'), strpos($t, 'Strana jedna'), 'pořadí stránek podle /Kids, ne podle čísla objektu');
        $this->assertSame('4', PDF_TEXT_VERSION, 'PDF se po opravě přečtou znovu');
    }
}
