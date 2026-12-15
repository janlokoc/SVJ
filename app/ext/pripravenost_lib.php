<?php
declare(strict_types=1);

/*
 * Připravenost na dálkové odečty 2027 (návrh #1): od 1. 1. 2027 musí být měřiče tepla, teplé vody a indikátory topných
 * nákladů odečitatelné na dálku (zákon č. 406/2000 Sb., § 7 odst. 11–12) a obyvatelé musí dostávat měsíční informaci
 * o spotřebě. Přehled po jednotkách: jaká měřidla mají a zda z nich data chodí dálkově; evidence data konce
 * metrologického ověření (vodoměry a měřiče tepla mají omezenou platnost ověření).
 * Návrh #47: od 1. 1. 2027 platí v zákoně č. 67/2013 Sb. (§ 2) nová definice dálkově odečitatelného měřidla. Z dat ji web
 * nepozná (záleží na přístroji a jeho nastavení), proto ji výbor potvrzuje sám podle vyjádření odečtové firmy.
 */
const METER_REMOTE_DEADLINE = '2027-01-01';

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'meter_info_ready', 'tables' => ['meter_info']];
function meter_info_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'meter_info'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'meter_info'")->fetch();
    if (!$exists) {
        $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $pdo->exec("CREATE TABLE meter_info (meter_no {$s(50)} PRIMARY KEY, verified_until {$s(10)}, updated_at {$s(19)})" . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    }
}

/**
 * Přehled připravenosti: ['units' => [[unit, meters => [[kind, meter_no, remote(bool), last_date, verified_until]]], status: ok|manual|none]],
 * 'counts' => [ok, manual, none], 'notice_auto' => bool, 'expiring' => měřidla s koncem ověření do 6 měsíců,
 * 'definition_confirmed' => den potvrzení definice 2027 nebo ''].
 */
function meter_readiness(?string $today = null): array
{
    meter_info_ready();
    $today ??= date('Y-m-d');
    $kinds = remote_kinds();
    $since = date('Y-m-d', strtotime($today . ' -75 days'));
    $info = array_column(all('SELECT * FROM meter_info'), 'verified_until', 'meter_no');
    $rows = [];
    $counts = ['ok' => 0, 'manual' => 0, 'none' => 0];
    $expiring = [];
    $in = implode(',', array_map(fn($k) => db()->quote($k), $kinds ?: ['tv']));
    foreach (all('SELECT * FROM units ORDER BY entrance, number') as $un) {
        $meters = [];
        foreach (all("SELECT kind, meter_no, MAX(read_date) AS last_date FROM readings WHERE unit_id = ? AND kind IN ($in) GROUP BY kind, meter_no ORDER BY kind, meter_no", [$un['id']]) as $m) {
            $last = one('SELECT source FROM readings WHERE unit_id = ? AND kind = ? AND meter_no = ? ORDER BY read_date DESC, id DESC LIMIT 1', [$un['id'], $m['kind'], $m['meter_no']]);
            $remote = $m['last_date'] >= $since && !in_array((string) ($last['source'] ?? ''), ['', 'manual', 'web'], true);
            $vu = (string) ($info[$m['meter_no']] ?? '');
            $meters[] = ['kind' => $m['kind'], 'meter_no' => $m['meter_no'], 'remote' => $remote, 'last_date' => $m['last_date'], 'verified_until' => $vu];
            if ($vu !== '' && $vu <= date('Y-m-d', strtotime($today . ' +6 months'))) {
                $expiring[] = ['unit' => $un, 'meter_no' => $m['meter_no'], 'kind' => $m['kind'], 'verified_until' => $vu];
            }
        }
        $status = !$meters ? 'none' : (count(array_filter($meters, fn($x) => $x['remote'])) === count($meters) ? 'ok' : 'manual');
        $counts[$status]++;
        $rows[] = ['unit' => $un, 'meters' => $meters, 'status' => $status];
    }
    return ['units' => $rows, 'counts' => $counts, 'notice_auto' => setting('meter_notice_auto') === '1', 'expiring' => $expiring, 'deadline' => METER_REMOTE_DEADLINE,
        'definition_confirmed' => meter_definition_confirmed()];
}
/** Den, kdy výbor potvrdil, že měřidla odpovídají definici platné od 1. 1. 2027 (RRRR-MM-DD), jinak ''. */
function meter_definition_confirmed(): string
{
    $v = setting('meter_def2027_ok');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
}
/** Potvrzení (nebo jeho zrušení). Opakované potvrzení nechává původní datum. */
function meter_definition_confirm(bool $on, ?string $today = null): void
{
    if ($on && meter_definition_confirmed() !== '') {
        return;
    }
    meter_setting('meter_def2027_ok', $on ? ($today ?? date('Y-m-d')) : '');
}
function meter_verified_save(string $meterNo, string $until): void
{
    meter_info_ready();
    $meterNo = mb_substr(trim($meterNo), 0, 50);
    if ($meterNo === '') {
        return;
    }
    q('DELETE FROM meter_info WHERE meter_no = ?', [$meterNo]);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
        q('INSERT INTO meter_info (meter_no, verified_until, updated_at) VALUES (?,?,?)', [$meterNo, $until, date('Y-m-d H:i:s')]);
    }
}
