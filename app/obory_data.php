<?php
declare(strict_types=1);

/*
 * Texty stránek oborů na webu služby (app/ext/obory_lib.php, app/views/ext/obory/stranka.php).
 * „duties“: co, předpis, co s tím web dělá. Tvrdit jen to, co skutečný web opravdu má. Právní tvrzení ověřena ve znění předpisů 27. 12. 2026.
 */
return [
    'honebni' => [
        'h1' => 'Web pro honební společenstvo',
        'lead' => 'Seznam členů s hlasy podle hektarů, valná hromada a rozhodnutí mimo ni na jednom místě. Členové si dokumenty a pozvánky najdou sami.',
        'duties' => [
            ['Vést seznam členů s počtem hlasů a na písemnou žádost vydat členovi do 7 dnů opis', '§ 19 odst. 8', 'Hlasy spočítá z výměry, jeden za každý i započatý hektar.'],
            ['Zpravidla jednou ročně svolat valnou hromadu a dát vědět všem členům', '§ 22 odst. 1 a 2', 'Pozvánka, pořad a potvrzení účasti jsou na webu.'],
            ['Dát návrh nájemní smlouvy a hospodaření k nahlédnutí nejpozději 15 dní předem', '§ 22 odst. 2', 'Připomene den a návrhy ukáže přihlášeným členům.'],
            ['Ověřit, že je přítomna alespoň polovina hlasů, a u důležitých věcí tři čtvrtiny z přítomných', '§ 22 odst. 4 a 5', 'Z přislíbené účasti ukáže, kolik hlasů bude a kolik jich stačí.'],
            ['Uchovat zápisy po celou dobu, kdy společenstvo existuje', '§ 22 odst. 6', 'Zápisy jsou v Dokumentech, veřejně nebo jen pro členy.'],
            ['Rozhodnout mimo valnou hromadu: kdo se ve lhůtě nevyjádří, souhlasí', '§ 22 odst. 7', 'Nevyjádřené hlasy do výsledku započítá a vypíše.'],
        ],
        'law' => 'Paragrafy jsou ze zákona č. 449/2001 Sb., o myslivosti.',
        'ai' => ['Seznam členů i s výměrou přepíše z fotky, PDF nebo tabulky.', 'Z poznámek napíše průběh jednání do zápisu z valné hromady.', 'Ze smlouvy o nájmu honitby vypíše nájemné, dobu a termíny.', 'Shrne dopis od úřadu a najde lhůtu.'],
        'faq' => [['Jak web počítá hlasy?', 'Podle výměry honebních pozemků. Za každý i započatý hektar je jeden hlas, takže 18,35 ha je 19 hlasů.'],
            ['Vede web i mysliveckou evidenci a odlov?', 'Ne. Web je pro vlastníky pozemků a honebního starostu, ne pro uživatele honitby.']],
    ],
    'zahradky' => [
        'h1' => 'Web pro zahrádkářskou osadu',
        'lead' => 'Parcely, odečty vody a elektřiny, platby a členská schůze na jednom místě. Člen vidí svou parcelu a kolik má zaplatit.',
        'duties' => [
            ['Svolat členskou schůzi nejméně jednou do roka', '§ 248 odst. 1 občanského zákoníku', 'Pozvánka, program a potvrzení účasti jsou na webu.'],
            ['Pozvat členy nejméně 30 dnů předem, pokud stanovy neurčí jinak', '§ 249 odst. 1 občanského zákoníku', 'Ukáže den, do kdy má být pozvánka u členů.'],
            ['Mít zápis do 30 dnů po schůzi', '§ 254 odst. 1 občanského zákoníku', 'Připomene den, zápis pak najdou členové v Dokumentech.'],
            ['Pachtovat pozemek od obce nebo státu nejméně na 10 let', '§ 6 odst. 3 zahrádkářského zákona', 'Smlouva je po ruce v Dokumentech.'],
            ['Rozpočítat vodu a elektřinu mezi parcely', 'podle stanov a dohody spolku', 'Spočítá spotřebu z odečtů a platbu za každou parcelu.'],
        ],
        'law' => 'Zahrádkářský zákon je zákon č. 221/2021 Sb., občanský zákoník zákon č. 89/2012 Sb.',
        'ai' => ['Stavy vodoměrů a elektroměrů přečte z fotek.', 'Seznam členů a parcel přepíše z fotky, PDF nebo tabulky.', 'Z pachtovní smlouvy vypíše pachtovné, dobu a termíny.', 'Z poznámek napíše průběh jednání do zápisu ze schůze.'],
        'faq' => [['Kdo má víc parcel, má víc hlasů?', 'Ne. Podle občanského zákoníku má každý člen jeden hlas (§ 252 odst. 1).'],
            ['Kdo zapisuje stav vodoměru?', 'Výbor, pro všechny parcely najednou. Člen pak vidí svou spotřebu a kolik má zaplatit.']],
    ],
    'spolek' => [
        'h1' => 'Web pro spolek',
        'lead' => 'Členové, příspěvky, schůze a akce na jednom místě. Veřejnost uvidí jen to, co jí ukážete.',
        'duties' => [
            ['Svolat členskou schůzi nejméně jednou do roka', '§ 248 odst. 1', 'Pozvánka, program a potvrzení účasti jsou na webu.'],
            ['Pozvat členy nejméně 30 dnů předem, pokud stanovy neurčí jinak', '§ 249 odst. 1', 'Ukáže den, do kdy má být pozvánka u členů.'],
            ['Ověřit, že je přítomna většina členů', '§ 252 odst. 1', 'Z přislíbené účasti ukáže, kolik členů ještě chybí.'],
            ['Mít zápis do 30 dnů po schůzi', '§ 254 odst. 1', 'Připomene den, zápis pak najdou členové v Dokumentech.'],
            ['Uchovat zápisy ze schůzí po celou dobu, kdy spolek existuje', '§ 158a odst. 1', 'Zápisy zůstávají v Dokumentech.'],
        ],
        'law' => 'Paragrafy jsou z občanského zákoníku, zákona č. 89/2012 Sb. Stanovy mohou některá pravidla upravit.',
        'ai' => ['Seznam členů přepíše z fotky, PDF nebo tabulky.', 'Z poznámek napíše průběh jednání do zápisu ze schůze.', 'Shrne dopis od úřadu nebo smlouvu a najde termíny.', 'Napíše nebo zkrátí aktualitu a pozvánku.'],
        'faq' => [['Můžeme hlasovat i mimo schůzi?', 'Ano, když to připouštějí Vaše stanovy (§ 158 odst. 2 občanského zákoníku).'],
            ['Uvidí seznam členů každý?', 'Na webu ho vidí jen vedení. Kdo ho smí vidět, mají určit stanovy (§ 236 odst. 1 občanského zákoníku).']],
    ],
];
