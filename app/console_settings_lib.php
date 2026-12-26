<?php
declare(strict_types=1);

/*
 * Konzole provozovatele: Nastavení služby a Ceník a edice (12/2026, rozdělení dřívější jedné dlouhé stránky).
 * Obě stránky ukládají stejné klíče platform_settings jako dřív (pset/pset_save) – jen po částech: každá část má vlastní
 * formulář s tlačítkem Uložit a server uloží a zkontroluje jen klíče té části. Ostatní nastavení se nemění, takže
 * zaškrtávátko v jiné části se nemůže omylem vypnout a chyba v jiné části neblokuje uložení.
 *
 * Část: klíč => [stránka ('nastaveni' | 'cenik'), záložka, název části, klíče PLATFORM_DEFAULTS, zaškrtávátka, kde se zobrazuje].
 * Ceny služeb z kreditu (credit_console_fields, app/ext/credit_lib.php) nejsou v PLATFORM_DEFAULTS – ukládá je
 * credit_prices_save() v části „kredit“.
 */
const CONSOLE_SETTINGS_PARTS = [
    // ---- Nastavení služby (Provoz) ----
    'sluzba' => ['nastaveni', 'sluzba', 'Služba a registrace',
        ['service_name', 'signup_open', 'signup_daily_cap', 'demo_auto', 'demo_refresh_days', 'grace_days', 'delete_days'], ['signup_open', 'demo_auto'], ''],
    'provozovatel' => ['nastaveni', 'sluzba', 'Provozovatel',
        ['op_name', 'op_address', 'op_ico', 'op_dic', 'op_phone', 'op_register', 'hosting_note'], [], ''],
    'platby' => ['nastaveni', 'platby', 'Číslo účtu pro platby', ['account', 'recipient'], [], ''],
    'faktury' => ['nastaveni', 'platby', 'Faktury a DPH', ['vat_payer', 'vat_rate', 'invoice_due_days', 'invoice_note'], ['vat_payer'], ''],
    'kontakt' => ['nastaveni', 'emaily', 'Kontakt a e-maily', ['contact_email', 'mail_from', 'reports_mail'], [], ''],
    'ai-model' => ['nastaveni', 'ai', 'Výchozí model AI', ['ai_model'], [], ''],
    'ai-pojistky' => ['nastaveni', 'ai', 'Pojistky útraty za AI', ['ai_off', 'ai_op_cap'], ['ai_off'], ''],
    'vyhledavace' => ['nastaveni', 'web', 'Vyhledávače a měření dostupnosti',
        ['google_verification', 'seznam_verification', 'bing_verification', 'status_monitor_url'], [], ''],
    'srovnani' => ['nastaveni', 'web', 'Srovnání s konkurencí', ['compare_on'], ['compare_on'], ''],
    'aplikace' => ['nastaveni', 'web', 'Aplikace pro Android', ['twa_package', 'twa_sha256', 'app_play_url'], [], ''],
    'aplikace-ios' => ['nastaveni', 'web', 'Aplikace pro iPhone', ['ios_app_id', 'app_store_url'], [], ''],
    'podminky' => ['nastaveni', 'pravni', 'Obchodní podmínky', ['legal_checked', 'terms', 'dpa'], ['legal_checked'], ''],
    // ---- Ceník a edice (Obchod a peníze) ----
    'cena-edice' => ['cenik', 'edice', 'Ceny edic',
        ['price_standard', 'price_premium'], [],
        'Veřejný ceník /cenik (karty edic), Předplatné v administraci domu, výzvy k platbě a faktury.'],
    'cena-velikost' => ['cenik', 'edice', 'Cena podle velikosti domu',
        ['price_flat_units', 'price_unit_standard', 'price_unit_premium', 'free_max_units'], [],
        'Veřejný ceník /cenik (poznámka pod edicemi), Předplatné v administraci domu, výzvy k platbě a faktury (počet jednotek v den výzvy).'],
    'limity' => ['cenik', 'limity', 'Limity edic',
        ['lim_free_admins', 'lim_free_users', 'lim_free_mails', 'lim_free_storage', 'lim_free_polls',
            'lim_standard_admins', 'lim_standard_users', 'lim_standard_mails', 'lim_standard_storage', 'lim_standard_polls',
            'lim_premium_admins', 'lim_premium_users', 'lim_premium_mails', 'lim_premium_storage', 'lim_premium_polls'], [],
        'Veřejný ceník /cenik (srovnání edic), Předplatné v administraci domu (využití limitů); web podle nich hlídá, co jde přidat.'],
    'doplnky' => ['cenik', 'doplnky', 'Doplňky a práce navíc',
        ['storage_pack_mb', 'price_storage', 'price_vote', 'pricelist'], [],
        'Veřejný ceník /cenik (Doplňky a služby), Předplatné v administraci domu; jednorázové hlasování u formuláře nového hlasování. Úložiště se fakturuje zálohovou fakturou.'],
    'kredit' => ['cenik', 'kredit', 'Služby z kreditu', [], [],
        'Veřejný ceník /cenik (Služby z kreditu – jen spuštěné služby; platnost kreditu vždy), Kredit služeb v administraci domu (výpis pohybů), obrazovky SMS, katastru, lustrace a hlasování s Bank iD. Faktura se vystavuje za dobití kreditu, ne za jednotlivé služby.'],
    'ai-ceny' => ['cenik', 'ai', 'Ceny AI',
        ['ai_markup', 'ai_min_charge', 'ai_price_in', 'ai_price_out', 'ai_price_in_sonnet', 'ai_price_out_sonnet', 'ai_price_in_haiku', 'ai_price_out_haiku'], [],
        'Veřejný ceník /cenik (orientační cena AI za běžné použití), volba modelu v Nastavení webu domu, výpis kreditu domu (každé použití AI). Na faktuře se neobjevuje – AI se platí z kreditu.'],
    'doporuceni' => ['cenik', 'slevy', 'Program doporučení',
        ['referral_reward', 'referral_welcome'], [],
        'Veřejný ceník /cenik (Doporučte nás), stránka /doporuceni, Předplatné v administraci domu. Částka jde do kreditu služeb, faktura za edici se nemění.'],
    'partneri' => ['cenik', 'slevy', 'Množstevní sleva partnerů',
        ['partner_discounts'], [],
        'Stránka /pro-spravce, partnerský portál a společná faktura partnera (sleva ze součtu cen domů na faktuře).'],
];

/** Záložky stránek: stránka => [záložka => název]. Pořadí = pořadí záložek. */
const CONSOLE_SETTINGS_TABS = [
    'nastaveni' => ['sluzba' => 'Služba a provozovatel', 'platby' => 'Platby a faktury', 'emaily' => 'E-maily', 'ai' => 'AI',
        'web' => 'Web a vyhledávače', 'funkce' => 'Funkce a napojení', 'pravni' => 'Právní texty', 'zaloha' => 'Záloha nastavení'],
    'cenik' => ['edice' => 'Edice a velikost domu', 'limity' => 'Limity edic', 'doplnky' => 'Doplňky', 'kredit' => 'Služby z kreditu',
        'ai' => 'Ceny AI', 'slevy' => 'Doporučení a slevy'],
];

/**
 * Nastavení z PLATFORM_DEFAULTS, která na těchto dvou stránkách záměrně nejsou: klíč => kde jsou / proč.
 * Test hlídá, že každý klíč je buď v některé části, nebo tady (nic nesmí zmizet bez povšimnutí).
 */
const CONSOLE_SETTINGS_ELSEWHERE = [
    'period' => 'vždy „year“ (platí se ročně)',
    'referral_welcome_premium' => 'dřívější uvítací kredit pro Premium; ukládá se jen uložená hodnota (ceník ji čte)',
    'price_migration' => 'převod obsahu je od 12/2026 v ceně Standardu a Premium; hodnota zůstává',
    'price_domain' => 'vlastní doménu už nenabízíme; hodnota zůstává pro weby, které ji mají',
    'domain_dns' => 'vlastní doménu už nenabízíme; hodnota zůstává pro weby, které ji mají',
    'lim_free_ai' => 'dřívější limit AI (AI se od 11/2026 platí z kreditu)',
    'lim_standard_ai' => 'dřívější limit AI (AI se od 11/2026 platí z kreditu)',
    'lim_premium_ai' => 'dřívější limit AI (AI se od 11/2026 platí z kreditu)',
    'sales_goal' => 'Obchod → Prodej a kontakty (Cíl)',
    'sales_deadline' => 'Obchod → Prodej a kontakty (Cíl)',
    'founding_on' => 'nabídka zakládajících domů skončila; hodnota zůstává',
    'founding_slots' => 'Obchod → Prodej a kontakty (zakládající domy)',
    'about_name' => 'Obchod → Prodej a kontakty (Kdo za tím stojí)',
    'about_role' => 'Obchod → Prodej a kontakty (Kdo za tím stojí)',
    'about_story' => 'Obchod → Prodej a kontakty (Kdo za tím stojí)',
];

/** Části jedné stránky (pořadí podle CONSOLE_SETTINGS_PARTS). */
function console_settings_parts(string $page): array
{
    return array_filter(CONSOLE_SETTINGS_PARTS, fn($p) => $p[0] === $page);
}

/**
 * Kontrola a úprava hodnot (celá sada $in, např. z platform_settings_input()). Vrací [upravené $in, chyby klíč => text].
 * Chyby jsou podle klíče, aby šlo ukázat jen ty z ukládané části.
 */
function platform_settings_check(array $in): array
{
    $errors = [];
    $int = ['price_domain' => 'Cena vlastní domény', 'grace_days' => 'Lhůta po splatnosti', 'delete_days' => 'Lhůta pro smazání',
        'invoice_due_days' => 'Splatnost zálohové faktury', 'price_standard' => 'Cena edice Standard', 'price_premium' => 'Cena edice Premium',
        'vat_rate' => 'Sazba DPH', 'referral_reward' => 'Odměna za doporučení', 'referral_welcome' => 'Uvítací kredit pro doporučené společenství',
        'referral_welcome_premium' => 'Uvítací kredit (Premium)', 'storage_pack_mb' => 'Velikost balíčku úložiště', 'price_storage' => 'Cena balíčku úložiště',
        'demo_refresh_days' => 'Obnova ukázkového webu', 'signup_daily_cap' => 'Denní strop nových webů', 'ai_op_cap' => 'Měsíční strop AI', 'price_migration' => 'Cena převodu obsahu'];
    foreach (array_keys(PLATFORM_DEFAULTS) as $k) {
        if (str_starts_with($k, 'lim_')) {
            [, $ed, $lk] = explode('_', $k, 3);
            $int[$k] = 'Limit „' . (PLAN_LIMITS[$lk][0] ?? $lk) . '“ – ' . (EDITIONS[$ed] ?? $ed);
        }
    }
    foreach ($int as $k => $label) {
        if (!ctype_digit((string) ($in[$k] ?? '')) || (int) $in[$k] > 1000000) {
            $errors[$k] = $label . ': zadejte celé číslo.';
        }
    }
    foreach (['signup_open', 'demo_auto', 'vat_payer', 'legal_checked', 'compare_on', 'ai_off'] as $k) {
        $in[$k] = ($in[$k] ?? '0') === '1' ? '1' : '0';
    }
    if ($in['vat_payer'] === '1' && trim((string) $in['op_dic']) === '') {
        $errors['vat_payer'] = 'Plátce DPH musí mít vyplněné DIČ (Nastavení služby → Služba a provozovatel → Provozovatel).';
        $errors['op_dic'] = 'Plátce DPH musí mít vyplněné DIČ. Pokud plátcem nejste, zrušte nejdřív zaškrtnutí v části Faktury a DPH.';
    }
    // Výchozí poznámka „není plátcem“ u plátce nedává smysl.
    if ($in['vat_payer'] === '1' && $in['invoice_note'] === PLATFORM_DEFAULTS['invoice_note']) {
        $in['invoice_note'] = '';
    }
    $in['period'] = 'year';
    if (function_exists('pricing_settings_errors')) {   // ceny podle velikosti, hlasování, aplikace (app/ext/pricing_lib.php)
        $errors += pricing_settings_errors($in);
    }
    $errors += app_store_settings_errors($in);   // odkazy do obchodů (app/ext/aplikace_lib.php)
    $in['ai_markup'] = str_replace([' ', ','], ['', '.'], (string) ($in['ai_markup'] ?? '3'));
    if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $in['ai_markup']) || (float) $in['ai_markup'] < 1) {
        $errors['ai_markup'] = 'Přirážka k ceně AI: zadejte číslo 1 až 99 (např. 3).';
    }
    $in['ai_min_charge'] = str_replace([' ', ','], ['', '.'], (string) ($in['ai_min_charge'] ?? '0.2'));
    if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $in['ai_min_charge'])) {
        $errors['ai_min_charge'] = 'Nejnižší cena za použití AI: zadejte částku v Kč (např. 0,20; 0 = bez minima).';
    }
    foreach (['ai_price_in' => 'Nejpřesnější: cena vstupu', 'ai_price_out' => 'Nejpřesnější: cena výstupu', 'ai_price_in_sonnet' => 'Vyvážený: cena vstupu',
        'ai_price_out_sonnet' => 'Vyvážený: cena výstupu', 'ai_price_in_haiku' => 'Úsporný: cena vstupu', 'ai_price_out_haiku' => 'Úsporný: cena výstupu'] as $k => $label) {
        $in[$k] = str_replace([' ', ','], ['', '.'], (string) ($in[$k] ?? '0'));
        if (!preg_match('/^\d{1,6}(\.\d{1,4})?$/', $in[$k])) {
            $errors[$k] = $label . ': zadejte číslo (Kč za milion tokenů, např. 2,30).';
        }
    }
    foreach (['contact_email' => 'Kontaktní e-mail', 'mail_from' => 'Odesílatel e-mailů'] as $k => $label) {
        if ($in[$k] !== '' && !filter_var($in[$k], FILTER_VALIDATE_EMAIL)) {
            $errors[$k] = $label . ' nemá správný tvar.';
        }
    }
    if (!isset(REPORTS_MAIL[$in['reports_mail'] ?? ''])) {
        $in['reports_mail'] = 'stale';
    }
    if ($in['account'] !== '' && !cz_iban($in['account'])) {
        $errors['account'] = 'Číslo účtu není platné. Zadejte ho ve tvaru 123456789/0800 nebo jako IBAN (CZ…).';
    }
    if ($in['service_name'] === '') {
        $errors['service_name'] = 'Vyplňte název služby.';
    }
    return [$in, $errors];
}

/**
 * Uloží jednu část (klíč CONSOLE_SETTINGS_PARTS) nebo – bez části, jako dřív jeden velký formulář – všechny.
 * Mění jen klíče ukládané části; ostatní nastavení zůstávají, jak jsou uložená.
 * Vrací ['errors' => [text…], 'changed' => [klíč…], 'values' => hodnoty pro znovuvykreslení formuláře].
 */
function console_settings_save(array $post, ?string $part): array
{
    $parts = $part === null ? CONSOLE_SETTINGS_PARTS : (isset(CONSOLE_SETTINGS_PARTS[$part]) ? [$part => CONSOLE_SETTINGS_PARTS[$part]] : []);
    $keys = [];
    $checks = [];
    foreach ($parts as [, , , $pk, $pc]) {
        $keys = array_merge($keys, $pk);
        $checks = array_merge($checks, $pc);
    }
    $own = array_intersect_key($post, array_flip($keys));
    foreach ($checks as $k) {
        $own[$k] = isset($post[$k]) && $post[$k] !== '0' && $post[$k] !== '' ? '1' : '0';
    }
    [$in, $errors] = platform_settings_check(platform_settings_input($own));
    $errors = array_values(array_intersect_key($errors, array_flip($keys)));
    if (isset($parts['kredit']) && function_exists('credit_console_fields')) {
        // Ceny služeb z kreditu: neplatnou hodnotu credit_prices_save() tiše přeskočí – tady ji ohlásíme.
        foreach (credit_console_fields() as $ck => [$cl]) {
            $cv = isset($post[$ck]) && is_string($post[$ck]) ? str_replace([' ', "\u{a0}", ','], ['', '', '.'], $post[$ck]) : null;
            if ($cv !== null && ($cv === '' || !is_numeric($cv) || (float) $cv < 0 || (float) $cv > 1000000 || ($ck === 'credit_valid_months' && (int) $cv < 1))) {
                $errors[] = $cl . ': zadejte nezáporné číslo' . ($ck === 'credit_valid_months' ? ' (aspoň 1)' : '') . '.';
            }
        }
    }
    $values = $in;
    if ($errors) {
        return ['errors' => $errors, 'changed' => [], 'values' => $values];
    }
    $changed = [];
    foreach ($keys as $k) {
        if (array_key_exists($k, $in) && $in[$k] !== pset($k)) {
            $changed[] = $k;
            pset_save($k, $in[$k]);
        }
    }
    if (array_intersect($changed, ['vat_payer', 'vat_rate'])) {
        // Platby, které ještě čekají na úhradu, se přepočtou podle nového stavu; zaplacené se nemění.
        pq("UPDATE payments SET vat_rate = ? WHERE status IN ('pending', 'claimed')", [pset('vat_payer') === '1' ? pset_int('vat_rate', 0, 100) : 0]);
    }
    if (isset($parts['kredit']) && function_exists('credit_prices_save')) {   // ceny služeb z kreditu (app/ext/credit_lib.php)
        $changed = array_merge($changed, credit_prices_save($post));
    }
    return ['errors' => [], 'changed' => $changed, 'values' => $values];
}

/** Stránka a záložka, kam patří kotva (#id) dřívější jedné stránky Nastavení – pro přesměrování starých odkazů. */
const CONSOLE_SETTINGS_MOVED = ['ceny' => 'cena-edice', 'ceny-sluzby' => 'kredit', 'ceny-ai' => 'ai-ceny', 'partneri' => 'partneri',
    'cena-velikost' => 'cena-velikost'];

/** Začátek formuláře jedné části: karta s nadpisem, skrytou částí a (u cen) řádkem „Kde se zobrazuje“. */
function console_set_form_open(string $part, string $heading = '', string $attrs = ''): string
{
    [, $tab, $name, , , $where] = CONSOLE_SETTINGS_PARTS[$part];
    return '<form method="post" class="card form set-part" data-group="' . e($tab) . '" id="' . e($part) . '"' . $attrs . '>' . csrf_field()
        . '<input type="hidden" name="part" value="' . e($part) . '"><h2>' . e($heading !== '' ? $heading : $name) . '</h2>'
        . ($where !== '' ? '<p class="set-where"><strong>Kde se zobrazuje:</strong> ' . e($where) . '</p>' : '');
}
/** Konec formuláře části: vlastní tlačítko Uložit (uloží jen tuto část; hlášení po uložení ji jmenuje). */
function console_set_form_close(string $part): string
{
    return '<div class="actions set-save"><button class="btn" type="submit" aria-label="Uložit – ' . e(CONSOLE_SETTINGS_PARTS[$part][2]) . '">Uložit</button>'
        . '<small class="muted">Uloží jen část „' . e(CONSOLE_SETTINGS_PARTS[$part][2]) . '“.</small></div></form>';
}
/** Řada záložek stránky (bez JS odkazy na části pod sebou). $open = část, která se má otevřít (po chybě při ukládání). */
function console_set_tabs(string $page, string $open = ''): string
{
    $moved = [];
    if ($page === 'nastaveni') {   // dřívější kotvy cen na Nastavení → přesměrování na Ceník a edice (kotvu server nevidí, řeší app.js)
        foreach (CONSOLE_SETTINGS_MOVED as $from => $to) {
            $moved[$from] = url('/cenik-edice') . '#' . $to;
        }
    }
    $h = '<nav class="admin-tabs set-tabs" data-set-tabs aria-label="Části stránky"' . ($open !== '' ? ' data-set-open="' . e($open) . '"' : '')
        . ($moved ? ' data-set-moved="' . e((string) json_encode($moved, JSON_UNESCAPED_SLASHES)) . '"' : '') . '>';
    foreach (CONSOLE_SETTINGS_TABS[$page] as $k => $label) {
        $h .= '<a href="#' . e($k) . '" data-set-tab="' . e($k) . '">' . e($label) . '</a>';
    }
    return $h . '</nav>';
}
