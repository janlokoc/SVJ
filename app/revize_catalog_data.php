<?php
declare(strict_types=1);

/*
 * Katalog zákonných revizí a kontrol v bytovém domě (Revize → Z katalogu). Lhůty podle přehledu MMR „Revize a kontroly
 * vybraných technických zařízení v bytových domech“ (stav k 14. 2. 2024), ověřeno 12/2026 (docs/vyzkum/2026-12.md, kap. 1.3).
 * Lhůty jsou výchozí – projekt, výrobce nebo stanovy mohou určit kratší; výbor je může u revize upravit.
 * klíč => [zařízení, úkon, interval v měsících, předpis]
 */
return [
    'vytah-prohlidka' => ['Výtah', 'Odborná prohlídka výtahu', 3, 'ČSN 27 4002 (veřejně přístupný; s omezeným přístupem 4 měsíce, nákladní 6 měsíců)'],
    'vytah-zkouska' => ['Výtah', 'Odborná zkouška výtahu', 36, 'ČSN 27 4007 (nákladní 6 let)'],
    'vytah-inspekce' => ['Výtah', 'Inspekční prohlídka výtahu', 72, 'ČSN 27 4007, ČSN EN 81-80 (poprvé po 9 letech provozu)'],
    'komin-plyn' => ['Komín a spalinové cesty', 'Kontrola a čištění spalinové cesty (plyn do 50 kW)', 12, 'vyhl. 34/2016 Sb.'],
    'komin-tuha' => ['Komín a spalinové cesty', 'Kontrola spalinové cesty (pevná paliva do 50 kW)', 12, 'vyhl. 34/2016 Sb. (čištění 2–3× ročně podle provozu)'],
    'elektro' => ['Elektřina', 'Revize elektroinstalace (společné prostory)', 60, 'ČSN 33 1500'],
    'hromosvod-kontrola' => ['Hromosvod', 'Vizuální kontrola hromosvodu', 24, 'ČSN EN 62305-3'],
    'hromosvod-revize' => ['Hromosvod', 'Revize hromosvodu', 48, 'ČSN EN 62305-3 (starší instalace podle ČSN 34 1390: 5 let)'],
    'plyn-kontrola' => ['Plyn', 'Kontrola domovního plynovodu', 12, 'NV 191/2022 Sb., ČSN EN 1775'],
    'plyn-revize' => ['Plyn', 'Revize domovního plynovodu', 36, 'NV 191/2022 Sb., ČSN EN 1775'],
    'plyn-spotrebice' => ['Plyn', 'Revize plynových spotřebičů (společné)', 36, 'ČSN 38 6405'],
    'kotelna' => ['Kotelna', 'Kontrola účinnosti kotle (do 100 kW)', 120, 'vyhl. 194/2013 Sb.'],
    'vytapeni-70kw' => ['Kotelna', 'Kontrola systému vytápění nad 70 kW (energetický specialista)', 60, '§ 6a zák. 406/2000 Sb., vyhl. 38/2022 Sb. (výkon zdrojů pro více bytů; nový systém poprvé do 3 let od uvedení do provozu)'],
    'hasicak' => ['Požární ochrana', 'Kontrola hasicích přístrojů', 12, 'vyhl. 246/2001 Sb. (tlaková zkouška vodních a pěnových po 3 letech, ostatních po 5 letech)'],
    'pozarni-prohlidka' => ['Požární ochrana', 'Preventivní požární prohlídka', 12, 'zák. 133/1985 Sb., vyhl. 246/2001 Sb.'],
];
