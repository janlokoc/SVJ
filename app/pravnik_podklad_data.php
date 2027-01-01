<?php
declare(strict_types=1);

/*
 * Obsah stránky pro právníka, druhé kolo (app/ext/ucetnidotaz_lib.php, druh 'pravnik'). Čte ho právník, ne programátor. Repozitář je veřejný: žádná jména,
 * adresy, údaje domů ani odpovědi právníka. Jen body, které má ještě potvrdit; názvy bodů prvního kola jsou v app/pravnik_kolo1_data.php.
 *
 * Část: ['id', 'title', 'text' => odstavce, 'items' => [klíč bodu => bod]]. Bod: 'title', 'text' => odstavce, 'quote' => doslovné znění k posouzení (odstavce),
 * 'disputed' => proč si nejsme jistí, 'link' => [cesta, text], 'law' => předpisy, 'question' => otázka s odpovědí ano / ne. Klíče neměnit, jsou pod nimi odpovědi;
 * nesmí se shodovat s klíči prvního kola, jinak by bod vypadal jako už zodpovězený.
 *
 * Předpisy čtené 31. 12. 2026 a 1. 1. 2027: zákon č. 89/2012 Sb. ve znění od 1. 1. 2026 (změna od 1. 1. 2027 se uvedených ustanovení netýká) a nařízení (EU) 2016/679.
 */
return [
    ['id' => 'udaje', 'title' => 'Osobní údaje', 'text' => ['U webů domů je správcem údajů společenství a my zpracovatelem. U návštěvníků a zákazníků naší služby jsme správcem my.'], 'items' => [
        'k2-smlouva' => ['title' => 'Nová smlouva o zpracování osobních údajů', 'text' => ['Prosíme o přečtení celého návrhu, má šest krátkých článků. Zatím neplatí. Domům ho oznámíme nejméně 30 dní předem, až ho potvrdíte.',
                'Nově uvádí povahu zpracování, upozornění na protiprávní pokyn, předání mimo Evropskou unii, kdy údaje smažeme a jak se smlouva mění.'],
            'link' => ['smlouva', 'Otevřít návrh smlouvy'], 'law' => 'Nařízení (EU) 2016/679, čl. 28 a čl. 44 až 46.', 'question' => 'Můžeme smlouvu v tomto znění domům oznámit?'],
        'k2-zasady' => ['title' => 'Zásady ochrany osobních údajů', 'text' => ['Zásady jsme přepsali. U každého účelu uvádějí právní důvod, příjemce a dobu uložení. Prosíme o přečtení celého textu.'],
            'link' => ['/ochrana-udaju', 'Ochrana osobních údajů'], 'law' => 'Nařízení (EU) 2016/679, čl. 13, 14 a 21.', 'question' => 'Jsou zásady úplné?'],
    ]],
    ['id' => 'podminky', 'title' => 'Obchodní podmínky', 'text' => ['Smlouvu s námi uzavírá společenství vlastníků nebo družstvo. Změny podmínek oznámíme 30 dní předem spolu s novou smlouvou o zpracování.'], 'items' => [
        'k2-odpovednost' => ['title' => 'Omezení náhrady škody', 'text' => ['Toto znění platí dnes. Dům v edici Zdarma neplatí nic.'],
            'quote' => ['Odpovědnost poskytovatele za škodu je omezena částkou, kterou zákazník za službu zaplatil za posledních 12 měsíců. Omezení se neuplatní u škody způsobené úmyslně nebo z hrubé nedbalosti ani tam, kde to zákon nepřipouští.'],
            'disputed' => 'k omezení práva slabší strany na náhradu újmy se podle § 2898 nepřihlíží. Pokud je společenství slabší stranou, nepomůže podle nás ani vyšší nebo pevný limit.', 'link' => ['/podminky', 'Obchodní podmínky, článek 8'],
            'law' => 'Zákon č. 89/2012 Sb., § 433 odst. 2, § 1194 odst. 1 a § 2898.', 'question' => 'Má smysl omezení v podmínkách nechat?'],
        'k2-kredit' => ['title' => 'Návrh: kdy vrátíme kredit', 'text' => ['Kredit si dům dobíjí předem na placené služby. Místo věty, že se nikdy nevrací, navrhujeme:'],
            'quote' => ['Kredit nepropadá a nelze jej vyplatit v penězích. Ukončí-li poskytovatel provoz služby nebo zákazník službu ukončí proto, že odmítl změnu podmínek, vrátí mu poskytovatel do 30 dnů nevyčerpaný zaplacený kredit a poměrnou část předplatného za nevyužité období. Kredit získaný zdarma se nevrací.'],
            'law' => 'Zákon č. 89/2012 Sb., § 1752, § 1798 a § 1800 odst. 2.', 'question' => 'Obstojí takové ujednání?'],
        'k2-mazani' => ['title' => 'Návrh: smazání nepoužívaného webu', 'text' => ['Platí pro weby zdarma, na které se dlouho nikdo nepřihlásil. Dnešní podmínky slibují upozornění jen zakladateli. Navrhujeme:'],
            'quote' => ['Na chystané smazání předem upozorní e-mailem všechny správce webu, a to 60, 14 a 3 dny předem; přihlášení na web lhůtu ruší. Do smazání si správce může stáhnout úplnou zálohu dat.'],
            'law' => 'Nařízení (EU) 2016/679, čl. 28 odst. 3 písm. g).', 'question' => 'Stačí taková upozornění?'],
    ]],
    ['id' => 'vzory', 'title' => 'Vzor pro výbor', 'text' => [], 'items' => [
        'k2-potvrzeni' => ['title' => 'Komu vydat potvrzení o dluzích při prodeji bytu', 'text' => ['Web předvyplní dluhy na příspěvcích a zálohách ke zvolenému dni a výbor potvrzení podepíše. Zákon podle nás dovoluje vydat ho prodávajícímu a s jeho souhlasem i kupujícímu.'],
            'quote' => ['Potvrzení se vydává pro účely převodu jednotky. Nezahrnuje vyúčtování služeb za období, které ještě nebylo vyúčtováno.'],
            'law' => 'Zákon č. 89/2012 Sb., § 1186 odst. 2 a 3.', 'question' => 'Smí výbor potvrzení se souhlasem prodávajícího vydat i kupujícímu?'],
    ]],
];
