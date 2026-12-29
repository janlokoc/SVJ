<?php
declare(strict_types=1);

/*
 * Korespondenční adresy vlastníků (všechny edice, i bez dopisů poštou). Vlastník v domě nemusí bydlet a v katastru bývá trvalá adresa,
 * proto je korespondenční adresa samostatný údaj (tabulka owner_addresses): zadá ji vlastník v Můj účet, nebo ji zapíše výbor.
 * - Patří k jednotce a jménu. Po změně vlastníka jméno nesedí a adresa bývalého vlastníka se nenabídne.
 * - Import z katastru přepisuje units.owner_contact, tabulku owner_addresses ne.
 * - Kam dopis (rozhodnutí provozovatele 28. 12. 2026): korespondenční adresa, a když ji nemáme, ta z katastru (evidence jednotek).
 *   Výbor může u dopisu zvolit i adresu domu nebo zadat jinou. Adresa domu se sama nevybere.
 * Právo: vlastník oznamuje společenství jméno a bydliště (§ 1177 občanského zákoníku), kdo na uvedené bydliště v dobré víře spoléhá, je chráněn (§ 80).
 * Kterou adresu použít, když vlastník nic neoznámil, zákon výslovně neříká; mohou to určit stanovy.
 */

/** Adresa, která nepatří žádnému vlastníkovi z evidence, se po této době smaže. */
const ADR_KEEP_MONTHS = 12;

$GLOBALS['EXT_ADMIN_NAV']['/admin/adresy'] = ['Korespondenční adresy', 'Dům a lidé'];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'adr_ready', 'tables' => ['owner_addresses']];
$GLOBALS['EXT_DAILY'][] = 'adr_cleanup';
$GLOBALS['EXT_UNIT_PANELS']['adresy'] = 'adr_unit_panel';

function adr_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($mysql ? $pdo->query("SHOW TABLES LIKE 'owner_addresses'")->fetch() : $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'owner_addresses'")->fetch()) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    // source: vlastnik (zadal sám), vybor (zapsal výbor), dotaz (jen záznam, že jsme se zeptali e-mailem; adresa prázdná)
    $pdo->exec('CREATE TABLE owner_addresses (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT')
        . ", unit_id $int, user_id $int, source {$s(10)}, name {$s(120)}, street {$s(45)}, zip {$s(5)}, city {$s(50)}, at {$s(19)})"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX owner_addresses_unit ON owner_addresses (unit_id)');
}

// ---------- Jména a adresy ----------

/** Jméno na obálku z evidence: bez „SJ“ a podílu „(1/2)“. */
function adr_clean_name(string $s): string
{
    return trim((string) preg_replace(['/^SJM?\s+/u', '/\s*\(\d+\s*\/\s*\d+\)\s*$/u'], '', trim($s)));
}
/** Slova jména bez titulů a pořadí: „Ing. Jan Novák“ i „Novák Jan“ => ['jan', 'novak']. */
function adr_name_words(string $s): array
{
    $s = strtr(mb_strtolower(adr_clean_name($s)), ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ľ' => 'l', 'ĺ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ř' => 'r', 'ŕ' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ü' => 'u', 'ý' => 'y', 'ž' => 'z']);
    $w = array_filter(preg_split('/[\s,;]+/u', $s) ?: [], fn($x) => $x !== '' && $x !== 'a' && !str_contains($x, '.') && !in_array($x, ['csc', 'phd', 'mba'], true));
    $w = array_values(array_unique($w));
    sort($w);
    return $w;
}
/** Tatáž osoba (nebo manželé zapsaní společně)? Jedno jméno musí být celé obsažené v druhém, aspoň dvě slova. */
function adr_same_person(string $a, string $b): bool
{
    [$a, $b] = [adr_name_words($a), adr_name_words($b)];
    if (!$a || !$b) {
        return false;
    }
    return $a === $b || (min(count($a), count($b)) >= 2 && (!array_diff($a, $b) || !array_diff($b, $a)));
}
/** Klíč adresy: stejný pro „Zahradní 12, 602 00 Brno“ psané různě velkými písmeny. */
function adr_key(array $a): string
{
    return substr(sha1(mb_strtolower(preg_replace('/\s+/u', ' ', trim($a['street']) . '|' . $a['zip'] . '|' . trim($a['city'])))), 0, 10);
}
function adr_text(array $a): string
{
    return $a['street'] . ', ' . ($a['zip'] !== '' ? substr($a['zip'], 0, 3) . ' ' . substr($a['zip'], 3) . ' ' : '') . $a['city'];
}
/**
 * Řádky evidence („Jméno: Ulice 1, 602 00 Brno“ nebo z katastru „Příjmení Jméno, Ulice 1, část obce, 60200 Brno“, manželé odděleni „|“).
 * @return list<array{name: string, street: string, zip: string, city: string, raw: string}>
 */
function adr_evidence(string $contact): array
{
    $out = [];
    foreach (preg_split('/\R|\s\|\s/u', trim($contact)) ?: [] as $raw) {
        $line = $raw = trim($raw);
        $name = '';
        if (preg_match('/^([^:\d]{2,120}):\s*(.+)$/u', $line, $m)) {
            [$name, $line] = [trim($m[1]), trim($m[2])];
        }
        [$street, $zip, $city] = acct_split_address($line);
        if ($zip === '') {
            continue;   // telefon, e-mail nebo neúplná adresa
        }
        $parts = array_values(array_filter(array_map('trim', explode(',', $street)), fn($p) => $p !== ''));
        $at = array_key_first(array_filter($parts, fn($p) => preg_match('/\d/', $p) === 1));
        if ($at !== null) {
            if ($name === '') {
                $name = implode(', ', array_slice($parts, 0, $at));
            }
            $street = $parts[$at];
            if (preg_match('/^(?:č\.?\s*p\.?\s*)?(\d+\S*)$/ui', $street, $m) && isset($parts[$at + 1])) {
                $street = $parts[$at + 1] . ' ' . $m[1];   // obec bez ulic: „č. p. 5, Lhotka“ => „Lhotka 5“
            }
        }
        $out[] = ['name' => adr_clean_name($name), 'street' => $street, 'zip' => $zip, 'city' => $city, 'raw' => $raw];
    }
    return $out;
}
/** Otisky řádků z posledního importu z katastru: podle nich se pozná, že adresa v evidenci je z katastru a nikdo ji neupravil. */
function adr_line_hash(string $line): string
{
    return substr(sha1(trim($line)), 0, 16);
}

// ---------- Uložené adresy ----------

/** Uloží adresu vlastníka. source 'vlastnik' (jedna na účet a jednotku) | 'vybor' (jedna na jméno a jednotku). */
function adr_save(int $unitId, string $source, array $a, int $userId): void
{
    adr_ready();
    foreach (all('SELECT id, user_id, name FROM owner_addresses WHERE unit_id = ? AND source = ?', [$unitId, $source]) as $o) {
        if ($source === 'vlastnik' ? (int) $o['user_id'] === $userId : adr_name_words($o['name']) === adr_name_words($a['name'])) {
            q('DELETE FROM owner_addresses WHERE id = ?', [$o['id']]);
        }
    }
    q('INSERT INTO owner_addresses (unit_id, user_id, source, name, street, zip, city, at) VALUES (?,?,?,?,?,?,?,?)',
        [$unitId, $userId, $source, mb_substr($a['name'], 0, 120), $a['street'], $a['zip'], $a['city'], date('Y-m-d H:i:s')]);
}
/** Smaže korespondenční adresu vlastníka jednotky (od něj i od výboru). */
function adr_forget(int $unitId, string $name): void
{
    adr_ready();
    foreach (all("SELECT id, name FROM owner_addresses WHERE unit_id = ? AND source IN ('vlastnik','vybor')", [$unitId]) as $r) {
        if (adr_same_person($r['name'], $name)) {
            q('DELETE FROM owner_addresses WHERE id = ?', [$r['id']]);
        }
    }
}
/** „602 00 Brno“ => ['60200', 'Brno']; nerozpoznané PSČ => ['', celý text]. */
function adr_split_city(string $s): array
{
    $s = trim((string) preg_replace('/\s+/u', ' ', $s));
    return preg_match('/^(\d{3}) ?(\d{2}),? +(\S.*)$/u', $s, $m) ? [$m[1] . $m[2], trim($m[3])] : ['', $s];
}
/** Chyba v adrese pro obálku, nebo ''. */
function adr_error(array $a): string
{
    return match (true) {
        trim($a['name']) === '' => 'chybí jméno',
        mb_strlen($a['name']) > 50 => 'jméno je delší než 50 znaků, zkraťte ho',
        trim($a['street']) === '' => 'chybí ulice a číslo',
        !preg_match('/\d/', $a['street']) => 'chybí číslo domu',
        mb_strlen($a['street']) > 45 => 'ulice je delší než 45 znaků, zkraťte ji',
        !preg_match('/^\d{5}$/', $a['zip']) || trim($a['city']) === '' => 'PSČ a obec zadejte jako „602 00 Brno“',
        mb_strlen($a['city']) > 50 => 'obec je delší než 50 znaků, zkraťte ji',
        default => '',
    };
}
/** Adresa z formuláře (street, city „602 00 Brno“) => [adresa, chyba]. */
function adr_input(array $in, string $name): array
{
    $f = fn(string $k) => trim((string) preg_replace('/\s+/u', ' ', is_string($in[$k] ?? null) ? mb_scrub($in[$k]) : ''));
    [$zip, $city] = adr_split_city($f('city'));
    $a = ['name' => mb_substr($name, 0, 120), 'street' => $f('street'), 'zip' => $zip, 'city' => $city];
    return [$a, trim($name) === '' ? 'chybí jméno' : adr_error(['name' => 'x'] + $a)];
}
/** Adresa, kterou zadal tento účet (nejnovější), nebo null. */
function adr_mine(int $userId): ?array
{
    adr_ready();
    return one("SELECT * FROM owner_addresses WHERE user_id = ? AND source = 'vlastnik' ORDER BY id DESC LIMIT 1", [$userId]);
}
/** Smí si účet zadat korespondenční adresu? Jen vlastník s jednotkou. */
function adr_can(array $u): bool
{
    return ($u['kind'] ?? '') === 'owner' && (bool) user_unit_ids((int) $u['id']);
}
/** Vlastník zadal svou adresu: platí pro všechny jeho jednotky. */
function adr_save_mine(array $u, array $a): void
{
    adr_ready();
    db()->beginTransaction();
    try {
        q("DELETE FROM owner_addresses WHERE user_id = ? AND source = 'vlastnik'", [$u['id']]);
        foreach (user_unit_ids((int) $u['id']) as $unitId) {
            adr_save((int) $unitId, 'vlastnik', ['name' => (string) $u['name']] + $a, (int) $u['id']);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}
/** Smazaný účet: s ním zmizí adresa, kterou si vlastník zadal. Co zapsal výbor, zůstává v evidenci. */
function adr_drop_account(int $userId): void
{
    adr_ready();
    q("DELETE FROM owner_addresses WHERE user_id = ? AND source IN ('vlastnik','dotaz')", [$userId]);
}
/** Vlastníci s e-mailem, kteří adresu nezadali a ještě jsme se jich neptali. */
function adr_to_ask(): array
{
    adr_ready();
    $known = array_flip(array_map('intval', array_column(all("SELECT DISTINCT user_id FROM owner_addresses WHERE source IN ('vlastnik','dotaz')"), 'user_id')));
    return array_values(array_filter(rcpt_users('owners', ''), fn($u) => !isset($known[(int) $u['id']]) && filter_var($u['email'], FILTER_VALIDATE_EMAIL) && user_unit_ids((int) $u['id'])));
}
/** Zeptá se vlastníků e-mailem, kam jim posílat dopisy. Vrací počet zpráv. */
function adr_ask(): int
{
    return mail_bulk(function (): int {
        $n = 0;
        foreach (adr_to_ask() as $u) {
            $ok = send_mail($u['email'], 'Kam Vám máme posílat dopisy? – ' . site('name'), "Dobrý den,\n\nv katastru bývá trvalá adresa, a na té nemusíte bydlet. Pokud chcete dopisy od společenství dostávat jinam, zadejte prosím svou korespondenční adresu na webu:\n\n"
                . absolute_url('/muj-ucet#korespondencni-adresa') . "\n\nAdresu uvidí jen výbor. Když Vám adresa z katastru vyhovuje, nemusíte dělat nic.");
            if ($ok) {
                q("INSERT INTO owner_addresses (unit_id, user_id, source, name, at) VALUES (?,?,'dotaz',?,?)", [(int) user_unit_ids((int) $u['id'])[0], $u['id'], mb_substr((string) $u['name'], 0, 120), date('Y-m-d H:i:s')]);
                $n++;
            }
        }
        return $n;
    });
}

// ---------- Komu kam ----------

/** Podklady pro všechny jednotky najednou: korespondenční adresy, otisky z katastru, vrácené dopisy a komu už šel dotaz v dopise. */
function adr_context(): array
{
    adr_ready();
    [$street, $zip, $city] = acct_split_address((string) setting('address'));
    $c = ['stored' => [], 'cadastre' => [], 'returned' => [], 'asked' => [], 'house' => ['name' => 'x', 'street' => $street, 'zip' => $zip, 'city' => $city]];
    foreach (all("SELECT * FROM owner_addresses WHERE source IN ('vlastnik','vybor') AND street <> '' ORDER BY at DESC, id DESC") as $r) {
        $c['stored'][(int) $r['unit_id']][] = $r;
    }
    foreach ((array) (cadastre_snapshot()['units'] ?? []) as $u) {
        foreach ((array) ($u['lines'] ?? []) as $h) {
            $c['cadastre'][$h] = true;
        }
    }
    if (!function_exists('dopisy_ready')) {
        return $c;
    }
    dopisy_ready();
    foreach (all("SELECT unit_id, name, street, zip, city, question, delivery, delivery_on FROM letters WHERE status NOT IN ('failed','cancelled') ORDER BY id") as $l) {
        $k = (int) $l['unit_id'] . '|' . adr_key($l);
        if ($l['delivery'] === 'returned') {
            $c['returned'][$k] = $l['delivery_on'];
        } elseif ($l['delivery'] === 'delivered') {
            unset($c['returned'][$k]);
        }
        if ((int) $l['question']) {
            $c['asked'][(int) $l['unit_id']][] = $l['name'];
        }
    }
    return $c;
}
/**
 * Vlastníci jednotky a adresy, na které jim jde poslat dopis. Stejná předvybraná adresa = jeden dopis ($merge = false: každý vlastník zvlášť).
 * @return list<array{name: string, street: string, zip: string, city: string, adr: string, source: string, options: array, ask: bool, returned: string}>
 *   adr = klíč předvybrané adresy v options, nebo 'jina' (žádnou neznáme); returned = kdy se z ní poslední dopis vrátil; ask = známe jen evidenci a v dopise jsme se ještě neptali
 */
function adr_rows(array $u, array $c, bool $merge = true): array
{
    $uid = (int) $u['id'];
    $owners = array_values(array_filter(array_map('adr_clean_name', explode(';', (string) ($u['owner_note'] ?? '')))));
    $evidence = adr_evidence((string) ($u['owner_contact'] ?? ''));
    $stored = $c['stored'][$uid] ?? [];
    $people = [];
    foreach ($evidence as $e) {
        // Adresa beze jména patří vlastníkům z evidence.
        foreach ($e['name'] !== '' ? [$e['name']] : (count($evidence) === 1 && $owners ? $owners : ['']) as $n) {
            $people[] = ['name' => $n, 'evidence' => $e];
        }
    }
    foreach ($owners as $n) {
        if (!array_filter($people, fn($p) => $p['name'] === '' || adr_same_person($p['name'], $n))) {
            $people[] = ['name' => $n, 'evidence' => null];   // spoluvlastník bez adresy: výbor o něm musí vědět
        }
    }
    if (!$people) {
        // Evidence jména nevede: platí, co zadali vlastníci nebo výbor.
        foreach ($stored as $s) {
            if (!array_filter($people, fn($p) => adr_same_person($p['name'], $s['name']))) {
                $people[] = ['name' => $s['name'], 'evidence' => null];
            }
        }
    }
    $rows = [];
    foreach ($people ?: [['name' => '', 'evidence' => null]] as $i => $p) {
        $opts = [];
        $add = function (array $a, string $source, string $label) use (&$opts, $c, $uid): void {
            $k = adr_key($a);
            $opts[$k] ??= ['street' => $a['street'], 'zip' => $a['zip'], 'city' => $a['city'], 'source' => $source, 'label' => '', 'returned' => (string) ($c['returned'][$uid . '|' . $k] ?? '')];
            $opts[$k]['label'] .= ($opts[$k]['label'] !== '' ? ', ' : '') . $label;
        };
        $seen = [];
        foreach ($stored as $s) {
            if (!isset($seen[$s['source']]) && adr_same_person($p['name'], $s['name'])) {
                $seen[$s['source']] = true;
                $add($s, $s['source'], ($s['source'] === 'vlastnik' ? 'zadal vlastník ' : 'zapsal výbor ') . cz_date(substr($s['at'], 0, 10)));
            }
        }
        if ($p['evidence']) {
            $add($p['evidence'], 'evidence', isset($c['cadastre'][adr_line_hash($p['evidence']['raw'])]) ? 'z katastru, nejspíš trvalá' : 'z evidence jednotek');
        }
        $good = array_filter($opts, fn($o) => $o['returned'] === '');
        $adr = $opts ? (string) array_key_first($good ?: $opts) : 'jina';
        $back = $opts[$adr]['returned'] ?? '';
        if (adr_error($c['house']) === '') {
            $add($c['house'], 'dum', 'adresa domu');
        }
        $d = $opts[$adr] ?? ['street' => '', 'zip' => '', 'city' => '', 'source' => ''];
        $key = $adr === 'jina' || !$merge ? 'bez-' . $i : 'k-' . $adr;
        if (isset($rows[$key])) {
            $rows[$key]['name'] = implode(', ', array_unique(array_filter([$rows[$key]['name'], $p['name']])));
            $rows[$key]['options'] += $opts;
            continue;
        }
        $rows[$key] = ['name' => $p['name'], 'street' => $d['street'], 'zip' => $d['zip'], 'city' => $d['city'], 'adr' => $adr, 'source' => $d['source'], 'options' => $opts, 'returned' => $back, 'ask' => false];
    }
    foreach ($rows as &$r) {
        $r['ask'] = !in_array($r['source'], ['vlastnik', 'vybor'], true) && !array_filter($c['asked'][$uid] ?? [], fn($n) => adr_same_person($n, $r['name']));
    }
    return array_values($rows);
}
/** Smaže adresy zrušených jednotek a ty, které rok nepatří žádnému vlastníkovi z evidence. */
function adr_cleanup(): void
{
    adr_ready();
    q('DELETE FROM owner_addresses WHERE unit_id NOT IN (SELECT id FROM units)');
    $owners = array_column(all('SELECT id, owner_note FROM units'), 'owner_note', 'id');
    foreach (all('SELECT id, unit_id, name FROM owner_addresses WHERE at < ?', [date('Y-m-d H:i:s', strtotime('-' . ADR_KEEP_MONTHS . ' months'))]) as $r) {
        $names = array_filter(explode(';', (string) $owners[$r['unit_id']]), fn($n) => trim($n) !== '');
        if ($names && !array_filter($names, fn($n) => adr_same_person($n, $r['name']))) {
            q('DELETE FROM owner_addresses WHERE id = ?', [$r['id']]);
        }
    }
}

/**
 * Přehled pro výbor: ['rows' => [[...řádek adr_rows, 'unit', 'person' => korespondenční adresa|null]], 'people' => vlastníků, 'missing' => bez korespondenční,
 *   'lost' => adresy, které zadal někdo, kdo v evidenci jednotky není (jiné jméno v účtu nebo bývalý vlastník)].
 */
function adr_overview(): array
{
    $c = adr_context();
    $out = ['rows' => [], 'people' => 0, 'missing' => 0, 'lost' => []];
    foreach (all_units() as $u) {
        $names = [];
        foreach (adr_rows($u, $c, false) as $i => $r) {
            if ($r['name'] === '') {
                continue;
            }
            $names[] = $r['name'];
            $has = in_array($r['source'], ['vlastnik', 'vybor'], true);
            $out['people']++;
            $out['missing'] += $has ? 0 : 1;
            $out['rows'][(int) $u['id'] . '-' . $i] = $r + ['unit' => $u, 'has' => $has];
        }
        foreach ($c['stored'][(int) $u['id']] ?? [] as $s) {
            if (!array_filter($names, fn($n) => adr_same_person($n, $s['name']))) {
                $out['lost'][] = $s + ['unit' => $u];
            }
        }
    }
    return $out;
}
/** Detail jednotky: korespondenční adresy vlastníků. */
function adr_unit_panel(int $unitId): string
{
    adr_ready();
    $rows = all("SELECT * FROM owner_addresses WHERE unit_id = ? AND street <> '' ORDER BY id DESC", [$unitId]);
    return '<section class="card"><h2>Korespondenční adresa</h2>' . ($rows ? '<ul>' . implode('', array_map(fn($r) => '<li>' . e($r['name'] . ': ' . adr_text($r)) . ' <small class="muted">'
        . ($r['source'] === 'vlastnik' ? 'zadal vlastník ' : 'zapsal výbor ') . e(cz_date(substr($r['at'], 0, 10))) . '</small></li>', $rows)) . '</ul>' : '<p class="muted">Zatím ji nemáme. Adresa z katastru bývá trvalá, vlastník na ní nemusí bydlet.</p>')
        . '<p><a href="' . url('/admin/adresy') . '">Korespondenční adresy všech vlastníků</a></p></section>';
}
