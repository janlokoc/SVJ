<?php
declare(strict_types=1);

/*
 * Spuštění webu (11/2026): jedna lineární cesta od založení po oznámení sousedům, místo plného přehledu a průvodce se
 * 14 kroky. Na začátku otázka „Odkud začínáte?“ (starý web/export, nebo od nuly), pak 5 kroků: Dům → Obsah → Lidé →
 * Kontrola → Spustit. Hotovo pozná web sám a řekne konkrétně co (žádné ruční odškrtávání). Dokud web není spuštěný,
 * přehled administrace ukazuje tuto cestu; volitelné věci (logo, dvoufázové ověření, druhý správce…) přijdou až potom.
 */

const START_PHASES = ['dum' => 'Dům', 'obsah' => 'Obsah', 'lide' => 'Lidé', 'kontrola' => 'Kontrola', 'spustit' => 'Spustit'];
const START_FROM = ['prevod' => 'Máme starý web nebo export od správce', 'nula' => 'Začínáme od nuly'];

/** Je web spuštěný (oznámený sousedům)? Starší weby, které už rozeslaly e-mail nebo průvodce skryly, se berou jako spuštěné. */
function start_launched(): bool
{
    return setting('launched_at') !== '' || (int) val('SELECT COUNT(*) FROM mailings') > 0 || setting('onb_hidden') === '1';
}
/**
 * Hláška po potvrzení e-mailu zakladatele: web je vidět na své adrese; sousedé se o něm dozví až oznámením
 * v posledním kroku Spuštění webu (dřív „Web je teď veřejně vidět“ vedle „Pět kroků, než web oznámíte sousedům“ mátlo).
 */
function start_verified_message(): string
{
    return 'Děkujeme, e-mail je potvrzený. Web už je vidět na adrese ' . preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')) . ' každému, kdo ji zná.'
        . (start_launched() || (function_exists('obor') && obor() !== '') ? '' : ' Sousedům ho oznámíte v posledním kroku Spuštění webu.');
}
/** Odkud správce začíná: 'prevod', 'nula', nebo '' (ještě neodpověděl). */
function start_from(): string
{
    $v = setting('start_from');
    return isset(START_FROM[$v]) ? $v : '';
}
/** Dopis výboru slibuje převod starého webu od nás zdarma: průvodce vede na žádost, ne na postup s vlastním AI asistentem. V aplikaci pro iPhone stránka s žádostí není. */
function start_migration_by_us(): bool
{
    return TENANT !== '' && letter_origin(TENANT) && shop_shown();
}
function start_setting(string $key, string $value): void
{
    q('DELETE FROM settings WHERE `key` = ?', [$key]);
    if ($value !== '') {
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
    }
    setting('__reset');
}

/**
 * Účet, kterému má správce přiřadit svůj byt: kdo web založil, bývá i vlastník, ale bez jednotky u účtu nehlasuje (12/2026).
 * 0 = není co nabídnout (byt už má, v domě nejsou jednotky, web spravuje firma nebo provozovatel). Není to krok průvodce,
 * nesmí zdržet oznámení webu; nabízí se po něm a na stránce hlasování.
 */
function start_own_flat(): int
{
    $me = user();
    return $me && $me['role'] === 'admin' && empty($_SESSION['partner']) && empty($_SESSION['prep']) && val('SELECT COUNT(*) FROM units')
        && !val('SELECT COUNT(*) FROM user_units WHERE user_id = ?', [$me['id']]) ? (int) $me['id'] : 0;
}
/**
 * Kroky cesty: klíč => [fáze, název, k čemu, odkaz, text tlačítka, hotovo?, co je hotové (konkrétně), co nesedí ('' = nic), povinné?].
 * Volitelné kroky (povinné = false) jdou přeskočit a spuštění nebrání.
 */
function start_steps(): array
{
    $n = fn(string $sql, array $p = []) => (int) val($sql, $p);
    $from = start_from();
    $units = $n('SELECT COUNT(*) FROM units');
    $sharesSum = array_sum(array_map(fn($s) => share_value((string) $s), array_column(all('SELECT share FROM units'), 'share')));
    $sharesPct = round($sharesSum * 100, 1);
    $contacts = $n('SELECT COUNT(*) FROM contacts');
    $havarie = $n("SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'");
    $docs = $n('SELECT COUNT(*) FROM documents');
    $ownPost = $n("SELECT COUNT(*) FROM posts WHERE title <> 'Vítejte na novém webu'");
    $people = $n("SELECT COUNT(*) FROM users WHERE active = 1 AND role NOT IN ('admin', 'ucetni')");
    $loggedIn = $n("SELECT COUNT(*) FROM users WHERE active = 1 AND role NOT IN ('admin', 'ucetni') AND last_login_at IS NOT NULL AND last_login_at <> ''");
    $pending = (int) val("SELECT COUNT(*) FROM unit_requests WHERE status = 'pending'");
    $imported = false;
    if (function_exists('api_ready')) {
        api_ready();
        // Převod je hotový: asistent něco zapsal, správce klíč pro převod zrušil („Převod je hotový“), nebo to potvrdil sám.
        $imported = $n('SELECT COUNT(*) FROM api_refs') > 0
            || (defined('API_MIGRATION_KEY') && $n("SELECT COUNT(*) FROM api_keys WHERE name = ? AND revoked_at <> ''", [API_MIGRATION_KEY]) > 0);
    }
    $imported = $imported || setting('start_prevod_done') === '1'
        || (function_exists('tenant_migrated') && defined('TENANT') && TENANT !== '' && tenant_migrated(TENANT) !== '');
    $joinOn = setting('join_on') === '1' && setting('join_token') !== '';   // odkaz pro samostatnou registraci (routes_join.php)
    $plural = fn(int $c, string $one, string $few, string $many) => $c . ' ' . ($c === 1 ? $one : ($c >= 2 && $c <= 4 ? $few : $many));
    $steps = [];
    if ($from === 'prevod') {
        $byUs = start_migration_by_us();
        $ordered = $byUs && in_array(migration_row(TENANT)['status'] ?? '', ['ordered', 'paid'], true);
        $steps['prevod'] = ['dum', 'Převod ze starého webu', $ordered ? 'Žádost máme, na převodu pracujeme. Dáme Vám vědět e-mailem.' : ($byUs ? 'Obsah starého webu převedeme za Vás, zdarma. Stačí jeho adresa.' : 'AI asistent přenese aktuality, dokumenty, kontakty, termíny a jednotky ze starého webu nebo z exportu správce. Zdarma, za pár minut; obyvatelům se nic neposílá.'),
            $byUs ? '/admin/predplatne#prevod' : '/admin/prevod', $ordered ? 'Zobrazit žádost' : ($byUs ? 'Požádat o převod zdarma' : 'Převést starý web'), $imported, $imported ? 'Převedeno – zkontrolujte, co v dalších krocích chybí.' : '', '', true];
    }
    $steps['udaje'] = ['dum', 'Údaje společenství', 'Celý název, adresa a IČO – ukazují se v patičce webu a v kontaktech.',
        '/admin/nastaveni', 'Doplnit údaje', setting('address') !== '' && setting('ico') !== '', trim(setting('address') . (setting('ico') !== '' ? ' · IČO ' . setting('ico') : '')), '', true];
    $steps['jednotky'] = ['dum', 'Jednotky a podíly', 'Seznam bytů a nebytových prostor s vlastníky a podíly. Pro začátek stačí počet bytů, zbytek doplníte z katastru. Bez podílů nejde podle nich hlasovat.',
        '/admin/jednotky/import', 'Založit jednotky', $units > 0,
        $units ? $plural($units, 'jednotka', 'jednotky', 'jednotek') . ($sharesSum > 0 ? ', podíly dávají ' . str_replace('.', ',', (string) $sharesPct) . ' %' : '') : '',
        $units && !$sharesSum ? 'Zbývají podíly a vlastníci. Doplníte je z katastru, nejlépe na počítači. Ostatní kroky na to nečekají.' : ($units && abs($sharesPct - 100) > 0.5 ? 'Součet podílů není 100 % (' . str_replace('.', ',', (string) $sharesPct) . ' %) – zkontrolujte jednotky.' : ''), true];
    $steps['kontakty'] = ['dum', 'Kontakty a havarijní čísla', 'Na koho se obrátit: výbor, správce, havarijní služba. Nejčastější důvod, proč sousedé web otevřou.',
        $contacts ? '/admin/kontakty' : '/admin/kontakty/novy', 'Přidat kontakty', $contacts > 0, $contacts ? $plural($contacts, 'kontakt', 'kontakty', 'kontaktů') . ($havarie ? ', z toho havarijní ' . $havarie : '') : '',
        $contacts && !$havarie ? 'Chybí havarijní čísla (voda, plyn, výtah).' : '', true];
    $steps['dokumenty'] = ['obsah', 'Základní dokumenty', 'Stanovy, domovní řád a poslední zápis ze shromáždění. Každý má na stránce své místo, stačí vybrat soubor.',
        '/admin/dokumenty/zakladni', 'Nahrát dokumenty', $docs > 0, $docs ? $plural($docs, 'dokument', 'dokumenty', 'dokumentů') : '', '', true];
    if (rzd_on() && !aif_demo()) {   // papíry z krabice: smlouvy, revize a termíny přečte AI (app/ext/papiry_lib.php)
        pap_ready();
        $papers = $n("SELECT COUNT(*) FROM pap_docs WHERE state <> 'navrh'");
        $steps['papiry'] = ['obsah', 'Staré papíry', 'Vyfoťte smlouvy a revizní zprávy ze šanonu. AI z nich navrhne, co má web hlídat, a Vy to potvrdíte.' . (pap_free_left() ? ' Prvních ' . PAP_FREE_PAGES . ' stránek zdarma.' : ''),
            '/admin/papiry', 'Vyfotit papíry', $papers > 0, $papers ? $plural($papers, 'papír', 'papíry', 'papírů') : '', '', false];
    }
    $steps['aktualita'] = ['obsah', 'Uvítací aktualita', 'Pár vět sousedům: k čemu web je a co na něm najdou. Uvítací text z registrace stačí upravit.',
        ($welcome = (int) val("SELECT id FROM posts WHERE title = 'Vítejte na novém webu' ORDER BY id LIMIT 1")) && !$ownPost ? '/admin/aktuality/' . $welcome : '/admin/aktuality', 'Upravit uvítání', $ownPost > 0 || setting('start_welcome_ok') === '1', $ownPost ? $plural($ownPost, 'aktualita', 'aktuality', 'aktualit') : (setting('start_welcome_ok') === '1' ? 'Uvítací text ponechán' : ''), '', false];
    $steps['lide'] = ['lide', 'Pozvat obyvatele', 'Dvě cesty, můžete i obě: seznam z tabulky (každý dostane e-mail a heslo si zvolí sám), nebo odkaz s QR kódem – sousedé se zaregistrují sami a Vy jen schválíte, že k domu patří. Odkaz pak přijde i do oznámení v kroku 5 a na plakát do vchodu.',
        '/admin/uzivatele/zadosti', 'Odkaz a QR kód pro sousedy', $people > 0 || $pending > 0 || $joinOn,
        trim(($people ? $plural($people, 'pozvaný obyvatel', 'pozvaní obyvatelé', 'pozvaných obyvatel') . ', přihlášeno ' . $loggedIn : '')
            . ($joinOn ? ($people ? ' · ' : '') . 'odkaz pro registraci zapnutý' : '') . ($pending ? ' · čeká na schválení ' . $pending : '')), '', true];
    $steps['email'] = ['kontrola', 'Potvrzený e-mail', 'Dokud nepotvrdíte e-mail z registrace, web vidíte jen Vy – sousedé uvidí „Web se připravuje“.',
        '/admin', 'Poslat odkaz znovu', setting('verify_pending') === '', setting('verify_pending') === '' ? 'Potvrzeno – web je veřejný' : '', '', true];
    $steps['nahled'] = ['kontrola', 'Prohlídka webu', 'Projděte si web, než ho sousedům oznámíte. Tlačítko Administrace a seznam Co na Vás čeká vidíte jen Vy.',
        '/admin/start/nahled', 'Zobrazit web', setting('start_preview') !== '', setting('start_preview') !== '' ? 'Prohlédnuto ' . cz_date(substr(setting('start_preview'), 0, 10)) : '', '', false];
    // Plakát „Zkoušíme nový web“ na nástěnku v každém vchodu (12/2026) – web vyvěšení nepozná, správce ho potvrdí.
    $ents = array_values(array_filter(entrances(), fn($e) => $e !== ''));
    $entText = count($ents) > 1 ? count($ents) . '× – na nástěnku v každém vchodu (' . implode(', ', $ents) . ')' : 'na nástěnku ve vchodu';
    $posted = setting('start_plakat_done');
    $steps['plakat'] = ['spustit', 'Plakát do každého vchodu', 'Vytiskněte plakát „Zkoušíme nový web“ ' . $entText . '. Sousedé na něm uvidí, co web umí, a QR kódem se rovnou zaregistrují – i ti, na které nemáte e-mail.',
        '/admin/plakat?zkouska=1', 'Vytisknout plakát', $posted !== '', $posted !== '' ? 'Vyvěšeno ' . cz_date(substr($posted, 0, 10)) : '', '', true];
    $steps['spustit'] = ['spustit', 'Oznámit web sousedům', 'E-mail všem, kdo už účet mají (připravený text s adresou webu a odkazem pro registraci upravíte), a plakát s QR kódem do vchodu. Zvete-li jen přes QR kód, stačí plakát a „Spustit web“.',
        '/admin/zpravy/nova?spusteni=1', 'Napsat oznámení', start_launched(), start_launched() ? 'Spuštěno' . (setting('launched_at') !== '' ? ' ' . cz_date(substr(setting('launched_at'), 0, 10)) : '') : '', '', true];
    $out = [];
    foreach ($steps as $key => [$phase, $title, $why, $href, $label, $done, $summary, $problem, $required]) {
        $skipped = !$required && setting('start_skip_' . $key) === '1';
        $out[$key] = compact('key', 'phase', 'title', 'why', 'href', 'label', 'summary', 'problem', 'required') + ['done' => (bool) $done || $skipped, 'skipped' => $skipped && !$done];
    }
    return $out;
}
/** Souhrn: fáze s kroky, aktuální fáze (první nehotová), čísla pro „Krok X z 5“. */
function start_summary(): array
{
    $steps = start_steps();
    $phases = [];
    foreach (START_PHASES as $p => $label) {
        $in = array_filter($steps, fn($s) => $s['phase'] === $p);
        $phases[$p] = ['key' => $p, 'label' => $label, 'steps' => $in, 'done' => !array_filter($in, fn($s) => !$s['done'])];
    }
    // Chybí-li v Domě už jen jednotky (zakládají se na počítači), další fáze na ně nečeká; Dům zůstane na stránce otevřený také.
    $left = array_filter($phases, fn($ph) => !$ph['done']);
    $unitsLater = array_keys(array_filter($phases['dum']['steps'], fn($s) => !$s['done'])) === ['jednotky'] && count($left) > 1;
    $current = array_key_first($unitsLater ? array_diff_key($left, ['dum' => 1]) : $left) ?? 'spustit';
    // Spustit až po potvrzeném e-mailu a povinných krocích; jinak tlačítko vysvětlí, co chybí.
    $blocking = array_values(array_filter($steps, fn($s) => $s['required'] && !$s['done'] && $s['key'] !== 'spustit'));
    return ['steps' => $steps, 'phases' => $phases, 'current' => $current, 'index' => array_search($current, array_keys(START_PHASES), true) + 1,
        'total' => count(START_PHASES), 'from' => start_from(), 'launched' => start_launched(), 'blocking' => $blocking, 'also' => $unitsLater ? 'dum' : ''];
}
/** Patří adresa ke kroku? Lišta kroku nemá co dělat na stránkách, kam správce odešel sám (12/2026: „Plakát“ svítil i nad Předplatným). */
function start_step_page(array $step, string $path): bool
{
    if ($step['key'] === 'nahled') {
        return !str_starts_with($path, '/admin');
    }
    $base = implode('/', array_slice(explode('/', (string) strtok($step['href'], '?#')), 0, 3));   // /admin/uzivatele/zadosti → /admin/uzivatele
    return $path === $base || str_starts_with($path, $base . '/') || ($step['key'] === 'prevod' && str_starts_with($path, '/admin/api'));
}
/** Krok, na kterém správce právě je (lišta „Spuštění webu“ na obrazovkách, kam krok vede), nebo null. $path = '' stránku nehlídá. */
function start_active_step(string $path = ''): ?array
{
    $key = (string) ($_SESSION['start_step'] ?? '');
    if ($key === '' || start_launched()) {
        return null;
    }
    $step = start_steps()[$key] ?? null;
    return $step && ($path === '' || start_step_page($step, $path)) ? $step + ['index' => array_search($step['phase'], array_keys(START_PHASES), true) + 1] : null;
}
