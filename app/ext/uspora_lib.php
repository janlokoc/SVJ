<?php
declare(strict_types=1);
/** Kalkulačka úspory na úvodní stránce: schovaná na přání provozovatele (12/2026), kód zůstává pro případné vrácení. */
const LANDING_SHOW_SAVINGS = false;

/*
 * Kalkulačka úspory na úvodní stránce služby (12/2026): kolik hodin ročně stojí výbor agenda domu na papíře a v e-mailech,
 * s webem a s webem a AI asistentem. Hodiny = pevná část + část za každý byt (odhad, předpoklady jsou vypsané u kalkulačky).
 * Stejný model počítá server (první zobrazení, bez JavaScriptu) i prohlížeč (data-savings v assets/app.js).
 */

/** Úkol => [popis, předpoklad, [papír: pevně h, h za byt], [web], [web s AI]]. */
const SAVINGS_MODEL = [
    'shromazdeni' => ['Shromáždění', 'pozvánky, prezence, sčítání hlasů podle podílů, zápis; jednou ročně', [6, 0.05], [3, 0], [1.5, 0]],
    'oznameni' => ['Oznámení sousedům', '12 ročně: napsat, vytisknout a vyvěsit, nebo rozeslat', [6, 0.02], [2, 0], [1, 0]],
    'dotazy' => ['Dotazy sousedů', 'kde je dokument, kdy je revize, komu volat; asi 1 dotaz na 2 byty ročně', [0, 0.15], [0, 0.08], [0, 0.03]],
    'spotreba' => ['Informace o spotřebě', 'od 1. 1. 2027 každý měsíc každé jednotce', [6, 0.25], [3, 0], [3, 0]],
    'revize' => ['Revize a termíny', 'hlídat, objednat, uložit zprávu', [4, 0], [1, 0], [1, 0]],
    'vybor' => ['Schůze výboru', '10 ročně: zápis a usnesení, úkoly z nich; AI napíše návrh zápisu z poznámek', [10, 0], [8, 0], [3, 0]],
    'dokumenty' => ['Dokumenty a rozhodování', 'najít ve stanovách, smlouvách a starých zápisech, porovnat nabídky dodavatelů; AI hledá a shrnuje', [8, 0], [5, 0], [1.5, 0]],
];
/** Tisk a obálky na papírovou cestu: Kč za byt a rok (pozvánka, 12 oznámení, informace o spotřebě). */
const SAVINGS_PRINT_PER_UNIT = 30;
const SAVINGS_RATE = 250;   // výchozí hodnota hodiny práce výboru (Kč); návštěvník ji může změnit

/** Součty pro daný počet bytů: ['paper' => [hodiny, Kč], 'web' => […], 'ai' => […]]. */
function savings_totals(int $units, int $rate = SAVINGS_RATE): array
{
    $units = max(2, min(500, $units));
    $out = [];
    foreach (['paper' => 2, 'web' => 3, 'ai' => 4] as $k => $i) {
        $h = 0.0;
        foreach (SAVINGS_MODEL as $m) {
            $h += $m[$i][0] + $m[$i][1] * $units;
        }
        $out[$k] = [round($h), (int) round($h * $rate + ($k === 'paper' ? SAVINGS_PRINT_PER_UNIT * $units : 0), -2)];
    }
    return $out;
}

/** Předpoklad jako text: „6 h“, „0,15 h na byt“, „3 h + 0,05 h na byt“. */
function savings_fmt(array $p): string
{
    $n = fn(float|int $x) => str_replace('.', ',', (string) $x);
    return match (true) {
        $p[1] == 0 => $n($p[0]) . ' h',
        $p[0] == 0 => $n($p[1]) . ' h na byt',
        default => $n($p[0]) . ' h + ' . $n($p[1]) . ' h na byt',
    };
}
