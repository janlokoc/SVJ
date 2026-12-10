<?php
declare(strict_types=1);

/*
 * Hlídání dodavatelů ve veřejných rejstřících (Výdaje, funkce Faktury a výdaje).
 *
 * U dodavatelů z faktur (DIČ ve tvaru CZ + 8 číslic = IČO firmy) web jednou týdně ověří v ARES, jestli firma nezanikla,
 * není v likvidaci a nevede se proti ní insolvenční řízení. Ověřeno 12/2026 na odpovědích ARES: základní záznam
 * (/ekonomicke-subjekty/{ičo}: datumZaniku, seznamRegistraci.stavZdrojeIr = AKTIVNI = zápis v insolvenčním rejstříku)
 * a záznam veřejného rejstříku (/ekonomicke-subjekty-vr/{ičo}: stavSubjektu, insolvence, ostatniSkutecnosti). Ověřeno na
 * skutečné firmě v likvidaci: pole „likvidace“ bývá prázdné, likvidaci prozradí název „… v likvidaci“ a zápis
 * „vstupuje do likvidace“ v ostatních skutečnostech. Položka rejstříku platí, dokud nemá datum výmazu.
 * Při zhoršení stavu přijde správcům e-mail; u nezaplacených faktur dodavatele se ukáže upozornění. Data jsou veřejná a
 * zdarma; dotazů je málo (nejvýš SUPW_PER_DAY IČO denně, každé jednou za SUPW_EVERY_DAYS dní).
 */

const SUPW_EVERY_DAYS = 7;
const SUPW_PER_DAY = 15;
const SUPW_STATES = ['ok' => 'v pořádku', 'bad' => 'pozor', 'unknown' => 'nepodařilo se ověřit'];

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'supw_ready', 'tables' => ['supw_firms']];
$GLOBALS['EXT_DAILY'][] = 'supw_daily';

function supw_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    aif_create($pdo, 'supw_firms', ['ico' => 's', 'name' => 's', 'state' => 's', 'text' => 's', 'checked_at' => 's', 'notified' => 's'], 'ico');
}

/** IČO z DIČ faktury: jen firmy (CZ + 8 číslic s platnou kontrolní číslicí); DIČ fyzické osoby (rodné číslo) se nehlídá. */
function supw_ico_from_dic(string $dic): ?string
{
    return preg_match('/^CZ(\d{8})$/', strtoupper(trim($dic)), $m) ? ares_ico($m[1]) : null;
}

/** Hlídané firmy: dodavatelé nezaplacených faktur a faktur z posledního roku. [ičo => název dodavatele] */
function supw_targets(?string $today = null): array
{
    vyd_ready();
    $since = date('Y-m-d', strtotime(($today ?? date('Y-m-d')) . ' -1 year'));
    $out = [];
    foreach (all("SELECT supplier_dic, supplier_name FROM vyd_invoices WHERE supplier_dic <> '' AND (status <> 'paid' OR issued_on >= ?) ORDER BY id DESC", [$since]) as $r) {
        if (($ico = supw_ico_from_dic((string) $r['supplier_dic'])) && !isset($out[$ico])) {
            $out[$ico] = (string) $r['supplier_name'];
        }
    }
    return $out;
}

/** Platná položka rejstříku (likvidace, insolvence…): pole záznamů, z nichž aspoň jeden nemá datum výmazu. */
function supw_active(mixed $items): bool
{
    if (!is_array($items) || !$items) {
        return false;
    }
    $list = array_is_list($items) ? $items : [$items];
    foreach ($list as $x) {
        if (!is_array($x) || empty($x['datumVymazu'])) {
            return true;
        }
    }
    return false;
}

/** Stav firmy podle ARES: ['ok'|'bad'|'unknown', věta pro výbor, název firmy]. */
function supw_check(string $ico): array
{
    $basic = ares_request('/ekonomicke-subjekty/' . $ico);
    if ($basic === null) {
        return ['unknown', 'ARES teď neodpovídá, zkusíme to znovu.', ''];
    }
    if (!$basic || empty($basic['ico'])) {
        return ['bad', 'IČO ' . $ico . ' v ARES není – firma s tímto IČO neexistuje. Zkontrolujte DIČ na faktuře.', ''];
    }
    $name = trim((string) ($basic['obchodniJmeno'] ?? ''));
    $problems = [];
    if (!empty($basic['datumZaniku'])) {
        $problems[] = 'firma zanikla ' . cz_date((string) $basic['datumZaniku']);
    }
    if (preg_match('/\bv\s+likvidaci\b/iu', $name)) {
        $problems[] = 'je v likvidaci';   // ověřeno 12/2026: firma v likvidaci má v ARES název s „v likvidaci“, pole likvidace bývá prázdné
    }
    if (($basic['seznamRegistraci']['stavZdrojeIr'] ?? '') === 'AKTIVNI') {
        $problems[] = 'je zapsaná v insolvenčním rejstříku';
    }
    if (($basic['seznamRegistraci']['stavZdrojeVr'] ?? '') === 'AKTIVNI') {
        $vr = ares_request('/ekonomicke-subjekty-vr/' . $ico);
        foreach ((array) ($vr['zaznamy'] ?? []) as $z) {
            if (!empty($z['primarniZaznam']) || count((array) $vr['zaznamy']) === 1) {
                $liq = supw_active($z['likvidace'] ?? null);
                foreach ((array) ($z['ostatniSkutecnosti'] ?? []) as $o) {
                    if (is_array($o) && empty($o['datumVymazu']) && preg_match('/vstupuje\s+do\s+likvidace|zrušení\s+společnosti\s+s\s+likvidací|vstoupila\s+do\s+likvidace/iu', (string) ($o['hodnota'] ?? ''))) {
                        $liq = true;
                    }
                }
                if ($liq && !in_array('je v likvidaci', $problems, true)) {
                    $problems[] = 'je v likvidaci';
                }
                if (supw_active($z['insolvence'] ?? null) && !in_array('je zapsaná v insolvenčním rejstříku', $problems, true)) {
                    $problems[] = 'má v obchodním rejstříku zapsané insolvenční řízení';
                }
                if (($z['stavSubjektu'] ?? 'AKTIVNI') !== 'AKTIVNI' && empty($basic['datumZaniku'])) {
                    $problems[] = 'není v obchodním rejstříku aktivní';
                }
            }
        }
    }
    if ($problems) {
        return ['bad', 'Podle ARES ' . ($name !== '' ? $name . ' ' : '') . implode(', ', array_unique($problems)) . '. Před zaplacením nebo prodloužením smlouvy to s dodavatelem vyjasněte.', $name];
    }
    return ['ok', 'Firma je podle ARES aktivní, bez likvidace a insolvence.', $name];
}

/** Ověří jednu firmu a uloží výsledek; při zhoršení na „pozor“ pošle správcům e-mail (jednou). Vrací uložený řádek. */
function supw_refresh(string $ico, string $supplier = ''): array
{
    supw_ready();
    [$state, $text, $name] = supw_check($ico);
    $prev = one('SELECT * FROM supw_firms WHERE ico = ?', [$ico]);
    if ($state === 'unknown' && $prev) {
        q('UPDATE supw_firms SET checked_at = ? WHERE ico = ?', [date('Y-m-d H:i:s'), $ico]);   // výpadek ARES nemaže poslední známý stav
        return one('SELECT * FROM supw_firms WHERE ico = ?', [$ico]);
    }
    $notified = (string) ($prev['notified'] ?? '');
    if ($state === 'bad' && $notified !== $text) {
        $body = "Hlídání dodavatelů na webu " . site('name') . ":\n\n" . ($supplier !== '' ? "Dodavatel: $supplier (IČO $ico)\n" : "IČO: $ico\n") . $text
            . "\n\nFaktury tohoto dodavatele: " . url('/admin/vydaje') . "\n";
        foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
            send_mail((string) $a['email'], 'Upozornění na dodavatele – ' . site('name'), $body);
        }
        $notified = $text;
    } elseif ($state === 'ok') {
        $notified = '';
    }
    q('DELETE FROM supw_firms WHERE ico = ?', [$ico]);
    q('INSERT INTO supw_firms (ico, name, state, text, checked_at, notified) VALUES (?,?,?,?,?,?)', [$ico, mb_substr($name !== '' ? $name : $supplier, 0, 191), $state, mb_substr($text, 0, 500), date('Y-m-d H:i:s'), $notified]);
    return one('SELECT * FROM supw_firms WHERE ico = ?', [$ico]);
}

/** Uložený stav firmy podle DIČ faktury, nebo null (nehlídá se / ještě neověřeno). */
function supw_for_dic(string $dic): ?array
{
    $ico = supw_ico_from_dic($dic);
    if ($ico === null) {
        return null;
    }
    supw_ready();
    return one('SELECT * FROM supw_firms WHERE ico = ?', [$ico]) ?: null;
}

/** Denně: firmy neověřené déle než SUPW_EVERY_DAYS dní, nejvýš SUPW_PER_DAY. Vrací počet ověřených. */
function supw_daily(?string $now = null): int
{
    if (!function_exists('plan_has') || !plan_has('vydaje') || !function_exists('ares_request')) {
        return 0;
    }
    supw_ready();
    $limit = date('Y-m-d H:i:s', strtotime(($now ?? date('Y-m-d H:i:s')) . ' -' . SUPW_EVERY_DAYS . ' days'));
    $n = 0;
    foreach (supw_targets(substr($now ?? date('Y-m-d'), 0, 10)) as $ico => $supplier) {
        if ($n >= SUPW_PER_DAY) {
            break;
        }
        $last = (string) val('SELECT checked_at FROM supw_firms WHERE ico = ?', [$ico]);
        if ($last !== '' && $last >= $limit) {
            continue;
        }
        supw_refresh((string) $ico, $supplier);
        $n++;
    }
    return $n;
}
