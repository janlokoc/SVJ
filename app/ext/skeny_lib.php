<?php
declare(strict_types=1);

/*
 * Hledání v naskenovaných dokumentech (31. 12. 2026).
 *
 * Sdílený hosting neumí spouštět tesseract, proto text ze skenů a fotek rozpozná prohlížeč člena výboru (assets/skeny.js a
 * assets/vendor/cteni-skenu/): soubor si stáhne z webu domu, přečte ho u sebe a na server pošle jen text do documents.content.
 * Odtud ho bere hledání i AI pomocník. Nic se neposílá cizí službě a nic to nestojí.
 *
 * Tabulka doc_scans říká, u kterého souboru už čtení proběhlo (file_key = documents.filename). Nová verze dokumentu má jiný
 * soubor, takže se přečte znovu; fotka bez textu se podruhé nečte.
 */

const SCAN_EXT = ['pdf', 'jpg', 'jpeg', 'png'];
const SCAN_PAGES = 20;          // stejně jako ocr_text()
const SCAN_TEXT_MAX = 200000;   // stejně jako doc_text_extract()

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'scan_ready', 'tables' => ['doc_scans']];

function scan_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[pdo_key($pdo)])) {
        return;
    }
    $done[pdo_key($pdo)] = true;
    aif_create($pdo, 'doc_scans', ['document_id' => 'i', 'file_key' => 's', 'read_at' => 's'], 'document_id');
}
/** Podmínka pro dokumenty, ve kterých web nenašel text a prohlížeč je ještě nečetl. */
function scan_pending_sql(string $content): string
{
    $ext = implode(' OR ', array_map(fn($x) => "lower(d.filename) LIKE '%.$x'", SCAN_EXT));
    return "FROM documents d LEFT JOIN doc_scans s ON s.document_id = d.id WHERE d.filename IS NOT NULL AND d.filename <> '' AND ($ext) AND $content"
        . ' AND (s.document_id IS NULL OR s.file_key <> d.filename)';
}
/** Kolik dokumentů možná čeká na přečtení (i ty, ze kterých web text ještě nezkoušel vzít sám). */
function scan_pending_count(): int
{
    scan_ready();
    return (int) val('SELECT COUNT(*) ' . scan_pending_sql("(d.content IS NULL OR length(d.content) < 30)"));
}
/**
 * Fronta ke čtení, nejnovější první: [['id', 'title', 'file', 'ext']]. Nejdřív nechá web přečíst, co umí sám (PDF s textem).
 * $only = jen tento dokument.
 */
function scan_queue(int $only = 0, int $limit = 20): array
{
    scan_ready();
    if ($only) {
        $doc = one('SELECT * FROM documents WHERE id = ? AND content IS NULL', [$only]);
        if ($doc && $doc['filename']) {
            aidoc_text($doc);
        }
    } else {
        search_index_pending(20, 3.0);
    }
    $rows = all('SELECT d.id, d.title, d.filename ' . scan_pending_sql('d.content IS NOT NULL AND length(d.content) < 30') . ($only ? ' AND d.id = ' . $only : '') . ' ORDER BY d.id DESC LIMIT ' . $limit);
    return array_map(fn($r) => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'file' => (string) $r['filename'],
        'ext' => strtolower(pathinfo((string) $r['filename'], PATHINFO_EXTENSION))], $rows);
}
/**
 * Uloží text přečtený prohlížečem. Přijme ho jen u dokumentu, který na čtení opravdu čeká, a jen pro soubor, který se četl
 * ($file) – jinak by šlo přepsat text jiného dokumentu nebo novější verze. Vrací počet uložených znaků, nebo null.
 */
function scan_save(int $id, string $file, string $text): ?int
{
    scan_ready();
    $doc = one('SELECT d.* ' . scan_pending_sql('d.content IS NOT NULL AND length(d.content) < 30') . ' AND d.id = ?', [$id]);
    if (!$doc || !hash_equals((string) $doc['filename'], $file)) {
        return null;
    }
    $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', str_replace(["\r\n", "\r"], "\n", $text));   // bez řídicích znaků
    $text = pdf_text_sane($text);
    $text = trim((string) preg_replace(['/[ \t\x{00A0}]+/u', '/\n{3,}/u'], [' ', "\n\n"], $text));
    if (preg_match_all('/\p{L}{3,}/u', $text) < 3) {
        $text = '';   // fotka domu bez textu: pár náhodných písmen do hledání nepatří
    }
    $text = mb_substr(trim($doc['content'] . "\n" . $text), 0, SCAN_TEXT_MAX);
    q('UPDATE documents SET content = ? WHERE id = ? AND filename = ?', [$text, $id, $file]);
    q('DELETE FROM doc_scans WHERE document_id = ?', [$id]);
    q('INSERT INTO doc_scans (document_id, file_key, read_at) VALUES (?,?,?)', [$id, $file, date('Y-m-d H:i:s')]);
    if (mb_strlen($text) >= 30) {
        aidoc_ready();
        q("DELETE FROM docai_results WHERE document_id = ? AND status = 'notext'", [$id]);   // AI teď má co číst
    }
    return mb_strlen($text);
}
/** Stránka, na které se skeny čtou, smí spustit WebAssembly (jen vlastní soubory, žádné eval). */
function scan_csp(): void
{
    foreach (headers_list() as $h) {
        if (stripos($h, 'Content-Security-Policy:') === 0) {
            header(str_replace("script-src 'self'", "script-src 'self' 'wasm-unsafe-eval'", $h));
        }
    }
}
