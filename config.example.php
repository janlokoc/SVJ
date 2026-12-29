<?php
// Nastavení databáze MySQL / MariaDB.
//
// 1. U poskytovatele hostingu si založte databázi (název, uživatel, heslo).
// 2. Tento soubor zkopírujte do složky storage pod názvem config.php
//    (tedy storage/config.php) a doplňte údaje.
// 3. Otevřete web – tabulky a výchozí obsah se vytvoří samy.
//
// Bez souboru storage/config.php web použije databázi SQLite uloženou
// ve složce storage (vhodné pro vyzkoušení na vlastním počítači).
return [
    // Provoz pro více SVJ: odkomentujte a uveďte hlavní doménu. Každé společenství pak má adresu nazev.domena
    // a hlavní správce je zakládá na adrese samotné domény. Bez tohoto řádku web běží pro jedno společenství.
    // 'platform' => ['domain' => 'svj.cz'],
    //
    // Weby společenství běží vždy na subdoménách (zahradni.svj.cz); potřebují zástupný DNS záznam a certifikát pro *.svj.cz.
    //
    // Zkoušení z telefonu v domácí síti: přidejte IP adresu počítače mezi další adresy. Na počítači pak weby běží
    // na zahradni.localhost, z telefonu se tentýž web otevře jako složka: http://192.168.1.20:8080/zahradni/
    // 'platform' => ['domain' => 'localhost', 'aliases' => ['192.168.1.20']],
    //
    // Zkoušení přes internet (iPad, telefon, další lidé) přes Cloudflare Tunnel – viz README a tools/tunel.sh.
    // 'tunnel' => true přijme dočasnou adresu https://…trycloudflare.com; weby SVJ se na ní otevírají jako složky.
    // 'platform' => ['domain' => 'localhost', 'tunnel' => true],

    // AI pomocník pro výbor (volitelný): návrhy oznámení, uhlazení textu, odpovědi na hlášení.
    // Vyžaduje knihovnu (ve složce webu spusťte: composer install) a klíč ke službě Claude z console.anthropic.com.
    // Text, který správce pomocníkovi zadá, se odesílá společnosti Anthropic; použití se platí podle spotřeby.
    // Zkušební prostředí: pruh na každé stránce, zákaz indexování a e-maily jen na jednu adresu (bez ní se neodesílají).
    // 'env' => 'staging', 'staging_mail' => 'vy@example.cz',

    // Odesílání e-mailů přes SMTP server (doporučeno na vlastním počítači a tam, kde hosting neumí funkci mail()).
    // Seznam: host smtp.seznam.cz, port 465, secure ssl; Gmail: smtp.gmail.com, 465, ssl a „heslo aplikace“;
    // Brevo: smtp-relay.brevo.com, 587, tls. Odesílatel (Nastavení webu → e-mail odesílatele) musí patřit k tomuto účtu.
    // 'smtp' => ['host' => 'smtp.seznam.cz', 'port' => 465, 'secure' => 'ssl', 'user' => 'vy@seznam.cz', 'password' => '…'],

    // Plánovač hostingu (webcron) volá https://vase-domena.cz/cron/<klíč> – odešle frontu e-mailů a spustí denní úlohy
    // i u webů, kam ten den nikdo nepřišel. Klíč: náhodný řetězec (např. `openssl rand -hex 20`).
    // 'cron_key' => '…',

    // Odpovědi e-mailem: odpověď na upozornění (hlášení provozovateli, závady) se sama připojí ke správnému vláknu.
    // Jedna schránka pro celou službu; web ji čte přes IMAP při každém volání cronu výše. Bez této sekce je funkce vypnutá
    // a e-maily uvádějí, že odpověď na e-mail se nepřipojí. Zpracované zprávy jdou do složky Zpracovano, odmítnuté
    // do Nezpracovano; obojí se po keep_days dnech maže (0 = zpracované hned). Na zkušebním webu ('env' => 'staging')
    // se schránka použije jen s 'staging_ok' => true – staging nesmí číst produkční schránku (použijte jinou).
    // 'inbound' => ['host' => 'imap.example.cz', 'port' => 993, 'secure' => 'ssl', 'user' => 'odpovedi@vase-domena.cz',
    //               'password' => '…', 'address' => 'odpovedi@vase-domena.cz', 'folder' => 'INBOX', 'keep_days' => 30],

    // Pravidelná záloha (GitHub Actions stahuje https://vase-domena.cz/zaloha s klíčem v hlavičce X-Backup-Key), klíč aspoň 32 znaků: `openssl rand -hex 32`.
    // 'backup_key' => '…',

    // Limity hostingu pro stránku Místo na hostingu (konzole → Provoz); od 80 % konzole upozorní.
    // 'hosting' => ['disk_gb' => 20, 'files' => 200000],

    // Limit odesílání e-mailů za hodinu pro celou službu (Český hosting v prosinci 2026 uvádí 300 na uživatele; ověřte u svého tarifu).
    // Hromadné zprávy (rozeslání, upozornění na spotřebu, upomínky) nad limit čekají ve frontě a odcházejí postupně.
    // 'mail' => ['per_hour' => 800, 'bulk_per_hour' => 200],

    // Klíč z Claude Console → API keys. Osobní klíč (sk-ant-usr…), který není vázaný na jeden workspace,
    // potřebuje i ID workspace (Console → Workspaces, sloupec ID); klíč vytvořený pro jeden workspace ho nepotřebuje.
    // 'ai' => ['api_key' => 'sk-ant-…', 'workspace_id' => 'wrkspc_…', 'model' => 'claude-opus-5-5', 'monthly_limit' => 30],

    // ---------- Placené a smluvní služby (beta program; v konzoli /sprava zapnete beta_<funkce>) ----------
    // SMS zprávy vlastníkům: brána GoSMS (gosms.eu) nebo BulkGate (bulkgate.com). Bránu zvolíte v konzoli → SMS.
    // 'sms' => ['gosms_client_id' => '…', 'gosms_client_secret' => '…', 'gosms_channel' => 123,
    //           'bulkgate_app_id' => '…', 'bulkgate_token' => '…', 'bulkgate_sender' => 'gText', 'bulkgate_sender_value' => 'SVJ'],
    // Papírové dopisy vlastníkům přes DopisOnline České pošty (online.postservis.cz). Zkušební prostředí pošty: 'url' => 'https://online.test.postservis.cz'.
    // 'dopisonline' => ['user' => '…', 'password' => '…'],
    // Propojení s účty u dalších bank (PSD2) přes GoCardless Bank Account Data – Secret ID a Secret Key z jejich portálu.
    // 'bank' => ['gocardless_id' => '…', 'gocardless_key' => '…'],
    // Sledování změn v katastru – účet do Webové služby dálkového přístupu ČÚZK (WSDP).
    // 'katastr' => ['user' => '…', 'password' => '…'],
    // Lustrace v Centrální evidenci exekucí – API klíč od Exekutorské komory (ceecr.cz). Nejdřív testovací klíč a 'url' testovacího prostředí.
    // 'exekuce' => ['api_key' => '…', 'api_secret' => '…'],
    // Ověření hlasu přes Bank iD (developer.bankid.cz); 'issuer' => 'sandbox' nebo 'production'.
    // 'bankid' => ['client_id' => '…', 'client_secret' => '…', 'issuer' => 'sandbox'],
    // Přihlášení přes Google, Microsoft, Apple a Facebook. Adresa pro návrat u každého poskytovatele:
    // https://<doména služby>/sso/callback/<google|microsoft|apple|facebook>
    // 'sso' => [
    //     'google' => ['client_id' => '….apps.googleusercontent.com', 'client_secret' => '…'],
    //     'microsoft' => ['client_id' => '…', 'client_secret' => '…'],
    //     'facebook' => ['app_id' => '…', 'app_secret' => '…'],
    //     'apple' => ['client_id' => 'cz.spolecnyweb.login', 'team_id' => '…', 'key_id' => '…', 'private_key_path' => '/cesta/mimo/web/AuthKey.p8'],
    // ],
    // Upozornění do aplikace pro iPhone přes Apple (APNs). Klíč .p8 s povolenou službou „Apple Push Notifications service (APNs)“
    // z developer.apple.com → Keys; 'key' je cesta k souboru mimo web, nebo přímo jeho obsah. 'env' musí odpovídat aplikaci:
    // production = App Store a TestFlight, sandbox = sestavení nahrané z Xcode. Bez této sekce se do aplikace nic neodesílá.
    // 'apns' => ['key_id' => '…', 'team_id' => '…', 'key' => '/cesta/mimo/web/AuthKey.p8', 'topic' => 'cz.spolecnyweb.app', 'env' => 'production'],

    'db' => [
        'driver' => 'mysql',
        'host' => 'localhost',   // adresu serveru uvádí hosting; někdy to není localhost
        'port' => 3306,
        'name' => '',            // název databáze
        'user' => '',            // uživatel databáze
        'password' => '',        // heslo k databázi
    ],
];
