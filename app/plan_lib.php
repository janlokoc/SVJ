<?php
declare(strict_types=1);

// Edice služby (Zdarma, Standard, Premium): limity, funkce podle edice a zkoušení placených funkcí (PLAN_TRIAL_DAYS).
// Web mimo platformu a web „bez placení“ (domluvený s provozovatelem) nemá žádné omezení.

const EDITIONS = ['free' => 'Zdarma', 'standard' => 'Standard', 'premium' => 'Premium'];
const EDITION_RANK = ['free' => 0, 'standard' => 1, 'premium' => 2];
const PLAN_TRIAL_DAYS = 60;   // od 12/2026 (dřív 30): výbor se za měsíc nerozhodne, rozhoduje často až schůze

/** Limity edic: klíč => [název, jednotka]. Hodnoty jsou v Nastavení služby (lim_<edice>_<klíč>), 0 = bez omezení. */
const PLAN_LIMITS = [
    'admins' => ['Správci webu', ''],
    'polls' => ['Shromáždění a hlasování ročně', ''],   // shromáždění (jakákoli forma) a hlasování mimo zasedání dohromady, plan_used()
    'users' => ['Účty obyvatel', ''],
    'mails' => ['Hromadné e-maily měsíčně', ''],
    'storage' => ['Úložiště dokumentů', 'MB'],   // poslední: v ceníku i přehledech se ukazuje na konci
];
const PLAN_LIMIT_DEFAULTS = [
    'free' => ['admins' => 2, 'users' => 100, 'mails' => 150, 'storage' => 50, 'polls' => 3],
    'standard' => ['admins' => 3, 'users' => 200, 'mails' => 500, 'storage' => 100, 'polls' => 6],
    'premium' => ['admins' => 0, 'users' => 0, 'mails' => 0, 'storage' => 500, 'polls' => 0],
];

/**
 * Funkce, které nejsou v edici Zdarma: klíč => [nejnižší edice, název, popis, vzor adres, které k funkci patří].
 * Vzor bez adres (null) znamená, že se funkce hlídá jinde (šablony, jazyky).
 */
// AI funkce (pomocník, asistent, čtení dokumentů, zápis) jsou od 2027 ve všech edicích: edice se liší jen počtem použití v ceně,
// zbytek se platí z AI kreditů (app/ai_lib.php, ai_quota_error).
// Rozdělení edic od 12/2026 (rozhodnutí provozovatele): Zdarma = co výboru ukládá zákon (revize, úkoly, zápis ze shromáždění,
// vyúčtování služeb, dodavatelé, úplná záloha dat), Standard = pohodlí a každodenní používání, Premium = napojení na jiné systémy a peníze
// (API a MCP, účetnictví, platby, faktury). Služby placené z kreditu (AI, SMS, katastr, Bank iD…) jsou ve všech edicích.
const PLAN_FEATURES = [
    // Ankety jsou od 12/2026 ve všech edicích (i Zdarma) – rychlý dotaz na sousedy patří k základu webu domu.
    'platby' => ['premium', 'Platby na jednotku', 'Každý vlastník vidí své zálohy a nedoplatky, výbor posílá upomínky.', '~^/(admin/)?(platby|hospodareni)(/|$)~'],
    'push' => ['standard', 'Upozornění do telefonu', 'Nové aktuality, zprávy od výboru a sousedů, změny u závad a měsíční spotřeba přímo na displej telefonu – web přidaný na plochu funguje jako aplikace.', null],
    // Odečty měřidel jsou od 12/2026 v základu ve všech edicích (import souboru od odečtové firmy, měsíční spotřeba na webu,
    // měsíční upozornění a doklad o doručení – povinná informace o spotřebě od 2027). Klíč 'odecty' hlídá jen rozšíření ve Standardu.
    'odecty' => ['standard', 'Odečty měřidel – automaticky a s hlídáním', 'Automatický příjem dat od odečtové firmy, upozornění na neobvyklou spotřebu (únik vody) a samoodečty: obyvatelé sami hlásí stav ostatních měřidel. Import souboru, měsíční spotřeba pro obyvatele a měsíční upozornění jsou ve všech edicích.', '~^/admin/odecty/upozorneni(/|$)~'],
    'sdileni' => ['standard', 'Sdílení elektřiny ze střechy', 'Výbor nahraje data z portálu EDC a každý byt uvidí, kolik elektřiny ze solárních panelů dostal a kolik asi ušetřil.', '~^/admin/odecty/sdileni(/|$)~'],
    'rezervace' => ['standard', 'Rezervace', 'Rezervace společenské místnosti, sušárny nebo parkovacího místa.', '~^/(admin/)?(rezervace|prostory)(/|$)~'],
    // Převod ze starého webu (/admin/prevod: dočasný klíč jen pro zápis obsahu) je od 2027 ve všech edicích – doporučujeme ho místo placeného převodu.
    'api' => ['premium', 'API a napojení', 'Trvalé napojení dodavatelů (odečtová firma, účetní program, správce) a AI asistentů přes API a MCP. Převod obsahu ze starého webu je ve všech edicích.', '~^/admin/api(/|$)~'],
    'cinnosti' => ['standard', 'Práce dodavatelů s potvrzením QR', 'Pracovník kterékoli firmy (úklid, údržba, kotelna…) potvrdí hotovou práci načtením QR kódu na místě; chybějící potvrzení web ohlásí.', '~^/(admin/cinnosti|uklid)(/|$)~'],
    'klice' => ['standard', 'Klíče a čipy', 'Evidence, kdo má který klíč a čip.', '~^/admin/klice(/|$)~'],
    'schuze-vyboru' => ['standard', 'Schůze výboru', 'Program, pozvánka členům výboru e-mailem, účast, hlasování o usneseních a zápis k tisku.', '~^/admin/schuze-vyboru(/|$)~'],
    'sablony' => ['standard', 'Barvy webu a logo', 'Deset barevných variant webu a vlastní logo. Edice Zdarma má jednu barvu (Les) bez vlastního loga.', null],
    'jazyky' => ['standard', 'Jazykové verze', 'Web i ve slovenštině, angličtině, ukrajinštině a vietnamštině.', null],
    'uredni-posta' => ['standard', 'Úřední pošta', 'Zprávy z datové schránky a dopisy od úřadů pro celý výbor: přílohy na jednom místě, shrnutí od AI a hlídání lhůty pro odpověď.', '~^/admin/uredni-posta(/|$)~'],
    'smlouvy' => ['standard', 'Smlouvy a pojištění', 'Evidence smluv a pojištění s připomínkou výpovědní lhůty a konce smlouvy.', '~^/admin/smlouvy(/|$)~'],
    'opravy' => ['standard', 'Opravy a pojistné události', 'Oprava ze závady jedním tlačítkem: dodavatel, odhad a skutečná cena, stav, dotčené jednotky, nabídky a protokoly; postup velké opravy od odhadu po záruku: kdo rozhoduje, nabídky přečtené a srovnané pomocí AI, bod pro shromáždění, převzetí s vadami; pojistné události s plněním a spoluúčastí.', '~^/admin/opravy(/|$)~'],
    'plan-oprav' => ['standard', 'Plán oprav a fond oprav', 'Plánované opravy a výhled fondu oprav na 10–20 let s návrhem, o kolik zvýšit příspěvky.', '~^/(admin/)?plan-oprav(/|$)~'],
    // Doručení vyúčtování je ve všech edicích (zákonná povinnost), Premium je jen jeho výpočet (app/ext/rozuct_lib.php).
    'vyuctovani-vypocet' => ['premium', 'Výpočet ročního vyúčtování', 'Náklady domu web rozdělí mezi jednotky podle zákona, odečte zálohy, zkontroluje součty a každé jednotce vytvoří vyúčtování v PDF. Doručení a námitky jsou ve všech edicích.', '~^/admin/vyuctovani/\d+/vypocet(/|$)~'],
    'vydaje' => ['premium', 'Faktury a výdaje', 'Evidence přijatých faktur pro domy bez účetní: kategorie nákladů, schválení výborem, hlídání splatnosti, přehled za rok a účetní deník: web zařadí platby z banky a účetní dostane hotovou tabulku.', '~^/admin/vydaje(/|$)~'],
    // Účet s rolí „ucetni“ (app/ext/ucetni_lib.php): hlídá ho formulář uživatele; založené účty fungují dál i po změně edice.
    'ucet-ucetni' => ['premium', 'Účet pro účetní', 'Vlastní přihlášení pro Vaši účetní: platby, faktury, banka, účetní deník a vyúčtování. Zprávy, hlasování ani účty obyvatel nevidí.', null],
    'preplatky' => ['premium', 'Hlídač přeplatků', 'Ve fakturách a smlouvách najde zdražení proti loňsku, cenu vyšší než ve smlouvě a službu účtovanou dvakrát. Servis výtahu porovná s cenami jiných budov a připraví dopis dodavateli. Prvních 10 dokladů přečte AI zdarma, další z kreditu služeb.', '~^/admin/preplatky(/|$)~'],
    'stitky' => ['standard', 'Více šablon štítků na zvonky a schránky', 'Jmenovky do zvonkového tabla i na poštovní schránky v několika rozměrech – každý formát štítků jako vlastní šablona. Edice Zdarma má jednu šablonu.', null],   // Blok B: app/ext/stitky_lib.php
    'ucetnictvi-export' => ['premium', 'Export do účetnictví', 'Vlastníci, předpisy a platby jedním kliknutím do POHODY, Money S3, ABRA Flexi nebo CSV. Import jednotek z tabulky je ve všech edicích.', '~^/admin/ucetnictvi/export$~'],
    // Blok A – komunikace (app/ext/komunikace_lib.php, planovani_lib.php, textyemailu_lib.php)
    'skupiny' => ['standard', 'Skupiny příjemců', 'Zpráva jen jednomu vchodu, patru, výboru nebo vlastní skupině jednotek (např. garážím) – s počtem příjemců před odesláním.', '~^/admin/skupiny-prijemcu(/|$)~'],
    'planovani' => ['standard', 'Naplánované odeslání', 'Zpráva e-mailem nebo aktualita odejde v den a čas, který zvolíte; do té doby jde upravit nebo zrušit.', '~^/admin/naplanovano(/|$)~'],
    // Blok I – autopilot výboru (app/ext/autopilot_lib.php): přehled „Co je potřeba“ je ve všech edicích, akce pod /admin/autopilot/… ve Standardu.
    'autopilot' => ['standard', 'Autopilot výboru', 'Akce na klepnutí u přehledu „Co je potřeba“ (upomínka, e-mail dodavateli, svolání shromáždění), týdenní e-mail výboru, roční kalendář povinností a měsíční shrnutí pro vlastníky.', '~^/admin/autopilot/(?!rok$).~'],
    'sablony-emailu' => ['standard', 'Texty automatických e-mailů', 'Vlastní oslovení a závěr u pozvánky na web, upomínky, informace o spotřebě a pozvánky na shromáždění.', '~^/admin/texty-emailu(/|$)~'],
];

function plan_managed(): bool
{
    return function_exists('platform_enabled') && platform_enabled() && defined('TENANT') && TENANT !== '';
}
/** Řádek společenství z databáze platformy (jednou za požadavek). */
function plan_tenant(): ?array
{
    static $t = false;
    if ($t === false) {
        $t = plan_managed() ? tenant_row(TENANT) : null;
    }
    return $t;
}
/** Edice, kterou má web právě teď. Web bez placení a ukázkový web nemají omezení. */
function tenant_edition(?array $t): string
{
    if (!empty($t['demo'])) {
        // Ukázka: návštěvník si může přepnout, jak web vypadá v jednotlivých edicích (jen ve své relaci).
        $chosen = (string) ($_SESSION['demo_edition'] ?? '');
        return isset(EDITIONS[$chosen]) ? $chosen : 'premium';
    }
    if (!$t || empty($t['billing'])) {
        return 'premium';
    }
    $today = date('Y-m-d');
    $grace = date('Y-m-d', strtotime('-' . pset_int('grace_days', 0, 365) . ' day'));
    $paid = $t['paid_until'] !== '' && $t['paid_until'] >= $grace ? (isset(EDITIONS[$t['plan'] ?? '']) && $t['plan'] !== 'free' ? $t['plan'] : 'standard') : 'free';
    // Zkouška edice (Standard nebo Premium na PLAN_TRIAL_DAYS dní, jednou za web); starší weby se zkušební dobou mají Standard.
    $trial = $t['trial_ends'] !== '' && $t['trial_ends'] >= $today ? (in_array($t['trial_plan'] ?? '', ['standard', 'premium'], true) ? $t['trial_plan'] : 'standard') : 'free';
    return EDITION_RANK[$trial] > EDITION_RANK[$paid] ? $trial : $paid;
}
function plan_edition(): string
{
    return plan_managed() ? tenant_edition(plan_tenant()) : 'premium';
}
function plan_limit_of(string $edition, string $key): int
{
    return function_exists('pset_int') && plan_managed() ? pset_int('lim_' . $edition . '_' . $key, 0, 10000000) : 0;
}
/** Limit platný pro tento web; 0 = bez omezení. */
function plan_limit(string $key): int
{
    if (!plan_managed()) {
        return 0;
    }
    $limit = plan_limit_of(plan_edition(), $key);
    // K limitu úložiště se přičítají zaplacené balíčky navíc.
    // Zaplacené jednorázové hlasování přidá jedno hlasování nad limit (app/ext/pricing_lib.php).
    $limit += $key === 'polls' && $limit > 0 && function_exists('vote_extra_polls') ? vote_extra_polls(plan_tenant()) : 0;
    return $key === 'storage' && $limit > 0 ? $limit + storage_extra_mb(plan_tenant()) : $limit;
}
function plan_storage_mb(): float
{
    $bytes = 0;
    $dir = STORAGE_DIR . '/uploads';
    if (is_dir($dir)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            $bytes += $f->isFile() ? $f->getSize() : 0;
        }
    }
    return $bytes / 1048576;
}
/** Kolik z limitu je vyčerpáno. */
function plan_used(string $key): int
{
    return match ($key) {
        // Pracovníci správcovské firmy (partnera) se do limitu správců nepočítají.
        'admins' => max(0, (int) one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin' AND active = 1")['n'] - (($pids = partner_tenant_user_ids()) ? (int) one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin' AND active = 1 AND id IN (" . implode(',', $pids) . ')')['n'] : 0)),
        'users' => (int) one('SELECT COUNT(*) AS n FROM users WHERE active = 1')['n'],
        'mails' => (int) one('SELECT COALESCE(SUM(sent_count), 0) AS n FROM mailings WHERE sent_at >= ?', [date('Y-m-01 00:00:00')])['n'],
        'storage' => (int) ceil(plan_storage_mb()),
        'ai' => function_exists('ai_used') ? ai_used() : 0,
        'polls' => plan_used_meetings(),
        default => 0,
    };
}
/**
 * Limit „Shromáždění a hlasování ročně“ (rozhodnutí provozovatele 12/2026): shromáždění v kalendářním roce v jakékoli formě
 * (prezenční, online, hybridní) a hlasování mimo zasedání se sčítají. Hlasování navázané na shromáždění je jeho součástí
 * a samostatně se nepočítá; náhradní shromáždění (§ 1207 odst. 2) také ne – patří k původnímu.
 */
function plan_used_meetings(): int
{
    $year = date('Y');
    $assemblies = 0;
    if (function_exists('assembly_ready')) {
        assembly_ready();
        $assemblies = (int) val("SELECT COUNT(*) FROM events WHERE kind = 'shromazdeni' AND substr(event_date, 1, 4) = ?"
            . ' AND id NOT IN (SELECT event_id FROM meeting_meta WHERE substitute_of > 0)', [$year]);
    }
    $polls = (int) val(function_exists('assembly_ready')
        ? "SELECT COUNT(*) FROM polls WHERE opens_at >= ? AND (event_id IS NULL OR event_id NOT IN (SELECT id FROM events WHERE kind = 'shromazdeni'))"
        : 'SELECT COUNT(*) FROM polls WHERE opens_at >= ?', [$year . '-01-01']);
    return $assemblies + $polls;
}
/** Hláška, pokud by přidání $add kusů překročilo limit; jinak null. */
function plan_limit_error(string $key, int $add = 1): ?string
{
    $limit = plan_limit($key);
    if ($limit === 0 || plan_used($key) + $add <= $limit) {
        return null;
    }
    $what = match ($key) {
        'admins' => 'správců webu',
        'users' => 'účtů',
        'mails' => 'hromadných e-mailů za měsíc',
        'storage' => 'MB dokumentů',
        'polls' => 'shromáždění a hlasování za rok',
        default => 'použití',
    };
    if (function_exists('obor') && obor() !== '') {   // jiný obor než SVJ nemá ceník ani vyšší edici: říct jen limit a na koho se obrátit
        return 'Web má limit ' . number_format($limit, 0, ',', "\u{a0}") . ' ' . $what . ' (využito ' . number_format(plan_used($key), 0, ',', "\u{a0}") . '). Nic se nemaže.' . (pset('contact_email') !== '' ? ' Potřebujete víc? Napište na ' . pset('contact_email') . '.' : '');
    }
    $next = plan_edition() === 'free' ? 'Standard' : 'Premium';
    if ($key === 'storage') {
        return 'Úložiště je plné: využito ' . number_format(plan_used($key), 0, ',', "\u{a0}") . ' z ' . number_format($limit, 0, ',', "\u{a0}") . ' MB. Nic se nemaže a web běží dál – místo uvolníte smazáním starých souborů' . (shop_shown() ? ', nebo si v části Předplatné přikoupíte úložiště navíc či přejdete na vyšší edici.' : '.');
    }
    return 'Edice ' . EDITIONS[plan_edition()] . ' má limit ' . number_format($limit, 0, ',', "\u{a0}") . ' ' . $what . ' (využito ' . number_format(plan_used($key), 0, ',', "\u{a0}")
        . '). Nic se nemaže a web běží dál' . (shop_shown() ? ' – pro vyšší limit přejděte v části Předplatné na edici ' . $next . '.' : '.');
}

/**
 * Funkce přesunuté ze Standardu do Premium: klíč => den přesunu. Web, který si Standard zaplatil před tímto dnem,
 * je má dál až do konce tehdy zaplaceného období.
 */
const PLAN_MOVED = ['platby' => '2026-11-22', 'api' => '2026-12-15', 'ucetnictvi-export' => '2026-12-15'];   // rezervace (2027) a jazyky (12/2026) jsou zpět ve Standardu
function plan_kept(string $feature): bool
{
    static $paid = null;
    if (!isset(PLAN_MOVED[$feature]) || plan_edition() !== 'standard') {
        return false;
    }
    if ($paid === null) {
        $paid = (string) pq("SELECT MIN(paid_at) FROM payments WHERE tenant = ? AND kind = 'service' AND status = 'paid' AND (item = 'standard' OR item = '') AND period_to >= ?", [TENANT, date('Y-m-d')])->fetchColumn();
    }
    return $paid !== '' && substr($paid, 0, 10) < PLAN_MOVED[$feature];
}
/**
 * AI v ceně edice se od ceníku 2027 snížila (Standard 30 → 15, Premium 300 → 50 použití měsíčně). Kdo edici zaplatil
 * před změnou, má staré použití v ceně až do konce zaplaceného období (obchodní podmínky: změna limitů až od dalšího období).
 */
const PLAN_AI_OLD = ['since' => '2026-12-01', 'standard' => 30, 'premium' => 300];
function plan_ai_kept(): int
{
    $ed = plan_edition();
    if (!plan_managed() || !isset(PLAN_AI_OLD[$ed])) {
        return 0;
    }
    $paid = db_once('plan_ai_kept:' . $ed . date('Y-m-d'), fn() => (string) pq("SELECT MIN(paid_at) FROM payments WHERE tenant = ? AND kind = 'service' AND status = 'paid' AND item = ? AND period_to >= ?", [TENANT, $ed, date('Y-m-d')])->fetchColumn());
    return $paid !== '' && substr($paid, 0, 10) < PLAN_AI_OLD['since'] ? PLAN_AI_OLD[$ed] : 0;
}
/** Zkoušení funkcí tohoto webu: klíč => ['started' => …, 'ends' => …]. */
function plan_trials(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        if (plan_managed()) {
            foreach (pq('SELECT feature, started, ends FROM feature_trials WHERE tenant = ?', [TENANT])->fetchAll() as $r) {
                $cache[$r['feature']] = $r;
            }
        }
    }
    return $cache;
}
/**
 * Stav placené funkce: 'on' (je v edici), 'trial' (běží zkouška), 'available' (jde vyzkoušet), 'expired' (zkouška skončila – jen pro čtení).
 */
function plan_state(string $feature): string
{
    if (!isset(PLAN_FEATURES[$feature]) || !plan_managed() || EDITION_RANK[plan_edition()] >= EDITION_RANK[PLAN_FEATURES[$feature][0]] || plan_kept($feature)) {
        return 'on';
    }
    $trial = plan_trials()[$feature] ?? null;
    if (!$trial) {
        return 'available';
    }
    return $trial['ends'] >= date('Y-m-d') ? 'trial' : 'expired';
}
function plan_has(string $feature): bool
{
    return in_array(plan_state($feature), ['on', 'trial'], true);
}
/** Spustí zkoušku funkce; každou jde vyzkoušet jednou. */
function plan_trial_start(string $feature): bool
{
    if (plan_state($feature) !== 'available') {
        return false;
    }
    pq('INSERT INTO feature_trials (tenant, feature, started, ends) VALUES (?,?,?,?)', [TENANT, $feature, date('Y-m-d'), date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day'))]);
    plan_trials(true);
    return true;
}
/** Funkce, ke které adresa patří (nebo null). */
function plan_feature_for(string $path): ?string
{
    foreach (PLAN_FEATURES as $key => $f) {
        if ($f[3] !== null && preg_match($f[3], $path)) {
            return $key;
        }
    }
    return null;
}
/** Cena edice za rok (bez DPH). Platí se jen ročně. $size = společenství nebo počet jednotek: nad paušál se přičte přirážka za jednotku (app/ext/pricing_lib.php). */
function edition_price(string $edition, array|int|null $size = null): int
{
    $base = $edition === 'free' ? 0 : pset_int('price_' . $edition, 0, 1000000);
    // Zakládající dům (app/sales_lib.php, nabídka ukončena 2027) má cenu Standardu zamčenou ze dne, kdy se jím stal – ale nikdy
    // nezaplatí víc než běžný ceník (po zlevnění 2027 platí nižší, běžná cena).
    if ($edition === 'standard' && is_array($size) && (int) ($size['founding_std'] ?? 0) > 0) {
        $base = min($base, (int) $size['founding_std']);
    }
    return $base && $size !== null && function_exists('edition_surcharge') ? $base + edition_surcharge($edition, is_array($size) ? tenant_unit_count($size) : $size) : $base;
}

// ---------- Beta program: nové funkce nejdřív pro edici Premium ----------

/**
 * Funkce, které provozovatel spouští postupně: klíč => [název, adresa v administraci, starý přepínač (zapnuto = spuštěno)].
 * Stav nastavuje konzole (Nastavení služby → Nové funkce): off = vypnuto, beta = jen edice Premium se štítkem Beta, on = spuštěno.
 */
const BETA_FEATURES = [
    'insolvence' => ['Hlídání insolvencí vlastníků', '/admin/insolvence', 'isir_enabled'],
    'sms' => ['SMS zprávy vlastníkům', '/admin/sms', ''],   // Modul C: placené SMS přes bránu (GoSMS/BulkGate), kredit v konzoli /sms
    'shromazdeni-online' => ['Shromáždění online', '/admin/shromazdeni-online', ''],
    'katastr' => ['Sledování změn v katastru (WSDP ČÚZK, placené)', '/admin/rejstriky/katastr', ''],
    'exekuce' => ['Lustrace v Centrální evidenci exekucí (placené)', '/admin/rejstriky/exekuce', ''],
    'sso' => ['Přihlášení přes Google', '/muj-ucet#sso', ''],
    'bankid' => ['Hlasování s ověřením přes Bank iD (per rollam)', '/admin/hlasovani', ''],
    'dopisy' => ['Dopisy poštou vlastníkům bez e-mailu', '/admin/dopisy', '', 'off'],   // DopisOnline České pošty, placené z kreditu
    // 4. položka = výchozí stav, dokud ho provozovatel v konzoli nezmění (jinak vypnuto).
    'ai-faktury' => ['AI vytěžování faktur (Výdaje)', '/admin/vydaje/nova', '', 'beta'],
    // Domu začne fungovat, až začne platit oznámená změna smlouvy o zpracování (beta_ready → dpaz_active); deník sám funguje i bez AI.
    'ai-denik' => ['AI návrh druhu plateb (Účetní deník)', '/admin/vydaje/denik', '', 'beta'],
];
const BETA_STAGES = ['off' => 'vypnuto', 'beta' => 'beta – jen Premium', 'on' => 'spuštěno'];

function beta_stage(string $key): string
{
    if (!isset(BETA_FEATURES[$key]) || !function_exists('pset') || !function_exists('platform_enabled') || !platform_enabled()) {
        return 'on';   // samostatná instalace bez platformy: vše zapnuté
    }
    $s = pset('beta_' . $key);
    if (isset(BETA_STAGES[$s])) {
        return $s;
    }
    $legacy = BETA_FEATURES[$key][2];
    return $legacy !== '' && pset($legacy) === '1' ? 'on' : (BETA_FEATURES[$key][3] ?? 'off');
}
/** Edice Premium (nebo web mimo předplatné). */
function beta_premium(): bool
{
    return !function_exists('plan_managed') || !plan_managed() || EDITION_RANK[plan_edition()] >= EDITION_RANK['premium'];
}
/**
 * Má funkce vše, co ke svému běhu potřebuje od provozovatele (smlouva a přístupy k bráně nebo registru v config.php)?
 * Bez toho by ji dům „vyzkoušel“ a nefungovala by – proto zůstává mezi připravovanými funkcemi (11/2026).
 * Funkce bez cizí služby (hlídání insolvencí z veřejného ISIR, online shromáždění) jsou připravené vždy.
 */
function beta_ready(string $key): bool
{
    if (!empty($GLOBALS['BETA_READY_ALL'])) {
        return true;   // jen unit testy: chování funkcí se zkouší bez přístupů k cizím službám
    }
    return match ($key) {
        'sms' => function_exists('sms_gateway_ready') && function_exists('sms_provider_name') && sms_gateway_ready() && (sms_provider_name() !== 'log' || is_staging()),
        'katastr' => function_exists('rej_katastr_configured') && rej_katastr_configured(),
        'exekuce' => function_exists('rej_cee_configured') && rej_cee_configured(),
        'sso' => function_exists('sso_configured') && sso_configured() !== [],
        'bankid' => function_exists('bankid_config') && bankid_config() !== null,
        'dopisy' => function_exists('dopis_service_ready') && dopis_service_ready() && souhlas_posta_active(),   // dům musí mít poštu ve smlouvě
        'ai-denik' => function_exists('dpaz_active') && dpaz_active(),
        default => true,
    };
}
/**
 * Služby z kreditu, které ceník smí slíbit (12/2026): AI a překlad vždy, SMS a kontrola katastru jen když je provozovatel
 * spustil pro všechny (stav „spuštěno“) a mají přístupy ke službě – jinak jsou v ceníku jen v oddílu „Zvažujeme“.
 * $short = krátké názvy pro souhrn edic.
 */
function credit_services_live(bool $short = false): array
{
    $out = [$short ? 'AI' : 'AI pomocník a asistent', 'překlad oznámení'];
    foreach (['sms' => ['SMS', 'SMS'], 'katastr' => ['katastr', 'kontrola katastru'], 'dopisy' => ['dopisy', 'dopisy poštou']] as $key => [$s, $long]) {
        if (beta_stage($key) === 'on' && beta_ready($key)) {
            $out[] = $short ? $s : $long;
        }
    }
    return $out;
}
/** Vidí toto společenství funkci? Spuštěnou ano (o edici rozhoduje funkce sama), v betě jen Premium – a jen když je funkce připravená. */
function beta_visible(string $key): bool
{
    $s = beta_stage($key);
    return ($s === 'on' || ($s === 'beta' && beta_premium())) && beta_ready($key);
}
function beta_is(string $key): bool
{
    return beta_stage($key) === 'beta';
}
/** Štítek „ · beta“ k položce menu modulu: když pod její adresou běží funkce v betě, kterou tento web vidí. */
function beta_menu_tag(string $href): string
{
    foreach (BETA_FEATURES as $key => $f) {
        $path = explode('#', (string) $f[1])[0];
        if (($path === $href || str_starts_with($path, $href . '/')) && beta_is($key) && beta_visible($key)) {
            return ' · beta';
        }
    }
    return '';
}
