<?php
declare(strict_types=1);

/*
 * Vzorek cen servisu výtahů pro Hlídač přeplatků (preplatky_lib.php). Opsáno ručně ze smluv a objednávek ve státním registru
 * smluv (smlouvy.gov.cz). Berou se jen ty, kde je výslovně cena za konkrétní výtah i období. Cena = Kč bez DPH za jeden osobní
 * výtah a měsíc, i s pravidelnými digitálními službami, bez zvlášť placených oprav. Plošiny, jídelní a malé nákladní výtahy se nepočítají. Klíč = číslo záznamu v registru.
 * Po doplnění smluv přepočítat HLP_VYTAH; shodu hlídá PreplatkyTest.
 */
const HLP_VYTAH_CENY = [
    40316985 => [800], 40178293 => [650, 900, 900], 38941550 => [994], 40069637 => [994], 38852490 => [1099], 40608390 => [1350],
    40686794 => [1450], 39047582 => [1600], 40456873 => [1780], 40281357 => [3107], 39509577 => [3486],
    38853098 => [1049], 36214085 => [1539, 1726], 36164893 => [1383], 36171865 => [1320], 35944509 => [750, 750], 39044054 => [3207],
    40881715 => [2099, 2099, 2099], 36192089 => [1532], 40967747 => [1100], 40789106 => [2200], 39245046 => [1755], 40882499 => [1797, 1869],
];
const HLP_VYTAH = ['n' => 30, 'contracts' => 23, 'q1' => 994, 'median' => 1491, 'q3' => 1869, 'as_of' => '2026-12-30'];
