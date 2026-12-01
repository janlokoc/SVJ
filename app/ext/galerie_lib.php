<?php
declare(strict_types=1);

/*
 * Fotogalerie domu (návrh #28): alba z brigád, oprav a akcí. Album je veřejné, nebo jen pro přihlášené obyvatele.
 * Fotky se při nahrání zmenší (jako u inzerátů: velká 1600 px, náhled 480 px) a počítají se do úložiště domu.
 */
$GLOBALS['EXT_RESIDENT_NAV']['/galerie'] = ['Fotogalerie', fn() => gallery_has_albums()];
$GLOBALS['EXT_ADMIN_NAV']['/admin/galerie'] = ['Fotogalerie', 'Obsah webu'];
const GALLERY_PHOTOS_MAX = 200;

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'gallery_ready', 'tables' => ['gallery_albums', 'gallery_photos']];
function gallery_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $have = $mysql ? array_map('strval', $pdo->query("SHOW TABLES LIKE 'gallery%'")->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'gallery%'")->fetchAll(PDO::FETCH_COLUMN));
    if (!in_array('gallery_albums', $have, true)) {
        $pdo->exec("CREATE TABLE gallery_albums ($id, title {$s(150)}, note {$s(1000)}, visibility {$s(12)}, album_date {$s(10)}, created_at {$s(19)})$end");
    }
    if (!in_array('gallery_photos', $have, true)) {
        $pdo->exec("CREATE TABLE gallery_photos ($id, album_id $int, file {$s(40)}, caption {$s(200)}, width $int, height $int, created_at {$s(19)})$end");
        $pdo->exec('CREATE INDEX gallery_photos_album ON gallery_photos (album_id)');
    }
}
function gallery_dir(): string
{
    $dir = UPLOAD_DIR . '/galerie';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}
function gallery_has_albums(): bool
{
    gallery_ready();
    return (bool) one('SELECT 1 FROM gallery_albums a WHERE EXISTS (SELECT 1 FROM gallery_photos p WHERE p.album_id = a.id)');
}
/** Alba, která aktuální návštěvník smí vidět (s počtem fotek a náhledem). */
function gallery_albums(bool $admin = false): array
{
    gallery_ready();
    $where = $admin ? '1=1' : (user() ? "visibility IN ('public','residents')" : "visibility = 'public'");
    return all("SELECT a.*, (SELECT COUNT(*) FROM gallery_photos p WHERE p.album_id = a.id) AS n, (SELECT MIN(p.id) FROM gallery_photos p WHERE p.album_id = a.id) AS cover
        FROM gallery_albums a WHERE $where ORDER BY a.album_date DESC, a.id DESC");
}
function gallery_can_see(array $album): bool
{
    return $album['visibility'] === 'public' || ($album['visibility'] === 'residents' && user()) || (function_exists('is_admin') && is_admin());
}
function gallery_album_save(array $in, int $id = 0): int
{
    gallery_ready();
    $title = trim(mb_substr((string) ($in['title'] ?? ''), 0, 150));
    $vis = ($in['visibility'] ?? '') === 'public' ? 'public' : 'residents';
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['album_date'] ?? '')) ? (string) $in['album_date'] : date('Y-m-d');
    $note = trim(mb_substr((string) ($in['note'] ?? ''), 0, 1000));
    if ($id) {
        q('UPDATE gallery_albums SET title = ?, note = ?, visibility = ?, album_date = ? WHERE id = ?', [$title, $note, $vis, $date, $id]);
        return $id;
    }
    q('INSERT INTO gallery_albums (title, note, visibility, album_date, created_at) VALUES (?,?,?,?,?)', [$title, $note, $vis, $date, date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
/** Přidá fotku do alba ze souboru; vrací chybu jako text, nebo null. */
function gallery_photo_add(int $albumId, string $path): ?string
{
    gallery_ready();
    if ((int) val('SELECT COUNT(*) FROM gallery_photos WHERE album_id = ?', [$albumId]) >= GALLERY_PHOTOS_MAX) {
        return 'Album může mít nejvýše ' . GALLERY_PHOTOS_MAX . ' fotek.';
    }
    if (!function_exists('listing_photo_process')) {
        return 'Zpracování fotek není k dispozici.';
    }
    $r = listing_photo_process($path);
    if (is_string($r)) {
        return $r;
    }
    if ($err = plan_limit_error('storage', (int) ceil((strlen($r['large']) + strlen($r['thumb'])) / 1048576))) {
        return $err;
    }
    $name = bin2hex(random_bytes(16));
    $dir = gallery_dir();
    if (@file_put_contents("$dir/$name.jpg", $r['large']) === false || @file_put_contents("$dir/$name-t.jpg", $r['thumb']) === false) {
        return 'Fotku se nepodařilo uložit.';
    }
    q('INSERT INTO gallery_photos (album_id, file, caption, width, height, created_at) VALUES (?,?,?,?,?,?)', [$albumId, $name, '', $r['width'], $r['height'], date('Y-m-d H:i:s')]);
    return null;
}
function gallery_photo_delete(int $photoId): void
{
    gallery_ready();
    if ($p = one('SELECT * FROM gallery_photos WHERE id = ?', [$photoId])) {
        foreach (['', '-t'] as $suf) {
            @unlink(gallery_dir() . '/' . basename($p['file']) . $suf . '.jpg');
        }
        q('DELETE FROM gallery_photos WHERE id = ?', [$photoId]);
    }
}
function gallery_album_delete(int $albumId): void
{
    gallery_ready();
    foreach (all('SELECT id FROM gallery_photos WHERE album_id = ?', [$albumId]) as $p) {
        gallery_photo_delete((int) $p['id']);
    }
    q('DELETE FROM gallery_albums WHERE id = ?', [$albumId]);
}
