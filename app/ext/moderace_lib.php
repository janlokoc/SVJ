<?php
declare(strict_types=1);

/*
 * Nahlášení nevhodného obsahu a zablokování člověka (diskuze a zprávy mezi sousedy). Ve všech edicích – jde o bezpečí lidí
 * a obchody Google Play a App Store to u aplikací s obsahem od uživatelů vyžadují.
 *
 * Nahlášení: příspěvek v diskuzi nebo zprávy od jednoho člověka. Text se k hlášení uloží (nahlášený ho může mezitím smazat),
 * dostanou ho správci webu v Nahlášený obsah. Soukromé zprávy výbor jinak nečte: ten, kdo je nahlašuje, předem vidí, které to budou.
 * Zablokování: zprávy nejdou ani jedním směrem a příspěvky zablokovaného jsou sbalené. Zablokovaný se to nedozví.
 * Výbor, kontrolní komise a správci webu zablokovat nejdou a sami neblokují – domem se musí dát domluvit.
 */

const MODER_REASONS = ['urazka' => 'Uráží nebo ponižuje', 'hrozba' => 'Vyhrožuje nebo obtěžuje', 'nenavist' => 'Šíří nenávist vůči skupině lidí',
    'sex' => 'Sexuální obsah', 'soukromi' => 'Zveřejňuje cizí osobní údaje', 'podvod' => 'Podvod nebo reklama', 'jine' => 'Něco jiného'];
const MODER_KINDS = ['prispevek' => 'Příspěvek v diskuzi', 'zpravy' => 'Soukromé zprávy'];
const MODER_MESSAGES = 5;          // kolik posledních zpráv od nahlášeného se přiloží
const MODER_PER_HOUR = 20;         // nejvýše tolik hlášení za hodinu od jednoho člověka
const MODER_KEEP_DAYS = 180;       // vyřízená hlášení se po této době smažou
const MODER_RULES = 'Budu psát slušně: bez urážek, výhrůžek, cizích osobních údajů a nezákonného obsahu. Vím, že výbor může nevhodný příspěvek smazat a účet zablokovat.';

$GLOBALS['EXT_ADMIN_NAV']['/admin/nahlaseni'] = ['Nahlášený obsah', 'Komunikace', fn() => !is_audit() && moder_any()];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'moder_ready', 'tables' => ['user_blocks', 'content_reports', 'content_rules']];
$GLOBALS['EXT_DAILY'][] = 'moder_daily';

function moder_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $have = array_map('strval', $pdo->query($mysql ? 'SHOW TABLES' : "SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN));
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $tables = [
        'user_blocks' => "CREATE TABLE user_blocks ($id, user_id $int, blocked_id $int, created_at {$s(19)}, UNIQUE (user_id, blocked_id))$end",
        // ref_id: číslo příspěvku, u zpráv 0. excerpt: nahlášený text v době hlášení. resolved_at '' = čeká na výbor.
        'content_reports' => "CREATE TABLE content_reports ($id, kind {$s(20)}, ref_id $int, reported_id $int, reporter_id $int, reason {$s(20)}, note $text, excerpt $text,"
            . " created_at {$s(19)}, resolved_at {$s(19)}, resolved_by $int, resolution {$s(20)})$end",
        'content_rules' => "CREATE TABLE content_rules ($id, user_id $int, accepted_at {$s(19)}, UNIQUE (user_id))$end",
    ];
    foreach ($tables as $name => $ddl) {
        if (!in_array($name, $have, true)) {
            $pdo->exec($ddl);
        }
    }
}

// ---------- Pravidla a hrubá slova ----------

/** Potvrdil už člověk, že bude psát slušně? Ptáme se jednou, před prvním příspěvkem nebo zprávou. */
function moder_rules_ok(int $userId): bool
{
    moder_ready();
    return (bool) val('SELECT 1 FROM content_rules WHERE user_id = ?', [$userId]);
}
function moder_rules_accept(int $userId): void
{
    if (!moder_rules_ok($userId)) {
        q('INSERT INTO content_rules (user_id, accepted_at) VALUES (?,?)', [$userId, date('Y-m-d H:i:s')]);
    }
}
/** Zaškrtávací pole do formuláře; kdo už pravidla potvrdil, ho nevidí. */
function moder_rules_field(int $userId): string
{
    return moder_rules_ok($userId) ? '' : '<label class="check"><input type="checkbox" name="pravidla" value="1" required> <span>' . e(MODER_RULES) . '</span></label>';
}
/** První hrubé slovo v textu, nebo ''. Jen jednoznačné nadávky; „kokot“ jen malými písmeny, je to i příjmení. */
function moder_rude_word(string $text): string
{
    $stems = 'kurv|zkurv|zmrd|mrdk|mrdat|vymrd|čur[áa]k|curak|píč|pič(?:a|o|u|us|ov)|jeban|jebat|zjeb|vyjeb|šuk(?:at|ej)|buzerant|buzn[aoyu]|děvk[aoyu]|hajzl(?:e|ové)?\b|negr(?:a|y|ů|ovi|ové)?\b|(?-i:kokot)';
    return preg_match('~(?<![\p{L}\p{N}])(?:' . $stems . ')\p{L}*~iu', $text, $m) ? $m[0] : '';
}
/** Společná kontrola textu od obyvatele. Vrací chybu, nebo null; při úspěchu si zapamatuje souhlas s pravidly. */
function moder_check(int $userId, string $text, array $post): ?string
{
    if (!moder_rules_ok($userId) && empty($post['pravidla'])) {
        return 'Potvrďte prosím, že budete psát slušně.';
    }
    if (($w = moder_rude_word($text)) !== '') {
        return 'V textu je hrubé slovo „' . $w . '“. Napište to prosím jinak.';
    }
    moder_rules_accept($userId);
    return null;
}

// ---------- Zablokování ----------

function moder_is_committee(array $user): bool
{
    return ($user['role'] ?? '') === 'admin' || ($user['position'] ?? '') !== '';
}
/** Smí $me tohoto člověka zablokovat? */
function moder_can_block(array $me, array $other): bool
{
    return (int) $me['id'] !== (int) $other['id'] && !moder_is_committee($me) && !moder_is_committee($other);
}
/** Čísla lidí, které má přihlášený zablokované. Kdo se mezitím stal členem výboru, se nepočítá. */
function moder_blocked_ids(array $me): array
{
    moder_ready();
    return moder_is_committee($me) ? [] : array_map('intval', array_column(
        all("SELECT b.blocked_id FROM user_blocks b JOIN users u ON u.id = b.blocked_id WHERE b.user_id = ? AND u.role <> 'admin' AND COALESCE(u.position, '') = ''", [(int) $me['id']]), 'blocked_id'));
}
/** Je mezi dvěma lidmi zablokování (kterýmkoli směrem)? */
function moder_between(array $a, array $b): bool
{
    if (moder_is_committee($a) || moder_is_committee($b)) {
        return false;
    }
    moder_ready();
    return (bool) val('SELECT 1 FROM user_blocks WHERE (user_id = ? AND blocked_id = ?) OR (user_id = ? AND blocked_id = ?) LIMIT 1',
        [(int) $a['id'], (int) $b['id'], (int) $b['id'], (int) $a['id']]);
}
function moder_block(array $me, array $other): bool
{
    if (!moder_can_block($me, $other)) {
        return false;
    }
    moder_ready();
    if (!val('SELECT 1 FROM user_blocks WHERE user_id = ? AND blocked_id = ?', [(int) $me['id'], (int) $other['id']])) {
        q('INSERT INTO user_blocks (user_id, blocked_id, created_at) VALUES (?,?,?)', [(int) $me['id'], (int) $other['id'], date('Y-m-d H:i:s')]);
    }
    return true;
}
function moder_unblock(int $userId, int $blockedId): void
{
    moder_ready();
    q('DELETE FROM user_blocks WHERE user_id = ? AND blocked_id = ?', [$userId, $blockedId]);
}
/** Lidé, které má přihlášený zablokované, pro stránku Můj účet. */
function moder_blocked_people(int $userId): array
{
    moder_ready();
    return all('SELECT u.id, u.name, ' . units_sql('u') . ' units, b.created_at FROM user_blocks b JOIN users u ON u.id = b.blocked_id WHERE b.user_id = ? ORDER BY u.name', [$userId]);
}

// ---------- Nahlášení ----------

/** Poslední zprávy od nahlašovaného člověka, které se k hlášení přiloží (od nejstarší). */
function moder_messages(int $me, int $other): array
{
    return array_reverse(all('SELECT id, body, created_at FROM messages WHERE from_id = ? AND to_id = ? ORDER BY id DESC LIMIT ' . MODER_MESSAGES, [$other, $me]));
}
/** Příspěvky, které přihlášený nahlásil: má je sbalené. */
function moder_reported_posts(int $userId): array
{
    moder_ready();
    return array_map('intval', array_column(all("SELECT ref_id FROM content_reports WHERE reporter_id = ? AND kind = 'prispevek'", [$userId]), 'ref_id'));
}
/**
 * Uloží hlášení a dá vědět správcům webu. Vrací chybu, nebo null. $post = příspěvek v diskuzi, null = zprávy od $other.
 */
function moder_report(array $me, array $other, ?array $post, string $reason, string $note): ?string
{
    moder_ready();
    $uid = (int) $me['id'];
    if (!isset(MODER_REASONS[$reason])) {
        return 'Vyberte prosím, co je špatně.';
    }
    if (mb_strlen($note) > 1000) {
        return 'Poznámka je příliš dlouhá (nejvýše 1000 znaků).';
    }
    if ((int) val('SELECT COUNT(*) FROM content_reports WHERE reporter_id = ? AND created_at >= ?', [$uid, date('Y-m-d H:i:s', time() - 3600)]) >= MODER_PER_HOUR) {
        return 'Za poslední hodinu jste poslali hodně hlášení. Zkuste to prosím za chvíli.';
    }
    if ($post) {
        $kind = 'prispevek';
        $ref = (int) $post['id'];
        $excerpt = trim((string) $post['title'] . "\n" . $post['body']);
    } else {
        $kind = 'zpravy';
        $ref = 0;
        $msgs = moder_messages($uid, (int) $other['id']);
        if (!$msgs) {
            return 'Od tohoto člověka nemáte žádnou zprávu, kterou by šlo nahlásit.';
        }
        $excerpt = implode("\n\n", array_map(fn($m) => cz_datetime($m['created_at']) . "\n" . $m['body'], $msgs));
    }
    // Totéž podruhé (dvojklik, netrpělivost) výbor znovu neobtěžuje; u zpráv jen když od té doby nepřišla nová.
    if (val("SELECT 1 FROM content_reports WHERE reporter_id = ? AND kind = ? AND ref_id = ? AND reported_id = ? AND excerpt = ? AND resolved_at = ''", [$uid, $kind, $ref, (int) $other['id'], $excerpt])) {
        return null;
    }
    q('INSERT INTO content_reports (kind, ref_id, reported_id, reporter_id, reason, note, excerpt, created_at) VALUES (?,?,?,?,?,?,?,?)',
        [$kind, $ref, (int) $other['id'], $uid, $reason, $note, $excerpt, date('Y-m-d H:i:s')]);
    // V e-mailu není nahlášený text ani jména: přečte si je správce po přihlášení.
    $admins = all("SELECT id, email FROM users WHERE role = 'admin' AND active = 1");
    foreach ($admins as $a) {
        send_mail($a['email'], 'Nahlášený obsah – ' . site('name'), "Dobrý den,\n\nněkdo z domu nahlásil nevhodný obsah (" . mb_strtolower(MODER_KINDS[$kind]) . ', důvod: '
            . mb_strtolower(MODER_REASONS[$reason]) . ").\nPodívejte se na něj prosím do 24 hodin: " . absolute_url('/admin/nahlaseni'));
    }
    push_notify(array_column($admins, 'id'), site('name'), 'Někdo nahlásil nevhodný obsah.', '/admin/nahlaseni');
    return null;
}
function moder_any(): bool
{
    moder_ready();
    return (bool) val('SELECT 1 FROM content_reports LIMIT 1');
}
function moder_open_count(): int
{
    moder_ready();
    return (int) val("SELECT COUNT(*) FROM content_reports WHERE resolved_at = ''");
}
/** Hlášení pro výbor. $open: čekající od nejstaršího, jinak posledních 50 vyřízených. */
function moder_list(bool $open): array
{
    moder_ready();
    return all('SELECT r.*, a.name reported_name, a.active reported_active, b.name reporter_name, c.name resolver_name, f.id post_id, f.parent_id FROM content_reports r'
        . ' LEFT JOIN users a ON a.id = r.reported_id LEFT JOIN users b ON b.id = r.reporter_id LEFT JOIN users c ON c.id = r.resolved_by'
        . " LEFT JOIN forum_posts f ON r.kind = 'prispevek' AND f.id = r.ref_id WHERE r.resolved_at " . ($open ? "= '' ORDER BY r.id" : "<> '' ORDER BY r.resolved_at DESC, r.id DESC LIMIT 50"));
}
/** Vyřídí hlášení: 'ponechano' (nic závadného nebo domluva), 'smazano' (příspěvek pryč i pro ostatní hlášení téhož). */
function moder_resolve(int $id, string $resolution, int $adminId): bool
{
    moder_ready();
    $r = one("SELECT * FROM content_reports WHERE id = ? AND resolved_at = ''", [$id]);
    if (!$r || !in_array($resolution, ['ponechano', 'smazano'], true) || ($resolution === 'smazano' && $r['kind'] !== 'prispevek')) {
        return false;
    }
    if ($resolution === 'smazano') {
        q('DELETE FROM forum_posts WHERE id = ?', [(int) $r['ref_id']]);
    }
    $set = [date('Y-m-d H:i:s'), $adminId, $resolution];
    $r['kind'] === 'prispevek'
        ? q("UPDATE content_reports SET resolved_at = ?, resolved_by = ?, resolution = ? WHERE kind = 'prispevek' AND ref_id = ? AND resolved_at = ''", [...$set, (int) $r['ref_id']])
        : q('UPDATE content_reports SET resolved_at = ?, resolved_by = ?, resolution = ? WHERE id = ?', [...$set, $id]);
    return true;
}
function moder_daily(): void
{
    moder_ready();
    q("DELETE FROM content_reports WHERE resolved_at <> '' AND resolved_at < ?", [date('Y-m-d H:i:s', time() - MODER_KEEP_DAYS * 86400)]);
}
/** Smazaný účet: zablokování a souhlas zmizí, hlášení na něj také, jeho vlastní hlášení zůstanou výboru bez jména. */
function moder_forget(int $userId): void
{
    moder_ready();
    q('DELETE FROM user_blocks WHERE user_id = ? OR blocked_id = ?', [$userId, $userId]);
    q('DELETE FROM content_rules WHERE user_id = ?', [$userId]);
    q('DELETE FROM content_reports WHERE reported_id = ?', [$userId]);
    q('UPDATE content_reports SET reporter_id = 0 WHERE reporter_id = ?', [$userId]);
}
