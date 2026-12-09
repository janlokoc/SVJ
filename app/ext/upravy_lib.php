<?php
declare(strict_types=1);

/*
 * Kdy byla aktualita naposledy upravena: když výbor po zveřejnění změní název nebo text, u příspěvku se ukáže
 * „Upraveno 9. 12. 2026“. Úpravy před zveřejněním a uložení beze změny textu se nepočítají.
 * Samostatná tabulka post_edits (bez změny tabulky posts, bez migrace databáze).
 */

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'post_edits_ready', 'tables' => ['post_edits']];

function post_edits_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $pdo->exec('CREATE TABLE IF NOT EXISTS post_edits (post_id ' . ($mysql ? 'INT' : 'INTEGER') . ' NOT NULL PRIMARY KEY, edited_at '
        . ($mysql ? "VARCHAR(19) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci" : "TEXT NOT NULL DEFAULT '')"));
}

/** Zapíše úpravu aktuality, pokud už byla zveřejněná a změnil se název nebo text. $old = řádek posts před uložením. */
function post_mark_edited(?array $old, string $title, string $body, ?string $now = null): void
{
    if (!$old || (string) $old['published_at'] > date('Y-m-d')) {
        return;
    }
    if (trim((string) $old['title']) === trim($title) && trim(str_replace("\r", '', (string) $old['body'])) === trim(str_replace("\r", '', $body))) {
        return;
    }
    post_edits_ready();
    q('DELETE FROM post_edits WHERE post_id = ?', [(int) $old['id']]);
    q('INSERT INTO post_edits (post_id, edited_at) VALUES (?,?)', [(int) $old['id'], $now ?? date('Y-m-d H:i:s')]);
    post_edits_all(true);
}

/** Všechny zapsané úpravy [post_id => edited_at], načtené jednou za požadavek (seznam aktualit bez dotazu na každý příspěvek). */
function post_edits_all(bool $reset = false): array
{
    static $all = null;
    if ($reset) {
        $all = null;
        return [];
    }
    if ($all === null) {
        post_edits_ready();
        $all = [];
        foreach (all('SELECT post_id, edited_at FROM post_edits') as $r) {
            $all[(int) $r['post_id']] = (string) $r['edited_at'];
        }
    }
    return $all;
}

/** Datum poslední úpravy (Y-m-d H:i:s); '', když se neupravovalo, nebo jen v den zveřejnění. */
function post_edited_at(array $post): string
{
    $at = post_edits_all()[(int) ($post['id'] ?? 0)] ?? '';
    return $at !== '' && substr($at, 0, 10) > substr((string) $post['published_at'], 0, 10) ? $at : '';
}

/** „ · Upraveno 9. 12. 2026“ pro řádek s datem u aktuality (prázdné, když se neupravovala). */
function post_edited_html(array $post): string
{
    $at = post_edited_at($post);
    return $at === '' ? '' : ' <span class="post-edited">· Upraveno <time datetime="' . e(substr($at, 0, 10)) . '">' . e(cz_date($at)) . '</time></span>';
}
