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
 * Od 30. 12. 2026 se stejným oznámením ohlašuje i druhá změna, kopie záloh v Cloudflare R2 (DPAZ_CHANGES, klíč 'r2'); má vlastní nastavení
 * dpaz_r2_from a dpaz_r2_sent. Dům s ní může souhlasit předem písemně, třeba e-mailem; den zapíše provozovatel v konzoli (dpaz_r2_agreed,
 * dpaz_r2_record()) a kopie se domu začne ukládat hned. Prvním zápisem začne změna platit i ve veřejném
 * znění: nové weby ji přijmou při založení a nikdo se jich nemusí ptát. Ostatním dosavadním webům platí až po oznámení.
 *
 * Třetí změna (31. 12. 2026, klíč 'zneni'): v konzoli je uložené znění smlouvy z listopadu 2026, které neuvádí čtení dokumentů AI, SMS, Českou poštu
 * ani rejstříky. Celé se nahradí zněním z PLATFORM_DPA stejně jako ostatní změny, až 30 dní po oznámení. Kde už uložený text úplný je,
 * změna se neoznamuje (dpaz_changes()).
 *
 * Nastavení: dpaz_from (den účinnosti pro nové weby a veřejné znění), dpaz_sent (JSON: web => den, kdy mu odešlo oznámení),
 * dpaz_agreed_<web> (den, kdy dům změnu odsouhlasil; kdo to byl, je v záznamech domu a v potvrzení e-mailem).
 */

const DPAZ_DAYS = 30;
/** Kolik sekund smí jedno odeslání trvat (hosting utne požadavek asi po 20 s); zbytek pošle další kliknutí. */
const DPAZ_SECONDS = 10;
const DPAZ_TEXT = 'název příjemce a text odchozích plateb z účtu domu, u kterých má AI navrhnout druh výdaje (bez částek a čísel účtů)';

/** Oznamované změny smlouvy: klíč => předpona nastavení. Souhlas předem se vede zvlášť: s AI dpaz_agreed_<web>, se zálohami dpaz_r2_agreed. */
const DPAZ_CHANGES = ['ai' => 'dpaz', 'r2' => 'dpaz_r2', 'zneni' => 'dpaz_zneni'];
/** Druhá kopie záloh v Cloudflare R2 (app/ext/kopie_lib.php). */
const DPAZ_R2_TEXT = 'Druhá kopie záloh se ukládá u společnosti Cloudflare, Inc. (úložiště R2) na serverech v Evropské unii. Zálohu před odesláním zašifruje server služby a společnost Cloudflare k ní nemá klíč. Kopie se maže po 30 dnech, do té doby v ní mohou zůstat i data, která dům mezitím smazal. '
    . 'Společnost sídlí v USA; pokud by při provozu úložiště došlo k předání údajů mimo Evropskou unii, řídí se Rámcem EU–USA pro ochranu osobních údajů, a kdyby pozbyl platnosti, standardními smluvními doložkami.';

/** Co nového uvádí úplné znění smlouvy; stejná věta je v e-mailu domům i v konzoli. */
const DPAZ_ZNENI_TEXT = 'Smlouva nově vyjmenuje i údaje a zpracovatele u funkcí, které na web postupně přibyly: čtení nahraných dokumentů a překlady umělou inteligencí (služba Claude společnosti Anthropic), '
    . 'SMS, papírové dopisy přes Českou poštu, veřejné rejstříky a přihlášení přes Google, Microsoft, Apple nebo Facebook. Přibude seznam zpracovatelů se sídlem a účelem, kratší lhůta výmazu po skončení služby '
    . 'a pravidlo, že nové účely platí až zapnutím funkce.';
/** Kdy začala platit znění, která konzole neoznamovala: listopadové uložené v produkci a výchozí znění v kódu (PLATFORM_DPA). */
const DPAZ_OLD_DATE = '2026-11-28';
const DPAZ_NEW_DATE = '2027-01-02';

/** Je ve smlouvě ještě starší znění? */
function dpaz_old_text(string $text): bool
{
    return $text !== '' && !str_contains($text, 'čl. 82 GDPR');
}
/** Změny, které se na této instalaci oznamují. */
function dpaz_changes(): array
{
    return array_values(array_filter(array_keys(DPAZ_CHANGES), fn($c) => $c !== 'zneni' || dpaz_old_text(pset('dpa'))));
}
/** Od kdy platí znění, které ukazuje dpaz_contract(): den poslední účinné změny, v domě podle jeho lhůty. */
function dpaz_version(): string
{
    $house = defined('TENANT') && TENANT !== '';
    $days = array_filter(array_map(fn($c) => $house ? dpaz_house_from(TENANT, $c) : dpaz_from($c), array_keys(DPAZ_CHANGES)), fn($d) => $d !== '' && $d <= date('Y-m-d'));
    return max([dpaz_old_text(pset('dpa')) ? DPAZ_OLD_DATE : DPAZ_NEW_DATE, ...$days]);
}

/** Den, od kterého změna platí pro veřejné znění smlouvy, nebo '' (zatím neoznámeno). */
function dpaz_from(string $c = 'ai'): string
{
    $d = pset(DPAZ_CHANGES[$c] . '_from');
    return valid_date($d) ? $d : '';
}
/** Komu a kdy oznámení odešlo: [web => den]. */
function dpaz_sent(string $c = 'ai'): array
{
    $d = json_decode(pset(DPAZ_CHANGES[$c] . '_sent'), true);
    return array_filter(is_array($d) ? $d : [], fn($v) => is_string($v) && valid_date($v));
}
/** Text, kterým se provozovatel domů ptá na souhlas s druhou kopií záloh předem. */
function dpaz_r2_ask(): string
{
    return "Dobrý den,\n\nchceme hned začít ukládat druhou kopii záloh Vašeho webu mimo hosting. Kdyby hosting selhal, data z ní obnovíme.\n\n" . DPAZ_R2_TEXT
        . "\n\nSmlouva o zpracování osobních údajů nám ukládá oznámit takovou změnu " . DPAZ_DAYS . " dní předem. Souhlasíte za společenství, aby platila hned? Stačí odpovědět „souhlasíme“.\n";
}
/** Souhlasy s druhou kopií záloh předem: [web => den zápisu]. */
function dpaz_r2_agreed(): array
{
    $d = json_decode(pset('dpaz_r2_agreed'), true);
    return array_filter(is_array($d) ? $d : [], fn($v) => is_string($v) && valid_date($v));
}
/** Zapnuté weby, kterým druhá kopie záloh ještě neplatí: [web => název]. */
function dpaz_r2_missing(): array
{
    $out = [];
    foreach (pq('SELECT slug, name FROM tenants WHERE active = 1 AND demo = 0 ORDER BY name')->fetchAll() as $t) {
        $from = dpaz_house_from((string) $t['slug'], 'r2');
        if ($from === '' || $from > date('Y-m-d')) {
            $out[(string) $t['slug']] = (string) $t['name'];
        }
    }
    return $out;
}
/** Zapíše písemný souhlas domů s druhou kopií záloh, platí ode dneška. Domům přijde potvrzení. Vrací zapsané weby. */
function dpaz_r2_record(array $slugs): array
{
    $today = date('Y-m-d');
    $new = array_values(array_intersect(array_map(strval(...), array_keys(dpaz_r2_missing())), array_filter($slugs, is_string(...))));
    if (!$new) {
        return [];
    }
    pset_save('dpaz_r2_agreed', (string) json_encode(array_fill_keys($new, $today) + dpaz_r2_agreed()));
    $from = dpaz_from('r2');
    if ($from === '' || $from > $today) {   // kdo web založí po této chvíli, přijme už smlouvu s touto změnou
        pset_save('dpaz_r2_announced', $from === '' ? date('Y-m-d H:i:s') : date('Y-m-d', strtotime($from . ' -' . DPAZ_DAYS . ' days')) . ' 23:59:59');
        pset_save('dpaz_r2_from', $today);
    }
    $reply = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : null;
    foreach ($new as $slug) {
        platform_log('Zapsán souhlas s druhou kopií záloh', $slug);
        foreach (credit_admin_emails($slug) as $to) {
            platform_mail($to, 'Potvrzení: druhá kopie záloh', "Dobrý den,\n\nVaše společenství nám písemně odsouhlasilo změnu smlouvy o zpracování osobních údajů. Platí od " . cz_date($today) . ".\n\n"
                . DPAZ_R2_TEXT . "\n\nPokud to není pravda nebo s tím nesouhlasíte, odpovězte prosím na tento e-mail.\n", $reply);
        }
    }
    return $new;
}
/** Zruší omylem zapsaný souhlas; další kopie už data domu neobsahují. */
function dpaz_r2_forget(string $slug): void
{
    $all = dpaz_r2_agreed();
    if (isset($all[$slug])) {
        unset($all[$slug]);
        pset_save('dpaz_r2_agreed', (string) json_encode($all));
        platform_log('Zrušen souhlas s druhou kopií záloh', $slug);
    }
}
/** Den, kdy dům změnu odsouhlasil sám, nebo ''. Souhlas zrušeného webu neplatí pro nový dům na stejné adrese. */
function dpaz_agreed(string $slug, string $c = 'ai'): string
{
    $d = match ($c) {
        'ai' => pset('dpaz_agreed_' . $slug),
        'r2' => dpaz_r2_agreed()[$slug] ?? '',
        default => '',
    };
    $t = tenant_row($slug);
    return valid_date($d) && $t && substr((string) $t['created_at'], 0, 10) <= $d ? $d : '';
}
/** Den účinnosti pro jeden dům, nebo '' (oznámení mu neodešlo a sám nesouhlasil). Dům založený po oznámení přijal smlouvu, která změnu uvádí. */
function dpaz_house_from(string $slug, string $c = 'ai'): string
{
    if (($agreed = dpaz_agreed($slug, $c)) !== '') {
        return $agreed;
    }
    $from = dpaz_from($c);
    if ($from === '') {
        return '';
    }
    $sent = dpaz_sent($c)[$slug] ?? '';
    if ($sent !== '') {
        return max($from, date('Y-m-d', strtotime($sent . ' +' . DPAZ_DAYS . ' days')));
    }
    $t = tenant_row($slug);
    $announced = pset(DPAZ_CHANGES[$c] . '_announced');
    $announced = $announced !== '' ? $announced : date('Y-m-d', strtotime($from . ' -' . DPAZ_DAYS . ' days')) . ' 23:59:59';
    return $t && (string) $t['created_at'] >= $announced ? max($from, substr((string) $t['created_at'], 0, 10)) : '';
}
/** Platí už změna? V domě podle jeho lhůty, mimo dům podle veřejného znění. Samostatná instalace bez platformy smlouvu s námi nemá. */
function dpaz_active(string $c = 'ai'): bool
{
    if (!function_exists('platform_enabled') || !platform_enabled()) {
        return true;
    }
    $from = defined('TENANT') && TENANT !== '' ? dpaz_house_from(TENANT, $c) : dpaz_from($c);
    return $from !== '' && $from <= date('Y-m-d');
}
/** Smlouva o zpracování ve znění pro dnešek: před účinností s upozorněním na změnu, po ní s doplněným textem. */
function dpaz_contract(string $text): string
{
    return dpaz_contract_zneni(dpaz_contract_ai(dpaz_contract_r2(dpaz_contract_zneni($text, true))), false);
}
/** Úplné znění. $now: po účinnosti nahradí starší text (dřív než ostatní změny, které doplňují nový text); jinak před účinností připojí upozornění a budoucí znění. */
function dpaz_contract_zneni(string $text, bool $now): string
{
    $from = defined('TENANT') && TENANT !== '' ? dpaz_house_from(TENANT, 'zneni') : dpaz_from('zneni');
    if ($from === '' || !dpaz_old_text($text) || $now !== ($from <= date('Y-m-d'))) {
        return $text;
    }
    $new = apns_privacy_dpa(PLATFORM_DPA);
    return $now ? $new : '**Změna od ' . cz_date($from) . ':** smlouva bude mít nové znění, najdete ho na konci stránky. ' . DPAZ_ZNENI_TEXT . "\n\n" . rtrim($text)
        . "\n\n## Nové znění od " . cz_date($from) . "\n" . preg_replace('~^## (\d\. .+)$~mu', '**$1**', $new) . "\n";
}
function dpaz_contract_r2(string $text): string
{
    $from = defined('TENANT') && TENANT !== '' ? dpaz_house_from(TENANT, 'r2') : dpaz_from('r2');
    if ($from === '' || str_contains($text, DPAZ_R2_TEXT)) {
        return $text;
    }
    if ($from > date('Y-m-d')) {
        return '**Změna od ' . cz_date($from) . ':** do článku 4 se doplní další zpracovatel. ' . DPAZ_R2_TEXT . "\n\n" . $text;
    }
    $add = DPAZ_R2_TEXT;
    $since = pset('dpaz_r2_announced');
    if ($since !== '' && !(defined('TENANT') && TENANT !== '') && dpaz_r2_missing()) {   // veřejné znění: dosavadním webům bez souhlasu se kopie ještě neukládá
        $add .= ' U webů založených do ' . cz_date(substr($since, 0, 10)) . ', které s tím předem nesouhlasily, začne ukládání nejdříve ' . DPAZ_DAYS . ' dní po oznámení.';
    }
    $find = 'Údaje jsou uloženy na serverech v Evropské unii.';
    return str_contains($text, $find) ? str_replace($find, $find . ' ' . $add, $text) : rtrim($text) . "\n\n## Doplnění: druhá kopie záloh\n" . $add . "\n";
}
function dpaz_contract_ai(string $text): string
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
/** Stránka Ochrana osobních údajů domu: doplní druhou kopii záloh, a zařazení plateb, jakmile ho dům může používat. Vlastní text výboru se nemění. */
function dpaz_privacy(string $text): string
{
    $end = "\nÚdaje se nepředávají nikomu dalšímu";
    if (function_exists('platform_enabled') && platform_enabled() && dpaz_active('r2') && !str_contains($text, 'Cloudflare')) {
        $text = str_replace($end, "\n- Společnost Cloudflare ukládá na serverech v Evropské unii druhou kopii záloh. Je zašifrovaná a Cloudflare k ní nemá klíč." . $end, $text);
    }
    $find = 'návrh údajů z nahraného dokumentu';
    return dpaz_active() && plan_has('vydaje') && beta_visible('ai-denik') && !str_contains($text, 'odchozích plateb')
        ? str_replace($find, $find . ', návrh druhu výdaje podle příjemce a textu odchozích plateb domu', $text) : $text;
}
/** Stránka Ochrana osobních údajů služby: doplní druhou kopii záloh, jakmile změna platí. */
function dpaz_platform_privacy(string $text): string
{
    $find = 'poskytovatel serverů a služba pro odesílání e-mailů.';
    return dpaz_active('r2') ? str_replace($find, 'poskytovatel serverů, služba pro odesílání e-mailů a společnost Cloudflare, u které je na serverech v Evropské unii zašifrovaná druhá kopie záloh.', $text) : $text;
}
/** Weby, kterým některé oznámení ještě neodešlo: [web => [klíče DPAZ_CHANGES]]. */
function dpaz_waiting_all(): array
{
    $changes = dpaz_changes();
    $sent = array_map(dpaz_sent(...), array_combine($changes, $changes));
    $out = [];
    foreach (pq('SELECT slug FROM tenants WHERE active = 1 AND demo = 0 ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        // Dům založený po oznámení přijal smlouvu, která změnu už uvádí.
        $need = array_values(array_filter($changes, fn($c) => !isset($sent[$c][$slug]) && dpaz_house_from((string) $slug, $c) === ''));
        if ($need) {
            $out[(string) $slug] = $need;
        }
    }
    return $out;
}
/** Weby, které čekají na oznámení jedné změny. */
function dpaz_waiting(string $c = 'ai'): array
{
    return array_map(strval(...), array_keys(array_filter(dpaz_waiting_all(), fn($need) => in_array($c, $need, true))));
}
/** Odešlo už někdy oznámení o všech změnách? */
function dpaz_announced(): bool
{
    return !array_filter(dpaz_changes(), fn($c) => dpaz_from($c) === '');
}
/** Změny do náhledu v konzoli: co ještě některý dům neví, před prvním odesláním všechno. */
function dpaz_preview(): array
{
    $need = array_values(array_unique(array_merge(...array_values(dpaz_waiting_all()) ?: [[]])));
    return $need ?: dpaz_changes();
}
/** E-mail domu; $changes jsou jen změny, o kterých ještě neví. */
function dpaz_mail_text(string $from, array $changes = ['ai', 'r2', 'zneni']): string
{
    $ai = in_array('ai', $changes, true);
    $r2 = in_array('r2', $changes, true);
    $order = array_values(array_intersect(['r2', 'ai', 'zneni'], $changes));
    $head = fn(string $c, string $title): string => count($order) > 1 && in_array($c, $order, true) ? (array_search($c, $order, true) + 1) . '. ' . $title . "\n" : '';
    return "Dobrý den,\n\nod " . cz_date($from) . " doplníme smlouvu o zpracování osobních údajů, kterou s námi má Vaše společenství.\n\n"
        . $head('r2', 'Zálohy') . ($r2 ? DPAZ_R2_TEXT . " Kdyby selhal hosting, data domu z ní obnovíme.\n\n" : '')
        . $head('ai', 'AI v účetním deníku') . ($ai ? 'Umělá inteligence (služba Claude společnosti Anthropic) bude smět číst ' . DPAZ_TEXT . ".\n"
            . "V účetním deníku (edice Premium) pak navrhne, kam platba patří. Spustí se jen tehdy, když o to správce klikne, a návrh vždy potvrzuje člověk. "
            . "Chcete-li ji používat dřív, odsouhlaste ji přímo v deníku. Když ji nechcete, vypněte v administraci webu v Nastavení volbu „Číst nahrané dokumenty“, nebo celou AI.\n\n" : '')
        . $head('zneni', 'Úplnější výčet') . (in_array('zneni', $changes, true) ? DPAZ_ZNENI_TEXT . " Nové znění je na konci smlouvy.\n\n" : '')
        . "Nemusíte nic dělat. Proti změně můžete vznést námitku odpovědí na tento e-mail, a pokud nesouhlasíte, službu do dne účinnosti ukončit.\n\n"
        . "Smlouva: " . platform_url('/zpracovani-udaju') . "\n";
}
/** Odešle domům jeden e-mail se vším, co jim ještě oznámené nebylo. Vrací [počet domů, kterým odešlo, kolik jich zbývá]. */
function dpaz_announce(): array
{
    $waiting = dpaz_waiting_all();
    $houseFrom = date('Y-m-d', strtotime('+' . DPAZ_DAYS . ' days'));
    foreach (dpaz_changes() as $c) {
        if (dpaz_from($c) === '') {
            pset_save(DPAZ_CHANGES[$c] . '_from', $houseFrom);
        }
    }
    $end = microtime(true) + DPAZ_SECONDS;
    $n = 0;
    $reply = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : null;
    foreach ($waiting as $slug => $need) {
        if (microtime(true) > $end) {
            break;
        }
        $slug = (string) $slug;
        $ok = false;
        foreach (credit_admin_emails($slug) as $to) {
            $ok = platform_mail($to, 'Změna smlouvy o zpracování údajů od ' . cz_date($houseFrom), dpaz_mail_text($houseFrom, $need), $reply) || $ok;
        }
        if ($ok) {
            foreach ($need as $c) {   // hned po každém domě, přerušené odeslání nic nepošle dvakrát
                pset_save(DPAZ_CHANGES[$c] . '_sent', (string) json_encode([$slug => date('Y-m-d')] + dpaz_sent($c)));
            }
            $n++;
        }
    }
    return [$n, count($waiting) - $n];
}
