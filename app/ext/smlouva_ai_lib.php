<?php
declare(strict_types=1);

/*
 * Změna smlouvy o zpracování: AI smí číst název příjemce a text odchozích plateb (rozhodnutí provozovatele 30. 12. 2026).
 *
 * Smlouva slibuje oznámit změnu správcům nejméně DPAZ_DAYS dní předem. Proto se nic nezmění nasazením: provozovatel v konzoli
 * odešle oznámení, do dne účinnosti platí dosavadní znění (s upozorněním na změnu) a teprve potom se doplní smlouva
 * i stránka Ochrana osobních údajů a AI v účetním deníku (BETA_FEATURES 'ai-denik') začne domu fungovat.
 * Dům, kterému oznámení neodešlo, AI nemá; po dodatečném odeslání mu běží vlastní lhůta.
 *
 * Dům nemusí čekat (rozhodnutí provozovatele 30. 12. 2026): správce webu může jménem společenství změnu odsouhlasit přímo
 * v účetním deníku a platí mu hned. Lhůta chrání dům, dohodou se strany mohou změnit kdykoli (§ 1901 občanského zákoníku);
 * souhlas je zároveň doložený pokyn správce údajů (čl. 28 odst. 3 písm. a) GDPR). Souhlasit smí ten, kdo za společenství jedná
 * (výbor nebo předseda, § 164 a § 1205), nebo koho k tomu pověřili – potvrzuje to zaškrtnutím.
 *
 * Nastavení: dpaz_from (den účinnosti pro nové weby a veřejné znění), dpaz_sent (JSON: web => den, kdy mu odešlo oznámení),
 * dpaz_agreed_<web> (den, kdy dům změnu odsouhlasil; kdo to byl, je v záznamech domu a v potvrzení e-mailem).
 */

const DPAZ_DAYS = 30;
/** Kolik sekund smí jedno odeslání trvat (hosting utne požadavek asi po 20 s); zbytek pošle další kliknutí. */
const DPAZ_SECONDS = 10;
const DPAZ_TEXT = 'název příjemce a text odchozích plateb z účtu domu, u kterých má AI navrhnout druh výdaje (bez částek a čísel účtů)';

/** Den, od kterého změna platí pro veřejné znění smlouvy, nebo '' (zatím neoznámeno). */
function dpaz_from(): string
{
    $d = pset('dpaz_from');
    return valid_date($d) ? $d : '';
}
/** Komu a kdy oznámení odešlo: [web => den]. */
function dpaz_sent(): array
{
    $d = json_decode(pset('dpaz_sent'), true);
    return array_filter(is_array($d) ? $d : [], fn($v) => is_string($v) && valid_date($v));
}
/** Den, kdy dům změnu odsouhlasil sám, nebo ''. Souhlas zrušeného webu neplatí pro nový dům na stejné adrese. */
function dpaz_agreed(string $slug): string
{
    $d = pset('dpaz_agreed_' . $slug);
    $t = tenant_row($slug);
    return valid_date($d) && $t && substr((string) $t['created_at'], 0, 10) <= $d ? $d : '';
}
/** Den účinnosti pro jeden dům, nebo '' (oznámení mu neodešlo a sám nesouhlasil). Dům založený po oznámení přijal smlouvu, která změnu uvádí. */
function dpaz_house_from(string $slug): string
{
    if (($agreed = dpaz_agreed($slug)) !== '') {
        return $agreed;
    }
    $from = dpaz_from();
    if ($from === '') {
        return '';
    }
    $sent = dpaz_sent()[$slug] ?? '';
    if ($sent !== '') {
        return max($from, date('Y-m-d', strtotime($sent . ' +' . DPAZ_DAYS . ' days')));
    }
    $t = tenant_row($slug);
    $announced = date('Y-m-d', strtotime($from . ' -' . DPAZ_DAYS . ' days'));
    return $t && substr((string) $t['created_at'], 0, 10) > $announced ? $from : '';
}
/** Platí už změna? V domě podle jeho lhůty, mimo dům podle veřejného znění. Samostatná instalace bez platformy smlouvu s námi nemá. */
function dpaz_active(): bool
{
    if (!function_exists('platform_enabled') || !platform_enabled()) {
        return true;
    }
    $from = defined('TENANT') && TENANT !== '' ? dpaz_house_from(TENANT) : dpaz_from();
    return $from !== '' && $from <= date('Y-m-d');
}
/** Smlouva o zpracování ve znění pro dnešek: před účinností s upozorněním na změnu, po ní s doplněným textem. */
function dpaz_contract(string $text): string
{
    $house = defined('TENANT') && TENANT !== '';
    $from = $house ? dpaz_house_from(TENANT) : dpaz_from();
    if ($from === '' || str_contains($text, DPAZ_TEXT)) {
        return $text;
    }
    if ($from > date('Y-m-d')) {
        return "**Změna od " . cz_date($from) . ":** v článku 4 se mezi údaje předávané AI doplní " . DPAZ_TEXT . ".\n\n" . $text;
    }
    $find = 'text nahraného dokumentu, z něhož má AI navrhnout údaje,';
    return str_contains($text, $find) ? str_replace($find, $find . ' ' . DPAZ_TEXT . ',', $text)
        : rtrim($text) . "\n\n## Doplnění: AI v účetním deníku\nPoskytovateli AI služby Anthropic (Claude) se předává také " . DPAZ_TEXT . ".\n";
}
/** Nabídnout domu, aby změnu odsouhlasil hned? Jen Premium se zapnutou AI, které změna ještě neplatí. */
function dpaz_offer(): bool
{
    return function_exists('platform_enabled') && platform_enabled() && defined('TENANT') && TENANT !== '' && !aif_demo() && !dpaz_active()
        && plan_has('vydaje') && beta_stage('ai-denik') !== 'off' && ai_available() && setting_on('ai_docread', true);
}
/** Správce $me odsouhlasil změnu smlouvy jménem společenství. Vrací chybu, nebo null. */
function dpaz_agree(array $me, bool $authorized): ?string
{
    if (!dpaz_offer()) {
        return 'Změnu smlouvy teď není potřeba potvrzovat.';
    }
    if (!$authorized) {
        return 'Potvrďte prosím, že za společenství smíte jednat.';
    }
    $today = date('Y-m-d');
    pset_save('dpaz_agreed_' . TENANT, $today);
    audit('Změna smlouvy o zpracování odsouhlasena', 'AI v účetním deníku: ' . DPAZ_TEXT);
    platform_log('Dům odsouhlasil změnu smlouvy o zpracování', TENANT);
    foreach (credit_admin_emails(TENANT) as $to) {
        platform_mail($to, 'Potvrzení změny smlouvy o zpracování údajů', "Dobrý den,\n\n" . $me['name'] . ' dnes (' . cz_date($today) . ") jménem Vašeho společenství odsouhlasil(a) doplnění smlouvy o zpracování osobních údajů.\n\n"
            . 'Umělá inteligence (služba Claude společnosti Anthropic) smí nově číst ' . DPAZ_TEXT . ". Spustí se jen na kliknutí správce v účetním deníku.\n\n"
            . "Pokud s tím nesouhlasíte, vypněte v administraci webu v Nastavení volbu „Číst nahrané dokumenty“, nebo celou AI.\n\nSmlouva: " . absolute_url('/admin/data-domu/smlouva') . "\n");
    }
    return null;
}
/** Stránka Ochrana osobních údajů domu: doplní zařazení plateb, jakmile ho dům může používat. Vlastní text výboru se nemění. */
function dpaz_privacy(string $text): string
{
    $find = 'návrh údajů z nahraného dokumentu';
    return dpaz_active() && plan_has('vydaje') && beta_visible('ai-denik') && !str_contains($text, 'odchozích plateb')
        ? str_replace($find, $find . ', návrh druhu výdaje podle příjemce a textu odchozích plateb domu', $text) : $text;
}
/** Weby, které oznámení mají dostat a zatím nedostaly. */
function dpaz_waiting(): array
{
    $sent = dpaz_sent();
    $out = [];
    foreach (pq('SELECT slug FROM tenants WHERE active = 1 AND demo = 0 ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        // Dům založený po oznámení přijal smlouvu, která změnu už uvádí.
        if (!isset($sent[$slug]) && dpaz_house_from((string) $slug) === '') {
            $out[] = (string) $slug;
        }
    }
    return $out;
}
function dpaz_mail_text(string $from): string
{
    return "Dobrý den,\n\nod " . cz_date($from) . " doplníme smlouvu o zpracování osobních údajů, kterou s námi má Vaše společenství.\n\n"
        . "Co se mění: umělá inteligence (služba Claude společnosti Anthropic) bude smět číst " . DPAZ_TEXT . ".\n"
        . "Proč: v účetním deníku (edice Premium) pak navrhne, kam platba patří. Spustí se jen tehdy, když o to správce klikne, a návrh vždy potvrzuje člověk.\n\n"
        . "Nemusíte nic dělat. Chcete-li AI používat dřív, odsouhlaste změnu přímo v účetním deníku. Když to nechcete, vypněte v administraci webu v Nastavení volbu „Číst nahrané dokumenty“, nebo celou AI. "
        . "Proti změně můžete také vznést námitku odpovědí na tento e-mail, a pokud nesouhlasíte, službu do dne účinnosti ukončit.\n\n"
        . "Smlouva: " . platform_url('/zpracovani-udaju') . "\n";
}
/** Odešle oznámení domům, které ho ještě nedostaly. Vrací [počet domů, kterým odešlo, kolik jich zbývá]. */
function dpaz_announce(): array
{
    $waiting = dpaz_waiting();
    $houseFrom = date('Y-m-d', strtotime('+' . DPAZ_DAYS . ' days'));
    if (dpaz_from() === '') {
        pset_save('dpaz_from', $houseFrom);
    }
    $sent = dpaz_sent();
    $end = microtime(true) + DPAZ_SECONDS;
    $n = 0;
    $reply = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : null;
    foreach ($waiting as $slug) {
        if (microtime(true) > $end) {
            break;
        }
        $ok = false;
        foreach (credit_admin_emails($slug) as $to) {
            $ok = platform_mail($to, 'Změna smlouvy o zpracování údajů od ' . cz_date($houseFrom), dpaz_mail_text($houseFrom), $reply) || $ok;
        }
        if ($ok) {
            $sent[$slug] = date('Y-m-d');
            pset_save('dpaz_sent', (string) json_encode($sent));   // hned po každém domě, přerušené odeslání nic nepošle dvakrát
            $n++;
        }
    }
    return [$n, count($waiting) - $n];
}
