<?php
declare(strict_types=1);

/*
 * GDPR balíček pro SVJ jako správce osobních údajů (návrh #10): vzor záznamů o činnostech zpracování (čl. 30 GDPR)
 * sestavený z toho, co web domu skutečně eviduje, informace o zpracování pro obyvatele a postup ke kamerovému systému.
 * Jde o vzor – výbor si ho má nechat zkontrolovat; právní tituly a lhůty jsou obecné, ne pro konkrétní dům ověřené.
 */

/** Činnosti zpracování podle používaných částí webu: [[název, účel, kategorie údajů, subjekty, právní titul, příjemci, doba uložení], …] */
function gdpr_activities(): array
{
    $has = fn(string $sql) => (bool) one($sql);
    $exists = fn(string $table) => db_has_table(db(), $table);
    $proc = 'provozovatel webu ' . (function_exists('pset') && pset('service_name') !== '' ? pset('service_name') : '') . ' (zpracovatel podle smlouvy o zpracování)';
    $out = [['Evidence vlastníků a členů', 'vedení seznamu členů společenství, svolávání shromáždění, doručování písemností',
        'jméno a příjmení, adresa pro doručování, e-mail, telefon, jednotka a spoluvlastnický podíl', 'vlastníci jednotek (členové)',
        'plnění právní povinnosti (občanský zákoník, nařízení vlády č. 366/2013 Sb.) a plnění stanov', $proc, 'po dobu členství; poté jen údaje potřebné pro uplatnění práv a archivaci']];
    $out[] = ['Účty na webu domu', 'přístup obyvatel k informacím domu, bezpečnost webu', 'jméno, e-mail, přiřazení k jednotce, záznam přihlášení a změn',
        'vlastníci, nájemníci a další uživatelé webu', 'oprávněný zájem na správě domu a bezpečnosti; u nájemníků souhlas s účtem', $proc, 'do zrušení účtu; záznam aktivity omezenou dobu'];
    if ($has('SELECT 1 FROM unit_accounts LIMIT 1') || ($exists('ledger_docs') && $has('SELECT 1 FROM ledger_docs LIMIT 1'))) {
        $out[] = ['Předpisy záloh a platby', 'vybírání záloh a příspěvků, vymáhání dluhů, vyúčtování', 'jednotka, výše předpisu a plateb, dluhy, číslo účtu pro přeplatek',
            'vlastníci jednotek', 'plnění právní povinnosti (občanský zákoník, zákon o účetnictví)', $proc . '; účetní nebo správce domu', 'podle zákona o účetnictví (účetní záznamy zpravidla 5 let, závěrka 10 let)'];
    }
    if ($exists('readings') && $has('SELECT 1 FROM readings LIMIT 1')) {
        $out[] = ['Odečty a spotřeba', 'rozúčtování nákladů na teplo a vodu, měsíční informace o spotřebě', 'stavy měřidel a spotřeba jednotky po měsících',
            'vlastníci a uživatelé jednotek', 'plnění právní povinnosti (zákon č. 67/2013 Sb., vyhláška č. 269/2015 Sb.)', $proc . '; odečtová firma', 'po dobu rozúčtování a lhůt pro námitky'];
    }
    if ($exists('sdi_months') && $has('SELECT 1 FROM sdi_months LIMIT 1')) {
        $out[] = ['Sdílení elektřiny', 'přehled, kolik elektřiny ze střechy domu dostala která jednotka', 'číslo odběrného místa (EAN), jednotka, měsíční součty odběru a sdílené elektřiny',
            'vlastníci a uživatelé jednotek zapojených do sdílení', 'oprávněný zájem na přehledu o společné výrobně (vzor, důvod ověří výbor)', $proc, 'po dobu sdílení; lhůtu stanoví výbor'];
    }
    if ($has('SELECT 1 FROM polls LIMIT 1') || $has('SELECT 1 FROM events WHERE rsvp = 1 LIMIT 1')) {
        $out[] = ['Shromáždění a hlasování', 'svolání, prezence, hlasování a zápis', 'jméno, jednotka, podíl, účast, plná moc, hlas', 'vlastníci jednotek a zmocněnci',
            'plnění právní povinnosti (občanský zákoník – shromáždění, rozhodování per rollam)', $proc, 'trvale jako součást zápisů a dokumentace společenství'];
    }
    $out[] = ['Hlášení závad a žádosti', 'údržba domu a vyřizování požadavků obyvatel', 'jméno, jednotka, popis, fotografie, kontakt', 'obyvatelé domu',
        'oprávněný zájem na správě domu', $proc . '; dodavatelé oprav v nezbytném rozsahu', 'po dobu vyřízení a následné kontroly'];
    if (($exists('unit_rental') && $has('SELECT 1 FROM unit_rental LIMIT 1')) || ($exists('unit_warnings') && $has('SELECT 1 FROM unit_warnings LIMIT 1'))
        || ($exists('breach_links') && $has('SELECT 1 FROM breach_links LIMIT 1'))) {
        $out[] = ['Pronájem bytů a dodržování pravidel domu', 'seznam osob, kterým vlastník přenechal byt k užívání; kontakt pro řešení problémů s krátkodobým pronájmem; hlášení porušení domovního řádu a písemné výstrahy',
            'jméno nájemce, počet osob, období pronájmu, kontakt pro výbor; popis porušení, jednotka, datum doručení výstrahy', 'vlastníci jednotek, nájemci, oznamovatelé porušení',
            'plnění právní povinnosti (§ 1177 a § 1178 občanského zákoníku) a oprávněný zájem na dodržování pravidel domu (§ 1176 a § 1184)', $proc,
            'po dobu pronájmu; hlášení a výstrahy po dobu, kdy mohou být potřeba jako důkaz (vzor – lhůtu stanoví výbor)'];
    }
    if (function_exists('ai_available') && ai_available()) {
        $out[] = ['Pomocník s umělou inteligencí', 'příprava textů a odpovědi obyvatelům podle dokumentů domu', 'text dotazu a údaje potřebné k odpovědi',
            'uživatelé webu', 'oprávněný zájem na správě domu', $proc . '; podzpracovatel Anthropic (služba Claude, data se nepoužívají k trénování)', 'jen po dobu zpracování dotazu; přehled využití podle nastavení'];
    }
    return $out;
}
