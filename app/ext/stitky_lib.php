<?php
declare(strict_types=1);

/*
 * Štítky na zvonky a schránky (11/2026): tisk jmenovek do zvonkového tabla a na poštovní schránky z administrace
 * (Jednotky → Štítky na zvonky). Edice Zdarma má jednu šablonu, Standard a vyšší libovolně (PLAN_FEATURES 'stitky').
 *
 * - Šablona (label_templates.data, JSON): rozměr štítku v mm, počet sloupců × řádků na arch A4, okraje a mezery,
 *   písmo, co se tiskne, pořadí, filtr na vchod, kalibrace tiskárny (posun X/Y v mm) a ořezové značky.
 * - Jména se berou živě z evidence: pole „Vlastník dle evidence“ (units.owner_note, z katastru ve tvaru „Příjmení Jméno“),
 *   nebo z účtů vlastníků na webu; u jednotky s nájemníkem lze tisknout nájemníka.
 * - Ruční text a vynechání jednotky (label_overrides) platí pro všechny šablony – jméno na zvonek jen se souhlasem obyvatele.
 * - Volba obyvatele (label_prefs, Můj účet → Jmenovka na zvonku): jméno podle evidence / vlastní text / jen číslo jednotky.
 *   Ruční úprava výboru má přednost. Šablona s volbou „Jména jen se souhlasem“ tiskne u jednotek bez volby jen číslo.
 * - Tisk přes prohlížeč: stránka s @page A4 bez okrajů a pozicemi v mm. CSP nepovoluje vložené styly, proto rozměry
 *   šablony posílá samostatná adresa …/styl.css (stitky_css).
 */

const STITKY_A4 = [210.0, 297.0];
const STITKY_FONTS = [
    'sans' => ['Bezpatkové (Arial)', 'Arial, "Helvetica Neue", Helvetica, sans-serif'],
    'narrow' => ['Úzké (Arial Narrow)', '"Arial Narrow", "Roboto Condensed", "Liberation Sans Narrow", Arial, sans-serif'],
    'serif' => ['Patkové (Times)', '"Times New Roman", Times, "Liberation Serif", serif'],
    'mono' => ['Strojové (Courier)', '"Courier New", Courier, "Liberation Mono", monospace'],
];
const STITKY_NAMES = ['prijmeni' => 'Příjmení', 'cele' => 'Jméno a příjmení', 'zadne' => 'Bez jména (jen číslo jednotky)'];
const STITKY_ORDERS = ['cislo' => 'Podle čísla jednotky', 'vchod' => 'Podle vchodu, pak čísla', 'patro' => 'Podle patra (zdola nahoru)', 'patro_desc' => 'Podle patra (shora dolů, jako na tablu)'];
const STITKY_SOURCES = ['evidence' => 'Vlastník dle evidence (z katastru)', 'ucty' => 'Účty vlastníků na webu'];
/** Výchozí šablona: štítek 60 × 18 mm, 3 × 14 na arch A4 (vycentrováno). */
const STITKY_DEFAULT = [
    'name' => 'Zvonkové tablo', 'w' => 60.0, 'h' => 18.0, 'cols' => 3, 'rows' => 14, 'mt' => 22.5, 'ml' => 15.0, 'gx' => 0.0, 'gy' => 0.0,
    'font' => 'sans', 'size' => 14, 'bold' => 1, 'align' => 'center',
    'names' => 'prijmeni', 'all' => 1, 'family' => 1, 'number' => 0, 'source' => 'evidence', 'note_order' => 'prijmeni', 'tenant' => 0,
    'order' => 'vchod', 'entrance' => '*', 'ox' => 0.0, 'oy' => 0.0, 'marks' => 1, 'start' => 1, 'consent' => 0,
];
/** Volba obyvatele, co má být na jeho zvonku a schránce. */
const STITKY_PREFS = ['name' => 'Jméno podle evidence', 'own' => 'Vlastní text', 'number' => 'Jen číslo jednotky (bez jména)'];
/** Tituly, které se na jmenovku netisknou. */
const STITKY_TITLES = ['ing', 'mgr', 'bc', 'mudr', 'judr', 'phdr', 'rndr', 'mvdr', 'paeddr', 'doc', 'prof', 'dr', 'ph.d', 'phd', 'csc', 'drsc', 'mba', 'dis', 'arch', 'ing.arch', 'th.d', 'llm', 'msc'];

/** Tabulky modulu (jednou za požadavek a databázi). */
function stitky_ready(?PDO $pdo = null): void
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
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS label_templates ($id, name {$s(80)}, data {$s(4000)}, created_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS label_overrides (unit_id INT NOT NULL PRIMARY KEY, text {$s(120)}, skip $int)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS label_prefs (unit_id INT NOT NULL PRIMARY KEY, choice {$s(10)}, text {$s(120)}, user_id $int, updated_at {$s(19)})$end");
}

// ---------- Šablony ----------

/** Šablona ze vstupu (formulář, JSON) s hodnotami v rozumných mezích. */
function stitky_normalize(array $in): array
{
    $t = STITKY_DEFAULT;
    $num = function (string $k, float $min, float $max) use ($in, &$t) {
        if (isset($in[$k]) && is_scalar($in[$k]) && trim((string) $in[$k]) !== '') {
            $v = (float) str_replace(',', '.', (string) $in[$k]);
            $t[$k] = round(max($min, min($max, $v)), 1);
        }
    };
    $int = function (string $k, int $min, int $max) use ($in, &$t) {
        if (isset($in[$k]) && is_scalar($in[$k]) && trim((string) $in[$k]) !== '') {
            $t[$k] = max($min, min($max, (int) $in[$k]));
        }
    };
    $pick = function (string $k, array $allowed) use ($in, &$t) {
        if (isset($in[$k]) && is_scalar($in[$k]) && in_array((string) $in[$k], $allowed, true)) {
            $t[$k] = (string) $in[$k];
        }
    };
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')));
    $t['name'] = $name !== '' ? mb_substr($name, 0, 80) : STITKY_DEFAULT['name'];
    $num('w', 10, 200);
    $num('h', 5, 150);
    $int('cols', 1, 10);
    $int('rows', 1, 40);
    $num('mt', 0, 100);
    $num('ml', 0, 100);
    $num('gx', 0, 50);
    $num('gy', 0, 50);
    $pick('font', array_keys(STITKY_FONTS));
    $int('size', 5, 48);
    $pick('align', ['left', 'center']);
    $pick('names', array_keys(STITKY_NAMES));
    $pick('order', array_keys(STITKY_ORDERS));
    $pick('source', array_keys(STITKY_SOURCES));
    $pick('note_order', ['prijmeni', 'jmeno']);
    $num('ox', -20, 20);
    $num('oy', -20, 20);
    $int('start', 1, 400);
    foreach (['bold', 'all', 'family', 'number', 'tenant', 'marks', 'consent'] as $k) {
        if (array_key_exists($k, $in)) {
            $t[$k] = !empty($in[$k]) && (string) $in[$k] !== '0' ? 1 : 0;
        }
    }
    if (isset($in['entrance']) && is_scalar($in['entrance'])) {
        $e = (string) $in['entrance'];
        $t['entrance'] = $e === '*' || in_array($e, entrances(), true) ? $e : '*';
    }
    $t['start'] = min($t['start'], $t['cols'] * $t['rows']);
    return $t;
}
/** Šablony domu: [id => šablona + 'id']. */
function stitky_templates(): array
{
    stitky_ready();
    $out = [];
    foreach (all('SELECT * FROM label_templates ORDER BY id') as $r) {
        $out[(int) $r['id']] = ['id' => (int) $r['id']] + stitky_normalize((array) (json_decode((string) $r['data'], true) ?: []) + ['name' => $r['name']]);
    }
    return $out;
}
function stitky_template(int $id): ?array
{
    return stitky_templates()[$id] ?? null;
}
/** Smí dům založit další šablonu? Zdarma jednu, Standard a vyšší libovolně (i ve zkoušce funkce). */
function stitky_can_add(): bool
{
    stitky_ready();
    return plan_has('stitky') || (int) val('SELECT COUNT(*) FROM label_templates') === 0;
}
/** Uloží šablonu ($id = 0 nová). Vrací id, nebo text chyby. */
function stitky_save(int $id, array $in): int|string
{
    stitky_ready();
    $t = stitky_normalize($in);
    $data = json_encode(array_diff_key($t, ['name' => 1, 'id' => 1]), JSON_UNESCAPED_UNICODE);
    if ($id) {
        if (!stitky_template($id)) {
            return 'Šablona neexistuje.';
        }
        q('UPDATE label_templates SET name = ?, data = ? WHERE id = ?', [$t['name'], $data, $id]);
        return $id;
    }
    if (!stitky_can_add()) {
        return shop_text('Edice ' . EDITIONS[plan_edition()] . ' má jednu šablonu štítků. Upravte stávající, nebo pro další šablony přejděte na edici Standard.');
    }
    q('INSERT INTO label_templates (name, data, created_at) VALUES (?,?,?)', [$t['name'], $data, date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
function stitky_delete(int $id): void
{
    stitky_ready();
    q('DELETE FROM label_templates WHERE id = ?', [$id]);
}

/** Upozornění, když se štítky na arch nevejdou (jen rada, uložit jde i tak). */
function stitky_warnings(array $t): array
{
    $out = [];
    $w = $t['ml'] + $t['cols'] * $t['w'] + ($t['cols'] - 1) * $t['gx'];
    $h = $t['mt'] + $t['rows'] * $t['h'] + ($t['rows'] - 1) * $t['gy'];
    $mm = fn(float $v) => str_replace('.', ',', (string) round($v, 1)) . ' mm';
    if ($w > STITKY_A4[0]) {
        $out[] = 'Štítky přesahují šířku archu A4 o ' . $mm($w - STITKY_A4[0]) . ' – zmenšete šířku, počet sloupců nebo levý okraj.';
    }
    if ($h > STITKY_A4[1]) {
        $out[] = 'Štítky přesahují výšku archu A4 o ' . $mm($h - STITKY_A4[1]) . ' – zmenšete výšku, počet řádků nebo horní okraj.';
    }
    if ($t['size'] * 0.3528 > $t['h'] - 1) {
        $out[] = 'Písmo ' . $t['size'] . ' bodů je vyšší než štítek – zvolte menší velikost.';
    }
    return $out;
}

// ---------- Jména ----------

/**
 * Osoby z textu: [['first' => …, 'last' => …], …]. Rozdělí „a“, středníkem, čárkou i novým řádkem, vynechá údaje
 * v závorkách (podíly, SJM) a tituly. $order = 'prijmeni' (katastr: „Novák Petr“) nebo 'jmeno' („Petr Novák“).
 * Právnická osoba (s.r.o., a.s., družstvo…) zůstane celá jako příjmení.
 */
function stitky_people(string $text, string $order = 'prijmeni'): array
{
    $text = preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', $text);
    $out = [];
    foreach (preg_split('/\s*(?:;|\n|,(?!\s*(?:s\.\s*r\.\s*o|a\.\s*s|spol|v\.\s*o\.\s*s|z\.\s*s|o\.\s*p\.\s*s|ph\.?\s*d|csc|mba|dis)\b)|\s+a\s+|\s*&\s*)\s*/iu', $text) as $part) {
        $part = trim(preg_replace('/\s+/u', ' ', $part), " ,\t");
        $part = preg_replace('/^(?:SJM|SJ|BSM)\s+/u', '', $part);   // katastr: „SJ Novák Petr a Nováková Marie“ (společné jmění manželů)
        if ($part === '') {
            continue;
        }
        if (preg_match('/\b(s\.\s*r\.\s*o|a\.\s*s|spol|družstvo|společenství|svj|obec|město|městská|kraj|česká republika|v\.\s*o\.\s*s|z\.\s*s|o\.\s*p\.\s*s|nadace|spolek)\b/iu', $part)) {
            $out[] = ['first' => '', 'last' => $part];
            continue;
        }
        $words = array_values(array_filter(array_map(fn($w) => trim($w, ','), explode(' ', $part)), fn($w) => $w !== '' && !in_array(mb_strtolower(rtrim($w, '.')), STITKY_TITLES, true)));
        if (!$words) {
            continue;
        }
        if (count($words) === 1) {
            $out[] = ['first' => '', 'last' => $words[0]];
        } elseif ($order === 'jmeno') {
            $out[] = ['first' => implode(' ', array_slice($words, 0, -1)), 'last' => $words[count($words) - 1]];
        } else {
            $out[] = ['first' => implode(' ', array_slice($words, 1)), 'last' => $words[0]];
        }
    }
    // Stejná osoba dvakrát (např. dva řádky evidence) se tiskne jednou.
    $seen = [];
    return array_values(array_filter($out, function ($p) use (&$seen) {
        $k = mb_strtolower($p['first'] . '|' . $p['last']);
        return !isset($seen[$k]) && ($seen[$k] = true);
    }));
}
/**
 * Mužská a ženská podoba téhož příjmení? (Novák/Nováková, Svoboda/Svobodová, Šimek/Šimková, Němec/Němcová, Havel/Havlová,
 * Černý/Černá; nesklonná Jirků/Jirků i stejné příjmení dvou žen.) Pravidlem v PHP – bez AI, nic neopouští server.
 */
function stitky_same_family(string $a, string $b): bool
{
    $a = mb_strtolower($a);
    $b = mb_strtolower($b);
    if ($a === $b) {
        return true;
    }
    foreach ([[$a, $b], [$b, $a]] as [$m, $f]) {
        $cand = [$m . 'ová', $m . 'á'];
        if (preg_match('/^(.+)[aeo]$/u', $m, $x)) {
            $cand[] = $x[1] . 'ová';
        }
        if (preg_match('/^(.+)e([kcl])$/u', $m, $x)) {
            $cand[] = $x[1] . $x[2] . 'ová';
        }
        if (preg_match('/^(.+)ý$/u', $m, $x)) {
            $cand[] = $x[1] . 'á';
        }
        if (in_array($f, $cand, true)) {
            return true;
        }
    }
    return false;
}
/**
 * Rodina jedním jménem: „Novákovi“, „Černí“ – když jsou na jednotce dva a víc lidí s jedním příjmením (manželé, rodiče
 * s dětmi). Návrh odvodí z ženské podoby (Nováková → Novákovi, Černá → Černí); bez ní (dva muži) nic nenavrhne.
 * Vrací [příjmení rodiny, křestní jména] nebo null.
 */
function stitky_family(array $people): ?array
{
    if (count($people) < 2) {
        return null;
    }
    foreach ($people as $p) {
        if (!stitky_same_family($people[0]['last'], $p['last']) || preg_match('/[\s.\d]/u', $p['last'])) {
            return null;   // jiné příjmení, firma nebo dvojité příjmení
        }
    }
    $lasts = array_column($people, 'last');
    $fem = null;
    foreach ($lasts as $l) {
        if (preg_match('/(ová|á)$/u', $l) && ($fem === null || mb_strlen($l) > mb_strlen($fem))) {
            $fem = $l;
        }
    }
    if ($fem === null) {
        $same = count(array_unique(array_map('mb_strtolower', $lasts))) === 1 && preg_match('/[ůíoe]$/u', $lasts[0]);
        return $same ? [$lasts[0], array_column($people, 'first')] : null;   // nesklonné (Jirků, Krejčí) zůstává
    }
    if (preg_match('/^(.+)ová$/u', $fem, $x)) {
        $family = $x[1] . 'ovi';
    } elseif (preg_match('/^(.+)á$/u', $fem, $x)) {
        $family = $x[1] . 'í';
    } else {
        return null;
    }
    return [$family, array_column($people, 'first')];
}
/** Text jmenovky z osob podle šablony („Novák, Nováková“ / „Petr Novák, Marie Nováková“ / s rodinou „Novákovi“). */
function stitky_format(array $people, array $t): string
{
    if ($t['names'] === 'zadne' || !$people) {
        return '';
    }
    if ($t['all'] && !empty($t['family']) && ($fam = stitky_family($people))) {
        [$family, $firsts] = $fam;
        $firsts = array_values(array_filter($firsts, fn($f) => $f !== ''));
        if ($t['names'] === 'cele' && count($firsts) === count($people) && count($firsts) <= 3) {
            $last = array_pop($firsts);
            return ($firsts ? implode(', ', $firsts) . ' a ' : '') . $last . ' ' . $family;
        }
        return $family;
    }
    if (!$t['all']) {
        $people = [$people[0]];
    }
    $parts = [];
    foreach ($people as $p) {
        $parts[] = $t['names'] === 'cele' ? trim($p['first'] . ' ' . $p['last']) : $p['last'];
    }
    return implode(', ', array_values(array_unique($parts)));
}

/** Volby obyvatel: [unit_id => ['choice', 'text', 'user_id', 'updated_at']]. */
function stitky_prefs(): array
{
    stitky_ready();
    $out = [];
    foreach (all('SELECT * FROM label_prefs') as $r) {
        $out[(int) $r['unit_id']] = $r;
    }
    return $out;
}
/** Uloží volbu obyvatele pro jeho jednotku. Vrací chybu, nebo ''. */
function stitky_pref_save(int $userId, int $unitId, string $choice, string $text): string
{
    stitky_ready();
    if (!val('SELECT 1 FROM user_units WHERE user_id = ? AND unit_id = ?', [$userId, $unitId])) {
        return 'K této jednotce nemáte přístup.';
    }
    if (!isset(STITKY_PREFS[$choice])) {
        return 'Vyberte, co má být na zvonku.';
    }
    $text = $choice === 'own' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 60) : '';
    if ($choice === 'own' && $text === '') {
        return 'Napište text jmenovky (např. Novákovi).';
    }
    q('DELETE FROM label_prefs WHERE unit_id = ?', [$unitId]);
    q('INSERT INTO label_prefs (unit_id, choice, text, user_id, updated_at) VALUES (?,?,?,?,?)', [$unitId, $choice, $text, $userId, date('Y-m-d H:i:s')]);
    return '';
}
/** Jednotky (z $unitIds), u kterých obyvatel ještě nezvolil, co má být na zvonku. */
function stitky_pref_missing(array $unitIds): array
{
    if (!$unitIds) {
        return [];
    }
    $prefs = stitky_prefs();
    return array_values(array_filter(array_map('intval', $unitIds), fn($id) => !isset($prefs[$id])));
}

/** Ruční texty a vynechané jednotky: [unit_id => ['text' => …, 'skip' => bool]]. */
function stitky_overrides(): array
{
    stitky_ready();
    $out = [];
    foreach (all('SELECT * FROM label_overrides') as $r) {
        $out[(int) $r['unit_id']] = ['text' => (string) $r['text'], 'skip' => (int) $r['skip'] === 1];
    }
    return $out;
}
/** Uloží ruční texty a vynechání jen pro jednotky $unitIds (ty, které byly ve formuláři vidět). */
function stitky_overrides_save(array $unitIds, array $texts, array $skips): void
{
    stitky_ready();
    foreach ($unitIds as $uid) {
        $uid = (int) $uid;
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($texts[$uid] ?? ''))), 0, 120);
        $skip = !empty($skips[$uid]) ? 1 : 0;
        q('DELETE FROM label_overrides WHERE unit_id = ?', [$uid]);
        if ($text !== '' || $skip) {
            q('INSERT INTO label_overrides (unit_id, text, skip) VALUES (?,?,?)', [$uid, $text, $skip]);
        }
    }
}

/**
 * Jmenovky podle šablony, v pořadí tisku: [['unit_id', 'unit', 'number', 'auto', 'text', 'skip', 'tenant', 'floor'], …].
 * Obsahuje i vynechané jednotky (editor je ukazuje); tisk bere jen ty bez 'skip' (stitky_print_labels).
 */
function stitky_labels(array $t, ?array $overrides = null, ?array $prefs = null): array
{
    $overrides ??= stitky_overrides();
    $prefs ??= stitky_prefs();
    $units = all('SELECT * FROM units');
    $accounts = [];
    foreach (all('SELECT uu.unit_id, u.name, u.kind FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1 ORDER BY u.id') as $a) {
        $accounts[(int) $a['unit_id']][$a['kind'] === 'tenant' ? 'tenant' : 'owner'][] = (string) $a['name'];
    }
    $out = [];
    foreach ($units as $un) {
        if ($t['entrance'] !== '*' && (string) $un['entrance'] !== $t['entrance']) {
            continue;
        }
        $uid = (int) $un['id'];
        $fromAccounts = fn(string $kind) => stitky_people(implode('; ', $accounts[$uid][$kind] ?? []), 'jmeno');
        $tenant = false;
        if ($t['tenant'] && ($people = $fromAccounts('tenant'))) {
            $tenant = true;
        } elseif ($t['source'] === 'ucty') {
            $people = $fromAccounts('owner') ?: stitky_people((string) $un['owner_note'], $t['note_order']);
        } else {
            $people = stitky_people((string) $un['owner_note'], $t['note_order']) ?: $fromAccounts('owner');
        }
        $auto = stitky_format($people, $t);
        $ov = $overrides[$uid] ?? ['text' => '', 'skip' => false];
        // Volba obyvatele: vlastní text, nebo jen číslo jednotky; bez volby a se šablonou „jen se souhlasem“ také jen číslo.
        $pref = $prefs[$uid]['choice'] ?? '';
        // „Jen číslo“: text prázdný a štítek nese číslo jednotky (i když šablona čísla jinak netiskne) – číslo se tak nevytiskne dvakrát.
        $numberOnly = $ov['text'] === '' && ($pref === 'number' || ($pref === '' && !empty($t['consent'])));
        $text = match (true) {
            $ov['text'] !== '' => $ov['text'],
            $numberOnly => '',
            $pref === 'own' => (string) $prefs[$uid]['text'],
            default => $auto,
        };
        $out[] = ['unit_id' => $uid, 'unit' => unit_name($un), 'number' => unit_name($un), 'entrance' => (string) $un['entrance'], 'floor' => (string) $un['floor'],
            'num' => (string) $un['number'], 'auto' => $auto, 'text' => $text, 'own' => $ov['text'] !== '', 'skip' => $ov['skip'], 'tenant' => $tenant, 'pref' => $pref, 'number_only' => $numberOnly];
    }
    $cmp = fn(string $a, string $b) => [(float) $a, $a] <=> [(float) $b, $b];
    usort($out, function ($a, $b) use ($t, $cmp) {
        return match ($t['order']) {
            'cislo' => $cmp($a['num'], $b['num']) ?: strcmp($a['entrance'], $b['entrance']),
            'patro' => $cmp($a['floor'], $b['floor']) ?: (strcmp($a['entrance'], $b['entrance']) ?: $cmp($a['num'], $b['num'])),
            'patro_desc' => $cmp($b['floor'], $a['floor']) ?: (strcmp($a['entrance'], $b['entrance']) ?: $cmp($a['num'], $b['num'])),
            default => strcmp($a['entrance'], $b['entrance']) ?: $cmp($a['num'], $b['num']),
        };
    });
    return $out;
}
/** Jmenovky k tisku: bez vynechaných a bez prázdných (jednotka bez jména a bez čísla). */
function stitky_print_labels(array $t, array $labels): array
{
    return array_values(array_filter($labels, fn($l) => !$l['skip'] && ($l['text'] !== '' || !empty($l['number_only']) || $t['number'] || $t['names'] === 'zadne')));
}
/** Rozložení na archy: [[pozice => jmenovka|null, …], …]. Prvních start−1 pozic prvního archu zůstane prázdných (načatý arch). */
function stitky_sheets(array $t, array $labels): array
{
    $per = $t['cols'] * $t['rows'];
    $cells = array_merge(array_fill(0, max(0, $t['start'] - 1), null), $labels);
    if (!$labels) {
        return [];
    }
    return array_map(fn($chunk) => array_pad($chunk, $per, null), array_chunk($cells, $per));
}

// ---------- Tisk ----------

/** Levý horní roh štítku na pozici $i v mm (včetně kalibrace): [x, y]. */
function stitky_pos(array $t, int $i): array
{
    $c = $i % $t['cols'];
    $r = intdiv($i, $t['cols']);
    return [$t['ml'] + $t['ox'] + $c * ($t['w'] + $t['gx']), $t['mt'] + $t['oy'] + $r * ($t['h'] + $t['gy'])];
}
/**
 * Ořezové značky na okrajích archu v prodloužení hran štítků: [[x, y, šířka, výška], …] v mm.
 * Značka končí 1 mm před štítkem a je dlouhá nejvýš 5 mm; kde okraj na značku nestačí, chybí.
 */
function stitky_marks(array $t): array
{
    if (!$t['marks']) {
        return [];
    }
    $line = 0.2;
    $out = [];
    [$x0, $y0] = stitky_pos($t, 0);
    $x1 = $x0 + $t['cols'] * $t['w'] + ($t['cols'] - 1) * $t['gx'];
    $y1 = $y0 + $t['rows'] * $t['h'] + ($t['rows'] - 1) * $t['gy'];
    $xs = $ys = [];
    for ($c = 0; $c < $t['cols']; $c++) {
        $xs[] = $x0 + $c * ($t['w'] + $t['gx']);
        $xs[] = $x0 + $c * ($t['w'] + $t['gx']) + $t['w'];
    }
    for ($r = 0; $r < $t['rows']; $r++) {
        $ys[] = $y0 + $r * ($t['h'] + $t['gy']);
        $ys[] = $y0 + $r * ($t['h'] + $t['gy']) + $t['h'];
    }
    $xs = array_values(array_unique(array_map(fn($v) => round($v, 2), $xs)));
    $ys = array_values(array_unique(array_map(fn($v) => round($v, 2), $ys)));
    $len = fn(float $space) => min(5.0, $space - 1.0);
    // nahoře a dole: svislé čárky
    foreach ([[0.0, $y0 - 1.0], [$y1 + 1.0, STITKY_A4[1]]] as $k => [$from, $to]) {
        $l = $len($k === 0 ? $y0 : STITKY_A4[1] - $y1);
        if ($l >= 2) {
            foreach ($xs as $x) {
                $out[] = [round($x - $line / 2, 2), round($k === 0 ? $to - $l : $from, 2), $line, round($l, 2)];
            }
        }
    }
    // vlevo a vpravo: vodorovné čárky
    foreach ([0, 1] as $k) {
        $l = $len($k === 0 ? $x0 : STITKY_A4[0] - $x1);
        if ($l >= 2) {
            foreach ($ys as $y) {
                $out[] = [round($k === 0 ? $x0 - 1.0 - $l : $x1 + 1.0, 2), round($y - $line / 2, 2), round($l, 2), $line];
            }
        }
    }
    return $out;
}
/** CSS tiskové stránky šablony (rozměry v mm; CSP nepovoluje vložené styly). */
function stitky_css(array $t): string
{
    $mm = fn(float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') . 'mm';
    $per = $t['cols'] * $t['rows'];
    // Běžný tisk webu má okraje (@page v style.css); tento styl se vkládá za style.css (layout_bare), takže nulové okraje archu mají přednost.
    $css = "@page { size: A4 portrait; margin: 0; }\n";
    $css .= '.stitky-sheet { width: ' . $mm(STITKY_A4[0]) . '; height: ' . $mm(STITKY_A4[1]) . "; }\n";
    $css .= '.stitky-l { width: ' . $mm($t['w']) . '; height: ' . $mm($t['h']) . '; font-family: ' . STITKY_FONTS[$t['font']][1] . '; font-size: ' . $t['size'] . 'pt; font-weight: ' . ($t['bold'] ? 700 : 400)
        . '; justify-content: ' . ($t['align'] === 'left' ? 'flex-start' : 'center') . '; text-align: ' . $t['align'] . "; }\n";
    for ($i = 0; $i < $per; $i++) {
        [$x, $y] = stitky_pos($t, $i);
        $css .= '.stitky-l.p' . $i . ' { left: ' . $mm($x) . '; top: ' . $mm($y) . "; }\n";
    }
    foreach (stitky_marks($t) as $k => [$x, $y, $w, $h]) {
        $css .= '.stitky-m.m' . $k . ' { left: ' . $mm($x) . '; top: ' . $mm($y) . '; width: ' . $mm($w) . '; height: ' . $mm($h) . "; }\n";
    }
    return $css;
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'stitky_ready', 'tables' => ['label_templates', 'label_overrides', 'label_prefs']];

/** Používá dům štítky na zvonky (má aspoň jednu šablonu)? Jen pak web obyvatele na volbu upozorní. */
function stitky_in_use(): bool
{
    stitky_ready();
    return (bool) val('SELECT 1 FROM label_templates LIMIT 1');
}
/** Rámeček v Můj účet: co má být na zvonku a schránce u každé jednotky uživatele. */
function stitky_pref_box(array $u): string
{
    if (support_mode() || !empty($_SESSION['partner'])) {
        return '';
    }
    $units = all('SELECT un.* FROM units un JOIN user_units uu ON uu.unit_id = un.id WHERE uu.user_id = ? ORDER BY un.entrance, un.number + 0', [(int) $u['id']]);
    if (!$units) {
        return '';
    }
    $prefs = stitky_prefs();
    ob_start();
    require __DIR__ . '/../views/ext/stitky/_pref.php';
    return (string) ob_get_clean();
}

