<?php
declare(strict_types=1);

/*
 * Hlídání cen České pošty u dopisů (rozhodnutí provozovatele 29. 12. 2026: ceník pošty hlídat a cenu pro domy podle něj upravit).
 *
 * Odkud cenu bereme: pošta u každého přijatého dopisu vrátí, kolik stál (prvek <cena>, s DPH). Porovná se s cenou, se kterou
 * počítá náš ceník. Zkušební prostředí pošty k tomu použít nejde, u doporučených dopisů má staré ceny (ověřeno 29. 12. 2026),
 * a ceník na webu pošty stroj nepřečte. Změnu tedy poznáme z prvního dopisu odeslaného za novou cenu.
 *
 * Cena pro domy se nikdy nezmění sama: web upozorní provozovatele, navrhne novou a teprve po potvrzení ji oznámí domům.
 * Zdražení platí nejdřív za DOPIS_NOTICE_DAYS dní (obchodní podmínky, změna ceny nejméně 30 dní předem), zlevnění hned.
 */

/** Cena pošty za dopis s jedním listem v haléřích s DPH, se kterou počítají DOPIS_PRICES (pošta 29. 12. 2026: poštovné 26, 79 a 111,30 Kč a tisk). */
const DOPIS_COSTS = ['obyc' => 2927, 'dop' => 8227, 'dod' => 11582];
/** Každý další oboustranný list (tisk, papír a vložení, s DPH). */
const DOPIS_COST_SHEET_H = 225;
/** Menší rozdíl je zaokrouhlení nebo jednostranný list, ne změna ceníku. */
const DOPIS_COST_TOLERANCE_H = 100;
const DOPIS_NOTICE_DAYS = 30;

/** „88.46 Kč“ => 8846; nečitelná nebo nulová cena => 0. */
function dopis_cost_parse(string $s): int
{
    $s = str_replace([' ', "\u{a0}", ','], ['', '', '.'], $s);
    return preg_match('/^(\d{1,5}(?:\.\d{1,2})?)(?:Kč|CZK)?$/u', $s, $m) ? (int) round((float) $m[1] * 100) : 0;
}
/** Cena pošty za jeden list, se kterou teď počítáme. */
function dopis_cost_h(string $type): int
{
    $v = (string) pset('dopis_cost_' . $type . '_h');
    return ctype_digit($v) && (int) $v > 0 ? (int) $v : DOPIS_COSTS[$type];
}
/** Zjištěné a zatím nevyřízené změny: [druh => ['h' => nová cena pošty, 'on' => den dopisu]]. */
function dopis_cost_changes(): array
{
    $d = json_decode((string) pset('dopis_cost_new'), true);
    return array_filter(is_array($d) ? $d : [], fn($c, $t) => isset(DOPIS_TYPES[$t]) && is_array($c) && (int) ($c['h'] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);
}
/** Po přijetí dopisu poštou: liší se jeho cena od té, se kterou počítáme? Na novou změnu upozorní provozovatele jednou. */
function dopis_cost_note(string $type, int $sheets, int $costH, string $on): void
{
    if ($costH <= 0 || !isset(DOPIS_TYPES[$type]) || !function_exists('platform_enabled') || !platform_enabled()) {
        return;
    }
    $one = $costH - max(0, $sheets - 1) * DOPIS_COST_SHEET_H;
    $all = dopis_cost_changes();
    $was = (int) ($all[$type]['h'] ?? 0);
    if (abs($one - dopis_cost_h($type)) < DOPIS_COST_TOLERANCE_H) {
        if ($was) {   // pošta účtuje zase původní cenu
            unset($all[$type]);
            pset_save('dopis_cost_new', $all ? (string) json_encode($all) : '');
        }
        return;
    }
    if ($was && abs($one - $was) < DOPIS_COST_TOLERANCE_H) {
        return;   // o téhle změně už provozovatel ví
    }
    $all[$type] = ['h' => $one, 'on' => $on];
    pset_save('dopis_cost_new', (string) json_encode($all));
    if (filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL)) {
        platform_mail(pset('contact_email'), 'Česká pošta změnila cenu dopisu', "Dobrý den,\n\n" . mb_strtolower(DOPIS_TYPES[$type][0]) . ' dopis stojí u České pošty ' . credit_money($one) . ' s DPH, dosud ' . credit_money(dopis_cost_h($type)) . ".\n"
            . 'Domy za něj platí ' . credit_money(dopis_price_setting('dopis_price_' . $type . '_h')) . ".\n\nCena pro domy se sama nezmění. Návrh nové ceny potvrdíte v konzoli: Obchod a peníze, Ceny pošty.\n");
    }
}
/** Návrh ceny pro domy: stejný rozdíl jako dnes, na celé koruny nahoru. */
function dopis_price_suggest(string $type, int $newCostH): int
{
    return max(100, (int) ceil((dopis_price_setting('dopis_price_' . $type . '_h') + $newCostH - dopis_cost_h($type)) / 100) * 100);
}
/** Ohlášená změna cen: ['from' => den, 'prices' => [klíč => haléře]], nebo null. */
function dopis_price_next(): ?array
{
    if (!function_exists('platform_enabled') || !platform_enabled()) {
        return null;
    }
    $d = json_decode((string) pset('dopis_price_next'), true);
    $p = array_filter(is_array($d['prices'] ?? null) ? $d['prices'] : [], fn($v, $k) => isset(DOPIS_PRICES[$k]) && is_int($v) && $v > 0, ARRAY_FILTER_USE_BOTH);
    return $p && valid_date((string) ($d['from'] ?? '')) ? ['from' => (string) $d['from'], 'prices' => $p] : null;
}
/** Věta pro domy o ohlášené změně, nebo ''. */
function dopis_price_next_text(): string
{
    if (!($n = dopis_price_next())) {
        return '';
    }
    $parts = [];
    foreach (DOPIS_TYPES as $t => [$label]) {
        if (isset($n['prices']["dopis_price_{$t}_h"])) {
            $parts[] = mb_strtolower($label) . ' ' . credit_money($n['prices']["dopis_price_{$t}_h"]);
        }
    }
    return 'Od ' . cz_date($n['from']) . ' se cena mění podle ceníku České pošty: ' . implode(', ', $parts) . '.';
}
/**
 * Provozovatel potvrdil nové ceny (druh => haléře). Zdražení se domům, které dopisy posílají, oznámí e-mailem a začne platit za 30 dní.
 * Vrací [chyba, den platnosti, počet domů, kterým odešlo oznámení].
 */
function dopis_price_change(array $prices): array
{
    $changes = dopis_cost_changes();
    if (!$changes) {
        return ['Žádná změna ceny pošty nečeká.', '', 0];
    }
    if (dopis_price_next()) {
        return ['Jedna změna cen už je ohlášená. Další půjde potvrdit, až začne platit.', '', 0];
    }
    $set = [];
    $up = false;
    foreach ($changes as $t => $c) {
        $h = (int) ($prices[$t] ?? 0);
        if ($h < 100 || $h > 1000000) {
            return ['Vyplňte cenu od 1 do 10 000 Kč: ' . DOPIS_TYPES[$t][0] . '.', '', 0];
        }
        $now = dopis_price_setting("dopis_price_{$t}_h");
        if ($h !== $now) {
            $set["dopis_price_{$t}_h"] = $h;
            $up = $up || $h > $now;
        }
    }
    foreach ($changes as $t => $c) {
        pset_save("dopis_cost_{$t}_h", (string) (int) $c['h']);
    }
    pset_save('dopis_cost_new', '');
    if (!$set) {
        return ['', '', 0];   // cena pro domy zůstává
    }
    if (!$up) {
        foreach ($set as $k => $h) {
            pset_save($k, (string) $h);
        }
        return ['', date('Y-m-d'), 0];
    }
    $from = date('Y-m-d', strtotime('+' . DOPIS_NOTICE_DAYS . ' days'));
    pset_save('dopis_price_next', (string) json_encode(['from' => $from, 'prices' => $set]));
    $n = 0;
    foreach (pq("SELECT DISTINCT l.tenant FROM credit_ledger l JOIN tenants t ON t.slug = l.tenant WHERE l.kind = 'dopis' AND t.active = 1 AND t.demo = 0")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        $ok = false;
        foreach (credit_admin_emails((string) $slug) as $to) {
            $ok = platform_mail($to, 'Změna ceny dopisů poštou od ' . cz_date($from), "Dobrý den,\n\nČeská pošta změnila ceny. " . dopis_price_next_text() . "\nDo té doby platí dosavadní ceny.\n") || $ok;
        }
        $n += $ok ? 1 : 0;
    }
    return ['', $from, $n];
}
/** Denně: ohlášená cena začne v určený den platit. */
function dopis_price_daily(): void
{
    $n = dopis_price_next();
    if ($n && $n['from'] <= date('Y-m-d')) {
        foreach ($n['prices'] as $k => $h) {
            pset_save($k, (string) $h);
        }
        pset_save('dopis_price_next', '');
    }
}
/** Doplní aktuální ceny dopisů do textu na webu služby ({dopis_obyc}, {dopis_dop}, {dopis_dod}). */
function dopis_price_fill(array $texts): array
{
    $map = [];
    foreach (DOPIS_TYPES as $t => $x) {
        $map['{dopis_' . $t . '}'] = credit_money(dopis_price_h($t));
    }
    array_walk_recursive($texts, function (&$s) use ($map): void {
        $s = is_string($s) ? strtr($s, $map) : $s;
    });
    return $texts;
}
