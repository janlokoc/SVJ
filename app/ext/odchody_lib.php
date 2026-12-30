<?php
declare(strict_types=1);

/*
 * Proč lidé nedokončí registraci (konzole → Statistiky → Návštěvnost, 12/2026):
 * - „Nechcete to zakládat sami? Ozveme se“ – kontakt ze stránky registrace se uloží do Obchodu (leads) a přijde e-mailem,
 * - „Co Vás zastavilo?“ – anonymní důvod jedním kliknutím (a volitelně pár slov),
 * - počty chyb ve formuláři registrace a vstupů do ukázky (jen součty za den, bez cookies a IP).
 */

const SIGNUP_STOP_REASONS = ['divam' => 'Jen se dívám', 'vybor' => 'Musím se domluvit s výborem', 'nevim' => 'Nevím, co to obnáší', 'jine' => 'Něco jiného'];
/** Chyby ve formuláři registrace, které server pozná (prohlížeč sám hlídá jen povinná pole a formát). */
const SIGNUP_ERRORS = [
    'nazev' => 'Chybí název společenství', 'adresa-webu' => 'Adresa webu je obsazená nebo neplatná', 'ico' => 'Neplatné IČO',
    'ico-existuje' => 'Pro IČO už web existuje', 'jmeno-email' => 'Chybí jméno nebo platný e-mail', 'heslo' => 'Slabé heslo',
    'podminky' => 'Nesouhlas s podmínkami', 'limit' => 'Limit 3 weby za den z jedné adresy', 'robot' => 'Zachycený robot',
];
const SIGNUP_DEMO_ROLES = ['host' => 'jako návštěvník', 'resident' => 'jako obyvatel', 'tenant' => 'jako nájemník', 'admin' => 'jako výbor'];
/** Předpona počítadel ukázky. Dřívější „ukazka:“ počítal server i robotům a našim zkouškám, proto se do součtů nebere (návrh #62). */
const SIGNUP_DEMO_KIND = 'demo:';
/** Od kterého dne jsou čísla ukázky jen od lidí. */
const SIGNUP_DEMO_SINCE = '2026-12-30';
/** Průvodce shromážděním v ukázce: začátek a poslední krok. Do součtu vstupů se nepočítá (vstup už je započítaný). */
const SIGNUP_DEMO_TOUR = ['pruvodce' => 'začali průvodce shromážděním', 'pruvodce-konec' => 'došli až k zápisu'];
/**
 * Krok 1 registrace (návrh #57): kde lidé v „Najděte své SVJ“ končí. Jen součty za den (signup_stats „k1:…“),
 * bez hledaného textu a bez IČO. Otevření přijde s návštěvou (visit_beacon), hledání, náhled, výběr SVJ a odkaz pro výbor počítá server;
 * „Moje SVJ v rejstříku není“ a „Teď ne“ (jen rozbalí část stránky) pošle prohlížeč (POST /registrace/krok1 s CSRF).
 */
const SIGNUP_STEP1 = ['otevreni' => 'Otevřeli krok 1', 'hledani' => 'Odeslali hledání', 'nic' => 'Hledání bez výsledku', 'chyba' => 'Chyba nebo nedostupnost ARES',
    'nahled' => 'Viděli náhled svého domu', 'vyber' => 'Potvrdili svůj dům', 'rucne' => 'Moje SVJ v rejstříku není', 'ted-ne' => 'Teď ne', 'pro-vybor' => 'Pošlete mu odkaz na ukázku'];
/** Události kroku 1, které hlásí prohlížeč (ostatní pozná server sám). */
const SIGNUP_STEP1_BEACON = ['rucne', 'ted-ne'];
/** Nejvýš tolik kontaktů z formuláře za den (ochrana proti zaplavení Obchodu a e-mailu). */
const SIGNUP_LEADS_PER_DAY = 20;
/** Úzké nabídky měřené od prokliku po založený web: klíč (?nabidka=) => název ve statistikách. */
const SIGNUP_OFFERS = ['spotreba' => 'Měsíční informace o spotřebě: zařídíme to za Vás'];

function signup_stats_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec('CREATE TABLE IF NOT EXISTS signup_stats (day TEXT NOT NULL, kind TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, kind));
            CREATE TABLE IF NOT EXISTS signup_feedback (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT NOT NULL, reason TEXT NOT NULL, text TEXT NOT NULL DEFAULT \'\')');
        $done = true;
    }
}

/** Přičte jedničku k počítadlu (např. „chyba:heslo“, „demo:admin“, „proc:vybor“). Selhání nesmí shodit stránku. */
function signup_stat(string $kind, ?string $day = null): void
{
    try {
        signup_stats_schema();
        pq('INSERT INTO signup_stats (day, kind, n) VALUES (?,?,1) ON CONFLICT (day, kind) DO UPDATE SET n = n + 1', [$day ?? date('Y-m-d'), mb_substr($kind, 0, 40)]);
    } catch (Throwable $e) {
        error_log('SVJ web, statistika registrace: ' . $e->getMessage());
    }
}

/** Uloží anonymní důvod odchodu; vrací false u neznámého důvodu. Text se zkrátí a nijak nespojuje s návštěvníkem. */
function signup_feedback_save(string $reason, string $text = '', ?string $day = null): bool
{
    if (!isset(SIGNUP_STOP_REASONS[$reason])) {
        return false;
    }
    signup_stats_schema();
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    signup_stat('proc:' . $reason, $day);
    if ($text !== '') {
        pq('INSERT INTO signup_feedback (day, reason, text) VALUES (?,?,?)', [$day ?? date('Y-m-d'), $reason, mb_substr($text, 0, 300)]);
    }
    return true;
}

/** Hledání v ARES z kroku 1: vždy „hledání“, k tomu „bez výsledku“ nebo „chyba“ podle důvodu neúspěchu. Dotaz se neukládá. */
function signup_step1_ares(array $res): void
{
    signup_stat('k1:hledani');
    $reason = (string) ($res['reason'] ?? '');
    if (empty($res['ok']) && $reason === 'nenalezeno') {
        signup_stat('k1:nic');
    } elseif (empty($res['ok']) && in_array($reason, ['neodpovida', 'limit'], true)) {
        signup_stat('k1:chyba');
    }
}
/**
 * Náhled domu v kroku 1. $direct = člověk zadal rovnou IČO, hledání v ARES tedy neproběhlo a počítá se tady.
 * Dům, který už web má, náhled nemá (exists).
 */
function signup_step1_preview(array $preview, bool $direct, string $ua): void
{
    if ($ua === '' || preg_match(VISIT_BOTS, $ua)) {
        return;
    }
    if ($direct) {
        signup_step1_ares(['ok' => !empty($preview['ok']), 'reason' => !empty($preview['ok']) ? '' : 'nenalezeno']);
    }
    if (!empty($preview['ok']) && empty($preview['exists'])) {
        signup_stat('k1:nahled');
    }
}
/** Událost z prohlížeče: jen známé a jen od člověka (roboti a prázdný prohlížeč se nepočítají). */
function signup_step1_beacon(string $event, string $ua): bool
{
    if (!in_array($event, SIGNUP_STEP1_BEACON, true) || $ua === '' || preg_match(VISIT_BOTS, $ua)) {
        return false;
    }
    signup_stat('k1:' . $event);
    return true;
}

/** Je kontakt e-mail nebo telefon (aspoň 9 číslic)? Vrací upravený kontakt, nebo ''. */
function signup_contact_clean(string $contact): string
{
    $contact = trim($contact);
    if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return mb_substr($contact, 0, 120);
    }
    $digits = preg_replace('/\D/', '', $contact);
    return preg_match('/^\+?[\d\s()\/-]{9,20}$/', $contact) && strlen($digits) >= 9 && strlen($digits) <= 15 ? $contact : '';
}

/**
 * Kontakt z registrace „ozveme se“: uloží se do Obchodu (zdroj Web, stav Ozval se) a provozovateli přijde e-mail.
 * Vrací chybovou hlášku, nebo '' po uložení.
 */
function signup_lead_save(string $name, string $contact, string $house, string $note): string
{
    $contact = signup_contact_clean($contact);
    if ($contact === '') {
        return 'Napište prosím e-mail nebo telefon, ať se Vám můžeme ozvat.';
    }
    $today = date('Y-m-d');
    if ((int) pq("SELECT COUNT(*) FROM leads WHERE source = 'web' AND substr(created_at, 1, 10) = ?", [$today])->fetchColumn() >= SIGNUP_LEADS_PER_DAY) {
        return 'Formulář je teď přetížený. Napište nám prosím e-mailem' . (pset('contact_email') !== '' ? ' na ' . pset('contact_email') : '') . '.';
    }
    signup_leads_cleanup();
    $name = mb_substr(trim($name), 0, 80);
    $house = mb_substr(trim($house), 0, 120);
    $note = mb_substr(trim($note), 0, 500);
    $now = date('Y-m-d H:i:s');
    pq('INSERT INTO leads (house, contact, source, stage, tenant, note, demo_done, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [$house !== '' ? $house : '(neuvedeno)', trim($name . ' · ' . $contact, ' ·'), 'web', 'kontakt', '', 'Z formuláře v registraci „Ozveme se“' . ($note !== '' ? ': ' . $note : ''), 0, $now, $now]);
    signup_stat('kontakt');
    if (pset('contact_email') !== '') {
        try {
            platform_mail(pset('contact_email'), 'Nový kontakt z registrace: ' . ($house !== '' ? $house : $contact),
                "Někdo na stránce registrace nechal kontakt, ať se mu ozvete.\n\nJméno: " . ($name !== '' ? $name : '–') . "\nKontakt: " . $contact
                . "\nDům: " . ($house !== '' ? $house : '–') . "\nPoznámka: " . ($note !== '' ? $note : '–') . "\n\nKontakt je uložený v konzoli → Obchod a peníze → Prodej a kontakty.",
                filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : null);
        } catch (Throwable $e) {
            error_log('SVJ web, e-mail o kontaktu z registrace: ' . $e->getMessage());
        }
    }
    return '';
}

/** Kontakty z registrace, ze kterých nic nebylo (stav Ozval se / Nemá zájem), se po 2 letech mažou (zásady ochrany údajů). */
function signup_leads_cleanup(?string $now = null): void
{
    pq("DELETE FROM leads WHERE source = 'web' AND note LIKE 'Z formuláře v registraci%' AND stage IN ('kontakt', 'nezajem') AND created_at < ?",
        [date('Y-m-d H:i:s', strtotime(($now ?? 'now') . ' -2 years'))]);
}

/** Souhrn pro Statistiky: vstupy do ukázky, kontakty, důvody odchodu (s posledními texty) a chyby formuláře. */
function signup_stats_summary(int $days = 30): array
{
    signup_stats_schema();
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
    $n = [];
    foreach (pq('SELECT kind, SUM(n) AS n FROM signup_stats WHERE day >= ? GROUP BY kind', [$from]) as $r) {
        $n[$r['kind']] = (int) $r['n'];
    }
    $pick = function (string $prefix, array $labels) use ($n): array {
        $out = [];
        foreach ($labels as $k => $label) {
            if (!empty($n[$prefix . $k])) {
                $out[$k] = ['label' => $label, 'n' => $n[$prefix . $k]];
            }
        }
        uasort($out, fn($a, $b) => $b['n'] <=> $a['n']);
        return $out;
    };
    $demo = $pick(SIGNUP_DEMO_KIND, SIGNUP_DEMO_ROLES);
    return [
        'demo' => $demo, 'demo_tour' => $pick(SIGNUP_DEMO_KIND, SIGNUP_DEMO_TOUR), 'demo_since' => SIGNUP_DEMO_SINCE, 'demo_total' => array_sum(array_column($demo, 'n')),
        'leads' => $n['kontakt'] ?? 0,
        'previews' => $n['nahled'] ?? 0, 'preview_signups' => $n['nahled:registrace'] ?? 0, 'preview_demos' => $n['nahled:ukazka'] ?? 0,
        'offers' => array_map(fn($k, $label) => ['label' => $label, 'clicks' => $n['nabidka:' . $k . ':klik'] ?? 0, 'sites' => $n['nabidka:' . $k . ':web'] ?? 0], array_keys(SIGNUP_OFFERS), SIGNUP_OFFERS),
        'step1' => array_map(fn($k, $label) => ['key' => $k, 'label' => $label, 'n' => $n['k1:' . $k] ?? 0], array_keys(SIGNUP_STEP1), SIGNUP_STEP1),
        'reasons' => $pick('proc:', SIGNUP_STOP_REASONS),
        'errors' => $pick('chyba:', SIGNUP_ERRORS),
        'texts' => pq('SELECT day, reason, text FROM signup_feedback WHERE day >= ? ORDER BY id DESC LIMIT 20', [$from])->fetchAll(PDO::FETCH_ASSOC),
    ];
}

