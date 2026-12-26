<?php
declare(strict_types=1);

/*
 * Modul G – ceny podle velikosti domu, edice Zdarma podle velikosti, jednorázové hlasování, ceny s DPH na veřejném webu
 * a ověření aplikací pro Android a iPhone (/.well-known/assetlinks.json a /.well-known/apple-app-site-association).
 *
 * Nastavení (konzole → Ceník a edice; compare_on, twa_* a ios_app_id v Nastavení služby → Web a vyhledávače; klíče v PLATFORM_DEFAULTS):
 *   price_flat_units    – do kolika jednotek platí paušál (výchozí 50)
 *   price_unit_standard – přirážka za každou další jednotku a rok v edici Standard (výchozí 20 Kč)
 *   price_unit_premium  – totéž v edici Premium (výchozí 40 Kč)
 *   free_max_units      – edice Zdarma jen pro domy do N jednotek (0 = bez omezení, dosavadní chování)
 *   price_vote          – cena jednorázového hlasování (0 = nenabízet)
 *   compare_on          – veřejná stránka /srovnani (0 = vypnuto, dokud ji provozovatel nezkontroluje)
 *   twa_package, twa_sha256 – aplikace pro Android: název balíčku a otisk(y) podpisového certifikátu
 *   ios_app_id          – aplikace pro iPhone: Team ID a identifikátor aplikace (TEAMID.cz.spolecnyweb.app)
 * Ceny jsou bez DPH. Už zaplacená období se nemění: nová cena platí pro nové výzvy k platbě.
 */

const VOTE_PASS_DAYS = 60;

// ---------- Velikost domu ----------

/** Počet jednotek domu (z databáze jeho webu). $reload načte znovu (po změně jednotek). */
function tenant_unit_count(array $t, bool $reload = false): int
{
    static $cache = [];
    $slug = (string) ($t['slug'] ?? '');
    if ($slug === '') {
        return 0;
    }
    if (!$reload && isset($cache[$slug])) {
        return $cache[$slug];
    }
    try {
        $n = is_dir(tenant_storage($slug)) ? (int) tenant_pdo($slug)->query('SELECT COUNT(*) FROM units')->fetchColumn() : 0;
    } catch (Throwable $e) {
        $n = 0;
    }
    return $cache[$slug] = $n;
}
/** Do kolika jednotek platí paušál. */
function price_flat_units(): int
{
    return pset_int('price_flat_units', 0, 100000);
}
/** Přirážka za jednu jednotku nad paušál a rok (bez DPH). */
function price_unit_extra(string $edition): int
{
    return in_array($edition, ['standard', 'premium'], true) ? pset_int('price_unit_' . $edition, 0, 100000) : 0;
}
/** Přirážka za velikost domu: (jednotky nad paušál) × cena za jednotku. */
function edition_surcharge(string $edition, int $units): int
{
    return max(0, $units - price_flat_units()) * price_unit_extra($edition);
}
/** Věta do ceníku: „do 50 jednotek paušál, nad to +20 Kč za jednotku a rok“ (prázdná, když přirážka není). */
function price_size_note(string $edition): string
{
    $per = price_unit_extra($edition);
    return $per > 0 ? 'do ' . price_flat_units() . ' jednotek paušál, nad to +' . money_czk($per) . ' za každou další jednotku a rok' : '';
}

// ---------- Edice Zdarma podle velikosti ----------

function free_max_units(): int
{
    return pset_int('free_max_units', 0, 100000);
}
/** Smí dům mít edici Zdarma? (0 = bez omezení) */
function free_size_allowed(array $t): bool
{
    $max = free_max_units();
    return $max === 0 || tenant_unit_count($t) <= $max;
}
/**
 * Dům nad hranicí edice Zdarma, který ještě nic neplatil ani nezkoušel, dostane jednou zkušební dobu edice Standard
 * (PLAN_TRIAL_DAYS dní). Potom platí, nebo zůstane v omezeném režimu s limity edice Zdarma. Vrací true, když zkoušku zapnul.
 */
function free_size_check(?array $t): bool
{
    if (!$t || empty($t['billing']) || !empty($t['demo']) || free_max_units() === 0 || (string) $t['trial_ends'] !== '' || (string) $t['paid_until'] !== '') {
        return false;
    }
    if (free_size_allowed($t)) {
        return false;
    }
    $ends = date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day'));
    pq("UPDATE tenants SET trial_ends = ? WHERE slug = ? AND trial_ends = '' AND paid_until = ''", [$ends, $t['slug']]);
    platform_log('Zkušební doba Standard pro velký dům', $t['slug'] . ' · ' . tenant_unit_count($t) . ' jednotek, edice Zdarma je do ' . free_max_units());
    return true;
}
/** Je dům v omezeném režimu (nad hranicí edice Zdarma, bez placené edice)? */
function free_size_limited(?array $t): bool
{
    return $t && !empty($t['billing']) && tenant_edition($t) === 'free' && !free_size_allowed($t);
}

// ---------- Ceny s DPH na veřejném ceníku ----------

/**
 * Dovětek k ceně na veřejném webu. Ceny se uvádějí jen bez DPH (rozhodnutí provozovatele 11/2026), proto u plátce nic;
 * neplátce DPH upozorní, že cena je konečná.
 */
function price_vat_html(int $base): string
{
    if ($base <= 0 || vat_payer()) {
        return '';
    }
    return '<small class="vat-incl">konečná cena, nejsme plátci DPH</small>';
}
/** Cena s DPH jako číslo (neplátce = stejná). */
function price_gross(int $base): float
{
    return vat_payer() ? vat_split($base, vat_rate_now())['total'] : (float) $base;
}

// ---------- Jednorázové hlasování ----------

function vote_price(): int
{
    return pset_int('price_vote', 0, 1000000);
}
/** Nabízí se jednorázové hlasování? Jen webům bez předplatného (edice Zdarma) a když má cenu. */
function vote_offerable(?array $t): bool
{
    return $t && !empty($t['billing']) && empty($t['demo']) && vote_price() > 0 && tenant_edition($t) === 'free';
}
/** Otevřená objednávka jednorázového hlasování, nebo null. */
function vote_payment(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'vote' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}
/** Objedná jednorázové hlasování (výzva k platbě). Vrací platbu, nebo chybu jako text. */
function vote_order(array $t): array|string
{
    if (!vote_offerable($t)) {
        return 'Jednorázové hlasování se nabízí jen webům v edici Zdarma.';
    }
    if ($p = vote_payment($t)) {
        return $p;   // jedna objednávka najednou; čekající nebo nahlášená zůstává
    }
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item) VALUES (" . vat_rate_now() . ",?,?,0,?,'vote','1')", [$t['slug'], vote_price(), date('Y-m-d H:i:s')]);
    $id = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $id), $id]);
    return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch();
}
/** Potvrzení platby za jednorázové hlasování (volá billing_confirm): jedno hlasování navíc na VOTE_PASS_DAYS dní. */
function vote_confirm(array $p, string $by): ?array
{
    $t = tenant_row((string) $p['tenant']);
    if (!$t || !in_array($p['status'], ['pending', 'claimed'], true)) {
        return null;
    }
    $from = date('Y-m-d');
    $to = date('Y-m-d', strtotime('+' . (VOTE_PASS_DAYS - 1) . ' day'));
    $year = date('Y');
    $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
    pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
        [date('Y-m-d H:i:s'), $from, $to, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
    if ($t['owner_email'] !== '') {
        platform_mail($t['owner_email'], 'Jednorázové hlasování je zaplacené – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za jednorázové hlasování.\n"
            . 'Do ' . cz_date($to) . ' můžete na webu ' . $t['name'] . " vypsat jedno hlasování nad limit edice Zdarma: " . tenant_url($t, '/admin/hlasovani/nove')
            . "\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
    }
    return ['from' => $from, 'to' => $to];
}
/**
 * Koupí jednorázové hlasování z kreditu služeb (od 2027 místo výzvy k platbě): jedno hlasování nad limit edice Zdarma,
 * vypsat ho jde do VOTE_PASS_DAYS dní. Vrací null, nebo text chyby.
 */
function vote_buy(array $t, string $by = ''): ?string
{
    if (!vote_offerable($t)) {
        return 'Jednorázové hlasování se nabízí jen webům v edici Zdarma.';
    }
    $h = vote_price() * 100;
    if (!function_exists('credit_charge') || !credit_enough($t['slug'], $h)) {
        return shop_text('Na jednorázové hlasování (' . money_czk(vote_price()) . ') nestačí kredit služeb. Dobijte ho v části Kredit služeb.');
    }
    return credit_charge($t['slug'], $h, 'vote', 'Jednorázové hlasování – 1 hlasování nad limit edice Zdarma na ' . VOTE_PASS_DAYS . ' dní', 'vote:' . date('YmdHis'), 1, $by)
        ? null : 'Kredit služeb se nepodařilo použít. Zkuste to prosím znovu.';
}
/** Kolik hlasování navíc má web díky jednorázovým hlasováním, která ještě platí (z kreditu i dřívější zaplacené výzvy). */
function vote_extra_polls(?array $t): int
{
    if (!$t) {
        return 0;
    }
    $paid = (int) pq("SELECT COUNT(*) FROM payments WHERE tenant = ? AND kind = 'vote' AND status = 'paid' AND period_to >= ?", [$t['slug'], date('Y-m-d')])->fetchColumn();
    $credit = function_exists('credit_balance_h') ? (int) pq("SELECT COALESCE(SUM(qty), 0) FROM credit_ledger WHERE tenant = ? AND kind = 'vote' AND at >= ?",
        [$t['slug'], date('Y-m-d H:i:s', strtotime('-' . VOTE_PASS_DAYS . ' day'))])->fetchColumn() : 0;
    return $paid + max(0, $credit);
}
/** Text položky na faktuře. */
function vote_invoice_item(array $p): string
{
    return 'Jednorázové hlasování – jedno hlasování nad limit edice Zdarma na ' . VOTE_PASS_DAYS . ' dní';
}

// ---------- Aplikace pro Android (Trusted Web Activity) ----------

/** Otisky SHA-256 podpisového certifikátu z nastavení (víc otisků oddělte řádkem nebo čárkou); neplatné se vynechají. */
function twa_fingerprints(?string $raw = null): array
{
    $out = [];
    foreach (preg_split('/[\s,;]+/', strtoupper(trim($raw ?? pset('twa_sha256')))) as $f) {
        if (preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $f)) {
            $out[] = $f;
        } elseif (preg_match('/^[0-9A-F]{64}$/', $f)) {
            $out[] = implode(':', str_split($f, 2));   // otisk bez dvojteček
        }
    }
    return array_values(array_unique($out));
}
function twa_package_valid(string $package): bool
{
    return (bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/', $package) && strlen($package) <= 150;
}
/**
 * Obsah /.well-known/assetlinks.json (Digital Asset Links): aplikace z obchodu smí otevírat tento web na celou obrazovku.
 * Bez nastavené aplikace vrací null (adresa pak neexistuje). Dokumentace:
 * https://developer.android.com/training/app-links/verify-android-applinks a
 * https://developer.chrome.com/docs/android/trusted-web-activity/integration-guide (ověřeno 26. 12. 2026).
 * Vztah handle_all_urls stačí pro obojí: web bez lišty prohlížeče (TWA) i otevírání odkazů v aplikaci (App Links).
 * get_login_creds slouží jen ke sdílení hesel uložených ve Správci hesel Google mezi webem a nativním přihlášením;
 * aplikace se přihlašuje na webu v prohlížeči, takže ho nepotřebuje.
 */
function twa_assetlinks(): ?array
{
    $package = trim(pset('twa_package'));
    $prints = twa_fingerprints();
    if (!twa_package_valid($package) || !$prints) {
        return null;
    }
    return [['relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => $prints]]];
}
// ---------- Aplikace pro iPhone (Universal Links, sdílená hesla) ----------

/** Identifikátor aplikace u Applu: Team ID (10 znaků A–Z a 0–9), tečka a Bundle ID, např. ABCDE12345.cz.spolecnyweb.app. */
function aasa_app_id_valid(string $id): bool
{
    return strlen($id) <= 150 && preg_match('/^[A-Z0-9]{10}(\.[A-Za-z0-9-]+){2,}$/D', $id) === 1;
}
/**
 * Adresy, které aplikace pro iPhone neotevírá (zůstanou v prohlížeči): vzor cesty => proč. Platí pro web služby i weby domů:
 * soubor hlavní domény rozhoduje podle Applu o všech poddoménách zapsaných v aplikaci hvězdičkou (*.spolecnyweb.cz),
 * proto je obsah všude stejný a stránky služby se vylučují i tady. Vzor nesmí zakrýt žádnou běžnou stránku domu.
 */
const AASA_EXCLUDE = [
    '/sso/*' => 'Přihlášení přes Google, Microsoft a Apple se dokončuje tam, kde začalo.',
    '/prihlaseni/sso/*' => 'Přihlášení přes Google, Microsoft a Apple se dokončuje tam, kde začalo.',
    '/prihlaseni/predani/*' => 'Jednorázové předání přihlášení v prohlížeči.',
    '/podpora-vstup/*' => 'Jednorázový vstup z konzole provozovatele.',
    '/priprava-vstup/*' => 'Jednorázový vstup z konzole provozovatele.',
    '/spravce-vstup/*' => 'Jednorázový vstup z partnerského portálu.',
    '/bankid/*' => 'Návrat z Bank iD tam, kde ověření začalo.',
    '/admin/banka/api-navrat' => 'Návrat z banky tam, kde připojení účtu začalo.',
    '/oauth/*' => 'Připojení cizí aplikace.',
    '/api*' => 'Rozhraní pro programy a jeho popis.',
    '/mcp*' => 'Rozhraní pro programy.',
    '/*.ics' => 'Termíny a odběr kalendáře patří do Kalendáře.',
    '/assets/*' => 'Soubory vzhledu.',
    '/.well-known/*' => 'Technické soubory.',
    '/sprava*' => 'Konzole provozovatele.',
    '/partner*' => 'Partnerský portál.',
    '/kompas*' => 'Kompas je samostatná služba.',
    '/registrace*' => 'Založení webu domu.',
    '/cenik*' => 'Web služby.', '/podminky*' => 'Web služby.', '/pro-spravce*' => 'Web služby.', '/pruvodce*' => 'Web služby.',
    '/vzory*' => 'Web služby.', '/funkce*' => 'Web služby.', '/pripravujeme*' => 'Web služby.', '/napojeni*' => 'Web služby.',
    '/srovnani*' => 'Web služby.', '/doporuceni*' => 'Web služby.', '/novinky*' => 'Web služby.', '/jak-zacit*' => 'Web služby.',
    '/proc-my*' => 'Web služby.', '/umela-inteligence*' => 'Web služby.', '/mesicni-informace-o-spotrebe*' => 'Web služby.',
];
/**
 * Obsah /.well-known/apple-app-site-association: aplikace z App Store smí otevírat odkazy na web (z e-mailů i odjinud)
 * a nabízet k němu uložená hesla. Bez nastavené aplikace vrací null. Vyhrává první shoda, proto jsou výjimky před „/*“.
 * Dokumentace (ověřeno 26. 12. 2026): https://developer.apple.com/documentation/xcode/supporting-associated-domains,
 * https://developer.apple.com/documentation/bundleresources/applinks a
 * https://developer.apple.com/documentation/technotes/tn3155-debugging-universal-links (hvězdička a soubor hlavní domény).
 */
function aasa_content(): ?array
{
    $id = trim(pset('ios_app_id'));
    if (!aasa_app_id_valid($id)) {
        return null;
    }
    $components = [];
    foreach (array_keys(AASA_EXCLUDE) as $path) {
        $components[] = ['/' => $path, 'exclude' => true];
    }
    $components[] = ['/' => '/*'];
    return ['applinks' => ['details' => [['appIDs' => [$id], 'components' => $components]]], 'webcredentials' => ['apps' => [$id]]];
}

/** Ověřovací soubory aplikací: cesta => funkce s obsahem (null = nenastaveno, adresa neexistuje). */
const APP_ASSOCIATION_FILES = ['/.well-known/assetlinks.json' => 'twa_assetlinks', '/.well-known/apple-app-site-association' => 'aasa_content'];
/** Odpověď na ověřovací soubor: [stav, hlavičky, tělo], nebo null, když adresa ověřovacím souborem není. */
function app_association_response(string $method, string $path): ?array
{
    if (!isset(APP_ASSOCIATION_FILES[$path]) || !in_array($method, ['GET', 'HEAD'], true)) {
        return null;
    }
    $content = APP_ASSOCIATION_FILES[$path]();
    if ($content === null) {   // krátká mezipaměť: po vyplnění v konzoli se soubor objeví do pěti minut
        return [404, ['Content-Type: text/plain; charset=utf-8', 'Cache-Control: public, max-age=300', 'X-Content-Type-Options: nosniff'], "Not found\n"];
    }
    return [200, ['Content-Type: application/json', 'Cache-Control: public, max-age=3600', 'X-Content-Type-Options: nosniff', 'Access-Control-Allow-Origin: *'],
        (string) json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}
/**
 * Volá index.php hned po určení webu, před relací a všemi branami (první spuštění, povinná změna hesla, dům čekající na
 * potvrzení e-mailu): soubory stahují servery Googlu a Applu, nesmí přesměrovat ani založit cookie. Pozastavený dům se
 * sem nedostane – jeho web neběží.
 */
function app_association_send(string $method, string $path): void
{
    $r = app_association_response($method, $path);
    if ($r === null) {
        return;
    }
    http_response_code($r[0]);
    array_map('header', $r[1]);
    echo $r[2];
    exit;
}
/** Popis aplikace pro hlavní doménu služby (podklad pro Bubblewrap); weby domů mají vlastní /manifest.webmanifest. */
function platform_manifest(): array
{
    return ['id' => '/', 'name' => pset('service_name'), 'short_name' => mb_substr(pset('service_name'), 0, 12), 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'lang' => 'cs',
        'background_color' => '#ffffff', 'theme_color' => '#2f6b3f',
        'icons' => [['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']]];
}

// ---------- Nastavení služby: kontrola hodnot modulu ----------

/** Chyby v hodnotách modulu z Nastavení služby a Ceníku a edic (klíč => text; volá platform_settings_check()). */
function pricing_settings_errors(array $in): array
{
    $errors = [];
    foreach (['price_flat_units' => 'Paušál do počtu jednotek', 'price_unit_standard' => 'Přirážka za jednotku – Standard', 'price_unit_premium' => 'Přirážka za jednotku – Premium',
        'free_max_units' => 'Edice Zdarma do počtu jednotek', 'price_vote' => 'Cena jednorázového hlasování'] as $k => $label) {
        if (!ctype_digit((string) ($in[$k] ?? '')) || (int) $in[$k] > 100000) {
            $errors[$k] = $label . ': zadejte celé číslo (0–100 000).';
        }
    }
    $package = trim((string) ($in['twa_package'] ?? ''));
    if ($package !== '' && !twa_package_valid($package)) {
        $errors['twa_package'] = 'Aplikace pro Android: název balíčku má tvar např. cz.webprosvj.app.';
    }
    $raw = trim((string) ($in['twa_sha256'] ?? ''));
    if ($raw !== '' && count(twa_fingerprints($raw)) !== count(array_filter(preg_split('/[\s,;]+/', $raw)))) {
        $errors['twa_sha256'] = 'Aplikace pro Android: otisk certifikátu má tvar 32 dvojic šestnáctkových číslic oddělených dvojtečkou (SHA-256).';
    }
    $ios = trim((string) ($in['ios_app_id'] ?? ''));
    if ($ios !== '' && !aasa_app_id_valid($ios)) {
        $errors['ios_app_id'] = 'Aplikace pro iPhone: zadejte Team ID (10 velkých písmen a číslic), tečku a Bundle ID, např. ABCDE12345.cz.spolecnyweb.app.';
    }
    return $errors;
}
