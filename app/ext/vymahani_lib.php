<?php
declare(strict_types=1);

/*
 * Vymáhání dluhů krok za krokem (návrh #50, první krok). U jednotky s nedoplatkem vede výbor případ: upomínky
 * (z Platby na jednotku) → písemná výzva před podáním návrhu soudu (k tisku, odeslat doporučeně) → záznam o podání
 * návrhu, platebním rozkazu, exekuci, přihlášce do insolvence nebo dohodě o splátkách. Web hlídá blížící se promlčení
 * nejstarší neuhrazené platby v „Co je potřeba“. Jen podklady a evidence – žádné právní zastoupení ani právní rada.
 * Krok 2: balíček podkladů pro návrh na platební rozkaz (usnesení o zálohách, neuhrazené pohledávky, platby, upomínky,
 * kroky případu) k tisku pro advokáta nebo soud – vym_package().
 *
 * Zákony (ověřeno 18. 12. 2026 na zakonyprolidi.cz; OZ verze 18, o. s. ř. verze 137): promlčecí lhůta tři roky (§ 629 odst. 1
 * občanského zákoníku), u dílčích plnění běží u každého ode dne jeho dospělosti (§ 623); uplatní-li věřitel právo u soudu
 * a řádně pokračuje v řízení, lhůta neběží (§ 648). Výzva k plnění nejméně 7 dnů před podáním návrhu na adresu pro
 * doručování nebo poslední známou adresu, jinak soud zpravidla nepřizná náhradu nákladů (§ 142a odst. 1 o. s. ř.);
 * platební rozkaz lze vydat u nároku na zaplacení peněžité částky (§ 172).
 */
const VYM_KINDS = [
    'vyzva' => 'Odeslána výzva před podáním návrhu',
    'dohoda' => 'Dohoda o splátkách',
    'podani' => 'Podán návrh soudu (platební rozkaz, žaloba)',
    'rozhodnuti' => 'Soud rozhodl (platební rozkaz, rozsudek)',
    'exekuce' => 'Návrh na exekuci',
    'insolvence' => 'Pohledávka přihlášena do insolvence',
    'zaplaceno' => 'Dluh uhrazen',
    'poznamka' => 'Poznámka',
];
/** Události, po kterých promlčení nehrozí (právo je uplatněné u soudu nebo v insolvenci, nebo je zaplaceno). */
const VYM_STOPS_PRESCRIPTION = ['podani', 'rozhodnuti', 'exekuce', 'insolvence', 'zaplaceno'];
const VYM_PRESCRIPTION_YEARS = 3;     // § 629 odst. 1 občanského zákoníku
const VYM_WARN_DAYS = 180;            // promlčení hlídat půl roku předem (podání chce čas na podklady)
const VYM_NOTICE_MIN_DAYS = 7;        // § 142a odst. 1 o. s. ř.: výzva nejméně 7 dnů před podáním
const VYM_NOTICE_DEFAULT_DAYS = 15;   // přiměřená lhůta k úhradě ve výzvě (výbor ji může změnit)

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'vym_ready', 'tables' => ['debt_events']];

function vym_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'debt_events'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'debt_events'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS debt_events (id $id, unit_id $int, kind {$s(20)}, at {$s(10)}, note $text, created_at {$s(19)}, created_by {$s(191)})$end");
    $pdo->exec('CREATE INDEX debt_events_unit ON debt_events (unit_id, at)');
}

/** Nejstarší splatnost neuhrazené pohledávky jednotky z účetnictví (RRRR-MM-DD), '' když žádná není. */
function vym_oldest_due(int $unitId): string
{
    ledger_ready();
    $d = val("SELECT MIN(CASE WHEN due_date <> '' THEN due_date ELSE doc_date END) FROM ledger_docs WHERE unit_id = ? AND kind = 'receivable' AND paid + 0.005 < amount", [$unitId]);
    return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
}
/** Den, kdy se platba se splatností $due promlčí (obecná tříletá lhůta od splatnosti). */
function vym_prescription_date(string $due): string
{
    return $due === '' ? '' : date('Y-m-d', strtotime($due . ' +' . VYM_PRESCRIPTION_YEARS . ' years'));
}
function vym_events(int $unitId): array
{
    vym_ready();
    return all('SELECT * FROM debt_events WHERE unit_id = ? ORDER BY at DESC, id DESC', [$unitId]);
}
/** Zapíše krok případu. Vrací id, nebo text chyby. */
function vym_add_event(int $unitId, string $kind, string $at, string $note, string $byName = ''): int|string
{
    vym_ready();
    if (!one('SELECT id FROM units WHERE id = ?', [$unitId])) {
        return 'Jednotka neexistuje.';
    }
    if (!isset(VYM_KINDS[$kind])) {
        return 'Vyberte, co se stalo.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $at) || !strtotime($at)) {
        return 'Zadejte datum.';
    }
    $note = mb_substr(trim($note), 0, 2000);
    if ($kind === 'poznamka' && $note === '') {
        return 'Napište poznámku.';
    }
    q('INSERT INTO debt_events (unit_id, kind, at, note, created_at, created_by) VALUES (?,?,?,?,?,?)', [$unitId, $kind, $at, $note, date('Y-m-d H:i:s'), mb_substr($byName, 0, 191)]);
    return (int) db()->lastInsertId();
}
function vym_delete_event(int $unitId, int $id): void
{
    vym_ready();
    q('DELETE FROM debt_events WHERE id = ? AND unit_id = ?', [$id, $unitId]);
}

/**
 * Případ jednotky: ['unit', 'debt' (Kč po splatnosti), 'oldest_due', 'prescribes' (den promlčení nejstarší platby),
 * 'stopped' (právo uplatněno nebo zaplaceno po nejstarší splatnosti), 'reminded_at', 'events', 'next' (doporučený krok)].
 */
function vym_case(int $unitId, ?string $today = null): ?array
{
    $today ??= date('Y-m-d');
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    if (!$unit) {
        return null;
    }
    $debt = 0.0;
    foreach (function_exists('bank_debtors') ? bank_debtors() : [] as $r) {
        if ((int) $r['id'] === $unitId) {
            $debt = (float) $r['debt'];
        }
    }
    $acc = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$unitId]) ?: [];
    $oldest = vym_oldest_due($unitId);
    $events = vym_events($unitId);
    $stopped = false;
    $last = [];
    foreach ($events as $ev) {
        $last[$ev['kind']] ??= $ev['at'];
        if (in_array($ev['kind'], VYM_STOPS_PRESCRIPTION, true) && ($oldest === '' || $ev['at'] >= $oldest)) {
            $stopped = true;
        }
    }
    $reminded = substr((string) ($acc['reminded_at'] ?? ''), 0, 10);
    $next = match (true) {
        $stopped => '',
        $debt <= 0 && $oldest === '' => 'Dluh v evidenci není. Když ho máte jen v účetnictví, nahrajte stav z účetnictví v Platby na jednotku.',
        !isset($last['vyzva']) && $reminded === '' => 'Pošlete upomínku (Platby na jednotku). Když na ni dlužník nereaguje, pošlete písemnou výzvu.',
        !isset($last['vyzva']) => 'Upomínka odešla. Pokud dluh trvá, pošlete doporučeně písemnou výzvu před podáním návrhu soudu.',
        $last['vyzva'] > date('Y-m-d', strtotime($today . ' -' . VYM_NOTICE_MIN_DAYS . ' days')) => 'Výzva odešla ' . cz_date($last['vyzva']) . '. Návrh soudu lze podat nejdřív za ' . VYM_NOTICE_MIN_DAYS . ' dnů od jejího odeslání.',
        default => 'Výzva odešla a lhůta uplynula. Další krok je návrh na vydání platebního rozkazu u soudu – obvykle přes advokáta.',
    };
    return ['unit' => $unit, 'debt' => $debt, 'oldest_due' => $oldest, 'prescribes' => vym_prescription_date($oldest), 'stopped' => $stopped,
        'reminded_at' => $reminded, 'events' => $events, 'next' => $next, 'vs' => (string) ($acc['vs'] ?? '')];
}

/** Vlastníci jednotky pro adresu výzvy (jména z evidence webu). */
function vym_owners(int $unitId): array
{
    return all("SELECT u.name FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'owner' ORDER BY u.name", [$unitId]);
}
/** Text výzvy (výbor ho může před tiskem upravit). */
function vym_notice_text(array $case, int $days): string
{
    $days = max(VYM_NOTICE_MIN_DAYS, min(60, $days));
    $u = unit_name($case['unit']);
    return 'Výzva k úhradě dluhu před podáním návrhu na zahájení soudního řízení' . "\n\n"
        . 'Společenství eviduje u jednotky ' . $u . ' dluh na příspěvcích a zálohách ve výši ' . account_money($case['debt']) . ($case['oldest_due'] !== '' ? ', nejstarší neuhrazená platba byla splatná ' . cz_date($case['oldest_due']) : '') . '. '
        . ($case['reminded_at'] !== '' ? 'Na dluh jsme Vás již upozornili, naposledy ' . cz_date($case['reminded_at']) . '.' : '') . "\n\n"
        . 'Vyzýváme Vás k úhradě celé dlužné částky do ' . $days . ' dnů od doručení této výzvy na účet společenství ' . setting('account') . ($case['vs'] !== '' ? ', variabilní symbol ' . $case['vs'] : '') . '. '
        . 'Pokud dluh v této lhůtě neuhradíte ani se s výborem nedohodnete na splátkách, podá společenství bez dalšího upozornění návrh na zahájení soudního řízení. '
        . 'Náklady řízení a úroky z prodlení pak mohou dluh podstatně zvýšit.' . "\n\n"
        . 'Pokud jste dluh mezitím uhradili, považujte prosím tuto výzvu za bezpředmětnou.';
}

/** Zdroj „Co je potřeba“: jednotky, kterým se do půl roku promlčí nejstarší neuhrazená platba (a právo není uplatněné). */
function ap_src_vymahani(string $today): array
{
    if (!ap_has('platby') || !feature_on('platby')) {
        return [];
    }
    ledger_ready();
    $out = [];
    foreach (all("SELECT DISTINCT unit_id FROM ledger_docs WHERE kind = 'receivable' AND unit_id > 0 AND paid + 0.005 < amount") as $r) {
        $id = (int) $r['unit_id'];
        $due = vym_oldest_due($id);
        $pres = vym_prescription_date($due);
        if ($pres === '' || $pres > ap_add_days($today, VYM_WARN_DAYS)) {
            continue;
        }
        $c = vym_case($id, $today);
        if (!$c || $c['stopped']) {
            continue;
        }
        $late = $pres < $today;
        $out[] = ap_item('vym:' . $id . ':' . $due, 'Vymáhání dluhů', 'Promlčení dluhu: ' . unit_name($c['unit']),
            $late ? 'Nejstarší neuhrazená platba (splatná ' . cz_date($due) . ') je možná už promlčená. Poraďte se s advokátem, co z dluhu lze ještě vymáhat.'
                : 'Nejstarší neuhrazená platba (splatná ' . cz_date($due) . ') se promlčí ' . cz_date($pres) . '. Aby šla vymáhat, je třeba do té doby podat návrh soudu.',
            $pres, '/admin/platby/vymahani/' . $id, $due, $today, [], $late ? 'late' : 'soon');
    }
    return $out;
}

/** Přijatá usnesení shromáždění, která se týkají výše příspěvků a záloh (podle textu návrhu). */
const VYM_RESOLUTION_RE = '/záloh|příspěv|fond[a-z]* oprav|předpis|správ[a-zě]* dom/iu';

/**
 * Podklady pro návrh na vydání platebního rozkazu: ['resolutions' => [title, date, event], 'receivables' => neuhrazené
 * pohledávky od nejstarší (s 'open'), 'principal' => jistina po splatnosti, 'payments' => platby od nejstarší neuhrazené
 * splatnosti, 'reminders' => odeslané upomínky (záznam e-mailů), 'events' => kroky případu od nejstaršího].
 */
function vym_package(int $unitId, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    ledger_ready();
    vym_ready();
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    $res = [];
    foreach (all("SELECT m.title, m.result, m.closed_at, e.title AS event, e.event_date FROM meeting_motions m LEFT JOIN events e ON e.id = m.event_id WHERE m.status = 'closed' ORDER BY m.closed_at") as $m) {
        if (!empty(json_decode((string) $m['result'], true)['passed']) && preg_match(VYM_RESOLUTION_RE, (string) $m['title'])) {
            $res[] = ['title' => (string) $m['title'], 'date' => (string) ($m['event_date'] ?: substr((string) $m['closed_at'], 0, 10)), 'event' => (string) ($m['event'] ?? '')];
        }
    }
    $rec = [];
    $principal = 0.0;
    foreach (all("SELECT * FROM ledger_docs WHERE unit_id = ? AND kind = 'receivable' AND paid + 0.005 < amount ORDER BY CASE WHEN due_date <> '' THEN due_date ELSE doc_date END, id", [$unitId]) as $r) {
        $r['open'] = round((float) $r['amount'] - (float) $r['paid'], 2);
        $due = $r['due_date'] !== '' ? $r['due_date'] : $r['doc_date'];
        if ($due < $today) {
            $principal += $r['open'];
        }
        $rec[] = $r;
    }
    $oldest = vym_oldest_due($unitId);
    $reminders = [];
    if ($unit && function_exists('sentlog_ready')) {
        sentlog_ready();
        $like = 'Nedoplatek – ' . str_replace(['%', '_'], ['\\%', '\\_'], unit_name($unit)) . ' – %';
        $reminders = all("SELECT at, to_addr, ok FROM mail_log WHERE subject LIKE ? ESCAPE '\\' ORDER BY at", [$like]);
    }
    return ['resolutions' => $res, 'receivables' => $rec, 'principal' => round($principal, 2),
        'payments' => all("SELECT * FROM ledger_docs WHERE unit_id = ? AND kind = 'payment' AND doc_date >= ? ORDER BY doc_date, id", [$unitId, $oldest !== '' ? $oldest : '0000-00-00']),
        'reminders' => $reminders, 'events' => array_reverse(vym_events($unitId))];
}
