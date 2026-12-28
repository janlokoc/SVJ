<?php
declare(strict_types=1);

/*
 * Žádosti a formuláře (11/2026): obyvatel vyplní žádost (změna telefonu nebo doručovací adresy, počet osob v bytě,
 * podnájem, změna zálohy, účet pro přeplatek, dokumenty, obecný požadavek) a vidí seznam odeslaných žádostí se stavem.
 * Výbor (i pracovník správcovské firmy ve webu domu) žádost schválí, nebo vrátí s poznámkou. Po schválení se změna
 * sama zapíše do evidence (zadost_apply); co se zapsalo a kdo to schválil, zůstává u žádosti (audit).
 *
 * zadosti: unit_id (0 = osobní/domovní), user_id, type, data (JSON hodnot formuláře), status (new|approved|returned),
 *   note (poznámka výboru obyvateli), applied (co se zapsalo do evidence), decided_by, decided_at, created_at.
 * zadost_files: přílohy (uložené přes unitcase_store_files / store_upload).
 * unit_facts: údaje jednotky z žádostí – počet osob (od kdy), účet pro přeplatek, podnájem.
 * Zapíná se v Nastavení → Menu (položka Žádosti), výchozí zapnuto, ve všech edicích.
 */

const ZADOST_STATUS = ['new' => 'Čeká na vyřízení', 'approved' => 'Schváleno', 'returned' => 'Vráceno'];
const ZADOST_GROUPS = ['osobni' => 'Osobní', 'byt' => 'Byt nebo nebytový prostor', 'dum' => 'Dům'];
/**
 * Typy žádostí: [název, skupina, kdo smí (owner|all), zapisuje se do evidence?, popis].
 * Pole formuláře a jejich kontrola jsou v zadost_fields() a zadost_validate().
 */
const ZADOST_TYPES = [
    'telefon' => ['Změna telefonu', 'osobni', 'all', true, 'Nové telefonní číslo pro výbor a správu domu.'],
    'adresa' => ['Změna doručovací adresy', 'osobni', 'owner', true, 'Adresa, na kterou Vám společenství posílá písemnosti (pozvánky, vyúčtování).'],
    'osoby' => ['Počet osob v bytě', 'byt', 'all', true, 'Přihlášení nebo odhlášení osob – podle počtu osob se rozúčtovávají některé služby.'],
    'podnajem' => ['Nahlášení pronájmu nebo podnájmu', 'byt', 'owner', true, 'Byt pronajímáte dlouhodobě, nebo krátkodobě (turistům, ubytování přes internet): od kdy, kolik osob a komu může výbor volat, když se v bytě něco děje.'],
    'zaloha' => ['Změna zálohy', 'byt', 'owner', true, 'Žádost o vyšší nebo nižší měsíční zálohu (např. po vyúčtování).'],
    'ucet' => ['Účet pro přeplatek', 'byt', 'owner', true, 'Číslo účtu, na který Vám společenství pošle přeplatek z vyúčtování.'],
    'dokumenty' => ['Odeslání dokumentů', 'byt', 'all', false, 'Smlouva, doklad, plná moc nebo jiný dokument pro výbor a správu domu.'],
    'domovni-rad' => ['Porušení domovního řádu', 'dum', 'all', false, 'Hluk, nepořádek, poškozování nebo jiné porušení pravidel domu. Hlášení vidí jen výbor – sousedé ani ten, koho se týká, se nedozví, kdo ho podal.'],
    'nabijecka' => ['Nabíječka elektromobilu', 'byt', 'owner', false, 'Žádost o souhlas s instalací nabíječky (wallboxu) v garáži nebo na parkovacím místě. Přiložte projekt nebo nabídku montážní firmy; po instalaci revizní zprávu.'],
    'obecny' => ['Obecný požadavek', 'dum', 'all', false, 'Cokoli dalšího – dotaz, návrh, žádost o souhlas (např. se stavební úpravou).'],
];
const ZADOST_MAX = 3000;
/** Druh pronájmu v žádosti „podnajem“ (návrh #51). Bez volby (dřívější formulář) = dlouhodobý. */
const ZADOST_RENTAL_KINDS = ['long' => 'Dlouhodobý nájem nebo podnájem', 'short' => 'Krátkodobý pronájem (turisté, ubytování)'];

$GLOBALS['EXT_RESIDENT_NAV']['/zadosti'] = ['Žádosti', fn() => zadost_enabled()];
$GLOBALS['EXT_ADMIN_NAV']['/admin/zadosti'] = ['Žádosti obyvatel', 'Dům a lidé'];
$GLOBALS['EXT_MENU']['zadosti'] = ['Žádosti obyvatel', fn() => zadost_enabled(), fn(bool $on) => zadost_setting('zadosti_enabled', $on ? '1' : '0')];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'zadost_ready', 'tables' => ['zadosti', 'zadost_files', 'unit_facts']];

// Detail jednotky v administraci: údaje ze schválených žádostí (počet osob, podnájem, účet pro přeplatek).
$GLOBALS['EXT_UNIT_PANELS'][] = function (int $unitId): string {
    $f = unit_facts($unitId);
    $n = (int) val("SELECT COUNT(*) FROM zadosti WHERE unit_id = ?", [$unitId]);
    if ($f['updated_at'] === '' && !$n) {
        return '';
    }
    $rows = [];
    if ($f['persons_from'] !== '') {
        $rows[] = ['Počet osob', (int) $f['persons'] . ($f['persons_from'] !== '' ? ' (od ' . cz_date($f['persons_from']) . ')' : '')];
    }
    if ($f['sublet'] !== '') {
        $rows[] = ['Podnájem', $f['sublet']];
    }
    if ($f['refund_account'] !== '') {
        $rows[] = ['Účet pro přeplatek', $f['refund_account']];
    }
    $html = '<section class="card"><h2>Ze žádostí obyvatel</h2>';
    $html .= $rows ? '<dl class="zad-values">' . implode('', array_map(fn($r) => '<dt>' . e($r[0]) . '</dt><dd>' . e($r[1]) . '</dd>', $rows)) . '</dl>' : '';
    return $html . '<p class="hint">Mění se schválením žádosti obyvatele' . ($n ? ' · <a href="' . e(url('/admin/zadosti?f=vse')) . '">Žádosti obyvatel (' . $n . ')</a>' : '') . '.</p></section>';
};

function zadost_enabled(): bool
{
    return setting_on('zadosti_enabled', true);
}
function zadost_setting(string $key, string $value): void
{
    q('DELETE FROM settings WHERE `key` = ?', [$key]);
    q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
    setting('__reset');
}

function zadost_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $have = $mysql ? array_map('strval', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN));
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $tables = [
        'zadosti' => "CREATE TABLE zadosti ($id, unit_id $int, user_id $int, type {$s(12)}, data $text, status {$s(10)}, note {$s(1000)}, applied {$s(500)},"
            . " decided_by $int, decided_at {$s(19)}, created_at {$s(19)})$end",
        'zadost_files' => "CREATE TABLE zadost_files ($id, zadost_id $int, filename {$s(80)}, original_name {$s(255)}, size $int)$end",
        'unit_facts' => "CREATE TABLE unit_facts (unit_id $int PRIMARY KEY, persons $int, persons_from {$s(10)}, refund_account {$s(40)}, sublet {$s(300)}, updated_at {$s(19)})$end",
    ];
    foreach ($tables as $name => $ddl) {
        if (!in_array($name, $have, true)) {
            $pdo->exec($ddl);
            if ($name === 'zadosti') {
                $pdo->exec('CREATE INDEX zadosti_status ON zadosti (status, created_at)');
            }
        }
    }
}

/** Jednotky přihlášeného: [unit_id => označení]. */
function zadost_my_units(?array $u = null): array
{
    $u ??= user();
    if (!$u) {
        return [];
    }
    $names = unit_options();
    $out = [];
    foreach (array_map('intval', array_column(all('SELECT unit_id FROM user_units WHERE user_id = ?', [$u['id']]), 'unit_id')) as $id) {
        $out[$id] = $names[$id] ?? ('jednotka ' . $id);
    }
    return $out;
}
/** Typy, které smí uživatel podat (vlastník vše, nájemník jen „all“; „byt“ jen s přiřazenou jednotkou). */
function zadost_types_for(array $u): array
{
    $owner = ($u['kind'] ?? 'owner') !== 'tenant';
    $hasUnit = (bool) zadost_my_units($u);
    return array_filter(ZADOST_TYPES, fn($t) => ($owner || $t[2] === 'all') && ($t[1] !== 'byt' || $hasUnit) && ($t[1] !== 'osobni' || $t[2] === 'all' || $hasUnit));
}
/** Potřebuje typ jednotku? (byt a doručovací adresa – ta se zapisuje k jednotce). */
function zadost_needs_unit(string $type): bool
{
    return (ZADOST_TYPES[$type][1] ?? '') === 'byt' || $type === 'adresa';
}

/** Pole formuláře: [klíč => [popisek, typ (text|textarea|number|date|money), povinné?, nápověda]]. */
function zadost_fields(string $type): array
{
    return match ($type) {
        'telefon' => ['phone' => ['Nové telefonní číslo', 'tel', true, 'Např. +420 601 234 567.']],
        'adresa' => ['address' => ['Nová doručovací adresa', 'textarea', true, 'Ulice a číslo, PSČ a obec (případně stát).']],
        'osoby' => ['persons' => ['Počet osob v bytě', 'number', true, 'Včetně dětí. Bez jmen – stačí počet.'], 'from' => ['Platí od', 'date', true, '']],
        'podnajem' => ['kind' => ['Druh pronájmu', 'select', false, ''],
            'tenant' => ['Kdo v bytě bydlí', 'text', false, 'Jméno nájemce (nebo firmy). U krátkodobého pronájmu nevyplňujte.'], 'from' => ['Od', 'date', true, ''], 'to' => ['Do', 'date', false, 'Nechte prázdné, je-li nájem na dobu neurčitou.'],
            'persons' => ['Počet osob', 'number', false, 'U krátkodobého pronájmu nejvyšší počet hostů najednou.'],
            'contact' => ['Kontakt pro výbor', 'text', false, 'Telefon na Vás nebo na správce pronájmu, který vyřeší problém s hosty. U krátkodobého pronájmu povinné. Vidí jen výbor.']],
        'zaloha' => ['amount' => ['Nová měsíční záloha (Kč)', 'money', true, ''], 'reason' => ['Důvod', 'textarea', false, 'Např. po vyúčtování, změna počtu osob.']],
        'ucet' => ['account' => ['Číslo účtu', 'text', true, 'Ve tvaru 123456789/0800 nebo IBAN.']],
        'dokumenty' => ['subject' => ['Co posíláte', 'text', true, 'Např. nájemní smlouva, plná moc.'], 'text' => ['Poznámka', 'textarea', false, '']],
        'obecny' => ['subject' => ['Stručně', 'text', true, ''], 'text' => ['Popis', 'textarea', true, '']],
        'domovni-rad' => ['subject' => ['Co se děje', 'text', true, 'Např. hluk po 22. hodině, kouření ve společných prostorách, odpadky na chodbě.'],
            'where' => ['Kde a kdy', 'text', true, 'Např. vchod B, 3. patro; opakovaně v noci z pátku na sobotu.'],
            'text' => ['Popis', 'textarea', false, 'Stačí popsat, co se děje – výbor dohledá, koho se to týká.']],
        'nabijecka' => ['place' => ['Kde má nabíječka být', 'text', true, 'Např. garáž č. 12, parkovací místo P5.'],
            'power' => ['Výkon nabíječky', 'text', true, 'Např. 11 kW, třífázová.'],
            'connection' => ['Odkud bude napájená', 'text', true, 'Z elektroměru mého bytu, nebo ze společné elektřiny přes podružný elektroměr.'],
            'installer' => ['Montážní firma', 'text', false, ''],
            'text' => ['Poznámka', 'textarea', false, 'Např. termín montáže, kdo zaplatí úpravy rozvodů.']],
        default => [],
    };
}

/** Kontrola hodnot: [hodnoty, chyby]. */
function zadost_validate(string $type, array $in): array
{
    $v = [];
    $err = [];
    foreach (zadost_fields($type) as $k => [$label, $kind, $req]) {
        $x = trim((string) ($in[$k] ?? ''));
        $max = $kind === 'textarea' ? ZADOST_MAX : 200;
        if ($req && $x === '') {
            $err[] = 'Vyplňte pole „' . $label . '“.';
            continue;
        }
        if (mb_strlen($x) > $max) {
            $err[] = 'Pole „' . $label . '“ je příliš dlouhé.';
            continue;
        }
        if ($x !== '' && $kind === 'number' && (!ctype_digit($x) || (int) $x > 50)) {
            $err[] = 'Počet osob zadejte jako celé číslo 0 až 50.';
            continue;
        }
        if ($x !== '' && $kind === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $x)) {
            $err[] = 'Datum v poli „' . $label . '“ není platné.';
            continue;
        }
        if ($x !== '' && $kind === 'money') {
            $n = str_replace([' ', "\u{a0}", 'Kč', ','], ['', '', '', '.'], $x);
            if (!is_numeric($n) || (float) $n < 0 || (float) $n > 1000000) {
                $err[] = 'Zálohu zadejte jako částku v Kč.';
                continue;
            }
            $x = (string) round((float) $n, 2);
        }
        if ($x !== '' && $kind === 'tel') {
            $p = function_exists('phone_clean') ? phone_clean($x) : $x;
            if ($p === null) {
                $err[] = 'Telefonní číslo není platné.';
                continue;
            }
            $x = $p;
        }
        $v[$k] = $x;
    }
    if ($type === 'ucet' && isset($v['account']) && function_exists('cz_iban') && cz_iban($v['account']) === null) {
        $err[] = 'Číslo účtu není platné (zkontrolujte číslo i kód banky).';
    }
    if ($type === 'podnajem') {
        $kind = ($v['kind'] ?? '') === '' ? 'long' : $v['kind'];
        if (!isset(ZADOST_RENTAL_KINDS[$kind])) {
            $err[] = 'Vyberte druh pronájmu.';
        } elseif ($kind === 'short' && ($v['contact'] ?? '') === '') {
            $err[] = 'U krátkodobého pronájmu vyplňte kontakt pro výbor.';
        } elseif ($kind === 'long' && ($v['tenant'] ?? '') === '') {
            $err[] = 'Vyplňte pole „Kdo v bytě bydlí“.';
        } elseif ($kind === 'long' && ($v['persons'] ?? '') === '') {
            $err[] = 'Vyplňte pole „Počet osob“.';
        }
        $v['kind'] = $kind;
    }
    if ($type === 'podnajem' && ($v['to'] ?? '') !== '' && ($v['from'] ?? '') !== '' && $v['to'] < $v['from']) {
        $err[] = 'Konec podnájmu je dřív než začátek.';
    }
    return [$v, $err];
}

/** Podá žádost: id, nebo text chyby. $files = výsledek unitcase_store_files(). */
function zadost_create(array $u, string $type, int $unitId, array $in, array $files = []): int|string
{
    zadost_ready();
    if (!isset(zadost_types_for($u)[$type])) {
        return 'Tuto žádost podat nemůžete.';
    }
    $units = zadost_my_units($u);
    if (zadost_needs_unit($type) || ($unitId && $type !== 'telefon')) {
        if (!isset($units[$unitId])) {
            if (zadost_needs_unit($type)) {
                return 'Vyberte svou jednotku.';
            }
            $unitId = 0;
        }
    } else {
        $unitId = 0;
    }
    [$v, $err] = zadost_validate($type, $in);
    if ($type === 'dokumenty' && !$files) {
        $err[] = 'Přiložte aspoň jeden dokument.';
    }
    if ($err) {
        return implode(' ', $err);
    }
    $now = date('Y-m-d H:i:s');
    q('INSERT INTO zadosti (unit_id, user_id, type, data, status, created_at) VALUES (?,?,?,?,?,?)',
        [$unitId, (int) $u['id'], $type, json_encode($v, JSON_UNESCAPED_UNICODE), 'new', $now]);
    $id = (int) db()->lastInsertId();
    foreach ($files as [$fn, $orig, $size]) {
        q('INSERT INTO zadost_files (zadost_id, filename, original_name, size) VALUES (?,?,?,?)', [$id, $fn, $orig, (int) $size]);
    }
    zadost_notify_admins(zadost_get($id));
    return $id;
}

function zadost_get(int $id): ?array
{
    zadost_ready();
    $r = one('SELECT z.*, u.name AS user_name, u.email AS user_email, u.kind AS user_kind, d.name AS decided_name FROM zadosti z
        LEFT JOIN users u ON u.id = z.user_id LEFT JOIN users d ON d.id = z.decided_by WHERE z.id = ?', [$id]);
    if ($r) {
        $r['values'] = (array) json_decode((string) $r['data'], true);
        $r['unit'] = (int) $r['unit_id'] ? (unit_options()[(int) $r['unit_id']] ?? '') : '';
    }
    return $r;
}
/** Žádosti obyvatele (nejnovější první). */
function zadost_mine(array $u): array
{
    zadost_ready();
    return all('SELECT * FROM zadosti WHERE user_id = ? ORDER BY id DESC LIMIT 200', [(int) $u['id']]);
}
/** Žádosti pro výbor: $f = cekaji|vyrizene|vse. */
function zadost_admin_list(string $f = 'cekaji'): array
{
    zadost_ready();
    $where = match ($f) {
        'vyrizene' => "WHERE z.status <> 'new'",
        'vse' => '',
        default => "WHERE z.status = 'new'",
    };
    $names = unit_options();
    return array_map(fn($r) => $r + ['unit' => $names[(int) $r['unit_id']] ?? ''],
        all("SELECT z.*, u.name AS user_name FROM zadosti z LEFT JOIN users u ON u.id = z.user_id $where ORDER BY z.status = 'new' DESC, z.id DESC LIMIT 500"));
}
function zadost_pending(): int
{
    zadost_ready();
    return (int) val("SELECT COUNT(*) FROM zadosti WHERE status = 'new'");
}
function zadost_files(int $id): array
{
    return all('SELECT * FROM zadost_files WHERE zadost_id = ? ORDER BY id', [$id]);
}
/** Název žádosti do seznamů (u dokumentů a obecného požadavku i předmět). */
function zadost_title(array $z): string
{
    $v = $z['values'] ?? (array) json_decode((string) $z['data'], true);
    $name = ZADOST_TYPES[$z['type']][0] ?? $z['type'];
    return ($v['subject'] ?? '') !== '' ? $name . ': ' . $v['subject'] : $name;
}
/** Stav do seznamu („Schváleno 6. 2. 2026“; u žádostí bez zápisu do evidence „Vyřízeno“). */
function zadost_status_label(array $z): string
{
    if ($z['status'] === 'approved') {
        $l = (ZADOST_TYPES[$z['type']][3] ?? false) ? 'Schváleno' : 'Vyřízeno';
        return $l . ($z['decided_at'] !== '' ? ' ' . cz_date(substr($z['decided_at'], 0, 10)) : '');
    }
    return ZADOST_STATUS[$z['status']] ?? $z['status'];
}

/** Hodnoty žádosti k zobrazení: [[popisek, text], …]. */
function zadost_rows(array $z): array
{
    $out = [];
    foreach (zadost_fields($z['type']) as $k => [$label, $kind]) {
        $x = (string) ($z['values'][$k] ?? '');
        if ($x === '') {
            continue;
        }
        $out[] = [$label, match ($kind) {
            'date' => cz_date($x),
            'select' => ZADOST_RENTAL_KINDS[$x] ?? $x,
            'money' => number_format((float) $x, (float) $x == floor((float) $x) ? 0 : 2, ',', "\u{a0}") . "\u{a0}Kč",
            default => $x,
        }];
    }
    return $out;
}

/** Údaje jednotky z žádostí. */
function unit_facts(int $unitId): array
{
    zadost_ready();
    return one('SELECT * FROM unit_facts WHERE unit_id = ?', [$unitId]) ?? ['unit_id' => $unitId, 'persons' => null, 'persons_from' => '', 'refund_account' => '', 'sublet' => '', 'updated_at' => ''];
}
function unit_facts_set(int $unitId, array $set): void
{
    $f = array_merge(unit_facts($unitId), $set, ['updated_at' => date('Y-m-d H:i:s')]);
    q('DELETE FROM unit_facts WHERE unit_id = ?', [$unitId]);
    q('INSERT INTO unit_facts (unit_id, persons, persons_from, refund_account, sublet, updated_at) VALUES (?,?,?,?,?,?)',
        [$unitId, (int) ($f['persons'] ?? 0), (string) $f['persons_from'], (string) $f['refund_account'], (string) $f['sublet'], $f['updated_at']]);
}

/** Co je teď v evidenci (k porovnání se žádostí v administraci): text, nebo ''. */
function zadost_current(array $z): string
{
    $uid = (int) $z['unit_id'];
    return match ($z['type']) {
        'telefon' => (string) (val('SELECT phone FROM users WHERE id = ?', [(int) $z['user_id']]) ?: '—'),
        'adresa' => (string) (val('SELECT owner_contact FROM units WHERE id = ?', [$uid]) ?: '—'),
        'osoby' => ($f = unit_facts($uid)) && $f['persons'] !== null && $f['updated_at'] !== '' ? $f['persons'] . ($f['persons_from'] !== '' ? ' (od ' . cz_date($f['persons_from']) . ')' : '') : '—',
        'podnajem' => unit_facts($uid)['sublet'] ?: '—',
        'zaloha' => ($p = val('SELECT prescribed FROM unit_accounts WHERE unit_id = ?', [$uid])) !== null && $p !== false ? number_format((float) $p, 0, ',', "\u{a0}") . "\u{a0}Kč" : '—',
        'ucet' => unit_facts($uid)['refund_account'] ?: '—',
        default => '',
    };
}

/** Zapíše schválenou žádost do evidence; vrací popis zápisu ('' = typ nic nezapisuje). */
function zadost_apply(array $z): string
{
    $v = $z['values'];
    $uid = (int) $z['unit_id'];
    switch ($z['type']) {
        case 'telefon':
            q('UPDATE users SET phone = ? WHERE id = ?', [$v['phone'], (int) $z['user_id']]);
            return 'telefon účtu ' . $z['user_name'] . ': ' . $v['phone'];
        case 'adresa':
            // Doručovací adresy vlastníků jednotky: řádek tohoto vlastníka („Jméno: adresa“) se nahradí, jinak přidá.
            $name = (string) $z['user_name'];
            $addr = preg_replace('/\s*\n\s*/u', ', ', trim($v['address']));
            $lines = array_values(array_filter(preg_split('/\n/u', (string) val('SELECT owner_contact FROM units WHERE id = ?', [$uid])),
                fn($l) => trim($l) !== '' && mb_stripos(trim($l), $name . ':') !== 0));
            $lines[] = $name . ': ' . $addr;
            q('UPDATE units SET owner_contact = ? WHERE id = ?', [mb_substr(implode("\n", $lines), 0, 2000), $uid]);
            [$a, $bad] = adr_input(['street' => acct_split_address($addr)[0], 'city' => implode(' ', array_slice(acct_split_address($addr), 1))], $name);
            if ($bad === '') {
                adr_save($uid, 'vlastnik', $a, (int) $z['user_id']);
            }
            return 'doručovací adresa u jednotky ' . $z['unit'];
        case 'osoby':
            unit_facts_set($uid, ['persons' => (int) $v['persons'], 'persons_from' => $v['from']]);
            return 'počet osob u jednotky ' . $z['unit'] . ': ' . (int) $v['persons'];
        case 'podnajem':
            $short = ($v['kind'] ?? 'long') === 'short';
            $period = 'od ' . cz_date($v['from']) . (($v['to'] ?? '') !== '' ? ' do ' . cz_date($v['to']) : '');
            unit_facts_set($uid, ['sublet' => mb_substr($short
                ? 'Krátkodobý pronájem ' . $period . (($v['persons'] ?? '') !== '' ? ', nejvýše ' . (int) $v['persons'] . ' hostů' : '') . ', kontakt: ' . $v['contact']
                : $v['tenant'] . ', ' . $period . ', osob ' . (int) $v['persons'] . (($v['contact'] ?? '') !== '' ? ', kontakt: ' . $v['contact'] : ''), 0, 300)]);
            rental_set($uid, $short ? 'short' : 'long', (string) ($v['contact'] ?? ''), (string) $v['from'], (string) ($v['to'] ?? ''));
            return ($short ? 'krátkodobý pronájem' : 'podnájem') . ' u jednotky ' . $z['unit'];
        case 'zaloha':
            if (val('SELECT 1 FROM unit_accounts WHERE unit_id = ?', [$uid])) {
                q('UPDATE unit_accounts SET prescribed = ? WHERE unit_id = ?', [(float) $v['amount'], $uid]);
            } else {
                q('INSERT INTO unit_accounts (unit_id, prescribed, balance) VALUES (?,?,0)', [$uid, (float) $v['amount']]);
            }
            return 'měsíční záloha jednotky ' . $z['unit'] . ': ' . $v['amount'] . ' Kč';
        case 'ucet':
            unit_facts_set($uid, ['refund_account' => $v['account']]);
            return 'účet pro přeplatek u jednotky ' . $z['unit'];
    }
    return '';
}

/** Rozhodnutí výboru: approve (zapíše do evidence) | return (vrátí s poznámkou). */
function zadost_decide(int $id, string $action, string $note, array $admin): bool
{
    $z = zadost_get($id);
    if (!$z || $z['status'] !== 'new' || !in_array($action, ['approve', 'return'], true)) {
        return false;
    }
    $note = mb_substr(trim($note), 0, 1000);
    if ($action === 'return' && $note === '') {
        return false;   // vrácení vždy s vysvětlením
    }
    $applied = $action === 'approve' ? zadost_apply($z) : '';
    q('UPDATE zadosti SET status = ?, note = ?, applied = ?, decided_by = ?, decided_at = ? WHERE id = ?',
        [$action === 'approve' ? 'approved' : 'returned', $note, mb_substr($applied, 0, 500), (int) $admin['id'], date('Y-m-d H:i:s'), $id]);
    audit('Žádost ' . ($action === 'approve' ? 'schválena' : 'vrácena') . ': ' . zadost_title($z), $applied !== '' ? 'Zapsáno: ' . $applied : $note);
    zadost_notify_author(zadost_get($id));
    return true;
}

/** Výboru: nová žádost (e-mail bez osobních údajů z formuláře, jen typ a jednotka; upozornění do telefonu). */
function zadost_notify_admins(array $z): void
{
    $admins = all("SELECT id, email FROM users WHERE role = 'admin' AND active = 1");
    $what = ZADOST_TYPES[$z['type']][0] . ($z['unit'] !== '' ? ' – ' . $z['unit'] : '');
    $link = absolute_url('/admin/zadosti/' . $z['id']);
    foreach ($admins as $a) {
        if (filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            send_mail($a['email'], 'Nová žádost obyvatele: ' . $what . ' – ' . site('name'),
                "Dobrý den,\n\nna webu " . site('name') . ' podal(a) ' . $z['user_name'] . " žádost: $what.\n\nVyřídit: $link\n");
        }
    }
    if ($admins && function_exists('push_notify')) {
        push_notify(array_map('intval', array_column($admins, 'id')), site('name'), 'Nová žádost obyvatele: ' . $what, '/admin/zadosti/' . $z['id']);
    }
}
/** Obyvateli: žádost vyřízena / vrácena. */
function zadost_notify_author(array $z): void
{
    $state = $z['status'] === 'returned' ? 'vrácena' : (ZADOST_TYPES[$z['type']][3] ? 'schválena' : 'vyřízena');
    if (filter_var((string) $z['user_email'], FILTER_VALIDATE_EMAIL)) {
        send_mail($z['user_email'], 'Žádost ' . $state . ': ' . ZADOST_TYPES[$z['type']][0] . ' – ' . site('name'),
            "Dobrý den,\n\nVaše žádost „" . ZADOST_TYPES[$z['type']][0] . "“ na webu " . site('name') . " byla $state."
            . ($z['note'] !== '' ? "\n\nPoznámka výboru: " . $z['note'] : '') . "\n\nPodrobnosti: " . absolute_url('/zadosti/' . $z['id']) . "\n");
    }
    if (function_exists('push_notify')) {
        push_notify([(int) $z['user_id']], site('name'), 'Žádost ' . $state . ': ' . ZADOST_TYPES[$z['type']][0], '/zadosti/' . $z['id']);
    }
}

// ---------- Pronajímané byty (návrh #51): druh pronájmu a kontakt pro výbor ze schválené žádosti ----------
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'rental_ready', 'tables' => ['unit_rental']];
function rental_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'unit_rental'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'unit_rental'")->fetch();
    if (!$exists) {
        $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $pdo->exec('CREATE TABLE unit_rental (unit_id ' . ($mysql ? 'INT' : 'INTEGER') . " NOT NULL PRIMARY KEY, kind {$s(10)}, contact {$s(200)}, since {$s(10)}, until {$s(10)}, updated_at {$s(19)})"
            . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    }
}
function rental_set(int $unitId, string $kind, string $contact, string $since, string $until): void
{
    rental_ready();
    q('DELETE FROM unit_rental WHERE unit_id = ?', [$unitId]);
    q('INSERT INTO unit_rental (unit_id, kind, contact, since, until, updated_at) VALUES (?,?,?,?,?,?)',
        [$unitId, isset(ZADOST_RENTAL_KINDS[$kind]) ? $kind : 'long', mb_substr($contact, 0, 200), $since, $until, date('Y-m-d H:i:s')]);
}
function rental_get(int $unitId): ?array
{
    rental_ready();
    return one('SELECT * FROM unit_rental WHERE unit_id = ?', [$unitId]) ?: null;
}
/** Pronajímané jednotky (volitelně jen jeden druh), které pronájem ještě neukončily. */
function rental_list(string $kind = '', ?string $today = null): array
{
    rental_ready();
    $today ??= date('Y-m-d');
    $rows = all("SELECT r.*, un.entrance, un.number FROM unit_rental r JOIN units un ON un.id = r.unit_id WHERE (r.until = '' OR r.until >= ?)" . ($kind !== '' ? ' AND r.kind = ?' : '') . ' ORDER BY un.entrance, un.number',
        $kind !== '' ? [$today, $kind] : [$today]);
    return $rows;
}
