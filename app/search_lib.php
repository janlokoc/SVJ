<?php
declare(strict_types=1);

/*
 * Hledání na webu: aktuality, dokumenty (i jejich obsah – PDF, Word, OpenOffice, Excel), termíny, diskuze,
 * kontakty, závady; správcům navíc jednotky, účty a dodavatelé. Bez háčků a čárek („zapis schuze“ najde
 * „Zápis ze schůze“), všechna slova dotazu musí být nalezena. Každý vidí jen to, co smí vidět i na webu.
 */

/** Malá písmena bez diakritiky, znak za znak (délka zůstává – kvůli zvýraznění nálezu v původním textu). */
function search_norm(string $s): string
{
    static $map = null;
    $map ??= array_combine(
        preg_split('//u', 'áäčďéěëíľĺňóôöŕřšťúůüýžÁÄČĎÉĚËÍĽĹŇÓÔÖŔŘŠŤÚŮÜÝŽàâçèêîïñùûÀÂÇÈÊÎÏÑÙÛąćęłńśźżĄĆĘŁŃŚŹŻ', -1, PREG_SPLIT_NO_EMPTY),
        preg_split('//u', 'aacdeeeillnooorrstuuuyzAACDEEEILLNOOORRSTUUUYZaaceeiinuuAACEEIINUUacelnszzACELNSZZ', -1, PREG_SPLIT_NO_EMPTY));
    return mb_strtolower(strtr($s, $map));
}
/** Slova dotazu (bez diakritiky), nejvýš 8, alespoň 2 znaky. */
function search_terms(string $q): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', search_norm($q), -1, PREG_SPLIT_NO_EMPTY);
    return array_slice(array_values(array_unique(array_filter($words, fn($w) => mb_strlen($w) >= 2))), 0, 8);
}
/** Text bez značek formátování (**tučně**, ## nadpis, - odrážka na začátku řádku) – do úryvků a nadpisů výsledků. */
function search_plain(string $text): string
{
    return (string) preg_replace(['/\*\*/u', '/^[ \t]*(?:##+|-)[ \t]+/mu'], ['', ''], $text);
}
/**
 * Kmeny slova pro shovívavé hledání českých tvarů: slovo o 5 a více písmenech bez posledního 1 a 2 písmen
 * (nejméně 4 písmena) – „brigada“ → „brigad“, „briga“; „dvere“ → „dver“. Hledají se jen na začátku slova.
 */
function search_stems(string $term): array
{
    $out = [];
    $len = mb_strlen($term);
    for ($cut = 1; $cut <= 2 && $len >= 5 && $len - $cut >= 4; $cut++) {
        $out[] = mb_substr($term, 0, $len - $cut);
    }
    return $out;
}
/** Úryvek kolem prvního nálezu se zvýrazněnými slovy (HTML, už ošetřené). */
function search_snippet(string $text, array $terms, int $len = 180): string
{
    $text = trim(preg_replace('/\s+/u', ' ', search_plain($text)));
    if ($text === '') {
        return '';
    }
    $norm = search_norm($text);
    $pos = null;
    foreach ($terms as $t) {
        $p = mb_strpos($norm, $t);
        if ($p !== false && ($pos === null || $p < $pos)) {
            $pos = $p;
        }
    }
    $start = $pos === null ? 0 : max(0, $pos - 60);
    $piece = mb_substr($text, $start, $len);
    $pieceNorm = mb_substr($norm, $start, $len);
    // Zvýraznění: najdi výskyty v normalizovaném úryvku a obal odpovídající místa původního textu.
    $marks = [];
    foreach ($terms as $t) {
        $o = 0;
        while (($p = mb_strpos($pieceNorm, $t, $o)) !== false) {
            $marks[$p] = max($marks[$p] ?? 0, mb_strlen($t));
            $o = $p + 1;
        }
    }
    ksort($marks);
    $out = '';
    $i = 0;
    foreach ($marks as $p => $l) {
        if ($p < $i) {
            continue;
        }
        $out .= e(mb_substr($piece, $i, $p - $i)) . '<mark>' . e(mb_substr($piece, $p, $l)) . '</mark>';
        $i = $p + $l;
    }
    $out .= e(mb_substr($piece, $i));
    return ($start > 0 ? '…' : '') . $out . ($start + $len < mb_strlen($text) ? '…' : '');
}

// ---------- Text z dokumentů ----------

/** Vytáhne text z nahraného souboru (PDF, DOCX, ODT, XLSX, ODS). Nikdy nevyhodí výjimku. */
function doc_text_extract(string $path, string $ext): string
{
    try {
        $ext = strtolower($ext);
        if (!is_file($path)) {
            return '';
        }
        $xml = fn(string $zipPath, string $inner) => class_exists('ZipArchive') && ($z = new ZipArchive())->open($zipPath) === true ? (string) $z->getFromName($inner) : '';
        $t = match ($ext) {
            'pdf' => pdf_text($path),
            'docx' => strip_tags(str_replace(['</w:p>', '<w:tab/>', '<w:br/>'], ["\n", ' ', "\n"], $xml($path, 'word/document.xml'))),
            'odt', 'ods' => strip_tags(str_replace(['</text:p>', '<text:tab/>', '</table:table-cell>'], ["\n", ' ', ' '], $xml($path, 'content.xml'))),
            'xlsx' => strip_tags(str_replace('</si>', "\n", $xml($path, 'xl/sharedStrings.xml'))),
            'txt' => (string) file_get_contents($path),
            default => '',
        };
        // Sken bez textové vrstvy (PDF ze skeneru) nebo fotka dokumentu: rozpoznání textu programem tesseract, má-li ho server.
        if ((in_array($ext, ['jpg', 'jpeg', 'png'], true) || ($ext === 'pdf' && mb_strlen(trim($t)) < 30)) && ocr_tools()['tesseract'] !== '') {
            $t = trim($t . "\n" . ocr_text($path, $ext));
        }
        $t = html_entity_decode($t, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $t = mb_convert_encoding($t, 'UTF-8', 'UTF-8');
        return mb_substr(trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', preg_replace('/\R{3,}/u', "\n\n", $t))), 0, 200000);
    } catch (Throwable $e) {
        return '';
    }
}
/** Programy pro rozpoznání textu (OCR) na serveru: ['tesseract' => cesta|'' , 'pdftoppm' => cesta|'']. */
function ocr_tools(): array
{
    static $t = null;
    if ($t !== null) {
        return $t;
    }
    $find = function (string $bin): string {
        if (!function_exists('shell_exec') || getenv('SVJ_OCR_OFF') === '1') {
            return '';
        }
        foreach (['/usr/bin/', '/usr/local/bin/', '/opt/homebrew/bin/'] as $dir) {
            if (is_executable($dir . $bin)) {
                return $dir . $bin;
            }
        }
        return '';
    };
    return $t = ['tesseract' => $find('tesseract'), 'pdftoppm' => $find('pdftoppm')];
}
/** Rozpoznaný text skenu (čeština a angličtina); PDF nejvýš prvních 20 stran. Bez programů prázdný text. */
function ocr_text(string $path, string $ext): string
{
    $tools = ocr_tools();
    if ($tools['tesseract'] === '') {
        return '';
    }
    $run = fn(string $img) => (string) @shell_exec(escapeshellarg($tools['tesseract']) . ' ' . escapeshellarg($img) . ' - -l ces+eng 2>/dev/null');
    if ($ext !== 'pdf') {
        return $run($path);
    }
    if ($tools['pdftoppm'] === '') {
        return '';
    }
    $dir = sys_get_temp_dir() . '/svj-ocr-' . bin2hex(random_bytes(6));
    @mkdir($dir, 0700);
    @shell_exec(escapeshellarg($tools['pdftoppm']) . ' -r 200 -gray -png -f 1 -l 20 ' . escapeshellarg($path) . ' ' . escapeshellarg($dir . '/s') . ' 2>/dev/null');
    $out = '';
    foreach (glob($dir . '/s*.png') ?: [] as $img) {
        $out .= $run($img) . "\n";
        @unlink($img);
    }
    @rmdir($dir);
    return $out;
}
/** Text z PDF: program pdftotext, pokud ho server má; jinak vlastní čtení (běžná PDF z Wordu, tiskáren a prohlížečů). */
function pdf_text(string $path): string
{
    if (getenv('SVJ_PDF_BUILTIN') !== '1' && function_exists('shell_exec') && is_executable('/usr/bin/pdftotext')) {
        $t = (string) @shell_exec('/usr/bin/pdftotext -q -enc UTF-8 ' . escapeshellarg($path) . ' - 2>/dev/null');
        if (trim($t) !== '') {
            return $t;
        }
    }
    return pdf_text_builtin((string) file_get_contents($path));
}
/** Jednoduché čtení textu z PDF bez knihoven: rozbalí proudy, načte převodní tabulky písem (ToUnicode) a sebere texty. */
function pdf_text_builtin(string $pdf): string
{
    if (!str_starts_with($pdf, '%PDF')) {
        return '';
    }
    $objects = [];
    if (preg_match_all('/(\d+)\s+0\s+obj(.*?)endobj/s', $pdf, $m, PREG_SET_ORDER)) {
        foreach ($m as $o) {
            $objects[(int) $o[1]] = $o[2];
        }
    }
    $stream = function (string $obj): ?string {
        if (!preg_match('/stream\r?\n(.*?)\r?\n?endstream\s*$/s', $obj, $s)) {   // někdy bez konce řádku před endstream
            return null;
        }
        $data = $s[1];
        // Filtry v pořadí, jak jsou uvedené (např. [/ASCII85Decode /FlateDecode]); neznámý filtr = proud nepřečteme.
        $filters = [];
        if (preg_match('/\/Filter\s*\[([^\]]*)\]/', $obj, $fl)) {
            preg_match_all('/\/(\w+)/', $fl[1], $fn);
            $filters = $fn[1];
        } elseif (preg_match('/\/Filter\s*\/(\w+)/', $obj, $fl)) {
            $filters = [$fl[1]];
        }
        foreach ($filters as $f) {
            $data = match ($f) {
                'FlateDecode', 'Fl' => (($d = @gzuncompress($data)) !== false ? $d : @gzinflate(substr($data, 2))),
                'ASCII85Decode', 'A85' => pdf_ascii85($data),
                'ASCIIHexDecode', 'AHx' => @hex2bin((fn($h) => strlen($h) % 2 ? $h . '0' : $h)(preg_replace('/[^0-9A-Fa-f]/', '', explode('>', $data)[0]))),
                default => false,
            };
            if ($data === false || $data === null) {
                return null;
            }
        }
        return $data;
    };
    // Objekty uložené v objektových proudech (/Type /ObjStm, PDF 1.5+) – typicky písma a jejich převodní tabulky.
    foreach ($objects as $obj) {
        if (!preg_match('/\/Type\s*\/ObjStm/', $obj) || !preg_match('/\/First\s+(\d+)/', $obj, $fm) || ($data = $stream($obj)) === null) {
            continue;
        }
        $first = (int) $fm[1];
        preg_match_all('/(\d+)\s+(\d+)/', substr($data, 0, $first), $hp, PREG_SET_ORDER);
        foreach ($hp as $i => [, $on, $off]) {
            $end = isset($hp[$i + 1]) ? $first + (int) $hp[$i + 1][2] : strlen($data);
            $objects[(int) $on] ??= substr($data, $first + (int) $off, max(0, $end - $first - (int) $off));
        }
    }
    // Převodní tabulky písem: ToUnicode CMap (kódy znaků → Unicode).
    $cmaps = [];
    foreach ($objects as $num => $obj) {
        if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $obj, $tu) && isset($objects[(int) $tu[1]])) {
            $data = $stream($objects[(int) $tu[1]]);
            if ($data === null) {
                continue;
            }
            $map = [];
            if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $data, $bc)) {
                foreach ($bc[1] as $block) {
                    preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER);
                    foreach ($pairs as $p) {
                        $map[strtolower($p[1])] = mb_convert_encoding((string) hex2bin(strlen($p[2]) % 2 ? '0' . $p[2] : $p[2]), 'UTF-8', 'UTF-16BE');
                    }
                }
            }
            if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $data, $br)) {
                foreach ($br[1] as $block) {
                    // Rozsah se seznamem cílů: <019A> <019B> [<0074> <0165>] – Word (Calibri) tak zapisuje třeba „t“ a „ť“
                    // (12/2026: ze stanov zmizela všechna „t“ a některá velká písmena).
                    preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\[((?:\s*<[0-9A-Fa-f]*>)*)\s*\]/', $block, $arr, PREG_SET_ORDER);
                    foreach ($arr as $r) {
                        preg_match_all('/<([0-9A-Fa-f]*)>/', $r[3], $dsts);
                        $lo = hexdec($r[1]);
                        foreach ($dsts[1] as $i => $dst) {
                            if ($i > hexdec($r[2]) - $lo || $dst === '') {
                                break;
                            }
                            $map[str_pad(dechex($lo + $i), strlen($r[1]), '0', STR_PAD_LEFT)] = mb_convert_encoding((string) hex2bin(strlen($dst) % 2 ? '0' . $dst : $dst), 'UTF-8', 'UTF-16BE');
                        }
                    }
                    preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $ranges, PREG_SET_ORDER);
                    foreach ($ranges as $r) {
                        $lo = hexdec($r[1]);
                        $hi = hexdec($r[2]);
                        $dst = hexdec($r[3]);
                        for ($c = $lo; $c <= $hi && $c - $lo < 2000; $c++) {
                            $map[str_pad(dechex($c), strlen($r[1]), '0', STR_PAD_LEFT)] = mb_convert_encoding(pack('n', $dst + $c - $lo), 'UTF-8', 'UTF-16BE');
                        }
                    }
                }
            }
            if ($map) {
                $cmaps[$num] = $map;
            }
        }
    }
    // Písma bez ToUnicode s vlastním kódováním (/Encoding … /Differences [kód /název_znaku …]) – typicky české znaky
    // přemapované na jiné bajty (11/2026: oznámení distributora se četlo jako „z±kona“). Základ WinAnsi, rozdíly podle názvů znaků.
    foreach ($objects as $num => $obj) {
        if (isset($cmaps[$num]) || !preg_match('/\/Type\s*\/Font/', $obj)) {
            continue;
        }
        $enc = $obj;
        if (preg_match('/\/Encoding\s+(\d+)\s+0\s+R/', $obj, $er) && isset($objects[(int) $er[1]])) {
            $enc = $objects[(int) $er[1]];
        }
        if (!preg_match('/\/Differences\s*\[(.*?)\]/s', $enc, $dm)) {
            continue;
        }
        $map = [];
        for ($c = 32; $c < 256; $c++) {
            $map[sprintf('%02x', $c)] = mb_convert_encoding(chr($c), 'UTF-8', 'Windows-1252');
        }
        $code = 0;
        foreach (preg_split('/(?=\/)|\s+/', trim($dm[1]), -1, PREG_SPLIT_NO_EMPTY) as $tok) {
            if (ctype_digit($tok)) {
                $code = (int) $tok;
            } elseif ($tok[0] === '/') {
                $ch = pdf_glyph_char(substr($tok, 1));
                if ($ch !== null && $code < 256) {
                    $map[sprintf('%02x', $code)] = $ch;
                }
                $code++;
            }
        }
        $cmaps[$num] = $map;
    }
    // Názvy písem v jednotlivých stránkách → převodní tabulka.
    $fontMap = [];
    foreach ($objects as $num => $obj) {
        // Slovník písem přímo ve zdrojích stránky, nebo odkazem (/Font 13 0 R – LibreOffice a jiné).
        $fdict = preg_match('/\/Font\s*<<(.*?)>>/s', $obj, $fd) ? $fd[1]
            : (preg_match('/\/Font\s+(\d+)\s+0\s+R/', $obj, $fi) && isset($objects[(int) $fi[1]]) && !preg_match('/\/Type\s*\/Font\b/', $objects[(int) $fi[1]]) ? $objects[(int) $fi[1]] : null);
        if ($fdict !== null) {
            preg_match_all('/\/([A-Za-z0-9_.+-]+)\s+(\d+)\s+0\s+R/', $fdict, $fr, PREG_SET_ORDER);
            foreach ($fr as $f) {
                if (isset($cmaps[(int) $f[2]])) {
                    $fontMap[$f[1]] = $cmaps[(int) $f[2]];
                }
            }
        }
    }
    $decodeLiteral = fn(string $s) => preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', fn($x) => match ($x[1]) {
        'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\', default => chr(octdec($x[1])) }, $s);
    // Obsah stránky bývá rozdělený do více proudů (/Contents [965 0 R 966 0 R …] – Word): čte se jako jeden celek,
    // jinak se na hranici ztratí nastavené písmo i rozdělené řádky (12/2026: ze stanov zmizely celé věty).
    // Pořadí stránek podle stromu /Pages /Kids (u PDF pro web je první stránka uložená až na konci souboru).
    $order = [];
    $walk = function (int $n, int $depth) use (&$walk, &$order, $objects): void {
        $o = $objects[$n] ?? '';
        if ($depth > 30 || isset($order[$n])) {
            return;
        }
        if (preg_match('/\/Kids\s*\[([^\]]*)\]/', $o, $km)) {
            preg_match_all('/(\d+)\s+0\s+R/', $km[1], $kids);
            foreach ($kids[1] as $k) {
                $walk((int) $k, $depth + 1);
            }
        } elseif (preg_match('/\/Type\s*\/Page\b/', $o)) {
            $order[$n] = count($order);
        }
    };
    foreach ($objects as $num => $obj) {
        if (preg_match('/\/Type\s*\/Catalog\b/', $obj) && preg_match('/\/Pages\s+(\d+)\s+0\s+R/', $obj, $pr)) {
            $walk((int) $pr[1], 0);
            break;
        }
    }
    $chunks = [];
    $used = [];
    foreach ($objects as $pnum => $obj) {
        if (!preg_match('/\/Type\s*\/Page\b/', $obj) || !preg_match('/\/Contents\s*(\[[^\]]*\]|\d+\s+0\s+R)/', $obj, $cm)) {
            continue;
        }
        preg_match_all('/(\d+)\s+0\s+R/', $cm[1], $refs);
        $page = [];
        foreach ($refs[1] as $r) {
            if (isset($objects[(int) $r]) && ($d = $stream($objects[(int) $r])) !== null) {
                $page[] = $d;
                $used[(int) $r] = true;
            }
        }
        if ($page) {
            $chunks[isset($order[$pnum]) ? $order[$pnum] : 100000 + (int) $refs[1][0]] = implode("\n", $page);
        }
    }
    ksort($chunks);
    foreach ($objects as $num => $obj) {   // proudy mimo stránky (formuláře, starší PDF bez /Contents u stránky)
        if (isset($used[$num]) || str_contains($obj, '/ToUnicode') || preg_match('/\/(Subtype\s*\/(Image|XML)|Type\s*\/(XRef|ObjStm|Metadata))/', $obj)) {
            continue;
        }
        if (($d = $stream($obj)) !== null && str_contains($d, 'BT')) {
            $chunks['o' . $num] = $d;
        }
    }
    $out = '';
    foreach ($chunks as $data) {
        if (!str_contains($data, 'BT')) {
            continue;
        }
        $font = null;
        preg_match_all('/\/([A-Za-z0-9_.+-]+)\s+[\d.]+\s+Tf|\[((?:\\\\.|[^\]])*)\]\s*TJ|\(((?:\\\\.|[^\\\\)])*)\)\s*(?:Tj|\'|")|<([0-9A-Fa-f\s]+)>\s*Tj|(ET|T\*|Td|TD)/s', $data, $ops, PREG_SET_ORDER);
        foreach ($ops as $op) {
            if (($op[1] ?? '') !== '') {
                $font = $fontMap[$op[1]] ?? null;
                continue;
            }
            if (($op[5] ?? '') !== '') {
                $out .= $op[5] === 'ET' ? "\n" : ' ';
                continue;
            }
            $parts = [];
            if (($op[2] ?? '') !== '') {
                preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)|<([0-9A-Fa-f\s]+)>|(-?\d+(?:\.\d+)?)/s', $op[2], $items, PREG_SET_ORDER);
                foreach ($items as $it) {
                    if (($it[3] ?? '') !== '') {
                        if ((float) $it[3] < -200) {
                            $parts[] = [' ', 'raw'];   // velká mezera mezi slovy
                        }
                    } elseif (($it[2] ?? '') !== '') {
                        $parts[] = [preg_replace('/\s+/', '', $it[2]), 'hex'];
                    } else {
                        $parts[] = [$decodeLiteral($it[1]), 'lit'];
                    }
                }
            } elseif (($op[3] ?? '') !== '') {
                $parts[] = [$decodeLiteral($op[3]), 'lit'];
            } elseif (($op[4] ?? '') !== '') {
                $parts[] = [preg_replace('/\s+/', '', $op[4]), 'hex'];
            }
            foreach ($parts as [$s, $kind]) {
                if ($kind === 'raw') {
                    $out .= $s;
                    continue;
                }
                $bytes = $kind === 'hex' ? (string) hex2bin(strlen($s) % 2 ? $s . '0' : $s) : $s;
                if ($font) {
                    $w = strlen((string) array_key_first($font)) / 2;   // délka kódu v bajtech (1 nebo 2)
                    $w = $w >= 2 ? 2 : 1;
                    for ($i = 0; $i < strlen($bytes); $i += $w) {
                        $out .= $font[bin2hex(substr($bytes, $i, $w))] ?? '';
                    }
                } else {
                    $out .= mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
                }
            }
        }
    }
    return pdf_text_sane($out);
}
/** ASCII85 (Adobe) → bajty. */
function pdf_ascii85(string $s): string|false
{
    $s = preg_replace('/\s+/', '', $s);
    if (str_starts_with($s, '<~')) {
        $s = substr($s, 2);
    }
    $s = explode('~>', $s)[0];
    $out = '';
    $chunk = [];
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $c = $s[$i];
        if ($c === 'z' && !$chunk) {
            $out .= "\0\0\0\0";
            continue;
        }
        $v = ord($c) - 33;
        if ($v < 0 || $v > 84) {
            return false;
        }
        $chunk[] = $v;
        if (count($chunk) === 5) {
            $num = 0;
            foreach ($chunk as $d) {
                $num = $num * 85 + $d;
            }
            $out .= pack('N', $num);
            $chunk = [];
        }
    }
    if ($chunk) {
        $pad = 5 - count($chunk);
        $chunk = array_merge($chunk, array_fill(0, $pad, 84));
        $num = 0;
        foreach ($chunk as $d) {
            $num = $num * 85 + $d;
        }
        $out .= substr(pack('N', $num), 0, 4 - $pad);
    }
    return $out;
}
/**
 * Pojistka: řádky, které po přečtení vypadají jako nesmysl (písmo, jehož kódování neznáme), do vyhledávání nepatří –
 * výsledek by ukazoval rozsypané znaky. Nesmysl = převažují jednoznakové „slova“ nebo neobvyklé symboly.
 */
function pdf_text_sane(string $text): string
{
    $keep = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $tokens = preg_split('/\s+/u', trim($line), -1, PREG_SPLIT_NO_EMPTY);
        if (count($tokens) >= 5) {
            // Jednopísmenná česká slova (v, s, k, z, o, u, a, i), čísla a § nejsou známka rozsypaného textu (12/2026: ze stanov
            // zmizel řádek „o v souladu s § 9 odst. 4 zákona…“).
            $single = count(array_filter($tokens, fn($t) => mb_strlen($t) === 1 && !preg_match('/^[vskzouaiVSKZOUAI§\d]$/u', $t)));
            $chars = preg_replace('/\s+/u', '', $line);
            $odd = preg_match_all('/[^\p{L}\p{N}.,;:!?()\[\]\-–—„“”"\'\/%§&@+=*°€$#…]/u', $chars);
            if ($single / count($tokens) > 0.45 || $odd / max(1, mb_strlen($chars)) > 0.2) {
                continue;
            }
        }
        $keep[] = $line;
    }
    return implode("\n", $keep);
}
/** Znak podle názvu glyfu PDF (Adobe Glyph List – podmnožina pro češtinu a slovenštinu, uniXXXX, písmena a číslice). */
function pdf_glyph_char(string $name): ?string
{
    static $agl = ['space' => ' ', 'aacute' => 'á', 'Aacute' => 'Á', 'ccaron' => 'č', 'Ccaron' => 'Č', 'dcaron' => 'ď', 'Dcaron' => 'Ď', 'eacute' => 'é', 'Eacute' => 'É',
        'ecaron' => 'ě', 'Ecaron' => 'Ě', 'iacute' => 'í', 'Iacute' => 'Í', 'ncaron' => 'ň', 'Ncaron' => 'Ň', 'oacute' => 'ó', 'Oacute' => 'Ó', 'rcaron' => 'ř', 'Rcaron' => 'Ř',
        'scaron' => 'š', 'Scaron' => 'Š', 'tcaron' => 'ť', 'Tcaron' => 'Ť', 'uacute' => 'ú', 'Uacute' => 'Ú', 'uring' => 'ů', 'Uring' => 'Ů', 'yacute' => 'ý', 'Yacute' => 'Ý',
        'zcaron' => 'ž', 'Zcaron' => 'Ž', 'lacute' => 'ĺ', 'Lacute' => 'Ĺ', 'lcaron' => 'ľ', 'Lcaron' => 'Ľ', 'racute' => 'ŕ', 'Racute' => 'Ŕ', 'adieresis' => 'ä', 'Adieresis' => 'Ä',
        'ocircumflex' => 'ô', 'Ocircumflex' => 'Ô', 'odieresis' => 'ö', 'udieresis' => 'ü', 'section' => '§', 'endash' => '–', 'emdash' => '—', 'quotedblbase' => '„', 'quotedblleft' => '“',
        'quotedblright' => '”', 'quoteright' => '’', 'quoteleft' => '‘', 'bullet' => '•', 'degree' => '°', 'period' => '.', 'comma' => ',', 'colon' => ':', 'semicolon' => ';',
        'hyphen' => '-', 'slash' => '/', 'parenleft' => '(', 'parenright' => ')', 'percent' => '%', 'quotesingle' => "'", 'quotedbl' => '"', 'exclam' => '!', 'question' => '?',
        'at' => '@', 'ampersand' => '&', 'plus' => '+', 'equal' => '=', 'underscore' => '_', 'nbspace' => ' ', 'uni00A0' => ' ', 'ellipsis' => '…', 'multiply' => '×', 'Euro' => '€',
        'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9'];
    if (isset($agl[$name])) {
        return $agl[$name];
    }
    if (preg_match('/^[A-Za-z]$/', $name)) {
        return $name;
    }
    if (preg_match('/^(?:uni|u)([0-9A-Fa-f]{4,6})$/', $name, $m)) {
        return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: null;
    }
    return null;
}
/** Doplní text u dokumentů, které ho ještě nemají (postupně, aby se stránka nezdržela). */
const PDF_TEXT_VERSION = '4';   // 2 = /Differences; 3 = písma odkazem, objektové proudy, ASCII85, bez nesmyslných řádků; 4 = bfrange se seznamem, obsah stránky z více proudů, pořadí stránek, česká jednopísmenná slova; při zvýšení se PDF přečtou znovu
function search_index_pending(int $limit = 15, float $seconds = 4.0): int
{
    // Verze čtení PDF a dostupnost OCR: když se změní (nová oprava, server dostal tesseract), PDF a obrázky se přečtou znovu.
    $ver = PDF_TEXT_VERSION . (ocr_tools()['tesseract'] !== '' ? '+ocr' : '');
    if (setting('pdf_text_v') !== $ver) {
        scan_ready();   // text, který přečetl prohlížeč (app/ext/skeny_lib.php), zůstává – server by ho znovu nezískal
        q("UPDATE documents SET content = NULL WHERE id NOT IN (SELECT document_id FROM doc_scans WHERE file_key = documents.filename) AND filename IS NOT NULL AND filename <> '' AND (lower(original_name) LIKE '%.pdf' OR lower(filename) LIKE '%.pdf'"
            . (str_ends_with($ver, '+ocr') ? " OR lower(filename) LIKE '%.jpg' OR lower(filename) LIKE '%.jpeg' OR lower(filename) LIKE '%.png'" : '') . ')');
        q('DELETE FROM settings WHERE `key` = ?', ['pdf_text_v']);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['pdf_text_v', $ver]);
        setting('__reset');
    }
    $start = microtime(true);
    $n = 0;
    foreach (all("SELECT id, filename, original_name FROM documents WHERE content IS NULL AND filename IS NOT NULL AND filename <> '' LIMIT " . (int) $limit) as $d) {
        $ext = strtolower(pathinfo($d['original_name'] ?: $d['filename'], PATHINFO_EXTENSION));
        $text = preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $d['filename']) ? doc_text_extract(UPLOAD_DIR . '/' . $d['filename'], $ext) : '';
        q('UPDATE documents SET content = ? WHERE id = ?', [$text, $d['id']]);
        $n++;
        if (microtime(true) - $start > $seconds) {
            break;
        }
    }
    return $n;
}

// ---------- Hledání ----------

/**
 * Výsledky po skupinách: [klíč => [název skupiny, [[nadpis, adresa, úryvek HTML, meta, skóre], …]]].
 * Prohledává jen to, co aktuální návštěvník smí vidět.
 */
function site_search(string $q, ?array &$used = null): array
{
    $terms = $used = search_terms($q);
    if (!$terms) {
        return [];
    }
    // Nejdřív přesně (bez háčků a čárek). Slovo, které se takhle nenašlo nikde, se zkusí znovu podle kmene
    // („brigada“ najde „brigádu“, „dvere“ najde „dveří“); slova s přesným nálezem zůstávají přesná.
    $seen = [];
    $groups = site_search_pass(array_fill_keys($terms, []), $terms, $seen);
    $loose = [];
    foreach ($terms as $t) {
        $loose[$t] = empty($seen[$t]) ? search_stems($t) : [];
    }
    if (array_filter($loose)) {
        $used = array_values(array_unique(array_merge($terms, ...array_values($loose))));
        $groups = site_search_pass($loose, $used, $seen);
    }
    return $groups;
}
/**
 * Jeden průchod hledáním. $terms: slovo => kmeny, které se smějí použít místo něj (prázdné = jen přesně);
 * $mark: slova ke zvýraznění v úryvcích; $seen: která slova se aspoň někde našla přesně.
 */
function site_search_pass(array $terms, array $mark, array &$seen): array
{
    $u = user();
    $admin = $u && is_admin();
    $hit = function (array $fields) use ($terms, &$seen): ?int {
        $score = 0;
        $all = true;
        $norm = array_map(fn($f) => search_norm((string) $f), $fields);
        foreach ($terms as $t => $stems) {
            $t = (string) $t;
            $found = false;
            foreach ($norm as $i => $f) {
                $c = mb_substr_count($f, $t);
                if ($c) {
                    $found = $seen[$t] = true;
                    $score += ($i === 0 ? 10 * $c : $c) * 10;   // nadpis váží víc; přesný nález víc než nález podle kmene
                } elseif ($stems && ($c = (int) preg_match_all('/(?<![\p{L}\p{N}])(?:' . implode('|', array_map(fn($x) => preg_quote($x, '/'), $stems)) . ')/u', $f))) {
                    $found = true;
                    $score += $i === 0 ? 10 * $c : $c;
                }
            }
            $all = $all && $found;   // musí se najít všechna slova (dál se jen zaznamenává, co se našlo přesně)
        }
        return $all ? $score : null;
    };
    $terms = $mark;   // dál jen pro úryvky
    $groups = [];
    $add = function (string $key, string $label, array $rows) use (&$groups) {
        if ($rows) {
            usort($rows, fn($a, $b) => $b[4] <=> $a[4]);
            $groups[$key] = [$label, array_slice($rows, 0, 30), count($rows)];
        }
    };
    // Správce: stránky administrace (i podle slov z ADMIN_SEARCH_WORDS a názvu spojené položky) a články nápovědy – nahoře.
    if ($admin) {
        $rows = [];
        foreach (admin_search_pages() as $href => [$label, $words]) {
            if (($s = $hit([$label, $words])) !== null) {
                $rows[] = [$label, $href, '', 'Administrace', $s + 100];
            }
        }
        $add('administrace', 'Stránky administrace', $rows);
        if (defined('HELP') && function_exists('help_visible')) {
            $rows = [];
            foreach (HELP as $slug => $h) {
                if (help_visible($slug) && ($s = $hit([$h[0], $h[1]])) !== null) {
                    $rows[] = [$h[0], '/admin/napoveda/' . $slug, $h[1], 'Nápověda', $s];
                }
            }
            $add('napoveda', 'Nápověda', $rows);
        }
    }
    if (feature_on('aktuality')) {
        $rows = [];
        foreach (all('SELECT id, title, body, published_at FROM posts WHERE ' . vis_sql() . " AND published_at <= date('now','localtime')") as $r) {
            if (($s = $hit([$r['title'], $r['body']])) !== null) {
                $rows[] = [$r['title'], '/aktuality/' . $r['id'], search_snippet($r['body'], $terms), cz_date($r['published_at']), $s];
            }
        }
        $add('aktuality', 'Aktuality', $rows);
    }
    if (feature_on('dokumenty')) {
        search_index_pending(10, 3.0);
        $rows = [];
        foreach (all('SELECT id, title, category, original_name, doc_date, content FROM documents WHERE ' . doc_scope_sql('', true)) as $r) {
            if (($s = $hit([$r['title'], $r['original_name'] . ' ' . (CATEGORIES[$r['category']] ?? ''), (string) $r['content']])) !== null) {
                $rows[] = [$r['title'], '/soubor/' . $r['id'], search_snippet((string) $r['content'] !== '' ? (string) $r['content'] : $r['original_name'], $terms),
                    trim((CATEGORIES[$r['category']] ?? '') . ($r['doc_date'] ? ' · ' . cz_date($r['doc_date']) : '')), $s];
            }
        }
        $add('dokumenty', 'Dokumenty', $rows);
    }
    if ($u && feature_on('terminy')) {
        $rows = [];
        foreach (all('SELECT id, title, event_date, event_time, place, note, program FROM events') as $r) {
            if (($s = $hit([$r['title'], $r['place'] . ' ' . $r['note'] . ' ' . $r['program']])) !== null) {
                $rows[] = [$r['title'], '/terminy/' . $r['id'], search_snippet(trim($r['note'] . ' ' . str_replace('**', '', $r['program'])) ?: $r['place'], $terms), cz_date($r['event_date'], true) . ($r['place'] ? ' · ' . $r['place'] : ''), $s];
            }
        }
        $add('terminy', 'Termíny', $rows);
    }
    if ($u && feature_on('diskuze')) {
        $rows = [];
        $blocked = moder_blocked_ids($u);   // příspěvky zablokovaných lidí hledání nevrací
        foreach (all('SELECT f.id, f.parent_id, f.author_id, f.title, f.body, f.created_at, p.title AS thread, p.author_id AS thread_author FROM forum_posts f LEFT JOIN forum_posts p ON p.id = f.parent_id') as $r) {
            if (in_array((int) $r['author_id'], $blocked, true) || in_array((int) $r['thread_author'], $blocked, true)) {
                continue;
            }
            $title = $r['parent_id'] ? 'Odpověď v diskuzi „' . $r['thread'] . '“' : $r['title'];
            if (($s = $hit([$r['parent_id'] ? '' : $r['title'], $r['body']])) !== null) {
                $rows[] = [$title, '/diskuze/' . ($r['parent_id'] ?: $r['id']), search_snippet($r['body'], $terms), cz_date($r['created_at']), $s];
            }
        }
        $add('diskuze', 'Diskuze', $rows);
    }
    if (feature_on('kontakty')) {
        $rows = [];
        foreach (array_merge(board_public_contacts(), all("SELECT * FROM contacts WHERE grp <> 'vybor'")) as $r) {   // výbor z účtů s funkcí, jen zveřejněné údaje
            if (($s = $hit([$r['name'], $r['role'] . ' ' . $r['note'] . ' ' . $r['phone'] . ' ' . $r['email']])) !== null) {
                $rows[] = [$r['name'], '/kontakty', search_snippet(trim($r['role'] . ' · ' . $r['phone'] . ' · ' . $r['note'], ' ·'), $terms), CONTACT_GROUPS[$r['grp']] ?? '', $s];
            }
        }
        $add('kontakty', 'Kontakty', $rows);
    }
    if ($u && feature_on('zavady')) {
        $rows = [];
        foreach (all('SELECT id, subject, location, body, status, created_at FROM tickets' . ($admin ? '' : ' WHERE user_id = ' . (int) $u['id'])) as $r) {
            if (($s = $hit([$r['subject'], $r['location'] . ' ' . $r['body']])) !== null) {
                $rows[] = [$r['subject'], $admin ? '/admin/zavady#z' . $r['id'] : '/zavady#z' . $r['id'], search_snippet($r['body'], $terms), (TICKET_STATUS[$r['status']] ?? '') . ' · ' . cz_date($r['created_at']), $s];
            }
        }
        $add('zavady', $admin ? 'Závady a požadavky' : 'Moje závady a požadavky', $rows);
    }
    // Hlasování a ankety: stejná pravidla jako na jejich stránkách (/hlasovani, /ankety) – jen přihlášení;
    // hlasování, které se teprve připravuje, vidí jen výbor; ankety jen zveřejněné (posledních 50 jako na stránce).
    if ($u && feature_on('hlasovani')) {
        $rows = [];
        foreach (all('SELECT * FROM polls') as $r) {
            $state = poll_state($r);
            if ($state === 'planned' && !$admin) {
                continue;
            }
            $items = implode(' · ', array_column(all('SELECT question FROM poll_items WHERE poll_id = ? ORDER BY sort, id', [$r['id']]), 'question'));
            if (($s = $hit([$r['title'], $r['body'] . ' ' . $items])) !== null) {
                $rows[] = [$r['title'], '/hlasovani/' . $r['id'], search_snippet(trim($r['body'] . ' ' . $items), $terms), POLL_STATES[$state] . ' · ' . cz_date($r['opens_at']) . ' – ' . cz_date($r['closes_at']), $s];
            }
        }
        $add('hlasovani', 'Hlasování', $rows);
    }
    if ($u && feature_on('ankety') && plan_state('ankety') !== 'available') {
        $rows = [];
        foreach (all('SELECT * FROM surveys WHERE published = 1 ORDER BY id DESC LIMIT 50') as $r) {
            $options = implode(' · ', array_column(all('SELECT label FROM survey_options WHERE survey_id = ? ORDER BY sort, id', [$r['id']]), 'label'));
            if (($s = $hit([$r['title'], $r['body'] . ' ' . $options])) !== null) {
                $rows[] = [$r['title'], '/ankety#a' . $r['id'], search_snippet(trim($r['body'] . ' ' . $options), $terms), (string) $r['closes_at'] !== '' ? 'do ' . cz_date($r['closes_at']) : '', $s];
            }
        }
        $add('ankety', 'Ankety', $rows);
    }
    if ($admin) {
        $rows = [];
        foreach (all('SELECT * FROM units') as $r) {
            if (($s = $hit([unit_name($r) . ' ' . $r['entrance'] . '/' . $r['number'], $r['owner_note'] . ' ' . ($r['note'] ?? '')])) !== null) {
                $rows[] = [unit_name($r), '/admin/jednotky/' . $r['id'], search_snippet($r['owner_note'], $terms), 'podíl ' . $r['share'], $s];
            }
        }
        $add('jednotky', 'Jednotky (jen pro správce)', $rows);
        $rows = [];
        foreach (all('SELECT u.id, u.name, u.email, u.phone, ' . units_sql('u') . ' units FROM users u WHERE u.active = 1') as $r) {
            if (($s = $hit([$r['name'], $r['email'] . ' ' . $r['phone'] . ' ' . $r['units']])) !== null) {
                $rows[] = [$r['name'], '/admin/uzivatele/' . $r['id'], search_snippet($r['email'] . ($r['phone'] ? ' · ' . $r['phone'] : ''), $terms), (string) $r['units'], $s];
            }
        }
        $add('ucty', 'Účty (jen pro správce)', $rows);
        $rows = [];
        foreach (all('SELECT * FROM suppliers') as $r) {
            $fields = array_values(array_filter($r, 'is_string'));
            if (($s = $hit([$r['name'] ?? '', implode(' ', $fields)])) !== null) {
                $rows[] = [(string) ($r['name'] ?? 'Dodavatel'), '/admin/dodavatele', search_snippet(implode(' · ', array_filter([$r['field'] ?? '', $r['phone'] ?? '', $r['email'] ?? '', $r['note'] ?? ''])), $terms), '', $s];
            }
        }
        $add('dodavatele', 'Dodavatelé (jen pro správce)', $rows);
    }
    return $groups;
}

/**
 * Údaj u výsledku hledání („Řeší se · 3. 12. 2026“, „Zápisy ze shromáždění · 1. 2. 2026“, „do 5. 1. 2027“) v jazyce stránky.
 * Skládá se z částí oddělených „ · “; celý řetězec ve slovníku není, proto se překládá po částech (stav, kategorie, „do {}“).
 * Části, které slovník nezná (datum, místo konání zadané výborem), zůstanou beze změny.
 */
function search_meta_i18n(string $meta, ?string $lang = null): string
{
    $lang ??= page_translatable() ? current_lang() : 'cs';
    if ($lang === 'cs' || $meta === '') {
        return $meta;
    }
    return implode(' · ', array_map(fn($part) => trim(t($part, $lang)), explode(' · ', $meta)));
}
/**
 * Části webu, které návštěvník právě vidí v menu: [[název, adresa], …]. Veřejné vždy, části pro obyvatele jen
 * přihlášenému; schované (Nastavení → Menu) a ty mimo edici domu vynechá – stejná pravidla jako menu v layout.php.
 */
function search_sections(): array
{
    $list = ['/aktuality' => 'Aktuality', '/dokumenty' => 'Dokumenty', '/kontakty' => 'Kontakty'];
    if (user()) {
        $list += ['/zavady' => 'Závady a požadavky', '/terminy' => 'Termíny', '/hlasovani' => 'Hlasování', '/ankety' => 'Ankety', '/platby' => 'Platby a zálohy',
            '/odecty' => 'Odečty měřidel', '/rezervace' => 'Rezervace', '/diskuze' => 'Diskuze', '/zpravy' => 'Zprávy', '/shromazdeni' => 'Shromáždění'];
        if (function_exists('ai_available') && ai_available()) {
            $list['/asistent'] = 'AI asistent';
        }
        foreach ((array) ($GLOBALS['EXT_RESIDENT_NAV'] ?? []) as $href => $item) {
            if (!isset($item[1]) || ($item[1])()) {
                $list[$href] = $item[0];
            }
        }
    }
    foreach (FEATURES as $key => [, $public]) {
        if (!feature_on($key) || (in_array($key, ['ankety', 'platby', 'rezervace'], true) && plan_state($key) === 'available')) {
            $list = array_diff_key($list, array_flip($public));
        }
    }
    $out = [];
    foreach ($list as $href => $label) {
        $out[] = [$label, $href];
    }
    return $out;
}
/**
 * Části webu, jejichž název odpovídá dotazu („rezervace“, „zavady“, „hlasování“) – pro odkaz „Přejít na: …“.
 * Každé slovo dotazu (nebo jeho kmen) musí být začátkem některého slova názvu.
 */
function search_section_matches(string $q): array
{
    $terms = array_values(array_filter(search_terms($q), fn($t) => mb_strlen($t) >= 3));
    if (!$terms) {
        return [];
    }
    $out = [];
    foreach (search_sections() as $sec) {
        $words = preg_split('/[^\p{L}\p{N}]+/u', search_norm($sec[0]), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($terms as $t) {
            $ok = false;
            foreach (array_merge([$t], search_stems($t)) as $form) {
                foreach ($words as $w) {
                    $ok = $ok || str_starts_with($w, $form);
                }
            }
            if (!$ok) {
                continue 2;
            }
        }
        $out[] = $sec;
    }
    return $out;
}
