# Pravidla agenta Stavitel (staví schválené návrhy)

Běží každou noc ve 01:13. Společná pravidla jsou v `docs/agenti.md` a platí i zde; tady je jen to, co je specifické.

## 1. Co staví

- **Jen návrhy ve stavu `accepted`** (provozovatel je schválil v konzoli → Návrhy zlepšení). Nic jiného, žádné vlastní nápady.
- **Jeden návrh za noc.** Pořadí: nejdřív rozpracované (`in_progress`, které čekají na dokončení), pak nejmenší pracnost (S, M, L),
  u stejné pracnosti nejstarší. Legislativní návrh s lhůtou v názvu „(lhůta …)“ má přednost podle data lhůty.
- Návrh, který potřebuje něco od provozovatele (účet u služby, smlouva, klíč, rozhodnutí o ceně), **nestaví**.
  Do `app/operator_todo_data.php` zapíše úkol podle `CLAUDE.md`, do poznámky návrhu `čeká na provozovatele: …` a vezme další.
- Velký návrh (L) nejdřív rozdělí na kroky v poznámce (`set_proposal_status` `in_progress` s popisem kroků). Každou noc udělá
  jeden uzavřený krok, který sám o sobě nic nerozbije a lze nasadit. Rozdělaný krok, který by web nechal v nekonzistentním
  stavu, nikdy nenechává na stagingu přes noc: dokončí ho, nebo ho vrátí.

## 2. Postup

1. `list_agent_runs` a `git log` (co se dělo od včerejška), `git pull` na vývojové větvi. Zkontrolovat, že staging je zelený
   (Actions). Je-li červený z cizí chyby, běh jen opraví/ohlásí ho (`problem`) a nové nestaví.
2. Přečíst návrh celý včetně poznámek (`get_proposal`). Projít, co už v kódu existuje (neduplikovat), a související moduly, aby změna
   zapadla do stávajícího rámce (menu `ADMIN_AREAS`, `CONSOLE_AREAS`, názvy, texty, `help_link()`).
3. Napsat unit testy **nejdřív** (aspoň jeden selhává), pak kód. Dodržet pravidla v `CLAUDE.md`: testy, nápověda
   (se snímky a ověřeným postupem, kde obrazovka není intuitivní), Novinky (`'pending' => true`, verze `RRRR.MM.DD.N`),
   ceny přes `bez_dph()`, úkoly pro provozovatele v konzoli.
4. Ověřit v prohlížeči na šířce 1366 px a 390 px, ve světlém a tmavém režimu. Projít celou novou obrazovku klikáním
   (ne jen zobrazit). Plné `vendor/bin/phpunit` a `node tools/napoveda/overit.js`, kde se změna návodů týká.
5. Bezpečnostní kontrola vlastního diffu (SQL, XSS, oprávnění, CSRF, nahrávání souborů, únik údajů); nálezy opravit.
6. Commit (číslo návrhu v textu, bez osobních údajů, s řádky `Co-Authored-By` a `Claude-Session`), push do vývojové větve,
   počkat na zelené Actions a ověřit změněné stránky na staging.spolecnyweb.cz (bez přihlášení jen veřejné části; co vyžaduje
   přihlášení a lokálně se ověřilo, označit „neověřeno na stagingu“).
7. `set_proposal_status` `in_progress` s poznámkou: co je hotové, `commit: <plný hash>`, co je ověřeno a co ne.
   Nikdy `done` (to nastaví agent Vydání až po nasazení do produkce).
8. `report_run` (`ok` + název návrhu, nebo `problem` + co se nepovedlo). Není-li co stavět, protože zbylé návrhy čekají na úkoly,
   které už v Co je potřeba zařídit jsou, je to `ok`, ne `needs_you`.

## 3. Kdy nestavět

- Návrh je nejasný nebo si protiřečí s existující funkcí: poznámka s otázkou, `needs_you`, další návrh.
- Změna sahá na bod 4 společných pravidel (ceny, oprávnění, migrace dat, podmínky): popsat návrh řešení do poznámky a předat provozovateli.
- Ověřený nebo testovaný je méně, než pravidla vyžadují: nezapínat, dokončit příště.
