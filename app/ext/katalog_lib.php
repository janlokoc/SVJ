<?php
declare(strict_types=1);

/*
 * Katalog funkcí s hodnotou pro dům (data v app/catalog_data.php, stránka /funkce). Edice se počítá z PLAN_FEATURES,
 * aby katalog a ceník nemohly říkat něco jiného.
 */

const CATALOG_FOR = ['vybor' => 'Výbor', 'vlastnici' => 'Vlastníci a obyvatelé', 'sprava' => 'Správcovská firma'];

/** Funkci s klíčem 'beta' katalog slíbí, až když ji provozovatel spustil pro všechny a má přístupy ke službě (do té doby je jen v oddílu „Zvažujeme“). */
function catalog_item_live(array $it): bool
{
    return empty($it['beta']) || (beta_stage($it['beta']) === 'on' && beta_ready($it['beta']));
}

/** Skupiny katalogu: [název skupiny => [funkce + 'edition' (nejnižší edice) a 'edition_label']]. */
function catalog(bool $all = false): array
{
    static $cache = [];
    if (isset($cache[(int) $all])) {
        return $cache[(int) $all];
    }
    $out = [];
    foreach ((array) require __DIR__ . '/../catalog_data.php' as $group => $items) {
        foreach ($items as $it) {
            if (!$all && !catalog_item_live($it)) {
                continue;
            }
            $ed = isset($it['plan'], PLAN_FEATURES[$it['plan']]) ? (string) PLAN_FEATURES[$it['plan']][0] : 'free';
            $it['edition'] = $ed;
            $it['edition_label'] = match ($ed) {
                'premium' => 'Edice Premium',
                'standard' => 'Od edice Standard',
                default => 'Všechny edice',
            } . (!empty($it['credit']) ? ' · platí se z kreditu služeb' : '');
            $out[$group][] = $it;
        }
    }
    return $cache[(int) $all] = $out;
}
/** Všechny funkce katalogu v jednom seznamu. $all = i ty, které ještě nejsou spuštěné. */
function catalog_flat(bool $all = false): array
{
    return array_merge(...array_values(catalog($all)));
}

/** Kam vede funkce pro další čtení: [adresa, popis odkazu], nebo null. Popis článku je jeho název v Průvodci. */
function catalog_more(array $it): ?array
{
    $path = (string) ($it['more'] ?? '');
    if ($path === '') {
        return null;
    }
    $slug = str_starts_with($path, '/pruvodce/') ? substr($path, 10) : '';
    if ($slug !== '') {
        return isset(PRUVODCE[$slug]) ? [$path, PRUVODCE[$slug][0]] : null;
    }
    return [$path, 'Víc o tom, jak to funguje'];
}
