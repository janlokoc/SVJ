<?php
declare(strict_types=1);

/*
 * Vzorek cen servisu výtahů pro Hlídač přeplatků (preplatky_lib.php). Opsáno ručně ze smluv a objednávek ve státním registru
 * smluv (smlouvy.gov.cz). Berou se jen ty, kde je výslovně cena za konkrétní výtah i období. Cena = Kč bez DPH za jeden osobní
 * výtah a měsíc, bez zvlášť placených oprav. Plošiny, jídelní a malé nákladní výtahy se nepočítají. Klíč = číslo záznamu v registru.
 * Po doplnění smluv přepočítat HLP_VYTAH; shodu hlídá PreplatkyTest.
 */
const HLP_VYTAH_CENY = [
    40316985 => [800], 40178293 => [650, 900, 900], 38941550 => [994], 40069637 => [994], 38852490 => [1099], 40608390 => [1350],
    40686794 => [1450], 39047582 => [1600], 40456873 => [1780], 40281357 => [3107], 39509577 => [3486],
];
const HLP_VYTAH = ['n' => 13, 'contracts' => 11, 'q1' => 900, 'median' => 1099, 'q3' => 1600, 'as_of' => '2026-12-30'];
