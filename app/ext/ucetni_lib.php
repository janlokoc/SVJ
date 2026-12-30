<?php
/**
 * Účet pro účetní domu (role 'ucetni'): vidí a dělá jen to, co k účetnictví potřebuje.
 *
 * Výchozí stav je zákaz. Každý požadavek prochází před spuštěním obsluhy funkcí accountant_gate() (index.php): adresa, která
 * není v ACCOUNTANT_ROUTES, skončí chybou 403, a u adres s více akcemi i akce, která není vypsaná. Nová stránka administrace
 * je tedy pro účetní zavřená, dokud ji sem někdo vědomě nepřidá. Klíč je přesně vzor adresy z $route(…).
 *
 * Účetní bez bytu v domě (accountant_only) nevidí ani web pro obyvatele. Účetní, která v domě zároveň bydlí, má mimo
 * administraci stejná práva jako každý jiný obyvatel.
 */

/**
 * Vzor adresy => [GET smí?, POST: true = vše, false = nic, nebo [pole formuláře, povolené hodnoty]].
 * Peníze: příkazy do banky účetní připraví, podepisuje je výbor v bankovnictví. Faktury schvaluje výbor, napojení banky také.
 */
const ACCOUNTANT_ROUTES = [
    '/admin' => [true, false],
    // Platby jednotek, banka, export a import
    '/admin/platby' => [true, ['action', ['import', 'bank_upload', 'bank_assign', 'clear', 'remind', 'remind_auto']]],
    '/admin/platby/kniha' => [true, false],
    '/admin/platby/tabulka-vzor.csv' => [true, false],
    '/admin/platby/tabulka' => [false, true],
    '/admin/platby/pohoda' => [false, true],
    '/admin/platby/vymahani/(\d+)' => [true, true],
    '/admin/platby/vymahani/(\d+)/vyzva' => [true, true],
    '/admin/platby/vymahani/(\d+)/podklady' => [true, false],
    '/platby/kniha/(\d+)' => [true, false],
    '/admin/jednotky/(\d+)/potvrzeni-dluhy' => [true, false],
    '/admin/banka' => [true, ['action', ['sync', 'api_sync', 'stmt_add', 'stmt_upload', 'history']]],
    '/admin/ucetnictvi' => [true, ['action', ['settings', 'upload']]],
    '/admin/ucetnictvi/export' => [true, false],
    '/admin/ucetnictvi/import' => [true, true],
    // Faktury, příkazy a účetní deník
    '/admin/vydaje' => [true, false],
    '/admin/vydaje/export' => [true, false],
    '/admin/vydaje/nova' => [true, true],
    '/admin/vydaje/(\d+)' => [true, true],
    '/admin/vydaje/(\d+)/zaplaceno' => [false, true],
    '/admin/vydaje/(\d+)/smazat' => [false, true],
    '/admin/vydaje/(\d+)/soubor' => [true, false],
    '/admin/vydaje/do-banky' => [false, true],
    '/admin/vydaje/denik' => [true, ['do', ['confirm', 'reopen', 'ai', 'accounts']]],
    '/admin/vydaje/denik/export' => [true, false],
    // Vyúčtování služeb
    '/admin/vyuctovani' => [true, true],
    '/admin/vyuctovani/(\d+)' => [true, true],
    '/admin/vyuctovani/(\d+)/vypocet' => [true, true],
    '/admin/vyuctovani/(\d+)/vypocet/sloupec/([a-z0-9-]+)' => [true, true],
    '/admin/vyuctovani/(\d+)/vypocet/tabulka\.csv' => [true, false],
    '/admin/vyuctovani/(\d+)/vypocet/vysledek\.csv' => [true, false],
    '/admin/vyuctovani/(\d+)/vypocet/nahled/(\d+)' => [true, false],
    '/admin/vyuctovani/(\d+)/vypocet/doklady' => [false, true],
    '/admin/vyuctovani/(\d+)/vypocet/navrh' => [true, true],
    '/admin/vyuctovani/(\d+)/vypocet/doklad/(\d+)' => [true, false],
    '/vyuctovani/soubor/(\d+)' => [true, false],
    '/vyuctovani/namitka/(\d+)/priloha' => [true, false],
    // Hospodaření: uzavření roku ano, zveřejnění vlastníkům a schválení shromážděním dělá výbor
    '/admin/hospodareni' => [true, ['do', ['notes', 'close', 'reopen']]],
    '/admin/hospodareni/rozpocet' => [true, true],
    // Podklady k fakturám: smlouvy jen číst, dodavatele i zakládat
    '/admin/smlouvy' => [true, false],
    '/admin/smlouvy/(\d+)/soubor' => [true, false],
    '/admin/dodavatele' => [true, false],
    '/admin/dodavatele/novy' => [true, true],
    '/admin/dodavatele/(\d+)' => [true, true],
    // Pomoc
    '/admin/ai' => [false, true],
    '/admin/napoveda/([a-z0-9-]+)' => [true, false],
];
/** Stránky mimo účetnictví, které potřebuje každý přihlášený účet: přihlášení, vlastní účet, vzhled a hlášení chyb. */
const ACCOUNTANT_ACCOUNT_ROUTES = [
    '/prihlaseni', '/prihlaseni/odkaz', '/prihlaseni/odkaz/([a-f0-9]{64})', '/prihlaseni/overeni', '/prihlaseni/passkey', '/prihlaseni/passkey/volby', '/prihlaseni/predani/([a-f0-9]{64})',
    '/prihlaseni/sso/(google|microsoft|apple|facebook)', '/prihlaseni/sso/vstup/([a-f0-9]{64})', '/sso/callback/(google|microsoft|apple|facebook)',
    '/odhlaseni', '/pozvanka/([a-f0-9]{64})', '/obnova-hesla/([a-f0-9]{64})', '/zapomenute-heslo', '/overit-email/([a-f0-9]{64})',
    '/spravce-vstup/([a-f0-9]{64})', '/podpora-vstup/([a-f0-9]{64})', '/priprava-vstup/([a-f0-9]{64})',
    '/muj-ucet', '/muj-ucet/overeni', '/muj-ucet/passkey', '/muj-ucet/passkey/neptat', '/muj-ucet/passkey/odebrat', '/muj-ucet/passkey/volby', '/muj-ucet/moje-udaje', '/muj-ucet/moje-udaje.json',
    '/muj-ucet/smazat-ucet', '/muj-ucet/sso/(google|microsoft|apple|facebook)/odpojit', '/muj-ucet/sso/(google|microsoft|apple|facebook)/propojit',
    '/hlaseni', '/hlaseni/(\d+)/doplnit', '/hlaseni/(\d+)/snimek', '/hlaseni/(\d+)/snimek/(\d+)', '/ochrana-udaju', '/napoveda/([a-z0-9-]+)',
    '/telefon', '/manifest.webmanifest', '/logo', '/apple-touch-icon.png', '/sw.js', '/tisk/zdroj\.css', '/jazyk/([a-z]{2})',
    '/push/odhlasit', '/push/aplikace/odebrat', '/push/aplikace/odhlasit',
];
/** Menu účetní: tyto stránky administrace a žádné jiné. */
const ACCOUNTANT_NAV = ['/admin', '/admin/platby', '/admin/banka', '/admin/ucetnictvi', '/admin/vydaje', '/admin/vydaje/denik', '/admin/vyuctovani', '/admin/hospodareni', '/admin/dodavatele', '/admin/smlouvy'];
/** SQL podmínka „není to účetní bez bytu v domě“: do zpráv a přehledů pro obyvatele nepatří. Tabulka users musí mít alias, nebo jméno users. */
function not_accountant_sql(string $alias = 'users'): string
{
    return "NOT ($alias.role = 'ucetni' AND NOT EXISTS (SELECT 1 FROM user_units acc_uu WHERE acc_uu.user_id = $alias.id))";
}

function is_accountant(?array $u = null): bool
{
    return (($u ?? user())['role'] ?? '') === 'ucetni';
}
/** Účetní, která v domě nemá byt: web pro obyvatele se jí netýká. */
function accountant_only(?array $u = null): bool
{
    $u ??= user();
    return is_accountant($u) && !user_unit_ids((int) $u['id']);
}
/** Dovoluje seznam tuto trasu? $value = odeslaná akce formuláře (u tras, kde se akce hlídají). */
function accountant_rule_ok(string $method, string $pattern, ?string $value = null): bool
{
    $rule = ACCOUNTANT_ROUTES[$pattern] ?? null;
    if ($rule === null) {
        return false;
    }
    [$get, $post] = $rule;
    if ($method !== 'POST') {
        return $get;
    }
    return is_array($post) ? in_array($value, $post[1], true) : $post;
}
/** Smí účetní $u na trasu $pattern? Volá se s daty formuláře $post; rozhoduje jen seznam nahoře. */
function accountant_allows(array $u, string $method, string $pattern, array $post = []): bool
{
    $field = ACCOUNTANT_ROUTES[$pattern][1][0] ?? null;
    $value = $field !== null && is_string($post[$field] ?? null) ? trim($post[$field]) : null;
    if (accountant_rule_ok($method, $pattern, $value)) {
        // Import do evidence jednotek přepisuje vlastníky a podíly, to dělá výbor; předpisy a stavy účtů patří k účetnictví.
        return match ($pattern) {
            '/admin/ucetnictvi' => $value !== 'upload' || ($post['target'] ?? '') === 'accounts',
            '/admin/ucetnictvi/import' => ($_SESSION['acct_imp']['target'] ?? 'accounts') === 'accounts',
            default => true,
        };
    }
    if (str_starts_with($pattern, '/admin')) {
        return false;
    }
    return !accountant_only($u) || in_array($pattern, ACCOUNTANT_ACCOUNT_ROUTES, true);
}
/** Kontrola před spuštěním obsluhy trasy (index.php). Ostatních rolí se netýká. */
function accountant_gate(string $method, string $pattern): void
{
    $u = user();
    if (!$u || !is_accountant($u)) {
        return;
    }
    if (accountant_allows($u, $method, $pattern, $_POST)) {
        $GLOBALS['ACCOUNTANT_OK'] = true;   // jen s ním pustí require_admin() účetní dál
        return;
    }
    if ($method === 'GET' && in_array($pattern, ['/', '/vitejte'], true)) {
        redirect('/admin');
    }
    accountant_denied();
}
function accountant_denied(): never
{
    http_response_code(403);
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'K tomu účet účetní nemá přístup.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    render('error', ['title' => 'Tady rozhoduje výbor', 'message' => 'Účet účetní otevře platby, faktury, banku a vyúčtování. K této části domu přístup nemá. Pokud ji potřebujete, napište výboru.',
        'action' => ['/admin', 'Zpět na přehled'], 'action2' => ['/muj-ucet', 'Můj účet']]);
    exit;
}
/** Vede adresa z odkazu nebo formuláře na stránku, kterou účetní smí otevřít? Cizí weby a soubory webu ano. */
function accountant_link_ok(array $u, string $href, string $method = 'GET', array $post = []): bool
{
    $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
    if ($href === '' || $href[0] === '#' || $href[0] === '?') {
        return $href === '' && $method === 'POST' ? accountant_path_ok($u, 'POST', (string) ($GLOBALS['PATH'] ?? '/'), $post) : true;
    }
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href) || str_starts_with($href, '//')) {
        return true;
    }
    $path = (string) parse_url($href, PHP_URL_PATH);
    $base = rtrim(url('/'), '/');
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    }
    if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vzhled/')) {
        return true;
    }
    return accountant_path_ok($u, $method, $path, $post);
}
function accountant_path_ok(array $u, string $method, string $path, array $post = []): bool
{
    $path = $path !== '/' ? rtrim($path, '/') : $path;
    foreach ([...array_keys(ACCOUNTANT_ROUTES), ...ACCOUNTANT_ACCOUNT_ROUTES] as $pattern) {
        if (preg_match('#^' . $pattern . '$#', $path) && accountant_allows($u, $method, $pattern, $post)) {
            return true;
        }
    }
    return !str_starts_with($path, '/admin') && !accountant_only($u);
}
/**
 * Obsah stránky pro účetní: odkazy a tlačítka, které by skončily odmítnutím, na stránce nejsou. Je to jen pohodlí,
 * o přístupu rozhoduje accountant_gate(). Odkaz v textu zůstane jako text, tlačítko a formulář zmizí.
 */
function accountant_clean_html(string $html, array $u): string
{
    $attr = fn(string $tag, string $name): ?string => preg_match('~\s' . $name . '\s*=\s*"([^"]*)"~i', $tag, $m) ? $m[1] : null;
    $keep = fn(?string $new, string $old): string => $new ?? $old;   // když regulární výraz narazí na limit, stránka zůstane celá
    $html = $keep(preg_replace_callback('~(<form\b[^>]*>)(.*?)</form>~is', function (array $m) use ($attr, $u): string {
        $method = strtoupper($attr($m[1], 'method') ?? 'GET');
        $action = $attr($m[1], 'action') ?? '';
        if ($method !== 'POST') {
            return accountant_link_ok($u, $action) ? $m[0] : '';
        }
        // Akce formuláře: skrytá pole, a tlačítka, která akci posílají sama.
        $post = [];
        preg_match_all('~<input\b[^>]*type="hidden"[^>]*>~i', $m[2], $hidden);
        foreach ($hidden[0] as $tag) {
            $post[(string) $attr($tag, 'name')] = html_entity_decode((string) $attr($tag, 'value'), ENT_QUOTES);
        }
        preg_match_all('~<input\b[^>]*type="radio"[^>]*\schecked[^>]*>~i', $m[2], $radio);
        foreach ($radio[0] as $tag) {
            $post[(string) $attr($tag, 'name')] = html_entity_decode((string) $attr($tag, 'value'), ENT_QUOTES);
        }
        $removed = 0;
        $kept = 0;
        $body = preg_replace_callback('~(<button\b[^>]*>).*?</button>~is', function (array $b) use ($attr, $u, $action, $post, &$removed, &$kept): string {
            $name = $attr($b[1], 'name');
            $mine = $name === null ? $post : [$name => html_entity_decode((string) $attr($b[1], 'value'), ENT_QUOTES)] + $post;
            if (($attr($b[1], 'type') ?? 'submit') !== 'submit') {
                return $b[0];
            }
            if (accountant_link_ok($u, $attr($b[1], 'formaction') ?? $action, 'POST', $mine)) {
                $kept++;
                return $b[0];
            }
            $removed++;
            return '';
        }, $m[2]) ?? $m[2];
        return $removed && !$kept ? '' : $m[1] . $body . '</form>';
    }, $html), $html);
    $html = $keep(preg_replace('~<details class="row-more"[^>]*><summary\b[^>]*>(?:(?!</summary>).)*</summary><div class="row-more-menu">\s*</div></details>~is', '', $html), $html);   // nabídka „…“, ve které nic nezbylo
    return $keep(preg_replace_callback('~(<a\b[^>]*>)(.*?)</a>~is', function (array $m) use ($attr, $u): string {
        $href = $attr($m[1], 'href');
        if ($href === null || accountant_link_ok($u, $href)) {
            return $m[0];
        }
        return preg_match('~\bbtn\b~', (string) $attr($m[1], 'class')) ? '' : $m[2];
    }, $html), $html);
}
/** Tlačítko + v telefonu: co účetní zakládá. */
const ACCOUNTANT_CREATE = [['/admin/vydaje/nova', '/admin/vydaje', 'Nahrát fakturu', 'Zapíše se do evidence výdajů', 'wallet'], ['/admin/banka', '/admin/banka', 'Nahrát výpis z banky', 'Platby se samy spárují', 'doc'],
    ['/admin/dodavatele/novy', '/admin/dodavatele', 'Přidat dodavatele', 'Firma, IČO a kontakt', 'user']];

/** Přehled účetní: co čeká na zpracování [[nadpis, vysvětlení, počet, adresa, naléhavé?]]; jen části, které dům má. */
function accountant_todo(): array
{
    $out = [];
    if (plan_has('vydaje')) {
        $year = (int) date('Y');
        $y = (int) date('n') <= 3 ? [$year - 1, $year] : [$year];   // začátkem roku se dozpracovává ještě loňský
        foreach ($y as $one) {
            $n = count(array_filter(ucd_txs($one), fn($t) => $t['kind'] === ''));
            $out[] = ['Platby k zařazení do deníku ' . $one, 'Web druh navrhne, Vy ho potvrdíte.', $n, '/admin/vydaje/denik?rok=' . $one . '#zaradit', false];
        }
        $out[] = ['Faktury po splatnosti', 'Čekají na zaplacení.', count(vyd_list(['stav' => 'late'])), '/admin/vydaje?rok=0&stav=late', true];
        $out[] = ['Nezaplacené faktury', 'Vyberte je a připravte příkazy do banky, podepíše je výbor.', count(vyd_list(['stav' => 'unpaid'])), '/admin/vydaje?rok=0&stav=unpaid', false];
        $out[] = ['Faktury čekají na schválení výborem', 'Zaplatit půjdou až potom.', count(vyd_list(['stav' => 'pending'])), '/admin/vydaje?rok=0&stav=pending', false];
    }
    if (plan_has('platby')) {
        bank_ready();
        $out[] = ['Přijaté platby bez jednotky', 'Přiřaďte je k bytu, ostatní platby stejného plátce web pozná.', (int) val('SELECT COUNT(*) FROM bank_tx WHERE amount > 0 AND unit_id = 0'), '/admin/platby#banka', false];
        $out[] = ['Jednotky s nedoplatkem', 'Upomínku pošlete odtud.', (int) val('SELECT COUNT(*) FROM unit_accounts WHERE balance < 0'), '/admin/platby', false];
    }
    $out[] = ['Námitky k vyúčtování', 'Vlastníci čekají na odpověď.', array_sum(array_map(fn($s) => (int) $s['open_objections'], modf_settlements())), '/admin/vyuctovani', true];
    return $out;
}
/** Nabídnout ve formuláři uživatele volbu Účetní domu? Edice Premium (PLAN_FEATURES 'ucet-ucetni'), ukázky jiných oborů ne. */
function accountant_offered(): bool
{
    return plan_has('ucet-ucetni') && !(function_exists('obor') && obor() !== '');
}
