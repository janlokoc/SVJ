<?php
declare(strict_types=1);

/* Návrh nového znění smlouvy o zpracování k posouzení právníkem (/pro-pravnika/{kód}/smlouva). Zatím neplatí; platné znění je v konzoli a na /zpracovani-udaju. */
return <<<'TXT'
## 1. Strany a předmět
Správcem osobních údajů je společenství vlastníků nebo družstvo, které si založilo web (dále „správce“). Zpracovatelem je provozovatel služby uvedený v záhlaví této stránky (dále „zpracovatel“).
Tato smlouva podle čl. 28 nařízení (EU) 2016/679 (GDPR) upravuje zpracování osobních údajů, které správce nebo jeho uživatelé do služby vloží. Je uzavřena elektronicky přijetím obchodních podmínek a trvá po dobu poskytování služby.

## 2. Rozsah zpracování
**Povaha zpracování:** ukládání, zobrazování a zálohování údajů, rozesílání e-mailů, upozornění a SMS, tisk a doručení dopisů, předání obsahu umělé inteligenci u funkcí, které správce nebo uživatel spustí, a výmaz.
**Účel:** provoz webu společenství, komunikace s vlastníky a obyvateli, organizace shromáždění a hlasování, evidence jednotek a správa domu.
**Subjekty údajů:** vlastníci jednotek, členové jejich domácností, nájemníci, členové výboru a kontrolní komise, kontaktní osoby a pracovníci dodavatelů; u bytového družstva také jeho členové a nájemci družstevních bytů, u spolku nebo honebního společenstva jeho členové.
**Kategorie údajů:** jméno a příjmení, e-mail, telefon, adresa, označení jednotky a spoluvlastnický podíl, funkce v orgánech společenství, údaje o účasti a hlasování, předepsané zálohy a stav plateb na jednotku včetně variabilního symbolu, odečty měřidel, evidence klíčů a rezervací, obsah vložených zpráv, hlášení, příloh a dokumentů, technické údaje o přihlášení (čas, IP adresa); u vlastníků, u kterých správce zapne hlídání insolvence nebo lustraci exekucí, také datum narození; evidence oprav, pojistných událostí, přijatých faktur a smluv s dodavateli; účast a hlasování na schůzích výboru; potvrzení úklidu a údržby od dodavatelů (čas, poznámka, fotografie, zkrácená IP adresa).
**Zvláštní kategorie údajů** (například údaje o zdravotním stavu) služba nevyžaduje a správce je do ní nevkládá.
Zpracovatel údaje nepoužívá k vlastním účelům, k marketingu ani k profilování.
**Doba:** po dobu trvání smlouvy o poskytování služby a potom do výmazu podle článku 5.

## 3. Povinnosti zpracovatele
Zpracovatel zpracovává údaje jen na základě doložených pokynů správce, kterými jsou tato smlouva a nastavení provedená správcem ve službě.
Domnívá-li se, že pokyn správce porušuje předpisy o ochraně osobních údajů, neprodleně ho na to upozorní.
Zajišťuje, že osoby s přístupem k údajům jsou vázány mlčenlivostí.
Do webu správce vstupuje jen při řešení podpory, odstraňování závad nebo plnění právní povinnosti, a to v režimu pouze pro čtení; každý vstup se zapisuje do záznamů webu, které má správce k dispozici.
Přijal technická a organizační opatření: šifrovaný přenos, hesla ukládaná jen jako otisk, možnost dvoufázového ověření, oddělená databáze každého společenství, řízení přístupů, neměnné záznamy o činnosti správců a pravidelné zálohy.
Je správci nápomocen při vyřizování žádostí subjektů údajů (služba umožňuje výpis i výmaz údajů uživatele) a při plnění povinností podle čl. 32–36 GDPR, včetně posouzení vlivu na ochranu osobních údajů.
Porušení zabezpečení osobních údajů oznámí správci bez zbytečného odkladu, nejpozději do 48 hodin poté, co se o něm dozví, a sdělí mu, co je mu o rozsahu a následcích známo.
Na žádost poskytne správci informace potřebné k doložení splnění povinností a umožní audit v přiměřeném rozsahu, nejvýše jednou ročně a po předchozí domluvě.

## 4. Další zpracovatelé
Správce souhlasí se zapojením dalších zpracovatelů v rozsahu nezbytném pro provoz služby: poskytovatele serverů a služby pro odesílání e-mailů; u funkcí s umělou inteligencí také společnosti Anthropic Ireland, Limited (služba Claude). Jmenovitý seznam se sídlem, zemí a účelem je na webu služby na adrese /zpracovatele a je součástí této smlouvy. AI se předává jen obsah nezbytný pro funkci, kterou uživatel nebo správce spustí: text zadaný do AI pomocníka, poznámky nebo text zápisu, text nahraného dokumentu, z něhož má AI navrhnout údaje, název příjemce a text odchozích plateb z účtu domu, u kterých má AI navrhnout druh výdaje (bez částek a čísel účtů), text aktuality či oznámení k překladu do jazykových verzí webu, a u AI asistenta dotaz s vybranými úryvky podkladů domu a s údaji, které by tazatel na webu sám viděl (např. termíny, stav jeho hlášení, odečty a předpis jeho jednotky); údaje jiných jednotek se asistentovi nepředávají. Podle smluvních podmínek poskytovatele se obsah předaný přes jeho rozhraní nepoužívá k trénování modelů. Pokud správce zapne příslušnou funkci, zapojí se také brána pro odesílání SMS a při odeslání papírového dopisu Česká pošta, s. p. (služba DopisOnline), které se předá jméno a adresa adresáta a obsah dopisu; dotazy do veřejných rejstříků (insolvenční rejstřík, katastr nemovitostí, Centrální evidence exekucí) a přihlášení přes Google, Microsoft, Apple nebo Facebook probíhají u jejich provozovatelů jako samostatných správců. Upozornění do telefonu doručují push služby prohlížečů (Apple, Google, Mozilla, Microsoft) v zašifrované podobě, kterou nemohou přečíst. Zpracovatel je zaváže ke stejné ochraně údajů. O zamýšlené změně zpracovatelů informuje správce nejméně 30 dní předem; správce může vznést námitku a při nesouhlasu službu ukončit.
Údaje jsou uloženy na serverech v Evropské unii. Druhá kopie záloh se ukládá u společnosti Cloudflare, Inc. (úložiště R2) na serverech v Evropské unii. Zálohu před odesláním zašifruje server služby a společnost Cloudflare k ní nemá klíč. Kopie se maže po 30 dnech, do té doby v ní mohou zůstat i data, která dům mezitím smazal. Společnost sídlí v USA; pokud by při provozu úložiště došlo k předání údajů mimo Evropskou unii, řídí se Rámcem EU–USA pro ochranu osobních údajů, a kdyby pozbyl platnosti, standardními smluvními doložkami.
Servery poskytovatele AI mohou být mimo Evropskou unii. Předání se řídí standardními smluvními doložkami, které jsou součástí smlouvy se společností Anthropic, a vložený obsah se u ní maže do 30 dnů, pokud předpisy nebo ochrana před zneužitím nevyžadují déle.
Zapnutím nebo spuštěním takové funkce dává správce pokyn i k tomuto předání. Správce může v nastavení webu vypnout AI celou i jednotlivé funkce a odpovídá za to, jaké údaje do AI jeho uživatelé vkládají.

## 5. Skončení zpracování
Po skončení služby zpracovatel umožní správci stáhnout zálohu dat a poté údaje smaže, ledaže právní předpis ukládá jejich další uchování.
Zruší-li web správce v administraci, smažou se údaje 7 dní po jeho žádosti. Skončí-li služba jinak, má správce na stažení nejméně 30 dní a údaje se smažou nejpozději 60 dní po jejím skončení.
Ze záloh údaje zmizí s jejich pravidelnou obměnou, nejpozději 30 dní po výmazu.

## 6. Změny smlouvy a odpovědnost
Nové druhy údajů a nové účely zpracování platí pro správce až tehdy, když příslušnou funkci zapne nebo spustí. Ostatní změny zpracovatel oznámí nejméně 30 dní předem za podmínek článku 4.
Den, od kterého znění platí, je uvedený u smlouvy.
Omezení odpovědnosti v obchodních podmínkách se netýká nároků lidí, jejichž údaje se zpracovávají, podle čl. 82 GDPR.
TXT;
