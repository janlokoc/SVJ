<?php
declare(strict_types=1);

/*
 * Čísla v menu „tady něco čeká“ (rozhodnutí provozovatele 24. 12. 2026). Výbor má jeden seznam – Co čeká (ap_items). Tady jsou
 * zdroje, které v něm chyběly (kontakty, žádosti o přiřazení, nová hlášení, banka, odečty ke schválení, rejstříky…), a rozpočítání
 * seznamu na stránky administrace. Číslo u Přehledu je proto vždy součet čísel u ostatních položek menu.
 * V názvech položek nejsou jména lidí: z názvů skládá AI měsíční doporučení (ap_brief_input).
 */

/** Věc k vyřízení bez termínu: jedna položka seznamu za celý druh, $n = kolik jich je; 'sig' ji po „Vyřízeno“ vrátí, až přibude další. */
function ceka_item(string $key, string $source, string $title, int $n, string $why, string $href, string $sig, string $today): array
{
    return ap_item($key, $source, $title . ($n > 1 ? ': ' . $n . '×' : ''), $why, '', $href, $sig, $today, [], 'week');
}

/** Nová hlášení, která nikdo nepřevzal (starší a havárie už hlídá ap_src_tickets). */
function ap_src_new_tickets(string $today): array
{
    if (!feature_on('zavady')) {
        return [];
    }
    ticket_ready();
    $known = array_column(ap_src_tickets($today), 'key');
    $out = [];
    foreach (all("SELECT id, subject, created_at FROM tickets WHERE status = 'new' ORDER BY created_at") as $t) {
        if (!array_intersect(['tic:' . $t['id'], 'hav:' . $t['id']], $known)) {
            $out[] = ceka_item('nov:' . $t['id'], 'Závada', 'Nové hlášení: ' . $t['subject'], 1, 'Přišlo ' . cz_date((string) $t['created_at']) . ' a zatím ho nikdo nepřevzal.', '/admin/zavady#z' . $t['id'], 'new', $today);
        }
    }
    return $out;
}
function join_pending_count(): int
{
    return (int) val("SELECT COUNT(*) FROM unit_requests WHERE status = 'pending'");
}
/** Lidé a evidence: funkce ve výboru k ověření, žádosti o přiřazení k jednotce, zbytek po importu z katastru. */
function ap_src_people(string $today): array
{
    $out = [];
    $rev = array_filter(board_people(), fn($p) => trim((string) ($p['review'] ?? '')) !== '');
    if ($rev) {
        $out[] = ceka_item('kon:funkce', 'Kontakty', 'Ověřit funkci člena výboru', count($rev), 'Ruční kontakt uváděl jinou funkci než účet. Potvrďte, která platí.', '/admin/kontakty#vybor', md5(implode('|', array_column($rev, 'id'))), $today);
    }
    if ($n = join_pending_count()) {
        $out[] = ceka_item('zad:jednotka', 'Žádosti obyvatel', 'Žádost o přiřazení k jednotce', $n, 'Dokud ji neschválíte, člověk neuvidí nic ze své jednotky.', '/admin/uzivatele/zadosti',
            (string) val("SELECT MAX(id) FROM unit_requests WHERE status = 'pending'"), $today);
    }
    if ($todo = cadastre_todo()) {
        $out[] = ceka_item('kat:import', 'Jednotky', 'Ověřit údaje po importu z katastru', count($todo), 'Import nedokázal rozhodnout sám, třeba u společných podílů.', '/admin/jednotky#k-overeni', md5(implode('|', $todo)), $today);
    }
    return $out;
}
/** Odečty z automatického příjmu: podezřelé ke schválení a z měřidel bez jednotky. */
function ap_src_readings(string $today): array
{
    if (!ap_has('odecty') || !feature_on('odecty')) {
        return [];
    }
    meters_ready();
    $out = [];
    if ($n = (int) val('SELECT COUNT(*) FROM reading_pending')) {
        $out[] = ceka_item('ode:schvalit', 'Měřidla', 'Odečet ke schválení', $n, 'Vypadá podezřele, proto se neuložil. Rozhodněte, zda je v pořádku.', '/admin/odecty/dalkove#ke-schvaleni', (string) val('SELECT MAX(id) FROM reading_pending'), $today);
    }
    if ($n = (int) val('SELECT COUNT(DISTINCT meter_no) FROM reading_unmatched')) {
        $out[] = ceka_item('ode:meridlo', 'Měřidla', 'Přiřadit měřidlo k jednotce', $n, 'Web dostal odečet z měřidla, které nezná.', '/admin/odecty/meridla', (string) val('SELECT MAX(id) FROM reading_unmatched'), $today);
    }
    return $out;
}
/** Banka: nespárované příchozí platby (60 dní, jako upozornění na Přehledu), chyba spojení a končící token. */
function ap_src_bank(string $today): array
{
    if (!ap_has('platby') || !function_exists('fio_accounts')) {
        return [];
    }
    bank_ready();
    $out = [];
    if (feature_on('platby') && ($r = one('SELECT COUNT(*) n, MAX(id) last FROM bank_tx WHERE amount > 0 AND unit_id = 0 AND tx_date >= ?', [ap_add_days($today, -60)])) && (int) $r['n']) {
        $out[] = ceka_item('ban:platby', 'Platby', 'Přiřadit příchozí platbu k jednotce', (int) $r['n'], 'Platbu nešlo přiřadit podle variabilního symbolu. Co k žádné jednotce nepatří, označte tady jako vyřízené.', '/admin/platby#banka', (string) $r['last'], $today);
    }
    foreach (fio_accounts(true) as $a) {
        if (!(int) $a['has_token']) {
            continue;
        }
        $until = (string) $a['token_until'];
        if ($a['last_result'] !== '' && !str_starts_with((string) $a['last_result'], 'ok')) {
            $out[] = ceka_item('ban:spojeni:' . $a['id'], 'Platby', 'Spojení s bankou nefunguje', 1, 'Web nestáhl pohyby z účtu ' . $a['name'] . '.', '/admin/banka', (string) $a['last_result'], $today);
        } elseif (valid_date($until) && $until <= ap_add_days($today, FIO_WARN_DAYS)) {
            $out[] = ap_item('ban:token:' . $a['id'], 'Platby', 'Prodloužit přístup k bance', 'Token k účtu ' . $a['name'] . ' brzy přestane platit. Prodlužte ho v bankovnictví a zapište nové datum.', $until, '/admin/banka', $until, $today);
        }
    }
    return $out;
}
/** Katastr a insolvenční rejstřík: změny a nálezy, na které výbor nereagoval. */
function ap_src_registers(string $today): array
{
    if (!function_exists('rej_visible')) {
        return [];
    }
    rej_ready();
    $out = [];
    if (rej_visible('katastr') && ($r = one("SELECT COUNT(*) n, MAX(id) last FROM rej_katastr_changes WHERE status = 'new'")) && (int) $r['n']) {
        $out[] = ceka_item('rej:katastr', 'Katastr', 'Změna v katastru k vyřízení', (int) $r['n'], 'Údaje v katastru se liší od evidence jednotek.', '/admin/rejstriky/katastr', (string) $r['last'], $today);
    }
    if (rej_visible('insolvence')) {
        $hits = array_filter((array) json_decode(setting('isir_results'), true), fn($x) => !empty($x['found']));
        $persons = array_filter(all('SELECT id, isir_found FROM rej_persons'), fn($p) => (array) json_decode((string) $p['isir_found'], true) !== []);
        if ($n = count($hits) + count($persons)) {
            $out[] = ceka_item('rej:insolvence', 'Rejstříky', 'Insolvence vlastníka', $n, 'Ověřte, zda má společenství pohledávku, kterou je třeba přihlásit.', '/admin/insolvence', md5(json_encode([array_keys($hits), array_column($persons, 'id')])), $today);
        }
    }
    return $out;
}
/** Správa webu: předplatné, žádost správcovské firmy, legislativní novinky, nahlášené inzeráty, neodeslané naplánované zprávy. */
function ap_src_web(string $today): array
{
    $out = [];
    $b = $GLOBALS['BILLING'] ?? null;
    if ($b && shop_shown() && ($b['mode'] === 'grace' || ($b['mode'] === 'trial' && $b['days'] <= 7) || ($b['mode'] === 'paid' && $b['days'] <= 14))) {   // stejné meze jako žlutý pruh (layout.php)
        $out[] = ap_item('web:predplatne', 'Předplatné', $b['mode'] === 'grace' ? 'Předplatné skončilo' : ($b['mode'] === 'trial' ? 'Zkušební doba končí' : 'Předplatné končí'),
            'Bez platby web přejde do edice Zdarma.', (string) $b['until'], '/admin/predplatne', $b['mode'] . $b['until'], $today, [], 'week');
    }
    if (function_exists('plan_managed') && plan_managed() && ($t = plan_tenant()) && (int) ($t['partner_id'] ?? 0) && ($t['partner_status'] ?? '') === 'pending') {
        $out[] = ceka_item('web:spravce', 'Správce domu', 'Správcovská firma žádá o přístup', 1, 'Schvalte ho, nebo odmítněte.', '/admin/spravce-domu', (string) $t['partner_id'], $today);
    }
    if (function_exists('law_open_for_house') && ($law = law_open_for_house())) {
        $out[] = ceka_item('web:legislativa', 'Legislativa', 'Nová povinnost nebo změna zákona', count($law), 'Přečtěte si, co se mění, a označte, zda se to domu týká.', '/admin/novinky-legislativa', (string) max(array_column($law, 'id')), $today);
    }
    if ($n = moder_open_count()) {
        $out[] = ceka_item('web:nahlaseni', 'Nahlášený obsah', 'Nahlášený nevhodný obsah', $n, 'Někdo z domu upozornil na příspěvek nebo zprávy. Podívejte se do 24 hodin.', '/admin/nahlaseni', (string) val("SELECT MAX(id) FROM content_reports WHERE resolved_at = ''"), $today);
    }
    if (function_exists('listing_enabled') && listing_enabled()) {
        listing_ready();
        if ($n = (int) val('SELECT COUNT(DISTINCT listing_id) FROM listing_reports')) {
            $out[] = ceka_item('web:inzeraty', 'Inzeráty', 'Nahlášený inzerát', $n, 'Někdo upozornil na závadný obsah. Zkontrolujte ho.', '/admin/inzeraty', (string) val('SELECT MAX(id) FROM listing_reports'), $today);
        }
    }
    if (function_exists('sched_list')) {
        sched_ready();
        if ($n = (int) val("SELECT COUNT(*) FROM sched_items WHERE status = 'failed' AND done_at >= ?", [ap_add_days($today, -14)])) {
            $out[] = ceka_item('web:naplanovano', 'E-maily', 'Naplánovaná zpráva neodešla', $n, 'Podívejte se proč a pošlete ji znovu.', '/admin/naplanovano', (string) val("SELECT MAX(id) FROM sched_items WHERE status = 'failed'"), $today);
        }
    }
    return $out;
}
const CEKA_SOURCES = ['ap_src_new_tickets', 'ap_src_people', 'ap_src_readings', 'ap_src_bank', 'ap_src_registers', 'ap_src_web', 'ap_src_repairs', 'ap_src_souhlas'];

/** Počet čekajících věcí podle adresy stránky (bez kotvy a parametrů): ['/admin/kontakty' => 1, …]. */
function ceka_by_path(array $items): array
{
    $n = [];
    foreach ($items as $it) {
        $p = (string) preg_replace('/[?#].*$/', '', (string) $it['href']);
        $n[$p] = ($n[$p] ?? 0) + 1;
    }
    return $n;
}
/** Rozpočítá počty na položky menu: podstránka patří k nejdelší shodné adrese (/admin/vydaje/5 → /admin/vydaje). */
function ceka_for_menu(array $byPath, array $hrefs): array
{
    $out = [];
    foreach ($byPath as $path => $n) {
        $best = '';
        foreach ($hrefs as $h) {
            if ($h !== '/' && $h !== '/admin' && ($path === $h || str_starts_with($path, $h . '/')) && strlen($h) > strlen($best)) {
                $best = $h;
            }
        }
        // Insolvence nemá v menu vlastní položku, otevírá se z Katastru a rejstříků (layout.php).
        $best = $best === '' && $path === '/admin/insolvence' && in_array('/admin/rejstriky', $hrefs, true) ? '/admin/rejstriky' : $best;
        if ($best !== '') {
            $out[$best] = ($out[$best] ?? 0) + $n;
        }
    }
    return $out;
}
/** Co čeká na obyvatele, podle adres. Hlášení, která řeší výbor, na obyvatele nečekají; zprávy a závady v bytě počítá layout. */
function ceka_resident(): array
{
    if (!function_exists('home_for_me')) {   // je v app/routes_public.php, šablona se může vypsat i bez tras
        return [];
    }
    try {
        return ceka_by_path(array_map(fn($r) => ['href' => $r[2]], array_filter(home_for_me(), fn($r) => !preg_match('~^/(zavady|byt|zpravy|muj-ucet)~', $r[2]))));
    } catch (Throwable $e) {
        error_log('SVJ web, čísla v menu: ' . $e->getMessage());
        return [];
    }
}
/** Číslo u položky menu. $class: 'nav-count' (počítač), 'app-n' (telefon). */
function ceka_badge(int $n, string $class = 'nav-count'): string
{
    return $n > 0 ? ' <b class="' . $class . '"><span>' . min($n, 99) . '</span><span class="sr-only"> čeká</span></b>' : '';
}
