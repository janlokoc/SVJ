<?php
declare(strict_types=1);

/*
 * Veřejná kalkulačka „Kolik stojí servis výtahu“ (/cena-servisu-vytahu): porovná zadanou cenu se vzorkem cen
 * ze státního registru smluv (preplatky_vytahy_lib.php). Počítá jen server, nic se neukládá a není potřeba registrace.
 * Vzorek je malý: stránka to říká a neslibuje úsporu. Hranice „patří k dražším“ je stejná jako v Hlídači přeplatků (HLP_VYTAH['q3']).
 */
const KVY_PERIODS = ['mesic' => [1, 'měsíc'], 'ctvrtleti' => [3, 'čtvrtletí'], 'pololeti' => [6, 'půl roku'], 'rok' => [12, 'rok']];
const KVY_VAT = ['0' => 'bez DPH', '12' => 's DPH 12 %', '21' => 's DPH 21 %'];
/** Cena za výtah a měsíc mimo tyto meze je nejspíš překlep nebo špatné období. */
const KVY_ODD = [200, 10000];
/** Konec osy grafu; vyšší cena se ukáže na okraji. */
const KVY_AXIS = 4000;

/** Vstup z adresy (?cena=…&za=…&vytahu=…&dph=…) očištěný na známé hodnoty. */
function kvy_input(array $get): array
{
    $s = fn(string $k): string => is_string($get[$k] ?? null) ? mb_substr(trim($get[$k]), 0, 20) : '';
    return ['cena' => $s('cena'), 'za' => isset(KVY_PERIODS[$s('za')]) ? $s('za') : 'mesic', 'vytahu' => $s('vytahu') === '' ? '1' : $s('vytahu'), 'dph' => isset(KVY_VAT[$s('dph')]) ? $s('dph') : '0'];
}
/** Částka, jak ji lidé píšou: „1 500“, „1.500 Kč“, „1500,-“, „1 499,50“. Nečitelná nebo nekladná = null. */
function kvy_amount(string $s): ?float
{
    $s = (string) preg_replace('/[,.]\s*[-–—]+(?=\s*(kč)?\s*$)/iu', '', $s);
    $s = (string) preg_replace('/(?<=\d)\.(?=\d{3}(\D|$))/', '', $s);
    $v = modf_number($s);
    return $v !== null && is_finite($v) && $v > 0 && $v <= 1e8 ? $v : null;
}
/**
 * Výsledek porovnání: null = zatím nic nezadáno, ['error' => věta, 'field' => pole], nebo
 * ['price' => Kč za výtah a měsíc bez DPH, 'lifts', 'below' => kolik cen ve vzorku je nižších, 'band' => levna|obvykla|draha|divna, 'year' => rozdíl proti prostřední ceně za rok a všechny výtahy].
 */
function kvy_result(array $in): ?array
{
    if ($in['cena'] === '') {
        return null;
    }
    $amount = kvy_amount($in['cena']);
    if ($amount === null) {
        return ['error' => 'Cenu napište číslem, třeba 1 500.', 'field' => 'cena'];
    }
    if (!ctype_digit($in['vytahu']) || (int) $in['vytahu'] < 1 || (int) $in['vytahu'] > 50) {
        return ['error' => 'Počet výtahů napište číslem od 1 do 50.', 'field' => 'vytahu'];
    }
    $lifts = (int) $in['vytahu'];
    $price = $amount / KVY_PERIODS[$in['za']][0] / $lifts / (1 + (int) $in['dph'] / 100);
    $shown = round($price);   // rozhoduje cena, kterou stránka ukáže, ať si výsledek a čísla neodporují
    return ['price' => $shown, 'lifts' => $lifts, 'below' => count(array_filter(kvy_prices(), fn($p) => $p < $shown)),
        'band' => match (true) {
            $shown < KVY_ODD[0] || $shown > KVY_ODD[1] => 'divna',
            $shown > HLP_VYTAH['q3'] => 'draha',
            $shown < HLP_VYTAH['q1'] => 'levna',
            default => 'obvykla',
        }, 'year' => ($shown - HLP_VYTAH['median']) * 12 * $lifts];
}
/** Všechny ceny vzorku od nejnižší. */
function kvy_prices(): array
{
    $v = array_merge(...array_values(HLP_VYTAH_CENY));
    sort($v);
    return $v;
}
/** Kolik cen je nižších, celou větou. */
function kvy_below_text(int $below): string
{
    $n = HLP_VYTAH['n'];
    return match (true) {
        $below === 0 => "Z $n cen ve srovnání není nižší žádná.",
        $below === $n => "Všech $n cen ve srovnání je nižších.",
        $below === 1 => "Z $n cen ve srovnání je nižší jedna.",
        $below < 5 => "Z $n cen ve srovnání jsou nižší $below.",
        default => "Z $n cen ve srovnání je nižších $below.",
    };
}
/** Body grafu: [cena, poloha v %, patro]. Blízké ceny se skládají nad sebe, aby byl vidět každý výtah. */
function kvy_dots(): array
{
    $last = $out = [];
    foreach (kvy_prices() as $p) {
        $x = round(min($p, KVY_AXIS) / KVY_AXIS * 100, 2);
        for ($row = 0; isset($last[$row]) && $x - $last[$row] < 4; $row++);
        $last[$row] = $x;
        $out[] = [$p, $x, $row];
    }
    return $out;
}
