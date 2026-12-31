<?php
declare(strict_types=1);

/*
 * Komunikace – skupiny příjemců (edice Standard, funkce 'skupiny').
 *
 * Hromadný e-mail (a SMS) jen části domu. Výběr příjemců je dvojice [komu, kde]:
 *   komu: 'owners' (vlastníci), 'all' (všichni obyvatelé), 'committee' (výbor: správci webu a členové výboru podle funkce),
 *   kde:  '' (celý dům), 'vchod:A', 'patro:3', 'skupina:5' (vlastní pojmenovaná skupina jednotek, např. „Garáže“).
 * Bez funkce 'skupiny' zůstává jen dosavadní volba vlastníci / všichni (AUDIENCES v app/lib.php).
 *
 * Tabulka mailings má u sloupce audience omezení na 'owners'/'all' – přesný výběr se proto ukládá zvlášť (mailing_scope).
 * Odeslání hromadné zprávy (mailing_deliver) sdílí formulář Zprávy e-mailem i naplánované odeslání (app/ext/planovani_lib.php).
 */

const RCPT_WHO = ['owners' => 'Vlastníci', 'all' => 'Všichni obyvatelé (vlastníci i nájemníci)', 'committee' => 'Výbor'];
/** Funkce, které patří k výboru (kontrolní komise a správce domu ne). */
const RCPT_COMMITTEE_POSITIONS = ['predseda_svj', 'predseda', 'mistopredseda', 'clen_vyboru'];

$GLOBALS['EXT_ADMIN_NAV']['/admin/skupiny-prijemcu'] = ['Skupiny příjemců', 'Komunikace'];

function rcpt_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = pdo_key($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $txt = $mysql ? 'TEXT NOT NULL' : "TEXT NOT NULL DEFAULT ''";
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS rcpt_groups (id $id, name {$s(80)}, unit_ids $txt, created_at {$s(19)})$end");
    $pdo->exec('CREATE TABLE IF NOT EXISTS mailing_scope (mailing_id ' . ($mysql ? 'INT' : 'INTEGER') . " NOT NULL PRIMARY KEY, who {$s(12)}, place {$s(40)}, label {$s(200)})$end");
}

/** Smí web posílat jen části domu? */
function rcpt_on(): bool
{
    return plan_has('skupiny');
}

// ---------- Vlastní skupiny jednotek ----------

function rcpt_groups(): array
{
    rcpt_ready();
    return db_once('rcpt_groups', function () {
        $out = [];
        foreach (all('SELECT * FROM rcpt_groups ORDER BY name') as $g) {
            $g['units'] = array_values(array_filter(array_map('intval', explode(',', (string) $g['unit_ids']))));
            $out[(int) $g['id']] = $g;
        }
        return $out;
    });
}
function rcpt_group(int $id): ?array
{
    return rcpt_groups()[$id] ?? null;
}
/** Uloží skupinu (nová: $id = 0). Vrací [id, chyby]. */
function rcpt_group_save(int $id, string $name, array $unitIds): array
{
    rcpt_ready();
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    $valid = array_map('intval', array_column(all('SELECT id FROM units'), 'id'));
    $unitIds = array_values(array_unique(array_intersect(array_map('intval', $unitIds), $valid)));
    sort($unitIds);
    $errors = [];
    if ($name === '' || mb_strlen($name) > 60) {
        $errors[] = 'Vyplňte název skupiny (nejvýše 60 znaků).';
    } elseif (val('SELECT COUNT(*) FROM rcpt_groups WHERE LOWER(name) = LOWER(?) AND id <> ?', [$name, $id])) {
        $errors[] = 'Skupina s tímto názvem už existuje.';
    }
    if (!$unitIds) {
        $errors[] = 'Vyberte alespoň jednu jednotku.';
    }
    if ($errors) {
        return [$id, $errors];
    }
    if ($id && rcpt_group($id)) {
        q('UPDATE rcpt_groups SET name = ?, unit_ids = ? WHERE id = ?', [$name, implode(',', $unitIds), $id]);
    } else {
        q('INSERT INTO rcpt_groups (name, unit_ids, created_at) VALUES (?,?,?)', [$name, implode(',', $unitIds), date('Y-m-d H:i:s')]);
        $id = (int) db()->lastInsertId();
    }
    return [$id, []];
}
function rcpt_group_delete(int $id): void
{
    rcpt_ready();
    q('DELETE FROM rcpt_groups WHERE id = ?', [$id]);
}

// ---------- Části domu ----------

/** Popis patra: „3“ → „3. patro“, „0“ → „přízemí“, jiný text zůstane, jak je. */
function rcpt_floor_label(string $floor): string
{
    $f = trim($floor);
    if ($f === '0') {
        return 'přízemí';
    }
    if (preg_match('/^-\d+$/', $f)) {
        return ltrim($f, '-') . '. podzemní podlaží';
    }
    return preg_match('/^\d+$/', $f) ? $f . '. patro' : $f;
}
/** Vchody a patra z evidence jednotek; formulář zprávy se na ně ptá u každé nabízené části domu. */
function rcpt_entrances(): array
{
    return db_once('unit_entrances', fn() => array_column(all("SELECT DISTINCT entrance FROM units WHERE entrance <> '' ORDER BY entrance"), 'entrance'));
}
function rcpt_floors(): array
{
    return db_once('unit_floors', fn() => array_column(all("SELECT DISTINCT floor FROM units WHERE floor <> ''"), 'floor'));
}
/** Druhy jednotek, které dům má (byty, garáže, nebytové prostory) – podle evidence jednotek (units.kind). */
function rcpt_kinds(): array
{
    $labels = ['byt' => 'Byty', 'garaz' => 'Garáže', 'nebyt' => 'Nebytové prostory'];
    $have = db_once('unit_kinds', fn() => array_column(all("SELECT DISTINCT kind FROM units WHERE kind <> ''"), 'kind'));
    return array_intersect_key($labels, array_flip($have));
}
/**
 * Části domu, kterým jde zpráva poslat: [nadpis skupiny => [klíč => popis]].
 * Vchody a patra se nabízejí, jen když jich dům má víc (u jediného vchodu by volba nic nezměnila).
 */
function rcpt_places(): array
{
    $out = ['' => ['' => 'Celý dům']];
    if (!rcpt_on()) {
        return $out;
    }
    // Druh jednotky: hotové skupiny podle evidence (např. jen garáže) – nabízí se, když dům má víc druhů jednotek.
    $kinds = rcpt_kinds();
    if (count($kinds) > 1) {
        foreach ($kinds as $k => $label) {
            $out['Druh jednotky']['druh:' . $k] = $label;
        }
    }
    $entrances = array_values(array_filter(rcpt_entrances(), 'strlen'));
    if (count($entrances) > 1) {
        foreach ($entrances as $en) {
            $out['Vchod']['vchod:' . $en] = 'Vchod ' . $en;
        }
    }
    $floors = array_values(array_filter(array_map('trim', rcpt_floors()), 'strlen'));
    $floors = array_values(array_unique($floors));
    usort($floors, fn($a, $b) => is_numeric($a) && is_numeric($b) ? (int) $a <=> (int) $b : strnatcasecmp($a, $b));
    if (count($floors) > 1) {
        foreach ($floors as $f) {
            $out['Patro']['patro:' . $f] = mb_strtoupper(mb_substr(rcpt_floor_label($f), 0, 1)) . mb_substr(rcpt_floor_label($f), 1);
        }
    }
    foreach (rcpt_groups() as $g) {
        $out['Vlastní skupina']['skupina:' . $g['id']] = $g['name'];
    }
    return $out;
}
function rcpt_place_label(string $where): string
{
    foreach (rcpt_places_all() as $k => $label) {
        if ($k === $where) {
            return $label;
        }
    }
    return '';
}
/** Všechny části domu bez ohledu na edici (pro popis už odeslaných zpráv). */
function rcpt_places_all(): array
{
    $out = ['' => 'Celý dům'];
    foreach (rcpt_kinds() as $k => $label) {
        $out['druh:' . $k] = mb_strtolower($label);
    }
    foreach (rcpt_entrances() as $en) {
        $out['vchod:' . $en] = 'vchod ' . $en;
    }
    foreach (rcpt_floors() as $f) {
        $out['patro:' . trim((string) $f)] = rcpt_floor_label((string) $f);
    }
    foreach (rcpt_groups() as $g) {
        $out['skupina:' . $g['id']] = 'skupina „' . $g['name'] . '“';
    }
    return $out;
}
/** Platná kombinace [komu, kde] pro tento web, jinak výchozí [vlastníci, celý dům]. */
function rcpt_normalize(string $who, string $where): array
{
    if (!isset(RCPT_WHO[$who]) || ($who === 'committee' && !rcpt_on())) {
        return ['owners', ''];
    }
    if ($who === 'committee' || $where === '') {
        return [$who, ''];
    }
    foreach (rcpt_places() as $items) {
        if (isset($items[$where])) {
            return [$who, $where];
        }
    }
    return [$who, ''];
}
/** Jednotky dané části domu (null = celý dům). */
function rcpt_unit_ids(string $where): ?array
{
    if ($where === '') {
        return null;
    }
    [$kind, $value] = array_pad(explode(':', $where, 2), 2, '');
    $ids = match ($kind) {
        'vchod' => array_column(all('SELECT id FROM units WHERE entrance = ?', [$value]), 'id'),
        'patro' => array_column(all('SELECT id FROM units WHERE TRIM(floor) = ?', [$value]), 'id'),
        'druh' => array_column(all('SELECT id FROM units WHERE kind = ?', [$value]), 'id'),
        'skupina' => rcpt_group((int) $value)['units'] ?? [],
        default => [],
    };
    return array_map('intval', $ids);
}
/** Účty, které patří k výběru [komu, kde] (bez ohledu na to, zda mají zapnuté zasílání). Null = bez omezení. */
function rcpt_user_ids(string $who, string $where): ?array
{
    $ids = null;
    if ($who === 'committee') {
        $in = implode(',', array_map(fn($p) => "'" . $p . "'", RCPT_COMMITTEE_POSITIONS));
        $ids = array_map('intval', array_column(all("SELECT id FROM users WHERE role = 'admin' OR position IN ($in)"), 'id'));
    }
    $units = rcpt_unit_ids($where);
    if ($units !== null) {
        $byUnit = $units ? array_map('intval', array_column(all('SELECT DISTINCT user_id FROM user_units WHERE unit_id IN (' . implode(',', $units) . ')'), 'user_id')) : [];
        $ids = $ids === null ? $byUnit : array_values(array_intersect($ids, $byUnit));
    }
    return $ids;
}
/** Příjemci hromadného e-mailu: [['id', 'name', 'email']] – jen aktivní účty se zapnutým zasíláním (jako mail_recipients). */
function rcpt_users(string $who, string $where): array
{
    [$who, $where] = rcpt_normalize($who, $where);
    $base = mail_recipients($who === 'owners' ? 'owners' : 'all');
    $ids = rcpt_user_ids($who, $where);
    if ($ids === null) {
        return $base;
    }
    $ids = array_flip($ids);
    return array_values(array_filter($base, fn($r) => isset($ids[(int) $r['id']])));
}
/**
 * Jednotky (ve zvolené části domu), kde zpráva nedojde žádnému vlastníkovi: k jednotce není účet vlastníka s e-mailem mezi příjemci.
 * $userIds = účty, kterým zpráva skutečně odešla (už odeslaná zpráva); null = komu by odešla teď. Vrací řádky jednotek.
 */
function rcpt_units_without_email(string $who = 'owners', string $where = '', ?array $userIds = null): array
{
    [$who, $where] = rcpt_normalize($who, $where);
    $userIds ??= array_column(rcpt_users($who, $where), 'id');
    $userIds = array_values(array_filter(array_map('intval', $userIds)));
    $reached = $userIds ? array_flip(array_map('intval', array_column(all("SELECT DISTINCT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id
        WHERE u.kind = 'owner' AND u.email <> '' AND uu.user_id IN (" . implode(',', $userIds) . ')'), 'unit_id'))) : [];
    $scope = rcpt_unit_ids($where);
    return array_values(array_filter(all_units(), fn($un) => !isset($reached[(int) $un['id']]) && ($scope === null || in_array((int) $un['id'], $scope, true))));
}
/** Věta pro správce: „3 jednotky nemají e-mail: 12A/1, 12B/2, 12B/5“ ('' = e-mail má každá jednotka). */
function rcpt_no_email_text(array $units): string
{
    $n = count($units);
    if (!$n) {
        return '';
    }
    return $n . ($n === 1 ? ' jednotka nemá' : ($n < 5 ? ' jednotky nemají' : ' jednotek nemá')) . ' e-mail: ' . implode(', ', array_map('unit_name', $units));
}
/** Popis výběru pro lidi: „Vlastníci – vchod A“, „Výbor“. */
function rcpt_label(string $who, string $where): string
{
    $base = ['owners' => 'Vlastníci', 'all' => 'Všichni obyvatelé', 'committee' => 'Výbor'][$who] ?? 'Vlastníci';
    $place = $where !== '' ? rcpt_place_label($where) : '';
    return $base . ($place !== '' ? ' – ' . $place : '');
}
/** Počty příjemců pro všechny nabízené kombinace: ['owners|vchod:A' => 12, …] – formulář z nich ukazuje počet hned při výběru. */
function rcpt_counts(): array
{
    $out = [];
    $places = [];
    foreach (rcpt_places() as $items) {
        $places = array_merge($places, array_keys($items));
    }
    foreach (array_keys(RCPT_WHO) as $who) {
        if ($who === 'committee' && !rcpt_on()) {
            continue;
        }
        foreach ($who === 'committee' ? [''] : $places as $where) {
            $out[$who . '|' . $where] = count(rcpt_users($who, (string) $where));
        }
    }
    return $out;
}
/** Uloží k odeslané zprávě přesný výběr příjemců (jen když nejde o celý dům vlastníků / všech). */
function rcpt_mailing_save(int $mailingId, string $who, string $where): void
{
    if ($who !== 'committee' && $where === '') {
        return;
    }
    rcpt_ready();
    q('INSERT INTO mailing_scope (mailing_id, who, place, label) VALUES (?,?,?,?)', [$mailingId, $who, $where, mb_substr(rcpt_label($who, $where), 0, 200)]);
}
/** Komu zpráva odešla – pro přehled odeslaných zpráv. */
function rcpt_mailing_label(array $m): string
{
    rcpt_ready();
    $label = db_once('mailing_scope', fn() => array_column(all('SELECT mailing_id, label FROM mailing_scope'), 'label', 'mailing_id'))[(int) $m['id']] ?? null;
    return is_string($label) && $label !== '' ? $label : ($m['audience'] === 'owners' ? 'Vlastníci' : 'Všichni obyvatelé');
}

// ---------- Odeslání hromadné zprávy ----------

/**
 * Rozešle hromadnou zprávu a zapíše ji do historie. $m = ['subject', 'body', 'audience' (komu), 'scope' (kde)].
 * Volá ji formulář Zprávy e-mailem i naplánované odeslání. Vrací ['id', 'sent', 'failed' => [jména]].
 * $push = false: bez upozornění do telefonu (aktualita rozeslaná e-mailem už upozornění „Nová aktualita“ má).
 */
function mailing_deliver(array $m, int $authorId, bool $push = true): array
{
    [$who, $where] = rcpt_normalize((string) ($m['audience'] ?? 'owners'), (string) ($m['scope'] ?? ''));
    $recipients = rcpt_users($who, $where);
    $tracked = setting_on('mail_tracking');
    q('INSERT INTO mailings (subject, body, audience, tracked, sent_by) VALUES (?,?,?,?,?)', [$m['subject'], $m['body'], $who === 'owners' ? 'owners' : 'all', $tracked ? 1 : 0, $authorId ?: null]);
    $mailingId = (int) db()->lastInsertId();
    rcpt_mailing_save($mailingId, $who, $where);
    $sent = 0;
    $failed = [];
    // Hromadná zpráva: nad hodinový limit hostingu čeká ve frontě a odchází postupně.
    mail_bulk(function () use ($m, $tracked, $mailingId, $recipients, &$sent, &$failed) {
        foreach ($recipients as $r) {
            $token = bin2hex(random_bytes(16));
            [$text, $html] = build_mail($m['body'], $tracked ? $token : null);
            $ok = send_mail($r['email'], $m['subject'], $text, $html);
            $ok ? $sent++ : $failed[] = $r['name'] . ' <' . $r['email'] . '>';
            q('INSERT INTO mailing_recipients (mailing_id, user_id, name, email, token, sent_ok) VALUES (?,?,?,?,?,?)', [$mailingId, $r['id'], $r['name'], $r['email'], $token, $ok ? 1 : 0]);
        }
    });
    q('UPDATE mailings SET sent_count = ?, failed_count = ?, failed_list = ? WHERE id = ?', [$sent, count($failed), implode("\n", $failed), $mailingId]);
    if ($push) {
        push_notify(array_column($recipients, 'id'), site('name'), (function_exists('obor') && obor() !== '' ? '' : 'Zpráva od výboru: ') . $m['subject'], '/');
    }
    audit('mailing_sent', $m['subject'] . ' · ' . $sent . ' příjemců', $authorId ?: null);
    return ['id' => $mailingId, 'sent' => $sent, 'failed' => $failed];
}

/** Kam po odeslání zprávy: pozvánka otevřená ze shromáždění se vrací na jeho svolání, jinak detail zprávy. */
function mailing_after_send_path(int $mailingId, ?array $invite): string
{
    return $invite ? (string) $invite['back'] : '/admin/zpravy/' . $mailingId;
}

// ---------- Aktualita e-mailem ----------

/** Předmět a text e-mailu z aktuality (odkaz „Poslat e-mailem“ v seznamu aktualit i zaškrtávátko ve formuláři). */
function post_mail_text(array $p): array
{
    $docs = post_documents((int) $p['id']);
    return [(string) $p['title'], trim((string) $p['body']) . "\n\nCelé oznámení" . ($docs ? ' včetně příloh' : '') . ' najdete na webu: ' . absolute_url('/aktuality/' . $p['id'])
        . ($p['visibility'] === 'residents' || array_filter($docs, fn($d) => $d['visibility'] === 'residents') ? "\n(Pro zobrazení se přihlaste.)" : '')];
}
/** Komu aktualitu rozeslat podle její viditelnosti: „Jen vlastníci“ jen vlastníkům, jinak všem obyvatelům s účtem. */
function post_mail_audience(array $p): string
{
    return vis_key($p) === 'owners' ? 'owners' : 'all';
}
/**
 * Rozešle zveřejněnou aktualitu e-mailem (zaškrtávátko „Rozeslat e-mailem obyvatelům“ a naplánované zveřejnění).
 * Stejná cesta jako hromadná zpráva (mailing_deliver), se stejnými kontrolami: adresa odesílatele a limit e-mailů edice.
 * Vrací ['sent' => počet, 'error' => důvod, proč nic neodešlo | null, 'note' => věta pro správce].
 */
function post_mail_out(int $postId, int $authorId): array
{
    $p = one('SELECT * FROM posts WHERE id = ?', [$postId]);
    if (!$p) {
        return ['sent' => 0, 'error' => 'Aktualita neexistuje.', 'note' => ''];
    }
    if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return ['sent' => 0, 'error' => 'E-mail se nerozeslal: nejdřív v Nastavení vyplňte adresu odesílatele e-mailů.', 'note' => ''];
    }
    $who = post_mail_audience($p);
    if ($limitError = plan_limit_error('mails', count(rcpt_users($who, '')))) {
        return ['sent' => 0, 'error' => 'E-mail se nerozeslal: ' . $limitError, 'note' => ''];
    }
    [$subject, $body] = post_mail_text($p);
    ['sent' => $sent, 'failed' => $failed] = mailing_deliver(['subject' => $subject, 'body' => $body, 'audience' => $who, 'scope' => ''], $authorId, false);
    $fake = in_array(mail_route(), ['staging-off', 'local'], true);
    $note = $fake ? "E-mail se skutečně nikomu nedoručil ($sent příjemců). " . mail_route_note()
        : "E-mail byl předán k odeslání $sent příjemcům (" . mb_strtolower(rcpt_label($who, '')) . ').' . mailq_note();
    return ['sent' => $sent, 'error' => null, 'note' => $note . ($failed ? ' Nepodařilo se: ' . count($failed) . ' – viz E-maily.' : '')];
}

// ---------- Oznámení hlasování e-mailem ----------

/**
 * Oznámí nové hlasování vlastníkům e-mailem (zaškrtávátko „Oznámit e-mailem vlastníkům“ ve formuláři hlasování).
 * Stejná cesta a kontroly jako rozeslání aktuality (post_mail_out): adresa odesílatele, limit e-mailů edice, mailing_deliver.
 * Text je poll_announce_mail(). Ukončenému hlasování se nic neposílá.
 * Vrací ['sent' => počet, 'error' => důvod, proč nic neodešlo | null, 'note' => věta pro správce].
 */
function poll_mail_out(int $pollId, int $authorId): array
{
    $poll = one('SELECT * FROM polls WHERE id = ?', [$pollId]);
    if (!$poll) {
        return ['sent' => 0, 'error' => 'Hlasování neexistuje.', 'note' => ''];
    }
    if ((string) $poll['closes_at'] < date('Y-m-d')) {
        return ['sent' => 0, 'error' => 'Oznámení se nerozeslalo: hlasování už skončilo.', 'note' => ''];
    }
    if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return ['sent' => 0, 'error' => 'Oznámení se nerozeslalo: nejdřív v Nastavení vyplňte adresu odesílatele e-mailů.', 'note' => ''];
    }
    if ($limitError = plan_limit_error('mails', count(rcpt_users('owners', '')))) {
        return ['sent' => 0, 'error' => 'Oznámení se nerozeslalo: ' . $limitError, 'note' => ''];
    }
    [$subject, $body] = poll_announce_mail($poll);
    ['sent' => $sent, 'failed' => $failed] = mailing_deliver(['subject' => $subject, 'body' => $body, 'audience' => 'owners', 'scope' => ''], $authorId);
    $fake = in_array(mail_route(), ['staging-off', 'local'], true);
    $note = $fake ? "Oznámení se skutečně nikomu nedoručilo ($sent vlastníků). " . mail_route_note()
        : "Oznámení bylo předáno k odeslání $sent vlastníkům." . mailq_note();
    return ['sent' => $sent, 'error' => null, 'note' => $note . ($failed ? ' Nepodařilo se: ' . count($failed) . ' – viz E-maily.' : '')];
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'rcpt_ready', 'tables' => ['rcpt_groups', 'mailing_scope']];
