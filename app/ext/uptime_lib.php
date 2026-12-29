<?php
declare(strict_types=1);

/*
 * Skutečná dostupnost na stránce Stav služby (/stav): čísla z nezávislého měření UptimeRobot.
 * Klíč jen pro čtení je v storage/config.php ('uptimerobot' => ['api_key' => '…', 'monitors' => '']), nikdy v repozitáři ani na stránce.
 * Web se ptá nejvýš jednou za UPTIME_TTL a výsledek si pamatuje; když měření neodpoví, ukazuje poslední známá čísla s časem načtení.
 * Na stránku jdou jen názvy monitorů, stav a procenta – žádné adresy ani jiné údaje z účtu.
 */

/** Rozhraní v2 (UptimeRobot ho vede jako „legacy“, klíč jen pro čtení umí právě ono); pole custom_uptime_ranges podle jejich dokumentace. */
const UPTIME_API = 'https://api.uptimerobot.com/v2/getMonitors';
const UPTIME_TTL = 900;          // jak často se čísla obnovují (s)
const UPTIME_RETRY = 300;        // po neúspěchu se další pokus odloží (s)
const UPTIME_STALE = 2 * 86400;  // starší čísla se už neukazují
const UPTIME_TARGET = 99.5;

/** Klíč a nepovinný výběr monitorů (čísla oddělená pomlčkou) z config.php. */
function uptime_config(): array
{
    $c = (array) (app_config()['uptimerobot'] ?? []);
    $mon = preg_replace('~[^0-9-]~', '', str_replace([',', ' '], ['-', ''], (string) ($c['monitors'] ?? '')));
    return ['key' => trim((string) ($c['api_key'] ?? '')), 'monitors' => trim((string) $mon, '-')];
}

/** Období, za která se dostupnost počítá: tento a minulý kalendářní měsíc (slib 99,5 % je měsíční). */
function uptime_ranges(?int $now = null): array
{
    $now ??= time();
    $thisStart = strtotime(date('Y-m-01 00:00:00', $now));
    $prevStart = strtotime(date('Y-m-01 00:00:00', $thisStart - 86400));
    return ['month' => [$thisStart, max($thisStart + 1, $now)], 'prev' => [$prevStart, $thisStart - 1]];
}

/** Dotaz na měření. Vrací tělo odpovědi, nebo null (bez spojení, chyba HTTP). */
function uptime_http(array $params): ?string
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init(UPTIME_API);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params),
        CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Cache-Control: no-cache']]);
    $body = curl_exec($ch);
    $ok = $body !== false && curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
    curl_close($ch);
    return $ok ? (string) $body : null;
}

/** Procenta z odpovědi: číslo 0–100, nebo null (chybí, nesmysl). */
function uptime_pct(mixed $v): ?float
{
    return is_numeric($v) && (float) $v >= 0 && (float) $v <= 100 ? round((float) $v, 3) : null;
}

/**
 * Procenta za období, ve kterém měření teprve začalo. Rozhraní počítá dobu před založením monitoru jako dostupnou a číslo
 * tím vylepší (28. 12. 2026: 99,82 % místo 99,79 %); stejný výpadek se proto vztáhne jen k době od založení.
 */
function uptime_measured(?float $pct, int $from, int $to, int $created): ?float
{
    if ($pct === null || $created <= $from || $created >= $to) {
        return $pct;
    }
    return round(max(0.0, 100 - (100 - $pct) * ($to - $from) / ($to - $created)), 3);
}

/**
 * Odpověď měření → ['ok' => bool, 'error' => string, 'monitors' => [['name', 'state' => up|down|paused|unknown, 'month', 'prev', 'd90']]].
 * Pozastavené monitory se nevypisují. Pořadí období odpovídá dotazu: custom_uptime_ranges = měsíc–minulý měsíc, custom_uptime_ratios = 90 dní.
 * Monitor založený nedávno (create_datetime), u něj je 'since' (od kdy měří):
 *  - období celé před založením se ukáže jako pomlčka (měření za ně vrací 0 %),
 *  - měsíc, ve kterém měření začalo, se přepočte jen na měřenou dobu (uptime_measured),
 *  - 90 dní se ukáže, až když měření celých 90 dní běží.
 */
function uptime_parse(string $json, ?int $now = null): array
{
    $now ??= time();
    $r = uptime_ranges($now);
    $periods = ['month' => $r['month'], 'prev' => $r['prev'], 'd90' => [$now - 90 * 86400, $now]];
    $d = json_decode($json, true);
    if (!is_array($d) || ($d['stat'] ?? '') !== 'ok' || !is_array($d['monitors'] ?? null)) {
        $msg = is_array($d) && is_array($d['error'] ?? null) ? (string) ($d['error']['message'] ?? $d['error']['type'] ?? '') : '';
        return ['ok' => false, 'error' => $msg !== '' ? mb_substr($msg, 0, 160) : 'Měření vrátilo nečitelnou odpověď.', 'monitors' => []];
    }
    $out = [];
    foreach ($d['monitors'] as $m) {
        if (!is_array($m)) {
            continue;
        }
        $state = match ((int) ($m['status'] ?? -1)) { 2 => 'up', 8, 9 => 'down', 0 => 'paused', default => 'unknown' };
        if ($state === 'paused') {
            continue;
        }
        $ranges = explode('-', (string) ($m['custom_uptime_ranges'] ?? ''));
        $ratios = explode('-', (string) ($m['custom_uptime_ratio'] ?? ''));
        $name = trim(preg_replace('~\s+~u', ' ', strip_tags((string) ($m['friendly_name'] ?? ''))));
        $row = [
            'name' => $name !== '' && !preg_match('~^https?://~i', $name) ? mb_substr($name, 0, 60) : 'Web ' . (count($out) + 1),
            'state' => $state,
            'month' => uptime_pct($ranges[0] ?? null),
            'prev' => uptime_pct($ranges[1] ?? null),
            'd90' => uptime_pct($ratios[0] ?? null),
        ];
        $created = (int) ($m['create_datetime'] ?? 0);
        if ($created > 0 && $created > $periods['d90'][0] && $created <= $now) {
            foreach ($periods as $k => [$from, $to]) {
                if ($created >= $to) {   // celé období je před založením monitoru – měření za ně vrací 0 %
                    $row[$k] = null;
                } elseif ($created > $from) {
                    $row[$k] = $k === 'd90' ? null : uptime_measured($row[$k], $from, $to, $created);
                }
            }
            $row['since'] = $created;
        }
        $out[] = $row;
        if (count($out) >= 12) {
            break;
        }
    }
    return ['ok' => true, 'error' => '', 'monitors' => $out];
}

/** Načte čísla z měření a uloží je. $http je pro testy (jinak skutečný dotaz). Vrací true, když se čísla obnovila. */
function uptime_refresh(?array $config = null, ?callable $http = null, ?int $now = null): bool
{
    $config ??= uptime_config();
    $now ??= time();
    if ($config['key'] === '') {
        return false;
    }
    pset_save('uptime_tried', (string) $now);
    $r = uptime_ranges($now);
    $params = ['api_key' => $config['key'], 'format' => 'json', 'custom_uptime_ratios' => '90',
        'custom_uptime_ranges' => $r['month'][0] . '_' . $r['month'][1] . '-' . $r['prev'][0] . '_' . $r['prev'][1]];
    if ($config['monitors'] !== '') {
        $params['monitors'] = $config['monitors'];
    }
    $body = $http ? $http($params) : uptime_http($params);
    $res = $body === null ? ['ok' => false, 'error' => 'Měření neodpovědělo.', 'monitors' => []] : uptime_parse((string) $body, $now);
    if (!$res['ok'] || !$res['monitors']) {
        pset_save('uptime_error', $res['ok'] ? 'V účtu měření není žádný běžící monitor.' : $res['error']);
        return false;
    }
    // Během probíhajícího výpadku vrací měření za období nespolehlivá čísla (6. 12. 2026: 0 % místo 99,8 %) – nechají se poslední známá.
    $prev = [];
    foreach ((array) (json_decode(pset('uptime_data'), true)['monitors'] ?? []) as $pm) {
        $prev[(string) ($pm['name'] ?? '')] = $pm;
    }
    foreach ($res['monitors'] as &$m) {
        if ($m['state'] === 'down' && isset($prev[$m['name']])) {
            foreach (['month', 'prev', 'd90'] as $k) {
                $m[$k] = isset($prev[$m['name']][$k]) ? (float) $prev[$m['name']][$k] : $m[$k];
            }
        }
    }
    unset($m);
    pset_save('uptime_data', (string) json_encode(['at' => $now, 'monitors' => $res['monitors']], JSON_UNESCAPED_UNICODE));
    pset_save('uptime_error', '');
    return true;
}

/** Poslední uložená čísla: ['at' => čas, 'monitors' => [...]], nebo null (nic, příliš staré). */
function uptime_data(?int $now = null): ?array
{
    $d = json_decode(pset('uptime_data'), true);
    $now ??= time();
    if (!is_array($d) || !is_array($d['monitors'] ?? null) || !$d['monitors'] || (int) ($d['at'] ?? 0) < $now - UPTIME_STALE) {
        return null;
    }
    return ['at' => (int) $d['at'], 'monitors' => $d['monitors']];
}

/** Pro stránku Stav služby: čísla, podle potřeby obnovená (nejvýš jednou za UPTIME_TTL, po neúspěchu za UPTIME_RETRY). */
function uptime_current(?array $config = null, ?callable $http = null, ?int $now = null): ?array
{
    $config ??= uptime_config();
    $now ??= time();
    if ($config['key'] === '') {
        return null;
    }
    $d = uptime_data($now);
    $tried = (int) pset('uptime_tried');
    if ((!$d || $d['at'] < $now - UPTIME_TTL) && $tried < $now - UPTIME_RETRY) {
        try {
            uptime_refresh($config, $http, $now);
        } catch (Throwable $e) {
            error_log('SVJ web, dostupnost: ' . $e->getMessage());
        }
        $d = uptime_data($now);
    }
    return $d;
}

/** Je v tabulce dostupnosti aspoň jedna pomlčka (období bez měření)? Jen tehdy se pod ní pomlčka vysvětluje. */
function uptime_has_gap(array $monitors): bool
{
    foreach ($monitors as $m) {
        if (($m['month'] ?? null) === null || ($m['prev'] ?? null) === null || ($m['d90'] ?? null) === null) {
            return true;
        }
    }
    return false;
}
/** Procenta česky: 100 %, 99,98 %; bez čísla pomlčka. */
function uptime_fmt(?float $p): string
{
    if ($p === null) {
        return '–';
    }
    // Zaokrouhluje se dolů, ať stránka neukáže 100 % při skutečném výpadku.
    $v = floor($p * 100) / 100;
    return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . ' %';
}

/** Stav úkolu v konzoli: [hotovo, co chybí]. */
function uptime_todo_state(): array
{
    if (uptime_config()['key'] === '') {
        return [false, 'V config.php chybí uptimerobot → api_key.'];
    }
    if (uptime_data()) {
        return [true, ''];
    }
    $err = pset('uptime_error');
    return [false, $err !== '' ? 'Klíč v config.php je, ale měření odpovědělo: ' . $err : 'Klíč v config.php je; čísla se načtou při prvním otevření stránky Stav služby.'];
}
