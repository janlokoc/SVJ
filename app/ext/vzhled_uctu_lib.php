<?php
declare(strict_types=1);

// Volby panelu „Vzhled webu“ uložené k účtu (rozhodnutí provozovatele 23. 12. 2026): přihlášenému se přenesou na všechna
// jeho zařízení. Stránku dál kreslí cookies (theme(), look_visitor(), festive_*); účet je jen doplní. Poslední změna platí:
// přepnutí v panelu nechá značku svj_vzhled_zmena a nejbližší stránka přihlášeného volby uloží. Ostatních se to netýká.
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'user_looks_ready', 'tables' => ['user_looks']];

function user_looks_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'user_looks'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'user_looks'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $pdo->exec('CREATE TABLE user_looks (user_id ' . ($mysql ? 'INT' : 'INTEGER') . " NOT NULL PRIMARY KEY, prefs {$s(190)}, updated_at {$s(19)}, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}
/** Povolené hodnoty jednotlivých voleb; '' = výchozí (podle zařízení, barva domu, ozdoby podle webu). */
function look_prefs_clean(array $in): array
{
    $ok = ['svj_theme' => ['light', 'dark'], 'svj_look' => array_keys(LOOKS), 'svj_festive' => ['on', 'off'], 'svj_snow' => ['low', 'mid', 'high'], 'svj_lights' => ['on', 'off']];
    $out = [];
    foreach ($ok as $k => $values) {
        $v = $in[$k] ?? '';
        $out[$k] = is_string($v) && in_array($v, $values, true) ? $v : '';
    }
    return $out;
}
/** Uložené volby účtu, nebo null (uživatel si nikdy nic nezvolil – platí cookies zařízení). */
function look_prefs(int $userId): ?array
{
    user_looks_ready();
    $row = one('SELECT prefs FROM user_looks WHERE user_id = ?', [$userId]);
    $p = $row ? json_decode((string) $row['prefs'], true) : null;
    return is_array($p) ? look_prefs_clean($p) : null;
}
function look_prefs_save(int $userId, array $prefs): void
{
    user_looks_ready();
    q('DELETE FROM user_looks WHERE user_id = ?', [$userId]);
    q('INSERT INTO user_looks (user_id, prefs, updated_at) VALUES (?, ?, ?)', [$userId, json_encode(look_prefs_clean($prefs)), date('Y-m-d H:i:s')]);
}
/**
 * Srovná volby zařízení s účtem: po změně v panelu uloží cookies k účtu, jinak cookies doplní z účtu.
 * $set(název, hodnota) zapíše cookie do prohlížeče ('' ji smaže). Vrací 'ulozeno', 'nacteno', nebo ''.
 */
function look_sync(int $userId, callable $set): string
{
    $now = look_prefs_clean($_COOKIE);
    if (($_COOKIE['svj_vzhled_zmena'] ?? '') === '1') {
        look_prefs_save($userId, $now);
        $set('svj_vzhled_zmena', '');
        unset($_COOKIE['svj_vzhled_zmena']);
        return 'ulozeno';
    }
    $saved = look_prefs($userId);
    if ($saved === null || $saved === $now) {
        return '';
    }
    foreach ($saved as $k => $v) {
        if ($v !== $now[$k]) {
            $set($k, $v);
            if ($v === '') {
                unset($_COOKIE[$k]);
            } else {
                $_COOKIE[$k] = $v;
            }
        }
    }
    return 'nacteno';
}
/** Zápis cookie s volbou vzhledu; světlý/tmavý platí pro celou službu (theme_set), ostatní jen pro tento web. */
function look_cookie_set(string $name, string $value): void
{
    if ($name === 'svj_theme') {
        theme_set($value);
        return;
    }
    $days = in_array($name, ['svj_look'], true) ? 365 : 60;
    setcookie($name, $value, ['expires' => $value === '' ? time() - 3600 : time() + $days * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
}
