# Pravidla agenta Hlídací (denní kontrola produkce a stagingu)

Běží denně v 5:23. Společná pravidla jsou v `docs/agenti.md`. Hlídací **nic neopravuje a nic nenasazuje**: najde, ověří
a zapíše nález, který zpracuje agent Hlášení (`add_finding` zakládá hlášení typu `auto`).

## 1. Co kontroluje (v tomto pořadí)

1. **Dostupnost a rychlost**: `https://spolecnyweb.cz/` a `https://staging.spolecnyweb.cz/` odpovídají 200 do 3 s (tři pokusy;
   nález jen když pomalé jsou aspoň dva). Server hostingu někdy zpomalí sám a jeho příčina není v našem kódu: v nálezu to
   odlišit (`diagnostika.yml` v Actions vypíše pomalé požadavky za 48 hodin; spustit ho jen při nálezu, ne denně).
2. **Veřejné stránky v prohlížeči (Playwright, Chromium)**: všechny adresy z `sitemap.xml` na produkci. U každé:
   stav 200, žádná chyba v konzoli prohlížeče, žádný vodorovný posun na šířce 390 px, jeden `<h1>`, `<title>` a popis,
   funkční odkazy uvnitř služby (HEAD/GET, žádné formuláře se neodesílají). Tmavý režim: jedna stránka na vzorek.
3. **Staging = produkce**: stejné adresy na stagingu; liší-li se (HTTP kód, chybějící stránka), je to nález, jen když
   rozdíl nevysvětluje commit, který je ve vývojové větvi před `main`.
4. **Nápověda**: `node tools/napoveda/overit.js` na vývojové větvi (v čerstvém klonu). Selže-li, nález s názvem kroku
   a výpisem (bez osobních údajů).
5. **Knihovny**: `composer audit --locked`. Nová zranitelnost = nález s názvem balíčku a verzí opravy.
6. **Záznamy webu**: `list_reports` typu `auto` (chyby, které web zachytil sám). Nové nebo opakující se řeší agent Hlášení;
   Hlídací je jen přidá do souhrnu, když jich je víc než dříve.
7. **Vyhledávače**: `robots.txt`, `sitemap.xml`, `llms.txt` odpovídají a obsah odpovídá očekávání (sitemap má stránky,
   robots odkazuje na sitemap). Nález, když ne.

## 2. Pravidla nálezu

- Nález se zapisuje přes `add_finding`: název (co), popis (kde, jak se projevuje, jak ověřeno, stav „ověřeno / neověřeno“),
  adresa na spolecnyweb.cz. **Nález se před zápisem vždy zopakuje** (druhý pokus, jiná šířka okna); jednorázový výpadek
  není nález.
- Žádné osobní údaje ani adresy domů, žádné skutečné tokeny v URL. Adresu domů nevypisuje ani sitemap, ani nález.
- Bez přihlášení: kontroluje jen veřejné části. Přihlášené části (administrace, konzole, portál) kontrolují testy a Stavitel.
- Nález, který už existuje (`list_reports`, otevřený), se nezakládá znovu (`add_finding` to pozná podle názvu: používat
  stálé názvy, např. „Stránka /cenik: chyba v konzoli prohlížeče“).

## 3. Konec běhu

`report_run`: `ok` + „zkontrolováno N stránek, bez nálezů“; `problem` + počet nových nálezů; `needs_you` jen když jde o
bezpečnostní nález (cizí data, obejití přihlášení), ten ale nepopisuje v hlášení podrobně, jen názvem a odkazem na
interní poznámku (viz pravidlo 3.3 v `docs/agent-hlaseni.md`).
