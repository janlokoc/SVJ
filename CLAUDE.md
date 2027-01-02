# Pravidla pro vývoj webu SVJ

- Komunikace s provozovatelem česky, formálně (Vy), stručně; poctivě rozlišovat „ověřeno“ a „neověřeno“.
- Vývoj jen na větvi `claude/svj-web-redesign-admin-1m52yt` (staging). `main` je produkce.
  Postup: změna jde jen na staging → počkat na zelené testy a nasazení stagingu v GitHub Actions → zkontrolovat
  změněné stránky na staging.spolecnyweb.cz → **zeptat se provozovatele tlačítkem v chatu** (AskUserQuestion,
  volby „Nasadit do produkce“ / „Zatím ne“) se stručným výčtem změn. Do `main` jen po kliknutí na „Nasadit do produkce“;
  souhlas platí jen pro ten jeden výčet změn.
  **Před každou otázkou na nasazení poslat snímky změněných obrazovek** (rozhodnutí provozovatele 12/2026): stránka
  „Náhledy před nasazením“ s odkazem přímo v textu otázky (dialog s otázkou obrázky neukáže). Každá změna zvlášť:
  nejdřív krátké shrnutí a co je ověřeno, hned pod ním její snímek; u snímku uvést, zda je ze stagingu, nebo z lokální kopie. Změny bez viditelné obrazovky (jen logika, konfigurace) snímek nepotřebují – uvést to.
  **Drobnosti se neschvalují jednotlivě** (rozhodnutí provozovatele 13. 12. 2026): malé úpravy se nechají na stagingu a otázka
  na nasazení přijde jednou za celý balík, se snímky všech změn pohromadě. Samostatně jen oprava, která nesnese odklad
  (něco rozbitého v produkci).
  Druhá cesta (od 12/2026, rozhodnutí provozovatele): naplánovaní agenti (`docs/agenti.md`) připraví vydání v konzoli
  (Agenti → Ke schválení) a provozovatel ho schválí tlačítkem „Nasadit do produkce“. Nasadí ho workflow `vydani.yml`
  (ověří schválený commit, testy, `composer audit`; `main` posune jen dopředu). Agent sám do `main` nepushuje nikdy.
- **Co musí udělat provozovatel** (nastavení na serveru, účty u služeb, secrets na GitHubu, ruční kroky): vždy i jako úkol
  v konzoli → Co je potřeba zařídit (`app/operator_todo_data.php`) s podrobným postupem; stav web pozná sám, jinak
  tlačítko „Hotovo“ (`OPERATOR_TODO_MANUAL`). Úkol, který nesouvisí se změnou kódu, přidat nebo upravit rovnou přes MCP konzole
  (`list_todos`, `save_todo`, `set_todo_status`), bez nasazení (rozhodnutí provozovatele 2. 1. 2027). Instrukce v chatu nestačí – úkol nesmí zapadnout. Před koncem práce
  zkontrolovat, že každý požadavek na provozovatele tam je.
- Ceny se uvádějí jen bez DPH (i na veřejném ceníku, rozhodnutí provozovatele 11/2026); DPH se dopočítá až na faktuře.
  Platí jen, dokud je provozovatel plátce DPH (Nastavení služby → Faktury a DPH). **U neplátce stojí cena sama**, bez „bez DPH“, a že
  není plátce, řekne nejvýš jedna věta na stránce (`vat_note()`). U našich cen proto nikdy nepsat „bez DPH“ napevno, vždy přes `bez_dph()`
  nebo `price_text()`; hlídá `CenyDphTest`.

## AI na webu (od 12/2026 závazné, rozhodnutí provozovatele)

- U každé nové stránky a funkce zvážit, kde může výboru pomoci AI (napsat nebo uhladit text, vytěžit dokument, shrnout,
  navrhnout pořadí), a pomoc tam nabídnout. AI se platí z kreditu služeb; cenu uvést (u plátce „bez DPH“, `bez_dph()`).
- Kde AI umí pomoci, web to řekne i domu bez kreditu: jedna věta, co AI udělá, orientační cena a odkaz na dobití
  (`ai_budget_note()` v `app/ai_lib.php`, u textových polí `app/views/admin/_ai.php`). Kde výbor AI vypnul, web ji nenabízí.
- Služby placené z kreditu jsou ve všech edicích (rozhodnutí provozovatele 12/2026); edice se liší jen tím, kolik je v ceně.
  Rozdělení edic: Zdarma = zákonné povinnosti výboru, Standard = pohodlí a každodenní používání, Premium = napojení
  na jiné systémy a peníze (API a MCP, účetnictví, platby, faktury). Hlídá `EdiceRozdeleniTest`.
  Edice Zdarma zůstává jen pro zákonné povinnosti výboru; novou hodnotu (pohodlí, napojení) přidávat do Standardu a Premium.
- Měsíční doporučení AI na stránce Co je potřeba se připravuje vždy prvního dne v měsíci a je pro domy zdarma.

## Standard vzhledu (od 2. 1. 2027 závazné, rozhodnutí provozovatele)

Platí pro každou novou i upravovanou obrazovku webu domu, konzole i partnerského portálu. Podrobnosti, výjimky a co je zatím
jen návrh: `docs/standard-vzhledu.md`. Hlídá `StandardVzhleduTest`, `PrazdneStrankyTest` a `TlacitkaTest`.

- **Prázdná stránka** přes `empty_state()`: co tu bude a k čemu, řádky označené „Příklad“, jediný první krok. Bez hledání, filtrů,
  nulových součtů a hlavičky tabulky. Kdo přidávat nesmí, tlačítko nemá; na telefonu se přidává pod +.
- **Hlavní údaj první a největší.** Tři velikosti písma, mezery 8, 16 a 24 px, jeden tvar rohů (`--radius`).
- **Výrazná barva jen na tom, na čem záleží.** Chyba, dluh a termín po lhůtě mají dál vlastní barvu a vždy i slovo.
- **Tlačítko = sloveso a věc** („Uložit smlouvu“), nikdy samotné „Uložit“.
- Výjimky: písmo pod 14 px se kvůli starším obyvatelům nově nepoužívá; při čekání zůstává animace loga, ne obrys stránky.
- Starší stránky se sjednocují postupně, po náhledu provozovateli. Nová velikost písma, roh ani mezera do stylů nepřibývá.

## Novinky, verze a provoz (od 11/2026 závazné)

- Nasazení do produkce, které přináší **novou funkci nebo opravu chyby**, má zápis v **Novinkách**
  (`app/changelog_data.php`, nejnovější první): verze `RRRR.MM.DD.N` (datum nasazení a pořadí v tom dni), krátký název
  a body „Novinka / Oprava“ psané pro výbor – co dům získá, ne technicky. Rozhodnutí o cenách, edicích a způsobu provozu
  služby (doby odpovědí, dostupnost…) do Novinek nepatří – jsou v ceníku a obchodních podmínkách; nasazení jen s nimi
  zápis nemá a verze se nemění. Na stagingu má zápis `'pending' => true`; při nasazení do produkce se doplní verze
  a datum a `pending` se smaže (ve stejném commitu, který jde do `main`). Test `NovinkyTest` hlídá formát.
- **Zápis s novinkou má snímek** (od 24. 12. 2026, rozhodnutí provozovatele): `'image' => ['help/soubor.jpg', 'popis pro čtečky']`
  – obrazovka, kterou novinka přináší, aby se výbor rychle zorientoval. Nejlépe snímek z nápovědy (`assets/help/`, obnovuje ho
  `tools/napoveda/overit.js`); jinak ho pořídit tamtéž do `assets/novinky/`. Bez osobních a skutečných údajů, jen ukázkový dům.
  Novinka bez viditelné obrazovky (logika, e-mail, výpočet) má `'image' => false`. Opravy snímek mít nemusí. Hlídá `NovinkyTest`.
- Cílová dostupnost 99,5 % měsíčně. Běžné změny se nasazují bez výpadku, nikdy během probíhajícího online shromáždění
  (GitHub Actions čeká). Větší změny (výpadek, migrace dat) jen v servisním okně úterý nebo čtvrtek 21–23 h, ohlášeném
  v konzoli (Provoz a novinky) nejméně 24 hodin předem.

## Nápověda (od 11/2026 závazné)

Co není z obrazovky intuitivní, dostane článek v nápovědě – a to **se snímky a ověřeným postupem**:

1. Nejdřív zvážit, jestli obrazovku neupravit tak, aby návod nebyl potřeba. Návod jen pro to, co si
   správce přináší zvenku (katastr, odečtová firma, doména, SMTP…) nebo pro postupy o více krocích.
2. Článek: `app/help/{slug}.php`, zápis do `HELP` v `app/routes_help.php`, odkaz `help_link()` přímo
   na obrazovce, kde se věc dělá.
3. Postup projít v `tools/napoveda/overit.js` (krok za krokem v prohlížeči, s kontrolami) a odtud
   pořídit snímky do `assets/help/`. Každé tvrzení v článku musí být ověřené tímto během; co ověřit
   nejde (cizí weby), musí být v článku i v `note` výslovně uvedeno.
4. Po změně funkce, které se návod týká, spustit `node tools/napoveda/overit.js` znovu – snímky
   a datum ověření se obnoví; když kontrola selže, návod se musí opravit.

## Testy (od 11/2026 závazné)

- Každá nová funkce nebo změna chování má **unit testy** (PHPUnit, `tests/Unit/`), ve stejném commitu jako kód.
  Opravená chyba dostane test, který by ji zachytil.
- Spuštění: `vendor/bin/phpunit` (po `composer install`). Testy běží nad dočasnou kopií platformy s ukázkovým domem
  (`tests/bootstrap.php`), e-maily se jen zachytávají, nic nesmí volat síť.
- GitHub Actions spouští testy před každým nasazením; když neprojdou, na staging ani do produkce se nic nenasadí.
- End-to-end testy v prohlížeči (Playwright) a `tools/napoveda/overit.js` jsou doplněk, ne náhrada unit testů.

## Bezpečnostní kontrola (od 12/2026 závazné)

- Před každým nasazením do produkce (hlavní web i Kompas) projít změny bezpečnostní kontrolou (`/security-review`,
  nebo stejným postupem ručně): diff proti `origin/main` – SQL injection, XSS, obejití přihlášení a oprávnění, CSRF,
  nahrávání souborů, únik tajných či osobních údajů. Nálezy opravit před nasazením; výsledek kontroly uvést ve výčtu změn
  u otázky „Nasadit do produkce“. Tuto kontrolu nenahrazuje denní sken.
- **Denní sken zranitelností** (rozhodnutí provozovatele 30. 12. 2026): workflow `sken.yml` každý den projde produkci – kód
  (Semgrep), knihovny (composer audit, OSV) a nastavení webu zvenku. Nálezy jdou jen do konzole (Provoz → Sken zranitelností),
  do výpisů Actions ani do repozitáře nikdy (jsou veřejné). Planý poplach po posouzení zapsat s důvodem do
  `tools/sken/posouzeno.php`; skutečný nález opravit, nezapisovat. Datum a výsledek ukazuje `/bezpecnost`. Není to audit
  ani penetrační test a nikde se tak nesmí nazývat.
