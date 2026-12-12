<?php
declare(strict_types=1);

/*
 * Profil domu (12/2026, první část návrhu 36): výbor jednou řekne, co v domě je (výtah, plyn, komín, kotelna, hromosvod)
 * a zda vyplácí odměny výboru. Podle toho web:
 *  - v katalogu revizí nabízí jen to, co se domu týká (app/views/ext/revkatalog/form.php),
 *  - upozorní na zákonnou revizi, která k zařízení patří a v evidenci chybí (zdroj autopilota ap_src_profil),
 *  - v kokpitu rozliší „netýká se Vašeho domu“ od „nehlídá se“.
 * Odpověď je ano / ne / nevím (prázdné). Dokud výbor neodpoví, web se chová jako dřív: nic neskrývá a nic nevyčítá.
 * Odpovědi jsou v nastavení domu (klíče prof_*); odměny výboru sdílí nastavení autopilota ap_jmhz.
 */

/** Otázky profilu: klíč => [otázka, upřesnění]. */
const PROFIL_QUESTIONS = [
    'vytah' => ['Je v domě výtah?', 'Osobní nebo nákladní výtah ve společných částech domu.'],
    'plyn' => ['Je v domě plyn?', 'Domovní plynovod nebo plynové spotřebiče ve společných částech.'],
    'komin' => ['Má dům komín nebo spalinové cesty?', 'Odvod spalin od kotlů nebo spotřebičů na plyn či pevná paliva.'],
    'komin_tuha' => ['Jsou na komín napojené spotřebiče na pevná paliva?', 'Kotel, kamna nebo krb na dřevo, uhlí či pelety. Komín od plynových spotřebičů web pozná z otázky na plyn.'],
    'kotelna' => ['Má dům vlastní kotelnu?', 'Zdroj tepla, který patří domu. Dálkové teplo z teplárny sem nepatří.'],
    'kotelna70' => ['Má systém vytápění výkon nad 70 kW?', 'Součet výkonů zdrojů tepla domu. Výkon najdete na štítku kotle nebo v projektu.'],
    'hromosvod' => ['Má dům hromosvod?', ''],
    'odmeny' => ['Vyplácí společenství odměny členům výboru?', 'Pak se každý měsíc podává jednotné měsíční hlášení (JMHZ) a web ho připomene.'],
];
/** Skupina nebo položka katalogu revizí => otázka profilu. Co tu není (elektřina, požární ochrana), týká se každého domu. */
const PROFIL_CATALOG = ['Výtah' => 'vytah', 'Plyn' => 'plyn', 'Komín a spalinové cesty' => 'komin', 'Kotelna' => 'kotelna', 'Hromosvod' => 'hromosvod', 'vytapeni-70kw' => 'kotelna70', 'komin-tuha' => 'komin_tuha'];

/** Odpovědi profilu: klíč => 'ano' | 'ne' | '' (zatím neodpovězeno). */
function profil_get(): array
{
    $out = [];
    foreach (PROFIL_QUESTIONS as $k => $_) {
        $v = setting('prof_' . $k);
        $out[$k] = in_array($v, ['ano', 'ne'], true) ? $v : '';
    }
    if ($out['odmeny'] === '' && setting('ap_jmhz', '0') === '1') {
        $out['odmeny'] = 'ano';   // zapnuté připomínání JMHZ z dřívějška znamená, že odměny vyplácí
    }
    return $out;
}
/** Je profil aspoň zčásti vyplněný? (Dokud není, web nic neskrývá a na chybějící revize neupozorňuje.) */
function profil_filled(): bool
{
    foreach (PROFIL_QUESTIONS as $k => $_) {
        if ($k !== 'odmeny' && in_array(setting('prof_' . $k), ['ano', 'ne'], true)) {
            return true;
        }
    }
    return false;
}
/** Uloží odpovědi z formuláře (jiné hodnoty než ano/ne se uloží jako neodpovězeno). Odměny přepnou i připomínání JMHZ. */
function profil_save(array $in): void
{
    foreach (PROFIL_QUESTIONS as $k => $_) {
        $v = in_array($in[$k] ?? '', ['ano', 'ne'], true) ? (string) $in[$k] : '';
        if ($k === 'kotelna70' && ($in['kotelna'] ?? '') === 'ne') {
            $v = 'ne';   // bez vlastní kotelny není co měřit
        }
        if ($k === 'komin_tuha' && ($in['komin'] ?? '') === 'ne') {
            $v = 'ne';   // bez komína není kam spotřebič napojit
        }
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", ['prof_' . $k, $v]);
        if ($k === 'odmeny' && $v !== '') {
            q("INSERT INTO settings (`key`, value) VALUES ('ap_jmhz', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [$v === 'ano' ? '1' : '0']);
        }
    }
    setting('__reset');
}
/** Týká se položka katalogu revizí domu? 'ano' | 'ne' | '' (nevíme – profil mlčí). Položky bez otázky se týkají každého domu. */
function profil_catalog_applies(string $key, array $item, ?array $profil = null): string
{
    $profil ??= profil_get();
    $q = PROFIL_CATALOG[$key] ?? (PROFIL_CATALOG[$item[0]] ?? null);
    if ($q === null) {
        return 'ano';
    }
    $group = PROFIL_CATALOG[$item[0]] ?? null;
    if ($group !== null && $group !== $q && ($profil[$group] ?? '') === 'ne') {
        return 'ne';   // položka s vlastní otázkou uvnitř skupiny, kterou dům nemá (vytápění nad 70 kW bez kotelny)
    }
    if ($key === 'komin-plyn' && ($profil['komin'] ?? '') !== 'ne' && ($profil['plyn'] ?? '') === 'ne') {
        return 'ne';   // komín od plynových spotřebičů v domě bez plynu
    }
    if ($key === 'komin-plyn' && ($profil['komin'] ?? '') === 'ano' && ($profil['plyn'] ?? '') === '') {
        return '';     // komín je, ale nevíme, jestli od plynu
    }
    return $profil[$q] ?? '';
}
/** Revize z katalogu, které se podle profilu domu týkají a v evidenci chybí: klíč => položka katalogu. */
function profil_missing_revisions(): array
{
    if (!profil_filled() || !function_exists('revize_catalog')) {
        return [];
    }
    $profil = profil_get();
    $have = array_map('mb_strtolower', array_column(all('SELECT title FROM maintenance'), 'title'));
    $out = [];
    foreach (revize_catalog() as $key => $item) {
        if (profil_catalog_applies($key, $item, $profil) === 'ano' && !in_array(mb_strtolower($item[1]), $have, true)) {
            $out[$key] = $item;
        }
    }
    return $out;
}
/** Zdroj „Co je potřeba“: zařízení, které dům má, ale žádná jeho revize se nehlídá. Jedna položka na zařízení. */
function ap_src_profil(string $today): array
{
    if (!ap_has('revize')) {
        return [];
    }
    $groups = [];
    foreach (profil_missing_revisions() as $item) {
        $groups[$item[0]][] = $item[1];
    }
    $out = [];
    foreach ($groups as $group => $titles) {
        $out[] = ap_item('prof:' . md5($group), 'Revize', 'Nehlídá se: ' . $group . ' (' . count($titles) . '×)',
            'Podle profilu domu se Vás týká: ' . implode(', ', $titles) . '. V evidenci revizí to chybí, web proto termín nepřipomene.',
            '', '/admin/revize/katalog', implode('|', $titles), $today);
    }
    return $out;
}
