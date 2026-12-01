<?php
declare(strict_types=1);

// Katalog zákonných revizí (app/revize_catalog_data.php): zdroj lhůt a datum ověření.
const REVIZE_CATALOG_SOURCE = 'https://mmr.gov.cz/getmedia/4ba02eb8-0f39-44e8-8e83-df046a198742/Revize-a-kontroly-vybranych-technickych-zarizeni-v-bytovych-domech.pdf.aspx?ext=.pdf';
const REVIZE_CATALOG_CHECKED = '2026-12';

/** Položky katalogu: klíč => [zařízení, úkon, interval v měsících, předpis]. */
function revize_catalog(): array
{
    static $c = null;
    return $c ??= (array) require __DIR__ . '/../revize_catalog_data.php';
}
/** Založí vybrané revize z katalogu (bez duplicit podle názvu); $last = klíč => datum posledního provedení. Vrací počet nových. */
function revize_catalog_add(array $keys, array $last): int
{
    $catalog = revize_catalog();
    $have = array_map('mb_strtolower', array_column(all('SELECT title FROM maintenance'), 'title'));
    $n = 0;
    foreach ($keys as $key) {
        if (!is_string($key) || !isset($catalog[$key]) || in_array(mb_strtolower($catalog[$key][1]), $have, true)) {
            continue;
        }
        [, $title, $months, $rule] = $catalog[$key];
        $d = (string) ($last[$key] ?? '');
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d <= date('Y-m-d') ? $d : null;
        q('INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES (?,?,?,?,?,?)', [$title, '', $d, $months,
            $d ? date('Y-m-d', strtotime($d . ' +' . $months . ' months')) : null, 'Lhůta podle: ' . $rule . ' (přehled MMR). Upravte, pokud projekt, výrobce nebo stanovy určují jinak.']);
        $have[] = mb_strtolower($title);
        $n++;
    }
    return $n;
}
