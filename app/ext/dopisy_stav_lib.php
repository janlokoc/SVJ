<?php
declare(strict_types=1);

/*
 * Došel doporučený dopis? (doplněk app/ext/dopisy_lib.php) Veřejná služba České pošty ParcelHistory (popis https://b2c.cpost.cz, bez přihlášení,
 * nejvýš 10 zásilek v dotazu), jednou denně. Obyčejný dopis podací číslo nemá, u něj doručení zjistit nejde.
 * Kódy stavů: dokumentace pošty „8.13.4 Přehled stavů zásilek“. Na skutečném dopise neověřeno; stav, který neznáme, se ukáže
 * slovy pošty a nic neuzavírá.
 */

const DOPIS_TRACK_URL = 'https://b2c.cpost.cz/services/ParcelHistory/getDataAsJson';
/** Po této době od podání se stav přestane zjišťovat (úložní doba 15 dní, vrácení a rezerva). */
const DOPIS_TRACK_DAYS = 60;
const DOPIS_TRACK_CODES = [
    'delivered' => ['91', 'I1'],
    'stored' => ['81', '82'],
    'returned' => ['95', '96', '97', '98', '9B', '9E', '9V', 'H', 'DA'],
];

/** Doplní do tabulky letters sloupce pro doručení a dotaz na adresu. */
function dopis_track_columns(PDO $pdo, bool $mysql): void
{
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $have = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM letters')->fetchAll(), 'Field') : array_column($pdo->query('PRAGMA table_info(letters)')->fetchAll(), 'name');
    foreach (['question' => $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0', 'delivery' => $s(12), 'delivery_on' => $s(10), 'delivery_text' => $s(160), 'tracked_at' => $s(19)] as $col => $def) {
        if (!in_array($col, $have, true)) {
            $pdo->exec("ALTER TABLE letters ADD COLUMN $col $def");
        }
    }
}


/**
 * Odpověď pošty => [podací číslo => ['state' => delivered|stored|returned|moving, 'date', 'text']]. Zásilka bez údajů v poli není.
 */
function dopis_track_parse(string $json): array
{
    $out = [];
    $data = json_decode($json, true);
    foreach (is_array($data) ? $data : [] as $p) {
        if (!is_array($p) || !is_string($p['id'] ?? null)) {
            continue;
        }
        $list = $p['states']['state'] ?? $p['states'] ?? [];
        $last = null;
        foreach (is_array($list) ? $list : [] as $s) {
            $code = strtoupper(trim((string) (is_array($s) && is_scalar($s['id'] ?? null) ? $s['id'] : '')));
            if ($code === '' || str_starts_with($code, '-')) {
                continue;   // záporný kód = pošta zásilku nezná nebo údaje neukazuje
            }
            $state = 'moving';
            foreach (DOPIS_TRACK_CODES as $name => $codes) {
                $state = in_array($code, $codes, true) ? $name : $state;
            }
            $date = substr((string) ($s['date'] ?? ''), 0, 10);
            $row = ['state' => $state, 'date' => valid_date($date) ? $date : '', 'text' => mb_substr(trim((string) ($s['text'] ?? '')), 0, 160)];
            // Vrácený dopis zůstává vrácený, i když ho potom pošta „doručí“ odesílateli.
            if ($last === null || $last['state'] !== 'returned') {
                $last = $row;
            }
        }
        if ($last) {
            $out[$p['id']] = $last;
        }
    }
    return $out;
}
/** Zjistí u pošty stav doporučených dopisů na cestě. Vrací ['checked', 'returned' => nově vrácené dopisy, 'ok' => pošta odpověděla]. */
function dopisy_track(int $olderThan = 72000, float $seconds = 40.0): array
{
    dopisy_ready();
    $out = ['checked' => 0, 'returned' => [], 'ok' => true];
    $end = microtime(true) + $seconds;
    $url = (string) (((array) (app_config()['dopisonline'] ?? []))['track_url'] ?? '') ?: DOPIS_TRACK_URL;
    $todo = array_filter(all("SELECT * FROM letters WHERE status = 'sent' AND provider = 'posta' AND tracking <> '' AND delivery NOT IN ('delivered','returned') AND posted_on >= ? AND tracked_at < ? ORDER BY id",
        [date('Y-m-d', strtotime('-' . DOPIS_TRACK_DAYS . ' days')), date('Y-m-d H:i:s', time() - $olderThan)]), fn($l) => preg_match('/^[A-Z0-9]{9,20}$/', $l['tracking']) === 1);
    foreach (array_chunk($todo, 10) as $batch) {
        if (microtime(true) > $end) {
            break;
        }
        $r = (dopis_transport())('GET', $url . '?' . http_build_query(['idParcel' => implode(';', array_column($batch, 'tracking')), 'language' => 'cs']), ['Accept: application/json'], null, 20);
        if ($r['status'] !== 200 || !is_array(json_decode((string) $r['body'], true))) {
            $out['ok'] = false;
            break;   // služba neodpovídá, zkusí se zítra
        }
        $states = dopis_track_parse((string) $r['body']);
        foreach ($batch as $l) {
            $s = $states[$l['tracking']] ?? null;
            q('UPDATE letters SET tracked_at = ?' . ($s ? ', delivery = ?, delivery_on = ?, delivery_text = ?' : '') . ' WHERE id = ?', [date('Y-m-d H:i:s'), ...($s ? array_values($s) : []), $l['id']]);
            $out['checked']++;
            if ($s && $s['state'] === 'returned') {
                $out['returned'][] = ['delivery_on' => $s['date'], 'delivery_text' => $s['text']] + $l;
            }
        }
    }
    if ($out['returned']) {
        $n = count($out['returned']);
        $units = array_column(all_units(), null, 'id');
        modf_mail_admins($n === 1 ? 'Dopis se vrátil' : 'Vrátily se dopisy (' . $n . ')', "pošta vrátila doporučený dopis, který jste poslali z webu:\n\n"
            . implode("\n", array_map(fn($l) => '- ' . (isset($units[$l['unit_id']]) ? unit_name($units[$l['unit_id']]) : 'zrušená jednotka') . ', ' . $l['name'] . ': ' . $l['subject'] . ($l['delivery_text'] !== '' ? ' (' . $l['delivery_text'] . ')' : ''), $out['returned']))
            . "\n\nOvěřte adresu a pošlete dopis znovu. Web tuto adresu příště sám nevybere.", '/admin/dopisy');
    }
    return $out;
}
/** Co ukázat u dopisu: „doručeno 5. 1. 2027“ ('' = nevíme). */
function dopis_delivery_text(array $l): string
{
    $on = $l['delivery_on'] !== '' ? ' ' . cz_date($l['delivery_on']) : '';
    return match ($l['delivery']) {
        'delivered' => 'doručeno' . $on,
        'stored' => 'uloženo na poště' . $on,
        'returned' => 'vráceno' . $on,
        'moving' => 'na cestě',
        default => '',
    };
}
