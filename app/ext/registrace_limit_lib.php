<?php
declare(strict_types=1);

/*
 * Ochrana registrace před hromadným zakládáním webů (12/2026).
 *  - Z jedné IP adresy nejvýš SIGNUP_IP_LIMIT webů za 24 hodin (dřív přímo v app/platform_site.php).
 *  - Celkový strop: nejvýš signup_daily_cap webů za 24 hodin ze všech adres dohromady (konzole → Nastavení služby →
 *    Služba a registrace; 0 = bez stropu). Chrání před útokem, který adresy střídá. Po dosažení se registrace do uvolnění
 *    místa odmítají a provozovatel dostane jednou denně e-mail; v konzoli to ukáže kokpit.
 * Tabulka signups (ip, at) drží jen posledních 24 hodin.
 */

const SIGNUP_IP_LIMIT = 3;

/** Celkový strop nových webů za 24 hodin (0 = vypnuto). */
function signup_daily_cap(): int
{
    return pset_int('signup_daily_cap', 0, 100000);
}

/** Kolik webů vzniklo za posledních 24 hodin: [z této adresy, celkem]. Starší záznamy smaže. */
function signup_counts(?string $ip = null, ?int $now = null): array
{
    $now ??= time();
    pq('DELETE FROM signups WHERE at < ?', [$now - 86400]);
    return [(int) pq('SELECT COUNT(*) FROM signups WHERE ip = ?', [$ip ?? client_ip()])->fetchColumn(),
        (int) pq('SELECT COUNT(*) FROM signups')->fetchColumn()];
}

/** Brání limit další registraci? Vrací [klíč statistiky, text pro návštěvníka], nebo null. */
function signup_limit_problem(?string $ip = null, ?int $now = null): ?array
{
    [$mine, $all] = signup_counts($ip, $now);
    if ($mine >= SIGNUP_IP_LIMIT) {
        return ['chyba:limit', 'Z Vaší adresy už dnes vznikly tři weby. Zkuste to prosím zítra, nebo nám napište.'];
    }
    $cap = signup_daily_cap();
    if ($cap > 0 && $all >= $cap) {
        signup_cap_alert($all, $cap, $now);
        $mail = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : '';
        return ['chyba:strop', 'Dnes se zaregistrovalo neobvykle mnoho webů, proto jsme nové registrace na chvíli pozastavili. Zkuste to prosím zítra'
            . ($mail !== '' ? ', nebo nám napište na ' . $mail : '') . '.'];
    }
    return null;
}

/** Zapíše novou registraci (po založení webu nebo žádosti o přípravu). */
function signup_record(?string $ip = null, ?int $now = null): void
{
    pq('INSERT INTO signups (ip, at) VALUES (?,?)', [$ip ?? client_ip(), $now ?? time()]);
}

/** Upozornění provozovateli na dosažený strop: jednou za den e-mail a záznam; kokpit ho ukazuje ten den. */
function signup_cap_alert(int $all, int $cap, ?int $now = null): void
{
    $today = date('Y-m-d', $now ?? time());
    if (pset('signup_cap_alert') === $today) {
        return;
    }
    pset_save('signup_cap_alert', $today);
    platform_log('Registrace: dosažen denní strop', $all . ' webů za 24 hodin, strop ' . $cap);
    $to = pset('contact_email');
    if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
        platform_mail($to, 'Registrace pozastaveny: dosažen denní strop ' . $cap . ' webů',
            "Za posledních 24 hodin vzniklo $all nových webů, což je nastavený strop ($cap). Další registrace web odmítá, dokud starší z nich nevypadnou z 24hodinového okna.\n\n"
            . "Pokud jde o skutečný zájem, zvyšte strop v konzoli: Provoz → Nastavení služby → Služba a registrace (0 = bez stropu).\n"
            . "Pokud jde o zneužití, podívejte se v konzoli do Zákazníků na nejnovější weby a do Záznamů.\n\n" . platform_url('/sprava/nastaveni'));
    }
}

/** Je strop právě dosažený? Pro kokpit konzole (nic nemaže ani neposílá). */
function signup_cap_reached(?int $now = null): bool
{
    $cap = signup_daily_cap();
    return $cap > 0 && (int) pq('SELECT COUNT(*) FROM signups WHERE at >= ?', [($now ?? time()) - 86400])->fetchColumn() >= $cap;
}
