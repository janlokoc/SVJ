<?php
declare(strict_types=1);

/*
 * Obchod (konzole → Obchod, 11/2026): cesta od prvního kontaktu k platbě, cíl „N cizích platících domů do data“,
 * zakládající domy (převod zdarma, zamčená cena Standardu) a doporučení výborů na úvodní stránce („Kdo za tím stojí“).
 *
 * „Známý“ dům = provozovatel ho zná osobně; do cíle se počítají jen cizí domy, protože ty ověřují, že se produkt
 * prodá i bez osobního vztahu. Kontakty (leads) jsou údaje provozovatele, leží jen v databázi platformy na serveru.
 */

const SALES_STAGES = ['kontakt' => 'Ozval se', 'ukazka' => 'Ukázka proběhla', 'registrace' => 'Založil web', 'zaplaceno' => 'Zaplatil', 'nezajem' => 'Nemá zájem'];
const SALES_SOURCES = ['skupina' => 'Facebooková skupina', 'forum' => 'Diskusní fórum', 'doporuceni' => 'Doporučení', 'web' => 'Web nebo vyhledávač', 'jine' => 'Jinak'];

function sales_goal(): int
{
    return pset_int('sales_goal', 1, 10000);
}
function sales_deadline(): string
{
    $d = pset('sales_deadline');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '2027-05-31';
}
function founding_slots(): int
{
    return pset_int('founding_slots', 0, 1000);
}
/** Kolik zakládajících míst je obsazeno (označené domy, i ty, které ještě nezaplatily). */
function founding_used(): int
{
    return (int) pq("SELECT COUNT(*) FROM tenants WHERE founding <> '' AND demo = 0")->fetchColumn();
}
/** Nabídka zakládajících domů je zapnutá a má volná místa. */
function founding_open(): bool
{
    return pset('founding_on') === '1' && founding_slots() > founding_used();
}
function founding_left(): int
{
    return max(0, founding_slots() - founding_used());
}
/**
 * Označí dům jako zakládající: zamkne dnešní cenu Standardu (bez přirážky za jednotky, ta se počítá dál podle velikosti).
 * Zrušení vrátí běžný ceník; už vystavené výzvy k platbě se nemění.
 */
function founding_set(string $slug, bool $on): bool
{
    $t = tenant_row($slug);
    if (!$t || !empty($t['demo'])) {
        return false;
    }
    if ($on && (string) $t['founding'] === '') {
        if (founding_used() >= founding_slots()) {
            return false;
        }
        pq('UPDATE tenants SET founding = ?, founding_std = ? WHERE slug = ?', [date('Y-m-d'), pset_int('price_standard', 0, 1000000), $slug]);
        platform_log('Zakládající dům', $slug . ' · Standard ' . pset_int('price_standard', 0, 1000000) . ' Kč natrvalo');
    } elseif (!$on && (string) $t['founding'] !== '') {
        pq("UPDATE tenants SET founding = '', founding_std = 0 WHERE slug = ?", [$slug]);
        platform_log('Zakládající dům zrušen', $slug);
    }
    return true;
}
/** Převod obsahu za Vás je od 12/2026 zdarma pro všechny edice (rozhodnutí provozovatele: web připravujeme zdarma každému). */
function migration_price(?array $t): int
{
    return 0;
}

/**
 * Převod obsahu za Vás je od 12/2026 jen pro zaplacené edice Standard a Premium (rozhodnutí provozovatele: čas na převody
 * patří platícím domům). Zkouška edice nestačí. Edice Zdarma si obsah převede sama s AI asistentem (Převod ze starého webu).
 * Web bez placení (domluvený s provozovatelem) a ukázka převod mají, web založený z dopisu výboru také (slibuje ho dopis, 29. 12. 2026).
 */
function migration_allowed(?array $t): bool
{
    if (!$t || empty($t['billing']) || !empty($t['demo'])) {
        return true;
    }
    return tenant_edition(['trial_ends' => '', 'trial_plan' => ''] + $t) !== 'free' || letter_origin((string) ($t['slug'] ?? ''));
}
/** Věta na stránce Převod ze starého webu (HTML): převod za Vás ve Standardu a Premium, v edici Zdarma sami s AI. */
function migration_offer_note(?array $t): string
{
    if (!shop_shown()) {
        return '';   // aplikace pro iPhone: bez nabídky edic
    }
    if (migration_allowed($t)) {
        return 'Netroufáte si? ' . (letter_origin((string) ($t['slug'] ?? '')) ? 'Převod za Vás uděláme zdarma.' : 'Ve Vaší edici převod za Vás uděláme v ceně.') . ' <a href="' . e(url('/admin/predplatne#prevod')) . '">Požádat o převod</a>';
    }
    return 'Převod za Vás děláme v zaplacených edicích Standard a Premium. V edici Zdarma si obsah převedete sami s AI asistentem, kterého už používáte (např. Claude nebo ChatGPT), podle postupu výše. U nás za to nic neplatíte. <a href="'
        . e(url('/admin/predplatne')) . '">Edice a předplatné</a>';
}
/** Web je oznámený sousedům (první hromadný e-mail) – stejné pravidlo jako u týdenního přehledu. */
function sales_tenant_launched(string $slug): bool
{
    if (!is_dir(tenant_storage($slug))) {
        return false;
    }
    try {
        $pdo = tenant_pdo($slug);
        if ((string) $pdo->query("SELECT value FROM settings WHERE `key` = 'digest_week'")->fetchColumn() !== '') {
            return true;
        }
        return (int) $pdo->query('SELECT COUNT(*) FROM mailings')->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}
/** Dům aspoň jednou zaplatil edici (skutečně připsaná platba; převod, doplňky a dárky se nepočítají). */
function sales_tenant_paid(string $slug): bool
{
    return (bool) pq("SELECT 1 FROM payments WHERE tenant = ? AND status = 'paid' AND kind = 'service' AND amount > 0 LIMIT 1", [$slug])->fetchColumn();
}

/** Domy (bez ukázek) s údaji pro obchod: název, založení, známý/cizí, zakládající, edice, oznámeno, zaplaceno. */
function sales_houses(): array
{
    $rows = [];
    $tenants = pq('SELECT * FROM tenants WHERE demo = 0 ORDER BY created_at DESC')->fetchAll();
    $facts = tenant_facts(array_column($tenants, 'slug'));
    $paid = array_flip(pq("SELECT DISTINCT tenant FROM payments WHERE status = 'paid' AND kind = 'service' AND amount > 0")->fetchAll(PDO::FETCH_COLUMN));
    foreach ($tenants as $t) {
        $rows[] = ['slug' => $t['slug'], 'name' => $t['name'], 'created_at' => (string) $t['created_at'], 'active' => (int) $t['active'], 'known' => (int) $t['known'],
            'founding' => (string) $t['founding'], 'edition' => billing_state($t)['edition'], 'launched' => !empty($facts[$t['slug']]['launched']), 'paid' => isset($paid[$t['slug']])];
    }
    return $rows;
}

/**
 * Cesta od kontaktu k platbě. Kontakty a ukázky z ručně zapsaných kontaktů, registrace, oznámení a platby z platformy.
 * Vrací ['cizi' => [krok => počet], 'znami' => [...], 'goal' => cíl, 'deadline' => datum, 'days' => zbývá dní].
 */
function sales_funnel(?array $houses = null, ?array $leads = null): array
{
    $houses ??= sales_houses();
    $leads ??= pq('SELECT * FROM leads')->fetchAll();
    $f = fn() => ['kontakt' => 0, 'ukazka' => 0, 'registrace' => 0, 'oznameno' => 0, 'zaplaceno' => 0];
    $out = ['cizi' => $f(), 'znami' => $f()];
    foreach ($leads as $l) {
        $out['cizi']['kontakt']++;
        if (!empty($l['demo_done']) || in_array($l['stage'], ['ukazka', 'registrace', 'zaplaceno'], true)) {
            $out['cizi']['ukazka']++;
        }
    }
    foreach ($houses as $h) {
        $k = $h['known'] ? 'znami' : 'cizi';
        $out[$k]['registrace']++;
        $out[$k]['oznameno'] += $h['launched'] ? 1 : 0;
        $out[$k]['zaplaceno'] += $h['paid'] ? 1 : 0;
    }
    $deadline = sales_deadline();
    $out['goal'] = sales_goal();
    $out['deadline'] = $deadline;
    $out['days'] = (int) floor((strtotime($deadline) - strtotime(date('Y-m-d'))) / 86400);
    return $out;
}

/** Uloží nový kontakt nebo změnu. Vrací chyby (prázdné = uloženo). */
function sales_lead_save(array $in, ?int $id = null): array
{
    $d = ['house' => trim((string) ($in['house'] ?? '')), 'contact' => trim((string) ($in['contact'] ?? '')), 'source' => (string) ($in['source'] ?? 'jine'),
        'stage' => (string) ($in['stage'] ?? 'kontakt'), 'tenant' => trim((string) ($in['tenant'] ?? '')), 'note' => trim((string) ($in['note'] ?? '')),
        'demo_done' => !empty($in['demo_done']) ? 1 : 0];
    $errors = [];
    if ($d['house'] === '') {
        $errors['house'] = 'Napište, o jaký dům jde (např. ulici a město).';
    }
    if (!isset(SALES_SOURCES[$d['source']])) {
        $d['source'] = 'jine';
    }
    if (!isset(SALES_STAGES[$d['stage']])) {
        $d['stage'] = 'kontakt';
    }
    if ($d['tenant'] !== '' && !tenant_row($d['tenant'])) {
        $errors['tenant'] = 'Web s touto adresou neexistuje.';
    }
    if (in_array($d['stage'], ['ukazka', 'registrace', 'zaplaceno'], true)) {
        $d['demo_done'] = 1;
    }
    foreach (['house' => 150, 'contact' => 200, 'note' => 2000] as $k => $max) {
        $d[$k] = mb_substr($d[$k], 0, $max);
    }
    if ($errors) {
        return $errors;
    }
    $now = date('Y-m-d H:i:s');
    if ($id) {
        pq('UPDATE leads SET house = ?, contact = ?, source = ?, stage = ?, tenant = ?, note = ?, demo_done = ?, updated_at = ? WHERE id = ?',
            [$d['house'], $d['contact'], $d['source'], $d['stage'], $d['tenant'], $d['note'], $d['demo_done'], $now, $id]);
    } else {
        pq('INSERT INTO leads (house, contact, source, stage, tenant, note, demo_done, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$d['house'], $d['contact'], $d['source'], $d['stage'], $d['tenant'], $d['note'], $d['demo_done'], $now, $now]);
    }
    return [];
}

/** Doporučení zobrazená na úvodní stránce (jen se zaznamenaným souhlasem). */
function testimonials_public(): array
{
    return pq("SELECT * FROM testimonials WHERE visible = 1 AND consent <> '' ORDER BY sort, id")->fetchAll();
}
/** Sekce „Kdo za tím stojí“ má co ukázat. */
function about_has_content(): bool
{
    return trim(pset('about_story')) !== '' || testimonials_public() !== [];
}
function testimonial_save(array $in, ?int $id = null): array
{
    $d = ['text' => trim((string) ($in['text'] ?? '')), 'who' => trim((string) ($in['who'] ?? '')), 'house' => trim((string) ($in['house'] ?? '')),
        'consent' => trim((string) ($in['consent'] ?? '')), 'visible' => !empty($in['visible']) ? 1 : 0, 'sort' => (int) ($in['sort'] ?? 0)];
    $errors = [];
    if ($d['text'] === '') {
        $errors['text'] = 'Doplňte text doporučení.';
    }
    if ($d['who'] === '') {
        $errors['who'] = 'Doplňte, kdo doporučení napsal (např. předseda výboru).';
    }
    if ($d['consent'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['consent'])) {
        $errors['consent'] = 'Datum souhlasu zadejte jako datum.';
    }
    if ($d['visible'] && $d['consent'] === '') {
        $errors['consent'] = 'Zveřejnit lze jen doporučení, ke kterému máte písemný souhlas – doplňte datum souhlasu.';
    }
    if ($errors) {
        return $errors;
    }
    $d['text'] = mb_substr($d['text'], 0, 600);
    $d['who'] = mb_substr($d['who'], 0, 120);
    $d['house'] = mb_substr($d['house'], 0, 120);
    if ($id) {
        pq('UPDATE testimonials SET text = ?, who = ?, house = ?, consent = ?, visible = ?, sort = ? WHERE id = ?', [$d['text'], $d['who'], $d['house'], $d['consent'], $d['visible'], $d['sort'], $id]);
    } else {
        pq('INSERT INTO testimonials (text, who, house, consent, visible, sort, created_at) VALUES (?,?,?,?,?,?,?)', [$d['text'], $d['who'], $d['house'], $d['consent'], $d['visible'], $d['sort'], date('Y-m-d H:i:s')]);
    }
    return [];
}

// ---------- Fotka provozovatele pro „Kdo za tím stojí“ (mimo webový kořen, vydává ji /kdo-za-tim-stoji/foto) ----------

const ABOUT_PHOTO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

function about_photo_dir(): string
{
    return ROOT_STORAGE . '/about';
}
/** Cesta k uložené fotce, nebo ''. */
function about_photo_file(): string
{
    foreach (ABOUT_PHOTO_TYPES as $ext) {
        $f = about_photo_dir() . '/photo.' . $ext;
        if (is_file($f)) {
            return $f;
        }
    }
    return '';
}
/** Uloží nahranou fotku (JPEG, PNG nebo WebP do 3 MB). Vrací chybu, nebo ''. $local = soubor z disku (testy), ne z formuláře. */
function about_photo_store(array $f, bool $local = false): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (!$local && !is_uploaded_file((string) $f['tmp_name']))) {
        return 'Fotku se nepodařilo nahrát.';
    }
    if ((int) $f['size'] > 3 * 1024 * 1024) {
        return 'Fotka je větší než 3 MB – zmenšete ji prosím.';
    }
    $info = @getimagesize((string) $f['tmp_name']);
    $ext = $info ? (ABOUT_PHOTO_TYPES[$info[2]] ?? '') : '';
    if ($ext === '') {
        return 'Nahrajte fotku ve formátu JPEG, PNG nebo WebP.';
    }
    $dir = about_photo_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    about_photo_delete();
    $target = $dir . '/photo.' . $ext;
    if (!($local ? copy((string) $f['tmp_name'], $target) : move_uploaded_file((string) $f['tmp_name'], $target))) {
        return 'Fotku se nepodařilo uložit.';
    }
    pset_save('about_photo_v', (string) time());
    return '';
}
function about_photo_delete(): void
{
    foreach (ABOUT_PHOTO_TYPES as $ext) {
        @unlink(about_photo_dir() . '/photo.' . $ext);
    }
}

// ---------- Doporučitelé: vlastní odkaz se slevou na první rok ----------
// Provozovatel v Obchodu přidá doporučitele (člověka, ne dům). Ten dostane odkaz spolecnyweb.cz/?od=KÓD; web založený
// přes odkaz dostane slevu na první roční platbu za edici (výchozí Standard 500 Kč, Premium 1 000 Kč bez DPH; welcome_grant()).
// Po kliknutí web ukáže, kdo doporučuje („Jméno na webu“, např. jen křestní jméno). Sleduje se: kliknutí, založené a zaplacené weby.

const PROMOTER_DISCOUNT = 300;
const PROMOTER_DISCOUNT_PREMIUM = 300;

/** Kód z příjmení (bez diakritiky, malými písmeny), při shodě s číslem: „kysucan“, „kysucan2“. */
function promoter_code_make(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    // Vlastní převod diakritiky (ascii_text): iconv//TRANSLIT na serveru podle locale písmena jako Č zahazoval („ervenka“).
    $base = preg_replace('/[^a-z0-9]+/', '', ascii_text((string) end($parts)));
    $base = substr($base !== '' ? $base : 'doporuceni', 0, 24);
    $code = $base;
    for ($i = 2; strlen($code) < 3 || pq('SELECT 1 FROM promoters WHERE code = ?', [$code])->fetchColumn(); $i++) {
        $code = $base . $i;
    }
    return $code;
}
function promoter_code_ok(string $code): bool
{
    return (bool) preg_match('/^[a-z0-9][a-z0-9-]{2,29}$/', $code);
}
/** Uloží doporučitele: [chyby]. Bez kódu se vytvoří z příjmení. */
function promoter_save(array $in, ?int $id = null): array
{
    $name = trim((string) ($in['name'] ?? ''));
    $code = strtolower(trim((string) ($in['code'] ?? '')));
    $discount = (int) ($in['discount'] ?? PROMOTER_DISCOUNT);
    $discountPrem = (int) ($in['discount_premium'] ?? PROMOTER_DISCOUNT_PREMIUM);
    $display = mb_substr(trim((string) ($in['display'] ?? '')), 0, 80);
    $err = [];
    if ($name === '' || mb_strlen($name) > 120) {
        $err[] = 'Zadejte jméno doporučitele.';
    }
    if ($code === '' && !$id) {
        $code = $name !== '' ? promoter_code_make($name) : '';
    }
    if ($code !== '' && !promoter_code_ok($code)) {
        $err[] = 'Kód smí obsahovat jen malá písmena bez diakritiky, číslice a pomlčku (3–30 znaků).';
    } elseif ($code !== '' && pq('SELECT 1 FROM promoters WHERE code = ? AND id <> ?', [$code, (int) $id])->fetchColumn()) {
        $err[] = 'Kód „' . $code . '“ už má jiný doporučitel.';
    }
    if ($discount < 0 || $discount > 100000 || $discountPrem < 0 || $discountPrem > 100000) {
        $err[] = 'Sleva musí být 0 až 100 000 Kč.';
    }
    if ($err) {
        return $err;
    }
    $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 500);
    if ($id) {
        pq('UPDATE promoters SET name = ?, code = COALESCE(NULLIF(?, \'\'), code), discount = ?, discount_premium = ?, display = ?, note = ?, active = ? WHERE id = ?',
            [$name, $code, $discount, $discountPrem, $display, $note, !empty($in['active']) ? 1 : 0, $id]);
    } else {
        pq('INSERT INTO promoters (name, code, discount, discount_premium, display, note, active, created_at) VALUES (?,?,?,?,?,?,1,?)', [$name, $code, $discount, $discountPrem, $display, $note, date('Y-m-d H:i:s')]);
    }
    return [];
}
/** Aktivní doporučitel podle kódu z odkazu, jinak null. */
function promoter_by_code(string $code): ?array
{
    $code = strtolower(trim($code));
    if (!promoter_code_ok($code)) {
        return null;
    }
    $p = pq('SELECT * FROM promoters WHERE code = ? AND active = 1', [$code])->fetch();
    return $p ?: null;
}
/** Jak se doporučitel ukáže na webu po kliknutí na odkaz („Jméno na webu“, jinak celé jméno). */
function promoter_display(array $p): string
{
    return trim((string) ($p['display'] ?? '')) !== '' ? trim((string) $p['display']) : (string) $p['name'];
}
function promoter_link(array $p): string
{
    return platform_url('/') . '?od=' . rawurlencode($p['code']);
}
/** Nový web přišel přes odkaz doporučitele: zapíše ho a dá mu slevu na první roční platbu podle edice. Jen jednou za web. */
function promoter_register(int $promoterId, string $slug): bool
{
    $p = pq('SELECT * FROM promoters WHERE id = ? AND active = 1', [$promoterId])->fetch();
    $t = tenant_row($slug);
    if (!$p || !$t || (int) ($t['promoter_id'] ?? 0) || !empty($t['demo'])) {
        return false;
    }
    pq('UPDATE tenants SET promoter_id = ?, promoter_discount = ? WHERE slug = ?', [$p['id'], (int) $p['discount'], $slug]);
    welcome_grant($slug, (int) $p['discount'], (int) ($p['discount_premium'] ?? 0), promoter_display($p));
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', function_exists('client_ip') ? client_ip() : '', 'Registrace přes odkaz doporučitele',
        $p['name'] . ' · ' . $slug . ' · sleva ' . welcome_text((int) $p['discount'], (int) ($p['discount_premium'] ?? 0))]);
    return true;
}
/** Kliknutí na odkaz (jednou za návštěvu, ne roboti). */
function promoter_click(array $p): void
{
    if (($_SESSION['promo']['id'] ?? 0) !== (int) $p['id'] && !preg_match('~bot|crawl|spider|preview~i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        pq('UPDATE promoters SET clicks = clicks + 1 WHERE id = ?', [$p['id']]);
    }
    $_SESSION['promo'] = ['id' => (int) $p['id'], 'name' => promoter_display($p), 'discount' => (int) $p['discount'], 'discount_premium' => (int) ($p['discount_premium'] ?? 0)];
}
/** Doporučitelé s výsledky: kliknutí, založené weby (s názvy) a kolik z nich už zaplatilo. */
function promoter_overview(): array
{
    $out = [];
    foreach (pq('SELECT * FROM promoters ORDER BY active DESC, name')->fetchAll() as $p) {
        $sites = pq('SELECT slug, name, created_at, promoter_discount, welcome_used FROM tenants WHERE promoter_id = ? ORDER BY created_at DESC', [$p['id']])->fetchAll();
        foreach ($sites as &$s) {
            $s['paid'] = sales_tenant_paid($s['slug']);
        }
        unset($s);
        $paid = array_filter($sites, fn($s) => $s['paid']);
        $out[] = $p + ['link' => promoter_link($p), 'sites' => $sites, 'registered' => count($sites), 'paid_count' => count($paid),
            'discount_used' => (int) pq("SELECT COALESCE(SUM(p.welcome), 0) FROM payments p JOIN tenants t ON t.slug = p.tenant WHERE t.promoter_id = ? AND p.status = 'paid'", [$p['id']])->fetchColumn()];
    }
    return $out;
}

