<?php
declare(strict_types=1);

/*
 * Jednoduché PDF s českým textem (vyúčtování jednotek). Písmo Inter je vložené přímo v souboru, takže háčky a čárky vypadají
 * stejně na telefonu, v počítači i po vytištění. Písma v app/fonts/ jsou zmenšená verze písem webu (licence assets/fonts/inter-OFL.txt).
 * Souřadnice jsou v bodech od levého horního rohu strany A4 (595 × 842).
 */
final class PdfDoc
{
    public const W = 595.0;
    public const H = 842.0;
    /** @var string[] */
    private array $pages = [];
    private string $cur = '';
    /** @var array<string, array> */
    private static array $fonts = [];
    /** @var array<string, array<int, int>> znaky použité v dokumentu: písmo => [číslo glyfu => znak] */
    private array $used = ['regular' => [], 'bold' => []];

    public function __construct(private string $title, private string $author = '')
    {
        $this->pages[] = '';
    }

    private static function font(string $f): array
    {
        return self::$fonts[$f] ??= json_decode((string) file_get_contents(dirname(__DIR__) . "/fonts/inter-pdf-$f.json"), true, 16, JSON_THROW_ON_ERROR);
    }
    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
    /** @return int[] kódy znaků; co písmo neumí, přepíše latinkou, jinak otazník */
    private static function chars(string $s, string $f): array
    {
        $map = self::font($f)['map'];
        $s = preg_replace('/[\r\n\t]+/u', ' ', mb_scrub($s));
        $out = [];
        foreach ($s === '' ? [] : mb_str_split($s) as $c) {
            if (isset($map[$o = mb_ord($c)])) {
                $out[] = $o;
                continue;
            }
            // Ukrajinská a vietnamská jména: písmeno, které písmo nemá, se přepíše latinkou.
            $l = function_exists('transliterator_transliterate') ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $c) : (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $c);
            foreach ($l === '' ? ['?'] : str_split($l) as $x) {
                $out[] = isset($map[ord($x)]) ? ord($x) : ord('?');
            }
        }
        return $out;
    }
    public static function width(string $s, float $size, bool $bold = false): float
    {
        $f = $bold ? 'bold' : 'regular';
        $map = self::font($f)['map'];
        return array_sum(array_map(fn($c) => $map[$c][1], self::chars($s, $f))) * $size / 1000;
    }
    /** @return string[] text rozdělený na řádky do zadané šířky */
    public static function wrap(string $s, float $width, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $s) as $par) {
            $line = '';
            foreach (preg_split('/ +/', trim($par)) as $w) {
                if ($line !== '' && self::width($line . ' ' . $w, $size, $bold) > $width) {
                    $lines[] = $line;
                    $line = $w;
                } else {
                    $line = $line === '' ? $w : $line . ' ' . $w;
                }
                while (self::width($line, $size, $bold) > $width && mb_strlen($line) > 1) {   // slovo delší než řádek
                    $k = mb_strlen($line) - 1;
                    while ($k > 1 && self::width(mb_substr($line, 0, $k), $size, $bold) > $width) {
                        $k--;
                    }
                    $lines[] = mb_substr($line, 0, $k);
                    $line = mb_substr($line, $k);
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }
    public function pageCount(): int
    {
        return count($this->pages);
    }
    private function add(string $op, ?int $page = null): void
    {
        $this->pages[$page ?? count($this->pages) - 1] .= $op . "\n";
    }
    private static function rgb(string $hex): string
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        return self::n($r / 255) . ' ' . self::n($g / 255) . ' ' . self::n($b / 255);
    }
    /** Text; $y je účaří. $align: l = od $x doprava, r = končí v $x, c = střed v $x. */
    public function text(float $x, float $y, string $s, float $size = 9, bool $bold = false, string $align = 'l', string $color = '#1f2933', ?int $page = null): void
    {
        $f = $bold ? 'bold' : 'regular';
        $map = self::font($f)['map'];
        $hex = '';
        foreach (self::chars($s, $f) as $c) {
            $this->used[$f][$map[$c][0]] = $c;
            $hex .= sprintf('%04X', $map[$c][0]);
        }
        if ($hex === '') {
            return;
        }
        if ($align !== 'l') {
            $x -= self::width($s, $size, $bold) / ($align === 'c' ? 2 : 1);
        }
        $this->add(self::rgb($color) . ' rg BT /' . ($bold ? 'F2' : 'F1') . ' ' . self::n($size) . ' Tf ' . self::n($x) . ' ' . self::n(self::H - $y) . " Td <$hex> Tj ET", $page);
    }
    public function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $this->add(self::rgb($color) . ' rg ' . self::n($x) . ' ' . self::n(self::H - $y - $h) . ' ' . self::n($w) . ' ' . self::n($h) . ' re f');
    }
    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '#cbd2d9', float $w = 0.6): void
    {
        $this->add(self::rgb($color) . ' RG ' . self::n($w) . ' w ' . self::n($x1) . ' ' . self::n(self::H - $y1) . ' m ' . self::n($x2) . ' ' . self::n(self::H - $y2) . ' l S');
    }

    private static function stream(string $data, string $extra = ''): string
    {
        $z = gzcompress($data, 9);
        return '<< /Filter /FlateDecode /Length ' . strlen($z) . $extra . " >>\nstream\n" . $z . "\nendstream";
    }
    /** Deset objektů s písmy: obyčejné od čísla $first, tučné od $first + 5. */
    private function fontObjects(int $first): array
    {
        $obj = [];
        foreach (['regular' => $first, 'bold' => $first + 5] as $f => $o) {
            $m = self::font($f);
            $ttf = (string) file_get_contents(dirname(__DIR__) . "/fonts/inter-pdf-$f.ttf");
            $name = 'SVJPDF+Inter-' . ucfirst($f);
            $w = $uni = '';
            ksort($this->used[$f]);
            foreach ($this->used[$f] as $gid => $c) {
                $w .= $gid . ' [' . $m['map'][$c][1] . '] ';
                $uni .= sprintf("<%04X> <%04X>\n", $gid, $c);
            }
            $cnt = count($this->used[$f]);
            $ranges = '';
            foreach (array_chunk(array_filter(explode("\n", $uni)), 100) as $ch) {
                $ranges .= count($ch) . " beginbfchar\n" . implode("\n", $ch) . "\nendbfchar\n";
            }
            $obj[$o] = "<< /Type /Font /Subtype /Type0 /BaseFont /$name /Encoding /Identity-H /DescendantFonts [" . ($o + 1) . ' 0 R]' . ($cnt ? ' /ToUnicode ' . ($o + 4) . ' 0 R' : '') . ' >>';
            $obj[$o + 1] = "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /$name /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor " . ($o + 2) . " 0 R /CIDToGIDMap /Identity /DW 600 /W [$w] >>";
            $obj[$o + 2] = "<< /Type /FontDescriptor /FontName /$name /Flags 4 /FontBBox [" . implode(' ', $m['bbox']) . '] /ItalicAngle 0 /Ascent ' . $m['ascent'] . ' /Descent ' . $m['descent']
                . ' /CapHeight 728 /StemV ' . ($f === 'bold' ? 140 : 80) . ' /FontFile2 ' . ($o + 3) . ' 0 R >>';
            $obj[$o + 3] = self::stream($ttf, ' /Length1 ' . strlen($ttf));
            $obj[$o + 4] = self::stream("/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n"
                . $ranges . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend");
        }
        return $obj;
    }
    /**
     * První strana jako průhledná vrstva do jiného PDF (dopisweb_lib.php): 11 objektů od čísla $first,
     * vrstva sama (Form XObject) je ta poslední.
     */
    public function overlayObjects(int $first): array
    {
        $form = ' /Type /XObject /Subtype /Form /BBox [0 0 595 842] /Resources << /Font << /F1 ' . $first . ' 0 R /F2 ' . ($first + 5) . ' 0 R >> >>';
        return $this->fontObjects($first) + [$first + 10 => self::stream($this->pages[0], $form)];
    }

    public function output(): string
    {
        $obj = [];
        $np = count($this->pages);
        // 1 katalog, 2 strany, 3 údaje, 4–8 obyčejné písmo, 9–13 tučné, pak dvojice strana + obsah
        $kids = implode(' ', array_map(fn($i) => (14 + 2 * $i) . ' 0 R', range(0, $np - 1)));
        $str = fn(string $s) => '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'))) . '>';
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R /Lang (cs-CZ) /ViewerPreferences << /DisplayDocTitle true >> >>';
        $obj[2] = "<< /Type /Pages /Kids [$kids] /Count $np >>";
        $obj[3] = '<< /Title ' . $str($this->title) . ' /Author ' . $str($this->author) . ' >>';
        $obj += $this->fontObjects(4);
        foreach ($this->pages as $i => $content) {
            $obj[14 + 2 * $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 9 0 R >> >> /Contents ' . (15 + 2 * $i) . ' 0 R >>';
            $obj[15 + 2 * $i] = self::stream($content);
        }
        ksort($obj);
        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($obj as $i => $o) {
            $off[$i] = strlen($pdf);
            $pdf .= "$i 0 obj\n$o\nendobj\n";
        }
        $x = strlen($pdf);
        $n = count($obj) + 1;
        $pdf .= "xref\n0 $n\n0000000000 65535 f \n";
        foreach ($off as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        return $pdf . "trailer\n<< /Size $n /Root 1 0 R /Info 3 0 R >>\nstartxref\n$x\n%%EOF\n";
    }
}
