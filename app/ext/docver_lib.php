<?php
declare(strict_types=1);

/*
 * Verze dokumentů (11/2026, všechny edice): u dokumentu jde nahrát novou verzi souboru. Nový soubor nahradí aktuální
 * (tabulka documents – veřejný seznam, hledání i AI asistent tak pracují jen s aktuální verzí), předchozí soubory
 * zůstanou v historii (doc_versions) s datem, autorem a poznámkou ke změně.
 *
 * - Historii vidí správci a kontrolní komise; obyvatelům jen tehdy, když správce u dokumentu zapne „ukázat starší
 *   verze obyvatelům“ (a dokument smějí otevřít).
 * - Soubory historie leží ve stejné složce jako ostatní nahrané soubory, takže se počítají do úložiště edice
 *   (plan_storage_mb) a nová verze projde stejnou kontrolou limitu i typu souboru (store_upload → upload_check).
 * - doc_version_info: údaje o aktuální verzi (kdy, kdo, poznámka) a volba pro obyvatele.
 */

/** Tabulky modulu (jednou za požadavek a databázi). */
function docver_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    // uploaded_*: kdy a kdo tuto verzi nahrál (když byla aktuální), archived_at: kdy ji nahradila novější.
    $pdo->exec("CREATE TABLE IF NOT EXISTS doc_versions ($id, document_id $int, filename {$s(80)}, original_name {$s(255)}, size $int, note {$s(500)}, uploaded_at {$s(19)}, uploaded_by {$s(150)}, archived_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS doc_version_info (document_id INT NOT NULL PRIMARY KEY, note {$s(500)}, uploaded_at {$s(19)}, uploaded_by {$s(150)}, show_old $int)$end");
}

/** Údaje o aktuální verzi dokumentu: ['note', 'uploaded_at', 'uploaded_by', 'show_old']. */
function docver_info(array $doc): array
{
    docver_ready();
    $i = one('SELECT * FROM doc_version_info WHERE document_id = ?', [(int) $doc['id']]);
    return [
        'note' => (string) ($i['note'] ?? ''),
        'uploaded_at' => (string) (($i['uploaded_at'] ?? '') ?: ($doc['created_at'] ?? '')),
        'uploaded_by' => (string) ($i['uploaded_by'] ?? ''),
        'show_old' => (int) ($i['show_old'] ?? 0) === 1,
    ];
}
function docver_info_save(int $docId, array $fields): void
{
    docver_ready();
    $cur = one('SELECT * FROM doc_version_info WHERE document_id = ?', [$docId]);
    $row = array_merge(['note' => '', 'uploaded_at' => '', 'uploaded_by' => '', 'show_old' => 0], $cur ?: [], $fields);
    q('DELETE FROM doc_version_info WHERE document_id = ?', [$docId]);
    q('INSERT INTO doc_version_info (document_id, note, uploaded_at, uploaded_by, show_old) VALUES (?,?,?,?,?)',
        [$docId, mb_substr((string) $row['note'], 0, 500), (string) $row['uploaded_at'], mb_substr((string) $row['uploaded_by'], 0, 150), (int) $row['show_old'] ? 1 : 0]);
}

/** Starší verze dokumentu, nejnovější první. */
function docver_list(int $docId): array
{
    docver_ready();
    return all('SELECT * FROM doc_versions WHERE document_id = ? ORDER BY id DESC', [$docId]);
}
/** Počet starších verzí u každého dokumentu: [document_id => n]. */
function docver_counts(): array
{
    docver_ready();
    return array_map('intval', array_column(all('SELECT document_id, COUNT(*) AS n FROM doc_versions GROUP BY document_id'), 'n', 'document_id'));
}

/**
 * Nová verze: $up = [uložený soubor, původní název, velikost] (výsledek store_upload / store_file_data).
 * Dosavadní soubor přejde do historie (dokument převzatý jen odkazem ze starého webu historii nemá – soubor u nás není).
 */
function docver_add(int $docId, array $up, string $note = '', ?array $by = null): void
{
    docver_ready();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$docId]);
    if (!$doc) {
        throw new RuntimeException('Dokument neexistuje.');
    }
    $by ??= user();
    $now = date('Y-m-d H:i:s');
    if ($doc['filename']) {
        $info = docver_info($doc);
        q('INSERT INTO doc_versions (document_id, filename, original_name, size, note, uploaded_at, uploaded_by, archived_at) VALUES (?,?,?,?,?,?,?,?)',
            [$docId, basename((string) $doc['filename']), (string) $doc['original_name'], (int) $doc['size'], $info['note'], $info['uploaded_at'], $info['uploaded_by'], $now]);
    }
    // content = NULL: hledání si obsah nové verze znovu přečte (search_lib), starý text se nehledá.
    q('UPDATE documents SET filename = ?, original_name = ?, size = ?, external_url = NULL, content = NULL WHERE id = ?', [$up[0], $up[1], (int) $up[2], $docId]);
    docver_info_save($docId, ['note' => trim($note), 'uploaded_at' => $now, 'uploaded_by' => (string) ($by['name'] ?? '')]);
}

/** Smaže jednu starší verzi i se souborem. */
function docver_delete(int $docId, int $versionId): bool
{
    docver_ready();
    $v = one('SELECT * FROM doc_versions WHERE id = ? AND document_id = ?', [$versionId, $docId]);
    if (!$v) {
        return false;
    }
    docver_unlink((string) $v['filename']);
    q('DELETE FROM doc_versions WHERE id = ?', [$versionId]);
    return true;
}
/** Úklid při smazání dokumentu: všechny starší verze i údaje o verzi. */
function docver_purge(int $docId): void
{
    docver_ready();
    foreach (docver_list($docId) as $v) {
        docver_unlink((string) $v['filename']);
    }
    q('DELETE FROM doc_versions WHERE document_id = ?', [$docId]);
    q('DELETE FROM doc_version_info WHERE document_id = ?', [$docId]);
}
function docver_unlink(string $filename): void
{
    // Jen soubory pojmenované jako nahrané dokumenty – nic jiného ze složky se smazat nedá.
    if (preg_match('/^[a-f0-9]{32}\.[a-z0-9]+$/', $filename)) {
        @unlink(UPLOAD_DIR . '/' . $filename);
    }
}

/** Dokumenty, u kterých obyvatelé vidí starší verze (povoleno a nějaká je): [document_id => true]. Jednou za požadavek. */
function docver_shown(bool $reset = false): array
{
    static $ids = null;
    if ($ids === null || $reset) {
        docver_ready();
        $ids = array_fill_keys(array_map('intval', array_column(all('SELECT DISTINCT i.document_id FROM doc_version_info i JOIN doc_versions v ON v.document_id = i.document_id WHERE i.show_old = 1'), 'document_id')), true);
    }
    return $ids;
}

/** Smí aktuální návštěvník vidět historii verzí dokumentu? */
function docver_can_see(array $doc): bool
{
    if (!user() || !can_open_document($doc)) {
        return false;
    }
    return can_view_admin() || docver_info($doc)['show_old'];
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'docver_ready', 'tables' => ['doc_versions', 'doc_version_info']];
