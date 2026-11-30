<?php
declare(strict_types=1);

/*
 * Novinky (change log) – zapisuje se s KAŽDÝM nasazením do produkce (pravidlo v CLAUDE.md). Nejnovější první.
 * Verze: RRRR.MM.DD.N (datum nasazení do produkce a pořadí v tom dni). Texty pro výbor, ne technicky: co je nového
 * a co tím dům získá. kind: new (novinka), change (změna), fix (oprava). 'pending' => true = zatím jen na stagingu
 * (na produkci se neukazuje; při nasazení se doplní verze a datum a 'pending' se smaže).
 */
return [
    ['version' => '2026.11.30.3', 'date' => '2026-11-30', 'pending' => true, 'title' => 'Rychlejší odpovědi na hlášení', 'items' => [
        ['change', 'Hlášení a nápady vyřizujeme čtyřikrát denně. V edici Premium odpovíme do 4 hodin (hlášení podaná mezi 8. a 20. hodinou), ostatním zpravidla do 24 hodin.'],
    ]],
    ['version' => '2026.11.30.2', 'date' => '2026-11-30', 'title' => 'Hlášení a nápady: jasnější vyřizování', 'items' => [
        ['change', 'Nápady na zlepšení webu dostanou odpověď a stav „Posuzujeme“, dokud o nich provozovatel nerozhodne; o rozhodnutí dáme vědět.'],
        ['change', 'Opravy nahlášených chyb mají vždy kontrolní test a objeví se v Novinkách.'],
    ]],
    ['version' => '2026.11.30.1', 'date' => '2026-11-30', 'title' => 'Doporučení za kredit, víc v Premium, dostupnost služby', 'items' => [
        ['change', 'Doporučení jinému SVJ: obě společenství dostanou 300 Kč do kreditu služeb, jakmile doporučené poprvé zaplatí edici – na AI, kontroly katastru, SMS a další služby.'],
        ['new', 'Edice Premium: převod obsahu ze starého webu za Vás zdarma, 100 použití AI měsíčně v ceně a neomezený počet hlasování.'],
        ['new', 'Novinky: přehled změn služby s číslem verze, v administraci štítek „Co je nového“.'],
        ['new', 'Cílová dostupnost služby 99,5 % měsíčně; větší úpravy jen v ohlášeném servisním okně (úterý nebo čtvrtek 21–23 h) a nikdy během probíhajícího online shromáždění.'],
        ['fix', 'Popisy v části Připravujeme odpovídají ceníku 2027 (katastr za kontrolu, AI a Bank iD z kreditu služeb).'],
    ]],
    ['version' => '2026.11.29.5', 'date' => '2026-11-29', 'title' => 'Edice 2027 – víc funkcí za méně', 'items' => [
        ['new', 'Převod obsahu ze starého webu nebo ze zálohy si můžete udělat sami přes AI asistenta (MCP/API) ve všech edicích; kdo si netroufne, tomu ho převedeme za 900 Kč.'],
        ['change', 'Edice Zdarma: 50 účtů obyvatel, 150 hromadných e-mailů měsíčně a 50 MB na dokumenty.'],
        ['change', 'Plán oprav a fond oprav a rezervace prostor jsou nově i v edici Standard.'],
        ['change', 'Kontroly katastru a lustrace exekucí jsou ve všech edicích a platí se z kreditu služeb.'],
    ]],
    ['version' => '2026.11.29.4', 'date' => '2026-11-29', 'title' => 'Ceník 2027 a jeden kredit služeb', 'items' => [
        ['change', 'Standard 990 Kč a Premium 1 990 Kč ročně bez DPH (příplatek za jednotky nad 50 beze změny).'],
        ['new', 'AI pomocník, asistent, čtení dokumentů i zápis jsou ve všech edicích. V ceně je 15 (Standard), resp. 50 použití měsíčně (Premium), další se platí z kreditu služeb podle náročnosti dotazu.'],
        ['new', 'Jeden kredit služeb pro AI, kontroly katastru, SMS, lustrace, Bank iD i jednorázové hlasování; ve výpisu je u každé položky, kdo a na co ho použil. Dobíjí se od 100 Kč.'],
        ['new', 'Spotřeba AI: přehled, kdo, kdy a na co AI použil.'],
        ['change', 'Kontrola katastru bez ročního poplatku: 149 Kč za list vlastnictví a kontrolu, jak často kontrolovat si zvolí výbor.'],
        ['new', 'Shromáždění online a hybridně ve všech edicích – v edici Zdarma první v roce zdarma.'],
        ['new', 'Hlídání insolvencí vlastníků je spuštěné pro edice Standard a Premium.'],
    ]],
    ['version' => '2026.11.29.3', 'date' => '2026-11-29', 'title' => 'Žádosti a formuláře', 'items' => [
        ['new', 'Obyvatelé podají žádost na webu (telefon, doručovací adresa, počet osob, podnájem, záloha, účet pro přeplatek, dokumenty) a vidí její stav. Po schválení výborem se změna sama zapíše do evidence.'],
        ['new', 'Správcovská firma vidí žádosti ze všech svých domů v partnerském portálu.'],
    ]],
    ['version' => '2026.11.29.2', 'date' => '2026-11-29', 'title' => 'Štítky na zvonky a práce dodavatelů', 'items' => [
        ['new', 'Štítky na zvonky: manželé a rodina jedním jménem („Novákovi“), tisk každého vchodu zvlášť.'],
        ['fix', 'Štítky: z katastru se už netiskne předpona „SJ“.'],
        ['change', '„Úklid a údržba (QR)“ je teď „Práce dodavatelů“ – potvrzení QR kódem pro jakoukoli firmu.'],
        ['fix', 'Nápověda: odkaz na návod Konto bytu z POHODY vedl na nenalezenou stránku.'],
    ]],
    ['version' => '2026.11.29.1', 'date' => '2026-11-29', 'title' => 'Shromáždění online s odpočtem a protokolem hlasování', 'items' => [
        ['new', 'Hlasování online na shromáždění s odpočtem: vlastník potvrdí souhlas, nesouhlas nebo zdržení; může požádat o víc času, předsedající hlasování prodlouží nebo ukončí.'],
        ['new', 'Protokol hlasování: kdo, jak, kdy a odkud hlasoval, včetně historie změn – podklad pro zápis i případný spor.'],
        ['change', 'V sále se hlasuje aktivně; negativní hlasování („kdo se nepřihlásí, je pro“) jen když ho stanovy výslovně připouštějí.'],
        ['change', 'Jednorázové hlasování v edici Zdarma za 500 Kč.'],
    ]],
];
