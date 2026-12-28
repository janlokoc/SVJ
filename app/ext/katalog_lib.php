<?php
declare(strict_types=1);

/*
 * Katalog funkcí s hodnotou pro dům (data v app/catalog_data.php, stránka /funkce). Edice se počítá z PLAN_FEATURES,
 * aby katalog a ceník nemohly říkat něco jiného.
 */

const CATALOG_FOR = ['vybor' => 'Výbor', 'vlastnici' => 'Vlastníci a obyvatelé', 'sprava' => 'Správcovská firma'];

/** Skupiny katalogu: [název skupiny => [funkce + 'edition' (nejnižší edice) a 'edition_label']]. */
function catalog(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $out = [];
    foreach ((array) require __DIR__ . '/../catalog_data.php' as $group => $items) {
        foreach ($items as $it) {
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
    return $out;
}
/** Všechny funkce katalogu v jednom seznamu. */
function catalog_flat(): array
{
    return array_merge(...array_values(catalog()));
}
