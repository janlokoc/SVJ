<?php
declare(strict_types=1);

// Funkce pro hlasování, dokumenty jednotek, revize, odečty, rezervace, klíče, zálohu a podklady shromáždění.

const CHOICES = ['yes' => 'Pro', 'no' => 'Proti', 'abstain' => 'Zdržuji se'];
const READING_KINDS = ['sv' => 'Studená voda', 'tv' => 'Teplá voda', 'teplo' => 'Teplo (měřič tepla)', 'itn' => 'Indikátory topení', 'plyn' => 'Plyn', 'el' => 'Elektřina'];

// ---------- Jednotky přihlášeného a viditelnost dokumentů ----------

function my_unit_ids(): array
{
    static $ids = null;
    return $ids ??= user() ? user_unit_ids((int) user()['id']) : [];
}
function unit_options(): array
{
    return db_once('unit_options', function () {
        $out = [];
        foreach (all_units() as $un) {
            $out[$un['id']] = unit_name($un);
        }
        return $out;
    });
}
// ---------- Výbor v Kontaktech z uživatelů s funkcí (12/2026) ----------
// Skupina „Výbor SVJ“ na stránce Kontakty se sestaví z účtů s funkcí (users.position) – funkce platí ta z účtu.
// Výbor u každého jen zapíná, zda je na webu vidět telefon a e-mail (tabulka board_contacts; bez řádku = neveřejné).
// Ruční kontakty výboru (contacts, grp 'vybor') se při prvním použití převedou: kde se párují s účtem s funkcí
// (stejný e-mail nebo jméno), údaje přejdou k účtu a ruční kontakt zmizí; původní řádek zůstane v board_contacts.source.
// Nepárované zůstávají jako obecné kontakty a správce je v Kontaktech vidí s poznámkou.

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'board_contacts_ready', 'tables' => ['board_contacts']];

/** Tabulka board_contacts (zveřejnění kontaktu člena výboru), založí se při prvním použití. */
function board_contacts_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[pdo_key($pdo)])) {
        return;
    }
    $done[pdo_key($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = db_has_table($pdo, 'board_contacts');
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec("CREATE TABLE board_contacts (user_id $int NOT NULL PRIMARY KEY, show_phone $int NOT NULL DEFAULT 0, show_email $int NOT NULL DEFAULT 0,"
        . " phone {$s(40)}, email {$s(191)}, note {$s(255)}, review $text, source $text, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}
/** Jméno pro porovnání: bez diakritiky, velikosti písmen, titulů a pořadí slov („Ing. Nováková Jana“ = „Jana Nováková“). */
function contact_name_key(string $name): string
{
    static $titles = ['ing', 'mgr', 'bc', 'mudr', 'judr', 'phdr', 'rndr', 'paeddr', 'mvdr', 'phd', 'csc', 'dis', 'doc', 'prof', 'arch', 'mba', 'ph', 'd'];
    $words = array_values(array_diff(preg_split('/[^a-z]+/', ascii_text($name), -1, PREG_SPLIT_NO_EMPTY), $titles));
    sort($words);
    return implode(' ', $words);
}
/** Do které skupiny patří funkce: 'chair' (předseda), 'board' (výbor), 'kk' (kontrolní komise), nebo '' (nepoznáno). */
function contact_role_body(string $text): string
{
    $t = ascii_text($text);
    if (str_contains($t, 'komis') || preg_match('/\bkk\b/', $t)) {
        return 'kk';
    }
    if (str_contains($t, 'predsed') && !str_contains($t, 'misto')) {
        return 'chair';
    }
    return preg_match('/vybor|clen|mistopredsed|pokladn|jednatel/', $t) ? 'board' : '';
}
/** Skupina funkce z účtu (POSITIONS) – stejné značky jako contact_role_body(). */
function position_body(string $position): string
{
    return match ($position) { 'predseda', 'predseda_svj' => 'chair', 'mistopredseda', 'clen_vyboru' => 'board', 'predseda_kk', 'clen_kk' => 'kk', default => '' };
}
/** Telefon jen z číslic (bez předvolby +420) – pro porovnání. */
function phone_digits(string $phone): string
{
    $d = preg_replace('/\D+/', '', $phone);
    return strlen($d) === 12 && str_starts_with($d, '420') ? substr($d, 3) : $d;
}
/**
 * Převod ručních kontaktů výboru na účty s funkcí (idempotentní; volá se při každém sestavení výboru, takže zachytí
 * i kontakty přidané později – např. přípravou webu z rejstříku). Vrací počet převedených kontaktů.
 * Funkce u účtu se nikdy nemění: když ruční kontakt uváděl jinou funkci, zapíše se jen poznámka k ověření (review).
 */
function board_contacts_sync(): int
{
    board_contacts_ready();
    $manual = all("SELECT * FROM contacts WHERE grp = 'vybor' ORDER BY sort, id");
    if (!$manual) {
        return 0;
    }
    $people = all("SELECT id, name, email, phone, position FROM users WHERE active = 1 AND position <> '' ORDER BY id");
    $n = 0;
    foreach ($manual as $c) {
        $match = null;
        foreach ($people as $p) {
            $sameMail = trim((string) $c['email']) !== '' && strcasecmp(trim((string) $c['email']), trim((string) $p['email'])) === 0;
            $key = contact_name_key((string) $c['name']);
            if ($sameMail || ($key !== '' && $key === contact_name_key((string) $p['name']))) {
                $match = $p;
                break;
            }
        }
        if (!$match) {
            continue;
        }
        $row = one('SELECT * FROM board_contacts WHERE user_id = ?', [$match['id']])
            ?? ['show_phone' => 0, 'show_email' => 0, 'phone' => '', 'email' => '', 'note' => '', 'review' => '', 'source' => ''];
        $phone = trim((string) $c['phone']);
        $email = trim((string) $c['email']);
        if ($phone !== '') {
            $row['show_phone'] = 1;
            if ($row['phone'] === '' && phone_digits($phone) !== phone_digits((string) $match['phone'])) {
                $row['phone'] = $phone;   // zveřejněný telefon se liší od telefonu v účtu – na webu zůstane ten dosavadní
            }
        }
        if ($email !== '') {
            $row['show_email'] = 1;
            if ($row['email'] === '' && strcasecmp($email, (string) $match['email']) !== 0) {
                $row['email'] = $email;   // např. společná adresa výboru místo přihlašovacího e-mailu
            }
        }
        $note = trim((string) $c['note']);
        if ($note !== '' && !str_contains((string) $row['note'], $note)) {
            $row['note'] = mb_substr(trim($row['note'] . ($row['note'] !== '' ? '; ' : '') . $note), 0, 255);
        }
        $was = contact_role_body((string) $c['role']);
        $is = position_body((string) $match['position']);
        if (trim((string) $c['role']) !== '' && $was !== '' && $was !== $is) {
            $row['review'] = trim($row['review'] . "\n" . 'Ruční kontakt uváděl funkci „' . trim((string) $c['role']) . '“, v účtu je „' . (POSITIONS[$match['position']] ?? '') . '“. Na webu platí funkce z účtu – zkontrolujte ji.');
        }
        $source = json_decode((string) $row['source'], true) ?: [];
        $source[] = array_intersect_key($c, array_flip(['id', 'role', 'name', 'phone', 'email', 'note', 'sort']));
        $args = [(int) $row['show_phone'], (int) $row['show_email'], (string) $row['phone'], (string) $row['email'], (string) $row['note'], (string) $row['review'], json_encode($source, JSON_UNESCAPED_UNICODE)];
        $tx = !db()->inTransaction() && db()->beginTransaction();
        try {
            if (val('SELECT 1 FROM board_contacts WHERE user_id = ?', [$match['id']])) {
                q('UPDATE board_contacts SET show_phone = ?, show_email = ?, phone = ?, email = ?, note = ?, review = ?, source = ? WHERE user_id = ?', [...$args, $match['id']]);
            } else {
                q('INSERT INTO board_contacts (show_phone, show_email, phone, email, note, review, source, user_id) VALUES (?,?,?,?,?,?,?,?)', [...$args, $match['id']]);
            }
            q('DELETE FROM contacts WHERE id = ?', [$c['id']]);
            $tx && db()->commit();
        } catch (Throwable $e) {
            $tx && db()->rollBack();
            throw $e;
        }
        $n++;
    }
    return $n;
}
/** Členové výboru a kontrolní komise z účtů s funkcí, včetně nastavení zveřejnění (pro administraci Kontaktů). */
function board_people(): array
{
    try {
        board_contacts_sync();
        $join = 'LEFT JOIN board_contacts b ON b.user_id = u.id';
        $cols = 'b.show_phone, b.show_email, b.phone pub_phone, b.email pub_email, b.note, b.review';
    } catch (Throwable $e) {
        // Databáze jen pro čtení (podpora, údržba) a tabulka ještě nevznikla: výbor bez zveřejněných údajů, ruční kontakty zůstanou.
        $join = '';
        $cols = "0 show_phone, 0 show_email, '' pub_phone, '' pub_email, '' note, '' review";
    }
    $rows = all('SELECT u.id, u.name, u.email, u.phone, u.position, ' . units_sql('u') . " units, $cols
        FROM users u $join WHERE u.active = 1 AND u.position <> '' ORDER BY u.name");
    $order = array_flip(array_keys(POSITIONS));
    usort($rows, fn($a, $b) => ($order[$a['position']] ?? 99) <=> ($order[$b['position']] ?? 99));
    return $rows;
}
/**
 * Výbor na stránce Kontakty: ['board' => [...], 'kk' => [...]], každý člověk jednou, funkce z účtu. Telefon a e-mail
 * jen zveřejněné (výchozí neveřejné); e-mail z účtu se ukáže, jen když ho výbor zveřejnil. $manual = nepárované ruční
 * kontakty výboru, zůstávají jako samostatné karty.
 */
function contacts_board(array $people, array $manual = []): array
{
    $out = ['board' => [], 'kk' => []];
    foreach ($people as $p) {
        $phone = !empty($p['show_phone']) ? (trim((string) ($p['pub_phone'] ?? '')) !== '' ? (string) $p['pub_phone'] : (string) ($p['phone'] ?? '')) : '';
        $email = !empty($p['show_email']) ? (trim((string) ($p['pub_email'] ?? '')) !== '' ? (string) $p['pub_email'] : (string) ($p['email'] ?? '')) : '';
        $out[position_body((string) $p['position']) === 'kk' ? 'kk' : 'board'][] = ['role' => POSITIONS[$p['position']] ?? '', 'name' => (string) $p['name'],
            'phone' => $phone, 'email' => $email, 'note' => (string) ($p['note'] ?? ''), 'units' => (string) ($p['units'] ?? ''), 'user_id' => (int) $p['id']];
    }
    foreach ($manual as $c) {
        $out['board'][] = ['role' => (string) $c['role'], 'name' => (string) $c['name'], 'phone' => (string) $c['phone'], 'email' => (string) $c['email'],
            'note' => (string) $c['note'], 'units' => '', 'user_id' => 0];
    }
    return $out;
}
/**
 * Veřejné kontakty výboru jako řádky kontaktů (grp 'vybor', role, jméno, telefon, e-mail, poznámka) – pro vývěsku,
 * tisk, hledání a AI asistenta. Jen zveřejněné údaje; nepárované ruční kontakty výboru na konci.
 */
function board_public_contacts(): array
{
    $b = contacts_board(board_people(), all("SELECT * FROM contacts WHERE grp = 'vybor' ORDER BY sort, id"));
    return array_map(fn($c) => ['grp' => 'vybor'] + $c, array_merge($b['board'], $b['kk']));
}
/** Uloží zveřejnění kontaktů výboru z administrace: $in[user_id] = ['show_phone', 'show_email', 'phone', 'email', 'note']. */
function board_contacts_save(array $in): int
{
    board_contacts_ready();
    $ids = array_map('intval', array_column(all("SELECT id FROM users WHERE active = 1 AND position <> ''"), 'id'));
    $n = 0;
    foreach ($in as $uid => $v) {
        $uid = (int) $uid;
        if (!in_array($uid, $ids, true) || !is_array($v)) {
            continue;
        }
        $phone = mb_substr(trim((string) ($v['phone'] ?? '')), 0, 40);
        $email = mb_substr(trim((string) ($v['email'] ?? '')), 0, 191);
        $args = [!empty($v['show_phone']) ? 1 : 0, !empty($v['show_email']) ? 1 : 0, $phone, filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '', mb_substr(trim((string) ($v['note'] ?? '')), 0, 255)];
        if (val('SELECT 1 FROM board_contacts WHERE user_id = ?', [$uid])) {
            q('UPDATE board_contacts SET show_phone = ?, show_email = ?, phone = ?, email = ?, note = ? WHERE user_id = ?', [...$args, $uid]);
        } else {
            q('INSERT INTO board_contacts (show_phone, show_email, phone, email, note, user_id) VALUES (?,?,?,?,?,?)', [...$args, $uid]);
        }
        $n++;
    }
    return $n;
}
/** SQL podmínka: které dokumenty smí aktuální návštěvník vidět v seznamech (dokument jednotky jen její lidé). */
/**
 * Které dokumenty uživatel vidí. $openable = vše, co smí otevřít (hledání, AI asistent): správce i dokumenty
 * jednotlivých jednotek. Bez něj jako veřejný seznam dokumentů (dokument cizí jednotky se nevypisuje ani správci).
 */
function doc_scope_sql(string $alias = '', bool $openable = false): string
{
    $a = $alias ? "$alias." : '';
    if ($openable && user() && is_admin()) {
        return '1 = 1';
    }
    if (!user()) {
        return "{$a}visibility = 'public' AND {$a}unit_id IS NULL";
    }
    $mine = my_unit_ids();
    owners_only_ready();
    $own = viewer_is_tenant() ? " AND {$a}owners_only = 0" : '';
    return "(({$a}unit_id IS NULL$own)" . ($mine ? " OR {$a}unit_id IN (" . implode(',', array_map('intval', $mine)) . ')' : '') . ')';
}
function can_open_document(array $d): bool
{
    if ($d['unit_id']) {
        return user() && (is_admin() || in_array((int) $d['unit_id'], my_unit_ids(), true));
    }
    return $d['visibility'] === 'public' || (user() !== null && !(!empty($d['owners_only']) && viewer_is_tenant()));
}

// ---------- Hlasování ----------

function poll_state(array $poll): string
{
    $today = date('Y-m-d');
    return $today < $poll['opens_at'] ? 'planned' : ($today > $poll['closes_at'] ? 'closed' : 'open');
}
const POLL_STATES = ['planned' => 'Připravuje se', 'open' => 'Probíhá', 'closed' => 'Ukončeno'];

/** Termíny pro pole „Patří ke shromáždění“: jen shromáždění (ne úklidy, odečty…) a termín, ke kterému hlasování už patří. */
function poll_event_choices(?int $currentId = null): array
{
    if (!function_exists('assembly_is')) {
        return all('SELECT id, title, event_date FROM events ORDER BY event_date DESC');
    }
    assembly_ready();
    return all('SELECT id, title, event_date FROM events WHERE kind = ? OR id = ? ORDER BY event_date DESC', [ASSEMBLY_KIND, (int) $currentId]);
}
/**
 * Výchozí hodnoty nového hlasování podle zákona (č. 89/2012 Sb., ověřeno na zakonyprolidi.cz 12/2026):
 * – lhůta: § 1211 odst. 3 – „Neurčí-li stanovy delší lhůtu, platí, že lhůta činí patnáct dní“ (POLL_LEGAL_DAYS),
 * – většina: § 1214 – většina se počítá z hlasů všech vlastníků jednotek, tj. přijato při více než 50 % všech hlasů.
 * Delší lhůtu ani vyšší většinu ze stanov web neeviduje (hranice usnášeníschopnosti v Nastavení je jiná věc), proto se
 * berou hodnoty ze zákona a výbor je ve formuláři upraví, když stanovy určují jinak.
 */
const POLL_LEGAL_DAYS = 15;
const POLL_LEGAL_MAJORITY = 50;
function poll_defaults(?string $today = null): array
{
    $today ??= date('Y-m-d');
    return ['id' => 0, 'title' => '', 'body' => '', 'opens_at' => $today, 'closes_at' => date('Y-m-d', strtotime($today . ' +' . POLL_LEGAL_DAYS . ' days')),
        'threshold' => POLL_LEGAL_MAJORITY, 'online' => 1, 'published' => 1, 'event_id' => null, 'announce' => 1];
}
/** Body hlasování z textového pole: řádek = bod; odrážky, číslování a hvězdičky (z textu od AI nebo z Wordu) se odstraní. */
function poll_questions(string $text): array
{
    return array_values(array_filter(array_map(fn($x) => trim(str_replace('**', '', (string) preg_replace('/^\s*(?:[-–•*]|\d+[.)])\s+/u', '', $x))), preg_split('/\R/u', $text) ?: []), fn($x) => $x !== ''));
}
/**
 * Další kroky po založení hlasování: [[popis, adresa], …] – jen obrazovky, které na webu opravdu jsou.
 * $announced = oznámení už odešlo e-mailem (zaškrtávátko ve formuláři), krok „Oznámit e-mailem“ se pak nenabízí.
 */
function poll_next_steps(array $poll, bool $announced = false): array
{
    $base = '/admin/hlasovani/' . (int) $poll['id'];
    $steps = $announced ? [] : [['Oznámit vlastníkům e-mailem', '/admin/zpravy/nova?hlasovani=' . (int) $poll['id']]];
    if (function_exists('rollam_method')) {
        $steps[] = ['Vytisknout hlasovací lístky', $base . '/listky'];
        $steps[] = ['Zapsat listinný hlas', $base . '/listina'];
    } else {
        $steps[] = ['Zapsat hlasy z papíru', $base . '/vysledky#hlasy'];
    }
    return $steps;
}
/** Kam po uložení hlasování: nové na stránku „hlasování běží“ s dalšími kroky (a zda oznámení odešlo), upravené zpět na seznam. */
function poll_saved_path(int $id, bool $created, bool $announced = false): string
{
    return $created ? '/admin/hlasovani/' . $id . '/vysledky?spusteno=1' . ($announced ? '&oznameno=1' : '') : '/admin/hlasovani';
}
/** Předvyplněný e-mail s oznámením hlasování: [předmět, text]. */
function poll_announce_mail(array $poll): array
{
    $body = "Dobrý den,\n\nvýbor vyhlašuje hlasování **" . $poll['title'] . '**. Hlasuje se od ' . cz_date($poll['opens_at'], true) . ' do ' . cz_date($poll['closes_at'], true) . ' (včetně).'
        . "\n\n" . ($poll['online'] ? 'Body hlasování najdete a hlas odevzdáte po přihlášení na webu:' : 'Body hlasování najdete po přihlášení na webu (hlasy zapisuje výbor):')
        . "\n" . absolute_url('/hlasovani/' . (int) $poll['id']) . "\n\nVýbor " . site('name');
    return [mb_substr('Hlasování: ' . $poll['title'], 0, 150), $body];
}

/**
 * Kde má vlastník hledat podklady k hlasování: [adresa, popisek]. Patří-li hlasování k termínu (shromáždění), který má
 * přiložené podklady viditelné pro návštěvníka, vede na ten termín; jinak na stránku Dokumenty. null = dokumenty jsou vypnuté.
 */
function poll_materials(array $poll): ?array
{
    if (!feature_on('dokumenty')) {
        return null;
    }
    $eventId = (int) ($poll['event_id'] ?? 0);
    if ($eventId && val('SELECT 1 FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? AND ' . doc_scope_sql('d') . ' LIMIT 1', [$eventId])) {
        return ['/terminy/' . $eventId, 'Podklady u termínu shromáždění'];
    }
    return ['/dokumenty', 'Dokumenty'];
}
/** Text hlasování jako HTML; zmínka „v dokumentech“ (typicky „Podklady jsou v dokumentech.“) se stane odkazem na podklady. */
function poll_body_html(array $poll): string
{
    $html = format_text((string) $poll['body']);
    $m = poll_materials($poll);
    // Slovní spojení s mezerou nemůže být uvnitř značky ani adresy (format_text odkazuje jen adresy bez mezer).
    return $m ? (string) preg_replace('~(?<![\p{L}\p{N}])(v\s+dokumentech)(?![\p{L}\p{N}])~ui', '<a href="' . e(url($m[0])) . '">$1</a>', $html, 1) : $html;
}

/**
 * Výsledky hlasování. Váhou hlasu je spoluvlastnický podíl jednotky (pokud ho mají vyplněný všechny jednotky, jinak 1 hlas na jednotku).
 * Návrh je přijat, když hlasy PRO přesáhnou nastavené procento VŠECH hlasů v domě – nejen těch, kdo hlasovali.
 */
function poll_results(int $pollId): array
{
    $poll = one('SELECT * FROM polls WHERE id = ?', [$pollId]);
    $units = all_units();
    $byShare = (bool) $units;
    foreach ($units as $un) {
        $byShare = $byShare && share_value($un['share']) > 0;
    }
    $weights = [];
    $total = 0.0;
    foreach ($units as $un) {
        $weights[$un['id']] = $byShare ? share_value($un['share']) : 1.0;
        $total += $weights[$un['id']];
    }
    $votes = [];
    foreach (all('SELECT v.*, u.name voter FROM poll_votes v JOIN poll_items i ON i.id = v.item_id LEFT JOIN users u ON u.id = v.user_id WHERE i.poll_id = ?', [$pollId]) as $v) {
        $votes[$v['item_id']][$v['unit_id']] = $v;
    }
    $items = all('SELECT * FROM poll_items WHERE poll_id = ? ORDER BY sort, id', [$pollId]);
    $votedUnits = [];
    foreach ($items as &$it) {
        $it['sum'] = ['yes' => 0.0, 'no' => 0.0, 'abstain' => 0.0];
        $it['count'] = ['yes' => 0, 'no' => 0, 'abstain' => 0];
        foreach ($votes[$it['id']] ?? [] as $unitId => $v) {
            if (isset($weights[$unitId])) {
                $it['sum'][$v['choice']] += $weights[$unitId];
                $it['count'][$v['choice']]++;
                $votedUnits[$unitId] = true;
            }
        }
        $it['percent'] = array_map(fn($x) => $total > 0 ? $x / $total * 100 : 0.0, $it['sum']);
        $it['passed'] = $it['percent']['yes'] > $poll['threshold'];
    }
    unset($it);
    $turnout = 0.0;
    foreach (array_keys($votedUnits) as $unitId) {
        $turnout += $weights[$unitId];
    }
    $res = ['items' => $items, 'votes' => $votes, 'units' => $units, 'byShare' => $byShare, 'voted' => count($votedUnits),
        'turnout' => $total > 0 ? $turnout / $total * 100 : 0.0, 'threshold' => (int) $poll['threshold']];
    return function_exists('obor') && obor() !== '' ? obor_poll_silence($res, $poll, obor()) : $res;
}

// ---------- Jednoduché evidence v administraci (revize, prostory, klíče, odečty, rezervace) ----------

/** Popis evidencí: adresa v administraci → tabulka, názvy a pole formuláře [popis, typ, povinné?, volby]. */
function crud_defs(): array
{
    static $defs = null;
    if ($defs !== null) {
        return $defs;
    }
    $units = fn() => ['' => '—'] + unit_options();
    return $defs = [
        'revize' => ['table' => 'maintenance', 'title' => 'Revize a údržba', 'one' => 'revizi', 'name' => 'title', 'order' => 'next_date IS NULL, next_date, title',
            'lead' => 'Pravidelné revize a kontroly v domě. Na blížící se termín (30 dní předem) upozorní přehled administrace a web pošle správcům e-mail.',
            'fields' => ['title' => ['Co se kontroluje', 'text', true], 'contractor' => ['Kdo provádí', 'text'], 'last_date' => ['Naposledy provedeno', 'date'],
                'interval_months' => ['Opakovat po (měsících)', 'number'], 'next_date' => ['Příští termín', 'date'], 'note' => ['Poznámka', 'text']]],
        'prostory' => ['table' => 'resources', 'title' => 'Společné prostory k rezervaci', 'one' => 'prostor', 'name' => 'name', 'order' => 'name',
            'lead' => 'Prostory a věci, které si obyvatelé mohou rezervovat (sušárna, společenská místnost, vozík…).',
            'fields' => ['name' => ['Název', 'text', true], 'note' => ['Pravidla a poznámka', 'text'], 'active' => ['Lze rezervovat', 'check']]],
        'rezervace' => ['table' => 'reservations', 'title' => 'Rezervace', 'one' => 'rezervaci', 'name' => 'res_date', 'order' => 'res_date DESC, time_from',
            'lead' => 'Všechny rezervace společných prostor. Obyvatelé si je zadávají sami; zde je můžete upravit nebo zrušit.',
            'fields' => ['resource_id' => ['Prostor', 'select', true, fn() => array_column(all('SELECT id, name FROM resources ORDER BY name'), 'name', 'id')],
                'user_id' => ['Kdo', 'select', true, fn() => array_column(all('SELECT id, name FROM users ORDER BY name'), 'name', 'id')],
                'res_date' => ['Den', 'date', true], 'time_from' => ['Od', 'time', true], 'time_to' => ['Do', 'time', true], 'note' => ['Poznámka', 'text']]],
        'klice' => ['table' => 'keys_log', 'title' => 'Klíče a čipy', 'one' => 'klíč nebo čip', 'name' => 'label', 'order' => 'returned_at IS NOT NULL, label',
            'lead' => 'Evidence vydaných klíčů a čipů: komu, kdy a zda byly vráceny.',
            'fields' => ['label' => ['Označení (např. čip č. 12, klíč od kolárny)', 'text', true], 'unit_id' => ['Jednotka', 'select', false, $units], 'holder' => ['Komu vydáno', 'text'],
                'issued_at' => ['Vydáno dne', 'date'], 'returned_at' => ['Vráceno dne', 'date'], 'note' => ['Poznámka', 'text']]],
        'ukoly' => ['table' => 'tasks', 'title' => 'Úkoly a usnesení', 'one' => 'úkol', 'name' => 'title', 'order' => 'done, due_date IS NULL, due_date, id DESC',
            'lead' => 'Co se na shromáždění nebo na výboru rozhodlo, kdo to má zařídit a do kdy. Vidí jen správci.',
            'fields' => ['title' => ['Co je potřeba udělat', 'text', true], 'assignee' => ['Kdo to má na starosti', 'text'], 'due_date' => ['Termín', 'date'],
                'source' => ['Z čeho úkol vzešel (usnesení, schůze)', 'text'], 'note' => ['Poznámka', 'text'], 'done' => ['Hotovo', 'check']]],
        'dodavatele' => ['table' => 'suppliers', 'title' => 'Dodavatelé', 'one' => 'dodavatele', 'name' => 'name', 'order' => 'field, name',
            'lead' => 'Firmy a řemeslníci, se kterými dům spolupracuje. Dodavatele pak můžete přiřadit k nahlášené závadě.',
            'fields' => ['name' => ['Název nebo jméno', 'text', true], 'field' => ['Obor (instalatér, výtahy, úklid…)', 'text'], 'phone' => ['Telefon', 'text'], 'email' => ['E-mail', 'text'], 'note' => ['Poznámka', 'text']]],
        'odecty' => ['table' => 'readings', 'title' => 'Odečty měřidel', 'one' => 'odečet', 'name' => 'read_date', 'order' => 'read_date DESC, id DESC',
            'lead' => 'Stavy měřidel – dálkové odečty od odečtové firmy, samoodečty obyvatel a opravy, které zapíšete Vy. Dálkové odečty nastavíte tlačítkem vpravo nahoře.',
            'fields' => ['unit_id' => ['Jednotka', 'select', true, fn() => unit_options()], 'kind' => ['Měřidlo', 'select', true, fn() => READING_KINDS], 'meter_no' => ['Číslo měřidla', 'text'],
                'amount' => ['Stav', 'decimal', true], 'read_date' => ['Datum odečtu', 'date', true], 'note' => ['Poznámka', 'text']]],
    ];
}
/**
 * Rezervace, která se s daným časem překrývá (stejný prostor, stejný den), nebo null. Společná kontrola pro obyvatele
 * (/rezervace) i správce (/admin/rezervace); $exceptId = upravovaná rezervace, ta se sama se sebou nesráží.
 */
function reservation_conflict(int $resourceId, string $day, string $from, string $to, int $exceptId = 0): ?array
{
    return one('SELECT r.*, u.name author_name, ' . units_sql('u') . ' author_units FROM reservations r LEFT JOIN users u ON u.id = r.user_id
        WHERE r.resource_id = ? AND r.res_date = ? AND r.time_from < ? AND r.time_to > ? AND r.id <> ? ORDER BY r.time_from, r.id LIMIT 1', [$resourceId, $day, $to, $from, $exceptId]);
}
/** Chyba pro formulář: se kterou rezervací se zadaný čas překrývá (čas a kdo); správci navíc rada rezervaci upravit či zrušit. */
function reservation_conflict_text(array $c, bool $admin = true): string
{
    return 'V tomto čase už je prostor rezervovaný: ' . cz_date($c['res_date']) . ' ' . $c['time_from'] . '–' . $c['time_to'] . ', ' . author_label($c)
        . ($admin ? '. Zvolte jiný čas, nebo tu rezervaci nejdřív upravte či zrušte.' : '. Zvolte jiný čas.');
}
function crud_display(array $field, mixed $value): string
{
    return match ($field[1]) {
        'select' => (string) (($field[3]())[$value] ?? ($value === null || $value === '' ? '' : '?')),
        'check' => $value ? 'ano' : 'ne',
        'date' => cz_date($value ? (string) $value : null),
        'decimal' => $value === null ? '' : rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ','),
        'number' => (int) $value ? (string) (int) $value : '',
        default => (string) $value,
    };
}
/** Stav termínu revize: 'overdue', 'soon' (do 30 dní) nebo ''. */
function maintenance_state(?string $next): string
{
    if (!$next) {
        return '';
    }
    return $next < date('Y-m-d') ? 'overdue' : ($next <= date('Y-m-d', time() + 30 * 86400) ? 'soon' : '');
}

// ---------- Úlohy jednou denně (bez plánovače na hostingu: spustí je první návštěva dne) ----------

/** Kdy spustit denní úlohy: po odeslání odpovědi (PHP-FPM), jinak hned. Vrací 'after' / 'now' / '' (dnes už proběhly). */
function daily_tasks_schedule(?int $hour = null, ?bool $cronHealthy = null, ?bool $cronRequest = null): string
{
    if (setting('last_daily') === date('Y-m-d')) {
        return '';
    }
    $cronRequest ??= str_starts_with((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'spolecnyweb-cron/');
    $cronHealthy ??= cron_healthy();
    $hour ??= (int) date('G');
    // Plánovač (/cron/<klíč>) běží: úlohy spustí on brzy ráno, návštěvník na ně nečeká. Pojistka: dům, na který
    // se plánovač do 10 h nedostal, je dostane od první návštěvy jako dřív.
    if (!$cronRequest && $cronHealthy && $hour < 10) {
        return 'cron';
    }
    if (!function_exists('fastcgi_finish_request')) {   // hosting bez PHP-FPM (cgi-fcgi): odpověď nejde odeslat dřív
        $run = fn() => app_shell_off(fn() => daily_tasks($cronRequest ? 8.0 : 2.0));
        function_exists('slow_log_bg') ? slow_log_bg('denni-ulohy', $run) : $run();
        return 'now';
    }
    register_shutdown_function(function () {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // relace se uvolní hned – další stránka téhož uživatele nečeká na úlohy
        }
        fastcgi_finish_request();
        ignore_user_abort(true);
        @set_time_limit(120);
        try {
            app_shell_off(fn() => daily_tasks(8.0));
        } catch (Throwable $e) {
            error_log('SVJ web, denní úlohy: ' . $e->getMessage());
        }
    });
    return 'after';
}
/** Běžel plánovač (/cron/<klíč>) za posledních 26 hodin? Bez platformy (jeden web) se neví – pak ne. */
function cron_healthy(): bool
{
    return function_exists('platform_enabled') && platform_enabled() && function_exists('pset') && (int) pset('cron_last') > time() - 26 * 3600;
}
/** robots.txt webu domu: soukromé části mimo vyhledávače; zkušební prostředí celé mimo. */
function tenant_robots_txt(): string
{
    if (function_exists('is_staging') && is_staging()) {
        return "User-agent: *\nDisallow: /\n";
    }
    return "User-agent: *\nDisallow: /admin\nDisallow: /muj-ucet\nDisallow: /vzhled/\nDisallow: /api/\n";
}

/** $indexBudget = kolik sekund smí trvat indexace nových dokumentů (návštěva 2 s, plánovač 8 s). */
function daily_tasks(float $indexBudget = 8.0): void
{
    // Přímo z databáze, ne z načtených nastavení: úlohy po odeslání stránky mohou běžet z více souběžných požadavků.
    $last = one("SELECT value FROM settings WHERE `key` = 'last_daily'");
    if (($last['value'] ?? '') === date('Y-m-d')) {
        return;
    }
    q("INSERT INTO settings (`key`, value) VALUES ('last_daily', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [date('Y-m-d')]);
    if (function_exists('obor') && obor() !== '') {   // honební společenstvo, zahrádkáři, spolek: připomínky domu (revize, spotřeba, autopilot…) jim neposílat
        search_index_pending(200, $indexBudget);
        foreach (array_intersect((array) ($GLOBALS['EXT_DAILY'] ?? []), OBOR_WEB_DAILY) as $extDaily) {
            try {
                $extDaily();
            } catch (Throwable $e) {
                error_log('SVJ web, rozšíření ' . $extDaily . ': ' . $e->getMessage());
            }
        }
        return;
    }
    if (function_exists('meter_daily')) {
        meter_daily();   // měsíční informace o spotřebě (dálkové odečty)
    }
    if (function_exists('search_index_pending')) {
        search_index_pending(200, $indexBudget);   // text z nových dokumentů pro hledání
    }
    if (function_exists('isir_daily')) {
        try {
            isir_daily();   // insolvence vlastníků-firem, jednou týdně
        } catch (Throwable $e) {
            error_log('SVJ web, insolvenční rejstřík: ' . $e->getMessage());
        }
    }
    if (function_exists('ticket_daily')) {
        try {
            ticket_daily();   // připomínky hlášení po termínu
        } catch (Throwable $e) {
            error_log('SVJ web, hlášení: ' . $e->getMessage());
        }
    }
    if (function_exists('bank_daily')) {
        try {
            bank_daily();   // platby z banky (Fio API), je-li zadán token
        } catch (Throwable $e) {
            error_log('SVJ web, banka: ' . $e->getMessage());
        }
    }
    if (function_exists('digest_daily')) digest_daily();   // týdenní přehled pro obyvatele (app/ext/moda_lib.php)
    if (function_exists('modf_daily')) {
        modf_daily();   // provoz domu: smlouvy, vyúčtování (chyby zachytí sama)
    }
    foreach ((array) ($GLOBALS['EXT_DAILY'] ?? []) as $extDaily) {   // rozšíření (app/ext): $GLOBALS['EXT_DAILY'][] = 'funkce'
        try {
            $extDaily();
        } catch (Throwable $e) {
            error_log('SVJ web, rozšíření ' . (is_string($extDaily) ? $extDaily : '') . ': ' . $e->getMessage());
        }
    }
    if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return;
    }
    $due = all('SELECT * FROM maintenance WHERE next_date IS NOT NULL AND next_date <= ? AND (reminded_for IS NULL OR reminded_for <> next_date)', [date('Y-m-d', time() + 30 * 86400)]);
    if (!$due) {
        return;
    }
    $lines = array_map(fn($m) => '- ' . $m['title'] . ': ' . cz_date($m['next_date']) . ($m['next_date'] < date('Y-m-d') ? ' (PO TERMÍNU)' : '') . ($m['contractor'] ? ', ' . $m['contractor'] : ''), $due);
    $text = "Dobrý den,\n\nblíží se termín těchto revizí a kontrol v domě:\n\n" . implode("\n", $lines) . "\n\nPřehled a zápis provedení: " . absolute_url('/admin/revize') . "\n";
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $admin) {
        send_mail($admin['email'], 'Blíží se termín revize – ' . site('name'), $text);
    }
    push_notify(push_admin_ids(), site('name'), count($due) === 1 ? 'Blíží se termín revize: ' . $due[0]['title'] : 'Blíží se termín ' . count($due) . ' revizí a kontrol', '/admin/revize');
    foreach ($due as $m) {
        q('UPDATE maintenance SET reminded_for = next_date WHERE id = ?', [$m['id']]);
    }
}

// ---------- Záloha ----------

/** Tabulky v pořadí, v jakém je lze obnovit (nejdřív ty, na které se ostatní odkazují). */
const BACKUP_TABLES = ['users', 'units', 'user_units', 'posts', 'documents', 'post_documents', 'contacts', 'events', 'event_documents', 'forum_posts', 'tickets',
    'mailings', 'event_rsvp', 'mailing_recipients', 'settings', 'audit_log', 'polls', 'poll_items', 'poll_votes', 'maintenance', 'readings', 'resources', 'reservations', 'keys_log', 'surveys', 'survey_options', 'survey_answers', 'tasks', 'suppliers', 'unit_accounts', 'messages', 'ticket_files', 'event_presence', 'event_proxy_files', 'meeting_motions', 'meeting_votes', 'push_subs', 'ticket_log'];

// Žádosti o přiřazení k jednotce (schema_v10) – data domu. Přes EXT_BACKUP, ne BACKUP_TABLES, aby obnova starší zálohy
// (bez této tabulky) stávající žádosti nesmazala. Tabulku zakládá migrace, „ready“ proto není potřeba.
$GLOBALS['EXT_BACKUP'][] = ['tables' => ['unit_requests']];

/**
 * Tabulky v databázi domu, které do exportu dat domu (backup_data) záměrně nepatří – s důvodem.
 * Test BackupCoverageTest selže, když nová tabulka domu není v BACKUP_TABLES, v EXT_BACKUP ani tady.
 * (Úplná záloha služby, app/backup_lib.php, kopíruje celé databáze včetně těchto tabulek.)
 */
const EXPORT_SKIP = [
    'api_hooks' => 'webhooky s tajemstvím pro podpis zpráv – tajné; po obnově je výbor založí znovu a příjemci předá nové tajemství',
    'api_hook_queue' => 'fronta zpráv webhooků – dočasná, hotové zprávy se mažou po 30 dnech',
    'bankapi_tokens' => 'přístupy k API bank (souhlas výboru v bance) – tajné; po obnově výbor účet propojí znovu',
    'aifak_uploads' => 'soubory nahrané jen pro AI vytěžení faktury, ze kterých faktura ještě nevznikla; mažou se po 2 dnech',
    'login_attempts' => 'neúspěšná přihlášení z IP adres (ochrana proti hádání hesel), mažou se samy',
    'login_links' => 'jednorázové přihlašovací odkazy – tajné tokeny s krátkou platností',
    'rollam_pending' => 'rozpracovaný hlas per rollam čekající na ověřovací kód (hash kódu, platnost minuty)',
    'listing_hits' => 'omezení počtu zpráv a hlášení u inzerátů z jedné IP adresy, maže se po dni',
    'hybrid_live' => 'právě otevřené hlasování online; po skončení se maže, po obnově by hlasování „běželo“',
    'cin_attempts' => 'chybné PINy pracovníků úklidu z IP adres (ochrana proti hádání)',
    'meter_api_log' => 'technický záznam pokusů o automatický příjem odečtů (IP, odmítnuté klíče)',
    'api_keys' => 'tajné API klíče (hash) – po obnově na jiném serveru se vydají nové',
    'api_log' => 'technický záznam volání API (IP, stavové kódy)',
    'api_oauth_clients' => 'aplikace zaregistrované k přihlášení přes OAuth – po obnově se zaregistrují znovu samy',
    'api_oauth_codes' => 'jednorázové kódy a čekající žádosti o připojení aplikace (platnost minuty)',
    'api_oauth_grants' => 'připojení aplikací: otisky tajných tokenů – po obnově se aplikace připojí znovu',
    'bank_tokens' => 'tokeny Fio API k bankovním účtům – tajné; po obnově je výbor vloží znovu (účty jsou v bank_accounts)',
    'reports' => 'hlášení chyb a podnětů provozovateli služby (na platformě jsou v databázi služby), ne data domu',
    'report_messages' => 'vlákno k hlášení provozovateli – viz reports',
];

/**
 * Tabulky modulů z app/ext, které si je zakládají samy (*_ready): modul se do zálohy přihlásí
 * $GLOBALS['EXT_BACKUP'][] = ['ready' => 'nazev_ready', 'tables' => [nadřazené tabulky první, …]]. Před čtením i obnovou se tabulky založí.
 */
function backup_ext_tables(?PDO $pdo = null): array
{
    $out = [];
    foreach ($GLOBALS['EXT_BACKUP'] ?? [] as $m) {
        if (is_callable($m['ready'] ?? null)) {
            ($m['ready'])($pdo);
        }
        foreach ($m['tables'] ?? [] as $t) {
            if (preg_match('/^[a-z_]+$/', $t) && !in_array($t, $out, true) && !in_array($t, BACKUP_TABLES, true)) {
                $out[] = $t;
            }
        }
    }
    return $out;
}
function backup_data(): array
{
    ticket_ready();
    $data = ['format' => 'svj-backup-1', 'created' => date('c'), 'tables' => []];
    foreach (array_merge(BACKUP_TABLES, backup_ext_tables()) as $t) {
        $data['tables'][$t] = all("SELECT * FROM $t");
    }
    return $data;
}
/** Obnoví data ze zálohy do (prázdné nebo stávající) databáze: stávající obsah tabulek nahradí. */
function restore_data(array $data): array
{
    if (($data['format'] ?? '') !== 'svj-backup-1') {
        throw new RuntimeException('Soubor není záloha tohoto webu.');
    }
    $pdo = db();
    ticket_ready($pdo);
    // Tabulky modulů obnovíme jen, když je záloha obsahuje (starší zálohy je nemají – jejich obsah pak zůstane).
    $tables = array_merge(BACKUP_TABLES, array_values(array_filter(backup_ext_tables($pdo), fn($t) => array_key_exists($t, $data['tables'] ?? []))));
    $mysql = db_driver() === 'mysql';
    // MySQL má verzi struktury v settings (SQLite v PRAGMA user_version): po obnově musí zůstat ta, kterou databáze měla.
    // Dřív se zapsala pevná 16 a další otevření databáze pak znovu spouštělo hotové migrace (chyba, web nešel otevřít).
    $schemaVersion = $mysql ? (string) $pdo->query("SELECT value FROM settings WHERE `key` = 'schema_version'")->fetchColumn() : '';
    $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 0' : 'PRAGMA foreign_keys = OFF');
    $counts = [];
    $pdo->beginTransaction();
    foreach (array_reverse($tables) as $t) {
        $pdo->exec("DELETE FROM $t");
    }
    foreach ($tables as $t) {
        $counts[$t] = 0;
        foreach ($data['tables'][$t] ?? [] as $row) {
            $cols = array_keys($row);
            $pdo->prepare("INSERT INTO $t (" . implode(',', array_map(fn($c) => "`$c`", $cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($row));
            $counts[$t]++;
        }
    }
    // Číslo verze struktury patří k databázi, do které se obnovuje, ne k záloze (záloha může pocházet z jiného typu databáze).
    $pdo->exec("DELETE FROM settings WHERE `key` = 'schema_version'");
    if ($mysql) {
        $pdo->prepare("INSERT INTO settings (`key`, value) VALUES ('schema_version', ?)")->execute([$schemaVersion]);
    }
    $pdo->commit();
    $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');
    return $counts;
}

// ---------- Ochrana osobních údajů ----------

/** Otisky dřívějších výchozích znění stránky Ochrana osobních údajů – uložená beze změny se zobrazí v aktuálním znění. */
const PRIVACY_OLD = ['276690ad4ce6d9e01f8a965e33a7d432', 'feaa6891e3f77807f4e8f1639369d688'];
/**
 * Osobní údaje mimo tabulku users, které se se smazaným účtem samy nesmažou (tabulky bez cizího klíče): propojení s Googlem,
 * passkeys a zařízení pro upozornění. Volá se po smazání účtu – vlastním tlačítkem i výborem.
 */
function account_links_delete(int $userId): void
{
    adr_drop_account($userId);   // korespondenční adresa zadaná v účtu patří k jeho údajům
    sso_ready();
    passkey_ready();
    foreach (['user_sso', 'passkeys', 'push_subs'] as $table) {
        q("DELETE FROM $table WHERE user_id = ?", [$userId]);
    }
    moder_forget($userId);
}
function privacy_text(): string
{
    $t = setting('privacy_text');
    return $t === '' || in_array(md5($t), PRIVACY_OLD, true) ? PRIVACY_DEFAULT : $t;
}
const PRIVACY_DEFAULT = <<<'TXT'
## Kdo údaje zpracovává
Správcem osobních údajů je společenství vlastníků jednotek, kterému tento web patří. Kontakt na výbor najdete na stránce Kontakty.

## Jaké údaje web ukládá
- U účtů obyvatel: jméno, e-mail, telefon (pokud ho uvedete), zda jste vlastník nebo nájemník a ke které jednotce patříte.
- U jednotek: vlastníka podle katastru nemovitostí a spoluvlastnický podíl.
- Co na webu sami napíšete: příspěvky v diskuzi, nahlášené závady a požadavky, odečty měřidel, rezervace, potvrzení účasti na shromáždění a hlasy v hlasování.
- Koho jste si zablokovali a co jste nahlásili jako nevhodné, včetně nahlášeného textu.
- Provozní záznamy: čas přihlášení, neúspěšné pokusy o přihlášení a IP adresu, ze které přišly.

## K čemu údaje slouží
Ke správě domu a plnění povinností společenství: vedení seznamu členů, svolávání shromáždění, hlasování, řešení závad a rozesílání oznámení výboru. Provozní záznamy slouží k ochraně účtů před zneužitím.

## Kdo údaje vidí
- Výbor (správci webu) vidí všechny údaje kromě soukromých zpráv mezi obyvateli.
- Ostatní přihlášení obyvatelé vidí Vaše jméno a jednotku u příspěvků v diskuzi, u rezervací a v seznamu lidí, kterým lze napsat zprávu.
- Soukromé zprávy vidí jen odesílatel a příjemce. Když příjemce zprávy nahlásí jako nevhodné, uvidí správci webu posledních pět zpráv od nahlášeného a jméno toho, kdo je nahlásil.
- Koho máte zablokovaného, vidíte jen Vy. Zablokovaný se to od webu nedozví.
- Vaše hlasy v hlasování a nahlášené závady vidí jen výbor a lidé z Vaší jednotky.
- Veřejnost vidí jen jména a funkce členů výboru a kontrolní komise.

## Kdo údaje zpracovává pro společenství
- Provozovatel této webové služby, který web technicky provozuje a zálohuje (zpracovatel; je uveden v patičce nebo na stránce služby). Při řešení podpory může do webu nahlédnout jen pro čtení; každý takový vstup je zapsán v záznamech, které má výbor k dispozici.
- Pokud výbor používá funkce s umělou inteligencí (pomocník při psaní textů, asistent odpovídající podle dokumentů domu, překlad aktualit do jiných jazyků, návrh údajů z nahraného dokumentu), odesílá se ke zpracování společnosti Anthropic jen text potřebný pro danou funkci. Asistent dostane jen údaje, které tazatel na webu sám vidí – nikdy údaje jiných jednotek. Obsah se podle podmínek poskytovatele nepoužívá k trénování AI. Výbor může AI na webu vypnout a nemá do ní vkládat osobní údaje, které tam být nemusí.
Údaje se nepředávají nikomu dalšímu a nepoužívají se k reklamě.

## E-maily
Výbor Vám může posílat důležité zprávy e-mailem. Zasílání si můžete vypnout ve svém účtu. U rozeslaných zpráv web eviduje, zda byla zpráva otevřena a zda jste klikli na odkaz v ní, aby výbor věděl, ke komu se informace dostala.

## Cookies
Web používá jen nezbytné cookies: pro přihlášení, zvolený jazyk a světlý nebo tmavý vzhled. Nepoužívá reklamní ani sledovací cookies třetích stran, proto nezobrazuje cookie lištu.
Když si web přidáte na plochu telefonu a přihlásíte se, uloží si telefon pár základních stránek (úvod, Můj byt, kontakty, termíny, aktuality), abyste si je přečetli i bez signálu, a rozepsaný text hlášení. Uložené je to jen ve Vašem telefonu a odhlášením se to smaže.

## Jak dlouho údaje uchováváme
Po dobu, kdy jste vlastníkem nebo obyvatelem domu, a dále po dobu, kterou společenství ukládají právní předpisy (například zápisy ze shromáždění a výsledky hlasování). Provozní záznamy o přihlášení slouží bezpečnosti a uchovávají se nejdéle po dobu existence webu. Hlášení nevhodného obsahu se smaže 180 dnů po vyřízení.

## Vaše práva a jak je uplatnit
- **Přístup a přenositelnost:** po přihlášení si v části Můj účet → Moje údaje a soukromí stáhnete vše, co o Vás web ukládá.
- **Oprava:** jméno, telefon a heslo změníte ve svém účtu; ostatní opraví výbor.
- **Výmaz („právo být zapomenut“):** účet si můžete sami zrušit tamtéž. Zůstanou jen údaje, které společenství musí uchovat ze zákona (seznam vlastníků, zápisy a výsledky hlasování), a příspěvky bez Vašeho jména.
- **Námitka a omezení zpracování:** e-maily od výboru a zprávy od sousedů vypnete ve svém účtu; s dalšími požadavky se obraťte na výbor.
- **Stížnost:** můžete ji podat u Úřadu pro ochranu osobních údajů (www.uoou.cz).
Na žádosti odpovídá výbor bez zbytečného odkladu, nejpozději do jednoho měsíce. Kontakt najdete na stránce Kontakty.
TXT;

// ---------- Import obsahu z jiného webu (soubor JSON připravený převodem) ----------

// ---------- Termíny do kalendáře (formát iCalendar, který umí Google, Apple i Outlook) ----------

/** Začátek a konec termínu: [začátek, konec, celodenní]. Čas „18:00“ nebo „18.00“ se rozpozná, jinak je termín celodenní. */
function event_times(array $ev): array
{
    if (preg_match('/(\d{1,2})[:.](\d{2})/', (string) $ev['event_time'], $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
        $start = strtotime($ev['event_date'] . sprintf(' %02d:%02d:00', $m[1], $m[2]));
        return [$start, $start + 2 * 3600, false];
    }
    $start = strtotime($ev['event_date'] . ' 00:00:00');
    return [$start, strtotime($ev['event_date'] . ' +1 day'), true];
}
function ics_text(string $s): string
{
    return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', ''], trim($s));
}
/** Kalendář se zadanými termíny. Řádky se podle normy lámou po 75 bajtech. */
function ics_calendar(array $events): string
{
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) parse_url(absolute_url('/'), PHP_URL_HOST)) ?: 'svj';
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SVJ web//CS', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . ics_text(site('name')), 'X-WR-TIMEZONE:Europe/Prague',
        'BEGIN:VTIMEZONE', 'TZID:Europe/Prague', 'BEGIN:DAYLIGHT', 'TZOFFSETFROM:+0100', 'TZOFFSETTO:+0200', 'TZNAME:CEST', 'DTSTART:19700329T020000', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'END:DAYLIGHT',
        'BEGIN:STANDARD', 'TZOFFSETFROM:+0200', 'TZOFFSETTO:+0100', 'TZNAME:CET', 'DTSTART:19701025T030000', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'END:STANDARD', 'END:VTIMEZONE'];
    foreach ($events as $ev) {
        [$start, $end, $allDay] = event_times($ev);
        $about = trim($ev['note'] . ($ev['program'] !== '' ? "\n\nProgram:\n" . str_replace('**', '', $ev['program']) : '') . "\n\n" . absolute_url('/terminy/' . $ev['id']));
        array_push($lines, 'BEGIN:VEVENT', 'UID:termin-' . (int) $ev['id'] . '@' . $host, 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            $allDay ? 'DTSTART;VALUE=DATE:' . date('Ymd', $start) : 'DTSTART;TZID=Europe/Prague:' . date('Ymd\THis', $start),
            $allDay ? 'DTEND;VALUE=DATE:' . date('Ymd', $end) : 'DTEND;TZID=Europe/Prague:' . date('Ymd\THis', $end),
            'SUMMARY:' . ics_text($ev['title'] . ' – ' . site('name')), 'DESCRIPTION:' . ics_text($about));
        if ($ev['place'] !== '') {
            $lines[] = 'LOCATION:' . ics_text($ev['place']);
        }
        array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . ics_text($ev['title']), 'TRIGGER:-P1D', 'END:VALARM', 'END:VEVENT');
    }
    $lines[] = 'END:VCALENDAR';
    return ics_fold($lines);
}
/** Řádky kalendáře podle normy: zalomení po 75 bajtech, konce CRLF. */
function ics_fold(array $lines): string
{
    $out = '';
    foreach ($lines as $line) {
        while (strlen($line) > 73) {
            $cut = 73;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;   // nelámat uprostřed znaku
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        $out .= $line . "\r\n";
    }
    return $out;
}
function send_ics(string $body, string $filename): never
{
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    file_cache(false);
    echo $body;
    exit;
}
function google_calendar_url(array $ev): string
{
    [$start, $end, $allDay] = event_times($ev);
    return 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => $ev['title'] . ' – ' . site('name'),
        'dates' => $allDay ? date('Ymd', $start) . '/' . date('Ymd', $end) : date('Ymd\THis', $start) . '/' . date('Ymd\THis', $end), 'ctz' => 'Europe/Prague',
        'details' => trim($ev['note'] . "\n" . absolute_url('/terminy/' . $ev['id'])), 'location' => $ev['place']]);
}
/**
 * Odkaz, který v Outlooku na webu otevře nový termín s vyplněnými údaji.
 * $host: outlook.office.com (pracovní a školní účty Microsoft 365) nebo outlook.live.com (Outlook.com, Hotmail).
 */
function outlook_calendar_url(array $ev, string $host = 'outlook.office.com'): string
{
    [$start, $end, $allDay] = event_times($ev);
    return 'https://' . $host . '/calendar/0/deeplink/compose?' . http_build_query(['path' => '/calendar/action/compose', 'rru' => 'addevent',
        'subject' => $ev['title'] . ' – ' . site('name'), 'startdt' => $allDay ? date('Y-m-d', $start) : date('c', $start), 'enddt' => $allDay ? date('Y-m-d', $end) : date('c', $end),
        'allday' => $allDay ? 'true' : 'false', 'body' => trim($ev['note'] . "\n" . absolute_url('/terminy/' . $ev['id'])), 'location' => $ev['place']], '', '&', PHP_QUERY_RFC3986);
}
/** Odkaz, kterým si uživatel v Outlooku na webu přidá odběr kalendáře domu. */
function outlook_subscribe_url(string $feed, string $host = 'outlook.office.com'): string
{
    return 'https://' . $host . '/calendar/0/addfromweb?' . http_build_query(['url' => $feed, 'name' => 'Termíny – ' . site('name')], '', '&', PHP_QUERY_RFC3986);
}
/** Tajná část adresy, na které si kalendářové aplikace samy stahují všechny termíny (přihlásit se neumějí). */
function calendar_token(bool $new = false): string
{
    $t = setting('calendar_token');
    if ($new || !preg_match('/^[a-f0-9]{32}$/', $t)) {   // $new: správce adresu vyměnil (např. odstěhovaní obyvatelé ji mají v kalendáři)
        $t = bin2hex(random_bytes(16));
        q('DELETE FROM settings WHERE `key` = ?', ['calendar_token']);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['calendar_token', $t]);
        setting('__reset');
    }
    return $t;
}

// ---------- Základní dokumenty společenství: přehled toho, co má na webu být, a nahrání jedním krokem ----------

/** klíč → [název dokumentu, kategorie, viditelnost, k čemu slouží] */
const CORE_DOCS = [
    'stanovy' => ['Stanovy společenství', 'zakladni', 'public', 'Základní pravidla společenství; vlastníci je hledají nejčastěji.'],
    'domovni-rad' => ['Domovní řád', 'zakladni', 'public', 'Pravidla užívání domu a společných prostor.'],
    'prohlaseni' => ['Prohlášení vlastníka', 'zakladni', 'residents', 'Vymezení jednotek a spoluvlastnických podílů.'],
    'rejstrik' => ['Výpis z rejstříku společenství', 'zakladni', 'public', 'Aktuální zápis výboru a sídla.'],
    'sprava' => ['Smlouva o správě domu', 'zakladni', 'residents', 'Smlouva se správcem nebo účetní firmou.'],
    'pojisteni' => ['Pojistná smlouva domu', 'zakladni', 'residents', 'Hodí se při hlášení pojistné události.'],
    'penb' => ['Průkaz energetické náročnosti budovy', 'zakladni', 'public', 'Vlastníci ho potřebují při prodeji nebo pronájmu bytu.'],
    'pozarni-rad' => ['Požární řád a evakuační plán', 'zakladni', 'public', 'Co dělat při požáru, kde jsou hasicí přístroje a uzávěry.'],
    'gdpr' => ['Zásady zpracování osobních údajů', 'zakladni', 'public', 'Jak společenství nakládá s údaji vlastníků.'],
    'rozpocet' => ['Rozpočet a plán oprav', 'oznameni', 'residents', 'Schválený rozpočet a plán čerpání fondu oprav na letošní rok.'],
    'plna-moc' => ['Plná moc na shromáždění (formulář)', 'formulare', 'public', 'Vzor k vytištění pro vlastníky, kteří nemohou přijít.'],
    'zmena-osob' => ['Oznámení změny počtu osob (formulář)', 'formulare', 'public', 'Pro rozúčtování služeb podle počtu osob.'],
    'zmena-vlastnika' => ['Oznámení změny vlastníka (formulář)', 'formulare', 'public', 'Při prodeji nebo převodu jednotky.'],
];
/** Který dokument je k danému základnímu dokumentu nahraný (nebo null). */
function core_doc(string $key): ?array
{
    $id = (int) setting('core_doc_' . $key);
    return $id ? one('SELECT * FROM documents WHERE id = ?', [$id]) : null;
}
