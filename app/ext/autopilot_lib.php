<?php
declare(strict_types=1);

/*
 * Blok I – Autopilot výboru (funkce 'autopilot', edice Standard; přehled „Co je potřeba“ i v edici Zdarma, bez akcí).
 *
 * Zásada: web ani AI nic samy neodesílají, neplatí ani nerozhodují. Vše je návrh, který výbor schválí klepnutím.
 * - ap_items(): položky z dat webu seřazené podle naléhavosti (po termínu → tento týden → brzy). Sestavení je BEZ AI.
 *   Každý zdroj se použije, jen když ho dům má (plan_has / feature_on); chyba jednoho zdroje nepoloží ostatní.
 * - „Odložit o týden“ a „Vyřízeno“ (tabulka ap_state): odložená položka se vrátí po týdnu, vyřízená při změně stavu
 *   (podpis položky „sig“ – např. termín revize nebo stav závady).
 * - Týdenní e-mail správcům (ap_daily, jednou za kalendářní týden, vypnutelný; jen když je co hlásit).
 * - Roční kalendář výboru: opakované povinnosti roku jako úkoly (výbor zaškrtne, co chce založit).
 * - Měsíční shrnutí pro vlastníky: návrh aktuality z dat (bez AI), jedno „Uhlazení pomocí AI“ za měsíc, zveřejní výbor.
 */

const AP_LEVELS = ['late' => 'Po termínu', 'week' => 'Tento týden', 'soon' => 'Brzy'];
const AP_TICKET_DAYS = 7;          // nevyřízená závada starší než tolik dní (nastavení ap_ticket_days)
const AP_SOON_DAYS = 30;           // „brzy“: revize, nálezy a lhůty v příštích 30 dnech
const AP_CONTRACT_DAYS = 60;       // smlouvy: výpovědní lhůta a konec v příštích 60 dnech
const AP_SNOOZE_DAYS = 7;
/** Hlášení, které vypadá jako havárie (jen dosud nepřevzaté – stav Nová). */
const AP_EMERGENCY_RE = '/havári|vytop|vyteče|vytéká|teče\b|teče voda|prasklé? potrubí|únik|plyn|zatéká|nejde proud|zkrat|kouř|hoří|požár/iu';
/** Roční kalendář výboru: klíč => [co, měsíc-den termínu, poznámka]. */
const AP_CALENDAR = [
    'zaverka' => ['Sestavit účetní závěrku za předchozí rok (s účetní) a podat daňové přiznání, je-li potřeba', '03-31', 'Lhůtu přiznání ověřte s účetní (s daňovým poradcem je delší).'],
    'vyuctovani' => ['Doručit vlastníkům vyúčtování služeb za předchozí rok', '04-30', 'Zákonná lhůta: do 4 měsíců od konce zúčtovacího období (zákon č. 67/2013 Sb.).'],
    'kontrola' => ['Kontrolní komise: kontrola hospodaření za předchozí rok', '05-15', ''],
    'shromazdeni' => ['Shromáždění vlastníků: schválení účetní závěrky a zprávy o hospodaření', '06-15', 'Shromáždění se má sejít aspoň jednou ročně; termín pro závěrku ověřte podle stanov.'],
    'sbirka' => ['Uložit schválenou účetní závěrku do sbírky listin', '06-30', ''],
    'pojisteni' => ['Zkontrolovat pojištění domu (rozsah, pojistné částky, výročí smlouvy)', '09-30', ''],
    'rozpocet' => ['Připravit rozpočet, plán oprav a výši záloh na příští rok', '11-30', ''],
    'revize' => ['Projít termíny revizí a kontrol na příští rok', '11-30', ''],
    'odecty' => ['Zajistit odečty měřidel k 31. 12.', '12-31', ''],
];

$GLOBALS['EXT_ADMIN_NAV']['/admin/autopilot'] = ['Co je potřeba', 'Provoz domu'];
$GLOBALS['EXT_ADMIN_NAV']['/admin/autopilot/rok'] = ['Rok výboru', 'Provoz domu'];   // záložka stránky Co je potřeba (ADMIN_HUBS), ne samostatná položka menu
$GLOBALS['EXT_DASHBOARD'][] = 'ap_dashboard_html';
$GLOBALS['EXT_DAILY'][] = 'ap_daily';

function ap_ready(?PDO $pdo = null): void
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
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS ap_state (item_key {$s(120)}, action {$s(10)}, until_date {$s(10)}, sig {$s(191)}, at {$s(19)}, by_name {$s(191)}, PRIMARY KEY (item_key))$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ap_summaries (month {$s(7)}, title {$s(250)}, body $text, ai_used $int, post_id $int, updated_at {$s(19)}, PRIMARY KEY (month))$end");
}

/** Akce autopilota (upomínky, e-maily, kalendář, shrnutí, odkládání) – edice Standard nebo zkouška. */
function ap_on(): bool
{
    return !function_exists('plan_has') || plan_has('autopilot');
}
/** Má dům tento zdroj (funkci edice)? */
function ap_has(string $feature): bool
{
    return !function_exists('plan_has') || plan_has($feature);
}
function ap_ticket_days(): int
{
    return setting_int('ap_ticket_days', AP_TICKET_DAYS, 1, 90);
}
function ap_setting_save(string $key, string $value): void
{
    q('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$key, $value]);
    setting('__reset');
}
function ap_add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime($date . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
}
/** Naléhavost podle termínu: po termínu, do 7 dní, jinak brzy. Bez termínu $fallback. */
function ap_level(string $due, string $today, string $fallback = 'soon'): string
{
    if ($due === '') {
        return $fallback;
    }
    return $due < $today ? 'late' : ($due <= ap_add_days($today, 7) ? 'week' : 'soon');
}
/** Položka přehledu. */
function ap_item(string $key, string $source, string $title, string $why, string $due, string $href, string $sig, string $today, array $actions = [], string $fallback = 'soon'): array
{
    return ['key' => $key, 'source' => $source, 'title' => $title, 'why' => $why, 'due' => $due, 'href' => $href, 'sig' => $sig,
        'level' => ap_level($due, $today, $fallback), 'actions' => $actions];
}

/** Všechny položky z dostupných zdrojů (bez ohledu na odložení). Sestaveno jen z dat webu, bez AI. */
function ap_collect(?string $today = null): array
{
    $today ??= date('Y-m-d');
    $items = [];
    $sources = ['ap_src_revize', 'ap_src_findings', 'ap_src_tickets', 'ap_src_invoices', 'ap_src_preplatky', 'ap_src_contracts', 'ap_src_cleaning', 'ap_src_requests', 'ap_src_water', 'ap_src_debts',
        'ap_src_settlement', 'ap_src_meeting', 'ap_src_tasks', 'ap_src_committee', 'ap_src_jmhz', 'ap_src_profil', 'ap_src_pasport', 'ap_src_cejch', 'ap_src_stav', 'ap_src_posta', 'ap_src_vymahani', 'ap_src_vystraha', ...CEKA_SOURCES];
    foreach ($sources as $src) {
        try {
            $items = [...$items, ...$src($today)];
        } catch (Throwable $e) {
            error_log('SVJ web, autopilot (' . $src . '): ' . $e->getMessage());
        }
    }
    return $items;
}
/** Položky k zobrazení: bez odložených a vyřízených, seřazené podle naléhavosti a termínu. */
function ap_items(?string $today = null): array
{
    $today ??= date('Y-m-d');
    ap_ready();
    $state = [];
    foreach (all('SELECT * FROM ap_state') as $r) {
        $state[$r['item_key']] = $r;
    }
    $out = array_values(array_filter(ap_collect($today), function ($it) use ($state, $today) {
        $s = $state[$it['key']] ?? null;
        if (!$s) {
            return true;
        }
        return match ($s['action']) {
            'snooze' => $s['until_date'] <= $today,
            'done' => $s['sig'] !== $it['sig'],   // vyřízeno – vrátí se, když se stav změní
            default => true,
        };
    }));
    $rank = array_flip(array_keys(AP_LEVELS));
    usort($out, fn($a, $b) => [$rank[$a['level']], $a['due'] === '' ? '9999' : $a['due'], $a['title']] <=> [$rank[$b['level']], $b['due'] === '' ? '9999' : $b['due'], $b['title']]);
    return $out;
}
/** Najde položku podle klíče (i odloženou). */
function ap_find(string $key, ?string $today = null): ?array
{
    foreach (ap_collect($today) as $it) {
        if ($it['key'] === $key) {
            return $it;
        }
    }
    return null;
}
/** Odložit o týden ('snooze') nebo označit jako vyřízené ('done'). */
function ap_set_state(string $key, string $action, string $sig, string $byName = '', ?string $today = null): bool
{
    if (!in_array($action, ['snooze', 'done'], true) || !preg_match('/^[a-z0-9:_-]{1,120}$/', $key)) {
        return false;
    }
    ap_ready();
    $today ??= date('Y-m-d');
    q('DELETE FROM ap_state WHERE item_key = ?', [$key]);
    q('INSERT INTO ap_state (item_key, action, until_date, sig, at, by_name) VALUES (?,?,?,?,?,?)',
        [$key, $action, $action === 'snooze' ? ap_add_days($today, AP_SNOOZE_DAYS) : '', mb_substr($sig, 0, 191), date('Y-m-d H:i:s'), mb_substr($byName, 0, 191)]);
    return true;
}
/** Počty podle naléhavosti: ['late' => n, 'week' => n, 'soon' => n, 'all' => n]. */
function ap_counts(array $items): array
{
    $c = ['late' => 0, 'week' => 0, 'soon' => 0];
    foreach ($items as $it) {
        $c[$it['level']]++;
    }
    return $c + ['all' => count($items)];
}

// ---------- Zdroje ----------

/** Dodavatel podle id, jinak podle jména (revize mají dodavatele jako text). */
function ap_supplier(int $id = 0, string $name = ''): ?array
{
    if ($id) {
        return one('SELECT * FROM suppliers WHERE id = ?', [$id]);
    }
    return trim($name) !== '' ? one('SELECT * FROM suppliers WHERE LOWER(name) = LOWER(?)', [trim($name)]) : null;
}
function ap_src_revize(string $today): array
{
    if (!ap_has('revize')) {
        return [];
    }
    $out = [];
    foreach (all("SELECT * FROM maintenance WHERE next_date IS NOT NULL AND next_date <> '' AND next_date <= ? ORDER BY next_date", [ap_add_days($today, AP_SOON_DAYS)]) as $m) {
        $late = $m['next_date'] < $today;
        $out[] = ap_item('rev:' . $m['id'], 'Revize', 'Revize: ' . $m['title'], $late ? 'Termín revize uplynul – objednejte ji co nejdřív.' : 'Blíží se termín revize' . ($m['contractor'] !== '' ? ' (' . $m['contractor'] . ')' : '') . '.',
            (string) $m['next_date'], '/admin/revize', (string) $m['next_date'], $today, [['supplier', 'Připravit e-mail dodavateli']]);
    }
    return $out;
}
function ap_src_findings(string $today): array
{
    if (!ap_has('revize') || !function_exists('revf_findings')) {
        return [];
    }
    $out = [];
    foreach (revf_findings('open') as $f) {
        if ($f['due_date'] !== '' && $f['due_date'] > ap_add_days($today, AP_SOON_DAYS)) {
            continue;
        }
        $out[] = ap_item('nal:' . $f['id'], 'Nález z revize', 'Nález: ' . mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $f['description']), 0, 90, '…'),
            ($f['revize'] ? 'Revize „' . $f['revize'] . '“. ' : '') . (REVF_SEVERITY[$f['severity']] ?? '') . ($f['supplier'] ? '; řeší ' . $f['supplier'] : '; zatím bez dodavatele') . '.',
            (string) $f['due_date'], '/admin/revize/nalezy', $f['status'] . '|' . $f['due_date'], $today, [['supplier', 'Připravit e-mail dodavateli']], $f['severity'] === 'nebezpecna' ? 'week' : 'soon');
    }
    return $out;
}
function ap_src_tickets(string $today): array
{
    if (!feature_on('zavady')) {
        return [];
    }
    ticket_ready();
    $out = [];
    $limit = ap_add_days($today, -ap_ticket_days()) . ' 23:59:59';
    foreach (all("SELECT * FROM tickets WHERE status <> 'done' ORDER BY created_at") as $t) {
        $sig = $t['status'] . '|' . ($t['due_date'] ?? '');
        $actions = [['reply', 'Odpovědět'], ['supplier', 'Připravit e-mail dodavateli']];
        if ($t['status'] === 'new' && preg_match(AP_EMERGENCY_RE, $t['subject'] . ' ' . $t['body'])) {
            $out[] = ap_item('hav:' . $t['id'], 'Havárie', 'Možná havárie: ' . $t['subject'], 'Hlášení z ' . cz_date((string) $t['created_at']) . ' zatím nikdo nepřevzal. Při havárii volejte havarijní servis.',
                '', '/admin/zavady#z' . $t['id'], $sig, $today, $actions, 'late');
            continue;
        }
        $due = (string) ($t['due_date'] ?? '');
        if ($due === '' && (string) $t['created_at'] > $limit) {
            continue;   // čerstvé hlášení bez termínu – ještě není co hlídat
        }
        if ($due !== '' && $due > ap_add_days($today, 7) && (string) $t['created_at'] > $limit) {
            continue;
        }
        $days = (int) floor((strtotime($today) - strtotime(substr((string) $t['created_at'], 0, 10))) / 86400);
        $out[] = ap_item('tic:' . $t['id'], 'Závada', 'Závada: ' . $t['subject'],
            ($t['status'] === 'new' ? 'Nikdo ji zatím nepřevzal' : 'Řeší se') . ', nahlášena před ' . $days . ' ' . ($days === 1 ? 'dnem' : 'dny') . ($due !== '' ? '; termín vyřešení ' . cz_date($due) : '') . '.',
            $due, '/admin/zavady#z' . $t['id'], $sig, $today, $actions, 'week');
    }
    return $out;
}
function ap_src_invoices(string $today): array
{
    if (!ap_has('vydaje') || !function_exists('vyd_ready')) {
        return [];
    }
    vyd_ready();
    $out = [];
    $sup = modf_suppliers();
    foreach (all("SELECT * FROM vyd_invoices WHERE status <> 'paid' AND ((due_on <> '' AND due_on <= ?) OR approval = 'pending') ORDER BY due_on", [ap_add_days($today, 7)]) as $v) {
        $who = vyd_supplier_label($v, $sup);
        $what = 'Faktura ' . ($v['number'] !== '' ? $v['number'] . ' ' : '') . '– ' . ($who !== '' ? $who : 'bez dodavatele') . ', ' . modf_money((float) $v['amount']);
        if ($v['approval'] === 'pending') {
            $out[] = ap_item('fsch:' . $v['id'], 'Faktura', 'Ke schválení: ' . $what, 'Faktura čeká na schválení výborem' . ($v['due_on'] !== '' ? ', splatnost ' . cz_date($v['due_on']) : '') . '.',
                (string) $v['due_on'], '/admin/vydaje/' . $v['id'], 'pending|' . $v['due_on'], $today, [], 'week');
            continue;
        }
        $out[] = ap_item('fak:' . $v['id'], 'Faktura', 'Splatnost: ' . $what, $v['due_on'] < $today ? 'Faktura je po splatnosti. Po zaplacení ji označte jako zaplacenou.' : 'Blíží se splatnost faktury.',
            (string) $v['due_on'], '/admin/vydaje/' . $v['id'], 'unpaid|' . $v['due_on'], $today);
    }
    return $out;
}
/** Hlídač přeplatků: jedna položka za všechny otevřené nálezy; změní-li se jejich počet nebo částka, vrátí se i po odložení. */
function ap_src_preplatky(string $today): array
{
    if (!ap_has('preplatky') || !function_exists('hlp_open') || !($open = hlp_open())) {
        return [];
    }
    [$year, $once] = [hlp_total($open), (float) array_sum(array_column($open, 'once'))];
    return [ap_item('preplatky', 'Přeplatky', 'Možná přeplácíte ' . ($year ? modf_money($year) . ' ročně' : modf_money($once)), 'Hlídač přeplatků našel: ' . mb_strtolower(implode(', ', array_unique(array_map(fn($f) => rtrim(HLP_KINDS[$f['kind']], '?'), $open)))) . '.',
        '', '/admin/preplatky', count($open) . '|' . $year . '|' . $once, $today)];
}
function ap_src_contracts(string $today): array
{
    if (!ap_has('smlouvy') || !function_exists('modf_contract_events')) {
        return [];
    }
    modf_ready();
    $out = [];
    $limit = ap_add_days($today, AP_CONTRACT_DAYS);
    foreach (all('SELECT * FROM modf_contracts') as $c) {
        foreach (modf_contract_events($c) as $ev) {
            if ($ev['date'] < $today || $ev['date'] > $limit) {
                continue;
            }
            $why = $ev['kind'] === 'notice' ? 'Pokud smlouvu nechcete prodloužit, výpověď musí dojít nejpozději tento den.'
                : ((int) $c['auto_renew'] ? 'Smlouva se automaticky prodlouží.' : ($c['kind'] === 'insurance' ? 'Zajistěte včas nové pojištění.' : 'Zajistěte včas novou smlouvu.'));
            $out[] = ap_item('sml:' . $c['id'] . ':' . $ev['kind'], 'Smlouva', $ev['label'] . ': ' . modf_contract_title($c), $why, $ev['date'], '/admin/smlouvy/' . $c['id'], $ev['date'], $today);
        }
    }
    return $out;
}
function ap_src_cleaning(string $today): array
{
    if (!ap_has('cinnosti') || !function_exists('cin_missing_count')) {
        return [];
    }
    $n = cin_missing_count($today);
    return $n ? [ap_item('cin:missing', 'Dodavatelé', 'Chybí potvrzení práce dodavatele: ' . $n . '×', 'Za posledních 30 dní nepřišlo potvrzení QR kódem. Ověřte u firmy, zda se práce udělala.',
        '', '/admin/cinnosti', (string) $n, $today, [], 'week')] : [];
}
/** Žádosti obyvatel čekající na vyřízení (app/ext/zadosti_lib.php): termín týden od nejstarší. */
function ap_src_requests(string $today): array
{
    if (!function_exists('zadost_pending') || !zadost_enabled() || !($n = zadost_pending())) {
        return [];
    }
    $oldest = (string) val("SELECT MIN(created_at) FROM zadosti WHERE status = 'new'");
    return [ap_item('zad:pending', 'Žádosti obyvatel', 'Žádosti obyvatel čekají na vyřízení: ' . $n . '×', 'Po schválení se změna sama zapíše do evidence; obyvatel dostane e-mail.',
        ap_add_days(substr($oldest, 0, 10), 7), '/admin/zadosti', (string) val("SELECT MAX(id) FROM zadosti WHERE status = 'new'"), $today)];
}
function ap_src_water(string $today): array
{
    if (!ap_has('odecty') || !feature_on('odecty') || !function_exists('spot_ready')) {
        return [];
    }
    spot_ready();
    $out = [];
    foreach (all('SELECT a.*, un.entrance, un.number FROM spot_alerts a LEFT JOIN units un ON un.id = a.unit_id WHERE a.created_at >= ? ORDER BY a.id DESC', [ap_add_days($today, -14)]) as $a) {
        $label = $a['number'] !== null ? unit_name(['entrance' => $a['entrance'], 'number' => $a['number']]) : '?';
        $out[] = ap_item('spot:' . $a['id'], 'Spotřeba', 'Neobvyklá spotřeba vody: jednotka ' . $label,
            'Odečet k ' . cz_date($a['read_date']) . ': ' . spot_m3((float) $a['rate']) . ' za den, obvykle ' . spot_m3((float) $a['median']) . '. ' . ((int) $a['owners'] ? 'Vlastník dostal upozornění.' : 'Vlastník upozornění nedostal – ozvěte se mu.'),
            '', '/admin/odecty/upozorneni', (string) $a['read_date'], $today, [], 'week');
    }
    return $out;
}
function ap_src_debts(string $today): array
{
    if (!ap_has('platby') || !feature_on('platby')) {
        return [];
    }
    $paid = function_exists('bank_paid_since') ? bank_paid_since() : [];
    $n = 0;
    $sum = 0.0;
    $last = '';
    foreach (all('SELECT unit_id, balance, reminded_at FROM unit_accounts WHERE balance < 0') as $r) {
        $b = (float) $r['balance'] + ($paid[(int) $r['unit_id']] ?? 0);
        if ($b < 0) {
            $n++;
            $sum += -$b;
            $last = max($last, (string) $r['reminded_at']);
        }
    }
    if (!$n) {
        return [];
    }
    $recent = $last !== '' && substr($last, 0, 10) >= ap_add_days($today, -30);
    return [ap_item('nedoplatky', 'Platby', 'Nedoplatky: ' . $n . ' ' . ($n === 1 ? 'jednotka' : ($n < 5 ? 'jednotky' : 'jednotek')) . ', celkem ' . ap_money($sum),
        $last !== '' ? 'Poslední upomínka odešla ' . cz_date(substr($last, 0, 10)) . '.' : 'Upomínka zatím neodešla.',
        '', '/admin/platby', $n . '|' . round($sum) . '|' . substr($last, 0, 10), $today, [['remind', 'Poslat upomínku']], $recent ? 'soon' : 'week')];
}
function ap_money(float $v): string
{
    return number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, ',', "\u{a0}") . "\u{a0}Kč";
}
function ap_src_settlement(string $today): array
{
    if (!ap_has('vyuctovani') || !function_exists('modf_delivery_deadline')) {
        return [];
    }
    modf_ready();
    $out = [];
    $limit = ap_add_days($today, AP_SOON_DAYS * 2);
    foreach (all("SELECT * FROM modf_settlements WHERE published_at = ''") as $s) {
        if (valid_date((string) $s['period_to']) && ($dl = modf_delivery_deadline($s['period_to'])) <= $limit) {
            $out[] = ap_item('vyu:' . $s['id'], 'Zákonná lhůta', 'Doručit vyúčtování: ' . $s['title'], 'Vyúčtování služeb musí vlastníci dostat do 4 měsíců od konce zúčtovacího období.',
                $dl, '/admin/vyuctovani/' . $s['id'], $dl, $today);
        }
    }
    // Za loňský rok ještě žádné vyúčtování nevzniklo (leden až duben).
    $year = (int) substr($today, 0, 4) - 1;
    if (substr($today, 5, 2) <= '04' && !val('SELECT 1 FROM modf_settlements WHERE period_to >= ?', [$year . '-12-31'])) {
        $out[] = ap_item('vyu-rok:' . $year, 'Zákonná lhůta', 'Vyúčtování služeb za rok ' . $year, 'Zákonná lhůta pro doručení vlastníkům je 30. 4. (4 měsíce od konce roku). Na webu ho zatím nemáte.',
            ($year + 1) . '-04-30', '/admin/vyuctovani', '', $today);
    }
    foreach (all("SELECT o.id, o.created_at, s.title, s.id sid FROM modf_objections o JOIN modf_settlement_items i ON i.id = o.item_id JOIN modf_settlements s ON s.id = i.settlement_id WHERE o.answered_at = ''") as $o) {
        $dl = modf_answer_deadline(substr((string) $o['created_at'], 0, 10));
        $out[] = ap_item('nam:' . $o['id'], 'Zákonná lhůta', 'Vyřídit námitku k vyúčtování: ' . $o['title'], 'Na námitku vlastníka musí výbor odpovědět do 30 dnů.',
            $dl, '/admin/vyuctovani/' . $o['sid'], $dl, $today);
    }
    return $out;
}
/** Shromáždění: termín s potvrzováním účasti nebo s „shromáždění“ v názvu. */
function ap_meeting_sql(): string
{
    return "(rsvp = 1 OR LOWER(title) LIKE '%shromážd%' OR LOWER(title) LIKE '%shromazd%')";
}
function ap_src_meeting(string $today): array
{
    if (!feature_on('terminy')) {
        return [];
    }
    $out = [];
    $last = (string) val('SELECT MAX(event_date) FROM events WHERE ' . ap_meeting_sql() . ' AND event_date <= ?', [$today]);
    $next = (string) val('SELECT MIN(event_date) FROM events WHERE ' . ap_meeting_sql() . ' AND event_date > ?', [$today]);
    $act = [['meeting', 'Svolat shromáždění']];
    if ($next === '') {
        $due = $last !== '' ? date('Y-m-d', strtotime($last . ' +1 year')) : '';
        if ($due === '' || $due <= ap_add_days($today, 60)) {
            $out[] = ap_item('shromazdeni', 'Zákonná lhůta', 'Shromáždění vlastníků', $last !== '' ? 'Poslední shromáždění bylo ' . cz_date($last) . '. Shromáždění se má sejít aspoň jednou ročně; pozvánku je třeba rozeslat v lhůtě podle stanov (nastaveno ' . (function_exists('assembly_notice_days') ? assembly_notice_days() : 15) . ' dní; když ji stanovy neurčují, 30 dní).'
                : 'Na webu není zapsané žádné shromáždění. Shromáždění se má sejít aspoň jednou ročně.', $due, '/admin/shromazdeni', $last, $today, $act);
        }
    }
    // Účetní závěrka za loňský rok: od března, dokud letos neproběhlo (ani není svolané) shromáždění do konce června.
    $y = (int) substr($today, 0, 4);
    $md = substr($today, 5, 5);
    if ($md >= '03-01' && $md <= '06-30' && !val('SELECT 1 FROM events WHERE ' . ap_meeting_sql() . ' AND event_date >= ? AND event_date <= ?', [$y . '-01-01', $y . '-06-30'])) {
        $out[] = ap_item('zaverka:' . ($y - 1), 'Zákonná lhůta', 'Schválit účetní závěrku za rok ' . ($y - 1), 'Závěrku schvaluje shromáždění, obvykle do 30. 6.; pak se ukládá do sbírky listin. Přesný termín ověřte podle stanov.',
            $y . '-06-30', '/admin/shromazdeni', '', $today, $act);
    }
    return $out;
}
function ap_src_tasks(string $today): array
{
    if (!ap_has('ukoly') || !function_exists('task_ready')) {
        return [];
    }
    task_ready();
    $out = [];
    foreach (all('SELECT * FROM tasks WHERE done = 0 AND due_date IS NOT NULL AND due_date <> \'\' AND due_date <= ? ORDER BY due_date', [ap_add_days($today, 7)]) as $t) {
        $out[] = ap_item('ukol:' . $t['id'], 'Úkol', 'Úkol: ' . $t['title'], ($t['assignee'] !== '' ? 'Řeší ' . $t['assignee'] . '. ' : '') . ($t['due_date'] < $today ? 'Úkol je po termínu.' : 'Blíží se termín úkolu.'),
            (string) $t['due_date'], '/admin/ukoly/' . $t['id'], (string) $t['due_date'], $today);
    }
    return $out;
}
function ap_src_committee(string $today): array
{
    if (!ap_has('schuze-vyboru') || !function_exists('cm_next')) {
        return [];
    }
    $out = [];
    $m = cm_next();
    if ($m && $m['invited_at'] === '' && $m['meet_date'] <= ap_add_days($today, 7)) {
        $out[] = ap_item('cm:' . $m['id'], 'Schůze výboru', 'Pozvat na schůzi výboru ' . cz_date($m['meet_date']), 'Pozvánka členům výboru zatím neodešla.',
            (string) $m['meet_date'], '/admin/schuze-vyboru/' . $m['id'], 'noinvite', $today);
    }
    if (!$m && function_exists('task_proposals') && ($n = count(task_proposals()))) {
        $out[] = ap_item('cm-navrhy', 'Schůze výboru', 'Návrhy do programu schůze výboru: ' . $n, 'Úkoly navržené na schůzi výboru čekají, ale žádná schůze není svolaná.',
            '', '/admin/schuze-vyboru', (string) $n, $today);
    }
    return $out;
}

/**
 * Jednotné měsíční hlášení zaměstnavatele (JMHZ, zákon č. 323/2025 Sb., podání na ePortálu ČSSZ od 1. 4. 2026):
 * SVJ, které vyplácí odměny členům orgánů, podává hlášení za každý měsíc do 20. dne následujícího měsíce.
 * Jen když výbor v nastavení zaškrtne, že odměny vyplácí (ap_jmhz). Web hlášení nepodává – jen připomene termín.
 */
const AP_JMHZ_DAY = 20;
function ap_src_jmhz(string $today): array
{
    if (setting('ap_jmhz', '0') !== '1' || $today < '2026-04-01') {
        return [];
    }
    $month = substr($today, 0, 7);
    $prev = date('Y-m', strtotime($month . '-01 -1 month'));
    $due = $month . '-' . AP_JMHZ_DAY;
    $label = ['01' => 'leden', '02' => 'únor', '03' => 'březen', '04' => 'duben', '05' => 'květen', '06' => 'červen', '07' => 'červenec',
        '08' => 'srpen', '09' => 'září', '10' => 'říjen', '11' => 'listopad', '12' => 'prosinec'][substr($prev, 5, 2)] . ' ' . substr($prev, 0, 4);
    // Přechod na rok 2027 (návrhy #48 a #52): v lednu a únoru 2027 připomínka upozorní na změny – jen ověřené (sdělení 184 a 186/2026 Sb., § 6 odst. 4 ZDP od 1. 1. 2027, MPSV JMHZ 2027).
    $change = in_array($prev, ['2026-12', '2027-01'], true)
        ? ' Od 1. 1. 2027 je částka rozhodná pro nemocenské pojištění 5 000 Kč (u dohody o provedení práce 12 500 Kč), z malých odměn se místo zvláštní sazby sráží záloha na daň (bez podepsaného prohlášení) a hlášení za období 2027 má novou strukturu. Předejte to účetní; shrnutí je v průvodci Odměny výboru a JMHZ.'
        : '';
    return [ap_item('jmhz:' . $prev, 'Odměny výboru', 'Podat jednotné měsíční hlášení (JMHZ) za ' . $label,
        'SVJ vyplácí odměny členům orgánů: hlášení za předchozí měsíc se podává na ePortálu ČSSZ do ' . AP_JMHZ_DAY . '. dne (obvykle ho podává účetní nebo mzdová kancelář). Po podání klepněte na Vyřízeno.' . $change,
        $due, '/admin/autopilot#nastaveni', $prev, $today)];
}

// ---------- Akce ----------

/** Program shromáždění z otevřených bodů (navržené úkoly, závěrka, vyúčtování). */
function ap_meeting_program(?string $today = null): string
{
    $today ??= date('Y-m-d');
    $lines = ['- Zahájení, kontrola usnášeníschopnosti', '- Volba předsedajícího, zapisovatele a ověřovatele zápisu'];
    $y = (int) substr($today, 0, 4);
    if (substr($today, 5, 2) <= '06') {
        $lines[] = '- Schválení účetní závěrky za rok ' . ($y - 1) . ' a zprávy o hospodaření';
    }
    if (ap_has('ukoly') && function_exists('task_proposals')) {
        foreach (task_proposals() as $t) {
            $lines[] = '- ' . $t['title'];
        }
    }
    if (ap_has('revize') && function_exists('revf_counts') && ($c = revf_counts($today)) && $c['open']) {
        $lines[] = '- Informace o nálezech z revizí a jejich odstranění (' . $c['open'] . ' otevřených)';
    }
    $lines[] = '- Různé, diskuze';
    $lines[] = '- Závěr';
    return implode("\n", $lines);
}
/** Adresa průvodce svoláním (app/ext/routes_svolani.php) s předvyplněným datem a programem (výbor ho projde a rozešle pozvánku). */
function ap_meeting_url(?string $today = null): string
{
    $today ??= date('Y-m-d');
    return '/admin/shromazdeni/svolat?' . http_build_query(['datum' => ap_add_days($today, 30), 'program' => ap_meeting_program($today)]);
}
/** Návrh e-mailu dodavateli k položce (šablona bez AI): ['to', 'supplier', 'subject', 'body', 'context'] nebo null. */
function ap_supplier_mail(array $item, ?array $by = null): ?array
{
    [$kind, $id] = array_pad(explode(':', $item['key'], 2), 2, '');
    $id = (int) $id;
    $sign = "\n\nDěkujeme a s pozdravem\n" . ($by['name'] ?? '') . ($by ? "\nza výbor, " : '') . site('full');
    $sup = null;
    switch ($kind) {
        case 'rev':
            $m = one('SELECT * FROM maintenance WHERE id = ?', [$id]);
            if (!$m) {
                return null;
            }
            $sup = ap_supplier(0, (string) $m['contractor']);
            $subject = 'Objednávka revize: ' . $m['title'] . ' – ' . site('name');
            $body = "Dobrý den,\n\nv našem domě (" . site('full') . ') ' . ($m['next_date'] < date('Y-m-d') ? 'uplynul' : 'se blíží') . ' termín revize „' . $m['title'] . '“ (' . cz_date($m['next_date']) . ').'
                . "\nProsíme o návrh termínu provedení a o cenu.";
            $ctx = 'Revize: ' . $m['title'] . '; termín ' . $m['next_date'] . ($m['contractor'] !== '' ? '; dodavatel ' . $m['contractor'] : '');
            break;
        case 'nal':
            if (!function_exists('revf_ready')) {
                return null;
            }
            revf_ready();
            $f = one('SELECT f.*, m.title revize FROM revf_findings f LEFT JOIN maintenance m ON m.id = f.maintenance_id WHERE f.id = ?', [$id]);
            if (!$f) {
                return null;
            }
            $sup = ap_supplier((int) $f['supplier_id']);
            $subject = 'Odstranění nálezu z revize – ' . site('name');
            $body = "Dobrý den,\n\npři revizi „" . $f['revize'] . '“ v našem domě (' . site('full') . ") byl zjištěn tento nález:\n\n" . trim((string) $f['description'])
                . ($f['due_date'] !== '' ? "\n\nTermín odstranění: " . cz_date($f['due_date']) . '.' : '') . "\n\nProsíme o cenovou nabídku a termín odstranění.";
            $ctx = 'Nález z revize; závažnost: ' . (REVF_SEVERITY[$f['severity']] ?? '');
            break;
        case 'tic':
        case 'hav':
            $t = one('SELECT * FROM tickets WHERE id = ?', [$id]);
            if (!$t) {
                return null;
            }
            $sup = ap_supplier((int) ($t['supplier_id'] ?? 0));
            $subject = 'Oprava: ' . $t['subject'] . ' – ' . site('name');
            $body = "Dobrý den,\n\nv našem domě (" . site('full') . ') byla nahlášena závada: ' . $t['subject'] . ($t['location'] !== '' ? ' (' . $t['location'] . ')' : '') . ".\n\n"
                . mb_strimwidth(trim((string) $t['body']), 0, 1500, '…') . "\n\nProsíme o prohlídku, cenovou nabídku a termín opravy.";
            $ctx = 'Závada nahlášená obyvatelem: ' . $t['subject'];
            break;
        default:
            return null;
    }
    return ['to' => (string) ($sup['email'] ?? ''), 'supplier' => (string) ($sup['name'] ?? ''), 'subject' => $subject, 'body' => $body . $sign, 'context' => $ctx];
}
/** Text e-mailu dodavateli upravený pomocí AI (jen po klepnutí). Na ukázce se AI nevolá. Vrací ['text'] nebo ['error']. */
function ap_ai_text(string $task, string $text, string $context = ''): array
{
    if (function_exists('ai_demo') && ai_demo()) {
        return ['text' => $text, 'note' => 'Na ukázce se AI nevolá – ve vlastním webu text upraví AI.'];
    }
    if (!function_exists('ai_available') || !ai_available()) {
        return ['error' => 'AI pomocník není na tomto webu zapnutý. Text můžete upravit ručně.'];
    }
    return ai_run($task, $text, $context);
}
/** Odešle e-mail dodavateli schválený výborem (odpovědi půjdou správci, který ho odeslal). Vrací chybu nebo null. */
function ap_send_supplier_mail(string $to, string $subject, string $body, array $by): ?string
{
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return 'Zadejte platný e-mail dodavatele.';
    }
    if (trim($subject) === '' || trim($body) === '') {
        return 'Vyplňte předmět i text e-mailu.';
    }
    $reply = filter_var($by['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $by['email'] : null;
    if (!send_mail($to, mb_substr(trim($subject), 0, 200), mb_substr($body, 0, 20000), null, null, null, $reply)) {
        return 'E-mail se nepodařilo odeslat. Zkontrolujte odesílatele e-mailů v Nastavení.';
    }
    audit('Autopilot: e-mail dodavateli', $to . ' · ' . $subject);
    return null;
}

// ---------- Týdenní e-mail ----------

/** Text týdenního e-mailu (bez AI), nebo '' když není co hlásit (nic po termínu ani tento týden). */
function ap_weekly_text(array $items): string
{
    $urgent = array_values(array_filter($items, fn($it) => $it['level'] !== 'soon'));
    if (!$urgent) {
        return '';
    }
    $text = "Dobrý den,\n\ntento týden je v domě potřeba:\n";
    foreach (['late', 'week'] as $lvl) {
        $rows = array_filter($urgent, fn($it) => $it['level'] === $lvl);
        if ($rows) {
            $text .= "\n" . AP_LEVELS[$lvl] . ":\n" . implode("\n", array_map(fn($it) => '- ' . $it['title'] . ($it['due'] !== '' ? ' (' . cz_date($it['due']) . ')' : '') . ' – ' . $it['why'], $rows)) . "\n";
        }
    }
    $soon = count($items) - count($urgent);
    $text .= ($soon ? "\nA brzy na řadu přijde dalších $soon věcí.\n" : '') . "\nVše na jednom místě (s akcemi na klepnutí): " . absolute_url('/admin/autopilot') . "\n\n"
        . 'Nic se neodešle ani nezaplatí samo – rozhoduje výbor. Týdenní e-mail vypnete v nastavení na stejné stránce.' . "\n";
    return $text;
}
/** Denní úloha: jednou za kalendářní týden pošle správcům přehled, je-li co hlásit. Vrací počet e-mailů. */
function ap_daily(?string $today = null): int
{
    if (!ap_on()) {
        return 0;
    }
    $today ??= date('Y-m-d');
    if (ap_brief_on()) {
        ap_brief_make($today);   // jednou za měsíc (první denní běh v měsíci, tedy prvního); chyba (limit, výpadek) nevadí – výbor si ho může připravit na stránce
    }
    if (!setting_on('ap_weekly', true)) {
        return 0;
    }
    $week = date('o-W', strtotime($today));
    if (setting('ap_weekly_week') === $week) {
        return 0;
    }
    ap_setting_save('ap_weekly_week', $week);
    $text = ap_weekly_text(ap_items($today));
    if ($text === '') {
        return 0;
    }
    if ($brief = ap_brief($today)) {
        $text = "Doporučení od AI na tento měsíc:\n" . $brief['text'] . "\n\n" . $text;
    }
    $sent = 0;
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        if (filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            $sent += send_mail($a['email'], 'Co je tento týden potřeba – ' . site('name'), $text) ? 1 : 0;
        }
    }
    return $sent;
}

// ---------- Roční kalendář ----------

/** Rok, pro který se kalendář nabízí (v prosinci už příští). */
function ap_calendar_year(?string $today = null): int
{
    $today ??= date('Y-m-d');
    return (int) substr($today, 0, 4) + (substr($today, 5, 2) === '12' ? 1 : 0);
}
/** Má se kalendář nabídnout? (Výbor ho pro ten rok ještě nezaložil ani neodmítl.) */
function ap_calendar_pending(?string $today = null): bool
{
    return ap_on() && setting('ap_cal_' . ap_calendar_year($today)) === '';
}
/** Povinnosti roku s termíny: klíč => [co, termín, poznámka]. */
function ap_calendar_items(int $year): array
{
    $out = [];
    foreach (AP_CALENDAR as $k => [$title, $md, $note]) {
        $out[$k] = [$title, $year . '-' . $md, $note];
    }
    return $out;
}
/** Založí vybrané povinnosti jako úkoly (bez duplicit). Vrací počet nových úkolů. */
function ap_calendar_create(int $year, array $keys): int
{
    $n = 0;
    $source = 'Roční kalendář výboru ' . $year;
    foreach (ap_calendar_items($year) as $k => [$title, $due, $note]) {
        if (!in_array($k, $keys, true) || val('SELECT 1 FROM tasks WHERE title = ? AND due_date = ?', [$title, $due])) {
            continue;
        }
        if (function_exists('task_save')) {
            task_save(['title' => $title, 'note' => $note, 'due_date' => $due, 'source' => $source, 'assignee_id' => 0, 'remind_days' => TASK_REMIND_DEFAULT, 'done' => 0]);
        } else {
            q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', [$title, $note, '', $due, 0, $source, date('Y-m-d H:i:s')]);
        }
        $n++;
    }
    ap_setting_save('ap_cal_' . $year, '1');
    return $n;
}

// ---------- Měsíční shrnutí ----------

const AP_MONTHS = ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
const AP_MONTHS_IN = ['lednu', 'únoru', 'březnu', 'dubnu', 'květnu', 'červnu', 'červenci', 'srpnu', 'září', 'říjnu', 'listopadu', 'prosinci'];

/** Měsíc, za který se shrnutí nabízí (předchozí). */
function ap_summary_month(?string $today = null): string
{
    $today ??= date('Y-m-d');
    return date('Y-m', strtotime(substr($today, 0, 7) . '-01 -1 month'));
}
/** Fakta za měsíc z dat webu (bez AI): [nadpis sekce => [řádky]]. */
function ap_summary_facts(string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $facts = [];
    if (feature_on('zavady')) {
        ticket_ready();
        $rows = all("SELECT t.subject FROM tickets t WHERE t.status = 'done' AND COALESCE((SELECT MIN(l.at) FROM ticket_log l WHERE l.ticket_id = t.id AND l.kind = 'status' AND l.text LIKE ?), t.updated_at) BETWEEN ? AND ? ORDER BY t.id",
            [TICKET_STATUS['done'] . '%', $from . ' 00:00:00', $to . ' 23:59:59']);
        if ($rows) {
            $facts['Vyřešené závady a požadavky'] = array_column($rows, 'subject');
        }
    }
    if (ap_has('revize')) {
        $rows = array_map(fn($m) => $m['title'] . ' (' . cz_date($m['last_date']) . ')', all('SELECT title, last_date FROM maintenance WHERE last_date >= ? AND last_date <= ? ORDER BY last_date', [$from, $to]));
        if (function_exists('revf_ready')) {
            revf_ready();
            $closed = (int) val("SELECT COUNT(*) FROM revf_findings WHERE status = 'done' AND done_date >= ? AND done_date <= ?", [$from, $to]);
            if ($closed) {
                $rows[] = 'Odstraněné nálezy z revizí: ' . $closed;
            }
        }
        if ($rows) {
            $facts['Revize a kontroly'] = $rows;
        }
    }
    if (ap_has('opravy') && function_exists('opr_ready')) {
        opr_ready();
        $rows = array_map(fn($r) => $r['title'], all("SELECT title FROM opr_repairs WHERE status = 'hotovo' AND done_on >= ? AND done_on <= ? ORDER BY done_on", [$from, $to]));
        if ($rows) {
            $facts['Dokončené opravy'] = $rows;
        }
    }
    $rows = [];
    foreach (all("SELECT title, result FROM meeting_motions WHERE status = 'closed' AND closed_at >= ? AND closed_at <= ? ORDER BY closed_at", [$from . ' 00:00:00', $to . ' 23:59:59']) as $m) {
        if (!empty(json_decode((string) $m['result'], true)['passed'])) {
            $rows[] = $m['title'];
        }
    }
    if ($rows) {
        $facts['Schválená usnesení shromáždění'] = $rows;
    }
    if (ap_has('cinnosti') && function_exists('cin_ready')) {
        cin_ready();
        $n = (int) val('SELECT COUNT(*) FROM cin_confirms WHERE done_at >= ? AND done_at <= ?', [$from . ' 00:00:00', $to . ' 23:59:59']);
        if ($n) {
            $facts['Práce dodavatelů'] = ['Potvrzené práce dodavatelů (QR): ' . $n . '×'];
        }
    }
    return $facts;
}
/** Návrh aktuality z fakt (strukturovaný text bez AI): ['title', 'body'] nebo null, když za měsíc nic není. */
function ap_summary_build(string $month): ?array
{
    $facts = ap_summary_facts($month);
    if (!$facts) {
        return null;
    }
    $m = (int) substr($month, 5, 2) - 1;
    $body = 'Přinášíme přehled toho, co se v domě v ' . AP_MONTHS_IN[$m] . ' ' . substr($month, 0, 4) . " udělalo.\n";
    foreach ($facts as $head => $rows) {
        $body .= "\n**" . $head . "**\n" . implode("\n", array_map(fn($r) => '- ' . $r, $rows)) . "\n";
    }
    $body .= "\nDěkujeme všem, kdo nahlásili závadu nebo pomohli.\nVýbor společenství";
    return ['title' => 'Co se v domě udělalo v ' . AP_MONTHS_IN[$m] . ' ' . substr($month, 0, 4), 'body' => $body];
}
/** Uložený návrh shrnutí za měsíc; když ještě není, sestaví ho z dat (a uloží). Null = za měsíc nic není. */
function ap_summary(string $month): ?array
{
    ap_ready();
    $row = one('SELECT * FROM ap_summaries WHERE month = ?', [$month]);
    if ($row) {
        return $row;
    }
    $b = ap_summary_build($month);
    if (!$b) {
        return null;
    }
    q('INSERT INTO ap_summaries (month, title, body, ai_used, post_id, updated_at) VALUES (?,?,?,0,0,?)', [$month, $b['title'], $b['body'], date('Y-m-d H:i:s')]);
    return one('SELECT * FROM ap_summaries WHERE month = ?', [$month]);
}
/** Čeká návrh shrnutí na rozhodnutí výboru (ani zveřejněný, ani odmítnutý)? */
function ap_summary_pending(?string $today = null): ?array
{
    if (!ap_on()) {
        return null;
    }
    $s = ap_summary(ap_summary_month($today));
    return $s && (int) $s['post_id'] === 0 ? $s : null;
}
function ap_summary_save(string $month, string $title, string $body): void
{
    ap_ready();
    q('UPDATE ap_summaries SET title = ?, body = ?, updated_at = ? WHERE month = ?', [mb_substr(trim($title), 0, 250), mb_substr(trim(str_replace("\r\n", "\n", $body)), 0, 20000), date('Y-m-d H:i:s'), $month]);
}
/** Jedno uhlazení pomocí AI za měsíc (1 volání). Vrací null, nebo text chyby. */
function ap_summary_polish(string $month): ?string
{
    $s = ap_summary($month);
    if (!$s) {
        return 'Shrnutí za tento měsíc není.';
    }
    if ((int) $s['ai_used']) {
        return 'Text už jednou AI uhladila. Další úpravy prosím udělejte ručně.';
    }
    $r = ap_ai_text('monthly', (string) $s['body'], 'Nadpis: ' . $s['title']);
    if (isset($r['error'])) {
        return $r['error'];
    }
    q('UPDATE ap_summaries SET body = ?, ai_used = 1, updated_at = ? WHERE month = ?', [mb_substr((string) $r['text'], 0, 20000), date('Y-m-d H:i:s'), $month]);
    return null;
}
/** Zveřejní shrnutí jako aktualitu pro přihlášené (klepnutím výboru). Vrací id aktuality. */
function ap_summary_publish(string $month, array $by): int
{
    $s = ap_summary($month);
    if (!$s || (int) $s['post_id'] !== 0 || trim((string) $s['title']) === '' || trim((string) $s['body']) === '') {
        return 0;
    }
    q("INSERT INTO posts (title, body, visibility, pinned, published_at, author_id) VALUES (?,?,'residents',0,?,?)", [$s['title'], $s['body'], date('Y-m-d'), (int) $by['id']]);
    $id = (int) db()->lastInsertId();
    q('UPDATE ap_summaries SET post_id = ? WHERE month = ?', [$id, $month]);
    if (function_exists('push_notify') && function_exists('push_all_user_ids')) {
        push_notify(array_diff(push_all_user_ids(), [(int) $by['id']]), site('name'), 'Nová aktualita: ' . $s['title'], '/aktuality/' . $id);
    }
    audit('Autopilot: měsíční shrnutí zveřejněno', $s['title']);
    return $id;
}
/** Výbor shrnutí za měsíc nechce. */
function ap_summary_skip(string $month): void
{
    ap_ready();
    q('UPDATE ap_summaries SET post_id = -1 WHERE month = ? AND post_id = 0', [$month]);
}

// ---------- Přehled administrace ----------

/** Karta na Přehledu administrace: počet věcí, které jsou potřeba (i v edici Zdarma). */
function ap_dashboard_html(): string
{
    try {
        $c = ap_counts(ap_items());
    } catch (Throwable $e) {
        error_log('SVJ web, autopilot: ' . $e->getMessage());
        return '';
    }
    $urgent = $c['late'] + $c['week'];
    $text = $c['all'] === 0 ? 'Nic naléhavého – výbor má hotovo.'
        : ($c['late'] ? 'Po termínu: <strong>' . $c['late'] . '</strong>' . ($c['week'] ? ' · tento týden: <strong>' . $c['week'] . '</strong>' : '') : ($c['week'] ? 'Tento týden: <strong>' . $c['week'] . '</strong>' : 'Nic po termínu ani na tento týden'))
            . ($c['soon'] ? ' · brzy: ' . $c['soon'] : '');
    return '<a class="card ap-dash' . ($c['late'] ? ' is-late' : ($urgent ? ' is-week' : '')) . '" href="' . e(url('/admin/autopilot')) . '">'
        . '<span class="ap-dash-num">' . $c['all'] . '</span><span class="ap-dash-body"><strong>Co je potřeba</strong><span>' . $text . '</span></span>'
        . '<span class="ap-dash-go">Zobrazit</span></a>';
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'ap_ready', 'tables' => ['ap_state', 'ap_summaries']];

// ---------- Měsíční doporučení od AI ----------
// Jednou za kalendářní měsíc (první denní běh v měsíci, tedy prvního; nebo klepnutím na stránce) AI z položek přehledu napíše
// krátké doporučení, co řešit a v jakém pořadí. Uloží se (nastavení ap_brief) a do konce měsíce se nevolá znovu.
// Do 12/2026 bylo týdenní; rozhodnutí provozovatele: měsíčně, vždy prvního, pro domy dál zdarma.
// AI dostane jen zdroj, název, důvod a termín položek (žádné e-maily ani telefony). Na ukázce se AI nevolá.

const AP_BRIEF_MAX_ITEMS = 25;

/** Má web měsíční doporučení od AI (edice s autopilotem, AI zapnutá, výbor ho nevypnul)? */
function ap_brief_on(): bool
{
    return ap_on() && function_exists('ai_available') && ai_available() && setting_on('ap_ai_brief', true);
}

/** Uložené doporučení pro tento měsíc: ['month', 'text', 'at', 'n'] nebo null. (Starší týdenní záznam s klíčem 'week' už neplatí.) */
function ap_brief(?string $today = null): ?array
{
    $b = json_decode(setting('ap_brief'), true);
    $month = substr($today ?? date('Y-m-d'), 0, 7);
    return is_array($b) && ($b['month'] ?? '') === $month && trim((string) ($b['text'] ?? '')) !== '' ? $b : null;
}

/** Kolikrát za měsíc jde doporučení připravit znovu (AI platí provozovatel). */
const AP_BRIEF_REDO = 2;
function ap_brief_redo_left(array $brief): int
{
    return max(0, AP_BRIEF_REDO - (int) ($brief['redo'] ?? 0));
}

/** Podklad pro AI: řádky „[Po termínu] Revize · Hasicí přístroje – důvod (termín 12. 3. 2026)“. */
function ap_brief_input(array $items): string
{
    $lines = [];
    foreach (array_slice($items, 0, AP_BRIEF_MAX_ITEMS) as $it) {
        $lines[] = '[' . (AP_LEVELS[$it['level']] ?? '') . '] ' . $it['source'] . ' · ' . $it['title'] . ' – ' . $it['why'] . ($it['due'] !== '' ? ' (termín ' . cz_date($it['due']) . ')' : '');
    }
    return implode("\n", $lines);
}

/** Ukázka bez AI: pořadí podle naléhavosti, aby bylo vidět, jak doporučení vypadá. */
function ap_brief_demo(array $items): string
{
    $top = array_slice($items, 0, 3);
    $out = [];
    foreach ($top as $i => $it) {
        $out[] = ($i + 1) . '. ' . $it['title'] . ' – ' . ($it['level'] === 'late' ? 'je po termínu, vyřešte nejdřív.' : ($it['level'] === 'week' ? 'termín je tento týden.' : 'stačí naplánovat.'));
    }
    return implode("\n", $out) . "\n(Ukázka – ve vlastním webu doporučení napíše AI z přehledu Vašeho domu.)";
}

/**
 * Připraví a uloží doporučení na tento měsíc. $force = znovu i když už pro tento měsíc je (klepnutí „Připravit znovu“).
 * Vrací ['text'] nebo ['error'] nebo ['skip' => důvod] (není co doporučit / už je hotové).
 */
function ap_brief_make(?string $today = null, bool $force = false): array
{
    $today ??= date('Y-m-d');
    if (!ap_brief_on()) {
        return ['error' => 'Doporučení od AI není na tomto webu zapnuté.'];
    }
    if (!$force && ap_brief($today)) {
        return ['skip' => 'done'];
    }
    $prev = ap_brief($today);
    if ($prev && ap_brief_redo_left($prev) <= 0) {
        return ['error' => 'Doporučení jde připravit znovu nejvýš ' . AP_BRIEF_REDO . '× za měsíc. Další připravíme prvního dne příštího měsíce.'];
    }
    $items = ap_items($today);
    if (!$items) {
        return ['skip' => 'empty'];
    }
    if (ai_demo()) {
        $text = ap_brief_demo($items);
    } else {
        // Měsíční doporučení je automatické a krátké: nepočítá se do použití v ceně ani do kreditů (rozhodnutí 11/2026),
        // aby výboru tiše nevyčerpalo AI. Tokeny se zapíší kvůli přehledu nákladů.
        if ($stop = ai_op_error()) {
            return ['error' => $stop];
        }
        // Platí provozovatel, proto vždy nejlevnější model (i pro výpočet ceny v záznamu spotřeby).
        $r = ai_with_model(AI_FREE_MODEL, function () use ($items): array {
            $r = ai_text_call('Jsi pomocník výboru společenství vlastníků. Níže je přehled toho, co výbor čeká (z dat webu). Napiš krátké doporučení na tento měsíc: '
                . 'nejvýš 5 očíslovaných bodů v pořadí, v jakém je řešit, u každého jednou větou proč a co konkrétně udělat. Věci po termínu a havárie dej první, '
                . 'související položky spoj do jednoho bodu. Vycházej jen z přehledu, nic nedomýšlej (žádné částky, jména ani lhůty, které v něm nejsou). '
                . 'Piš česky, věcně, vykej, bez úvodu a bez závěrečných frází.', 'polish', ap_brief_input($items));
            if (isset($r['message'])) {
                ai_log_use($r['message'], 'Měsíční doporučení autopilota', 0, 'free');
                ai_track_tokens($r['message']);
                ai_op_track($r['message']);
            }
            return $r;
        });
        if (!isset($r['text'])) {
            return ['error' => $r['error'] ?? 'AI doporučení teď nevzniklo.'];
        }
        $text = mb_substr(trim($r['text']), 0, 2000);
    }
    ap_setting_save('ap_brief', json_encode(['month' => substr($today, 0, 7), 'text' => $text, 'at' => date('Y-m-d H:i'), 'n' => count($items), 'redo' => $prev ? (int) ($prev['redo'] ?? 0) + 1 : 0], JSON_UNESCAPED_UNICODE));
    return ['text' => $text];
}
