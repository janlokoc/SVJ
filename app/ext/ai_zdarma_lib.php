<?php
declare(strict_types=1);

/*
 * Bezplatné čtení dokumentů (12/2026): každý dům má prvních PAP_FREE_PAGES stránek v Papírech domu a HLP_FREE_DOCS dokladů
 * v hlídači přeplatků. Platí je provozovatel, proto je hlídáno, aby je nikdo nevyčerpal zakládáním mnoha webů:
 *  - jednou na IČO, které ARES vede jako společenství nebo družstvo; smazání a nové založení webu ani změna IČO nic nevrátí,
 *  - až po potvrzení e-mailu zakladatele (bez něj web stejně není veřejný),
 *  - nejvýš AI_FREE_FOUNDER_HOUSES domů na jednoho zakladatele a rok a tolik domů z jedné sítě za 30 dní; domy schválených
 *    správcovských firem se nepočítají,
 *  - všechny domy dohromady nejvýš desetina měsíčního stropu za den, takže jeden den nikdy nevyčerpá celý měsíc.
 * Kdo podmínku nesplní, čte dál z kreditu. Provozovatel dostane při zásahu jednou denně e-mail a vidí ho v kokpitu konzole.
 * Tabulka ai_free drží místo e-mailu a IP adresy jen otisky; otisk sítě se maže po 30 dnech, otisk zakladatele po roce.
 */

const AI_FREE_FOUNDER_HOUSES = 3;
/** Denní strop v Kč, když provozovatel měsíční strop vypnul. */
const AI_FREE_DAY_CZK = 50;

/** Otisk pro porovnání zakladatelů a sítí; bez tajného klíče služby z něj původní údaj nejde dohledat. */
function ai_free_hash(string $what): string
{
    $key = pset('ai_free_key');
    if ($key === '') {
        pq('INSERT INTO platform_settings (key, value) VALUES (?,?) ON CONFLICT(key) DO NOTHING', ['ai_free_key', bin2hex(random_bytes(32))]);
        pset('__reset');
        $key = pset('ai_free_key');
    }
    return substr(hash_hmac('sha256', $what, $key), 0, 32);
}

/** E-mail zakladatele bez obvyklých obměn téže schránky (velikost písmen, +značka, tečky u Gmailu). */
function ai_free_founder(string $email): string
{
    [$user, $domain] = explode('@', mb_strtolower(trim($email)) . '@');
    $user = explode('+', $user)[0];
    if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
        [$user, $domain] = [str_replace('.', '', $user), 'gmail.com'];
    }
    return $user === '' || $domain === '' ? '' : $user . '@' . $domain;
}

/** Síť, ze které požadavek přišel: celá IPv4 adresa, u IPv6 předpona /64 (tu má jedna domácnost). */
function ai_free_net(string $ip): string
{
    $bin = @inet_pton($ip);
    return $bin === false ? '' : bin2hex(strlen($bin) === 16 ? substr($bin, 0, 8) : $bin);
}

/** Záznam tohoto domu. Znovu založený web pokračuje v záznamu svého IČO, když původní web už neexistuje. */
function ai_free_row(): ?array
{
    $row = pq('SELECT * FROM ai_free WHERE slug = ?', [TENANT])->fetch();
    if ($row) {
        return $row;
    }
    $row = pq('SELECT * FROM ai_free WHERE ico = ?', [(string) ares_ico(setting('ico'))])->fetch();
    return $row && !tenant_row((string) $row['slug']) ? $row : null;
}

function ai_free_day_cap(): float
{
    $cap = ai_op_cap();
    return $cap > 0 ? $cap / 10 : (float) AI_FREE_DAY_CZK;
}
function ai_free_day_spent(): float
{
    return (int) pset('ai_free_mczk_' . date('Y-m-d')) / 1000;
}
/** Připočte cenu bezplatného čtení (tisíciny Kč) k dnešku; volá ai_op_track(). */
function ai_free_track(int $n): void
{
    $key = 'ai_free_mczk_' . date('Y-m-d');
    pq("DELETE FROM platform_settings WHERE key LIKE 'ai\\_free\\_mczk\\_%' ESCAPE '\\' AND key <> ?", [$key]);
    pq('INSERT INTO platform_settings (key, value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value = value + ?', [$key, (string) $n, $n]);
    pset('__reset');
    if (ai_free_day_spent() >= ai_free_day_cap()) {
        ai_free_alert('Domy dnes vyčerpaly denní díl bezplatného čtení (' . number_format(ai_free_day_cap(), 0, ',', "\u{a0}") . "\u{a0}Kč).");
    }
}

/** Brání dům, který ještě nezačal, některé pravidlo? Text pro správce, nebo null. */
function ai_free_claim_problem(): ?string
{
    $ico = ares_ico(setting('ico'));
    if ($ico === null) {
        return 'Doplňte k tomu v Nastavení platné IČO domu.';
    }
    if (setting('verify_pending') !== '') {
        return 'Nejdřív potvrďte svůj e-mail odkazem, který jsme Vám poslali.';
    }
    if (setting('ai_free_ne') === $ico) {
        return 'Čtení zdarma je pro společenství a družstva. Podle ARES IČO z Nastavení takovému domu nepatří, zkontrolujte ho.';
    }
    if (pq('SELECT 1 FROM ai_free WHERE ico = ?', [$ico])->fetchColumn()) {
        return 'Čtení zdarma už pro toto IČO využil jiný web.';
    }
    $t = tenant_row(TENANT) ?: [];
    if ((int) ($t['partner_id'] ?? 0) > 0 && ($t['partner_status'] ?? '') === 'active') {
        return null;   // správcovskou firmu schvaluje provozovatel
    }
    $founder = ai_free_founder((string) ($t['owner_email'] ?? ''));
    $net = ai_free_net(client_ip());
    $over = ($founder !== '' && (int) pq('SELECT COUNT(*) FROM ai_free WHERE founder = ? AND at >= ?', [ai_free_hash($founder), date('Y-m-d H:i:s', strtotime('-1 year'))])->fetchColumn() >= AI_FREE_FOUNDER_HOUSES)
        || ($net !== '' && (int) pq('SELECT COUNT(*) FROM ai_free WHERE net = ? AND at >= ?', [ai_free_hash($net), date('Y-m-d H:i:s', strtotime('-30 days'))])->fetchColumn() >= AI_FREE_FOUNDER_HOUSES);
    if ($over) {
        ai_free_alert('Web ' . TENANT . ' chtěl číst zdarma jako čtvrtý dům od stejného zakladatele nebo ze stejné sítě. Nedostal to.');
        return 'Zdarma čteme nejvýš tři domy jednoho zakladatele. Staráte-li se o víc domů, napište nám.';
    }
    return null;
}

/** Proč dům teď zdarma číst nemůže, i když mu ještě něco zbývá (věta pro správce), nebo null. */
function ai_free_problem(): ?string
{
    return match (true) {
        ai_op_error() !== null => ai_op_error(),
        ai_free_day_spent() >= ai_free_day_cap() => 'Dnešní čtení zdarma je pro všechny domy vyčerpané, zítra bude zase k dispozici.',
        ai_free_row() !== null => null,
        default => ai_free_claim_problem(),
    };
}

/** Kolik domu zbývá bez ohledu na dočasné překážky. $kind je 'pages' (Papíry domu) nebo 'docs' (hlídač přeplatků). */
function ai_free_rest(string $kind): int
{
    if (!platform_enabled() || !defined('TENANT') || TENANT === '' || ai_demo() || (!ai_available() && !isset($GLOBALS['AIF_FAKE']))) {
        return 0;
    }
    $row = ai_free_row();
    // Do 30. 12. 2026 se doklady počítaly jen podle adresy webu; co dům už přečetl, zůstává započítané.
    $used = $row ? (int) $row[$kind] : ($kind === 'docs' ? (int) pset('hlp_free_' . TENANT) : 0);
    return max(0, ['pages' => PAP_FREE_PAGES, 'docs' => HLP_FREE_DOCS][$kind] - $used);
}
/** Kolik může dům přečíst zdarma právě teď. */
function ai_free_left(string $kind): int
{
    $rest = ai_free_rest($kind);
    return $rest > 0 && ai_free_problem() === null ? $rest : 0;
}
/** Věta pod formulář, když domu čtení zdarma zbývá, ale něco mu brání; jinak ''. */
function ai_free_note(string $kind): string
{
    return ai_free_rest($kind) > 0 ? (string) ai_free_problem() : '';
}

/** Denně (platform_daily) i při každém novém čtení: otisk sítě zmizí po 30 dnech, otisk zakladatele po roce, jak slibují zásady ochrany údajů. */
function ai_free_cleanup(): void
{
    pq("UPDATE ai_free SET net = '' WHERE net <> '' AND at < ?", [date('Y-m-d H:i:s', strtotime('-30 days'))]);
    pq("UPDATE ai_free SET founder = '' WHERE founder <> '' AND at < ?", [date('Y-m-d H:i:s', strtotime('-1 year'))]);
}
/** Založí záznam domu (první čtení) nebo převezme záznam téhož IČO po smazaném webu. */
function ai_free_claim(): bool
{
    ai_free_cleanup();
    if ($row = ai_free_row()) {
        $row['slug'] === TENANT || pq('UPDATE ai_free SET slug = ? WHERE ico = ?', [TENANT, $row['ico']]);
        return true;
    }
    $ico = (string) ares_ico(setting('ico'));
    $r = ares_by_ico($ico);
    if ($r['ok'] ? $r['subject']['closed'] || !in_array($r['subject']['form'], [ARES_SVJ_FORM, '205'], true) : $r['reason'] === 'nenalezeno') {
        start_setting('ai_free_ne', $ico);   // nedostupný ARES poctivý dům nezastaví
        return false;
    }
    $founder = ai_free_founder((string) ((tenant_row(TENANT) ?: [])['owner_email'] ?? ''));
    $net = ai_free_net(client_ip());
    return pq('INSERT INTO ai_free (slug, ico, founder, net, docs, at) VALUES (?,?,?,?,?,?) ON CONFLICT DO NOTHING',
        [TENANT, $ico, $founder === '' ? '' : ai_free_hash($founder), $net === '' ? '' : ai_free_hash($net), (int) pset('hlp_free_' . TENANT), date('Y-m-d H:i:s')])->rowCount() === 1;
}

/** Zavolá AI zdarma, dokud domu něco zbývá, jinak z jeho kreditu. $by = kolik stránek nebo dokladů volání spotřebuje. */
function ai_free_call(string $kind, int $by, callable $call): array
{
    if (ai_free_left($kind) < 1 || !ai_free_claim()) {
        return $call();
    }
    $count = fn(int $n) => pq("UPDATE ai_free SET $kind = MAX(0, $kind + ?) WHERE slug = ?", [$n, TENANT]);
    $count($by);   // předem, ať dvě okna naráz nepřečtou víc
    $GLOBALS['AI_FREE_READING'] = true;
    try {
        $r = ai_operator_pays($call);
    } finally {
        unset($GLOBALS['AI_FREE_READING']);
    }
    if (!isset($r['text'])) {
        $count(-$by);
    }
    return $r;
}

/** Upozornění na neobvyklé čerpání: jednou denně e-mail a záznam; kokpit konzole ho ukazuje ten den. */
function ai_free_alert(string $what): void
{
    $today = date('Y-m-d');
    if (str_starts_with(pset('ai_free_alert'), $today)) {
        return;
    }
    pset_save('ai_free_alert', $today . ' ' . $what);
    platform_log('Bezplatné čtení: neobvyklé čerpání', $what);
    $to = pset('contact_email');
    if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
        platform_mail($to, 'Bezplatné čtení dokumentů: neobvyklé čerpání', "Dobrý den,\n\n" . $what . "\n\nOstatní domy čtou dál z kreditu a zítra znovu i zdarma. "
            . "Podívejte se v konzoli do Zákazníků na nejnovější weby. Denní díl je desetina měsíčního stropu AI, který změníte v Nastavení služby: " . platform_url('/sprava/nastaveni#ai-pojistky') . "\n");
    }
}
/** Dnešní upozornění pro kokpit, nebo ''. */
function ai_free_alert_today(): string
{
    $a = pset('ai_free_alert');
    return str_starts_with($a, date('Y-m-d') . ' ') ? substr($a, 11) : '';
}
