<?php
declare(strict_types=1);

/*
 * Záznam odeslaných e-mailů a SMS pro výbor (návrh #26): komu, kdy a s jakým předmětem web poslal e-mail (bez obsahu),
 * a SMS ze sms_log. Výbor tím doloží např. rozeslání pozvánky na shromáždění. Záznamy e-mailů se mažou po 400 dnech.
 */
$GLOBALS['EXT_ADMIN_NAV']['/admin/odeslane'] = ['Odeslané e-maily a SMS', 'Komunikace'];
$GLOBALS['EXT_DAILY'][] = 'sentlog_daily';
const SENTLOG_KEEP_DAYS = 400;

// Export dat domu: záznam odeslaných e-mailů (bez obsahu) – doklad např. o rozeslání pozvánky.
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'sentlog_ready', 'tables' => ['mail_log']];
function sentlog_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = db_has_table($pdo, 'mail_log');
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $pdo->exec('CREATE TABLE mail_log (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", at {$s(19)}, to_addr {$s(190)}, subject {$s(250)}, ok "
        . ($mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0') . ')' . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX mail_log_at ON mail_log (at)');
}

/** Zápis odeslaného e-mailu (volá send_mail) – jen na webu domu, ne v konzoli služby. Chyba zápisu odeslání nezastaví. */
function sentlog_mail(string $to, string $subject, bool $ok): void
{
    if (!defined('TENANT') || TENANT === '' || !empty($GLOBALS['DEMO'])) {
        return;
    }
    try {
        sentlog_ready();
        q('INSERT INTO mail_log (at, to_addr, subject, ok) VALUES (?,?,?,?)', [date('Y-m-d H:i:s'), mb_substr($to, 0, 190), mb_substr($subject, 0, 250), $ok ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('SVJ web, záznam e-mailu: ' . $e->getMessage());
    }
}

function sentlog_daily(): void
{
    sentlog_ready();
    q('DELETE FROM mail_log WHERE at < ?', [date('Y-m-d H:i:s', strtotime('-' . SENTLOG_KEEP_DAYS . ' days'))]);
}

/** Období z adresy stránky (?dni=); bez něj, nebo s neplatným, 90 dní. */
function sentlog_days(mixed $dni): int
{
    return is_scalar($dni) && in_array((int) $dni, [30, 90, 365], true) ? (int) $dni : 90;
}
/** Odeslané zprávy za období (nejnovější první): [['at','channel' => email|sms,'to','what','ok']]. $q filtruje adresáta/předmět. */
function sentlog_list(string $q = '', int $days = 90, int $limit = 500): array
{
    sentlog_ready();
    $since = date('Y-m-d H:i:s', strtotime("-$days days"));
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
    $rows = array_map(fn($r) => ['at' => $r['at'], 'channel' => 'email', 'to' => $r['to_addr'], 'what' => $r['subject'], 'ok' => (bool) $r['ok']],
        all("SELECT * FROM mail_log WHERE at >= ? AND (to_addr LIKE ? ESCAPE '\\' OR subject LIKE ? ESCAPE '\\') ORDER BY id DESC LIMIT " . $limit, [$since, $like, $like]));
    if (function_exists('sms_ready')) {
        sms_ready();
        foreach (all("SELECT l.*, u.name FROM sms_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.at >= ? AND (l.phone LIKE ? ESCAPE '\\' OR l.text LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\') ORDER BY l.id DESC LIMIT " . $limit,
            [$since, $like, $like, $like]) as $r) {
            $rows[] = ['at' => $r['at'], 'channel' => 'sms', 'to' => trim(($r['name'] ?? '') . ' ' . $r['phone']), 'what' => mb_strimwidth((string) $r['text'], 0, 120, '…'),
                'ok' => !in_array($r['status'], ['failed', 'error'], true)];
        }
    }
    if (function_exists('dopisy_ready') && setting('dopisy_used') === '1') {
        dopisy_ready();
        foreach (all("SELECT * FROM letters WHERE status = 'sent' AND created_at >= ? AND (name LIKE ? ESCAPE '\\' OR subject LIKE ? ESCAPE '\\') ORDER BY id DESC LIMIT " . $limit, [$since, $like, $like]) as $r) {
            $rows[] = ['at' => $r['created_at'], 'channel' => 'dopis', 'to' => $r['name'] . ', ' . $r['city'], 'what' => $r['subject'] . ($r['tracking'] !== '' ? ' · ' . $r['tracking'] : ''), 'ok' => $r['provider'] !== 'log'];
        }
    }
    usort($rows, fn($a, $b) => strcmp($b['at'], $a['at']));
    return array_slice($rows, 0, $limit);
}
