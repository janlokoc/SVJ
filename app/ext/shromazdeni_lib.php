<?php
declare(strict_types=1);

/*
 * Shromáždění vlastníků jako samostatná část webu (12/2026). Termíny zůstávají pro běžné akce (úklid, odečty, brigády);
 * shromáždění má vlastní sekci v administraci (/admin/shromazdeni) a pro obyvatele (/shromazdeni).
 *
 * Shromáždění je řádek v events s events.kind = 'shromazdeni' (sloupec doplní assembly_ready(); dosavadní termíny se sběrem
 * účasti, návrhy k hlasování, prezencí nebo hlasováním se při doplnění sloupce označí samy). Stránka shromáždění vede výbor
 * po krocích Svolání → Před shromážděním → Na místě → Po shromáždění a odkazuje na stávající obrazovky
 * (/admin/terminy/{id}/ucast, /prezence-na-miste, /podklady, /zapis, /protokol-hlasovani – adresy zůstávají).
 *
 * Hlasování kartami po skupinách (praxe ze shromáždění): jednotky se stejným spoluvlastnickým podílem tvoří skupinu (A, B, C…,
 * barva karty). Skrutátor u návrhu zapíše jen POČTY zvednutých karet každé skupiny (pro / proti / zdržel se); web hlídá, že počet
 * nepřevýší hlasující kartou v sále, zbytek je „nehlasoval“ a výsledek váží podíly (všechny karty skupiny mají stejnou váhu).
 * Hybridně v sále: kdo je osobně a má telefon, hlasuje na webu (meeting_votes.method = 'phone'); jeho karta se do počtů nezapočítá.
 */

const ASSEMBLY_KIND = 'shromazdeni';
/**
 * Výchozí lhůta pozvánky ve dnech přede dnem konání. Zákon pro společenství počet dní neurčuje: lhůtu určují stanovy, jinak se
 * přiměřeně (§ 1221 odst. 1 OZ) použije § 249 odst. 1 – nejméně 30 dní (ověřeno na zakonyprolidi.cz 12/2026). Stanovy SVJ často
 * určují 15 dní; dům si lhůtu nastaví v průvodci svoláním (nastavení meeting_notice_days, assembly_notice_days()).
 */
const ASSEMBLY_NOTICE_DAYS = 15;
/** Barvy karet (dobře rozlišitelné i na barevném papíře). */
const CARD_COLORS = ['#d62828' => 'červená', '#1d63c8' => 'modrá', '#2a9d3f' => 'zelená', '#e9c400' => 'žlutá', '#f07f13' => 'oranžová', '#7b3fb5' => 'fialová',
    '#e4609b' => 'růžová', '#7a5230' => 'hnědá', '#17a2b8' => 'tyrkysová', '#7d8590' => 'šedá', '#111111' => 'černá', '#ffffff' => 'bílá'];
const ASSEMBLY_STEPS = ['svolani' => 'Svolání', 'pred' => 'Před shromážděním', 'na-miste' => 'Na místě', 'po' => 'Po shromáždění'];

// Export dat domu: údaje o svolání, skupiny karet, počty karet u návrhů a kdo v sále hlasuje mobilem.
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'assembly_ready', 'tables' => ['meeting_meta', 'meeting_points', 'meeting_card_groups', 'meeting_card_tally', 'meeting_inroom', 'meeting_unit_merge']];

/** Sloupec events.kind, tabulky modulu a jednorázové označení dosavadních shromáždění. */
function assembly_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $has = fn(string $t) => $mysql ? (bool) $pdo->query("SHOW TABLES LIKE '$t'")->fetch()
        : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = '$t'")->fetch();
    $cols = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM events')->fetchAll(PDO::FETCH_ASSOC), 'Field')
        : array_column($pdo->query('PRAGMA table_info(events)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if ($cols && !in_array('kind', $cols, true)) {
        $pdo->exec('ALTER TABLE events ADD COLUMN kind ' . ($mysql ? "VARCHAR(20) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''"));
        // Dosavadní shromáždění: sběr účasti vlastníků, návrhy k hlasování, prezence, hlasování přiřazené k termínu nebo název.
        $pdo->exec("UPDATE events SET kind = '" . ASSEMBLY_KIND . "' WHERE rsvp = 1 OR title LIKE '%hromážd%'"
            . ($has('meeting_motions') ? ' OR id IN (SELECT event_id FROM meeting_motions)' : '')
            . ($has('event_presence') ? ' OR id IN (SELECT event_id FROM event_presence)' : '')
            . ' OR id IN (SELECT event_id FROM polls WHERE event_id IS NOT NULL)');
    }
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $auto = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    if (!$has('meeting_meta')) {
        $pdo->exec("CREATE TABLE meeting_meta (event_id $int PRIMARY KEY, notice_date {$s(10)}, notice_how {$s(200)}, updated_at {$s(19)})$end");
    }
    $metaCols = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM meeting_meta')->fetchAll(PDO::FETCH_ASSOC), 'Field')
        : array_column($pdo->query('PRAGMA table_info(meeting_meta)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('substitute_of', $metaCols, true)) {
        // Náhradní shromáždění (§ 1210 OZ): id původního shromáždění, které nebylo usnášeníschopné (návrh 33, 12/2026).
        $pdo->exec("ALTER TABLE meeting_meta ADD COLUMN substitute_of $int");
    }
    if (!$has('meeting_points')) {
        // Body programu: název, hlasuje se o něm?, doprovodný text pro vlastníky a znění návrhu usnesení (12/2026, dřív volný text events.program).
        $pdo->exec("CREATE TABLE meeting_points (id $auto, event_id $int, sort $int, title {$s(300)}, vote $int, body " . ($mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''")
            . ", motion {$s(300)}, majority {$s(20)})$end");
        $pdo->exec('CREATE INDEX meeting_points_event ON meeting_points (event_id, sort)');
    }
    if (!$has('meeting_card_groups')) {
        $pdo->exec("CREATE TABLE meeting_card_groups (id $auto, share_key {$s(40)}, label {$s(20)}, color {$s(7)}, sort $int)$end");
    }
    if (!$has('meeting_card_tally')) {
        $pdo->exec("CREATE TABLE meeting_card_tally (motion_id $int, group_id $int, yes $int, no $int, abstain $int, saved_by $int, saved_at {$s(19)}, PRIMARY KEY (motion_id, group_id))$end");
    }
    if (!$has('meeting_inroom')) {
        $pdo->exec("CREATE TABLE meeting_inroom (event_id $int, unit_id $int, via {$s(10)}, PRIMARY KEY (event_id, unit_id))$end");
    }
    if (!$has('meeting_unit_merge')) {
        // Sloučení jednotek pro hlasování (12/2026): unit_id (např. garáž) hlasuje spolu s primary_id (byt téhož vlastníka).
        $pdo->exec("CREATE TABLE meeting_unit_merge (unit_id $int PRIMARY KEY, primary_id $int)$end");
    }
}

// ---------- Druh termínu ----------

/** Je termín shromáždění vlastníků? */
function assembly_is(array|int|null $ev): bool
{
    assembly_ready();
    if (is_int($ev)) {
        return (string) val('SELECT kind FROM events WHERE id = ?', [$ev]) === ASSEMBLY_KIND;
    }
    if (!$ev) {
        return false;
    }
    if (!array_key_exists('kind', $ev)) {
        return assembly_is((int) ($ev['id'] ?? 0));
    }
    return (string) $ev['kind'] === ASSEMBLY_KIND;
}
/** Adresa stránky termínu pro obyvatele: shromáždění /shromazdeni/{id}, ostatní /terminy/{id}. */
function assembly_event_path(int $eventId): string
{
    return (assembly_is($eventId) ? '/shromazdeni/' : '/terminy/') . $eventId;
}
/**
 * Shromáždění, na které zve aktualita: nadpis mluví o shromáždění, žádné už mezitím neproběhlo a nejbližší je nejvýš 120 dní
 * po zveřejnění. Pod textem pak je rovnou tlačítko na program a potvrzení účasti – dřív čtenář musel shromáždění hledat v menu (12/2026).
 */
function post_assembly(array $post): ?array
{
    $from = substr((string) ($post['published_at'] ?? ''), 0, 10);
    if (!valid_date($from) || !preg_match('/pozvánk.*shromážděn|svolá.*shromážděn|shromážděn.*svolá/iu', (string) ($post['title'] ?? ''))) {
        return null;
    }
    assembly_ready();
    $ev = one('SELECT * FROM events WHERE kind = ? AND event_date >= ? ORDER BY event_date, id LIMIT 1', [ASSEMBLY_KIND, $from]);
    return $ev && $ev['event_date'] >= date('Y-m-d') && $ev['event_date'] <= date('Y-m-d', strtotime($from . ' +120 days')) ? $ev : null;
}
/** Nastaví druh termínu (shromáždění / běžný termín). */
function assembly_set_kind(int $eventId, bool $assembly): void
{
    assembly_ready();
    q('UPDATE events SET kind = ? WHERE id = ?', [$assembly ? ASSEMBLY_KIND : '', $eventId]);
}
/** Shromáždění: ['upcoming' => nejbližší první, 'past' => nejnovější první]. */
function assembly_list(): array
{
    assembly_ready();
    $today = date('Y-m-d');
    return ['upcoming' => all('SELECT * FROM events WHERE kind = ? AND event_date >= ? ORDER BY event_date, event_time', [ASSEMBLY_KIND, $today]),
        'past' => all('SELECT * FROM events WHERE kind = ? AND event_date < ? ORDER BY event_date DESC, event_time DESC', [ASSEMBLY_KIND, $today])];
}
/** Kolik shromáždění je na webu (odkaz ze seznamu termínů). */
function assembly_count(): int
{
    assembly_ready();
    return (int) val('SELECT COUNT(*) FROM events WHERE kind = ?', [ASSEMBLY_KIND]);
}
/** Výsledky usnesení shromáždění: ['passed' => n, 'failed' => n, 'open' => n, 'motions' => [...]] – jen uzavřené návrhy mají výsledek. */
function assembly_results(int $eventId): array
{
    $out = ['passed' => 0, 'failed' => 0, 'open' => 0, 'motions' => []];
    foreach (all('SELECT * FROM meeting_motions WHERE event_id = ? ORDER BY sort, id', [$eventId]) as $m) {
        if ($m['status'] !== 'closed' || !$m['result']) {
            $out['open']++;
            continue;
        }
        $r = (array) json_decode((string) $m['result'], true);
        $out[!empty($r['passed']) ? 'passed' : 'failed']++;
        $out['motions'][] = ['title' => $m['title'], 'passed' => !empty($r['passed']), 'yes' => (float) ($r['yes'] ?? 0), 'no' => (float) ($r['no'] ?? 0),
            'abstain' => (float) ($r['abstain'] ?? 0), 'yesOfAll' => (float) ($r['yesOfAll'] ?? 0), 'basis' => (string) ($r['basis'] ?? 'present'), 'label' => (string) ($r['label'] ?? '')];
    }
    return $out;
}
/** Zveřejněné zápisy k termínu (dokumenty kategorie Zápisy připojené k termínu, s ohledem na viditelnost). */
function assembly_minutes_docs(int $eventId, bool $scoped = true): array
{
    return all("SELECT d.* FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? AND d.category = 'zapisy'"
        . ($scoped && function_exists('doc_scope_sql') ? ' AND ' . doc_scope_sql('d') : '') . ' ORDER BY d.id DESC', [$eventId]);
}

// ---------- Program po bodech ----------

const ASSEMBLY_POINT_MAX = 40;

/**
 * Body programu shromáždění (seřazené). Starší shromáždění mají program jako volný text (events.program): při prvním čtení se
 * převede na body – odrážky jsou body, řádky bez odrážky doprovodný text a o čem se hlasuje, navrhne program_points().
 */
function assembly_points(int $eventId): array
{
    assembly_ready();
    $rows = all('SELECT * FROM meeting_points WHERE event_id = ? ORDER BY sort, id', [$eventId]);
    if (!$rows) {
        $program = (string) val('SELECT program FROM events WHERE id = ?', [$eventId]);
        if (trim($program) !== '' && function_exists('program_points')) {
            foreach (assembly_points_from_text($program) as $i => $pt) {
                q('INSERT INTO meeting_points (event_id, sort, title, vote, body, motion, majority) VALUES (?,?,?,?,?,?,?)',
                    [$eventId, $i + 1, $pt['title'], $pt['vote'] ? 1 : 0, $pt['body'], $pt['motion'], 'half']);
            }
            $rows = all('SELECT * FROM meeting_points WHERE event_id = ? ORDER BY sort, id', [$eventId]);
        }
    }
    foreach ($rows as &$r) {
        $r['body'] = (string) ($r['body'] ?? '');
        $r['vote'] = (int) $r['vote'];
    }
    return $rows;
}
/**
 * Převod textového programu na body: [['title', 'vote', 'body', 'motion'], …]. Hlasování podle program_points();
 * řádek bez odrážky začínající „Schvaluje…“, „Volí…“, „Návrh…“ je znění návrhu, ostatní doprovodný text.
 */
function assembly_points_from_text(string $program): array
{
    $bullet = '/^\s*(?:[-–•*]|\d+[.)])\s+/u';
    $lines = preg_split('/\R/u', $program);
    $hasBullets = (bool) preg_grep($bullet, $lines);
    $out = [];
    foreach ($lines as $line) {
        $t = trim(str_replace('**', '', $line));
        if ($t === '') {
            continue;
        }
        if ($hasBullets && !preg_match($bullet, $line)) {
            if (!$out) {
                continue;
            }
            $k = count($out) - 1;
            if (preg_match('/^(schval|volí|volba|bere se na vědomí|bere na vědomí|návrh)/iu', $t) && $out[$k]['motion'] === '') {
                $out[$k]['motion'] = mb_substr(preg_replace('/^návrh usnesení:\s*/iu', '', $t), 0, 300);
            } else {
                $out[$k]['body'] = trim($out[$k]['body'] . "\n" . $t);
            }
            continue;
        }
        $title = trim(str_replace('**', '', preg_replace($bullet, '', $line)));
        if (mb_strlen($title) < 2) {
            continue;
        }
        $pp = program_points('- ' . $title);
        $out[] = ['title' => mb_substr($title, 0, 300), 'vote' => (bool) ($pp[0][1] ?? false), 'body' => '', 'motion' => ''];
    }
    return array_slice($out, 0, ASSEMBLY_POINT_MAX);
}
/** Program jako text (pro stránku, pozvánku, kalendář a hledání): odrážka s názvem, pod ní doprovodný text a návrh usnesení. */
function assembly_points_text(array $points): string
{
    $out = [];
    foreach ($points as $pt) {
        $out[] = '- ' . $pt['title'];
        foreach (preg_split('/\R/u', trim((string) $pt['body'])) as $l) {
            if (trim($l) !== '' && !preg_match('/^\s*(?:[-–•*]|\d+[.)])\s+/u', $l)) {
                $out[] = trim($l);
            }
        }
        if ($pt['vote'] && trim((string) $pt['motion']) !== '') {
            $out[] = 'Návrh usnesení: ' . trim((string) $pt['motion']);
        }
    }
    return mb_substr(implode("\n", $out), 0, 4000);
}
/**
 * Uloží body programu z formuláře: title[], vote[], body[], motion[], majority[] (indexy řádků); prázdný název = bod se vynechá.
 * Program jako text (events.program) se složí z bodů. Vrací [chyby, počet bodů].
 */
function assembly_points_save(int $eventId, array $in): array
{
    assembly_ready();
    $points = [];
    $errors = [];
    foreach ((array) ($in['title'] ?? []) as $i => $title) {
        $title = trim(mb_substr((string) $title, 0, 300));
        $body = trim(mb_substr((string) ($in['body'][$i] ?? ''), 0, 4000));
        $motion = trim(mb_substr((string) ($in['motion'][$i] ?? ''), 0, 300));
        if ($title === '') {
            if ($body !== '' || $motion !== '') {
                $errors[] = 'Bod ' . ((int) $i + 1) . ' nemá název – napište ho, nebo smažte i jeho text.';
            }
            continue;
        }
        $maj = (string) ($in['majority'][$i] ?? 'half');
        $order = trim((string) ($in['order'][$i] ?? ''));
        $points[] = ['title' => $title, 'vote' => !empty($in['vote'][$i]), 'body' => $body, 'motion' => $motion, 'majority' => isset(MAJORITY[$maj]) ? $maj : 'half',
            'order' => is_numeric($order) ? (float) $order : 1000 + count($points), 'n' => count($points)];
    }
    // Pořadí: podle čísla v poli „pořadí“ (body bez čísla na konec), při shodě podle pořadí ve formuláři.
    usort($points, fn($a, $b) => [$a['order'], $a['n']] <=> [$b['order'], $b['n']]);
    if (count($points) > ASSEMBLY_POINT_MAX) {
        $errors[] = 'Program může mít nejvýš ' . ASSEMBLY_POINT_MAX . ' bodů.';
    }
    if ($errors) {
        return [$errors, 0];
    }
    q('DELETE FROM meeting_points WHERE event_id = ?', [$eventId]);
    foreach ($points as $i => $pt) {
        q('INSERT INTO meeting_points (event_id, sort, title, vote, body, motion, majority) VALUES (?,?,?,?,?,?,?)',
            [$eventId, $i + 1, $pt['title'], $pt['vote'] ? 1 : 0, $pt['body'], $pt['motion'], $pt['majority']]);
    }
    q('UPDATE events SET program = ? WHERE id = ?', [assembly_points_text($points), $eventId]);
    return [[], count($points)];
}
/** Znění návrhu k hlasování z bodu: návrh usnesení, jinak název bodu. */
function assembly_point_motion(array $pt): string
{
    return mb_substr(trim((string) $pt['motion']) !== '' ? trim((string) $pt['motion']) : (string) $pt['title'], 0, 300);
}
/** Body, o kterých se hlasuje, jako návrhy: [['title' => znění, 'majority' => klíč]]. */
function assembly_vote_points(int $eventId): array
{
    $out = [];
    foreach (assembly_points($eventId) as $pt) {
        if ($pt['vote']) {
            $out[] = ['title' => assembly_point_motion($pt), 'majority' => isset(MAJORITY[$pt['majority']]) ? $pt['majority'] : 'half', 'point' => $pt];
        }
    }
    return $out;
}

/** Zveřejní zápis: dokument v kategorii Zápisy ze shromáždění připojený ke shromáždění. $up = store_upload() [soubor, původní název, velikost]. */
function assembly_publish_minutes(array $ev, array $up, string $visibility = 'residents'): int
{
    q('INSERT INTO documents (title, category, visibility, doc_date, filename, original_name, size) VALUES (?,?,?,?,?,?,?)',
        ['Zápis ze shromáždění ' . cz_date((string) $ev['event_date']), 'zapisy', $visibility === 'public' ? 'public' : 'residents', $ev['event_date'], $up[0], $up[1], $up[2]]);
    $docId = (int) db()->lastInsertId();
    q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [(int) $ev['id'], $docId]);
    return $docId;
}

// ---------- Svolání ----------

/** Lhůta pozvánky podle stanov ve dnech (nastavení domu, nejméně a výchozí 15 dní). */
function assembly_notice_days(): int
{
    return setting_int('meeting_notice_days', ASSEMBLY_NOTICE_DAYS, ASSEMBLY_NOTICE_DAYS, 90);
}
/** Údaje o svolání zapsané výborem (vyvěšení pozvánky v domě). */
function assembly_meta(int $eventId): array
{
    assembly_ready();
    return (one('SELECT * FROM meeting_meta WHERE event_id = ?', [$eventId]) ?: []) + ['event_id' => $eventId, 'notice_date' => '', 'notice_how' => '', 'updated_at' => '', 'substitute_of' => 0];
}
function assembly_meta_save(int $eventId, string $date, string $how): ?string
{
    assembly_ready();
    if ($date !== '' && !valid_date($date)) {
        return 'Datum vyvěšení nebo rozeslání pozvánky zadejte jako platné datum.';
    }
    q('INSERT INTO meeting_meta (event_id, notice_date, notice_how, updated_at) VALUES (?,?,?,?)
        ON CONFLICT(event_id) DO UPDATE SET notice_date = excluded.notice_date, notice_how = excluded.notice_how, updated_at = excluded.updated_at',
        [$eventId, $date, mb_substr(trim($how), 0, 200), date('Y-m-d H:i:s')]);
    return null;
}
/** E-maily s pozvánkou: zprávy, jejichž předmět začíná názvem termínu (tak je předvyplní „Pozvat e-mailem“). */
function assembly_invite_mailings(array $ev): array
{
    $rows = all('SELECT m.*, (SELECT COUNT(*) FROM mailing_recipients r WHERE r.mailing_id = m.id AND r.opened_at IS NOT NULL) AS opened
        FROM mailings m WHERE m.subject LIKE ? AND m.sent_at <= ? ORDER BY m.sent_at', [str_replace(['%', '_'], ['\\%', '\\_'], (string) $ev['title']) . '%', $ev['event_date'] . ' 23:59:59']);
    return $rows;
}
/**
 * Lhůta pozvánky: nejpozdější den rozeslání (datum konání minus 15 dní) a kdy byla pozvánka skutečně rozeslána nebo vyvěšena.
 * ['deadline' => 'RRRR-MM-DD', 'sent' => 'RRRR-MM-DD'|'', 'days' => počet dní předem|null, 'ok' => bool|null (null = zatím nerozesláno)]
 */
function assembly_notice(array $ev, ?array $mailings = null, ?array $meta = null): array
{
    $mailings ??= assembly_invite_mailings($ev);
    $meta ??= assembly_meta((int) $ev['id']);
    $dates = array_filter([...array_map(fn($m) => substr((string) $m['sent_at'], 0, 10), $mailings), (string) $meta['notice_date']]);
    if (!$dates && function_exists('dopisy_by_unit') && beta_visible('dopisy')) {
        // Dům, který zve jen dopisem: rozhoduje den, kdy odešel poslední dopis.
        $dates = array_filter([max(['', ...array_column(array_filter(dopisy_by_unit('pozvanka', (int) $ev['id']), fn($l) => $l['status'] === 'sent'), 'posted_on')])]);
    }
    $sent = $dates ? min($dates) : '';
    $need = assembly_notice_days();
    $deadline = date('Y-m-d', strtotime($ev['event_date'] . ' -' . $need . ' days'));
    $days = $sent !== '' ? (int) round((strtotime($ev['event_date']) - strtotime($sent)) / 86400) : null;
    return ['deadline' => $deadline, 'sent' => $sent, 'days' => $days, 'ok' => $days === null ? null : $days >= $need, 'need' => $need];
}
/**
 * Kolika jednotkám pozvánka e-mailem došla: ['total' => jednotek v domě, 'reached' => s e-mailem vlastníka, 'missing' => [jednotky bez e-mailu]].
 * Po odeslání se počítá podle skutečných příjemců pozvánky, předtím podle toho, komu by e-mail vlastníkům odešel teď.
 */
function assembly_invite_reach(array $ev, ?array $mailings = null): array
{
    $mailings ??= assembly_invite_mailings($ev);
    $ids = null;
    if ($mailings) {
        $ids = array_column(all('SELECT DISTINCT user_id FROM mailing_recipients WHERE sent_ok = 1 AND user_id IS NOT NULL AND mailing_id IN ('
            . implode(',', array_map(fn($m) => (int) $m['id'], $mailings)) . ')'), 'user_id');
    }
    $missing = rcpt_units_without_email('owners', '', $ids);
    $total = count(all_units());
    return ['total' => $total, 'reached' => $total - count($missing), 'missing' => $missing];
}
/**
 * Zpráva e-mailem otevřená ze shromáždění (/admin/zpravy/nova?termin=…): kam se po odeslání vrátit, tisk pro vlastníky bez e-mailu
 * a jednotky, kterým e-mail nedojde. Null = termín není shromáždění.
 */
function assembly_mail_context(int $eventId): ?array
{
    if ($eventId <= 0 || !assembly_is($eventId)) {
        return null;
    }
    return ['id' => $eventId, 'back' => '/admin/shromazdeni/' . $eventId . '#svolani', 'print' => '/admin/terminy/' . $eventId . '/podklady?cast[]=program',
        'missing' => rcpt_units_without_email('owners', '')];
}
/** Aktuální krok podle data: před konáním svolání/příprava, v den konání na místě, potom po shromáždění. */
// ---------- Když shromáždění není usnášeníschopné (návrh 33): náhradní shromáždění a rozhodnutí mimo zasedání ----------

/** Nejmenší účast náhradního shromáždění v % všech hlasů (§ 1210 občanského zákoníku, znění od 1. 1. 2026). */
const ASSEMBLY_SUBSTITUTE_PERCENT = 40;

/** Je termín náhradním shromážděním? Vrací id původního shromáždění, jinak 0. */
function assembly_substitute_of(int $eventId): int
{
    return $eventId > 0 ? (int) (assembly_meta($eventId)['substitute_of'] ?? 0) : 0;
}
/**
 * Usnášeníschopnost: běžné shromáždění potřebuje většinu všech hlasů (víc než práh, § 1206 odst. 2; stanovy smí práh zvýšit),
 * náhradní shromáždění alespoň 40 % všech hlasů (§ 1210). Vrací [práh v %, je usnášeníschopné].
 */
function assembly_quorum(int $eventId, float $percent): array
{
    if (assembly_substitute_of($eventId)) {
        return [ASSEMBLY_SUBSTITUTE_PERCENT, $percent >= ASSEMBLY_SUBSTITUTE_PERCENT];
    }
    $threshold = setting_int('quorum_percent', 50, 50, 99);
    return [$threshold, $percent > $threshold];
}
/** Proběhlo shromáždění (dnes nebo dřív), prezence se zapisovala a usnášeníschopné nebylo? Pak web nabídne další postup. */
function assembly_failed_quorum(array $ev, ?array $presence, ?string $today = null): bool
{
    return $presence !== null && !$presence['quorate'] && $ev['event_date'] <= ($today ?? date('Y-m-d'));
}
/** Náhradní shromáždění založené k tomuto shromáždění (nejnovější), nebo null. */
function assembly_substitute_for(int $eventId): ?array
{
    assembly_ready();
    return one('SELECT e.* FROM events e JOIN meeting_meta m ON m.event_id = e.id WHERE m.substitute_of = ? ORDER BY e.event_date DESC, e.id DESC', [$eventId]) ?: null;
}
/**
 * Založí náhradní shromáždění se stejným programem (body i návrhy usnesení). Stanovy ho musí připouštět (§ 1210) –
 * správce to potvrzuje zaškrtnutím; lhůtu a způsob svolání určují stanovy, web je nehlídá. Vrací id nového termínu nebo text chyby.
 */
function assembly_substitute_create(array $ev, string $date, string $time, bool $statutesAllow, ?string $today = null): int|string
{
    assembly_ready();
    $today ??= date('Y-m-d');
    if (!$statutesAllow) {
        return 'Náhradní shromáždění lze svolat, jen když ho připouštějí stanovy. Potvrďte to zaškrtnutím, nebo zvolte rozhodnutí mimo zasedání.';
    }
    if (!valid_date($date) || $date <= $today) {
        return 'Zadejte datum náhradního shromáždění v budoucnosti.';
    }
    if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
        return 'Čas zadejte ve tvaru 18:00.';
    }
    if (assembly_substitute_of((int) $ev['id'])) {
        return 'Toto shromáždění už je náhradní. Další postup: rozhodnutí mimo zasedání.';
    }
    $cols = array_values(array_filter(array_keys($ev), fn($c) => !in_array($c, ['id', 'minutes'], true) && !is_array($ev[$c])));
    $row = $ev;
    $row['title'] = mb_substr('Náhradní shromáždění: ' . $ev['title'], 0, 200);
    $row['event_date'] = $date;
    $row['event_time'] = $time !== '' ? $time : (string) $ev['event_time'];
    q('INSERT INTO events (' . implode(', ', array_map(fn($c) => "`$c`", $cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_map(fn($c) => $row[$c], $cols));
    $new = (int) db()->lastInsertId();
    assembly_set_kind($new, true);
    q('INSERT INTO meeting_meta (event_id, notice_date, notice_how, updated_at, substitute_of) VALUES (?,?,?,?,?)', [$new, '', '', date('Y-m-d H:i:s'), (int) $ev['id']]);
    foreach (assembly_points((int) $ev['id']) as $pt) {
        q('INSERT INTO meeting_points (event_id, sort, title, vote, body, motion, majority) VALUES (?,?,?,?,?,?,?)',
            [$new, (int) $pt['sort'], (string) $pt['title'], (int) $pt['vote'], (string) $pt['body'], (string) $pt['motion'], (string) $pt['majority']]);
    }
    return $new;
}
/** Předvyplnění hlasování mimo zasedání o týchž záležitostech (§ 1211 odst. 1): název, průvodní text, body a lhůta 15 dnů. */
function assembly_rollam_prefill(array $ev, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $items = array_column(assembly_vote_points((int) $ev['id']), 'title');
    return [
        'title' => mb_substr('Rozhodnutí mimo zasedání: ' . $ev['title'], 0, 200),
        'body' => 'Shromáždění svolané na ' . cz_date($ev['event_date']) . ' nebylo usnášeníschopné. Navrhujeme proto, aby vlastníci o týchž záležitostech rozhodli mimo zasedání (§ 1211 odst. 1 občanského zákoníku). Podklady jsou stejné jako k pozvánce na shromáždění.',
        'opens_at' => $today, 'closes_at' => date('Y-m-d', strtotime($today . ' +15 days')),
        'event_id' => (int) $ev['id'], 'published' => 0, 'items' => implode("\n", $items),
    ];
}

function assembly_current_step(array $ev, ?string $today = null): string
{
    $today ??= date('Y-m-d');
    return match (true) {
        $ev['event_date'] < $today => 'po',
        $ev['event_date'] === $today => 'na-miste',
        $ev['event_date'] <= date('Y-m-d', strtotime($today . ' +' . assembly_notice_days() . ' days')) => 'pred',
        default => 'svolani',
    };
}

/**
 * Podklady stránky shromáždění v administraci: stav každého kroku (svolání, příprava, na místě, po shromáždění).
 * Jen čte – odkazuje na stávající obrazovky (přihlášky, prezence, podklady k tisku, zápis).
 */
function assembly_overview(array $ev): array
{
    $id = (int) $ev['id'];
    $points = array_map(fn($pt) => [$pt['title'], (bool) $pt['vote']], assembly_points($id));
    $mailings = assembly_invite_mailings($ev);
    $meta = assembly_meta($id);
    $att = attendance($id);
    $presenceStarted = (bool) val('SELECT 1 FROM event_presence WHERE event_id = ?', [$id]);
    $p = $presenceStarted ? presence($id) : null;
    $motions = all('SELECT id, title, status, result FROM meeting_motions WHERE event_id = ? ORDER BY sort, id', [$id]);
    $groups = card_groups();
    return [
        'points' => count($points), 'votePoints' => count(array_filter($points, fn($x) => $x[1])), 'pointList' => assembly_points($id),
        'mailings' => $mailings, 'meta' => $meta, 'notice' => assembly_notice($ev, $mailings, $meta), 'reach' => assembly_invite_reach($ev, $mailings),
        'att' => $att, 'proxyFiles' => (int) val('SELECT COUNT(*) FROM event_proxy_files WHERE event_id = ?', [$id]),
        'docs' => all('SELECT d.id, d.title, d.category FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? ORDER BY d.title', [$id]),
        'groups' => $groups, 'sharesReady' => shares_ready(), 'sharesGap' => shares_gap(),
        'presence' => $p, 'motions' => count($motions), 'closed' => count(array_filter($motions, fn($m) => $m['status'] === 'closed')),
        'phone' => count(inroom_phone_units($id)), 'results' => assembly_results($id), 'minutes' => assembly_minutes_docs($id, false),
        'polls' => all('SELECT id, title FROM polls WHERE event_id = ? ORDER BY id', [$id]),
        'hybrid' => function_exists('hybrid_available') && hybrid_available() ? hybrid_event($id) : null,
        'step' => assembly_current_step($ev),
        'failed' => assembly_failed_quorum($ev, $p), 'substituteOf' => assembly_substitute_of($id), 'substitute' => assembly_substitute_for($id),
    ];
}

// ---------- Skupiny karet podle podílů ----------

/** Klíč skupiny: hodnota podílu (141/2500 a 282/5000 jsou stejná skupina); bez čitelného podílu '0'. */
function card_share_key(string $share): string
{
    $v = share_value($share);
    return $v > 0 ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : '0';
}
/** Písmeno skupiny podle pořadí: A … Z, pak A2, B2 … */
function card_letter(int $i): string
{
    return chr(65 + $i % 26) . ($i >= 26 ? (string) (intdiv($i, 26) + 1) : '');
}
/**
 * Návrh skupin z podílů jednotek: [share_key => ['label', 'color', 'sort']] – stejný podíl = stejná skupina, seřazeno od
 * nejmenšího podílu, písmena A, B, C…, barvy podle CARD_COLORS.
 */
function card_groups_propose(array $units): array
{
    $keys = [];
    foreach ($units as $u) {
        $keys[card_share_key((string) $u['share'])] = share_value((string) $u['share']);
    }
    asort($keys);
    $colors = array_keys(CARD_COLORS);
    $out = [];
    $i = 0;
    foreach (array_keys($keys) as $k) {
        $out[(string) $k] = ['label' => card_letter($i), 'color' => $colors[$i % count($colors)], 'sort' => $i];
        $i++;
    }
    return $out;
}
/** Doplní skupiny pro podíly, které ještě skupinu nemají (dosavadní názvy a barvy zůstanou). Vrací počet nových skupin. */
function card_groups_sync(): int
{
    assembly_ready();
    $have = array_column(all('SELECT * FROM meeting_card_groups ORDER BY sort, id'), null, 'share_key');
    if (!$have) {
        $n = 0;
        foreach (card_groups_propose(voting_units()) as $k => $g) {
            q('INSERT INTO meeting_card_groups (share_key, label, color, sort) VALUES (?,?,?,?)', [(string) $k, $g['label'], $g['color'], $g['sort']]);
            $n++;
        }
        return $n;
    }
    $sort = (int) max(array_column($have, 'sort')) + 1;
    $usedLabels = array_column($have, 'label');
    $usedColors = array_column($have, 'color');
    $n = 0;
    foreach (card_groups_propose(voting_units()) as $k => $g) {
        if (isset($have[(string) $k])) {
            continue;
        }
        $i = $sort;
        while (in_array(card_letter($i), $usedLabels, true)) {
            $i++;
        }
        $free = array_values(array_diff(array_keys(CARD_COLORS), $usedColors));
        $color = $free[0] ?? array_keys(CARD_COLORS)[$i % count(CARD_COLORS)];
        q('INSERT INTO meeting_card_groups (share_key, label, color, sort) VALUES (?,?,?,?)', [(string) $k, card_letter($i), $color, $sort++]);
        $usedLabels[] = card_letter($i);
        $usedColors[] = $color;
        $n++;
    }
    return $n;
}
/** Skupiny s jednotkami: [id => [..., 'units' => [...], 'share' => '141/2500', 'pct' => podíl v %]] (jen skupiny, které mají jednotky). */
function card_groups(): array
{
    card_groups_sync();
    $units = voting_units();   // sloučené jednotky mají jednu kartu se součtem podílů
    $out = [];
    foreach (all('SELECT * FROM meeting_card_groups ORDER BY sort, id') as $g) {
        $g['units'] = [];
        $out[(string) $g['share_key']] = $g;
    }
    foreach ($units as $u) {
        $k = card_share_key((string) $u['share']);
        if (isset($out[$k])) {
            $out[$k]['units'][] = $u;
        }
    }
    $total = array_sum(array_map(fn($u) => share_value((string) $u['share']), $units));
    $res = [];
    foreach ($out as $g) {
        if (!$g['units']) {
            continue;
        }
        $g['share'] = (string) $g['units'][0]['share'];
        $g['pct'] = $total > 0 ? share_value($g['share']) / $total * 100 : 0.0;
        $res[(int) $g['id']] = $g;
    }
    return $res;
}
/** Skupina každé jednotky: unit_id => ['id', 'label', 'color']. */
function card_unit_groups(): array
{
    $out = [];
    foreach (card_groups() as $g) {
        foreach ($g['units'] as $u) {
            $out[(int) $u['id']] = ['id' => (int) $g['id'], 'label' => (string) $g['label'], 'color' => (string) $g['color']];
        }
    }
    return $out;
}
/** Uloží názvy a barvy skupin z formuláře (label[id], color[id]). Vrací text chyby, nebo null. */
function card_groups_save(array $labels, array $colors): ?string
{
    $groups = card_groups();
    $clean = [];
    foreach ($groups as $id => $g) {
        $l = mb_substr(trim((string) ($labels[$id] ?? $g['label'])), 0, 20);
        if ($l === '') {
            return 'Každá skupina musí mít název (stačí písmeno).';
        }
        if (in_array(mb_strtoupper($l), array_map('mb_strtoupper', $clean), true)) {
            return 'Dvě skupiny nemohou mít stejný název („' . $l . '“) – na shromáždění by se karty spletly.';
        }
        $clean[$id] = $l;
    }
    foreach ($clean as $id => $l) {
        $c = (string) ($colors[$id] ?? $groups[$id]['color']);
        q('UPDATE meeting_card_groups SET label = ?, color = ? WHERE id = ?', [$l, isset(CARD_COLORS[$c]) ? $c : $groups[$id]['color'], $id]);
    }
    return null;
}
/** Znovu navrhne skupiny z podílů. Nejde, dokud se u otevřeného návrhu sčítá kartami (počty by ztratily skupinu). */
function card_groups_reset(): ?string
{
    assembly_ready();
    if (val("SELECT 1 FROM meeting_card_tally t JOIN meeting_motions m ON m.id = t.motion_id WHERE m.status <> 'closed' LIMIT 1")) {
        return 'U otevřeného návrhu se právě sčítají karty – skupiny teď nejde změnit. Návrh nejdřív uzavřete nebo přepněte na jmenovité hlasování.';
    }
    q('DELETE FROM meeting_card_groups');
    card_groups_sync();
    return null;
}

// ---------- V sále: kdo hlasuje mobilem ----------

/** Jednotky v sále, které hlasují na webu: osobně přítomní mobilem a zmocněnci s potvrzenou plnou mocí (i připojení online): unit_id => true. */
function inroom_phone_units(int $eventId): array
{
    assembly_ready();
    $out = [];
    foreach (all("SELECT i.unit_id FROM meeting_inroom i JOIN event_presence p ON p.event_id = i.event_id AND p.unit_id = i.unit_id AND p.mode = 'self'
        WHERE i.event_id = ? AND i.via = 'phone'", [$eventId]) as $r) {
        $out[(int) $r['unit_id']] = true;
    }
    return $out + grant_phone_units($eventId);
}
/** Zapíše, zda osobně přítomná jednotka hlasuje mobilem (jinak kartou). */
function inroom_set(int $eventId, int $unitId, bool $phone): void
{
    assembly_ready();
    if ($phone) {
        q("INSERT INTO meeting_inroom (event_id, unit_id, via) VALUES (?,?,'phone') ON CONFLICT(event_id, unit_id) DO UPDATE SET via = excluded.via", [$eventId, $unitId]);
    } else {
        q('DELETE FROM meeting_inroom WHERE event_id = ? AND unit_id = ?', [$eventId, $unitId]);
    }
}
/** Jednotky vlastníka, za které teď v sále hlasuje mobilem (ne ty, které právě zastupuje zmocněnec). */
function inroom_my_units(int $eventId, array $user): array
{
    if (($user['kind'] ?? '') !== 'owner') {
        return [];
    }
    $phone = array_diff_key(inroom_phone_units($eventId), grant_phone_units($eventId));
    return array_values(array_filter(unit_vote_ids(user_unit_ids((int) $user['id'])), fn($id) => isset($phone[$id])));
}
/** Hlas vlastníka, který v sále hlasuje mobilem (za všechny své jednotky hlasující mobilem). Vrací text chyby, nebo null. */
function inroom_vote(int $eventId, int $motionId, array $user, string $choice): ?string
{
    hybrid_ready();
    if (!isset(MOTION_CHOICES[$choice])) {
        return 'Vyberte pro, proti, nebo zdržel se.';
    }
    $live = array_column(hybrid_live_motions($eventId), null, 'id');
    if (!isset($live[$motionId])) {
        return 'O tomto návrhu se teď mobilem nehlasuje – hlasování ještě nezačalo, nebo už skončilo.';
    }
    $units = inroom_my_units($eventId, $user);
    if (!$units) {
        return 'Mobilem v sále hlasuje vlastník, kterého výbor v prezenci zapsal jako přítomného osobně s hlasováním mobilem.';
    }
    $now = date('Y-m-d H:i:s');
    foreach ($units as $unitId) {
        q("INSERT INTO meeting_votes (motion_id, unit_id, choice, method, voted_at) VALUES (?,?,?,'phone',?)
            ON CONFLICT(motion_id, unit_id) DO UPDATE SET choice = excluded.choice, method = excluded.method, voted_at = excluded.voted_at", [$motionId, $unitId, $choice, $now]);
        votelog(['event_id' => $eventId, 'motion_id' => $motionId, 'unit_id' => $unitId, 'user_id' => (int) $user['id'], 'action' => 'vote', 'choice' => $choice, 'method' => 'phone']);
    }
    audit('Hlas mobilem v sále', $live[$motionId]['title'] . ' · ' . mb_strtolower(MOTION_CHOICES[$choice]) . ' · jednotek ' . count($units), (int) $user['id']);
    return null;
}
/** Hlasy vlastníka odevzdané mobilem: motion_id => choice. */
function inroom_my_votes(int $eventId, array $user): array
{
    $ids = inroom_my_units($eventId, $user);
    if (!$ids) {
        return [];
    }
    hybrid_ready();
    $out = [];
    foreach (all("SELECT v.motion_id, v.choice FROM meeting_votes v JOIN meeting_motions m ON m.id = v.motion_id WHERE m.event_id = ? AND v.method = 'phone' AND v.unit_id IN ("
        . implode(',', array_map('intval', $ids)) . ') ORDER BY v.unit_id', [$eventId]) as $v) {
        $out[(int) $v['motion_id']] ??= $v['choice'];
    }
    return $out;
}
/** Otisk stavu pro stránku hlasování mobilem: změní se, když předsedající pustí nebo ukončí hlasování. */
function inroom_signature(int $eventId, array $user): string
{
    $live = array_map(fn($m) => $m['id'] . ':' . $m['closes_at'], hybrid_live_motions($eventId));
    return substr(hash('sha256', json_encode([$live, inroom_my_units($eventId, $user), inroom_my_votes($eventId, $user), grant_present_units($eventId, (int) $user['id']), grant_my_votes($eventId, (int) $user['id'])])), 0, 16);
}
/** Průběh hlasování mobilem u návrhu: kolik jednotek hlasujících mobilem už hlasovalo. */
function inroom_progress(int $eventId, int $motionId): array
{
    hybrid_ready();
    $phone = array_keys(array_diff_key(inroom_phone_units($eventId), grant_remote_units($eventId)));   // zmocněnci online patří k online hlasování
    $voted = $phone ? (int) val("SELECT COUNT(*) FROM meeting_votes WHERE motion_id = ? AND method IN ('phone', 'grant') AND unit_id IN (" . implode(',', array_map('intval', $phone)) . ')', [$motionId]) : 0;
    return ['phone' => count($phone), 'voted' => $voted];
}

// ---------- Počty karet u návrhu ----------

/** Počty karet u návrhu: group_id => ['yes', 'no', 'abstain']; null = návrh se nesčítá kartami (hlasuje se jmenovitě). */
function card_tally(int $motionId): ?array
{
    assembly_ready();
    $rows = all('SELECT * FROM meeting_card_tally WHERE motion_id = ?', [$motionId]);
    if (!$rows) {
        return null;
    }
    $out = [];
    foreach ($rows as $r) {
        if ((int) $r['group_id'] > 0) {
            $out[(int) $r['group_id']] = ['yes' => (int) $r['yes'], 'no' => (int) $r['no'], 'abstain' => (int) $r['abstain']];
        }
    }
    return $out;
}
/** Přepne návrh na sčítání karet (zatím bez počtů), nebo zpět na jmenovité hlasování (počty se smažou). */
function card_mode_set(int $motionId, bool $on, int $userId = 0): void
{
    assembly_ready();
    q('DELETE FROM meeting_card_tally WHERE motion_id = ?', [$motionId]);
    if ($on) {
        // Řádek se skupinou 0 jen označuje, že se u návrhu sčítají karty.
        q('INSERT INTO meeting_card_tally (motion_id, group_id, yes, no, abstain, saved_by, saved_at) VALUES (?,0,0,0,0,?,?)', [$motionId, $userId, date('Y-m-d H:i:s')]);
    }
}
/**
 * Kdo v sále hlasuje kartou: přítomní osobně (bez mobilu) a zmocněnci, po skupinách.
 * group_id => ['n' => počet karet, 'weight' => váha jedné karty, 'pct' => % hlasů jedné karty, 'label', 'color'].
 */
function card_voters(int $eventId, array $p): array
{
    $phone = inroom_phone_units($eventId);
    $groupOf = card_unit_groups();
    $groups = card_groups();
    $out = [];
    foreach ($groups as $gid => $g) {
        $out[$gid] = ['n' => 0, 'weight' => 0.0, 'pct' => 0.0, 'label' => (string) $g['label'], 'color' => (string) $g['color'], 'share' => (string) $g['share']];
    }
    foreach ($p['rows'] as $r) {
        if (!in_array($r['mode'] ?? '', ['self', 'proxy'], true) || isset($phone[(int) $r['id']])) {
            continue;
        }
        $gid = $groupOf[(int) $r['id']]['id'] ?? 0;
        if (!isset($out[$gid])) {
            continue;
        }
        $out[$gid]['n']++;
        $out[$gid]['weight'] = (float) $r['weight'];
        $out[$gid]['pct'] = (float) ($r['pct'] ?? 0);
    }
    return $out;
}
/**
 * Kontrola počtů karet: počty jsou celá čísla od 0 a v žádné skupině jich není víc, než kolik je v sále karet té skupiny.
 * $counts: group_id => ['yes' => n, 'no' => n, 'abstain' => n]. Vrací seznam chyb (prázdný = v pořádku).
 */
function card_tally_errors(array $counts, array $voters): array
{
    $errors = [];
    foreach ($counts as $gid => $c) {
        if (!isset($voters[$gid])) {
            continue;
        }
        $sum = 0;
        foreach (['yes', 'no', 'abstain'] as $k) {
            $v = $c[$k] ?? 0;
            if (!is_int($v) && !(is_string($v) && ($v === '' || ctype_digit($v)))) {
                $errors[] = 'Skupina ' . $voters[$gid]['label'] . ': počty karet zadejte jako celá čísla (0 a víc).';
                continue 2;
            }
            $sum += (int) $v;
        }
        if ($sum > $voters[$gid]['n']) {
            $errors[] = 'Skupina ' . $voters[$gid]['label'] . ': zvednutých karet (' . $sum . ') je víc, než kolik je v sále karet této skupiny (' . $voters[$gid]['n'] . '). Přepočítejte je, nebo opravte prezenci.';
        }
    }
    return $errors;
}
/** Uloží počty karet u otevřeného návrhu. Vrací seznam chyb (prázdný = uloženo). */
function card_tally_save(int $eventId, int $motionId, array $counts, int $userId = 0): array
{
    assembly_ready();
    $m = one('SELECT * FROM meeting_motions WHERE id = ? AND event_id = ?', [$motionId, $eventId]);
    if (!$m || $m['status'] === 'closed') {
        return ['Návrh je uzavřený – počty karet už nejde měnit. Návrh nejdřív znovu otevřete.'];
    }
    $voters = card_voters($eventId, presence($eventId));
    $clean = [];
    foreach ($counts as $gid => $c) {
        $c = (array) $c;
        $clean[(int) $gid] = array_map(fn($v) => is_string($v) ? trim($v) : $v, ['yes' => $c['yes'] ?? 0, 'no' => $c['no'] ?? 0, 'abstain' => $c['abstain'] ?? 0]);
    }
    if ($errors = card_tally_errors($clean, $voters)) {
        return $errors;
    }
    $negative = function_exists('meeting_negative') && meeting_negative();
    q('DELETE FROM meeting_card_tally WHERE motion_id = ?', [$motionId]);
    $now = date('Y-m-d H:i:s');
    q('INSERT INTO meeting_card_tally (motion_id, group_id, yes, no, abstain, saved_by, saved_at) VALUES (?,0,0,0,0,?,?)', [$motionId, $userId, $now]);
    $detail = [];
    foreach ($voters as $gid => $v) {
        $c = $clean[$gid] ?? ['yes' => 0, 'no' => 0, 'abstain' => 0];
        $yes = $negative ? 0 : (int) $c['yes'];
        q('INSERT INTO meeting_card_tally (motion_id, group_id, yes, no, abstain, saved_by, saved_at) VALUES (?,?,?,?,?,?,?)', [$motionId, $gid, $yes, (int) $c['no'], (int) $c['abstain'], $userId, $now]);
        if ($v['n'] || $yes || (int) $c['no'] || (int) $c['abstain']) {
            $detail[] = $v['label'] . ' ' . $yes . '/' . (int) $c['no'] . '/' . (int) $c['abstain'];
        }
    }
    votelog(['event_id' => $eventId, 'motion_id' => $motionId, 'user_id' => $userId, 'action' => 'cards', 'method' => 'cards', 'detail' => 'pro/proti/zdržel se: ' . implode(', ', $detail)]);
    return [];
}
/**
 * Přidá k výsledku návrhu hlasy kartami: $cards = card_voters(), $tally = card_tally(). Upraví součty vah ($sum), počty
 * ($count) a rozpad podle způsobu ($byMode['cards']); karty, které se nezvedly, se počítají podle výchozí volby ($rest).
 * Vrací ['groups' => [...], 'over' => [názvy skupin s víc kartami, než je hlasujících]].
 */
function card_apply(array $cards, array $tally, string $rest, array &$sum, array &$count, array &$byMode): array
{
    $byMode['cards'] = ['yes' => 0, 'no' => 0, 'abstain' => 0, 'none' => 0];
    $groups = [];
    $over = [];
    foreach ($cards as $gid => $g) {
        $t = $tally[$gid] ?? ['yes' => 0, 'no' => 0, 'abstain' => 0];
        if (!$g['n'] && !array_sum($t)) {
            continue;
        }
        $raised = $t['yes'] + $t['no'] + $t['abstain'];
        if ($raised > $g['n']) {
            $over[] = $g['label'];
        }
        $none = max(0, $g['n'] - $raised);
        foreach (['yes', 'no', 'abstain'] as $k) {
            $sum[$k] += $t[$k] * $g['weight'];
            $count[$k] += $t[$k];
            $byMode['cards'][$k] += $t[$k];
        }
        $sum[$rest] += $none * $g['weight'];
        $count[$rest] += $none;
        $byMode['cards']['none'] += $none;
        $groups[$gid] = ['label' => $g['label'], 'color' => $g['color'], 'share' => $g['share'], 'present' => $g['n'], 'pct' => round($g['pct'], 4)] + $t + ['none' => $none];
    }
    return ['groups' => $groups, 'over' => $over];
}

/**
 * Akce u návrhu z obrazovky prezence (POST /admin/shromazdeni/{id}/hlasovani): cards-on, cards-off, cards-save, phone-on, phone-off.
 * Vrací [typ hlášky 'ok'|'error'|'info', text].
 */
function assembly_voting_action(int $eventId, int $motionId, string $do, array $post, int $userId): array
{
    $m = one('SELECT * FROM meeting_motions WHERE id = ? AND event_id = ?', [$motionId, $eventId]);
    if (!$m) {
        return ['error', 'Návrh nebyl nalezen.'];
    }
    if ($m['status'] === 'closed' && $do !== 'phone-off') {
        return ['error', 'Návrh je uzavřený. Pro změnu ho nejdřív znovu otevřete.'];
    }
    switch ($do) {
        case 'cards-on':
            card_mode_set($motionId, true, $userId);
            votelog(['event_id' => $eventId, 'motion_id' => $motionId, 'user_id' => $userId, 'action' => 'cards', 'method' => 'cards', 'detail' => 'sčítání karet po skupinách']);
            return ['ok', 'U návrhu se sčítají karty po skupinách. Zapište počty zvednutých karet každé barvy.'];
        case 'cards-off':
            card_mode_set($motionId, false);
            votelog(['event_id' => $eventId, 'motion_id' => $motionId, 'user_id' => $userId, 'action' => 'cards', 'method' => 'cards', 'detail' => 'zpět na jmenovité hlasování']);
            return ['ok', 'U návrhu se zase hlasuje jmenovitě.'];
        case 'cards-save':
            $errors = card_tally_save($eventId, $motionId, (array) ($post['c'] ?? []), $userId);
            return $errors ? ['error', implode(' ', $errors)] : ['ok', 'Počty karet jsou uložené. Výsledek se přepočítal podle podílů.'];
        case 'phone-on':
            $secs = (int) ($post['seconds'] ?? 0);
            if (!inroom_phone_units($eventId)) {
                return ['error', 'V prezenci není nikdo, kdo hlasuje mobilem.'];
            }
            hybrid_live_set($eventId, $motionId, true, $userId, in_array($secs, [60, 120], true) ? $secs : 0);
            return ['ok', 'Návrh je puštěný na mobily. Vlastníci ho uvidí na stránce shromáždění do několika sekund.'];
        case 'phone-off':
            hybrid_live_end($eventId, $motionId, $userId);
            return ['ok', 'Hlasování na mobilech je ukončené.'];
    }
    return ['error', 'Neznámá akce.'];
}

// ---------- Výsledek: způsoby hlasování ----------

/**
 * Popis, jak hlasy přišly (počty jednotek / karet), když se hlasovalo víc způsoby nebo kartami či mobilem; jinak ''.
 * Používá hybrid_motion_split() pro zápis, protokol a obrazovku prezence.
 */
function assembly_method_split(array $res): string
{
    $by = $res['byMode'] ?? null;
    if (!$by || (!isset($by['cards']) && !isset($by['phone']) && !isset($by['grant']))) {
        return '';
    }
    $part = fn(array $c) => 'pro ' . (int) ($c['yes'] ?? 0) . ', proti ' . (int) ($c['no'] ?? 0) . ', zdrželo se ' . (int) ($c['abstain'] ?? 0);
    $out = [];
    if (array_sum(array_map('intval', $by['site'] ?? [])) > 0) {
        $out[] = 'v sále jmenovitě ' . $part($by['site']);
    }
    if (isset($by['cards'])) {
        $out[] = 'kartami po skupinách ' . $part($by['cards']) . ((int) ($by['cards']['none'] ?? 0) ? ', nehlasovalo ' . (int) $by['cards']['none'] : '');
    }
    if (isset($by['phone'])) {
        $out[] = 'mobilem v sále ' . $part($by['phone']);
    }
    if (isset($by['grant'])) {
        $out[] = 'zmocněnci ze svého účtu ' . $part($by['grant']);
    }
    if (array_sum(array_map('intval', $by['online'] ?? [])) > 0) {
        $out[] = 'online ' . $part($by['online']);
    }
    return $out ? 'Způsob hlasování: ' . implode('; ', $out) . ' (počet jednotek).' : '';
}
/** Věty do zápisu o sčítání karet: způsob a počty po skupinách. */
function assembly_cards_lines(array $res): array
{
    if (empty($res['cards'])) {
        return [];
    }
    $rest = !empty($res['negative']) ? 'pro' : 'zdržel se';
    $lines = ['Hlasovalo se zvednutím hlasovacích karet; jednotky se stejným spoluvlastnickým podílem mají kartu stejné skupiny (barvy). Skrutátor sečetl zvednuté karty po skupinách, každá karta má váhu podílu své jednotky; kdo kartu nezvedl, počítá se jako „' . $rest . '“.'];
    foreach ($res['cards'] as $g) {
        $lines[] = 'Skupina ' . $g['label'] . ' (podíl ' . $g['share'] . ', karet v sále ' . (int) $g['present'] . '): pro ' . (int) $g['yes'] . ', proti ' . (int) $g['no'] . ', zdržel se ' . (int) $g['abstain'] . ', nehlasoval ' . (int) $g['none'] . '.';
    }
    return $lines;
}

// ---------- Výstupy do obrazovek ----------

/** Panel u návrhu na obrazovce Prezence na místě: sčítání karet po skupinách a hlasování mobilem v sále. */
function assembly_motion_panel(array $ev, array $p, array $m, array $res): void
{
    $eventId = (int) $ev['id'];
    $tally = card_tally((int) $m['id']);
    $voters = card_voters($eventId, $p);
    $phone = inroom_phone_units($eventId);
    $live = in_array((int) $m['id'], hybrid_live_ids($eventId), true);
    $timer = hybrid_live_info($eventId)[(int) $m['id']] ?? null;
    $progress = $phone ? inroom_progress($eventId, (int) $m['id']) : null;
    $remote = function_exists('hybrid_remote') && hybrid_remote($eventId);
    require __DIR__ . '/../views/ext/shromazdeni/_motion_panel.php';
}
/** Rámeček na stránce shromáždění pro obyvatele: hlasování mobilem v sále, výsledky a zápisy. */
function assembly_resident_box(array $ev): void
{
    $u = user();
    if (!$u || !assembly_is($ev)) {
        return;
    }
    $eventId = (int) $ev['id'];
    grant_event_note($ev, $u);
    $phoneUnits = $ev['event_date'] === date('Y-m-d') ? array_merge(inroom_my_units($eventId, $u), array_values(array_diff(grant_present_units($eventId, (int) $u['id']), array_keys(grant_remote_units($eventId))))) : [];
    $results = assembly_results($eventId);
    $minutes = assembly_minutes_docs($eventId);
    require __DIR__ . '/../views/ext/shromazdeni/_resident_box.php';
}
/** Skupina karty jednotky pro podklady k tisku (unit_id => ['label', 'color']). */
function assembly_card_info(): array
{
    return card_unit_groups();
}
/** Třída barvy karty (barvy jsou ve stylu webu – zásady webu nedovolí barvu přímo v atributu style). */
function card_color_class(string $hex): string
{
    return 'card-c-' . (isset(CARD_COLORS[$hex]) ? substr($hex, 1) : '7d8590');
}
/** Štítek skupiny karty (barevný čtvereček s písmenem). */
function card_badge(string $label, string $color, string $class = ''): string
{
    return '<span class="card-badge ' . card_color_class($color) . ($class !== '' ? ' ' . e($class) : '') . '" title="Skupina ' . e($label) . ' – ' . e(CARD_COLORS[$color] ?? '') . ' karta">' . e($label) . '</span>';
}

// ---------- Sloučení jednotek pro hlasování (12/2026) ----------
/*
 * Kdo vlastní byt a k němu třeba garáž, má na shromáždění jeden řádek prezence, jeden hlas, jednu kartu a jeden hlasovací
 * lístek se součtem podílů. Nastavení platí pro dům (všechna shromáždění); jednotka hlasuje spolu s „hlavní“ jednotkou,
 * jen jedna úroveň (hlavní jednotka sama s ničím sloučená není). Uzavřené hlasování má výsledek uložený, změna ho neovlivní.
 */

/** Sloučené jednotky: unit_id => primary_id (jen platné dvojice – obě jednotky existují, hlavní není sama sloučená). */
function unit_merge_map(): array
{
    assembly_ready();
    $exists = array_flip(array_map('intval', array_column(all('SELECT id FROM units'), 'id')));
    $raw = [];
    foreach (all('SELECT unit_id, primary_id FROM meeting_unit_merge') as $r) {
        $raw[(int) $r['unit_id']] = (int) $r['primary_id'];
    }
    $out = [];
    foreach ($raw as $u => $pr) {
        if ($u !== $pr && isset($exists[$u], $exists[$pr]) && !isset($raw[$pr])) {
            $out[$u] = $pr;
        }
    }
    return $out;
}
/** Probíhá shromáždění (prezence zapsaná a návrh ještě otevřený)? Pak sloučení měnit nejde – změnily by se rozpracované výsledky. */
function unit_merge_locked(): bool
{
    assembly_ready();
    return (bool) val("SELECT 1 FROM meeting_motions m WHERE m.status <> 'closed' AND EXISTS (SELECT 1 FROM event_presence p WHERE p.event_id = m.event_id) LIMIT 1");
}
/** Sloučí jednotku s hlavní jednotkou. Vrací text chyby, nebo null. */
function unit_merge_add(int $unitId, int $primaryId): ?string
{
    assembly_ready();
    if (unit_merge_locked()) {
        return 'Právě probíhá shromáždění (prezence je zapsaná a hlasování neuzavřené). Sloučení změňte až po něm.';
    }
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    $primary = one('SELECT * FROM units WHERE id = ?', [$primaryId]);
    if (!$unit || !$primary) {
        return 'Vyberte obě jednotky.';
    }
    if ($unitId === $primaryId) {
        return 'Jednotku nejde sloučit samu se sebou.';
    }
    $map = unit_merge_map();
    if (isset($map[$primaryId])) {
        return 'Jednotka ' . unit_name($primary) . ' už sama hlasuje spolu s jinou – vyberte jako hlavní tu, se kterou je sloučená.';
    }
    if (in_array($unitId, $map, true)) {
        return 'S jednotkou ' . unit_name($unit) . ' už hlasují jiné jednotky – zvolte ji jako hlavní, ne jako připojenou.';
    }
    q('DELETE FROM meeting_unit_merge WHERE unit_id = ?', [$unitId]);
    q('INSERT INTO meeting_unit_merge (unit_id, primary_id) VALUES (?,?)', [$unitId, $primaryId]);
    return null;
}
/** Zruší sloučení jednotky. Vrací text chyby, nebo null. */
function unit_merge_remove(int $unitId): ?string
{
    assembly_ready();
    if (unit_merge_locked()) {
        return 'Právě probíhá shromáždění (prezence je zapsaná a hlasování neuzavřené). Sloučení změňte až po něm.';
    }
    q('DELETE FROM meeting_unit_merge WHERE unit_id = ?', [$unitId]);
    return null;
}
/** Vlastníci jednotky pro porovnání: z katastru (owner_note) bez rozdílu velikosti písmen a mezer. */
function unit_owner_key(array $u): string
{
    return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($u['owner_note'] ?? ''))));
}
/**
 * Návrhy sloučení: jednotky se stejnými vlastníky (podle zápisu z katastru), které ještě sloučené nejsou.
 * [['primary' => jednotka, 'units' => [připojené jednotky]], …]; hlavní je byt, jinak jednotka s největším podílem.
 */
function unit_merge_suggest(): array
{
    $map = unit_merge_map();
    $groups = [];
    foreach (all_units() as $u) {
        $k = unit_owner_key($u);
        if ($k !== '' && !isset($map[(int) $u['id']])) {
            $groups[$k][] = $u;
        }
    }
    $out = [];
    foreach ($groups as $units) {
        if (count($units) < 2) {
            continue;
        }
        usort($units, fn($a, $b) => [($a['kind'] ?? '') === 'byt' ? 0 : 1, -share_value((string) $a['share'])] <=> [($b['kind'] ?? '') === 'byt' ? 0 : 1, -share_value((string) $b['share'])]);
        $primary = array_shift($units);
        $units = array_values(array_filter($units, fn($u) => !in_array((int) $u['id'], $map, true)));   // hlavní jednotka jiné skupiny se nepřipojuje
        if ($units) {
            $out[] = ['primary' => $primary, 'units' => $units];
        }
    }
    return $out;
}
/** Součet podílů: „141/2500“ + „12/2500“ = „153/2500“; různé jmenovatele na společný (zkrácený); jinak v procentech. */
function share_sum(array $shares): string
{
    $shares = array_values(array_filter(array_map('trim', $shares), fn($x) => $x !== ''));
    if (count($shares) < 2) {
        return $shares[0] ?? '';
    }
    $gcd = function (int $a, int $b) use (&$gcd): int { return $b === 0 ? abs($a) : $gcd($b, $a % $b); };
    $fr = [];
    foreach ($shares as $sh) {
        if (!preg_match('~^(\d+)\s*/\s*(\d+)$~', str_replace(' ', '', $sh), $m) || (int) $m[2] === 0) {
            $fr = null;
            break;
        }
        $fr[] = [(int) $m[1], (int) $m[2]];
    }
    if ($fr === null) {
        $v = array_sum(array_map('share_value', $shares)) * 100;
        return rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.') . '%';
    }
    $dens = array_unique(array_column($fr, 1));
    if (count($dens) === 1) {
        return array_sum(array_column($fr, 0)) . '/' . $dens[0];
    }
    $den = 1;
    foreach ($dens as $d) {
        $den = intdiv($den * $d, $gcd($den, $d));
    }
    $num = 0;
    foreach ($fr as [$n, $d]) {
        $num += $n * intdiv($den, $d);
    }
    $g = $gcd($num, $den) ?: 1;
    return intdiv($num, $g) . '/' . intdiv($den, $g);
}
/**
 * Jednotky tak, jak hlasují: připojené jednotky vypadnou a hlavní má součet podílů ('share'), vlastní podíl ('share_own')
 * a seznam připojených ('merged'). Bez sloučení totéž co all_units().
 */
function voting_units(?array $units = null): array
{
    $units ??= all_units();
    $map = unit_merge_map();
    if (!$map) {
        return $units;
    }
    $byId = [];
    foreach ($units as $u) {
        $byId[(int) $u['id']] = $u;
    }
    $out = [];
    foreach ($units as $u) {
        $id = (int) $u['id'];
        if (isset($map[$id]) && isset($byId[$map[$id]])) {
            continue;
        }
        $merged = array_values(array_filter($units, fn($x) => ($map[(int) $x['id']] ?? 0) === $id));
        if ($merged) {
            $u['share_own'] = $u['share'];
            $u['share'] = share_sum(array_merge([(string) $u['share']], array_map(fn($x) => (string) $x['share'], $merged)));
            $u['merged'] = $merged;
        }
        $out[] = $u;
    }
    return $out;
}
/** Jednotky, za které se hlasuje: připojené jednotky nahradí hlavní (bez opakování, v původním pořadí). */
function unit_vote_ids(array $ids): array
{
    $map = $ids ? unit_merge_map() : [];
    $out = [];
    foreach ($ids as $id) {
        $id = $map[(int) $id] ?? (int) $id;
        if (!in_array($id, $out, true)) {
            $out[] = $id;
        }
    }
    return $out;
}
/** Název hlasujícího: „1/12“, se sloučenými „1/12 + garáž G/3“. */
function voter_name(array $r): string
{
    $name = unit_name($r);
    foreach ((array) ($r['merged'] ?? []) as $m) {
        $kind = ($m['kind'] ?? '') === 'garaz' ? 'garáž ' : (($m['kind'] ?? '') === 'nebyt' ? 'nebyt. prostor ' : '');
        $name .= ' + ' . $kind . unit_name($m);
    }
    return $name;
}

