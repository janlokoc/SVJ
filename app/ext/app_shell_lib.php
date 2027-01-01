<?php
declare(strict_types=1);

/**
 * Web otevřený v aplikaci pro iPhone (mobile/ios): obal pozná podle konce User-Agentu „SpolecnyWebApp/1.0 (ios)“.
 * Android (Trusted Web Activity) běží v Chromu se stejným User-Agentem a cookies jako prohlížeč. Aplikace proto ke každé adrese, kterou
 * otevírá, přidá ?aplikace=android; server si to zapamatuje v cookie (app_android_note()) a assets/app.js hlídá, aby neplatila i
 * v běžném Chromu. Jinak se aplikace pro Android neomezuje a chová se jako web z plochy (app_shell() je v ní prázdné).
 *
 * Pravidla App Store ani Google Play nedovolují nabízet v aplikaci digitální služby za peníze mimo nákup u obchodu. V obou aplikacích
 * proto web neukazuje předplatné, dobití kreditu ani ceník, a to ani odkazem: stránky ukážou neutrální text a platební
 * formuláře se neprovedou. Cena u jednotlivého úkonu z už dobitého kreditu (SMS, kontrola katastru) zůstává,
 * výbor musí vědět, kolik se strhne.
 *
 * Každý nový odkaz na předplatné, kredit nebo ceník patří do shop_shown() nebo shop_link(); hlídá AplikaceObalTest.
 */

const SHOP_NOTE = 'Předplatné a kredit spravujete na webu domu v prohlížeči.';
/** Adresy webu domu s nákupem nebo jeho podklady (začátek adresy). */
const SHOP_PATHS = ['/admin/predplatne', '/admin/kredit', '/admin/hlasovani/jednorazove', '/admin/napoveda/kredit-sluzeb'];
/** Stránky hlavního webu služby, které nabízejí edice a ceny (začátek adresy; úvodní stránka zvlášť). */
const SHOP_SITE_PATHS = ['/cenik', '/srovnani', '/funkce', '/umela-inteligence', '/mesicni-informace-o-spotrebe', '/cena-servisu-vytahu', '/doporuceni', '/pro-spravce', '/proc-my',
    '/o-nas', '/povinnosti-vyboru', '/pruvodce', '/vzory', '/video', '/pripravujeme', '/zajem', '/napojeni', '/registrace', '/llms.txt', '/honebni-spolecenstva', '/zahradkarske-osady', '/spolky'];
const APP_ANDROID_COOKIE = 'svj_obal';
const APP_CHANGE_HOUSE = 'spolecnyweb://zmenit-dum';

/**
 * V jaké aplikaci je web otevřený: 'ios', nebo '' (prohlížeč, web z plochy, Android). Značka musí být úplně na konci User-Agentu:
 * spoléhá na to i dokončení přihlášení z aplikace (sso_app_client()).
 */
function app_shell(): string
{
    if (!empty($GLOBALS['APP_SHELL_OFF'])) {
        return '';
    }
    return preg_match('~ SpolecnyWebApp/\d+(\.\d+)* \(ios\)\z~', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'ios' : '';
}
/** Práce na pozadí spuštěná návštěvou (denní úlohy): e-maily a uložené údaje jsou pro všechny, na zařízení návštěvníka nezáleží. */
function app_shell_off(callable $work): void
{
    $GLOBALS['APP_SHELL_OFF'] = true;
    try {
        $work();
    } finally {
        unset($GLOBALS['APP_SHELL_OFF']);
    }
}
/** Je stránka otevřená v aplikaci pro Android? */
function app_android(): bool
{
    return empty($GLOBALS['APP_SHELL_OFF']) && app_shell() === '' && ($_COOKIE[APP_ANDROID_COOKIE] ?? '') === 'android';
}
/**
 * ?aplikace=android v adrese: stránka se otevírá v aplikaci pro Android. ?aplikace=web: skript poznal, že je to běžný prohlížeč.
 * Pod doménou služby platí pro všechny její weby, protože přihlášení vede přes hlavní web. Volá index.php na začátku požadavku.
 */
function app_android_note(array $get): void
{
    $v = $get['aplikace'] ?? '';
    if (!in_array($v, ['android', 'web'], true) || app_shell() !== '') {
        return;
    }
    $_COOKIE[APP_ANDROID_COOKIE] = $v === 'android' ? 'android' : '';
    if (headers_sent()) {
        return;
    }
    $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    $service = platform_enabled() ? platform_domain() : '';
    setcookie(APP_ANDROID_COOKIE, $v === 'android' ? 'android' : '', ['expires' => $v === 'android' ? time() + 365 * 86400 : 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']
        + ($service !== '' && ($host === $service || str_ends_with($host, '.' . $service)) ? ['domain' => $service] : []));
}
/** Adresa pro přechod na jiný web služby (vlastní doména domu): v aplikaci pro Android i s jejím označením. */
function app_android_url(string $url): string
{
    if (!app_android() || preg_match('~[?&]aplikace=~', $url)) {
        return $url;
    }
    [$page, $hash] = explode('#', $url, 2) + [1 => null];
    return $page . (str_contains($page, '?') ? '&' : '?') . 'aplikace=android' . ($hash !== null ? '#' . $hash : '');
}
/** Značka na <body>, kterou čte assets/app.js: data-aplikace jen v aplikaci pro iPhone, data-obal všude jinde ("android", nebo prázdné). */
function app_shell_attr(): string
{
    return app_shell() !== '' ? ' data-aplikace="' . app_shell() . '"' : ' data-obal="' . (app_android() ? 'android' : '') . '"';
}
/** Smí tato stránka nabízet předplatné, kredit a ceny? V aplikacích pro iPhone a Android ne. */
function shop_shown(): bool
{
    return credit_shown() && !(function_exists('obor') && obor() !== '');   // jiný obor než SVJ nemá edice ani ceník
}
/** Smí tato stránka nabízet kredit služeb? Jako shop_shown(), ale i na webu jiného oboru: ten je zdarma a z kreditu platí jen AI. */
function credit_shown(): bool
{
    return app_shell() !== 'ios' && !app_android() && !(function_exists('obor') && obor() !== '' && !obor_live());
}
/**
 * Založení webu otevřené tlačítkem „Můj dům web nemá“ z aplikace (/registrace?aplikace=1, Android i iPhone). Otevírá se v prohlížeči,
 * ale obchody nedovolují vést z aplikace ani na registraci, ze které se jde ke koupi: stránky registrace jsou pak bez ceníku a edic.
 * Zapamatuje se do konce registrace, úvodní stránka a ceník to zruší (signup_app_note()).
 */
function signup_from_app(?string $path = null): bool
{
    return (!empty($_SESSION['signup_app']) || app_android()) && shop_path_in($path ?? (string) ($GLOBALS['PATH'] ?? '/'), ['/registrace']);
}
function signup_app_note(string $path, array $get): void
{
    if ($path === '/registrace' && ($get['aplikace'] ?? '') === '1') {
        $_SESSION['signup_app'] = 1;
    } elseif (in_array($path, ['/', '/cenik'], true)) {
        unset($_SESSION['signup_app']);
    }
}
/** Odkaz na předplatné, kredit nebo ceník (HTML) i s okolním textem; v aplikaci prázdný text. */
function shop_link(string $href, string $label, string $before = '', string $after = '', string $class = ''): string
{
    return shop_shown() ? $before . '<a' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' href="' . e($href) . '">' . e($label) . '</a>' . $after : '';
}
/**
 * Zpráva pro obsluhu: v aplikaci bez výzvy k dobití nebo přechodu na vyšší edici; zbytek věty zůstane.
 * flash() ji volá sama, hlášky u formulářů ji mají přímo u svého textu. Nové znění výzvy patří i sem (hlídá AplikaceObalTest).
 */
function shop_text(string $text): string
{
    if (shop_shown() || credit_shown()) {
        return $text;
    }
    return trim((string) preg_replace([
        '~Dobijte kredit v části Kredit služeb, nebo zvolte~u',
        '~dobijte ho v části Kredit služeb, nebo ~u',
        '~, nebo pro další šablony přejděte na edici \w+~u',
        '~\s*Dobijte ho(?: v administraci)? v části Kredit služeb(?: \([^)]*\))?\.~u',
        '~\s*(?:Dál ji můžete používat s edicí \w+|Edici změníte v Administrace → Předplatné)\.~u',
    ], ['Zvolte', '', '', '', ''], $text));
}
/** Patří adresa v seznamu (začátek adresy, celé části)? */
function shop_path_in(string $path, array $prefixes): bool
{
    foreach ($prefixes as $p) {
        if ($path === $p || str_starts_with($path, $p . '/')) {
            return true;
        }
    }
    return false;
}
/** Stránka webu domu, která se v této aplikaci neukáže. Žádost o smazání webu a její odvolání není nákup, projde. */
function shop_blocked(string $path): bool
{
    $ok = function_exists('obor_live') && obor_live() ? credit_shown() : shop_shown();
    return !$ok && $path !== '/admin/predplatne/zrusit-web' && shop_path_in($path, SHOP_PATHS);
}
/** Stránka hlavního webu služby, která se v této aplikaci neukáže. Registraci otevírá aplikace pro Android v tomtéž prohlížeči: projde, bez cen. */
function shop_site_blocked(string $path): bool
{
    if (app_android() && shop_path_in($path, ['/registrace'])) {
        return false;
    }
    return !shop_shown() && (in_array($path, ['/', '/aplikace'], true) || shop_path_in($path, SHOP_SITE_PATHS));
}
/** Stránka partnerského portálu, která se v této aplikaci neukáže (platba služby; faktury firmy pro SVJ zůstávají). */
function shop_partner_blocked(string $path): bool
{
    return !shop_shown() && ($path === '/fakturace' || shop_path_in($path, ['/fakturace/doklad']));
}
/** Neutrální stránka místo nákupu. Odeslaná platba se neprovede (403). */
function shop_page(string $title = 'Předplatné a kredit', string $message = SHOP_NOTE, ?array $action = null): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
    }
    header('Cache-Control: no-store');
    render('ext/aplikace/bez_nakupu', ['title' => $title, 'message' => $message, 'action' => $action ?? ['/', 'Zpět na úvod']]);
    exit;
}
/** Řádek „Změnit dům“ do nabídky Nastavení (ozubené kolo); jen v aplikaci, odkaz obslouží její obal. */
function app_change_house_row(): string
{
    return app_shell() === '' ? '' : '<a class="app-row" href="' . APP_CHANGE_HOUSE . '"><span class="app-ico">' . icon('building')
        . '</span><span class="app-text"><strong>Změnit dům</strong><small>Vybrat v aplikaci jiný dům</small></span></a>';
}
