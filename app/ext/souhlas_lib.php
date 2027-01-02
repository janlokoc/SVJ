<?php
declare(strict_types=1);

/*
 * „Souhlasím, chci hned“ (přání provozovatele 2. 1. 2027): změna smlouvy o zpracování platí domu hned, když ji sám odsouhlasí; 30 dní chrání jen
 * toho, kdo se neozve (smlouva_ai_lib.php). Nová funkce, která mění smlouvu, přidá položku do souhlas_changes() a svou připravenost v beta_ready()
 * podmíní účinností změny. Nabídka se ukáže, až když je funkce pro dům opravdu dostupná a chybí jen souhlas.
 *
 * Kdo souhlasí: za společenství jedná člen statutárního orgánu, tedy výboru, nebo předseda společenství (§ 164 odst. 1 a § 1205 odst. 1 občanského
 * zákoníku). Každý člen sám, pokud stanovy neurčí jinak (§ 164 odst. 2). Kontrolní komisi tuto působnost stanovy dát nemohou (§ 1205 odst. 1),
 * proto změnu jen vidí. Kde musí jednat dva, čeká první souhlas na druhý od jiného člena výboru a do té doby se nic nezmění.
 *
 * Nastavení platformy: dpaz_agreed_<web> (AI v deníku), dpaz_agreed_<změna>:<web> (den souhlasu), souhlas_ceka_<změna>:<web> (první ze dvou souhlasů).
 * Kdo souhlasil, je v nastavení domu souhlas_<změna> a v záznamech domu.
 */

const SOUHLAS_POSITIONS = ['predseda_svj', 'predseda', 'mistopredseda', 'clen_vyboru'];
const SOUHLAS_HOW = ['sam' => 'Za společenství mohu jednat samostatně', 'spolu' => 'Podle stanov musíme jednat dva'];
const SOUHLAS_POSTA_TEXT = 'Při odeslání papírového dopisu z webu se zapojí Česká pošta, s. p. (služba DopisOnline). Předá se jí jméno a adresa adresáta a obsah dopisu. Objednávku si pošta může podle svých podmínek uchovat až 10 let.';

/** Změny, které dům může odsouhlasit dřív: klíč => název, co se mění, kdo údaje dostane, jak to vypnout, doplněný text, odkaz na funkci, nabídnout?, ukázat v Co je potřeba? */
function souhlas_changes(): array
{
    return [
        'posta' => ['title' => 'Dopisy poštou', 'what' => 'Pozvánku, vyúčtování nebo jiný dopis pošlete z webu na papíře. Platí se z kreditu služeb, jen když dopis odešlete.',
            'who' => 'Česká pošta: jméno a adresu adresáta a obsah dopisu. Objednávku si může uchovat až 10 let.', 'off' => 'Dokud žádný dopis neodešlete, pošta nic nedostane.',
            'text' => SOUHLAS_POSTA_TEXT, 'href' => '/admin/dopisy', 'offer' => souhlas_posta_offer(...), 'notify' => fn() => true],
        'ai' => ['title' => 'AI v účetním deníku', 'what' => 'AI navrhne druh u plateb, které web sám nepozná. Návrh vždy potvrzujete Vy. Platí se z kreditu služeb.',
            'who' => 'Anthropic (služba Claude): název příjemce a text odchozích plateb, bez částek a čísel účtů.', 'off' => 'AI se spustí jen na Vaše kliknutí. Vypnete ji v Nastavení volbou „Číst nahrané dokumenty“.',
            'text' => 'Poskytovateli AI služby Anthropic (Claude) se předává také ' . DPAZ_TEXT . '.', 'href' => '/admin/vydaje/denik', 'offer' => dpaz_offer(...),
            'notify' => fn() => function_exists('fio_accounts') && db_has_table(db(), 'bank_tx') && (bool) val('SELECT 1 FROM bank_tx WHERE amount < 0 LIMIT 1')],
    ];
}
/** Změny, které tento dům může právě teď odsouhlasit. */
function souhlas_offers(): array
{
    return array_filter(souhlas_changes(), fn($c) => ($c['offer'])());
}
/** Smí tento člověk za společenství souhlasit? Člen výboru nebo předseda, který zároveň spravuje web. */
function souhlas_may(array $u): bool
{
    return ($u['role'] ?? '') === 'admin' && in_array($u['position'] ?? '', SOUHLAS_POSITIONS, true);
}

/** Ostatní, kdo mohou dát druhý souhlas. */
function souhlas_others(array $me): array
{
    return array_values(array_filter(all("SELECT * FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [(int) $me['id']]), souhlas_may(...)));
}

/** Uvádí smlouva tohoto domu Českou poštu? Samostatná instalace smlouvu s námi nemá a ukázka nic neposílá. */
function souhlas_posta_active(): bool
{
    if (!function_exists('platform_enabled') || !platform_enabled() || !defined('TENANT') || TENANT === '' || aif_demo()) {
        return true;
    }
    if (pset('dpa') === '' || str_contains(pset('dpa'), 'Česká pošta') || dpaz_agreed(TENANT, 'posta') !== '') {
        return true;
    }
    $from = dpaz_house_from(TENANT, 'zneni');
    return $from !== '' && $from <= date('Y-m-d');
}
/** Nabídnout souhlas s poštou? Jen když jsou dopisy pro tento dům spuštěné, účet u pošty funguje a chybí už jen smlouva. */
function souhlas_posta_offer(): bool
{
    return !souhlas_posta_active() && !obor_live() && dopis_service_ready()
        && (beta_stage('dopisy') === 'on' || (beta_stage('dopisy') === 'beta' && beta_premium()));
}
/** Doplní do smlouvy domu Českou poštu, pokud ji odsouhlasil dřív, než začalo platit úplné znění. $original: uložený text smlouvy. */
function souhlas_contract(string $text, string $original): string
{
    if (!defined('TENANT') || TENANT === '' || str_contains($original, 'Česká pošta') || dpaz_agreed(TENANT, 'posta') === '') {
        return $text;
    }
    $zneni = dpaz_house_from(TENANT, 'zneni');
    if ($zneni !== '' && $zneni <= date('Y-m-d')) {
        return $text;   // úplné znění už poštu uvádí
    }
    $find = 'Údaje jsou uloženy na serverech v Evropské unii.';
    $at = strpos($text, $find);
    return $at === false ? rtrim($text) . "\n\n## Doplnění: dopisy poštou\n" . SOUHLAS_POSTA_TEXT . "\n" : substr_replace($text, SOUHLAS_POSTA_TEXT . "\n", $at, 0);
}

/** První ze dvou souhlasů: ['id', 'name', 'day'], nebo null. Neplatí, když se mezitím změnilo znění nebo člověk ve výboru skončil. */
function souhlas_pending(string $key): ?array
{
    $c = souhlas_changes()[$key] ?? null;
    $p = json_decode(pset('souhlas_ceka_' . $key . ':' . TENANT), true);
    if (!$c || !is_array($p) || ($p['text'] ?? '') !== md5($c['text']) || (string) tenant_row(TENANT)['created_at'] > (string) ($p['at'] ?? '')) {
        return null;
    }
    $u = one('SELECT * FROM users WHERE id = ? AND active = 1', [(int) $p['id']]);
    return $u && souhlas_may($u) ? ['id' => (int) $u['id'], 'name' => (string) $u['name'], 'day' => substr((string) $p['at'], 0, 10)] : null;
}
function souhlas_pending_clear(string $key): void
{
    pq('DELETE FROM platform_settings WHERE key = ?', ['souhlas_ceka_' . $key . ':' . TENANT]);
    pset('__reset');
}
/** Souhlas člena výboru $me; $how je klíč SOUHLAS_HOW (u druhého ze dvou se nečte). Vrací ['error' => …] nebo ['state' => 'done'|'wait']. */
function souhlas_give(string $key, array $me, string $how): array
{
    $c = souhlas_offers()[$key] ?? null;
    if (!$c) {
        return ['error' => 'Tuto změnu smlouvy teď není potřeba potvrzovat.'];
    }
    if (!souhlas_may($me)) {
        return ['error' => 'Změnu smlouvy může potvrdit jen předseda nebo člen výboru.'];
    }
    $first = souhlas_pending($key);
    if ($first && $first['id'] === (int) $me['id']) {
        return ['error' => 'Váš souhlas už máme. Teď ho musí potvrdit ještě jiný člen výboru.'];
    }
    if (!$first && !isset(SOUHLAS_HOW[$how])) {
        return ['error' => 'Vyberte prosím, jestli za společenství můžete jednat samostatně.'];
    }
    if (!$first && $how === 'spolu') {
        pset_save('souhlas_ceka_' . $key . ':' . TENANT, (string) json_encode(['id' => (int) $me['id'], 'at' => date('Y-m-d H:i:s'), 'text' => md5($c['text'])]));
        audit('Změna smlouvy o zpracování: první ze dvou souhlasů', $c['title']);
        foreach (souhlas_others($me) as $u) {
            if ($u['email'] !== '') {
                platform_mail($u['email'], 'Prosíme o druhý souhlas: ' . $c['title'], "Dobrý den,\n\n" . $me['name'] . ' za Vaše společenství souhlasí se změnou smlouvy o zpracování osobních údajů. Podle stanov ji má potvrdit ještě jeden člen výboru.'
                    . "\n\nCo se mění: " . $c['text'] . "\n\nPotvrdit ji můžete tady: " . absolute_url('/admin/data-domu/souhlas#' . $key) . "\n\nDokud to neuděláte, nic se nezmění.\n");
            }
        }
        return ['state' => 'wait'];
    }
    $names = ($first ? $first['name'] . ' a ' : '') . $me['name'];
    $today = date('Y-m-d');
    pset_save('dpaz_agreed_' . ($key === 'ai' ? '' : $key . ':') . TENANT, $today);
    souhlas_pending_clear($key);
    moda_setting('souhlas_' . $key, $names);
    audit('Změna smlouvy o zpracování odsouhlasena', $c['title'] . ' (' . $names . ($first ? ', jednají dva' : ', samostatně') . '): ' . $c['text']);
    platform_log('Dům odsouhlasil změnu smlouvy o zpracování: ' . $c['title'], TENANT);
    foreach (credit_admin_emails(TENANT) as $to) {
        platform_mail($to, 'Potvrzení změny smlouvy o zpracování údajů', "Dobrý den,\n\nVaše společenství dnes (" . cz_date($today) . ') odsouhlasilo doplnění smlouvy o zpracování osobních údajů. Souhlas dal(a): ' . $names . ".\n\n"
            . 'Co se mění: ' . $c['text'] . "\n\n" . $c['off'] . "\n\nPokud s tím nesouhlasíte, odpovězte prosím na tento e-mail.\n\nSmlouva: " . absolute_url('/admin/data-domu/smlouva') . "\n");
    }
    return ['state' => 'done'];
}
/** Vezme zpět první ze dvou souhlasů; jen ten, kdo ho dal. */
function souhlas_take_back(string $key, array $me): bool
{
    if ((souhlas_pending($key)['id'] ?? 0) !== (int) $me['id']) {
        return false;
    }
    souhlas_pending_clear($key);
    audit('Změna smlouvy o zpracování: první souhlas vzat zpět', souhlas_changes()[$key]['title']);
    return true;
}
/** Co už dům odsouhlasil: [['title', 'day', 'by']]. */
function souhlas_done(): array
{
    $out = [];
    foreach (souhlas_changes() as $key => $c) {
        if (($day = dpaz_agreed(TENANT, $key)) !== '') {
            $out[] = ['title' => $c['title'], 'day' => $day, 'by' => setting('souhlas_' . $key)];
        }
    }
    return $out;
}
/** Způsob jednání podle veřejného rejstříku, uložený na 30 dní. Výpadek rejstříku se pamatuje den, aby stránka pokaždé nečekala. */
function souhlas_registry(): string
{
    $ico = setting('ico');
    $c = json_decode(setting('souhlas_rejstrik'), true);
    if ($ico === '' || aif_demo()) {
        return '';
    }
    if (is_array($c) && ($c['ico'] ?? '') === $ico && ($c['until'] ?? '') >= date('Y-m-d')) {
        return (string) $c['how'];
    }
    $r = ares_officers($ico);
    $how = mb_strimwidth(implode(' ', $r['how'] ?? []), 0, 600, '…');
    moda_setting('souhlas_rejstrik', (string) json_encode(['ico' => $ico, 'until' => date('Y-m-d', strtotime($r['ok'] ? '+30 days' : '+1 day')), 'how' => $how], JSON_UNESCAPED_UNICODE));
    return $how;
}
/** Vypadá způsob jednání na dva podpisy? Jen předvybere volbu, rozhoduje člověk. */
function souhlas_two(string $how): bool
{
    return (bool) preg_match('/společně|\bdva\b|\bdvou\b|\bdvěma\b|dalším? člen/iu', $how);
}
/** Co je potřeba: nabídnuté změny a čekající druhý souhlas. Položku vidí výbor i kontrolní komise. */
function ap_src_souhlas(string $today): array
{
    $out = [];
    foreach (souhlas_offers() as $key => $c) {
        $wait = souhlas_pending($key);
        if ($wait || ($c['notify'])()) {
            $out[] = ceka_item('web:souhlas-' . $key, 'Smlouva', $wait ? $c['title'] . ': chybí druhý souhlas' : $c['title'] . ': stačí souhlas výboru', 1,
                $wait ? 'Podle stanov jednají dva. Změnu má potvrdit ještě jeden člen výboru.' : 'Funkce je připravená. Zapne se, jakmile výbor odsouhlasí doplnění smlouvy.', '/admin/data-domu/souhlas#' . $key, $wait ? 'druhy' : 'nova', $today);
        }
    }
    return $out;
}
