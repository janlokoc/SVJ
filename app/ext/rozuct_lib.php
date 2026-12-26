<?php
declare(strict_types=1);

/*
 * Výpočet ročního vyúčtování služeb (Premium): náklady domu se rozdělí na jednotky, odečtou se zálohy a pro každou jednotku
 * vznikne PDF, které se doručí stejně jako nahrané soubory (app/ext/modf_settle_lib.php).
 * Pravidla:
 * - zákon č. 67/2013 Sb. (https://www.zakonyprolidi.cz/cs/2013-67): § 5 způsob rozúčtování, § 6 teplo a teplá voda,
 *   § 7 odst. 2 obsah vyúčtování, § 7 odst. 4 (náklady na vyhotovení vyúčtování nejsou nákladem na služby),
 * - vyhláška č. 269/2015 Sb. (https://www.zakonyprolidi.cz/cs/2015-269): § 3 základní a spotřební složka tepla a hranice 70 % a 200 %
 *   průměru, § 4 teplá voda (ohřev 30 % plocha a 70 % vodoměry, voda 100 % vodoměry), příloha č. 2 byt bez odečtu.
 * Počítá se v haléřích; součet jednotek se vždy rovná nákladu domu (zbylé haléře dostanou jednotky s největším zbytkem).
 */
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'rzu_ready', 'tables' => ['rzu_calc']];

const RZU_METHODS = [
    'plocha' => 'Podle plochy (m²)',
    'osoby' => 'Podle počtu osob',
    'jednotka' => 'Stejně na každou jednotku',
    'podil' => 'Podle spoluvlastnického podílu',
    'sv' => 'Podle vodoměrů na studenou vodu',
    'tv_voda' => 'Voda v teplé vodě: podle vodoměrů na teplou vodu',
    'tv_ohrev' => 'Ohřev teplé vody: 30 % plocha, 70 % vodoměry',
    'teplo' => 'Teplo: část podle plochy, část podle měřidel',
    'rucne' => 'Opsat částky jednotek (rozúčtování od firmy)',
];
const RZU_SCOPES = ['byty' => 'Byty a nebytové prostory', 'vse' => 'Všechny jednotky včetně garáží', 'garaze' => 'Jen garáže'];
/** Odečty: klíč => [název, jednotka, druh v tabulce readings]. */
const RZU_READINGS = ['sv' => ['Studená voda', 'm³', 'sv'], 'tv' => ['Teplá voda', 'm³', 'tv'], 'teplo' => ['Teplo', 'dílků', 'itn']];
/** Který odečet způsob dělení potřebuje. */
const RZU_NEEDS = ['sv' => 'sv', 'tv_voda' => 'tv', 'tv_ohrev' => 'tv', 'teplo' => 'teplo'];
const RZU_HEAT_MIN = 0.7;
const RZU_HEAT_MAX = 2.0;
const RZU_NO_READING_X = 3;

function rzu_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    schema_exec($pdo, 'CREATE TABLE IF NOT EXISTS rzu_calc (settlement_id ' . ($mysql ? 'INT NOT NULL' : 'INTEGER NOT NULL') . ' PRIMARY KEY, data ' . ($mysql ? 'MEDIUMTEXT NULL' : "TEXT NOT NULL DEFAULT ''")
        . ', updated_at ' . ($mysql ? "VARCHAR(19) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''") . ', generated_at ' . ($mysql ? "VARCHAR(19) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''") . ')'
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}

/** Běžné služby domu; výbor je na obrazovce upraví. */
function rzu_default_services(): array
{
    $s = fn(string $name, string $method, string $scope = 'byty', int $with = 0) => ['name' => $name, 'cost' => 0.0, 'method' => $method, 'scope' => $scope, 'base' => 50, 'with' => $with];
    return [1 => $s('Teplo', 'rucne'), 2 => $s('Voda v teplé vodě', 'tv_voda'), 3 => $s('Ohřev teplé vody', 'tv_ohrev', 'byty', 2), 4 => $s('Studená voda', 'sv'),
        5 => $s('Úklid společných prostor', 'osoby'), 6 => $s('Odvoz odpadu', 'osoby'), 7 => $s('Elektřina společných prostor', 'osoby'), 8 => $s('Správa domu', 'jednotka', 'vse')];
}
function rzu_blank(): array
{
    return ['services' => [], 'units' => [], 'invoices' => [], 'house' => ['gj_teplo' => null, 'gj_tv' => null], 'note' => ''];
}
/** Uložený výpočet vyúčtování, nebo null. */
function rzu_get(int $sid): ?array
{
    rzu_ready();
    $row = one('SELECT * FROM rzu_calc WHERE settlement_id = ?', [$sid]);
    if (!$row) {
        return null;
    }
    $d = json_decode((string) $row['data'], true);
    $c = array_merge(rzu_blank(), is_array($d) ? $d : []);
    $c['generated_at'] = (string) $row['generated_at'];
    $c['updated_at'] = (string) $row['updated_at'];
    return $c;
}
function rzu_save(int $sid, array $c, string $generated = ''): void
{
    rzu_ready();
    unset($c['generated_at'], $c['updated_at']);
    $json = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $now = date('Y-m-d H:i:s');
    if (one('SELECT settlement_id FROM rzu_calc WHERE settlement_id = ?', [$sid])) {
        q('UPDATE rzu_calc SET data = ?, updated_at = ?, generated_at = ? WHERE settlement_id = ?', [$json, $now, $generated, $sid]);
    } else {
        q('INSERT INTO rzu_calc (settlement_id, data, updated_at, generated_at) VALUES (?,?,?,?)', [$sid, $json, $now, $generated]);
    }
}
function rzu_delete(int $sid): void
{
    rzu_ready();
    q('DELETE FROM rzu_calc WHERE settlement_id = ?', [$sid]);
    rzd_remove_all($sid);
}
/** Poslední dřívější vyúčtování s výpočtem (kvůli převzetí služeb a srovnání s loňskem). */
function rzu_previous(int $sid): ?array
{
    rzu_ready();
    $s = modf_settlement($sid);
    $p = $s ? one('SELECT s.* FROM modf_settlements s JOIN rzu_calc r ON r.settlement_id = s.id WHERE s.id <> ? AND s.period_to < ? ORDER BY s.period_to DESC, s.id DESC LIMIT 1', [$sid, $s['period_to']]) : null;
    return $p ? ['settlement' => $p, 'calc' => rzu_get((int) $p['id'])] : null;
}
/**
 * Náklady jednotek z minulého období přepočtené na délku tohoto (jednotka => haléře); null = nejde poctivě srovnat,
 * protože loňský výpočet není dokončený.
 */
function rzu_prev_costs(array $prev, array $units, int $months): ?array
{
    $r = rzu_compute($prev['calc'], $units);
    return $r['errors'] ? null : array_map(fn($x) => $x['cost'] * $months / max(1, rzu_months($prev['settlement'])), $r['rows']);
}
/** Založí výpočet: služby a plochy z loňska, jinak běžné služby a plochy a osoby z evidence jednotek. */
function rzu_start(int $sid): array
{
    $c = rzu_blank();
    $prev = rzu_previous($sid);
    $c['services'] = $prev ? array_map(fn($s) => ['cost' => 0.0] + $s, $prev['calc']['services']) : rzu_default_services();
    foreach (all_units() as $un) {
        $id = (int) $un['id'];
        $old = $prev['calc']['units'][$id] ?? [];
        $facts = function_exists('unit_facts') ? unit_facts($id) : [];
        $c['units'][$id] = ['area' => $old['area'] ?? ((float) ($un['area'] ?? 0) ?: null), 'heat' => $old['heat'] ?? null,
            'persons' => (int) ($facts['persons'] ?? 0) > 0 ? (float) $facts['persons'] : ($old['persons'] ?? null), 'r' => [], 'nr' => [], 'adv' => [], 'man' => []];
    }
    rzu_save($sid, $c);
    return $c;
}

/** Číslo z formuláře nebo tabulky („1 234,56“); prázdné = null, nesmysl nebo záporné číslo = false. */
function rzu_num(mixed $s): float|false|null
{
    $s = str_replace(',', '.', preg_replace('/[\s\x{00A0}\x{202F}]|kč|m²|m2|m³|m3/iu', '', trim((string) $s)));
    if ($s === '') {
        return null;
    }
    return preg_match('/^\d{1,10}(\.\d{1,20})?(E-?\d{1,2})?$/i', $s) && (float) $s < 1e10 ? round((float) $s, 6) : false;   // Excel ukládá i 12.300000000000001
}
function rzu_in_scope(string $scope, array $unit): bool
{
    $garage = ($unit['kind'] ?? '') === 'garaz';
    return match ($scope) { 'vse' => true, 'garaze' => $garage, default => !$garage };
}

/** Rozdělí částku v haléřích podle vah tak, aby součet přesně seděl. @param array<int, float> $weights */
function rzu_split(int $total, array $weights): array
{
    $sum = array_sum($weights);
    $out = $rest = [];
    if ($sum <= 0) {
        return array_map(fn() => 0, $weights);
    }
    foreach ($weights as $id => $w) {
        $exact = $total * $w / $sum;
        $out[$id] = (int) floor($exact + 1e-7);
        $rest[$id] = $exact - $out[$id];
    }
    $left = $total - array_sum($out);
    arsort($rest);
    foreach (array_keys($rest) as $id) {
        if ($left <= 0) {
            break;
        }
        if ($weights[$id] > 0) {
            $out[$id]++;
            $left--;
        }
    }
    return $out;
}
/**
 * Spotřební složka s byty bez odečtu (příloha č. 2 vyhlášky): takový byt nese trojnásobek průměru ostatních na 1 m².
 * Vrací [částky bytů bez odečtu, zbytek k rozdělení mezi ostatní].
 */
function rzu_no_reading(int $cons, array $areas, array $nr): array
{
    $pc = array_sum($areas);
    $pn = array_sum(array_intersect_key($areas, $nr));
    $fixed = [];
    foreach (array_intersect_key($areas, $nr) as $id => $p) {
        $fixed[$id] = (int) round(RZU_NO_READING_X * $cons * $p / ($pc + (RZU_NO_READING_X - 1) * $pn));
    }
    return [$fixed, $cons - array_sum($fixed)];
}
/**
 * Teplo podle § 3 vyhlášky: základní složka podle započitatelné plochy, spotřební podle měřidel. Náklad na 1 m² nesmí být pod 70 %
 * ani nad 200 % průměru; byt mimo hranici se upraví na ni a zbytek se rozdělí mezi ostatní, a to i opakovaně.
 * @return array{lines: array<int,int>, base: array<int,int>, limited: array<int,string>, error: string}
 */
function rzu_heat(int $total, float $basePct, array $areas, array $readings, array $nr = []): array
{
    $baseSum = (int) round($total * $basePct / 100);
    $base = rzu_split($baseSum, $areas);
    [$fixedNr, $left] = rzu_no_reading($total - $baseSum, $areas, $nr);
    $free = array_diff_key($areas, $nr);
    $res = ['lines' => [], 'base' => $base, 'limited' => [], 'error' => ''];
    // Průměr pro hranice: s bytem bez odečtu jen z ostatních (§ 6 odst. 3 zákona), jinak z celého domu.
    $avg = $free ? (array_sum(array_intersect_key($base, $free)) + $left) / array_sum($free) : 0;
    $cons = $fixedNr;
    while ($free) {
        $w = array_map(fn($id) => (float) ($readings[$id] ?? 0), array_combine(array_keys($free), array_keys($free)));
        if (array_sum($w) <= 0) {
            $w = $free;   // samé nuly: rozhoduje plocha (§ 6 odst. 3 zákona)
        }
        $part = rzu_split(max(0, $left), $w);
        $out = [];
        foreach ($free as $id => $p) {
            $perM = ($base[$id] + $part[$id]) / $p;
            if ($perM < $avg * RZU_HEAT_MIN - 0.51 / $p) {
                $out[$id] = [(int) round($avg * RZU_HEAT_MIN * $p) - $base[$id], 'min'];
            } elseif ($perM > $avg * RZU_HEAT_MAX + 0.51 / $p) {
                $out[$id] = [(int) round($avg * RZU_HEAT_MAX * $p) - $base[$id], 'max'];
            }
        }
        if (!$out) {
            $cons += $part;
            $left = 0;
            break;
        }
        foreach ($out as $id => [$v, $why]) {
            $cons[$id] = $v;
            $res['limited'][$id] = $why;
            $left -= $v;
            unset($free[$id]);
        }
    }
    if ($left !== 0) {
        $res['error'] = 'Teplo se podle zadaných odečtů nedá rozdělit v zákonných hranicích 70 až 200 % průměru. Zkontrolujte odečty tepla.';
    }
    foreach ($areas as $id => $_) {
        $res['lines'][$id] = $base[$id] + ($cons[$id] ?? 0);
    }
    return $res;
}

/** Výsledek v haléřích zaokrouhlený na celé koruny (od nuly přes půl). */
function rzu_round_crown(int $h): int
{
    return (int) (round($h / 100) * 100);
}
/**
 * Celý výpočet. $units: řádky jednotek podle id (all_units). Vrací chyby (bez opravy nejde vytvořit PDF), upozornění a výsledek.
 * result > 0 = přeplatek, < 0 = nedoplatek.
 */
function rzu_compute(array $c, array $units): array
{
    $err = $warn = $svc = $zero = [];
    $names = fn(array $ids) => implode(', ', array_map(fn($id) => unit_name($units[$id]), array_slice($ids, 0, 8))) . (count($ids) > 8 ? ' a další (' . count($ids) . ')' : '');
    $rows = array_map(fn($un) => ['lines' => [], 'cost' => 0, 'adv' => 0, 'rounding' => 0, 'result' => 0], $units);
    if (!$c['services']) {
        $err[] = ['Zadejte služby domu.', 'sluzby'];
    }
    foreach ($c['services'] as $sid => $s) {
        $n = '„' . $s['name'] . '“';
        $total = (int) round(((float) $s['cost']) * 100);
        $m = $s['method'];
        $in = array_filter($units, fn($un) => rzu_in_scope($s['scope'], $un));
        $ids = array_combine(array_keys($in), array_keys($in));
        $get = fn(string $k) => array_map(fn($id) => $c['units'][$id][$k] ?? null, $ids);
        $info = ['total' => $total, 'units_sum' => 0.0, 'unit' => '', 'limited' => [], 'base_sum' => 0, 'area_sum' => 0.0];
        if (!$in) {
            $err[] = ["U služby $n nejsou žádné jednotky – zkontrolujte, na které se dělí.", 'sluzby'];
            continue;
        }
        if ($total === 0 && $m !== 'rucne') {
            $zero[] = $s['name'];
        }
        if (preg_match('/vyúčtov|rozúčtov/iu', $s['name'])) {
            $warn[] = ["$n: náklady na vyhotovení a doručení vyúčtování nejde podle § 7 odst. 4 zákona č. 67/2013 Sb. zahrnout do nákladů na služby. Patří do správy domu.", 'sluzby'];
        }
        $lines = [];
        $use = $base = [];
        $missing = fn(array $a) => array_keys(array_filter($a, fn($v) => $v === null || $v <= 0));
        // Plocha (u tepla započitatelná; když není zadaná, platí podlahová).
        $areas = $m === 'teplo' ? array_map(fn($id) => $c['units'][$id]['heat'] ?? $c['units'][$id]['area'] ?? null, $ids) : $get('area');
        if (in_array($m, ['plocha', 'teplo', 'tv_ohrev', 'tv_voda'], true) && ($bad = $missing($areas))) {
            if ($m !== 'tv_voda') {
                $err[] = ["$n: chybí plocha u jednotek " . $names($bad) . '.', 'plocha'];
                continue;
            }
        }
        $kind = RZU_NEEDS[$m] ?? '';
        $nr = [];
        $read = [];
        if ($kind !== '') {
            foreach ($ids as $id) {
                if (!empty($c['units'][$id]['nr'][$kind])) {
                    $nr[$id] = true;
                } else {
                    $read[$id] = $c['units'][$id]['r'][$kind] ?? null;
                }
            }
            if ($bad = array_keys(array_filter($read, fn($v) => $v === null))) {
                $err[] = ["$n: chybí odečet u jednotek " . $names($bad) . '. Nulovou spotřebu zapište jako 0.', 'odecet-' . $kind];
                continue;
            }
            if ($m === 'sv' && $nr) {
                $err[] = ["$n: u studené vody zapište jednotkám " . $names(array_keys($nr)) . ' odhad spotřeby, trojnásobek průměru platí jen pro teplo a teplou vodu.', 'odecet-sv'];
                continue;
            }
            if ($nr && count($nr) === count($ids)) {
                $err[] = ["$n: žádná jednotka nemá odečet.", 'odecet-' . $kind];
                continue;
            }
            if ($nr && $missing($areas)) {
                $err[] = ["$n: kvůli jednotkám bez odečtu je potřeba plocha všech jednotek.", 'plocha'];
                continue;
            }
        }
        switch ($m) {
            case 'plocha':
                $use = array_map('floatval', $areas);
                $lines = rzu_split($total, $use);
                $info['unit'] = 'm²';
                break;
            case 'osoby':
                $use = $get('persons');
                if ($bad = array_keys(array_filter($use, fn($v) => $v === null))) {
                    $err[] = ["$n: chybí počet osob u jednotek " . $names($bad) . '. Prázdný byt zapište jako 0.', 'osoby'];
                    continue 2;
                }
                if (array_sum($use) <= 0) {
                    $err[] = ["$n: v domě není zapsaná žádná osoba.", 'osoby'];
                    continue 2;
                }
                $lines = rzu_split($total, array_map('floatval', $use));
                $info['unit'] = 'osob';
                break;
            case 'jednotka':
                $use = array_map(fn() => 1.0, $ids);
                $lines = rzu_split($total, $use);
                $info['unit'] = 'jednotek';
                break;
            case 'podil':
                foreach ($ids as $id) {
                    $use[$id] = preg_match('~^\s*(\d+)\s*/\s*(\d+)\s*$~', (string) $units[$id]['share'], $x) && (int) $x[2] ? 100 * $x[1] / $x[2] : 0.0;
                }
                if ($bad = $missing($use)) {
                    $err[] = ["$n: chybí podíl u jednotek " . $names($bad) . '. Doplňte ho v evidenci jednotek.', 'jednotky'];
                    continue 2;
                }
                $lines = rzu_split($total, $use);
                $info['unit'] = '%';
                break;
            case 'sv':
            case 'tv_voda':
                $use = array_map('floatval', $read);
                [$fixed, $left] = $nr ? rzu_no_reading($total, $areas, $nr) : [[], $total];
                if (array_sum($use) <= 0) {
                    $err[] = ["$n: součet odečtů je nula, náklad není podle čeho rozdělit.", 'odecet-' . $kind];
                    continue 2;
                }
                $lines = rzu_split($left, $use) + $fixed;
                $info['unit'] = 'm³';
                break;
            case 'tv_ohrev':
                $use = array_map('floatval', $read);
                if (array_sum($use) <= 0) {
                    $err[] = ["$n: součet odečtů je nula, náklad není podle čeho rozdělit.", 'odecet-tv'];
                    continue 2;
                }
                $info['base_sum'] = (int) round($total * 0.3);
                $base = rzu_split($info['base_sum'], $areas);
                [$fixed, $left] = $nr ? rzu_no_reading($total - $info['base_sum'], $areas, $nr) : [[], $total - $info['base_sum']];
                $cons = rzu_split($left, $use) + $fixed;
                foreach ($ids as $id) {
                    $lines[$id] = $base[$id] + $cons[$id];
                }
                $info['unit'] = 'm³';
                break;
            case 'teplo':
                if ($s['base'] < 30 || $s['base'] > 70) {
                    $err[] = ["$n: základní složka musí být 30 až 70 % (vyhláška stanoví 40, 50 nebo 60 % a dovoluje odchylku 10 bodů).", 'sluzby'];
                    continue 2;
                }
                $use = array_map('floatval', $read);
                $h = rzu_heat($total, (float) $s['base'], $areas, $use, $nr);
                if ($h['error'] !== '') {
                    $err[] = [$h['error'], 'odecet-teplo'];
                    continue 2;
                }
                $lines = $h['lines'];
                $base = $h['base'];
                $info['base_sum'] = array_sum($base);
                $info['limited'] = $h['limited'];
                $info['unit'] = 'dílků';
                break;
            case 'rucne':
                $man = array_map(fn($id) => $c['units'][$id]['man'][$sid] ?? null, $ids);
                if ($bad = array_keys(array_filter($man, fn($v) => $v === null))) {
                    $err[] = ["$n: chybí částka u jednotek " . $names($bad) . '. Kdo nic neplatí, má 0.', 'castka-' . $sid];
                    continue 2;
                }
                $lines = array_map(fn($v) => (int) round($v * 100), $man);
                $diff = array_sum($lines) - $total;
                if ($diff !== 0) {
                    // Firma zaokrouhluje každou jednotku zvlášť: rozdíl do haléře na jednotku je v pořádku.
                    if (abs($diff) > count($ids)) {
                        $err[] = ["$n: součet částek jednotek (" . modf_money(array_sum($lines) / 100, 2) . ') nesedí s nákladem domu (' . modf_money($total / 100, 2) . ').', 'castka-' . $sid];
                        continue 2;
                    }
                    $info['total'] = array_sum($lines);
                }
                break;
        }
        $info['units_sum'] = array_sum($use);
        $info['area_sum'] = $base ? array_sum($areas) : 0.0;
        $svc[$sid] = $info;
        foreach ($lines as $id => $h) {
            $rows[$id]['lines'][$sid] = ['cost' => $h, 'use' => $use[$id] ?? null, 'base' => $base[$id] ?? 0, 'nr' => isset($nr[$id]), 'limit' => $info['limited'][$id] ?? ''];
            $rows[$id]['cost'] += $h;
        }
    }
    if ($zero) {
        $warn[] = ['Bez nákladu ' . (count($zero) === 1 ? 'je služba ' : 'jsou služby ') . implode(', ', $zero) . '. Co dům nemá, smažte.', 'sluzby'];
    }
    $advTotal = 0;
    $advIn = [];   // jen zálohy, které výbor vidí a může opravit (služba s vlastní zálohou, jednotka v jejím rozsahu)
    foreach ($c['services'] as $sid => $s) {
        $advIn[$sid] = $s['with'] ? [] : rzu_column_units($c, 'zaloha-' . $sid, $units);
    }
    foreach ($rows as $id => &$r) {
        foreach ($c['services'] as $sid => $s) {
            $a = isset($advIn[$sid][$id]) ? (int) round(((float) ($c['units'][$id]['adv'][$sid] ?? 0)) * 100) : 0;
            if ($a && !isset($r['lines'][$sid])) {
                $r['lines'][$sid] = ['cost' => 0, 'use' => null, 'base' => 0, 'nr' => false, 'limit' => ''];
            }
            if (isset($r['lines'][$sid])) {
                $r['lines'][$sid]['adv'] = $a;
            }
            $r['adv'] += $a;
        }
        $advTotal += $r['adv'];
        $exact = $r['adv'] - $r['cost'];
        $r['result'] = rzu_round_crown($exact);
        $r['rounding'] = $r['result'] - $exact;
    }
    unset($r);
    if ($c['services'] && $advTotal === 0) {
        $warn[] = ['Nejsou zadané žádné zálohy – všem jednotkám by vyšel nedoplatek ve výši celého nákladu.', 'zalohy'];
    }
    return ['errors' => $err, 'warnings' => $warn, 'services' => $svc, 'rows' => $rows,
        'cost' => array_sum(array_column($rows, 'cost')), 'adv' => $advTotal, 'result' => array_sum(array_column($rows, 'result'))];
}
/** Návrh měsíční zálohy na další období: dvanáctina nákladu s rezervou 5 %, nahoru na desetikoruny (v haléřích nákladu, vrací Kč). */
function rzu_next_advance(int $cost, int $months = 12): int
{
    return $cost <= 0 ? 0 : (int) (ceil($cost * 1.05 / max(1, $months) / 1000) * 10);
}
/** Počet měsíců zúčtovacího období. */
function rzu_months(array $s): int
{
    [$y1, $m1] = array_map('intval', explode('-', $s['period_from']));
    [$y2, $m2] = array_map('intval', explode('-', $s['period_to']));
    return max(1, ($y2 - $y1) * 12 + $m2 - $m1 + 1);
}
