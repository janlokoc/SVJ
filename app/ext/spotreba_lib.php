<?php
declare(strict_types=1);

/*
 * Blok C – technika: upozornění na neobvyklou spotřebu vody z dálkových odečtů (funkce 'odecty', edice Standard).
 *
 * Pravidlo (popsané i na obrazovce správce):
 *   Pro každý vodoměr (studená a teplá voda) se z po sobě jdoucích odečtů spočítá průměrná denní spotřeba v každém úseku.
 *   Nejnovější úsek se porovná s mediánem denní spotřeby úseků za předchozích 30 dní (když jsou odečty jen měsíční,
 *   s mediánem posledních 6 úseků). Upozorní se, když je denní spotřeba aspoň spot_factor× vyšší než medián
 *   a zároveň aspoň spot_min m³ za den (drobné výkyvy se tak neohlašují). Potřeba jsou aspoň 3 předchozí úseky.
 *   Trvalý průtok (protékající WC, kapající kohoutek) se projeví jako dlouhodobě zvýšená denní spotřeba – i v prázdném bytě,
 *   kde je medián nulový.
 * - Upozornění jde vlastníkovi jednotky (jen s účtem a se zapnutými upozorněními e-mailem) a správcům, každé jen jednou.
 * - Správce práh mění nebo upozornění vypne na /admin/odecty/upozorneni.
 */

const SPOT_KINDS = ['sv', 'tv'];
const SPOT_DEFAULTS = ['spot_on' => '1', 'spot_factor' => '3', 'spot_min' => '0.3', 'spot_owner' => '1'];

$GLOBALS['EXT_DAILY'][] = 'spot_daily';

// Export dat domu: upozornění na neobvyklou spotřebu (výbor je vidí v přehledu; zároveň brání opakovanému upozornění).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'spot_ready', 'tables' => ['spot_alerts']];
function spot_ready(?PDO $pdo = null): void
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
    $num = $mysql ? 'DECIMAL(14,4) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS spot_alerts ($id, unit_id $int, kind {$s(10)}, meter_no {$s(50)}, from_date {$s(10)}, read_date {$s(10)},"
        . " rate $num, median $num, owners $int, created_at {$s(19)})$end");
}

/** Nastavení: ['on' => bool, 'factor' => float, 'min' => float (m³/den), 'owner' => bool]. */
function spot_settings(): array
{
    $g = fn(string $k) => setting($k, SPOT_DEFAULTS[$k]);
    $factor = (float) str_replace(',', '.', $g('spot_factor'));
    $min = (float) str_replace(',', '.', $g('spot_min'));
    return ['on' => $g('spot_on') === '1', 'factor' => $factor >= 1.5 && $factor <= 20 ? $factor : 3.0, 'min' => $min > 0 && $min <= 50 ? $min : 0.3, 'owner' => $g('spot_owner') === '1'];
}
/** Uloží nastavení z formuláře. Vrací text chyby, nebo null. */
function spot_settings_save(array $in): ?string
{
    $factor = str_replace([' ', ','], ['', '.'], trim((string) ($in['factor'] ?? '')));
    $min = str_replace([' ', ','], ['', '.'], trim((string) ($in['min'] ?? '')));
    if (!is_numeric($factor) || (float) $factor < 1.5 || (float) $factor > 20) {
        return 'Násobek obvyklé spotřeby zadejte jako číslo od 1,5 do 20.';
    }
    if (!is_numeric($min) || (float) $min <= 0 || (float) $min > 50) {
        return 'Nejmenší denní spotřebu zadejte jako kladné číslo v m³ (nejvýš 50).';
    }
    foreach (['spot_on' => !empty($in['on']) ? '1' : '0', 'spot_factor' => (string) (float) $factor, 'spot_min' => (string) (float) $min, 'spot_owner' => !empty($in['owner']) ? '1' : '0'] as $k => $v) {
        q('DELETE FROM settings WHERE `key` = ?', [$k]);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
    }
    setting('__reset');
    return null;
}
function spot_median(array $xs): float
{
    if (!$xs) {
        return 0.0;
    }
    sort($xs);
    $n = count($xs);
    return $n % 2 ? (float) $xs[intdiv($n, 2)] : ((float) $xs[$n / 2 - 1] + (float) $xs[$n / 2]) / 2;
}
/**
 * Úseky mezi po sobě jdoucími odečty jednoho měřidla: [['from', 'to', 'days', 'use', 'rate']]. $rows = [['read_date', 'amount']] vzestupně.
 * Pokles stavu (výměna měřidla) se bere jako nulová spotřeba.
 */
function spot_intervals(array $rows): array
{
    $out = [];
    $prev = null;
    foreach ($rows as $r) {
        if ($prev !== null) {
            $days = (int) round((strtotime((string) $r['read_date']) - strtotime((string) $prev['read_date'])) / 86400);
            if ($days >= 1) {
                $use = max(0.0, (float) $r['amount'] - (float) $prev['amount']);
                $out[] = ['from' => (string) $prev['read_date'], 'to' => (string) $r['read_date'], 'days' => $days, 'use' => $use, 'rate' => $use / $days];
            }
        }
        $prev = $r;
    }
    return $out;
}
/**
 * Je nejnovější úsek neobvyklý? Vrací ['from', 'to', 'rate', 'median', 'days', 'use'], nebo null (obvyklá spotřeba nebo málo dat).
 */
function spot_check(array $rows, float $factor, float $min): ?array
{
    $iv = spot_intervals($rows);
    if (count($iv) < 4) {
        return null;
    }
    $last = array_pop($iv);
    $since = date('Y-m-d', strtotime($last['from'] . ' -30 days'));
    $base = array_column(array_filter($iv, fn($x) => $x['to'] >= $since), 'rate');
    if (count($base) < 3) {
        $base = array_column(array_slice($iv, -6), 'rate');   // měsíční (nebo řídké) odečty
    }
    if (count($base) < 3) {
        return null;
    }
    $median = spot_median($base);
    if ($last['rate'] < $min || $last['rate'] < $factor * $median) {
        return null;
    }
    return $last + ['median' => $median];
}
/** m³ s desetinnou čárkou. */
function spot_m3(float $v): string
{
    return rtrim(rtrim(number_format($v, 3, ',', "\u{a0}"), '0'), ',') . "\u{a0}m³";
}

/**
 * Projde vodoměry s odečtem za posledních 7 dní a ohlásí neobvyklou spotřebu (každý úsek jen jednou).
 * Vrací seznam nových upozornění [['unit_id', 'kind', 'meter_no', 'from', 'to', 'rate', 'median', 'owners']].
 */
function spot_scan(?string $today = null): array
{
    spot_ready();
    $cfg = spot_settings();
    if (!$cfg['on']) {
        return [];
    }
    $today ??= date('Y-m-d');
    $in = implode(',', array_fill(0, count(SPOT_KINDS), '?'));
    $meters = all("SELECT DISTINCT unit_id, kind, meter_no FROM readings WHERE kind IN ($in) AND read_date >= ? AND read_date <= ?",
        [...SPOT_KINDS, date('Y-m-d', strtotime($today . ' -7 days')), $today]);
    $found = [];
    foreach ($meters as $m) {
        $rows = all('SELECT read_date, amount FROM readings WHERE unit_id = ? AND kind = ? AND meter_no = ? AND read_date >= ? AND read_date <= ? ORDER BY read_date, id',
            [$m['unit_id'], $m['kind'], $m['meter_no'], date('Y-m-d', strtotime($today . ' -400 days')), $today]);
        $a = spot_check($rows, $cfg['factor'], $cfg['min']);
        if (!$a || val('SELECT 1 FROM spot_alerts WHERE unit_id = ? AND kind = ? AND meter_no = ? AND read_date = ?', [$m['unit_id'], $m['kind'], $m['meter_no'], $a['to']])) {
            continue;
        }
        $found[] = ['unit_id' => (int) $m['unit_id'], 'kind' => $m['kind'], 'meter_no' => (string) $m['meter_no'], 'from' => $a['from'], 'to' => $a['to'],
            'rate' => $a['rate'], 'median' => $a['median'], 'owners' => 0];
    }
    if (!$found) {
        return [];
    }
    $site = site('name');
    foreach ($found as &$f) {
        $unit = one('SELECT * FROM units WHERE id = ?', [$f['unit_id']]);
        $label = $unit ? unit_name($unit) : '?';
        $what = mb_strtolower(READING_KINDS[$f['kind']] ?? $f['kind']);
        $detail = "Vodoměr: $what" . ($f['meter_no'] !== '' ? ', č. ' . $f['meter_no'] : '') . "\nObdobí: " . cz_date($f['from']) . ' – ' . cz_date($f['to'])
            . "\nPrůměrná spotřeba: " . spot_m3($f['rate']) . ' za den' . "\nObvyklá spotřeba (medián): " . spot_m3($f['median']) . ' za den';
        if ($cfg['owner']) {
            $owners = all("SELECT DISTINCT u.id, u.email FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.kind = 'owner' AND u.active = 1"
                . " AND u.email_notify = 1 AND u.password_hash <> ?", [$f['unit_id'], NO_PASSWORD]);
            foreach ($owners as $o) {
                $text = "Dobrý den,\n\nz dálkových odečtů ve Vaší jednotce $label jsme zaznamenali neobvykle vysokou spotřebu vody:\n\n$detail\n\n"
                    . "Může jít o únik – například protékající splachovač, kapající kohoutek nebo prasklé potrubí. Doporučujeme zkontrolovat byt "
                    . "a při podezření na únik zavřít hlavní uzávěr vody a kontaktovat výbor.\n\nPokud spotřebu vysvětlíte (návštěva, napouštění bazénu…), zprávu prosím ignorujte.\n"
                    . 'Spotřebu najdete na webu: ' . absolute_url('/odecty') . "\n";
                $f['owners'] += send_mail($o['email'], "Neobvyklá spotřeba vody – $label – $site", $text) ? 1 : 0;
            }
            if ($owners && function_exists('push_notify')) {
                push_notify(array_map('intval', array_column($owners, 'id')), $site, 'Neobvyklá spotřeba vody ve Vaší jednotce ' . $label . '. Zkontrolujte, zda něco neprotéká.', '/odecty');
            }
        }
        q('INSERT INTO spot_alerts (unit_id, kind, meter_no, from_date, read_date, rate, median, owners, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$f['unit_id'], $f['kind'], $f['meter_no'], $f['from'], $f['to'], round($f['rate'], 4), round($f['median'], 4), $f['owners'], date('Y-m-d H:i:s')]);
        $f['label'] = $label;
        $f['detail'] = $detail;
    }
    unset($f);
    $text = "Dobrý den,\n\nz dálkových odečtů vychází neobvykle vysoká spotřeba vody:\n\n"
        . implode("\n\n", array_map(fn($f) => 'Jednotka ' . $f['label'] . "\n" . $f['detail'] . "\n" . ($f['owners'] ? 'Vlastník dostal upozornění e-mailem.' : 'Vlastník upozornění nedostal (nemá účet, nemá zapnutá upozornění, nebo je upozorňování vlastníků vypnuté).'), $found))
        . "\n\nPravidlo a nastavení prahu: " . absolute_url('/admin/odecty/upozorneni') . "\n";
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        send_mail($a['email'], 'Neobvyklá spotřeba vody – ' . $site, $text);
    }
    return $found;
}
/** Denní úloha (jen s funkcí Odečty měřidel v edici). */
function spot_daily(): void
{
    if (function_exists('plan_has') && !plan_has('odecty')) {
        return;
    }
    spot_scan();
}
/** Poslední upozornění pro obrazovku správce. */
function spot_recent(int $limit = 30): array
{
    spot_ready();
    return all('SELECT a.*, un.entrance, un.number FROM spot_alerts a LEFT JOIN units un ON un.id = a.unit_id ORDER BY a.id DESC LIMIT ' . max(1, $limit));
}
