<?php
declare(strict_types=1);

/*
 * Konzole → Co je potřeba zařídit (app/ext/console_zarizeni.php): externí účty a smlouvy, které funkce webu potřebují.
 * U každé položky podrobný postup, kam patří přístupové údaje (jen storage/config.php na serveru) a ukázka řádku.
 * Stav (nastaveno / chybí, beta) zjistí web sám – viz operator_todo_status(). Postupy na cizích webech jsou podle jejich
 * dokumentace a odtud ověřit nejdou: proto 'verified' => false a stránka to u nich píše.
 * Údaje: key => [název, k čemu, kroky (pole vět), řádek do config.php ('' = nic), náklady, beta klíč ('' = bez bety), návratová adresa ('' = žádná)].
 */
return [
    'cron' => ['Plánovač denních úloh', 'Denní úlohy webů (připomínky revizí, indexace dokumentů, banka, rejstříky) spustí brzy ráno plánovač – návštěvník na ně nečeká. Bez něj je spouští první návštěva dne a ta se zdrží.', [
        'Vymyslete náhodný klíč: 30–40 znaků z písmen, číslic, - a _ (např. ze správce hesel). Nikam ho neposílejte.',
        'Na serveru (správa hostingu → soubory) otevřete storage/config.php a vložte řádek níže s tímto klíčem. Soubor uložte.',
        'Na GitHubu otevřete repozitář webu → Settings → Secrets and variables → Actions → New repository secret.',
        'Name: CRON_URL, Secret: https://spolecnyweb.cz/cron/ a za lomítko ten klíč. Uložte (Add secret).',
        'V repozitáři → Actions → „Denní úlohy webů“ → Run workflow. Po minutě má běh zelenou fajfku a ve výpisu „Denní úlohy webů: spuštěno …“.',
        'Obnovte tuto stránku – položka se změní na „nastaveno“ (web pozná, že plánovač za posledních 26 hodin běžel). Dál běží sám každé ráno.',
    ], "'cron_key' => '…',", 'zdarma', '', ''],
    'inbound' => ['Schránka pro odpovědi e-mailem', 'Obyvatelé a správci odpovídají na upozornění (závady, inzeráty) přímo z e-mailu a odpověď se sama připojí k vláknu. Web se ale do schránky nepřihlásí – odpovědi e-mailem teď nefungují.', [
        'V administraci e-mailu na hostingu (Český hosting → E-maily) zkontrolujte schránku, kterou máte v storage/config.php v části inbound (user = celá e-mailová adresa).',
        'Nastavte schránce nové heslo, nebo ověřte to stávající přihlášením do webmailu.',
        'Heslo (a případně host imap.… a port 993) opravte v storage/config.php v části inbound podle řádku níže. Uložte.',
        'V konzoli → Odpovědi e-mailem klikněte na kontrolu schránky, nebo počkejte na ranní plánovač. Obnovte tuto stránku – po úspěšné kontrole se položka změní na „nastaveno“.',
    ], "'inbound' => ['host' => 'imap.…', 'port' => 993, 'secure' => 'ssl', 'user' => 'odpovedi@…', 'password' => '…', 'address' => 'odpovedi@…'],", 'zdarma', '', ''],
    'monitor' => ['Nezávislé hlídání dostupnosti', 'Služba mimo náš server každých pár minut zkusí otevřít web; při výpadku Vám pošle e-mail a veřejně ukáže dostupnost (odkaz na stránce Stav služby). Podklad pro slib 99,5 %.', [
        'Založte si účet zdarma u služby pro hlídání dostupnosti, např. UptimeRobot (uptimerobot.com) – bezplatný tarif stačí.',
        'Přidejte monitor typu HTTP(s) na https://spolecnyweb.cz/stav s kontrolou každých 5 minut a upozorněním na Váš e-mail.',
        'Přidejte druhý monitor na ukázkový web domu (https://demo.spolecnyweb.cz/), ať hlídáte i weby domů.',
        'V UptimeRobotu vytvořte veřejnou stránku stavu (Status page) s oběma monitory a zkopírujte její adresu.',
        'V konzoli → Nastavení služby ji vložte do pole „Veřejné měření dostupnosti“ a uložte. Obnovte tuto stránku – položka se změní na „nastaveno“.',
        'Postup na webu UptimeRobotu odtud vyzkoušet nešlo; jejich obrazovky se mohou lišit.',
    ], '', 'zdarma', '', ''],
    'ocr' => ['Hledání v naskenovaných dokumentech (OCR)', 'Aby web našel text i v naskenovaných PDF a fotkách dokumentů, potřebuje server program tesseract s češtinou (a pdftoppm pro PDF). Bez něj se skeny při hledání a pro AI pomocníka nečtou.', [
        'Stav níže ukazuje, zda server programy má (web to zjistí sám).',
        'Na sdíleném hostingu si programy nainstalovat nemůžete: napište podpoře Českého hostingu, zda mohou na server doplnit tesseract-ocr s jazykovým balíčkem ces a poppler-utils (pdftoppm). Odtud ověřit nešlo, zda to nabízejí.',
        'Když to nepůjde, skeny se dál nečtou; jako náhradu lze později zapnout čtení skenů přes AI (dražší, z kreditu).',
        'Po doplnění programů si web dokumenty přečte znovu sám při denních úlohách.',
    ], '', 'zdarma (podle hostingu)', '', ''],
    'google-search' => ['Google Search Console', 'Aby Google web spolecnyweb.cz našel, zaindexoval a ukazoval ve výsledcích (dnes ho nenajde). Zdarma; ukáže i, na co lidé hledají.', [
        'Otevřete search.google.com/search-console a přihlaste se účtem Google, který bude službu spravovat.',
        'Přidat službu → typ „Předpona adresy URL“ → https://spolecnyweb.cz/ → Pokračovat.',
        'Zvolte ověření „Značka HTML“ a zkopírujte jen hodnotu atributu content (řetězec znaků).',
        'V konzoli → Nastavení služby → „Ověření v Google Search Console“ ji vložte a uložte. Pak v Search Console klikněte Ověřit.',
        'V Search Console → Soubory Sitemap zadejte sitemap.xml a odešlete.',
        'V „Kontrola adresy URL“ zadejte https://spolecnyweb.cz/ a klikněte „Požádat o indexování“; totéž pro /funkce, /cenik a /mesicni-informace-o-spotrebe.',
        'Tady klikněte na „Hotovo“. Do výsledků se web dostane obvykle za dny až týdny (neověřeno – záleží na Googlu).',
    ], '', 'zdarma', '', ''],
    'seznam-webmaster' => ['Seznam Webmaster a Firmy.cz', 'V Česku hledá velká část lidí přes Seznam.cz – i starší členové výborů. Bez přihlášení stránky Seznam o webu neví.', [
        'Otevřete https://reporter.seznam.cz/wm (Seznam Webmaster; adresa ověřena 12/2026), přihlaste se Seznam účtem a přidejte web https://spolecnyweb.cz.',
        'Zvolte ověření meta značkou, zkopírujte hodnotu content a vložte ji v konzoli → Nastavení služby → „Ověření v Seznam Webmaster“. Uložte a ověřte.',
        'Mapu stránek odesílat nemusíte: je uvedená v https://spolecnyweb.cz/robots.txt a vyhledávače si ji tam najdou (u Seznamu podle jeho dokumentace, neověřeno).',
        'Na firmy.cz zdarma založte firmu (provozovatel služby) s odkazem na spolecnyweb.cz a krátkým popisem „Webové stránky a aplikace pro SVJ“.',
        'Tady klikněte na „Hotovo“. Postup na stránkách Seznamu odtud vyzkoušet nešlo.',
    ], '', 'zdarma', '', ''],
    'propagace' => ['První zákazníci: kde dát o službě vědět', 'Bez zmínek jinde web nikdo nenajde ani přes vyhledávače. Postup bez placené reklamy, pak malý test reklamy.', [
        'Facebookové skupiny výborů SVJ a bytových domů (hledejte „SVJ“, „výbor SVJ“, „společenství vlastníků“): pravidla skupiny přečíst, pak užitečný příspěvek – např. k povinným měsíčním informacím o spotřebě od 2027 s odkazem na náš návod. Ne reklama, ale pomoc.',
        'Poradny a fóra o bydlení a SVJ (diskuze pod články, odborné portály pro SVJ): odpovídat na dotazy, kde služba opravdu pomůže.',
        'Správcovské firmy a účetní pro SVJ ve Vašem okolí: nabídněte partnerský program (stránka /pro-spravce) – jedna firma přivede desítky domů.',
        'Odečtové a revizní firmy, které chodí do domů: požádejte o doporučení výborům (dálkové odečty 2027 jsou společné téma).',
        'Známí ve výborech: osobní doporučení a první 3–5 domů jako reference (odměna za doporučení už ve službě je).',
        'Až budou první domy: krátký test reklamy Sklik (Seznam) a Google Ads jen na hledání „web pro SVJ“, „aplikace SVJ“, „měsíční informace o spotřebě“ – rozpočet třeba 1–3 tis. Kč měsíčně, po měsíci vyhodnotit registrace.',
        'Tady klikněte na „Hotovo“, až budou první kroky za Vámi (úkol slouží jako připomínka).',
    ], '', 'čas; reklama volitelně od 1 tis. Kč měsíčně', '', ''],
    'api-klic' => ['Nový klíč API u domu, kde se importovala nástěnka', 'Při importu nástěnky (kontakty a termín z fotky) se klíč API toho domu dostal do konverzace s AI. Klíč je třeba vyměnit – starý pak nikdo nepoužije.', [
        'Přihlaste se do administrace toho domu → Napojení (API a MCP), adresa /admin/api.',
        'U klíče použitého pro import zvolte „Zrušit“.',
        'Pokud klíč ještě potřebujete (AI asistent, převod obsahu), vytvořte nový a vložte ho jen do svého asistenta – ne do chatu.',
        'Tady klikněte na „Hotovo“ (web to sám nepozná).',
    ], '', 'zdarma', '', ''],
    'provozovatel' => ['Změna provozovatele služby (až bude rozhodnuto)', 'Pokud bude provozovatelem jiná osoba (např. podnikatel – neplátce DPH), musí mít v živnosti obor pro webové služby a v konzoli její údaje. Do té doby nic neměňte.', [
        'Nový provozovatel si nechá na živnostenském úřadě (nebo přes Portál občana) doplnit obor „Poskytování software, poradenství v oblasti informačních technologií, zpracování dat, hostingové a související činnosti a webové portály“.',
        'V konzoli → Nastavení služby vyplňte jméno, adresu, IČO, číslo účtu a kontakt nového provozovatele.',
        'Není-li plátce DPH: zrušte zaškrtnutí „Provozovatel je plátce DPH“ a DIČ nechte prázdné. Ceník pak píše „konečná cena, nejsme plátci DPH“ a faktury jdou bez DPH.',
        'Smlouvy u služeb (GoSMS, Google, hosting, Facebook) převeďte na nového provozovatele; texty obchodních podmínek a ochrany údajů zkontroluje účetní nebo právník.',
        'Tady klikněte na „Hotovo“.',
    ], '', 'správní poplatek podle úřadu', '', ''],
    'sso-google' => ['Přihlášení přes Google', 'Obyvatelé, výbory a pracovníci partnerů se přihlásí účtem Google (jen ti, kdo účet na webu už mají a propojí si ho).', [
        'Otevřete console.cloud.google.com a přihlaste se firemním účtem Google (účet, který bude aplikaci spravovat i za rok).',
        'Nahoře vyberte „Vytvořit projekt“, pojmenujte ho např. „Společný WEB – přihlášení“ a vytvořte.',
        'V menu „APIs a služby → Obrazovka souhlasu OAuth“: typ uživatele „Externí“, název aplikace „Společný WEB“, e-mail podpory a vývojáře, logo nepovinné. Rozsahy přidejte jen openid, email a profile. Pak „Publikovat aplikaci“ (jinak se přihlásí jen testovací uživatelé).',
        'V „APIs a služby → Přihlašovací údaje“ zvolte „Vytvořit přihlašovací údaje → ID klienta OAuth“, typ „Webová aplikace“.',
        'Do „Autorizované URI přesměrování“ vložte přesně návratovou adresu níže (pro staging i produkci zvlášť, pokud chcete zkoušet na stagingu).',
        'Po uložení zkopírujte „ID klienta“ a „Tajný klíč klienta“.',
        'Na serveru (správa hostingu → soubory) otevřete storage/config.php a vložte část sso podle ukázky níže. Všechny služby (Google, Microsoft, Facebook) patří do jedné části \'sso\' => [ … ] – je-li v souboru víckrát, platí jen poslední. Soubor uložte.',
        'Obnovte tuto stránku – stav se změní na „nastaveno“. Pak v Nastavení služby → Beta program přepněte „Přihlášení přes Google, Microsoft a Facebook“ na beta (jen Premium) nebo spuštěno (všichni).',
    ], "'sso' => ['google' => ['client_id' => '…', 'client_secret' => '…']],", 'zdarma', 'sso', '/sso/callback/google'],
    'sso-microsoft' => ['Přihlášení přes Microsoft', 'Přihlášení osobním (Outlook.com, Hotmail) i pracovním účtem Microsoft.', [
        'Otevřete entra.microsoft.com (Microsoft Entra) a přihlaste se účtem, pod kterým bude aplikace registrovaná.',
        'V menu „Identita → Aplikace → Registrace aplikací“ zvolte „Nová registrace“.',
        'Název „Společný WEB“; „Podporované typy účtů“: účty v libovolném adresáři organizace a osobní účty Microsoft.',
        'Identifikátor URI přesměrování: platforma „Web“ a návratová adresa níže. Zaregistrujte.',
        'Na přehledu aplikace zkopírujte „ID aplikace (klienta)“.',
        'V „Certifikáty a tajné kódy → Nový tajný klíč klienta“ vytvořte klíč s nejdelší platností a zkopírujte jeho Hodnotu (ukáže se jen jednou). Do kalendáře si poznamenejte datum vypršení.',
        'Do storage/config.php vložte řádek \'microsoft\' níže dovnitř existující části \'sso\' => [ … ] (vedle Googlu, ne jako novou část sso).',
        'Obnovte tuto stránku a v Beta programu zapněte přihlášení (viz Google).',
    ], "'sso' => [\n    'google' => [ … ],   // co už tam máte\n    'microsoft' => ['client_id' => '…', 'client_secret' => '…'],\n],", 'zdarma', 'sso', '/sso/callback/microsoft'],
    'sso-facebook' => ['Přihlášení přes Facebook', 'Přihlášení účtem Facebook. Podle e-mailu z Facebooku se k existujícímu účtu nepřihlašuje – jen účty, které si uživatel propojil sám.', [
        'Otevřete developers.facebook.com a přihlaste se účtem, pod kterým bude aplikace (ideálně účet firmy, ne osobní).',
        '„Moje aplikace → Vytvořit aplikaci“, případ použití „Ověřování a vyžádání dat od uživatelů pomocí Facebook Login“, typ „Consumer“. Název „Společný WEB“.',
        'V aplikaci otevřete „Facebook Login → Nastavení“ a do „Platné URI pro přesměrování OAuth“ vložte návratovou adresu níže. Uložte.',
        'V „Nastavení aplikace → Základní“ vyplňte adresu zásad ochrany osobních údajů (https://spolecnyweb.cz/ochrana-udaju), podmínek (https://spolecnyweb.cz/podminky), ikonu a kategorii. Zkopírujte „ID aplikace“ a „Tajný klíč aplikace“.',
        'Meta pro přihlášení veřejnosti vyžaduje ověřenou firmu: na business.facebook.com založte firemní portfolio, aplikaci k němu připojte a v „Centrum zabezpečení → Ověření firmy“ ji ověřte (IČO, výpis z rejstříku, doména nebo e-mail na spolecnyweb.cz; trvá dny). Hlásí-li „Platba je zablokovaná“, nejdřív to vyřešte na facebook.com/accountquality, nebo portfolio založte jiným účtem bez omezení.',
        'Do „Nastavení aplikace → Základní → Domény aplikace“ napište spolecnyweb.cz a dole přidejte platformu Web s adresou https://spolecnyweb.cz/.',
        'Přepněte aplikaci z režimu „Vývoj“ do „Živé“ (přepínač nahoře) – do té doby se přihlásí jen správci aplikace.',
        'Teprve teď do storage/config.php vložte (nebo odkomentujte) řádek \'facebook\' níže dovnitř existující části \'sso\' => [ … ]. Dřív ne: tlačítko „Přihlásit přes Facebook“ by se ukázalo všem, ale fungovalo jen Vám.',
        'Obnovte tuto stránku a v Beta programu zapněte přihlášení.',
    ], "'sso' => [\n    'google' => [ … ],   // co už tam máte\n    'facebook' => ['app_id' => '…', 'app_secret' => '…'],\n],", 'zdarma', 'sso', '/sso/callback/facebook'],
    'sms' => ['SMS brána', 'SMS zprávy vlastníkům (havárie, odstávky). Domy je platí z kreditu služeb; cenu pro domy určujete Vy.', [
        'Vyberte bránu: GoSMS.cz (gosms.eu) nebo BulkGate (bulkgate.com). Obě mají české API; web umí obě.',
        'Založte firemní účet a v nastavení ověřte odesílatele (text, který uvidí příjemce, např. „SVJ“ nebo „SpolecnyWeb“) – schvaluje se ručně.',
        'Dobijte u brány kredit (předplacený).',
        'GoSMS: v samoobsluze „API“ vytvořte klienta – zkopírujte Client ID, Client Secret a číslo kanálu. BulkGate: v „Moduly a API → Jednoduché API“ vytvořte aplikaci – zkopírujte Application ID a token.',
        'Do storage/config.php vložte část sms podle řádku níže (jen údaje zvolené brány).',
        'V konzoli → SMS vyberte bránu (místo „Jen záznam“) a v Kredit služeb zkontrolujte cenu SMS pro domy.',
        'Obnovte tuto stránku a v Beta programu přepněte „SMS zprávy vlastníkům“ na beta.',
    ], "'sms' => ['gosms_client_id' => '…', 'gosms_client_secret' => '…', 'gosms_channel' => 123],", 'cca 1 Kč za SMS u brány', 'sms', ''],
    'psd2' => ['Propojení s bankami (PSD2)', 'Automatické stahování plateb z ČS, KB, ČSOB, Raiffeisen, Moneta… přes GoCardless Bank Account Data.', [
        'Otevřete bankaccountdata.gocardless.com a zaregistrujte firmu. Ověřte, že nové registrace přijímají (odtud ověřit nešlo).',
        'V „User secrets“ vytvořte nový pár – zkopírujte Secret ID a Secret Key (klíč se ukáže jen jednou).',
        'Do storage/config.php vložte část bank podle řádku níže.',
        'Obnovte tuto stránku a v Beta programu přepněte „Propojení s účty u dalších bank (PSD2)“ na beta.',
        'V administraci zkušebního domu: Platby → Banky → připojit banku a ověřit, že se platby stáhnou.',
    ], "'bank' => ['gocardless_id' => '…', 'gocardless_key' => '…'],", 'podle ceníku GoCardless', 'bank-psd2', ''],
    'katastr' => ['Katastr – WSDP ČÚZK', 'Kontrola změn vlastníků v katastru (domy ji platí z kreditu, 120 Kč za list vlastnictví; ČÚZK účtuje 100 Kč).', [
        'Na nahlizenidokn.cuzk.gov.cz → „Dálkový přístup“ podejte žádost o účet dálkového přístupu pro firmu (smlouva s ČÚZK, placený přístup).',
        'Po schválení si v aplikaci DP vytvořte uživatele pro webové služby (WSDP) a zapište si přihlašovací jméno a heslo.',
        'Do storage/config.php vložte část katastr podle řádku níže.',
        'Obnovte tuto stránku a v Beta programu přepněte „Sledování změn v katastru“ na beta.',
        'V administraci zkušebního domu: Katastr a rejstříky → zadat k. ú. a LV → „Zkontrolovat teď“.',
    ], "'katastr' => ['user' => '…', 'password' => '…'],", 'cca 100 Kč za výpis LV (neověřeno)', 'katastr', ''],
    'katastr-api' => ['Katastr – bezplatné API ČÚZK (až po změně provozovatele)', 'Řešit až po převedení služby na nového provozovatele (úkol „Změna provozovatele služby“) – registruje se on. Levné hlídání změn vlastníků: web se zdarma podívá, zda u jednotky běží řízení (prodej), a placený výpis LV stáhne jen tehdy. Načtení jednotek domu bez kopírování. API je zdarma, ale nevrací osobní údaje (jména vlastníků).', [
        'Otevřete https://registrace.cuzk.gov.cz/ a klikněte na dlaždici „API dat katastru nemovitostí“.',
        'Přihlaste se: fyzická osoba přes Identitu občana, firma přes zákaznický účet dálkového přístupu (založení: https://zadosti.cuzk.gov.cz/zadostdp). Registrujte toho, kdo je provozovatelem služby – klíč se nesmí předávat jiné osobě.',
        'Přečtěte podmínky https://api-kn.cuzk.gov.cz/PodminkyUzivani (údaje jen k účelům podle katastrálního zákona, limit počtu dotazů, klíč nesmí být v prohlížeči ani aplikaci).',
        'V aplikaci vytvořte klíč (ApiKey) a vložte ho do storage/config.php podle řádku níže. Klíč nikam neposílejte.',
        'Obnovte tuto stránku – položka se změní na „nastaveno“. Pak přijměte návrh „Bezplatné API katastru“ v Návrzích zlepšení a napojení udělám.',
    ], "'katastr_api' => ['key' => '…'],", 'zdarma', '', ''],
    'exekuce' => ['Centrální evidence exekucí', 'Lustrace vlastníka v evidenci exekucí (domy ji platí z kreditu).', [
        'Kontaktujte Exekutorskou komoru ČR (ceecr.cz) a požádejte o smlouvu o přístupu do Centrální evidence exekucí přes API.',
        'Nejdřív dostanete testovací přístup – API klíč a secret a adresu testovacího prostředí.',
        'Do storage/config.php vložte část exekuce podle řádku níže (pro test i s url testovacího prostředí).',
        'Obnovte tuto stránku a v Beta programu přepněte „Lustrace v Centrální evidenci exekucí“ na beta; po ověření vyměňte údaje za ostré.',
    ], "'exekuce' => ['api_key' => '…', 'api_secret' => '…'],", 'cca 60 Kč za lustraci (neověřeno)', 'exekuce', ''],
    'bankid' => ['Bank iD', 'Ověření hlasu vlastníka přes bankovní identitu při hlasování per rollam (domy platí z kreditu).', [
        'Kontaktujte Bankovní identitu, a.s. (bankid.cz) a uzavřete smlouvu pro poskytovatele služeb.',
        'Na developer.bankid.cz zaregistrujte aplikaci: rozsahy openid, profile.name a profile.birthdate; způsob ověření client_secret_post; návratová adresa každého domu https://<dům>/bankid/navrat (nebo se domluvte na jedné centrální).',
        'Nejdřív sandbox: zkopírujte client_id a client_secret.',
        'Do storage/config.php vložte část bankid podle řádku níže s issuer „sandbox“; po ověření vyměňte za produkční údaje a „production“.',
        'Obnovte tuto stránku a v Beta programu přepněte „Hlasování s ověřením přes Bank iD“ na beta.',
    ], "'bankid' => ['client_id' => '…', 'client_secret' => '…', 'issuer' => 'sandbox'],", 'veřejný ceník není', 'bankid', ''],
    'google-play' => ['Aplikace v Google Play', 'Web domu jako aplikace v obchodě Google Play (balíček TWA).', [
        'Na play.google.com/console založte vývojářský účet (25 USD jednorázově, ověření identity).',
        'Vygenerujte balíček TWA (např. nástrojem Bubblewrap) pro adresu služby a podepište ho; zapište si název balíčku a otisk SHA-256 podpisového klíče.',
        'V konzoli → Nastavení služby vyplňte twa_package a twa_sha256 – web pak vystaví ověřovací soubor pro Google.',
        'Nahrajte balíček do Google Play a projděte schválením.',
    ], '', '25 USD jednorázově', '', ''],
    'isir' => ['Insolvenční rejstřík (ISIR)', 'Hlídání insolvencí vlastníků – veřejná služba, žádný účet ani smlouva.', [
        'Nic zařizovat nemusíte.',
        'Jen ověřte na produkci v jednom domě: Insolvence vlastníků → přidat fyzickou osobu → „Zkontrolovat teď“, že se vrátí výsledek (pole pro fyzické osoby nešlo ověřit proti živé službě).',
    ], '', 'zdarma', 'insolvence', ''],
];
