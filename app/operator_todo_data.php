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
    'sso-google' => ['Přihlášení přes Google', 'Obyvatelé, výbory a pracovníci partnerů se přihlásí účtem Google (jen ti, kdo účet na webu už mají a propojí si ho).', [
        'Otevřete console.cloud.google.com a přihlaste se firemním účtem Google (účet, který bude aplikaci spravovat i za rok).',
        'Nahoře vyberte „Vytvořit projekt“, pojmenujte ho např. „Společný WEB – přihlášení“ a vytvořte.',
        'V menu „APIs a služby → Obrazovka souhlasu OAuth“: typ uživatele „Externí“, název aplikace „Společný WEB“, e-mail podpory a vývojáře, logo nepovinné. Rozsahy přidejte jen openid, email a profile. Pak „Publikovat aplikaci“ (jinak se přihlásí jen testovací uživatelé).',
        'V „APIs a služby → Přihlašovací údaje“ zvolte „Vytvořit přihlašovací údaje → ID klienta OAuth“, typ „Webová aplikace“.',
        'Do „Autorizované URI přesměrování“ vložte přesně návratovou adresu níže (pro staging i produkci zvlášť, pokud chcete zkoušet na stagingu).',
        'Po uložení zkopírujte „ID klienta“ a „Tajný klíč klienta“.',
        'Na serveru (správa hostingu → soubory) otevřete storage/config.php a do části sso vložte řádek níže s těmito hodnotami. Soubor uložte.',
        'Obnovte tuto stránku – stav se změní na „nastaveno“. Pak v Nastavení služby → Beta program přepněte „Přihlášení přes Google, Microsoft, Apple a Facebook“ na beta (jen Premium) nebo spuštěno (všichni).',
    ], "'sso' => ['google' => ['client_id' => '…', 'client_secret' => '…']],", 'zdarma', 'sso', '/sso/callback/google'],
    'sso-microsoft' => ['Přihlášení přes Microsoft', 'Přihlášení osobním (Outlook.com, Hotmail) i pracovním účtem Microsoft.', [
        'Otevřete entra.microsoft.com (Microsoft Entra) a přihlaste se účtem, pod kterým bude aplikace registrovaná.',
        'V menu „Identita → Aplikace → Registrace aplikací“ zvolte „Nová registrace“.',
        'Název „Společný WEB“; „Podporované typy účtů“: účty v libovolném adresáři organizace a osobní účty Microsoft.',
        'Identifikátor URI přesměrování: platforma „Web“ a návratová adresa níže. Zaregistrujte.',
        'Na přehledu aplikace zkopírujte „ID aplikace (klienta)“.',
        'V „Certifikáty a tajné kódy → Nový tajný klíč klienta“ vytvořte klíč s nejdelší platností a zkopírujte jeho Hodnotu (ukáže se jen jednou). Do kalendáře si poznamenejte datum vypršení.',
        'Do storage/config.php do části sso vložte řádek níže s těmito hodnotami.',
        'Obnovte tuto stránku a v Beta programu zapněte přihlášení (viz Google).',
    ], "'sso' => ['microsoft' => ['client_id' => '…', 'client_secret' => '…']],", 'zdarma', 'sso', '/sso/callback/microsoft'],
    'sso-apple' => ['Přihlášení přes Apple', 'Přihlášení účtem Apple (iPhone). Apple vyžaduje placený vývojářský účet.', [
        'Zaplaťte Apple Developer Program (developer.apple.com, 99 USD ročně) – na firmu je potřeba číslo D-U-N-S.',
        'V „Certificates, Identifiers & Profiles → Identifiers“ vytvořte App ID s funkcí „Sign in with Apple“.',
        'Vytvořte „Services ID“ (např. cz.spolecnyweb.login), zapněte u něj „Sign in with Apple“ a v „Configure“ zadejte doménu spolecnyweb.cz a návratovou adresu níže.',
        'V „Keys“ vytvořte klíč s „Sign in with Apple“ a stáhněte soubor .p8 (jde jen jednou). Zapište si Key ID a Team ID (vpravo nahoře).',
        'Soubor .p8 nahrajte na server do složky storage (mimo veřejný web), ne do repozitáře.',
        'Do storage/config.php do části sso vložte řádek níže: client_id = Services ID, team_id, key_id a private_key_path = cesta k souboru .p8.',
        'Obnovte tuto stránku a v Beta programu zapněte přihlášení.',
    ], "'sso' => ['apple' => ['client_id' => 'cz.spolecnyweb.login', 'team_id' => '…', 'key_id' => '…', 'private_key_path' => __DIR__ . '/apple-signin.p8']],", '99 USD ročně', 'sso', '/sso/callback/apple'],
    'sso-facebook' => ['Přihlášení přes Facebook', 'Přihlášení účtem Facebook. Podle e-mailu z Facebooku se k existujícímu účtu nepřihlašuje – jen účty, které si uživatel propojil sám.', [
        'Otevřete developers.facebook.com a přihlaste se účtem, pod kterým bude aplikace (ideálně účet firmy, ne osobní).',
        '„Moje aplikace → Vytvořit aplikaci“, případ použití „Ověřování a vyžádání dat od uživatelů pomocí Facebook Login“, typ „Consumer“. Název „Společný WEB“.',
        'V aplikaci otevřete „Facebook Login → Nastavení“ a do „Platné URI pro přesměrování OAuth“ vložte návratovou adresu níže. Uložte.',
        'V „Nastavení aplikace → Základní“ vyplňte adresu zásad ochrany osobních údajů (https://spolecnyweb.cz/ochrana-udaju), podmínek (https://spolecnyweb.cz/podminky), ikonu a kategorii. Zkopírujte „ID aplikace“ a „Tajný klíč aplikace“.',
        'V „Ověření firmy“ ověřte firmu (Meta to pro přihlášení veřejnosti vyžaduje; trvá to dny).',
        'Přepněte aplikaci z režimu „Vývoj“ do „Živé“ (přepínač nahoře) – do té doby se přihlásí jen správci aplikace.',
        'Do storage/config.php do části sso vložte řádek níže s ID a tajným klíčem.',
        'Obnovte tuto stránku a v Beta programu zapněte přihlášení.',
    ], "'sso' => ['facebook' => ['app_id' => '…', 'app_secret' => '…']],", 'zdarma', 'sso', '/sso/callback/facebook'],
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
    'katastr' => ['Katastr – WSDP ČÚZK', 'Kontrola změn vlastníků v katastru (domy ji platí z kreditu, 149 Kč za list vlastnictví).', [
        'Na nahlizenidokn.cuzk.gov.cz → „Dálkový přístup“ podejte žádost o účet dálkového přístupu pro firmu (smlouva s ČÚZK, placený přístup).',
        'Po schválení si v aplikaci DP vytvořte uživatele pro webové služby (WSDP) a zapište si přihlašovací jméno a heslo.',
        'Do storage/config.php vložte část katastr podle řádku níže.',
        'Obnovte tuto stránku a v Beta programu přepněte „Sledování změn v katastru“ na beta.',
        'V administraci zkušebního domu: Katastr a rejstříky → zadat k. ú. a LV → „Zkontrolovat teď“.',
    ], "'katastr' => ['user' => '…', 'password' => '…'],", 'cca 100 Kč za výpis LV (neověřeno)', 'katastr', ''],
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
