<?php
declare(strict_types=1);

// Platforma pro více SVJ: seznam společenství a účty hlavních správců jsou v samostatné databázi,
// data jednotlivých společenství leží odděleně ve storage/tenants/<adresa>/.

const RESERVED_SLUGS = ['www', 'admin', 'api', 'mail', 'smtp', 'ftp', 'static', 'assets', 'platforma', 'svj', 'ukazka-honebni', 'ukazka-zahradky', 'ukazka-spolek'];

/** Hlavní doména platformy podle nastavení (ta, kterou uvidí zákazníci). */
function platform_main_domain(): string
{
    return strtolower((string) (app_config()['platform']['domain'] ?? ''));
}
/** Požadavek přišel přes další adresu serveru (např. IP adresa počítače v domácí síti při zkoušení z telefonu). */
function platform_via_alias(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($host !== '' && !empty(app_config()['platform']['tunnel']) && preg_match('/^[a-z0-9-]+\.trycloudflare\.com$/', $host)) {
        return true;   // dočasná adresa Cloudflare Tunnel (při každém spuštění jiná) – zapíná se v configu volbou 'tunnel' => true
    }
    return $host !== '' && in_array($host, array_map('strtolower', (array) (app_config()['platform']['aliases'] ?? [])), true);
}
/** Doména, přes kterou návštěvník právě přišel: hlavní, nebo další adresa serveru. Na ni míří vytvářené odkazy. */
function platform_domain(): string
{
    $domain = platform_main_domain();
    return $domain !== '' && platform_via_alias() ? strtolower(preg_replace('/:\d+$/', '', (string) $_SERVER['HTTP_HOST'])) : $domain;
}
/** Hlavní varianta adres: weby jako složky (svj.cz/zahradni) místo subdomén (zahradni.svj.cz). */
function platform_main_paths(): bool
{
    // Weby společenství běží vždy na subdoménách (zahradni.svj.cz). Dřívější volba 'mode' => 'path' se už nepoužívá;
    // složky zůstávají jen pro přístup přes další adresu serveru (IP adresu při zkoušení z telefonu).
    return false;
}
/**
 * Právě platná varianta adres. Přes další adresu serveru (IP adresu) subdomény neexistují,
 * proto se tam weby otevírají vždy jako složky – i když hlavní doména používá subdomény.
 */
function platform_paths(): bool
{
    return platform_main_paths() || platform_via_alias();
}
/** Adresa webu společenství bez https://, jak ji uvidí zákazníci na hlavní doméně. */
function tenant_address(string $slug): string
{
    return platform_main_paths() ? platform_main_domain() . '/' . $slug : $slug . '.' . platform_main_domain();
}
/** První části adresy, které na hlavní doméně patří platformě, a nemohou proto být adresou společenství. */
const PLATFORM_PATHS = ['jak-zacit', 'ochrana-udaju', 'povinnosti-vyboru', 'funkce', 'vzhled', 'pripravujeme', 'napojeni', 'zajem', 'domena-povolena', 'sprava', 'registrace', 'podminky', 'zpracovani-udaju', 'hlaseni', 'assets', 'storage', 'app', 'tools', 'index', 'favicon', 'robots', 'sitemap', 'bankid', 'kontakt', 'cenik', 'api', 'static', 'cron', 'zaloha', 'partner', 'pro-spravce', 'srovnani', 'mesicni-informace-o-spotrebe', 'cena-servisu-vytahu', 'umela-inteligence', 'bezpecnost', 'sso', 'doporuceni', 'kdo-za-tim-stoji', 'smazani-udaju', 'stav', '.well-known', 'pristupnost', 'prihlaseni', 'proc-my', 'o-nas', 'pruvodce', 'vzory', 'aplikace', 'honebni-spolecenstva', 'zahradkarske-osady', 'spolky', 'pro'];
function platform_enabled(): bool
{
    return platform_domain() !== '';
}
/** Poslední migrace databáze služby (PRAGMA user_version) – při nové migraci zvýšit; hlídá PlatformDbVersionTest. */
const PLATFORM_DB_VERSION = 58;
function platform_db(): SvjPdo
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $found = glob(ROOT_STORAGE . '/platform-*.sqlite');
    $file = $found ? $found[0] : ROOT_STORAGE . '/platform-' . bin2hex(random_bytes(12)) . '.sqlite';
    $pdo = new SvjPdo('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_STATEMENT_CLASS => [SvjStatement::class]]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    if (!$found) {
        $pdo->exec(<<<'SQL'
CREATE TABLE tenants (
  slug TEXT PRIMARY KEY,
  name TEXT NOT NULL, title TEXT NOT NULL, accent TEXT NOT NULL DEFAULT '', tagline TEXT NOT NULL DEFAULT '', "full" TEXT NOT NULL DEFAULT '',
  address TEXT NOT NULL DEFAULT '', unit_prefix TEXT NOT NULL DEFAULT '', entrances TEXT NOT NULL DEFAULT 'A', look TEXT NOT NULL DEFAULT 'les', lang TEXT NOT NULL DEFAULT 'cs',
  custom_domain TEXT NOT NULL DEFAULT '', seed TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL
);
CREATE TABLE super_admins (
  id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL, password_hash TEXT NOT NULL,
  totp_secret TEXT, totp_enabled INTEGER NOT NULL DEFAULT 0, totp_last INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, last_login_at TEXT
);
CREATE TABLE platform_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT NOT NULL, admin TEXT NOT NULL DEFAULT '', ip TEXT NOT NULL DEFAULT '', action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '');
CREATE TABLE attempts (ip TEXT NOT NULL, at INTEGER NOT NULL);
SQL);
    }
    // Databáze je aktuální (běžný případ): jeden dotaz místo kontroly každé migrace zvlášť.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= PLATFORM_DB_VERSION) {
        return $pdo;
    }
    // Pozdější rozšíření: předplatné, platby, nastavení služby a samoobslužná registrace.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 1) {
        $pdo->exec(<<<'SQL'
ALTER TABLE tenants ADD COLUMN billing INTEGER NOT NULL DEFAULT 0;
ALTER TABLE tenants ADD COLUMN trial_ends TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN paid_until TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN owner_name TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN owner_email TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN reminded TEXT NOT NULL DEFAULT '';
CREATE TABLE payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT, tenant TEXT NOT NULL, vs TEXT NOT NULL DEFAULT '', amount INTEGER NOT NULL, months INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending', created_at TEXT NOT NULL, claimed_at TEXT, paid_at TEXT, period_from TEXT, period_to TEXT,
  confirmed_by TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT ''
);
CREATE INDEX payments_tenant ON payments (tenant);
CREATE TABLE platform_settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE signups (ip TEXT NOT NULL, at INTEGER NOT NULL);
PRAGMA user_version = 1;
SQL);
    }
    // Ukázkový web, souhlas s podmínkami a faktury.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
        $pdo->exec(<<<'SQL'
ALTER TABLE tenants ADD COLUMN demo INTEGER NOT NULL DEFAULT 0;
ALTER TABLE tenants ADD COLUMN terms_at TEXT NOT NULL DEFAULT '';
ALTER TABLE payments ADD COLUMN invoice_no TEXT NOT NULL DEFAULT '';
ALTER TABLE payments ADD COLUMN invoice_data TEXT NOT NULL DEFAULT '';
PRAGMA user_version = 2;
SQL);
    }
    // Evidence odeslaných upozornění (konec zkušební doby, platby, chystané smazání).
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 3) {
        $pdo->exec(<<<'SQL'
CREATE TABLE tenant_notices (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant TEXT NOT NULL, tenant_name TEXT NOT NULL DEFAULT '', at TEXT NOT NULL, kind TEXT NOT NULL, email TEXT NOT NULL DEFAULT '', sent INTEGER NOT NULL DEFAULT 0, subject TEXT NOT NULL DEFAULT '');
CREATE INDEX tenant_notices_tenant ON tenant_notices (tenant);
PRAGMA user_version = 3;
SQL);
    }
    // Šablona vzhledu a vlastní doména jako placený doplněk.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 4) {
        $pdo->exec(<<<'SQL'
ALTER TABLE tenants ADD COLUMN style TEXT NOT NULL DEFAULT 'klasik';
ALTER TABLE tenants ADD COLUMN domain_request TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN domain_status TEXT NOT NULL DEFAULT '';
ALTER TABLE tenants ADD COLUMN domain_until TEXT NOT NULL DEFAULT '';
ALTER TABLE payments ADD COLUMN kind TEXT NOT NULL DEFAULT 'service';
ALTER TABLE payments ADD COLUMN item TEXT NOT NULL DEFAULT '';
PRAGMA user_version = 4;
SQL);
    }
    // Placený doplněk AI Plus.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 5) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN ai_until TEXT NOT NULL DEFAULT ''; PRAGMA user_version = 5;");
    }
    // Zájem o připravované funkce.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 6) {
        $pdo->exec("CREATE TABLE feature_interest (id INTEGER PRIMARY KEY AUTOINCREMENT, feature TEXT NOT NULL, tenant TEXT NOT NULL DEFAULT '', contact TEXT NOT NULL DEFAULT '', at TEXT NOT NULL, ip TEXT NOT NULL DEFAULT ''); PRAGMA user_version = 6;");
    }
    // Prokliky na detail připravovaných funkcí.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 7) {
        $pdo->exec("CREATE TABLE feature_views (id INTEGER PRIMARY KEY AUTOINCREMENT, feature TEXT NOT NULL, tenant TEXT NOT NULL DEFAULT '', visitor TEXT NOT NULL, day TEXT NOT NULL, at TEXT NOT NULL);
            CREATE INDEX feature_views_f ON feature_views (feature, day); PRAGMA user_version = 7;");
    }
    // Edice a zkoušení placených funkcí.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 8) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN plan TEXT NOT NULL DEFAULT '';
            CREATE TABLE feature_trials (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant TEXT NOT NULL, feature TEXT NOT NULL, started TEXT NOT NULL, ends TEXT NOT NULL, warned TEXT NOT NULL DEFAULT '', UNIQUE (tenant, feature));
            PRAGMA user_version = 8;");
    }
    // Objednávky jednorázového převodu obsahu ze starého webu.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 9) {
        $pdo->exec("CREATE TABLE migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant TEXT NOT NULL, url TEXT NOT NULL, scope TEXT NOT NULL DEFAULT '', access TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '',
            contact_name TEXT NOT NULL DEFAULT '', contact_email TEXT NOT NULL DEFAULT '', contact_phone TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'ordered', payment_id INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL, done_at TEXT NOT NULL DEFAULT '', done_note TEXT NOT NULL DEFAULT ''); PRAGMA user_version = 9;");
    }
    // Měsíční platba a smazání webu na žádost jeho správce.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 10) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN period TEXT NOT NULL DEFAULT 'year';
            ALTER TABLE tenants ADD COLUMN delete_at TEXT NOT NULL DEFAULT '';
            ALTER TABLE tenants ADD COLUMN delete_by TEXT NOT NULL DEFAULT '';
            PRAGMA user_version = 10;");
    }
    // Automatické prodlužování předplatného (lze vypnout) a den poslední obnovy ukázkového webu.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 11) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN auto_renew INTEGER NOT NULL DEFAULT 1; PRAGMA user_version = 11;");
    }
    // Úložiště navíc jako placený doplněk.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 12) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN storage_extra INTEGER NOT NULL DEFAULT 0; ALTER TABLE tenants ADD COLUMN storage_until TEXT NOT NULL DEFAULT ''; PRAGMA user_version = 12;");
    }
    // Doporučení: kód webu, kdo koho doporučil, kredit na další platbu a sleva uplatněná u platby.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 13) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN ref_code TEXT NOT NULL DEFAULT ''; ALTER TABLE tenants ADD COLUMN referred_by TEXT NOT NULL DEFAULT ''; ALTER TABLE tenants ADD COLUMN credit INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE payments ADD COLUMN discount INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE referrals (id INTEGER PRIMARY KEY AUTOINCREMENT, referrer TEXT NOT NULL, referred TEXT NOT NULL UNIQUE, referred_name TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, rewarded_at TEXT NOT NULL DEFAULT '', amount INTEGER NOT NULL DEFAULT 0);
            PRAGMA user_version = 13;");
    }
    // Počet návštěv přes odkaz s doporučením.
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 14) {
        $pdo->exec("ALTER TABLE tenants ADD COLUMN ref_clicks INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 14;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 15) {
        // Ceny jsou bez DPH: u platby si pamatujeme sazbu, která se k ní připočítává (0 = neplátce).
        $pdo->exec("ALTER TABLE payments ADD COLUMN vat_rate INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 15;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 16) {
        // Měsíční placení je zrušené: nezaplacené měsíční výzvy se ruší, zaplacené období doběhne.
        $pdo->exec("UPDATE payments SET status = 'cancelled' WHERE kind = 'service' AND months = 1 AND status IN ('pending','claimed');
            UPDATE tenants SET period = 'year'; PRAGMA user_version = 16;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 17) {
        // Standard: 500 hromadných e-mailů měsíčně místo 1 000 – jen pokud provozovatel výchozí hodnotu neměnil.
        $pdo->exec("UPDATE platform_settings SET value = '500' WHERE key = 'lim_standard_mails' AND value = '1000'; PRAGMA user_version = 17;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 18) {
        // Nové ceny: Standard 2 990 Kč, Premium 5 990 Kč ročně – jen pokud provozovatel výchozí ceny neměnil.
        // Už vystavené výzvy k platbě a zaplacená období se nemění.
        $pdo->exec("UPDATE platform_settings SET value = '5990' WHERE key = 'price_premium' AND value = '2990';
            UPDATE platform_settings SET value = '2990' WHERE key = 'price_standard' AND value = '1490'; PRAGMA user_version = 18;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 19) {
        // Edice Zdarma: 5 MB úložiště, 20 účtů, 30 e-mailů měsíčně – jen pokud provozovatel výchozí hodnoty neměnil.
        // Kdo je nad limitem, o nic nepřijde; jen nepřidá nic dalšího, dokud neuvolní místo nebo nepřejde na vyšší edici.
        $pdo->exec("UPDATE platform_settings SET value = '5' WHERE key = 'lim_free_storage' AND value = '50';
            UPDATE platform_settings SET value = '20' WHERE key = 'lim_free_users' AND value IN ('30', '10');
            UPDATE platform_settings SET value = '30' WHERE key = 'lim_free_mails' AND value = '50'; PRAGMA user_version = 19;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 20) {
        // Zdarma nakonec 20 účtů (malý dům); oprava pro platformy, kde už proběhla předchozí změna na 10.
        $pdo->exec("UPDATE platform_settings SET value = '20' WHERE key = 'lim_free_users' AND value = '10'; PRAGMA user_version = 20;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 21) {
        // AI kredity: dokoupené dotazy na AI nad rámec měsíčního limitu edice (nepropadají).
        $pdo->exec("ALTER TABLE tenants ADD COLUMN ai_credits INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 21;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 22) {
        // Storno zaplacené faktury opravným dokladem (vlastní číselná řada D+rok+pořadí).
        $pdo->exec("ALTER TABLE payments ADD COLUMN storno_no TEXT NOT NULL DEFAULT '';
            ALTER TABLE payments ADD COLUMN storno_at TEXT NOT NULL DEFAULT '';
            ALTER TABLE payments ADD COLUMN storno_by TEXT NOT NULL DEFAULT '';
            ALTER TABLE payments ADD COLUMN storno_reason TEXT NOT NULL DEFAULT '';
            PRAGMA user_version = 22;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 23) {
        // Partneři – správcovské firmy s více domy a společnou fakturou.
        partner_schema($pdo);
        $pdo->exec('PRAGMA user_version = 23');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 24) {
        // Pracovníci partnera: upozornění na nová hlášení z domů (dá se vypnout v portálu).
        $pdo->exec('ALTER TABLE partner_users ADD COLUMN notify_tickets INTEGER NOT NULL DEFAULT 1; PRAGMA user_version = 24;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 25) {
        // Partner: odkaz na odběr kalendáře, značka na webech domů, registrační odkaz, šablony a cena pro SVJ.
        $pdo->exec("ALTER TABLE partner_users ADD COLUMN cal_token TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN web TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN logo TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN brand INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE partners ADD COLUMN ref_code TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN resale TEXT NOT NULL DEFAULT '';
            ALTER TABLE tenants ADD COLUMN partner_resale INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE IF NOT EXISTS partner_templates (id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, kind TEXT NOT NULL DEFAULT 'post', name TEXT NOT NULL,
                title TEXT NOT NULL DEFAULT '', body TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT '');
            PRAGMA user_version = 25;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 26) {
        // Partner fakturuje společenstvím přímo z portálu (SVJ platí partnerovi, partner platformě).
        $pdo->exec("ALTER TABLE partners ADD COLUMN account TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN iban TEXT NOT NULL DEFAULT '';
            ALTER TABLE partners ADD COLUMN vat_rate INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE partners ADD COLUMN inv_due INTEGER NOT NULL DEFAULT 14;
            CREATE TABLE IF NOT EXISTS partner_svj_invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, tenant TEXT NOT NULL, number TEXT NOT NULL, vs TEXT NOT NULL,
                issued TEXT NOT NULL, due TEXT NOT NULL, period_from TEXT NOT NULL DEFAULT '', period_to TEXT NOT NULL DEFAULT '', item TEXT NOT NULL DEFAULT '', amount INTEGER NOT NULL DEFAULT 0,
                vat_rate INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'issued', paid_at TEXT NOT NULL DEFAULT '', data TEXT NOT NULL DEFAULT '', created_by TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT '');
            CREATE INDEX IF NOT EXISTS psi_partner ON partner_svj_invoices (partner_id, issued);
            CREATE INDEX IF NOT EXISTS psi_tenant ON partner_svj_invoices (tenant);
            PRAGMA user_version = 26;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 27) {
        // Nižší ceny (11/2026): Standard 1 990 Kč, Premium 4 490 Kč ročně – jen pokud provozovatel ceny neměnil.
        // Zaplacená období platí dál; nová cena se použije u další objednávky a prodloužení.
        platform_prices_2026_11($pdo);
        $pdo->exec('PRAGMA user_version = 27;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 28) {
        // Kredit služeb (app/ext/credit_lib.php): jeden předplacený kredit v Kč na dům, doplňky k ročnímu předplatnému,
        // převod zbývajícího SMS kreditu na Kč a nové ceny služeb – jen pokud je provozovatel neměnil.
        credit_schema($pdo);
        addons_schema($pdo);
        credit_migrate_sms($pdo);
        $pdo->exec("UPDATE platform_settings SET value = '30' WHERE key = 'rej_katastr_days' AND value = '7';
            UPDATE platform_settings SET value = '99' WHERE key = 'rej_price_exekuce' AND value = '90';
            PRAGMA user_version = 28;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 29) {
        // Beta program (11/2026): funkce, které byly „připravujeme“, jdou do testování v betě (jen edice Premium).
        platform_beta_2026_11($pdo);
        $pdo->exec('PRAGMA user_version = 29;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 30) {
        // Shromáždění online je v ceně edice Standard i Premium – dřívější výchozí cena 490 Kč (uložená z konzole) se ruší.
        $pdo->exec("DELETE FROM platform_settings WHERE key = 'price_online_meeting' AND value = '490'; PRAGMA user_version = 30;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 31) {
        // Požadavky na napojení na programy správy domů a účetnictví (formulář na webu služby a v administraci domu).
        $pdo->exec("CREATE TABLE integration_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, program TEXT NOT NULL, other TEXT NOT NULL DEFAULT '', what TEXT NOT NULL DEFAULT '',
            contact TEXT NOT NULL DEFAULT '', tenant TEXT NOT NULL DEFAULT '', at TEXT NOT NULL, ip TEXT NOT NULL DEFAULT ''); PRAGMA user_version = 31;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 32) {
        // Zkouška celé edice na 30 dní (jednou za web) a příloha k objednávce převodu (export ze starého webu nebo portálu).
        $pdo->exec("ALTER TABLE tenants ADD COLUMN trial_plan TEXT NOT NULL DEFAULT ''; ALTER TABLE tenants ADD COLUMN trial_used TEXT NOT NULL DEFAULT '';
            ALTER TABLE migrations ADD COLUMN export_file TEXT NOT NULL DEFAULT ''; ALTER TABLE migrations ADD COLUMN export_name TEXT NOT NULL DEFAULT '';
            ALTER TABLE migrations ADD COLUMN export_url TEXT NOT NULL DEFAULT ''; PRAGMA user_version = 32;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 33) {
        // Obchod (app/sales_lib.php): známý/cizí dům, zakládající domy se zamčenou cenou, kontakty a doporučení výborů.
        $pdo->exec("ALTER TABLE tenants ADD COLUMN known INTEGER NOT NULL DEFAULT 0; ALTER TABLE tenants ADD COLUMN founding TEXT NOT NULL DEFAULT '';
            ALTER TABLE tenants ADD COLUMN founding_std INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE leads (id INTEGER PRIMARY KEY AUTOINCREMENT, house TEXT NOT NULL, contact TEXT NOT NULL DEFAULT '', source TEXT NOT NULL DEFAULT 'jine',
              stage TEXT NOT NULL DEFAULT 'kontakt', tenant TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', demo_done INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE testimonials (id INTEGER PRIMARY KEY AUTOINCREMENT, text TEXT NOT NULL, who TEXT NOT NULL, house TEXT NOT NULL DEFAULT '', consent TEXT NOT NULL DEFAULT '',
              visible INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL);
            PRAGMA user_version = 33;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 34) {
        // Obchod – doporučitelé (app/sales_lib.php): vlastní odkaz se slevou na první roční platbu, sledování, kolik webů ho použilo.
        $pdo->exec("CREATE TABLE promoters (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, code TEXT NOT NULL UNIQUE, discount INTEGER NOT NULL DEFAULT 500,
              note TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1, clicks INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL);
            ALTER TABLE tenants ADD COLUMN promoter_id INTEGER NOT NULL DEFAULT 0; ALTER TABLE tenants ADD COLUMN promoter_discount INTEGER NOT NULL DEFAULT 0;
            PRAGMA user_version = 34;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 35) {
        // Sleva na první rok podle edice (doporučitel i odkaz hotového webu): Standard 500 Kč, Premium 1 000 Kč bez DPH.
        // Už se nepřipisuje jako kredit, ale odečte se jednou z první zaplacené roční platby za edici (payments.welcome).
        $pdo->exec("ALTER TABLE tenants ADD COLUMN welcome_std INTEGER NOT NULL DEFAULT 0; ALTER TABLE tenants ADD COLUMN welcome_prem INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE tenants ADD COLUMN welcome_used INTEGER NOT NULL DEFAULT 0; ALTER TABLE tenants ADD COLUMN welcome_from TEXT NOT NULL DEFAULT '';
            ALTER TABLE payments ADD COLUMN welcome INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE promoters ADD COLUMN discount_premium INTEGER NOT NULL DEFAULT 1000; ALTER TABLE promoters ADD COLUMN display TEXT NOT NULL DEFAULT '';
            UPDATE platform_settings SET value = '500' WHERE key = 'referral_welcome' AND value = '150';
            PRAGMA user_version = 35;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 36) {
        // 12/2026: jednorázové hlasování 500 Kč (z 990 Kč, jen pokud ho provozovatel neměnil); shromáždění online a hybridně
        // (s odpočtem hlasování) je spuštěné pro všechny domy Standard a Premium – už ne „připravujeme“.
        $pdo->exec("UPDATE platform_settings SET value = '500' WHERE key = 'price_vote' AND value = '990';
            DELETE FROM platform_settings WHERE key = 'beta_shromazdeni-online';
            INSERT INTO platform_settings (key, value) VALUES ('beta_shromazdeni-online', 'on');
            PRAGMA user_version = 36;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 37) {
        // Ceník 2027 (rozhodnutí provozovatele 11/2026): Standard 990 Kč, Premium 1 990 Kč ročně (příplatek za jednotky beze změny).
        // Doporučení: nové SVJ sleva 300 Kč v obou edicích, doporučující SVJ kredit 150 Kč, odkaz doporučitele 500 Kč v obou edicích.
        // Edice Zdarma: 50 účtů, 150 hromadných e-mailů měsíčně, 50 MB (dřív 20 / 30 / 5 – web nešel normálně používat).
        // AI: v ceně Zdarma 0, Standard 15, Premium 50 použití měsíčně, dál AI kredity (1 kredit = 1 Kč, odečet skutečná cena × 3),
        // balíčky 100 / 300 / 1 000 kreditů. Ceny tokenů (Kč za milion) se nastaví podle ceníku Opus 5.5 ($4 / $20 při 23 Kč za $) –
        // kredity se pak vždy počítají podle cen nastavených v konzoli (provozovatel je může později změnit).
        $pdo->exec("DELETE FROM platform_settings WHERE key IN ('price_standard', 'price_premium', 'referral_welcome', 'referral_welcome_premium', 'referral_reward',
                'lim_free_ai', 'lim_standard_ai', 'lim_premium_ai');
            INSERT INTO platform_settings (key, value) VALUES ('price_standard', '990'), ('price_premium', '1990'), ('referral_welcome', '300'),
                ('referral_welcome_premium', '300'), ('referral_reward', '150'), ('lim_free_ai', '0'), ('lim_standard_ai', '15'), ('lim_premium_ai', '50');
            DELETE FROM platform_settings WHERE key IN ('ai_price_in', 'ai_price_out');
            INSERT INTO platform_settings (key, value) VALUES ('ai_price_in', '92'), ('ai_price_out', '460');
            UPDATE promoters SET discount = 500, discount_premium = 500;
            INSERT INTO credit_ledger (tenant, at, delta_h, kind, note, by_whom, lot_id, expires_at, ref, qty)
                SELECT slug, datetime('now', 'localtime'), ai_credits * 100, 'migrate', 'Převod dosavadních AI kreditů (1 kredit = 1 Kč)', 'provozovatel', 0,
                    date('now', 'localtime', '+24 months'), 'ai-credits-2027', 0 FROM tenants WHERE ai_credits > 0;
            UPDATE credit_ledger SET lot_id = id WHERE ref = 'ai-credits-2027' AND lot_id = 0;
            UPDATE tenants SET ai_credits = 0 WHERE ai_credits > 0;
            UPDATE tenant_addons SET active = 0 WHERE addon = 'katastr';
            DELETE FROM platform_settings WHERE key IN ('founding_on', 'beta_insolvence', 'price_migration');
            INSERT INTO platform_settings (key, value) VALUES ('founding_on', '0'), ('beta_insolvence', 'on'), ('price_migration', '900');
            DELETE FROM platform_settings WHERE key IN ('lim_free_users', 'lim_free_mails', 'lim_free_storage');
            INSERT INTO platform_settings (key, value) VALUES ('lim_free_users', '50'), ('lim_free_mails', '150'), ('lim_free_storage', '50');
            DELETE FROM platform_settings WHERE key IN ('rej_price_katastr_house', 'rej_price_katastr_lv_extra', 'rej_katastr_days');
            UPDATE platform_settings SET value = replace(value, 'K edici lze objednat doplňky na rok (například úložiště navíc nebo AI kredity) a jednorázové služby (například převod obsahu ze staršího webu). Rozsah a cenu každé z nich uvádí ceník a objednávka.', 'K edici lze objednat doplňky na rok (například úložiště navíc) a jednorázové služby (například převod obsahu ze staršího webu). Rozsah a cenu každé z nich uvádí ceník a objednávka. AI kredity (1 kredit = 1 Kč bez DPH) se kupují předem a čerpají se za použití AI nad rámec použití v ceně edice podle náročnosti dotazu; nepropadají, nevracejí se a nelze je vyplatit v penězích.') WHERE key = 'terms';
            PRAGMA user_version = 37;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 38) {
        // Premium 2027: 100 použití AI měsíčně v ceně (místo 50), převod obsahu zdarma, neomezený počet hlasování (beze změny).
        $pdo->exec("UPDATE platform_settings SET value = '100' WHERE key = 'lim_premium_ai' AND value = '50';
            PRAGMA user_version = 38;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 39) {
        // Zkušební prostředí nemá ukazovat osobní telefon provozovatele (pole „telefon“ v Nastavení služby); produkce beze změny.
        if (function_exists('is_staging') && is_staging()) {
            $pdo->exec("UPDATE platform_settings SET value = '' WHERE key = 'op_phone'");
        }
        $pdo->exec('PRAGMA user_version = 39;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 40) {
        // Doporučení 2027: obě SVJ po 300 Kč kreditu služeb (místo slevy / kreditu na fakturu); doporučitel z Obchodu sleva 300 Kč.
        // Slevy už udělené domům, které ještě nezaplatily, zůstávají (welcome_*).
        $pdo->exec("DELETE FROM platform_settings WHERE key IN ('referral_reward', 'referral_welcome', 'referral_welcome_premium');
            INSERT INTO platform_settings (key, value) VALUES ('referral_reward', '300'), ('referral_welcome', '300'), ('referral_welcome_premium', '300');
            UPDATE promoters SET discount = 300, discount_premium = 300;
            PRAGMA user_version = 40;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 41) {
        platform_terms_2026_11($pdo);
        $pdo->exec('PRAGMA user_version = 41;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 42) {
        platform_terms_support_2026_11($pdo);
        $pdo->exec('PRAGMA user_version = 42;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 43) {
        // Přihlášení přes další účty spuštěné pro všechny (12/2026, Google nastavený). Nabízí se jen poskytovatel s údaji
        // v config.php – Facebook a Microsoft se ukážou samy, jakmile je provozovatel doplní. Apple se nepodporuje.
        $pdo->exec("DELETE FROM platform_settings WHERE key = 'beta_sso'; INSERT INTO platform_settings (key, value) VALUES ('beta_sso', 'on');
            PRAGMA user_version = 43;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 44) {
        // SMS zprávy vlastníkům spuštěné pro všechny (12/2026, brána GoSMS ověřená zkušební SMS). Domy je platí z kreditu služeb.
        $pdo->exec("DELETE FROM platform_settings WHERE key = 'beta_sms'; INSERT INTO platform_settings (key, value) VALUES ('beta_sms', 'on');
            PRAGMA user_version = 44;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 45) {
        platform_terms_ai_2026_12($pdo);
        $pdo->exec('PRAGMA user_version = 45;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 46) {
        platform_terms_ai_2026_12($pdo);   // znovu: přibylo starší znění odstavce (s vlastní doménou), které je zveřejněné
        $pdo->exec('PRAGMA user_version = 46;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 47) {
        // Převod obsahu ze starého webu je od 12/2026 zdarma pro všechny: z podmínek pryč jako příklad placené jednorázové služby.
        $pdo->exec("UPDATE platform_settings SET value = replace(value, ' a jednorázové služby (například převod obsahu ze staršího webu). Rozsah a cenu každé z nich', ' a jednorázové služby. Rozsah a cenu každé z nich') WHERE key = 'terms';
            PRAGMA user_version = 47;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 48) {
        // 12/2026 (rozhodnutí provozovatele): edice Zdarma už nenabízí hlasování navíc za poplatek. Cena 0 = nenabízet;
        // už koupená a nevyčerpaná hlasování platí dál. Provozovatel může nabídku znovu zapnout v Ceník a edice.
        $pdo->exec("UPDATE platform_settings SET value = '0' WHERE key = 'price_vote';
            PRAGMA user_version = 48;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 49) {
        // 12/2026 (rozhodnutí provozovatele): edice Zdarma už nenabízí ani další online shromáždění za poplatek. Cena 0 = nenabízet:
        // jedno online nebo hybridní shromáždění v roce, další jen ve Standardu a Premium. Už nastavené termíny platí dál.
        $pdo->exec("UPDATE platform_settings SET value = '0' WHERE key = 'price_online_meeting_free';
            PRAGMA user_version = 49;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 50) {
        // 12/2026: odkud přišel ten, kdo web založil (zdroj a první stránka dne z jednodenního návštěvníka, app/ext/navstevnost_lib.php).
        $pdo->exec("ALTER TABLE tenants ADD COLUMN signup_source TEXT NOT NULL DEFAULT '';
            ALTER TABLE tenants ADD COLUMN signup_landing TEXT NOT NULL DEFAULT '';
            PRAGMA user_version = 50;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 51) {
        // 12/2026 (rozhodnutí provozovatele): bohatší edice Zdarma – 2 správci, 100 účtů a 2 hlasování ročně. Mění jen původní
        // hodnoty; limit, který provozovatel nastavil v konzoli jinak, zůstane.
        $pdo->exec("UPDATE platform_settings SET value = '2' WHERE key = 'lim_free_admins' AND value = '1';
            UPDATE platform_settings SET value = '100' WHERE key = 'lim_free_users' AND value = '50';
            UPDATE platform_settings SET value = '2' WHERE key = 'lim_free_polls' AND value = '1';
            PRAGMA user_version = 51;");
        // Úplná záloha je nově v každé edici: věta obchodních podmínek (jen původní znění, úpravu provozovatele nechá).
        $pdo->prepare("UPDATE platform_settings SET value = replace(value, ?, ?) WHERE key = 'terms'")
            ->execute(['Zákazníkovi v placené edici poskytovatel umožňuje stáhnout si vlastní úplnou zálohu dat', 'Zákazníkovi v každé edici poskytovatel umožňuje stáhnout si vlastní úplnou zálohu dat']);
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 52) {
        // 12/2026 (rozhodnutí provozovatele): cílová dostupnost 99,5 % jen pro placené edice; Zdarma bez cíle i záruky.
        // Jen původní znění věty – úpravu provozovatele v konzoli nechá.
        foreach ([['Cílová dostupnost služby je 99,5 % v kalendářním měsíci', 'Cílová dostupnost placených edic (Standard a Premium) je 99,5 % v kalendářním měsíci'], ['Jde o cíl, ne o smluvně zaručenou dostupnost s náhradou.', 'Jde o cíl, ne o smluvně zaručenou dostupnost s náhradou. Edice Zdarma se poskytuje bez cíle i záruky dostupnosti.']] as [$from, $to]) {
            $pdo->prepare("UPDATE platform_settings SET value = replace(value, ?, ?) WHERE key = 'terms' AND instr(value, 'Edice Zdarma se poskytuje bez cíle') = 0")->execute([$from, $to]);
        }
        $pdo->exec('PRAGMA user_version = 52;');
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 53) {
        // 12/2026 (rozhodnutí provozovatele): shromáždění (jakákoli forma) a hlasování mimo zasedání se sčítají – Zdarma 3 za rok,
        // Standard 6 (dřív 5 hlasování a shromáždění bez limitu). Mění jen původní hodnoty; limit nastavený provozovatelem zůstane.
        $pdo->exec("UPDATE platform_settings SET value = '3' WHERE key = 'lim_free_polls' AND value = '2';
            UPDATE platform_settings SET value = '6' WHERE key = 'lim_standard_polls' AND value = '5';
            PRAGMA user_version = 53;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 54) {
        // 12/2026: žádosti správcovských firem o partnerský účet (formulář na stránce Pro správcovské firmy, schvaluje provozovatel).
        $pdo->exec("CREATE TABLE IF NOT EXISTS partner_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, company TEXT NOT NULL, ico TEXT NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '', contact TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '', houses INTEGER NOT NULL DEFAULT 0,
            note TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'new', partner_id INTEGER NOT NULL DEFAULT 0, ip TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL, decided_at TEXT NOT NULL DEFAULT '');
            PRAGMA user_version = 54;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 55) {
        // 24. 12. 2026 (rozhodnutí provozovatele): Standard má 200 účtů obyvatel, víc než Zdarma (100). Mění jen dosavadní hodnoty; jinou, ručně nastavenou, nechá.
        $pdo->exec("UPDATE platform_settings SET value = '200' WHERE key = 'lim_standard_users' AND value IN ('100', '150');
            PRAGMA user_version = 55;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 56) {
        // 12/2026: bezplatné čtení dokumentů jednou na IČO; founder a net jsou jen otisky (app/ext/ai_zdarma_lib.php).
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_free (slug TEXT NOT NULL PRIMARY KEY, ico TEXT NOT NULL UNIQUE, founder TEXT NOT NULL DEFAULT '', net TEXT NOT NULL DEFAULT '',
            pages INTEGER NOT NULL DEFAULT 0, docs INTEGER NOT NULL DEFAULT 0, at TEXT NOT NULL);
            PRAGMA user_version = 56;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 57) {
        // 1/2027: weby i pro jiné než SVJ. Klíč z OBORY (app/ext/obory_lib.php), '' = společenství vlastníků.
        $pdo->exec("ALTER TABLE tenants ADD COLUMN obor TEXT NOT NULL DEFAULT ''; PRAGMA user_version = 57;");
    }
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 58) {
        // 1/2027: úkoly provozovatele přidané nebo upravené přes MCP, bez nasazení (app/ext/zarizeni_lib.php). Prázdný název = text z kódu, jen zařazení.
        $pdo->exec("CREATE TABLE IF NOT EXISTS operator_todos (key TEXT NOT NULL PRIMARY KEY, title TEXT NOT NULL DEFAULT '', why TEXT NOT NULL DEFAULT '',
            steps TEXT NOT NULL DEFAULT '[]', cost TEXT NOT NULL DEFAULT '', urgent INTEGER NOT NULL DEFAULT 0, added TEXT NOT NULL, updated_at TEXT NOT NULL);
            PRAGMA user_version = 58;");
    }
    return $pdo;
}
/**
 * Obchodní podmínky 12/2026: AI není v ceně žádné edice a platí se z kreditu služeb (dřív „nad rámec použití v ceně edice“,
 * což od ceníku 2027 neplatí). Mění jen původní znění věty – text, který provozovatel upravil v konzoli, zůstane.
 */
const PLATFORM_TERMS_AI_OLD = 'AI kredity (1 kredit = 1 Kč bez DPH) se kupují předem a čerpají se za použití AI nad rámec použití v ceně edice podle náročnosti dotazu; nepropadají, nevracejí se a nelze je vyplatit v penězích.';
const PLATFORM_TERMS_AI_NEW = 'Kredit služeb (1 kredit = 1 Kč bez DPH) se kupuje předem. Použití AI není v ceně žádné edice: každé použití se platí z kreditu služeb podle zvoleného modelu a délky textu, nejméně částkou za jedno použití uvedenou v ceníku. Z kreditu služeb se platí i další služby podle spotřeby, které uvádí ceník. Kredit nepropadá, nevrací se a nelze jej vyplatit v penězích.';
const PLATFORM_TERMS_AI_OLDER = 'K edici lze objednat doplňky na rok (například vlastní doménu, úložiště navíc nebo AI kredity) a jednorázové služby (například převod obsahu ze staršího webu). Rozsah a cenu každé z nich uvádí ceník a objednávka.';
const PLATFORM_TERMS_AI_OLDER_NEW = 'K edici lze objednat doplňky na rok (například vlastní doménu nebo úložiště navíc) a jednorázové služby (například převod obsahu ze staršího webu). Rozsah a cenu každé z nich uvádí ceník a objednávka.';
function platform_terms_ai_2026_12(PDO $pdo): void
{
    $st = $pdo->prepare("UPDATE platform_settings SET value = replace(value, ?, ?) WHERE key = 'terms'");
    $st->execute([PLATFORM_TERMS_AI_OLD, PLATFORM_TERMS_AI_NEW]);
    // Starší znění odstavce (AI kredity jako doplněk na rok, bez věty o čerpání) – jen když věta o kreditu služeb ještě chybí.
    $pdo->prepare("UPDATE platform_settings SET value = replace(value, ?, ?) WHERE key = 'terms' AND instr(value, 'Použití AI není v ceně žádné edice') = 0")
        ->execute([PLATFORM_TERMS_AI_OLDER, PLATFORM_TERMS_AI_OLDER_NEW . ' ' . PLATFORM_TERMS_AI_NEW]);
}
/**
 * Obchodní podmínky 11/2026: věta o dostupnosti → cílová dostupnost 99,5 %, servisní okno, Novinky. Mění jen původní znění
 * věty (když ji provozovatel v konzoli upravil po svém, zůstane jeho text).
 */
function platform_terms_2026_11(PDO $pdo): void
{
    $pdo->exec("UPDATE platform_settings SET value = replace(value, 'Poskytovatel zajišťuje provoz služby, její zabezpečení a pravidelné zálohování. Usiluje o nepřetržitou dostupnost, konkrétní míru dostupnosti však nezaručuje. Plánovanou údržbu provádí pokud možno v noci a delší odstávku oznamuje předem.', 'Poskytovatel zajišťuje provoz služby, její zabezpečení a pravidelné zálohování. Cílová dostupnost služby je 99,5 % v kalendářním měsíci (nejvýše asi 3,6 hodiny výpadku); nezapočítávají se ohlášená servisní okna a výpadky mimo vliv poskytovatele (připojení k internetu, doručování e-mailů, služby třetích stran, vyšší moc). Jde o cíl, ne o smluvně zaručenou dostupnost s náhradou. Běžné úpravy se nasazují bez výpadku; větší změny se provádějí v servisním okně (úterý nebo čtvrtek 21–23 h), které poskytovatel oznámí v administraci nejméně 24 hodin předem. Přehled změn služby je na stránce Novinky.') WHERE key = 'terms';");
}
/** Obchodní podmínky 11/2026: doba odpovědi na hlášení (Premium 4 hodiny). Jen tam, kde věta o reklamaci zůstala v původním znění. */
function platform_terms_support_2026_11(PDO $pdo): void
{
    $old = 'Poskytovatel se k reklamaci vyjádří do 10 pracovních dnů.';
    $st = $pdo->prepare("UPDATE platform_settings SET value = replace(value, ?, ?) WHERE key = 'terms' AND instr(value, ?) > 0 AND instr(value, 'cílová doba první odpovědi') = 0");
    $st->execute([$old, $old . ' Na hlášení z formuláře „Podpora webu“ poskytovatel odpovídá zpravidla do 24 hodin; v edici Premium (přednostní podpora) je cílová doba první odpovědi 4 hodiny u hlášení podaných denně mezi 8. a 20. hodinou, u později podaných do 9 hodin následujícího dne. Jde o cíl, ne o smluvně zaručenou lhůtu s náhradou.', $old]);
}
/** Vypnuté funkce beta programu (i nikdy nenastavené) přepne do bety; spuštěné ('on') a starší zapnuté hlídání insolvencí nechá. */
function platform_beta_2026_11(PDO $pdo): void
{
    $get = $pdo->prepare('SELECT value FROM platform_settings WHERE key = ?');
    $set = $pdo->prepare('INSERT INTO platform_settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    foreach (['insolvence', 'sms', 'bank-psd2', 'shromazdeni-online', 'katastr', 'exekuce', 'sso', 'bankid'] as $key) {
        $get->execute(['beta_' . $key]);
        $cur = $get->fetchColumn();
        if ($cur === false && $key === 'insolvence') {
            $get->execute(['isir_enabled']);
            if ($get->fetchColumn() === '1') {
                continue;   // dřívější přepínač: insolvence už běží naostro
            }
        }
        if ($cur === false || $cur === '' || $cur === 'off') {
            $set->execute(['beta_' . $key, 'beta']);
        }
    }
}
function pq(string $sql, array $params = []): PDOStatement
{
    $st = platform_db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function tenant_row(string $slug): ?array
{
    if (!platform_enabled()) {
        return null;
    }
    return db_once('tenant:' . $slug, fn() => pq('SELECT * FROM tenants WHERE slug = ?', [$slug])->fetch() ?: null);
}
/** Najde společenství podle adresy v prohlížeči: adresa.domena-platformy, nebo vlastní doména společenství. */
function tenant_by_host(string $host): ?array
{
    $domain = platform_domain();
    if (str_ends_with($host, '.' . $domain)) {
        $slug = substr($host, 0, -strlen($domain) - 1);
        return preg_match('/^[a-z0-9][a-z0-9-]{1,38}$/', $slug) ? tenant_row($slug) : null;
    }
    $r = pq("SELECT * FROM tenants WHERE custom_domain <> '' AND (custom_domain = ? OR 'www.' || custom_domain = ?)", [$host, $host])->fetch();
    return $r ?: null;
}
function tenant_url(array $t, string $path = '/'): string
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $port = preg_match('/:(\d+)$/', (string) ($_SERVER['HTTP_HOST'] ?? ''), $m) ? ':' . $m[1] : '';
    if ($t['custom_domain'] === '' && platform_paths()) {
        return ($https ? 'https' : 'http') . '://' . platform_domain() . $port . '/' . $t['slug'] . $path;
    }
    return ($https ? 'https' : 'http') . '://' . ($t['custom_domain'] !== '' ? $t['custom_domain'] : $t['slug'] . '.' . platform_domain()) . $port . $path;
}
function tenant_storage(string $slug): string
{
    return ROOT_STORAGE . '/tenants/' . $slug;
}
/** Kolik databází domů drží jeden požadavek otevřených. Hosting dovolí 40 spojení a server běžně 1 024 souborů na proces. */
const TENANT_PDO_KEEP = 20;
/**
 * Otevře databázi společenství z konzole platformy (založí ji, pokud ještě neexistuje). Procházení všech domů (přihlášení na webu
 * služby, konzole, plánovač) nejstarší spojení zavírá – jinak by od určitého počtu domů další nešly otevřít.
 */
function tenant_pdo(string $slug): SvjPdo
{
    static $open = [];
    if (!isset($open[$slug])) {
        $pdo = open_database(tenant_storage($slug), $slug);
        if (count($open) >= TENANT_PDO_KEEP) {
            unset($open[array_key_first($open)]);
        }
        $open[$slug] = $pdo;
    }
    return $open[$slug];
}
/** Které funkce společenství používá (pro přehled Využití v konzoli): klíč => [název, SQL vracející > 0, když se používá]. */
const USAGE_FEATURES = [
    'jednotky' => ['Jednotky s podíly', "SELECT COUNT(*) FROM units WHERE share <> ''"],
    'obyvatele' => ['Obyvatelé (5+ účtů)', 'SELECT COUNT(*) >= 5 FROM users WHERE active = 1'],
    'aktuality' => ['Aktualita za 90 dní', "SELECT COUNT(*) FROM posts WHERE created_at >= date('now','-90 days')"],
    'dokumenty' => ['Dokumenty', 'SELECT COUNT(*) FROM documents'],
    'emaily' => ['Hromadné e-maily', 'SELECT COUNT(*) FROM mailings'],
    'zavady' => ['Závady', 'SELECT COUNT(*) FROM tickets'],
    'hlasovani' => ['Hlasování', 'SELECT COUNT(*) FROM polls'],
    'shromazdeni' => ['Prezence na shromáždění', 'SELECT COUNT(*) FROM event_presence'],
    'ankety' => ['Ankety', 'SELECT COUNT(*) FROM surveys'],
    'platby' => ['Platby na jednotku', 'SELECT COUNT(*) FROM unit_accounts'],
    'banka' => ['Párování s bankou', 'SELECT COUNT(*) FROM bank_tx'],
    'push' => ['Upozornění do telefonu', 'SELECT COUNT(*) FROM push_subs'],
    'revize' => ['Revize', 'SELECT COUNT(*) FROM maintenance'],
    'odecty' => ['Odečty', 'SELECT COUNT(*) FROM readings'],
    'ai' => ['AI pomocník (měsíc)', "SELECT COUNT(*) FROM settings WHERE `key` LIKE 'ai_used_%' AND value <> '0' AND `key` >= 'ai_used_' || strftime('%Y-%m', 'now', '-1 month')"],
];
/** Využití funkcí jednoho společenství: [klíč => bool] (chybějící tabulka = nepoužívá). */
function tenant_usage(string $slug): array
{
    $pdo = tenant_pdo($slug);
    $out = [];
    foreach (USAGE_FEATURES as $key => [, $sql]) {
        try {
            $out[$key] = (int) $pdo->query(sql($sql))->fetchColumn() > 0;   // sql(): zápisy SQLite i pro MySQL
        } catch (Throwable $e) {
            $out[$key] = false;
        }
    }
    return $out;
}
/** Ceny edic od 11/2026 (Standard 1 990 Kč, Premium 4 490 Kč) – přepíše jen dosavadní výchozí ceny, vlastní ceny provozovatele nechá. */
function platform_prices_2026_11(PDO $pdo): void
{
    $pdo->exec("UPDATE platform_settings SET value = '1990' WHERE key = 'price_standard' AND value = '2990'");
    $pdo->exec("UPDATE platform_settings SET value = '4490' WHERE key = 'price_premium' AND value = '5990'");
}

// ---------- Vyhledávače (SEO) hlavního webu služby ----------

/** Veřejné stránky služby pro vyhledávače: cesta => [priorita, popis stránky do výsledků hledání]. */
const PLATFORM_SEO_PAGES = [
    '/' => ['1.0', 'Web pro výbor SVJ zdarma a bez časového omezení. Pohlídá shromáždění, vyúčtování i revize. AI přečte smlouvy, faktury a dopisy z úřadu, výbor jen potvrdí.'],
    '/video' => ['0.7', 'Krátké video: jak Společný WEB zvládne shromáždění vlastníků – prezence podle podílů, hlasování mobilem i kartami a výsledky rovnou v zápisu.'],
    '/funkce' => ['0.8', 'Co umí web pro společenství vlastníků jednotek: shromáždění a hlasování podle podílů, dokumenty, hlášení závad, odečty, platby, upozornění do telefonu a AI pomocník.'],
    '/cenik' => ['0.8', 'Ceník webu pro SVJ: {ceny}. Placené edice 60 dní na zkoušku zdarma, AI pomocník ve všech edicích.'],
    '/pro-spravce' => ['0.7', 'Pro správcovské firmy a bytová družstva: všechny spravované domy na jednom místě. Partnerský portál zdarma, SVJ platí Vám.'],
    '/pro-spravce/program' => ['0.6', 'Partnerský program pro správcovské firmy: portál zdarma, množstevní sleva, Vaše marže a fakturace SVJ.'],
    '/pristupnost' => ['0.2', 'Prohlášení o přístupnosti webu služby a webů domů: jak testujeme podle WCAG 2.1 AA a jak nahlásit problém.'],
    '/stav' => ['0.3', 'Stav služby: ohlášená servisní okna, cílová dostupnost 99,5 %, verze a poslední změny.'],
    '/umela-inteligence' => ['0.7', 'Umělá inteligence pro SVJ: AI napíše oznámení, pozvánku i zápis ze schůze, přečte dokumenty, hlídá termíny a odpovídá obyvatelům podle stanov. Výbor schvaluje, ve všech edicích.'],
    '/cena-servisu-vytahu' => ['0.7', 'Kolik stojí servis výtahu v domě? Zadejte svou cenu a porovnejte ji s 30 cenami z veřejných smluv. Bez registrace, se zdroji.'],
    '/mesicni-informace-o-spotrebe' => ['0.7', 'Měsíční informace o spotřebě tepla a teplé vody: co musí SVJ splnit a jak to zařídí web domu s dálkovými odečty.'],
    '/funkce/komunikace' => ['0.7', 'Komunikace výboru SVJ se sousedy: aktuality, hromadné e-maily s přehledem čtení, dokumenty, upozornění do telefonu, vývěska a plakát do vchodu.'],
    '/funkce/rozhodovani' => ['0.7', 'Shromáždění vlastníků a hlasování v SVJ: prezence podle podílů, hlasování kartami i mobilem, online a hybridní shromáždění, per rollam, zápis a usnesení.'],
    '/funkce/finance' => ['0.7', 'Finance SVJ na webu: platby na jednotku, párování plateb z banky, faktury a schvalování výdajů, fond oprav, odečty měřidel a měsíční informace o spotřebě, vyúčtování služeb a zpráva o hospodaření za rok.'],
    '/funkce/technicka-sprava' => ['0.7', 'Technická správa bytového domu: hlášení závad a žádosti obyvatel, revize a jejich lhůty, opravy a pojistné události, dodavatelé, smlouvy, prostory a klíče.'],
    '/funkce/lide-a-jednotky' => ['0.7', 'Evidence SVJ: jednotky a spoluvlastnické podíly z katastru nemovitostí, vlastníci a nájemníci, pozvánky na web, žádosti obyvatel, hlídání insolvencí a změn v katastru.'],
    '/funkce/ai-a-napojeni' => ['0.7', 'Umělá inteligence, API a bezpečnost webu SVJ: AI pomocník výboru, napojení na účetnictví a vlastního AI asistenta, převod ze starého webu, zálohy a záznamy.'],
    '/o-nas' => ['0.4', 'Kdo stojí za službou Společný WEB, proč vznikla a kdo ji provozuje.'],
    '/povinnosti-vyboru' => ['0.6', 'Povinnosti a lhůty výboru SVJ: vyúčtování služeb, měsíční informace o spotřebě, shromáždění, revize a další. U každé lhůty předpis a to, co za výbor udělá web domu.'],
    '/honebni-spolecenstva' => ['0.6', 'Web pro honební společenstvo: seznam členů s hlasy podle výměry, valná hromada, hlasování mimo ni a zápisy podle zákona o myslivosti. Založení zdarma, ukázka bez registrace.'],
    '/zahradkarske-osady' => ['0.6', 'Web pro zahrádkářskou osadu: parcely, odečty vody a elektřiny, pachtovné, platby členů a členská schůze. Založení zdarma, ukázka bez registrace.'],
    '/spolky' => ['0.6', 'Web pro spolek: seznam členů, členské příspěvky s QR platbou, členská schůze, hlasování, akce a dokumenty. Založení zdarma, ukázka bez registrace.'],
    '/registrace' => ['0.7', 'Založení webu pro výbor SVJ zdarma: najdete dům podle IČO nebo adresy, údaje se načtou z rejstříku a web je hotový za pár minut. Bez platební karty a bez časového omezení.'],
    '/novinky' => ['0.4', 'Novinky webu pro SVJ: co nového web umí a co jsme opravili, s datem a verzí každé změny.'],
    '/aplikace' => ['0.4', 'Aplikace do telefonu pro obyvatele a výbory: výběr domu adresou nebo QR kódem, upozornění na displej a celý web domu na jednom místě.'],
    '/doporuceni' => ['0.4', 'Doporučte web pro SVJ jinému výboru: odkaz k přeposlání a co za doporučení získáte. Web pro výbory je zdarma a bez časového omezení.'],
    '/proc-my' => ['0.5', 'Proč web SVJ právě u nás: základ zdarma bez časového omezení, ceny předem a bez poplatků z plateb, data domu kdykoli ke stažení, web připravíme za Vás. Každý důvod si ověříte sami.'],
    '/bezpecnost' => ['0.5', 'Bezpečnost a ochrana dat webů SVJ: kde jsou data uložena, zálohy, oddělení domů, přihlášení, záznamy o práci správců a export dat.'],
    '/bezpecnost/protokol' => ['0.3', 'Protokol o omezené zkoušce zabezpečení ukázkového webu z 31. 12. 2026: co se zkoušelo, jak to dopadlo, co zkouška nepokryla a co jsme po ní udělali.'],
    '/vzory' => ['0.8', 'Vzory pro SVJ ke stažení ve Wordu: pozvánka na shromáždění, plná moc, zápis, prezenční listina, per rollam, upomínka a předávací protokol. Bez registrace.'],
    '/vzory/pozvanka-na-shromazdeni' => ['0.7', 'Vzor pozvánky na shromáždění SVJ ke stažení ve Wordu, zdarma a bez registrace. S programem, podklady a tím, kdy ji musíte rozeslat.'],
    '/vzory/plna-moc-na-shromazdeni' => ['0.7', 'Vzor plné moci k zastoupení na shromáždění SVJ ke stažení ve Wordu, zdarma a bez registrace. Kdy stačí podpis a co mají udělat spoluvlastníci.'],
    '/vzory/prezencni-listina' => ['0.7', 'Vzor prezenční listiny na shromáždění SVJ ke stažení ve Wordu, zdarma a bez registrace. S podíly, zastoupením a výpočtem, zda se můžete usnášet.'],
    '/vzory/zapis-ze-shromazdeni' => ['0.7', 'Vzor zápisu ze shromáždění SVJ ke stažení ve Wordu, zdarma a bez registrace. Obsahuje všechno, co musí být ze zápisu patrné podle zákona.'],
    '/vzory/hlasovaci-listek-per-rollam' => ['0.7', 'Vzor hlasovacího lístku per rollam pro SVJ ke stažení ve Wordu, zdarma a bez registrace. S návrhem rozhodnutí a oznámením výsledku.'],
    '/vzory/upominka-dluznikovi' => ['0.7', 'Vzor upomínky a předžalobní výzvy pro vlastníka, který dluží SVJ na příspěvcích nebo zálohách. Ke stažení ve Wordu, zdarma a bez registrace.'],
    '/vzory/predavaci-protokol-vyboru' => ['0.7', 'Vzor protokolu o předání agendy novému výboru SVJ ke stažení ve Wordu, zdarma a bez registrace. Seznam dokladů, přístupů, klíčů a rozdělané práce.'],
    '/pruvodce' => ['0.7', 'Průvodce pro výbory SVJ: shromáždění, usnášeníschopnost, hlasování per rollam a další povinnosti výboru srozumitelně a s odkazy na zákon.'],
    '/pruvodce/zmena-webu-svj' => ['0.7', 'Jak změnit web SVJ: co zjistit o doméně a přístupech, které dokumenty převést, jak převod zvládnout zdarma s AI a kdy starý web vypnout.'],
    '/pruvodce/vyber-dodavatele-na-opravu' => ['0.6', 'Výběr dodavatele na opravu bytového domu: limit 1 000 Kč na jednotku pro výbor, srovnatelné nabídky, záznam o výběru, smlouva a převzetí.'],
    '/pruvodce/plan-oprav-a-fond-oprav' => ['0.6', 'Plán oprav a fond oprav SVJ: kolik šetřit na střechu nebo fasádu, výpočet příspěvku na jednotku i s růstem cen a jak ho vysvětlit vlastníkům.'],
    '/pruvodce/havarie-v-dome' => ['0.6', 'Havárie v bytovém domě: co dělat při prasklé stoupačce nebo úniku plynu, co jsou společné části a kdo platí opravu a škodu u sousedů.'],
    '/pruvodce/zmena-spravcovske-firmy' => ['0.6', 'Změna správce SVJ: rozhodnutí shromáždění, výpověď smlouvy, správné načasování, seznam podkladů k převzetí, banka a osobní údaje.'],
    '/pruvodce/rekonstrukce-bytu' => ['0.6', 'Rekonstrukce bytu v SVJ: co vlastník předem oznamuje, bourání příček a zásahy do stoupaček, stavební povolení a práva výboru.'],
    '/pruvodce/nikdo-nechce-do-vyboru' => ['0.6', 'Nikdo nechce do výboru SVJ: jak najít kandidáty, jaká je odpovědnost, předseda místo výboru, profesionální předseda a kdy výbor jmenuje soud.'],
    '/pruvodce/usnasenischopnost-a-nahradni-shromazdeni' => ['0.6', 'Usnášeníschopnost shromáždění SVJ: většina všech hlasů podle podílů, náhradní shromáždění se 40 % hlasů a rozhodnutí per rollam, když se vlastníci nesejdou.'],
    '/pruvodce/hlasovani-per-rollam' => ['0.6', 'Hlasování per rollam v SVJ krok za krokem: obsah návrhu, lhůta 15 dnů, platnost hlasu, výpočet většiny a oznámení výsledku podle § 1211–1214 občanského zákoníku.'],
    '/pruvodce/svolani-shromazdeni' => ['0.6', 'Schůze SVJ, tedy shromáždění vlastníků jednotek: kdo ji svolává, kdy ji mohou vynutit vlastníci se čtvrtinou hlasů, program, podklady a lhůta podle stanov.'],
    '/pruvodce/online-a-hybridni-shromazdeni' => ['0.6', 'Online a hybridní shromáždění SVJ: zákon účast na dálku výslovně neupravuje, rozhodují stanovy. Rozdíl proti hlasování per rollam a co ve stanovách hledat.'],
    '/pruvodce/informace-o-spotrebe-tepla-a-vody' => ['0.6', 'Měsíční informace o spotřebě tepla a teplé vody v SVJ: povinnost podle § 8a zákona č. 67/2013 Sb., dálkově odečitatelná měřidla do 1. 1. 2027, lhůty a způsob doručení.'],
    '/pruvodce/odectova-firma-neposila-data' => ['0.6', 'Odečtová firma neposílá data o spotřebě tepla a teplé vody: za měsíční informaci podle § 8a zákona č. 67/2013 Sb. odpovídá SVJ. Co si od firmy vyžádat, do kdy a jak postupovat.'],
    '/pruvodce/vzor-oznameni-o-informaci-o-spotrebe' => ['0.6', 'Vzor oznámení vlastníkům o měsíční informaci o spotřebě tepla a teplé vody ke zkopírování: kde ji najdou, prokazatelné vyrozumění, souhlas s e-mailem a žádost o listinnou podobu.'],
    '/pruvodce/dalkove-odecty-kontrola-a-pokuty' => ['0.6', 'Dálkové odečty od 1. 1. 2027: měřidla kontroluje Státní energetická inspekce, pokuta SVJ až 200 000 Kč. Za nedoručenou měsíční informaci pokuta vlastníkovi až 50 Kč za každý započatý den (§ 13 zákona o službách).'],
    '/pruvodce/vyuctovani-sluzeb' => ['0.6', 'Vyúčtování služeb v SVJ i po skončení nájmu: doručení do 4 měsíců od konce zúčtovacího období, 30 dnů na námitky, vypořádání přeplatků a pokuta za prodlení.'],
    '/pruvodce/prispevky-na-spravu-domu' => ['0.6', 'Příspěvky na správu domu a pozemku v SVJ: výpočet podle podílu, náklady rozvržené na každou jednotku stejně a rozhodování shromáždění podle § 1180 a 1208 občanského zákoníku.'],
    '/pruvodce/evidence-trzeb-eet-svj' => ['0.7', 'EET 2.0 a SVJ od 1. 1. 2027: příspěvky a zálohy vlastníků se neevidují ani v hotovosti. Kdy zpozornět u nájmu společných částí.'],
    '/pruvodce/rok-vyboru' => ['0.7', 'Rok výboru SVJ měsíc po měsíci: vyúčtování do 30. dubna, shromáždění, závěrka, revize, pojištění a rozpočet. Co je termín ze zákona a co doporučení.'],
    '/pruvodce/vlastnik-neplati-prispevky' => ['0.6', 'Vlastník neplatí příspěvky do SVJ: upomínka, výzva 7 dnů před žalobou, platební rozkaz, soudní poplatky, úroky z prodlení a tříleté promlčení.'],
    '/pruvodce/reklamace-vyuctovani-sluzeb' => ['0.6', 'Reklamace vyúčtování služeb v SVJ: námitky do 30 dnů, odpověď výboru do 30 dnů, splatnost nedoplatku a pokuta za prodlení podle zákona č. 67/2013 Sb.'],
    '/pruvodce/kratkodobe-pronajmy-v-dome' => ['0.6', 'Airbnb v bytovém domě: proč SVJ nemůže krátkodobé pronájmy zakázat stanovami, co požadovat může a jak postupovat při rušení klidu.'],
    '/pruvodce/dluhy-pri-prodeji-bytu' => ['0.6', 'Dluhy vůči SVJ při prodeji bytu: které přecházejí na kupujícího, ručení prodávajícího a potvrzení o dluzích podle § 1186 občanského zákoníku.'],
    '/pruvodce/odmeny-vyboru-a-jmhz' => ['0.6', 'Odměny členů výboru SVJ a jednotné měsíční hlášení zaměstnavatele (JMHZ): kdo hlášení podává, lhůta do 20. dne následujícího měsíce a evidence u ČSSZ.'],
    '/pruvodce/predani-agendy-novemu-vyboru' => ['0.6', 'Předání agendy novému výboru SVJ: konec funkce člena výboru, odstoupení a dvouměsíční lhůta, zápis změny do rejstříku a doporučený seznam podkladů.'],
    '/pruvodce/zapis-zmen-do-rejstriku' => ['0.6', 'Zápis změn do rejstříku společenství vlastníků: změna členů výboru bez zbytečného odkladu, formulář, souhlas zapisovaných osob, sbírka listin a změna stanov.'],
    '/pruvodce/namitky-ve-stavebnim-rizeni' => ['0.6', 'Námitky ve stavebním řízení pro SVJ: společenství zastupuje vlastníky jednotek (§ 183 stavebního zákona), lhůta 10 dnů od doručení výzvy, námitky s důvody nejpozději při ústním jednání.'],
    '/pruvodce/zmena-stanov-svj' => ['0.6', 'Změna stanov SVJ: rozhoduje shromáždění (§ 1208), notářský zápis není povinný (§ 1200 odst. 5), úplné znění stanov do sbírky listin. Většiny, per rollam a kdy podat návrh na zápis do rejstříku.'],
    '/pruvodce/oznamovaci-povinnosti-vlastnika' => ['0.6', 'Co musí vlastník bytu oznámit SVJ (§ 1177 občanského zákoníku): jméno, bydliště, nájemce a počet osob v bytě. Proč na počtu osob záleží ve vyúčtování služeb a jak vést seznam vlastníků.'],
    '/pruvodce/vybor-a-kontrolni-komise' => ['0.6', 'Výbor a kontrolní komise SVJ: kdo je volí, funkční období podle stanov, péče řádného hospodáře (§ 159), kdy je kontrolní komise povinná a co zapsat do rejstříku.'],
    '/pruvodce/svolani-valne-hromady' => ['0.6', 'Valná hromada honebního společenstva: kdo ji svolává, náležitosti pozvánky, návrhy k nahlédnutí 15 dní předem, usnášení po hodině a zápis podle § 22 zákona o myslivosti.'],
    '/pruvodce/hlasy-podle-hektaru' => ['0.6', 'Hlasy v honebním společenstvu: jeden za každý i započatý hektar, kdy stačí většina přítomných hlasů a kdy tři čtvrtiny (§ 21 a 22 zákona o myslivosti).'],
    '/pruvodce/rozhodnuti-mimo-valnou-hromadu' => ['0.6', 'Rozhodnutí honebního společenstva mimo valnou hromadu: návrh, lhůta, mlčení jako souhlas, počítání hlasů a oznámení výsledku podle § 22 odst. 7.'],
    '/pruvodce/voda-a-elektrina-v-osade' => ['0.6', 'Rozúčtování vody a elektřiny v zahrádkářské osadě: podružné vodoměry, ztráta proti hlavnímu vodoměru, stočné za zalévání nad 30 m³ a elektřina bez zisku.'],
    '/pruvodce/pacht-pozemku-od-obce' => ['0.6', 'Pacht obecního pozemku pro zahrádkáře podle zákona č. 221/2021 Sb.: písemná smlouva, nejméně 10 let, záměr obce 15 dnů na úřední desce, prodloužení a výpověď.'],
    '/pruvodce/schuze-zahradkaru' => ['0.6', 'Členská schůze zahrádkářů: jeden člen má jeden hlas bez ohledu na počet parcel, pozvánka 30 dnů předem, většina nebo třetina členů podle stanov a náhradní schůze.'],
    '/pruvodce/svolani-clenske-schuze' => ['0.6', 'Svolání členské schůze spolku podle § 248 až 257 občanského zákoníku: pozvánka 30 dnů předem, usnášeníschopnost, náhradní schůze do 6 týdnů.'],
    '/pruvodce/zapis-z-clenske-schuze' => ['0.6', 'Zápis z členské schůze spolku: povinné náležitosti podle § 254 občanského zákoníku, lhůta 30 dnů, vzor zápisu, uchování a rejstřík.'],
    '/pruvodce/seznam-clenu-spolku' => ['0.6', 'Seznam členů spolku podle § 236 občanského zákoníku a GDPR: které údaje vést, kdy není potřeba souhlas, kdo ho smí vidět a uveřejnění.'],
    '/pruvodce/kontrola-systemu-vytapeni' => ['0.6', 'Kontrola systému vytápění nad 70 kW v bytovém domě: povinnost SVJ podle § 6a zákona č. 406/2000 Sb., nejméně jednou za 5 let, energetický specialista a výjimky.'],
    '/pruvodce/povinne-revize-a-kontroly' => ['0.6', 'Povinné revize a kontroly v bytovém domě: výtah, plyn, elektroinstalace a hromosvod, komíny, hasicí přístroje a vytápění – lhůty z předpisů a kdo je smí provést.'],
    '/pruvodce/pojisteni-bytoveho-domu' => ['0.6', 'Co kryje pojištění bytového domu a co si pojišťuje vlastník bytu v osobním vlastnictví sám. Kdo o smlouvě rozhoduje, podpojištění, výpověď a postup při škodě.'],
    '/pruvodce/ucetni-zaverka-a-sbirka-listin' => ['0.6', 'Účetní závěrka SVJ: schvaluje ji shromáždění, do sbírky listin se ukládá nejpozději do 12 měsíců od rozvahového dne, elektronicky ve formátu PDF.'],
    '/pruvodce/osobni-udaje-v-svj' => ['0.6', 'Osobní údaje v SVJ: seznam vlastníků podle § 1177 a 1178 občanského zákoníku, co lze sdělit ostatním vlastníkům, co nepatří na nástěnku, GDPR a kamery.'],
    '/pruvodce/zapis-ze-shromazdeni' => ['0.6', 'Zápis ze shromáždění SVJ: vzor, povinný obsah podle § 254 občanského zákoníku, lhůta 30 dnů, kdo ho píše a kde ho vlastníci najdou.'],
    '/pruvodce/plna-moc-na-shromazdeni' => ['0.6', 'Plná moc na shromáždění SVJ: vzor, kdo může vlastníka zastoupit, zda je potřeba ověřený podpis a jak je to u manželů a spoluvlastníků.'],
    '/pruvodce/domovni-rad-a-hluk' => ['0.6', 'Domovní řád v SVJ: co do něj patří a koho zavazuje. Noční klid od 22 do 6 hodin, hluk přes den a postup výboru, když domluva nepomáhá.'],
    '/pruvodce/kamery-v-bytovem-dome' => ['0.6', 'Kamery v bytovém domě a GDPR: je potřeba souhlas všech, kdo rozhoduje, kam smí kamera mířit, jak dlouho nechat záznam a co patří na cedulku.'],
    '/pruvodce/vodomery-na-dalkovy-odecet' => ['0.7', 'Musí SVJ do 1. 1. 2027 vyměnit vodoměry za dálkově odečitatelné? Teplá voda ano, studená ne. Platnost ověření, kdo výměnu schvaluje a platí a jaké hrozí pokuty.'],
    '/pruvodce/zprava-v-datove-schrance' => ['0.7', 'Datová schránka SVJ: zpráva je doručená i bez přihlášení, desátý den po dodání. Příklad výpočtu lhůty, odvolání, platební rozkaz a kdo z výboru má přístup.'],
    '/pruvodce/dodavatel-zdrazil' => ['0.6', 'Dodavatel zdražil nebo fakturuje víc, než je ve smlouvě: kdy cenu zvýšit smí, jak chtít přeplatek zpět, kolik stojí servis výtahu jinde a vzor dopisu.'],
    '/pruvodce/papiry-po-minulem-vyboru' => ['0.6', 'Jak dlouho má SVJ uchovávat zápisy, faktury, smlouvy, projekt domu a mzdové listy. Přehled lhůt podle zákona a postup, jak roztřídit papíry po minulém výboru.'],
    '/pruvodce/ucetnictvi-svj' => ['0.6', 'SVJ musí vést podvojné účetnictví, může ale zvolit zjednodušený rozsah. Podmínky, kdo za účetnictví odpovídá a co účetní potřebuje od výboru každý měsíc.'],
    '/pruvodce/uver-na-opravu-domu' => ['0.6', 'Úvěr pro SVJ na opravu domu: co schvaluje shromáždění, kolik vychází splátka na byt, za co vlastníci ručí a bezúročný úvěr na úspory energie.'],
    '/podminky' => ['0.2', 'Obchodní podmínky služby.'],
    '/ochrana-udaju' => ['0.2', 'Zásady ochrany osobních údajů.'],
    '/zpracovani-udaju' => ['0.2', 'Smlouva o zpracování osobních údajů pro weby společenství.'],
    '/smazani-udaju' => ['0.2', 'Jak smazat účet a údaje na webu domu i v aplikaci Společný WEB: postup, co se smaže a co zůstane.'],
];
/**
 * Hodnoty z formuláře Nastavení služby. Nastavení, které formulář neobsahuje (např. dřívější limity AI lim_*_ai –
 * AI se od 11/2026 platí z kreditu), si nechává uloženou hodnotu; dřív se bralo jako prázdné, kontrola „zadejte celé
 * číslo“ selhala a nastavení nešlo uložit vůbec.
 */
function platform_settings_input(array $post): array
{
    $in = [];
    foreach (array_keys(PLATFORM_DEFAULTS) as $k) {
        $in[$k] = array_key_exists($k, $post) && is_string($post[$k]) ? trim($post[$k]) : pset($k);
    }
    return $in;
}
/** security.txt (RFC 9116) pro hlášení bezpečnostních problémů; platnost rok dopředu. */
function security_txt(): string
{
    $mail = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : '';
    return ($mail !== '' ? "Contact: mailto:$mail\n" : '') . 'Contact: ' . platform_url('/hlaseni') . "\n"
        . 'Expires: ' . gmdate('Y-m-d\TH:i:s\Z', strtotime('+1 year')) . "\nPreferred-Languages: cs, en\n"
        . 'Canonical: ' . platform_url('/.well-known/security.txt') . "\nPolicy: " . platform_url('/bezpecnost') . "\n";
}
/** robots.txt hlavní domény: soukromé části mimo vyhledávače; zkušební web celý mimo. */
function platform_robots_txt(): string
{
    if (is_staging()) {
        return "User-agent: *\nDisallow: /\n";
    }
    return "User-agent: *\nDisallow: /sprava\nDisallow: /partner\nDisallow: /registrace/\nDisallow: /hlaseni\nDisallow: /vzhled/\nDisallow: /zajem\n\nSitemap: " . platform_url('/sitemap.xml') . "\n";
}
/** Klíč IndexNow (hlášení změněných stránek Seznamu, Bingu a dalším vyhledávačům). Není tajný – vyhledávač si ho ověří na /<klíč>.txt. */
function indexnow_key(): string
{
    return substr(hash('sha256', 'indexnow|' . platform_main_domain()), 0, 32);
}
/**
 * llms.txt: stručný popis služby pro AI asistenty a vyhledávače s AI (co to je, ceny, hlavní stránky). Ceny z aktuálního ceníku.
 */
function platform_llms_txt(): string
{
    $name = pset('service_name');
    $out = "# $name\n\n> Web pro výbor SVJ zdarma a bez časového omezení. Pohlídá zákonné povinnosti výboru (vyúčtování služeb, měsíční informace o spotřebě, shromáždění, JMHZ, změny v rejstříku). Založení zabere pár minut, česky, data v EU. Placené edice Standard a Premium přidávají pohodlí a napojení na banku a účetnictví.\n\n"
        . "## Ceny a limity edic (ceny za rok, " . (bez_dph('bez DPH') ?: 'konečné, nejsme plátci DPH') . "; platné k " . date('j. n. Y') . ")\n\n";
    foreach (EDITIONS as $k => $ed) {
        $price = edition_price($k);
        // Přímo z nastavení ceníku: plan_limit_of() mimo web domu (web služby) vrací „bez omezení“.
        $limits = array_map(fn($lk) => mb_strtolower(PLAN_LIMITS[$lk][0]) . ' ' . (($v = pset_int('lim_' . $k . '_' . $lk, 0, 10000000)) > 0 ? rtrim($v . ' ' . PLAN_LIMITS[$lk][1]) : 'bez omezení'), array_keys(PLAN_LIMITS));
        $out .= '- ' . $ed . ': ' . ($price > 0 ? number_format($price, 0, ',', ' ') . ' Kč za rok' : 'zdarma, bez časového omezení') . ' (' . implode(', ', $limits) . ")\n";
    }
    $out .= '- Placené edice ' . PLAN_TRIAL_DAYS . " dní na zkoušku zdarma. Pomocník s umělou inteligencí je ve všech edicích.\n\n"
        // Stejná tvrzení jako stránka /umela-inteligence; při změně funkcí upravit obojí.
        . "## S čím výboru pomůže umělá inteligence (AI)\n\nAI připraví návrh, zveřejní nebo odešle ho vždy člověk. Platí se podle spotřeby z předplaceného kreditu (1 kredit = 1 Kč" . bez_dph() . ") a výbor ji může vypnout celou nebo po částech.\n\n"
        . "- Na něco se zapomene: jednou měsíčně napíše výboru, co řešit nejdřív a proč (revize, závady, faktury, smlouvy, lhůty). Toto doporučení kredit nečerpá.\n"
        . "- Psaní zabere celý večer: z pár poznámek připraví oznámení, pozvánky, program shromáždění a návrhy usnesení podle pravidel hlasování ze stanov domu.\n"
        . "- Údaje se opisují z papírů: z protokolu revize navrhne příští termín, ze smlouvy výpovědní lhůtu, z faktury dodavatele a splatnost; dlouhý dokument shrne.\n"
        . "- Zápis ze schůze nikdo nechce psát: z poznámek nebo přepisu napíše průběh jednání a navrhne úkoly s řešitelem a termínem.\n"
        . "- Sousedé se ptají pořád na totéž: asistent odpovídá podle stanov, domovního řádu a údajů vlastního bytu, s odkazem na zdroj; údaje sousedů nedostane.\n"
        . "- Soused nerozumí česky: přeloží oznámení do ukrajinštiny, angličtiny nebo vietnamštiny. Text hlášení umí i uhladit.\n"
        . "- Připojení vlastního asistenta (Claude, ChatGPT) přes MCP server.\n\n## Stránky\n\n";
    foreach (['/cenik' => 'Ceník a srovnání edic', '/funkce' => 'Co web umí', '/umela-inteligence' => 'Umělá inteligence pro SVJ: podrobný popis', '/funkce/ai-a-napojeni' => 'AI a napojení na jiné systémy', '/povinnosti-vyboru' => 'Povinnosti a lhůty výboru', '/pruvodce' => 'Průvodce pro výbory SVJ', '/vzory' => 'Vzory dokumentů pro SVJ ke stažení ve Wordu, bez registrace', '/bezpecnost' => 'Bezpečnost a data',
        '/mesicni-informace-o-spotrebe' => 'Měsíční informace o spotřebě od 1. 1. 2027', '/cena-servisu-vytahu' => 'Kolik stojí servis výtahu: porovnání s cenami z veřejných smluv', '/pro-spravce' => 'Pro správcovské firmy', '/bezpecnost' => 'Bezpečnost a ochrana dat', '/bezpecnost/protokol' => 'Protokol o omezené zkoušce zabezpečení ukázky', '/registrace' => 'Založení webu'] as $path => $label) {
        $out .= "- [$label](" . platform_url($path) . ")\n";
    }
    $out .= "\n## Mimo SVJ (web zdarma, druh se pozná podle IČO)\n\n";
    foreach (OBORY as $o) {
        $out .= '- [' . $o['nav'] . '](' . platform_url($o['path']) . '): ' . PLATFORM_SEO_PAGES[$o['path']][1] . "\n";
    }
    $out .= "\n## Vzory dokumentů pro SVJ (Word, zdarma, bez registrace)\n\n";
    foreach (VZORY_WORD as $slug => $v) {
        $out .= '- [' . $v['name'] . '](' . platform_url('/vzory/' . $slug) . '): ' . $v['lead'] . "\n";
    }
    $out .= '- [' . VZORY_WORD_SPOTREBA['name'] . '](' . platform_url(VZORY_WORD_SPOTREBA['path']) . '): ' . VZORY_WORD_SPOTREBA['lead'] . "\n";
    // Všechny články průvodce ze seznamu PRUVODCE – nový článek se tu objeví sám.
    $out .= "\n## Průvodce pro výbory SVJ (články s odkazy na předpisy)\n\n";
    foreach (pruvodce_poradi() as $slug) {
        $out .= '- [' . PRUVODCE[$slug][0] . '](' . platform_url('/pruvodce/' . $slug) . '): ' . PRUVODCE[$slug][1] . ' Ověřeno k ' . cz_date(PRUVODCE[$slug][2]) . ".\n";
    }
    foreach (OBORY as $oborKey => $o) {
        foreach (pruvodce_poradi($oborKey) as $i => $slug) {
            $out .= ($i === 0 ? "\n## Články pro " . $o['for'] . "\n\n" : '') . '- [' . PRUVODCE[$slug][0] . '](' . platform_url('/pruvodce/' . $slug) . '): ' . PRUVODCE[$slug][1] . "\n";
        }
    }
    return $out;
}
/** sitemap.xml s veřejnými stránkami služby. */
/** Videa služby (tools/video): název souboru => o čem video je (popis pro čtečky). Každé ukazuje jeden postup od začátku do konce. */
const PROMO_VIDEOS = [
    'shromazdeni' => 'shromáždění vlastníků se Společným WEBem – prezence, hlasování a zápis',
    'spotreba' => 'měsíční informace o spotřebě tepla a teplé vody – soubor od odečtové firmy, upozornění obyvatelům a doklad o doručení',
    'zalozeni' => 'založení webu – nalezení společenství v rejstříku, účet správce a hotový web domu',
    'zavada' => 'závada v domě – obyvatel ji nahlásí z telefonu, výbor ji jedním klepnutím vyřeší, obyvateli přijde e-mail a výsledek vidí na webu',
];
/** Je video zveřejněné? Řídí se jen tím, zda jsou jeho soubory v assets/landing/video (tools/video). Bez názvu video „Shromáždění“. */
function promo_video_ready(string $name = 'shromazdeni'): bool
{
    return isset(PROMO_VIDEOS[$name]) && is_file(__DIR__ . '/../assets/landing/video/' . $name . '.mp4');
}
/** Údaje o videu z tools/video (shromazdeni.json): má zvuk (hudbu či hlas), má namluvený komentář a jak je dlouhé (v sekundách). */
function promo_video_meta(string $name = 'shromazdeni'): array
{
    $m = isset(PROMO_VIDEOS[$name]) ? json_decode((string) @file_get_contents(__DIR__ . '/../assets/landing/video/' . $name . '.json'), true) : null;
    return ['zvuk' => (bool) ($m['zvuk'] ?? false), 'hlas' => (bool) ($m['hlas'] ?? false), 'delka' => (int) ($m['delka'] ?? 30)];
}
function platform_sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $lastmod = date('Y-m-d', (int) @filemtime(__DIR__ . '/views/platform/landing.php') ?: time());
    foreach (PLATFORM_SEO_PAGES as $path => [$prio]) {
        if (($path === '/video' && !promo_video_ready()) || ($path === '/aplikace' && !app_store_links())) {
            continue;
        }
        $x .= '  <url><loc>' . htmlspecialchars(platform_url($path), ENT_XML1) . '</loc><lastmod>' . (PRUVODCE[substr($path, 10)][2] ?? (str_starts_with($path, '/vzory') ? VZORY_WORD_VERIFIED : $lastmod)) . '</lastmod><priority>' . $prio . "</priority></url>\n";
    }
    // Ukázkový dům (návrh 43): vstupní stránka ukázky, aby ji vyhledávače a AI našly jako ukázku webu SVJ.
    if ($demo = demo_tenant()) {
        $x .= '  <url><loc>' . htmlspecialchars(tenant_url($demo, '/'), ENT_XML1) . '</loc><lastmod>' . date('Y-m-d') . "</lastmod><priority>0.6</priority></url>\n";
    }
    return $x . "</urlset>\n";
}
/**
 * Název a popis stránek ukázkového domu pro vyhledávače (návrh 43): z výsledku hledání musí být zřejmé, že jde o ukázku
 * služby se smyšleným domem, ne o skutečné společenství.
 */
function demo_seo(string $title): array
{
    $service = pset('service_name');
    if (function_exists('obor') && obor() !== '') {
        return ['title' => ($title !== '' ? $title . ' · ' : '') . 'Ukázkový web: ' . OBORY[obor()]['one'] . ' · ' . $service,
            'description' => 'Ukázkový web pro ' . OBORY[obor()]['for'] . ' na službě ' . $service . '. Lidé, dokumenty a čísla jsou smyšlené.'];
    }
    return [
        'title' => ($title !== '' ? $title . ' · ' : '') . 'Ukázkový web ' . site('name') . ' · ' . $service,
        'description' => 'Ukázkový web společenství vlastníků na službě ' . $service . ': aktuality, dokumenty, hlasování, platby a revize smyšleného domu. Projděte si ho jako návštěvník, obyvatel i člen výboru.',
    ];
}
/** Náhled odkazu na ukázku při sdílení (Facebook, WhatsApp). Jen ukázka: web skutečného domu obrázek služby nedostane. */
function demo_share_meta(array $seo): array
{
    return ['og:type' => 'website', 'og:locale' => 'cs_CZ', 'og:site_name' => pset('service_name'), 'og:title' => $seo['title'], 'og:description' => $seo['description'],
        'og:image' => platform_url('/assets/' . SHARE_IMAGE[0]), 'og:image:width' => (string) SHARE_IMAGE[1], 'og:image:height' => (string) SHARE_IMAGE[2],
        'og:image:alt' => SHARE_IMAGE[3], 'twitter:card' => 'summary_large_image'];
}
/** sitemap.xml ukázkového domu: jen veřejné stránky, které jsou v ukázce zapnuté. */
function demo_sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $pages = ['/' => true, '/aktuality' => feature_on('aktuality'), '/dokumenty' => feature_on('dokumenty'), '/terminy' => feature_on('terminy'), '/kontakty' => feature_on('kontakty')];
    foreach (array_keys(array_filter($pages)) as $path) {
        $x .= '  <url><loc>' . htmlspecialchars(absolute_url($path), ENT_XML1) . '</loc><lastmod>' . date('Y-m-d') . "</lastmod></url>\n";
    }
    return $x . "</urlset>\n";
}
/** Hlavička stránky pro vyhledávače a sdílení: popis, kanonická adresa, Open Graph, strukturovaná data, ověření Google. */
/** Ceny edic jednou větou (bez DPH): „Zdarma bez časového omezení, Standard 990 Kč/rok, Premium 1 990 Kč/rok bez DPH“ – z aktuálního ceníku. */
function platform_price_line(): string
{
    $parts = [];
    foreach (EDITIONS as $k => $name) {
        $price = edition_price($k);
        $parts[] = $price > 0 ? $name . ' ' . number_format($price, 0, ',', ' ') . ' Kč/rok' : $name . ' bez časového omezení';
    }
    return implode(', ', $parts) . bez_dph();
}
/** Nabídky edic pro schema.org (UnitPriceSpecification za rok, ceny bez DPH). */
function platform_offers_ld(): array
{
    $offers = [];
    foreach (EDITIONS as $k => $name) {
        $offers[] = ['@type' => 'Offer', 'name' => 'Edice ' . $name, 'price' => (string) edition_price($k), 'priceCurrency' => 'CZK', 'url' => platform_url('/cenik'),
            'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => (string) edition_price($k), 'priceCurrency' => 'CZK', 'unitText' => 'rok'] + (vat_payer() ? ['valueAddedTaxIncluded' => false] : [])];
    }
    return $offers;
}
/**
 * Časté otázky na stránce jako strukturovaná data FAQPage (SEO 12/2026): bere je přímo z vykreslených
 * <details class="lp-faq"><summary>otázka</summary>odpověď</details>, takže text na stránce a v datech je vždy stejný.
 */
function platform_faq_ld(string $html): ?array
{
    if (!preg_match_all('~<details class="lp-faq"[^>]*>\s*<summary>(.*?)</summary>(.*?)</details>~s', $html, $m, PREG_SET_ORDER)) {
        return null;
    }
    $plain = fn(string $h): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $items = [];
    foreach ($m as [, $q, $a]) {
        if ($plain($q) !== '' && $plain($a) !== '') {
            $items[] = ['@type' => 'Question', 'name' => $plain($q), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $plain($a)]];
        }
    }
    return $items ? ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items] : null;
}
/** Obrázek k odkazu při sdílení (Facebook, WhatsApp) u stránek bez vlastního: soubor v assets/, šířka, výška, popis. */
const SHARE_IMAGE = ['nahled-odkazu.jpg', 1200, 630, 'Výbor děláte po práci. Web Vám pomůže zdarma. Dvě obrazovky webu domu v telefonu.'];
function platform_seo_head(string $path, string $title): string
{
    $desc = str_replace('{ceny}', platform_price_line(), PLATFORM_SEO_PAGES[$path][1] ?? PLATFORM_SEO_PAGES['/'][1]);
    $out = '<meta name="description" content="' . e($desc) . '">' . "\n";
    if (isset(PLATFORM_SEO_PAGES[$path])) {
        $url = platform_url($path);
        $clanek = str_starts_with($path, '/pruvodce/') ? pruvodce_foto(substr($path, 10)) : null;
        $out .= '<link rel="canonical" href="' . e($url) . '">' . "\n"
            . '<meta property="og:type" content="' . ($clanek !== null ? 'article' : 'website') . '"><meta property="og:locale" content="cs_CZ">'
            . '<meta property="og:site_name" content="' . e(pset('service_name')) . '"><meta property="og:title" content="' . e($title) . '">'
            . '<meta property="og:description" content="' . e($desc) . '"><meta property="og:url" content="' . e($url) . '">' . "\n";
        if ($clanek !== null) {   // článek průvodce: při sdílení odkazu jeho úvodní fotka
            $out .= '<meta property="og:image" content="' . e(platform_url('/assets/' . $clanek['src'])) . '"><meta property="og:image:width" content="' . $clanek['width'] . '"><meta property="og:image:height" content="' . $clanek['height'] . '">'
                . '<meta property="og:image:alt" content="' . e($clanek['alt']) . '"><meta name="twitter:card" content="summary_large_image">' . "\n";
        }
        $sVideem = ($path === '/' || $path === '/video') && promo_video_ready();
        if ($clanek === null && !$sVideem) {   // každá jiná veřejná stránka: společný obrázek, ať odkaz poslaný přes Facebook či WhatsApp není bez náhledu
            [$foto, $fw, $fh, $fAlt] = str_starts_with($path, '/pro-spravce') ? ['landing/partner-prehled.jpg', 1280, 800, 'Přehled domů ve správě v portálu pro správcovské firmy.'] : SHARE_IMAGE;
            $out .= '<meta property="og:image" content="' . e(platform_url('/assets/' . $foto)) . '"><meta property="og:image:width" content="' . $fw . '"><meta property="og:image:height" content="' . $fh . '">'
                . '<meta property="og:image:alt" content="' . e($fAlt) . '"><meta name="twitter:card" content="summary_large_image">' . "\n";
        }
        if ($sVideem) {
            // Náhled při sdílení odkazu: plakát videa; u /video i samotné video (přehraje se přímo ve zprávě, kde to aplikace umí).
            $out .= '<meta property="og:image" content="' . e(platform_url('/assets/landing/video/shromazdeni.jpg')) . '"><meta property="og:image:width" content="1920"><meta property="og:image:height" content="1080">'
                . ($path === '/video' ? '<meta property="og:video" content="' . e(platform_url('/assets/landing/video/shromazdeni.mp4')) . '"><meta property="og:video:type" content="video/mp4"><meta property="og:video:width" content="1920"><meta property="og:video:height" content="1080">' : '')
                . '<meta name="twitter:card" content="summary_large_image">' . "\n";
        }
    }
    if (is_staging()) {
        $out .= '<meta name="robots" content="noindex, nofollow">' . "\n";
    }
    if (preg_match('/^[A-Za-z0-9_-]{20,100}$/', pset('google_verification'))) {
        $out .= '<meta name="google-site-verification" content="' . e(pset('google_verification')) . '">' . "\n";
    }
    if (preg_match('/^[A-Za-z0-9_-]{10,100}$/', pset('seznam_verification'))) {   // Seznam Webmaster (vyhledávání Seznam.cz)
        $out .= '<meta name="seznam-wmt" content="' . e(pset('seznam_verification')) . '">' . "\n";
    }
    if (preg_match('/^[A-Fa-f0-9]{32}$/', pset('bing_verification'))) {   // Bing Webmaster (ChatGPT, Copilot): meta značka msvalidate.01
        $out .= '<meta name="msvalidate.01" content="' . e(pset('bing_verification')) . '">' . "\n";
    }
    if ($path === '/cenik') {   // ceník i pro vyhledávače a AI asistenty (strojově čitelné ceny edic)
        $out .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => pset('service_name') . ' – web pro SVJ',
            'url' => platform_url('/cenik'), 'description' => $desc, 'offers' => platform_offers_ld()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
    }
    if ($path === '/') {
        $op = operator();
        $data = ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => pset('service_name'), 'url' => platform_url('/'),
            'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'inLanguage' => 'cs', 'description' => $desc,
            'offers' => platform_offers_ld(), 'featureList' => 'Shromáždění a hlasování podle podílů, per rollam, dokumenty, aktuality, hlášení závad, odečty a měsíční informace o spotřebě, platby, umělá inteligence (oznámení, zápisy, odpovědi obyvatelům)'];
        if ($op['name'] !== '') {
            $data['provider'] = ['@type' => 'Organization', 'name' => $op['name']] + ($op['ico'] !== '' ? ['identifier' => $op['ico']] : []);
        }
        $out .= '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
    }
    if ($path === '/') {   // kdo web provozuje a jak se jmenuje (SEO 12/2026)
        $org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => pset('service_name'), 'url' => platform_url('/'),
            'logo' => platform_url('/assets/icon-512.png'), 'sameAs' => [PLATFORM_FACEBOOK]];
        if (pset('contact_email') !== '') {
            $org['email'] = pset('contact_email');
        }
        $out .= '<script type="application/ld+json">' . json_encode($org, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n"
            . '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => pset('service_name'),
                'url' => platform_url('/'), 'inLanguage' => 'cs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
    }
    foreach ((array) ($GLOBALS['PLATFORM_JSONLD'] ?? []) as $ld) {   // strukturovaná data, která přidá stránka (drobečková navigace, postup)
        $out .= '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
    }
    return $out;
}
/**
 * Registrace (bezpečnost 11/2026): web, jehož zakladatel ještě nepotvrdil e-mail, vidí jen jeho správce – návštěvníkům se
 * ukáže jen „Web se připravuje“. Brání to založení podvodné stránky s cizím názvem SVJ na naší doméně.
 * V nastavení webu 'verify_pending' = sha256(token)|e-mail.
 */
function signup_verify_token(string $slug, string $email): string
{
    $token = bin2hex(random_bytes(32));
    tenant_set($slug, 'verify_pending', hash('sha256', $token) . '|' . $email);
    return $token;
}
/** Členové výboru z veřejného rejstříku pro rozpracovanou registraci (jen jméno a funkce), načtení jednou za registraci. */
function signup_officers(): array
{
    if (empty($_SESSION['signup']['ico'])) {
        return [];
    }
    if (!isset($_SESSION['signup']['officers'])) {
        $r = ares_officers($_SESSION['signup']['ico']);
        $_SESSION['signup']['officers'] = $r['ok'] ? array_map(fn($m) => array_intersect_key($m, array_flip(['name', 'function', 'position', 'body'])), $r['members']) : [];
    }
    return $_SESSION['signup']['officers'];
}
/** Po založení webu z registrace (obě cesty): sleva doporučitele, doporučení domu, souhlas se správcovskou firmou z jejího odkazu. */
function signup_extras(string $slug, string $name, string $email): void
{
    if (!empty($_SESSION['promo']['id'])) {
        promoter_register((int) $_SESSION['promo']['id'], $slug);   // sleva doporučitele; uvítací kredit z doporučení domu se pak nesčítá
        unset($_SESSION['promo']);
    } elseif (!empty($_SESSION['ref']['code'])) {
        referral_register($_SESSION['ref']['code'], tenant_row($slug));
    }
    unset($_SESSION['ref']);
    if (!empty($_SESSION['spartner']['id']) && isset($_POST['partner_ok']) && ($sp = partner_row((int) $_SESSION['spartner']['id'])) && $sp['active']) {
        pq("UPDATE tenants SET partner_id = ?, partner_status = 'active', partner_billing = 1, partner_since = ? WHERE slug = ?", [$sp['id'], date('Y-m-d H:i:s'), $slug]);
        pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), $email, client_ip(), 'Registrace přes odkaz partnera', $sp['name'] . ' · ' . $slug]);
        foreach (pq('SELECT email FROM partner_users WHERE partner_id = ? AND active = 1 AND role = \'owner\'', [$sp['id']])->fetchAll(PDO::FETCH_COLUMN) as $pe) {
            platform_mail($pe, 'Nový dům přes Váš odkaz: ' . $name, 'Dobrý den,' . "\n\nspolečenství " . $name . ' si založilo web přes Váš registrační odkaz a souhlasilo se správou Vaší firmou.' . "\n\nDům najdete v partnerském portálu: " . platform_url('/partner'));
        }
    }
    unset($_SESSION['spartner']);
    try {
        visitor_signup($slug);   // odkud zakladatel ten den přišel (bez cookies, app/ext/navstevnost_lib.php)
    } catch (Throwable $e) {
        error_log('SVJ web, zdroj registrace: ' . $e->getMessage());
    }
}
/** Web, který už má dané IČO (jiný než $except), nebo ''. Prochází nastavení webů; chyby jednotlivých databází přeskočí. */
function tenant_with_ico(string $ico, string $except = ''): string
{
    if ($ico === '') {
        return '';
    }
    foreach (pq('SELECT slug FROM tenants')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if ($slug === $except) {
            continue;
        }
        try {
            $st = tenant_pdo((string) $slug)->prepare("SELECT value FROM settings WHERE `key` = 'ico'");
            $st->execute();
            if ((string) $st->fetchColumn() === $ico) {
                return (string) $slug;
            }
        } catch (Throwable) {
        }
    }
    return '';
}
function tenant_settings(string $slug): array
{
    return array_column(tenant_pdo($slug)->query('SELECT `key`, value FROM settings')->fetchAll(), 'value', 'key');
}
function tenant_set(string $slug, string $key, string $value): void
{
    $pdo = tenant_pdo($slug);
    $pdo->prepare('DELETE FROM settings WHERE `key` = ?')->execute([$key]);
    $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?,?)')->execute([$key, $value]);
}
/**
 * Report využití pro konzoli: limity edice a jejich naplnění, k tomu provoz webu (e-maily, AI, úložiště, aktivita).
 * Vrací ['limits' => [klíč => [název, použito, limit (0 = bez omezení), jednotka, procenta, stav]], 'facts' => [...], 'verdict' => [...]].
 */
function tenant_usage_report(array $t): array
{
    $slug = $t['slug'];
    if (!is_dir(tenant_storage($slug))) {
        return [];
    }
    try {
        $pdo = tenant_pdo($slug);
    } catch (Throwable $e) {
        return [];
    }
    $one = function (string $sql, array $p = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); };
    $bytes = ['documents' => 0, 'tickets' => 0, 'other' => 0];
    $docFiles = array_flip(array_filter(array_map('strval', $pdo->query('SELECT filename FROM documents WHERE filename IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN))));
    if (function_exists('docver_ready')) {
        docver_ready($pdo);   // starší verze dokumentů se počítají k dokumentům (app/ext/docver_lib.php)
        $docFiles += array_flip(array_filter(array_map('strval', $pdo->query('SELECT filename FROM doc_versions')->fetchAll(PDO::FETCH_COLUMN))));
    }
    $ticketFiles = array_flip(array_map('strval', $pdo->query('SELECT filename FROM ticket_files')->fetchAll(PDO::FETCH_COLUMN)));
    $dir = tenant_storage($slug) . '/uploads';
    if (is_dir($dir)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) {
                $bytes[isset($docFiles[$f->getFilename()]) ? 'documents' : (isset($ticketFiles[$f->getFilename()]) ? 'tickets' : 'other')] += $f->getSize();
            }
        }
    }
    $mb = fn(int $b) => $b > 0 && $b < 104858 ? 'méně než 0,1' : str_replace('.', ',', (string) round($b / 1048576, 1));
    $edition = tenant_edition($t);
    $month = date('Y-m-01 00:00:00');
    $used = [
        'admins' => (int) $one("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"),
        'polls' => (int) $one('SELECT COUNT(*) FROM polls WHERE opens_at >= ?', [date('Y-01-01')]),
        'users' => (int) $one('SELECT COUNT(*) FROM users WHERE active = 1'),
        'mails' => (int) $one('SELECT COALESCE(SUM(sent_count), 0) FROM mailings WHERE sent_at >= ?', [$month]),
        'ai' => (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_used_' . date('Y-m')]),
        'storage' => (int) ceil(array_sum($bytes) / 1048576),
    ];
    $limits = [];
    foreach (PLAN_LIMITS as $k => [$label, $unit]) {
        $limit = pset_int('lim_' . $edition . '_' . $k, 0, 10000000) + ($k === 'storage' ? storage_extra_mb($t) : 0);
        $pct = $limit > 0 ? (int) round($used[$k] * 100 / $limit) : 0;
        $state = $limit === 0 ? 'free' : ($pct >= 100 ? 'full' : ($pct >= 80 ? 'near' : 'ok'));
        $limits[$k] = [$label, $used[$k], $limit, $unit, $pct, $state];
    }
    $prevMonth = date('Y-m', strtotime('first day of last month'));
    $mails12 = (int) $one('SELECT COALESCE(SUM(sent_count), 0) FROM mailings WHERE sent_at >= ?', [date('Y-m-d', strtotime('-12 months'))]);
    $opened = $one('SELECT ROUND(100.0 * SUM(opened_at IS NOT NULL) / NULLIF(COUNT(*), 0)) FROM mailing_recipients r JOIN mailings m ON m.id = r.mailing_id WHERE m.sent_at >= ?', [date('Y-m-d', strtotime('-12 months'))]);
    $active30 = (int) $one('SELECT COUNT(*) FROM users WHERE active = 1 AND last_login_at >= ?', [date('Y-m-d', strtotime('-30 days'))]);
    $lastLogin = (string) $one('SELECT MAX(last_login_at) FROM users');
    // Dokumenty převzaté ze starého webu bývají jen odkazem na soubor tam – na tomto serveru místo nezabírají.
    $external = external_doc_count($pdo);
    $stored = (int) $one('SELECT COUNT(*) FROM documents WHERE filename IS NOT NULL');
    $facts = [
        'Úložiště podle druhu' => 'dokumenty ' . $mb($bytes['documents']) . ' MB · přílohy závad ' . $mb($bytes['tickets']) . ' MB · ostatní (logo, náhledy) ' . $mb($bytes['other']) . ' MB',
        'Dokumenty' => $stored . ' uloženo na tomto serveru' . ($external ? ' · ' . $external . ' jen odkazem na soubor na jiném webu (nezabírá místo)' : ''),
        'Hromadné e-maily' => 'tento měsíc ' . $used['mails'] . ' · za 12 měsíců ' . $mails12 . ($opened !== null && $opened !== false ? ' · otevřeno ' . (int) $opened . ' %' : ''),
        'AI pomocník' => 'tento měsíc ' . $used['ai'] . '× · minulý měsíc ' . (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_used_' . $prevMonth]) . '×' . (!empty($t['ai_until']) && $t['ai_until'] >= date('Y-m-d') ? ' · AI Plus do ' . cz_date($t['ai_until']) : ''),
        'Náklady na AI' => (function () use ($one, $prevMonth, $used) {
            $tin = (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tin_' . date('Y-m')]);
            $tout = (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tout_' . date('Y-m')]);
            $pin = (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tin_' . $prevMonth]);
            $pout = (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tout_' . $prevMonth]);
            $fmt = fn(int $n) => number_format($n / 1000, 0, ',', "\u{a0}") . ' tis.';
            $priced = ai_token_price('ai_price_in') + ai_token_price('ai_price_out') > 0;
            return 'tento měsíc ' . $fmt($tin) . ' tokenů vstup / ' . $fmt($tout) . ' výstup' . ($priced ? ' ≈ ' . ai_czk(ai_cost_czk($tin, $tout)) . ($used['ai'] ? ' (' . str_replace('.', ',', (string) round(ai_cost_czk($tin, $tout) / $used['ai'], 2)) . ' Kč za použití)' : '') : ' (ceny tokenů zadejte v Nastavení služby)')
                . ' · minulý měsíc ' . ($priced ? '≈ ' . ai_czk(ai_cost_czk($pin, $pout)) : $fmt($pin + $pout) . ' tokenů');
        })(),
        'Aktivita' => 'přihlášeno za 30 dní ' . $active30 . ' z ' . $used['users'] . ' účtů · poslední přihlášení ' . ($lastLogin !== '' ? cz_datetime($lastLogin) : 'nikdy'),
        'Obsah' => (int) $one('SELECT COUNT(*) FROM units') . ' jednotek · ' . (int) $one('SELECT COUNT(*) FROM documents') . ' dokumentů · ' . (int) $one('SELECT COUNT(*) FROM posts') . ' aktualit · ' . (int) $one("SELECT COUNT(*) FROM tickets WHERE status <> 'done'") . ' otevřených závad',
    ];
    // Vyhodnocení: co z čísel plyne pro provozovatele.
    $verdict = [];
    $full = array_filter($limits, fn($l) => $l[5] === 'full');
    $near = array_filter($limits, fn($l) => $l[5] === 'near');
    if ($full) {
        $verdict[] = ['bad', 'Vyčerpaný limit: ' . implode(', ', array_map(fn($l) => $l[0], $full)) . '.' . ($edition !== 'premium' ? ' Vhodné nabídnout vyšší edici' . (isset($full['storage']) ? ' nebo úložiště navíc' : '') . '.' : '')];
    }
    $aiCost = ai_cost_czk((int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tin_' . date('Y-m')]), (int) $one('SELECT value FROM settings WHERE `key` = ?', ['ai_tout_' . date('Y-m')]));
    // Kredity se účtují podle skutečné ceny × přirážka, takže se AI nad rámec edice vždy zaplatí; hlídá se jen cena použití v ceně edice.
    if ($used['ai'] > 0 && $aiCost / max(1, $used['ai']) > 3) {
        $verdict[] = ['warn', 'Dříve zaplacené použití AI tu vychází průměrně na ' . str_replace('.', ',', (string) round($aiCost / $used['ai'], 2)) . ' Kč (dlouhé dokumenty nebo dotazy).'];
    }
    if ($near) {
        $verdict[] = ['warn', 'Blíží se limitu (80 % a víc): ' . implode(', ', array_map(fn($l) => $l[0] . ' ' . $l[4] . ' %', $near)) . '.'];
    }
    if ($external) {
        $verdict[] = ['bad', 'Převod není dokončený: ' . $external . ' dokumentů je jen odkazem na soubory na starém webu (proto se nepočítají do úložiště). Po zrušení starého webu přestanou fungovat – stáhněte je tlačítkem „Stáhnout soubory ze starého webu“.'];
    }
    if ($lastLogin === '' || $lastLogin < date('Y-m-d', strtotime('-60 days'))) {
        $verdict[] = ['warn', 'Na web se přes 60 dní nikdo nepřihlásil – web možná nepoužívají.'];
    } elseif ($used['users'] > 1 && $active30 * 100 < $used['users'] * 20) {
        $verdict[] = ['warn', 'Za posledních 30 dní se přihlásilo méně než 20 % obyvatel.'];
    }
    if (!$verdict) {
        $verdict[] = ['ok', 'Vše v limitech edice ' . EDITIONS[$edition] . '.'];
    }
    return ['edition' => $edition, 'limits' => $limits, 'facts' => $facts, 'verdict' => $verdict];
}
function tenant_stats(string $slug): array
{
    if (!is_dir(tenant_storage($slug))) {
        return ['ready' => false];
    }
    try {
        $pdo = tenant_pdo($slug);
        $one = fn(string $sql) => $pdo->query($sql)->fetchColumn();
        return ['ready' => true, 'users' => (int) $one('SELECT COUNT(*) FROM users WHERE active = 1'), 'admins' => (int) $one("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1"),
            'units' => (int) $one('SELECT COUNT(*) FROM units'), 'ai_used' => (int) $one("SELECT value FROM settings WHERE `key` = 'ai_used_" . date('Y-m') . "'"), 'last_login' => (string) $one('SELECT MAX(last_login_at) FROM users'), 'documents' => (int) $one('SELECT COUNT(*) FROM documents')];
    } catch (Throwable $e) {
        return ['ready' => false, 'error' => true];
    }
}
/** Zástupná „adresa“ v tabulce attempts pro počítání neúspěchů na jeden účet (bez osobního údaje v čitelné podobě). */
function platform_login_account_key(string $account): string
{
    return 'a:' . substr(hash('sha256', mb_strtolower(trim($account))), 0, 40);
}
/** Konzole a partnerský portál: nejvýše 8 chyb z jedné adresy a 10 chyb na jeden účet za 15 minut. */
function platform_login_blocked(string $account = ''): bool
{
    pq('DELETE FROM attempts WHERE at < ?', [time() - 900]);
    return (int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [client_ip()])->fetchColumn() >= 8
        || (trim($account) !== '' && (int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [platform_login_account_key($account)])->fetchColumn() >= 10);
}
function platform_login_failed(string $account = ''): void
{
    pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [client_ip(), time()]);
    if (trim($account) !== '') {
        pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [platform_login_account_key($account), time()]);
    }
}
/*
 * Ztracená ověřovací aplikace v konzoli: jednorázový kód e-mailem (11/2026, vedle kódu v souboru na serveru).
 * Kód jen jednou přihlásí – dvoufázové ověření zůstává zapnuté. Aby samotná schránka nestačila k převzetí účtu
 * (zapomenuté heslo jde také e-mailem), kód e-mailem nejde poslat do 7 dnů od nastavení hesla přes odkaz z e-mailu;
 * tehdy zbývá kód v souboru na serveru. Platí 15 minut, nejvýše 5 pokusů, uložen jen otisk.
 */
const CONSOLE_MAIL_CODE_TTL = 900;
const CONSOLE_MAIL_CODE_TRIES = 5;
const CONSOLE_MAIL_CODE_RESET_LOCK = 7 * 86400;
/** Proč kód e-mailem nejde poslat (null = jde). */
function console_mail_code_refusal(array $a): ?string
{
    if (!filter_var((string) $a['email'], FILTER_VALIDATE_EMAIL) || pset('mail_from') === '') {
        return 'Platforma zatím nemá nastavené odesílání e-mailů – použijte kód v souboru na serveru.';
    }
    if (time() - (int) pset('super_pw_reset_' . (int) $a['id']) < CONSOLE_MAIL_CODE_RESET_LOCK) {
        return 'Heslo bylo v posledních 7 dnech nastaveno přes odkaz z e-mailu. Z bezpečnostních důvodů teď kód e-mailem neposíláme – použijte kód v souboru na serveru.';
    }
    return null;
}
/** Vytvoří a odešle kód; vrací chybu, nebo null. */
function console_mail_code_send(array $a): ?string
{
    if ($why = console_mail_code_refusal($a)) {
        return $why;
    }
    $code = (string) random_int(10000000, 99999999);
    pset_save('super_2fa_mail', json_encode(['id' => (int) $a['id'], 'hash' => hash('sha256', $code), 'exp' => time() + CONSOLE_MAIL_CODE_TTL, 'tries' => 0]));
    $ok = platform_mail((string) $a['email'], 'Kód pro přihlášení do správy platformy', "Dobrý den,\n\nkód pro přihlášení do správy platformy bez ověřovací aplikace je:\n\n    $code\n\n"
        . "Platí 15 minut a jen jednou. Dvoufázové ověření zůstává zapnuté – ztracenou aplikaci po přihlášení nastavte znovu v části Můj účet.\n"
        . 'Žádost přišla z adresy ' . client_ip() . ". Pokud jste o kód nežádal(a), někdo zná Vaše heslo: hned si ho změňte.");
    if (!$ok) {
        pset_save('super_2fa_mail', '');
        return 'E-mail se nepodařilo odeslat – použijte kód v souboru na serveru.';
    }
    return null;
}
/** Ověří kód (jednorázově); po 5 chybách nebo vypršení kód zanikne. */
function console_mail_code_check(int $id, string $code): bool
{
    $s = (array) json_decode(pset('super_2fa_mail'), true);
    if ((int) ($s['id'] ?? 0) !== $id || time() >= (int) ($s['exp'] ?? 0) || (int) ($s['tries'] ?? 0) >= CONSOLE_MAIL_CODE_TRIES) {
        return false;
    }
    if (hash_equals((string) $s['hash'], hash('sha256', preg_replace('/\D/', '', $code)))) {
        pset_save('super_2fa_mail', '');
        return true;
    }
    $s['tries'] = (int) ($s['tries'] ?? 0) + 1;
    pset_save('super_2fa_mail', json_encode($s));
    return false;
}
/** Veřejné dotazy do ARES: nejvýše 30 za hodinu z jedné adresy (v databázi – dřív jen v relaci, šlo obejít smazáním cookie). */
const ARES_PER_HOUR = 30;
function ares_rate_ok(): bool
{
    $key = 'ares:' . client_ip();
    pq('DELETE FROM attempts WHERE ip LIKE ? AND at < ?', ['ares:%', time() - 3600]);
    if ((int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [$key])->fetchColumn() >= ARES_PER_HOUR) {
        return false;
    }
    pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    return true;
}
/*
 * Přihlášení z webu služby (/prihlaseni, 12/2026): lidé, kteří už web domu mají, hledají přihlášení na webu služby.
 * Přihlašuje se ale vždy na adrese domu – stránka to vysvětlí a na zadaný e-mail pošle seznam webů, kde má aktivní účet.
 * Odpověď je stejná, ať účet existuje, nebo ne (nejde zjišťovat, kdo kde bydlí); ukázkové weby se vynechávají.
 */
const LOGIN_SITES_PER_IP = 5;      // žádostí za 15 minut z jedné adresy
const LOGIN_SITES_PER_EMAIL = 2;   // e-mailů za 15 minut na jednu schránku
const LOGIN_SITES_DONE = 'Pokud má tento e-mail účet na některém webu domu, poslali jsme na něj seznam adres, kde se přihlásíte. Podívejte se i do nevyžádané pošty.';
/** Weby domů (aktivní, bez ukázek), kde má e-mail aktivní účet. Chyby jednotlivých databází přeskočí. */
function login_sites_for_email(string $email): array
{
    $out = [];
    foreach (pq('SELECT * FROM tenants WHERE active = 1 AND demo = 0 ORDER BY name')->fetchAll() as $t) {
        try {
            $st = tenant_pdo((string) $t['slug'])->prepare('SELECT 1 FROM users WHERE email = ? AND active = 1');
            $st->execute([$email]);
            if ($st->fetchColumn()) {
                $out[] = $t;
            }
        } catch (Throwable) {
        }
    }
    return $out;
}
/** Smí se žádost zpracovat? Počítá žádosti z adresy; false = příliš mnoho žádostí (nezávisí na tom, zda e-mail existuje). */
function login_sites_rate_ok(): bool
{
    $key = 'weby:' . client_ip();
    pq('DELETE FROM attempts WHERE ip LIKE ? AND at < ?', ['weby%', time() - 900]);
    if ((int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [$key])->fetchColumn() >= LOGIN_SITES_PER_IP) {
        return false;
    }
    pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    return true;
}
/**
 * Zpracuje žádost o seznam webů: vrátí text chyby (neplatný e-mail, příliš mnoho žádostí z adresy), nebo null – a to i tehdy,
 * když e-mail žádný účet nemá nebo už seznam nedávno dostal (navenek vždy stejná odpověď LOGIN_SITES_DONE).
 */
function login_sites_request(string $email): ?string
{
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Vyplňte platný e-mail.';
    }
    if (!login_sites_rate_ok()) {
        return 'Příliš mnoho žádostí. Zkuste to prosím znovu za 15 minut.';
    }
    $key = 'weby@' . sha1(mb_strtolower($email));
    $sites = login_sites_for_email($email);   // hledá se vždy, ať doba odpovědi neprozradí, že schránka už seznam dostala
    if ((int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [$key])->fetchColumn() >= LOGIN_SITES_PER_EMAIL) {
        return null;   // schránku nejde zahltit opakovanými žádostmi
    }
    pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    if ($sites) {
        $lines = array_map(fn($t) => '– ' . $t['name'] . ': ' . tenant_url($t, '/prihlaseni'), $sites);
        platform_mail($email, 'Kde se přihlásíte na web svého domu', "Dobrý den,\n\ns e-mailem $email se přihlásíte na " . (count($sites) > 1 ? 'těchto webech' : 'tomto webu') . ":\n\n" . implode("\n", $lines)
            . "\n\nPřihlašuje se vždy na adrese domu, e-mailem a heslem. Když heslo neznáte, na přihlašovací stránce webu si ho obnovíte.\n\nPokud jste o tento e-mail nežádali, nemusíte nic dělat – seznam nedostal nikdo jiný.");
    }
    return null;
}
/*
 * Přihlášení e-mailem a heslem přímo na webu služby (/prihlaseni, 12/2026 – audit: stránka Přihlášení neměla formulář).
 * Účty jsou dál jen na webech domů: heslo se ověří ve webu každého domu, kde má e-mail aktivní účet, a přihlášení se
 * do webu domu předá jednorázovým odkazem (platí 2 minuty, jen jednou, vzor: /spravce-vstup a předání SSO). Dvoufázové
 * ověření zůstává – zadává se až na webu domu (/prihlaseni/overeni). Limity pokusů jsou stejné jako na webu domu
 * (LOGIN_FAIL_*) a platí zvlášť na webu služby i v každém domě: neúspěšný pokus se zapíše i do webu domu, kde účet je,
 * a dům se zablokovaným účtem se přeskočí – přes web služby tak nejde zkoušet hesla víckrát než přímo na webu domu.
 * Odpověď na chybu je stejná, ať účet existuje, nebo ne. Ukázkové weby se vynechávají.
 */
const SITE_LOGIN_TTL = 120;
const SITE_LOGIN_PICK_TTL = 300;   // jak dlouho platí výběr webu, když heslo sedí ve více domech
/** Klíče počítadel neúspěšných pokusů v tabulce attempts (oddělené od konzole a partnerského portálu). */
function site_login_keys(string $email): array
{
    $e = mb_strtolower(trim($email));
    return ['ip' => 'hw:' . client_ip(), 'acc' => 'ha:' . substr(hash('sha256', $e), 0, 40), 'accip' => 'hx:' . substr(hash('sha256', $e . '|' . client_ip()), 0, 40)];
}
function site_login_blocked(string $email): bool
{
    pq('DELETE FROM attempts WHERE at < ? AND (ip LIKE ? OR ip LIKE ? OR ip LIKE ?)', [time() - 900, 'hw:%', 'ha:%', 'hx:%']);
    $k = site_login_keys($email);
    $n = fn(string $key) => (int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', [$key])->fetchColumn();
    return $n($k['ip']) >= LOGIN_FAIL_IP || (trim($email) !== '' && ($n($k['accip']) >= LOGIN_FAIL_ACCOUNT_IP || $n($k['acc']) >= LOGIN_FAIL_ACCOUNT));
}
/** Je účet v databázi webu domu zablokovaný po neúspěšných pokusech (stejná pravidla jako login_blocked())? */
function site_login_tenant_blocked(PDO $pdo, string $email): bool
{
    $e = mb_strtolower($email);
    $c = function (string $sql, array $args) use ($pdo): int { $st = $pdo->prepare($sql); $st->execute($args); return (int) $st->fetchColumn(); };
    $since = time() - 900;
    return $c('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND at >= ?', [client_ip(), $since]) >= LOGIN_FAIL_IP
        || $c('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND at >= ?', [$e, client_ip(), $since]) >= LOGIN_FAIL_ACCOUNT_IP
        || $c('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND at >= ?', [$e, $since]) >= LOGIN_FAIL_ACCOUNT;
}
/**
 * Ověří e-mail a heslo ve webech domů. Vrací ['error' => text] nebo ['sites' => [['t' => řádek domu, 'uid' => id účtu], …]]
 * (domy, kde heslo sedí; obvykle jeden).
 */
function site_login_check(string $email, string $password): array
{
    $email = trim($email);
    $wrong = 'Nesprávný e-mail nebo heslo.';
    if (site_login_blocked($email)) {
        return ['error' => 'Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.'];
    }
    $ok = [];
    $tried = $blocked = 0;
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && $password !== '') {
        foreach (pq('SELECT * FROM tenants WHERE active = 1 AND demo = 0 ORDER BY name')->fetchAll() as $t) {
            try {
                $pdo = tenant_pdo((string) $t['slug']);
                $st = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ? AND active = 1');
                $st->execute([$email]);
                if (!($u = $st->fetch())) {
                    continue;
                }
                if (site_login_tenant_blocked($pdo, $email)) {
                    $blocked++;
                    continue;
                }
                $tried++;
                if (password_verify($password, (string) $u['password_hash'])) {
                    $ok[] = ['t' => $t, 'uid' => (int) $u['id']];
                } else {
                    $pdo->prepare('INSERT INTO login_attempts (ip, at, email) VALUES (?,?,?)')->execute([client_ip(), time(), mb_strtolower($email)]);
                }
            } catch (Throwable) {
            }
        }
    }
    if ($ok) {
        $k = site_login_keys($email);
        pq('DELETE FROM attempts WHERE ip IN (?,?)', [$k['acc'], $k['accip']]);
        return ['sites' => $ok];
    }
    if (!$tried) {
        password_verify($password, '$2y$10$5iGzRBULwQkdHVH7LcQeruy9PLnpzCeVdDqlNNyrbTAr6ZReT.NXy');   // stejná doba odpovědi i bez účtu
    }
    foreach (site_login_keys($email) as $key) {
        pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    }
    return ['error' => $blocked && !$tried ? 'Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.' : $wrong];
}
/** Jednorázový odkaz, který na webu domu dokončí přihlášení (route /prihlaseni/predani/<token> v app/routes_public.php). */
function site_login_handoff(array $t, int $uid): string
{
    $token = bin2hex(random_bytes(32));
    sso_store_put('pass-' . hash('sha256', $token), ['tenant' => (string) $t['slug'], 'uid' => $uid, 'expires' => time() + SITE_LOGIN_TTL]);
    return app_android_url(tenant_url($t, '/prihlaseni/predani/' . $token));
}
/** Převezme předání na webu domu: jen jednou, do 2 minut a jen pro dům, pro který vzniklo. Vrací id účtu, nebo null. */
function site_login_take(string $token, string $tenant): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $h = sso_store_take('pass-' . hash('sha256', $token));
    return $h && time() <= (int) ($h['expires'] ?? 0) && hash_equals((string) ($h['tenant'] ?? ''), $tenant) ? (int) $h['uid'] : null;
}
/**
 * Stránka „Web je založen“ (/registrace/hotovo): poprvé přihlásí správce jednorázovým odkazem ('auto' => true),
 * při obnovení stránky nebo návratu tlačítkem Zpět ukáže totéž s odkazem na přihlášení webu (dřív 404). Null = nic nevíme.
 */
function signup_done_page(): ?array
{
    $done = $_SESSION['signup_done'] ?? null;
    if (!is_array($done) || empty($done['site'])) {
        return null;
    }
    $auto = empty($done['seen']);
    // Jednorázový odkaz se v relaci dál nedrží – platí jen pro první zobrazení.
    $_SESSION['signup_done'] = ['seen' => 1, 'go' => $done['site'] . '/prihlaseni'] + $done;
    return ['auto' => $auto] + ($auto ? $done : $_SESSION['signup_done']);
}
/** Kolikrát za 15 minut jde ze stránky „Web je založen“ poslat potvrzovací e-mail znovu (na web i na adresu návštěvníka). */
const SIGNUP_RESEND_MAX = 3;
/** Jde ze stránky „Web je založen“ poslat potvrzovací e-mail znovu? Jen dokud jsou údaje registrace v této relaci. */
function signup_done_can_resend(?array $done): bool
{
    return is_array($done) && !empty($done['slug']) && !empty($done['email']) && filter_var($done['email'], FILTER_VALIDATE_EMAIL) !== false;
}
/**
 * Pošle potvrzovací e-mail zakladateli znovu (tlačítko na /registrace/hotovo). Smí jen relace, která web právě založila
 * (údaje v $_SESSION['signup_done']), a jen na e-mail, který na webu na potvrzení čeká – cizí adresu ani cizí web nejde
 * zadat. Nejvýš SIGNUP_RESEND_MAX× za 15 minut (tabulka attempts, počítá se web i adresa návštěvníka).
 * Starý odkaz přestává platit, stejně jako u „Poslat odkaz znovu“ v administraci. Vrací [zpráva, typ hlášky].
 */
function signup_done_resend(): array
{
    $done = $_SESSION['signup_done'] ?? null;
    if (!signup_done_can_resend($done) || !($t = tenant_row((string) $done['slug']))) {
        return ['Odkaz už odsud poslat nejde. Přihlaste se na svém webu – v administraci je tlačítko „Poslat odkaz znovu“.', 'error'];
    }
    $slug = (string) $t['slug'];
    $pending = explode('|', (string) (tenant_settings($slug)['verify_pending'] ?? '') . '|');
    if ($pending[0] === '') {
        return ['E-mail už je potvrzený, web je veřejný.', 'ok'];
    }
    if (mb_strtolower($pending[1]) !== mb_strtolower((string) $done['email'])) {
        return ['Odkaz už odsud poslat nejde. Přihlaste se na svém webu – v administraci je tlačítko „Poslat odkaz znovu“.', 'error'];
    }
    $keys = ['overeni:' . $slug, 'overeni-ip:' . client_ip()];
    pq('DELETE FROM attempts WHERE ip LIKE ? AND at < ?', ['overeni%', time() - 900]);
    foreach ($keys as $key) {
        if ((int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ? AND at >= ?', [$key, time() - 900])->fetchColumn() >= SIGNUP_RESEND_MAX) {
            return ['E-mail jsme poslali už několikrát. Podívejte se prosím i do nevyžádané pošty a zkuste to znovu za 15 minut.', 'error'];
        }
    }
    foreach ($keys as $key) {
        pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    }
    $email = $pending[1];
    $token = signup_verify_token($slug, $email);
    $ok = platform_mail($email, 'Potvrďte e-mail – web ' . $t['name'], "Dobrý den,\n\npotvrďte prosím e-mail zakladatele webu " . $t['name'] . " na této adrese – teprve potom bude web veřejně vidět:\n" . tenant_url($t, '/overit-email/' . $token) . "\n\nDřívější odkaz pro potvrzení už neplatí.");
    platform_log('Registrace: potvrzovací e-mail znovu', $slug . ' · ' . $email . ($ok ? '' : ' · nepodařilo se odeslat'));
    return $ok ? ['Odkaz pro potvrzení jsme poslali znovu na ' . $email . '. Dřívější odkaz už neplatí.', 'ok'] : ['E-mail se nepodařilo odeslat. Zkuste to prosím za chvíli znovu.', 'error'];
}
function platform_log(string $action, string $detail = ''): void
{
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), $GLOBALS['SUPER']['email'] ?? '', client_ip(), $action, mb_substr($detail, 0, 500)]);
}
function platform_setup_code(): string
{
    $files = glob(ROOT_STORAGE . '/instalacni-kod-platformy-*.txt');
    if ($files) {
        return trim((string) file_get_contents($files[0]));
    }
    $code = strtoupper(bin2hex(random_bytes(6)));
    file_put_contents(ROOT_STORAGE . '/instalacni-kod-platformy-' . bin2hex(random_bytes(8)) . '.txt', $code . "\n");
    return $code;
}
/** Smaže složku společenství včetně obsahu (jen uvnitř storage/tenants). */
function tenant_delete_storage(string $slug): void
{
    tenant_facts_ready();
    pq('DELETE FROM tenant_facts WHERE slug = ?', [$slug]);
    $dir = realpath(tenant_storage($slug));
    $root = realpath(ROOT_STORAGE . '/tenants');
    if (!$dir || !$root || !str_starts_with($dir, $root . DIRECTORY_SEPARATOR)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}


// ---------- Nastavení služby, registrace a předplatné ----------

/* Veřejná stránka /smazani-udaju – návod ke smazání údajů. Její adresu chce Facebook v nastavení aplikace („Data deletion instructions URL“),
   proto tu přihlášení přes Facebook musí být popsané dřív, než se zapne. */
const PLATFORM_DELETION = <<<'TXT'
Postup platí pro weby domů i pro mobilní aplikaci **Společný WEB**: účet je stejný a v aplikaci najdete tatáž tlačítka.

## Smazání celého účtu na webu domu
Účet si smažete sami, hned a bez žádosti. Aplikaci k tomu nepotřebujete, stačí web Vašeho domu v prohlížeči:
1. Přihlaste se na web svého domu. Když heslo neznáte, na přihlašovací stránce klikněte na **Zapomněli jste heslo?** a nastavte si nové.
2. Otevřete **Můj účet** a odkaz **Moje údaje a soukromí**. Svoje údaje si tam můžete předem stáhnout.
3. V části **Zrušit můj účet** zadejte heslo, potvrďte, že účet nepůjde obnovit, a klikněte na **Zrušit můj účet a smazat údaje**.

Účet se smaže okamžitě a přijde Vám o tom potvrzení e-mailem. Vrátit to nejde. Účet platí vždy jen pro jeden dům; máte-li účty na webech více domů, smažte každý zvlášť.

**Smaže se:** účet s heslem, jménem, e-mailem a telefonem, zprávy se sousedy, rezervace, přiřazení k jednotce, propojení s účtem Google nebo Facebook, přihlášení otiskem nebo obličejem a zařízení pro upozornění.

**Zůstane:**
- příspěvky v diskuzi a nahlášené závady, ale bez propojení s Vaším účtem; příspěvky můžete předem sami smazat v diskuzi,
- hlasy včetně záznamu o jejich ověření a potvrzení účasti za jednotku; jsou podkladem zápisů ze shromáždění, které společenství musí uchovávat,
- údaje o vlastníkovi jednotky z katastru nemovitostí, podklady k jednotce (odečty, platby, vyúčtování), písemnosti a žádosti, které jste výboru poslali, a Vaše inzeráty bytu,
- záznamy o odeslaných e-mailech a zprávách a provozní záznamy webu kvůli bezpečnosti a doložení, že společenství vlastníky informovalo.

Ze záloh údaje zmizí s jejich pravidelnou obměnou. O výmaz toho, co zůstalo, můžete požádat výbor; vyhoví, pokud uchování neukládá zákon.

## Kdy účet sami smazat nemůžete
- **Jste jediný správce webu.** Web by zůstal bez správy. Nejdřív předejte správu někomu dalšímu, nebo zrušte celý web v části Předplatné.
- **Nedostanete se do účtu** ani přes zapomenuté heslo. Požádejte **výbor svého domu**: správce webu účet smaže v administraci (Uživatelé → účet → Smazat účet).

Údaje obyvatel webu domu spravuje společenství vlastníků (SVJ) – to je jejich správce, my jsme zpracovatel. Když výbor nereaguje, nebo nevíte, na koho se obrátit, napište nám na kontaktní e-mail uvedený nahoře. Uveďte dům a e-mail, kterým se přihlašujete. Žádost předáme společenství a dohlédneme na její vyřízení, nejpozději do 30 dnů.

## Zrušení přihlášení přes Google nebo Facebook bez smazání účtu
Když si účet Google nebo Facebook propojíte, web si uloží jen jeho identifikátor a e-mail, který služba poslala. Jméno z něj web dostane také, ale neukládá ho. Na Facebook web nic nepíše a nevidí tam Vaše přátele ani příspěvky. Přihlášení přes Facebook nabízejí jen weby, na kterých je zapnuté.

Propojení zrušíte sami:
1. Přihlaste se na web svého domu (nebo do partnerského portálu).
2. Otevřete **Můj účet** a sjeďte k části **Přihlášení přes další účty**.
3. U účtu Google nebo Facebook klikněte na **Zrušit propojení**. Uložený identifikátor i e-mail se tím z Vašeho účtu hned smažou; v provozních záznamech webu zůstane, že jste účet propojili.

## Účet partnera nebo správce služby
O smazání účtu pracovníka správcovské firmy nebo celého webu domu požádejte e-mailem na kontakt nahoře. Odpovíme do 30 dnů.

Podrobnosti o tom, jaké údaje zpracováváme a jak dlouho, najdete v zásadách ochrany osobních údajů.
TXT;

/** Od kdy platí znění zásad níže. Při každé změně textu nastavit na den nasazení do produkce. */
const PLATFORM_PRIVACY_FROM = '2027-01-02';
/** Stránka služby na Facebooku (patička a strukturovaná data); po změně adresy stačí upravit tady. */
const PLATFORM_FACEBOOK = 'https://www.facebook.com/profile.php?id=61598075504130';
const PLATFORM_PRIVACY = <<<'TXT'
## Kdo údaje zpracovává
Tyto zásady se týkají webu služby a jejích zákazníků. Správcem údajů je provozovatel služby uvedený v záhlaví této stránky.
U webů jednotlivých společenství je správcem údajů vždy dané společenství a provozovatel je jeho zpracovatelem; podmínky upravuje smlouva o zpracování osobních údajů.

## Jaké údaje ukládáme
- **Při založení webu:** název a adresu společenství, jméno a e-mail osoby, která web zakládá, čas souhlasu s podmínkami a IP adresu (kvůli ochraně před zneužitím registrace). Když při založení použijete hledání v ARES, pošleme do veřejného rejstříku ARES (Ministerstvo financí) jen to, co do hledání napíšete – IČO nebo část názvu společenství.
- **Když AI přečte papíry nebo doklady domu zdarma:** IČO společenství, počet přečtených stránek a dokladů a otisk e-mailu toho, kdo web založil, a IP adresy, ze které přišlo první čtení. Podle nich poznáme, že někdo nezakládá weby jen kvůli čtení zdarma. Samotný e-mail ani IP adresu k tomu neukládáme a bez tajného klíče služby je z otisku zjistit nejde.
- **Při platbě:** údaje na zálohové faktuře a faktuře, variabilní symbol a to, kdo platbu potvrdil.
- **Když nám napíšete nebo nahlásíte problém:** text hlášení, adresu stránky, typ prohlížeče, IP adresu (ochrana před zneužitím formuláře), případný snímek obrazovky a kontakt, který uvedete.
- **Když necháte kontakt v registraci („Ozvěte se mi“):** jméno, e-mail nebo telefon, dům a poznámku, které vyplníte – jen abychom se Vám ozvali. Důvod, proč v registraci nepokračujete, je anonymní.
- **Když odpovíte na náš dopis (stránka Váš názor):** Vaše odpovědi a dům a kontakt, pokud je vyplníte. Kontakt použijeme jen kvůli poděkování; novinky e-mailem posíláme jen s Vaším souhlasem, který můžete kdykoli odvolat.
- **Když Vám pošleme dopis s nabídkou webu:** název, adresu a IČO společenství a jméno a funkci předsedy nebo předsedkyně. Bereme je z veřejného rejstříku. Podle něj také ověřujeme, že oslovený v domě bydlí, abychom psali jen lidem, kterých se dům týká; adresu bydliště si neukládáme. Kdo stránku domu z dopisu otevřel, si nezapisujeme.
- **Návštěvnost:** bez cookies a bez skriptu v prohlížeči. Náš server počítá jen z toho, co mu prohlížeč při otevření stránky posílá sám. Ukládáme součty zobrazení stránek za den a záznam o návštěvě během jednoho dne: z jakého zdroje člověk přišel (například odkaz z letáku), kolik stránek a které si prohlédl a jak daleko došel v registraci. Návštěvy poznáme podle otisku, který se počítá z IP adresy a prohlížeče s náhodným klíčem; klíč se každý den vymění a starý se smaže. V den návštěvy je otisk osobní údaj, po smazání klíče už z něj nejde zjistit, kdo jste, ani spojit dva dny. IP adresu neukládáme. Záznamy o návštěvách mažeme po 90 dnech. Když si web založíte, poznamenáme si k němu, z jakého zdroje jste ten den přišli.
- **Zájem o připravované funkce:** e-mail, pokud ho zadáte, abychom Vám dali vědět, a IP adresu, abychom zájem od jednoho člověka nepočítali víckrát. U prokliků na detail funkce jen anonymní denní otisk (nelze z něj zjistit, kdo jste).
- **Přihlášení přes Google nebo Facebook:** když tuto možnost použijete, pošle nám služba identifikátor Vašeho účtu, jméno a e-mail. Slouží jen k přihlášení. Když si účet propojíte, uložíme k němu identifikátor a e-mail; e-mail zůstane i v provozních záznamech o přihlášení. Jméno neukládáme. Propojení kdykoli zrušíte v části Můj účet, postup je na stránce Jak smazat své údaje.
- **Naše stránka na Facebooku:** když nám tam napíšete nebo něco okomentujete, vidíme Váš veřejný profil a to, co jste napsali. Od Facebooku dostáváme i souhrnné statistiky návštěvnosti stránky, podle kterých nikoho nepoznáme.
- **Provozní záznamy:** přihlášení hlavních správců a úkony v konzoli, včetně vstupů podpory do webu společenství (kdo, kdy, za koho a proč).

## Mobilní aplikace Společný WEB
- Aplikace pro Android a iPhone otevírá web Vašeho domu. Údaje v něm (účet, jednotka, zprávy, závady a fotografie, hlasy, odečty, platby) spravuje Vaše společenství a popisují je zásady na webu domu.
- V telefonu si aplikace pamatuje jen názvy a adresy domů, které v ní otevřete. Když dům hledáte, pošle nám zadanou adresu nebo zkratku.
- Obraz ze čtečky QR kódu zpracuje telefon a nikam se neposílá. V aplikaci pro Android čtečku zajišťují Služby Google Play.
- Když zapnete upozornění, web domu si uloží označení Vašeho zařízení a upozornění doručí Google nebo Apple. U iPhonu může text upozornění technicky přečíst Apple.
- Aplikace neobsahuje reklamy ani sledování. Účet si smažete podle návodu na stránce Jak smazat své údaje.

## Které údaje potřebujeme
K založení webu potřebujeme název společenství, jméno a e-mail zakladatele, k placené edici údaje na fakturu. Bez nich web nezaložíme nebo doklad nevystavíme. Všechno ostatní je dobrovolné.

## K čemu údaje slouží
- **Založení a provoz webu, platby a podpora:** plnění smlouvy se společenstvím. U lidí, kteří za ně jednají, je to náš oprávněný zájem smlouvu s ním uzavřít a plnit (čl. 6 odst. 1 písm. f) GDPR).
- **Účetní a daňové doklady:** právní povinnost (písm. c)).
- **IP adresa při registraci, otisky u čtení zdarma a provozní záznamy:** oprávněný zájem chránit službu před zneužitím a doložit, kdo do ní vstoupil (písm. f)).
- **Návštěvnost:** oprávněný zájem vědět, kolik lidí web čte a odkud přišli (písm. f)).
- **Kontakt, který nám sami necháte** („Ozvěte se mi“, zájem o funkce, odpověď na dopis, novinky): Váš souhlas (písm. a)). Odvoláte ho kdykoli zprávou na kontakt v záhlaví.
- **Stránka na Facebooku:** oprávněný zájem představit službu a odpovídat na dotazy (písm. f)).
- **Dopis s nabídkou webu:** oprávněný zájem, popisujeme ho níže.

Proti zpracování z oprávněného zájmu můžete podat námitku. Údaje neprodáváme a k reklamě je nepoužíváme, s výjimkou dopisu s nabídkou webu popsaného níže.

## Komu údaje předáváme
- **Naši zpracovatelé:** poskytovatel serverů a služba pro odesílání e-mailů.
- **Česká pošta, s. p.:** dopisy s nabídkou webu pro nás tiskne a doručuje. Objednávku si ukládá podle svých podmínek a v tom za údaje odpovídá sama.
- **Google a Apple:** doručují upozornění do telefonu, když si je zapnete.
- **Google a Facebook (Meta Platforms Ireland Limited):** když se přes ně přihlásíte, dozvědí se, že se přihlašujete k naší službě. Nakládají s tím podle vlastních zásad jako samostatní správci. Bez Vašeho klepnutí na tlačítko se jim nepošle nic.
- **Facebook při návštěvě naší stránky:** na webu je jen obyčejný odkaz, Facebook se z něj nic nedozví, dokud na něj neklepnete. Na samotné stránce zpracovává údaje Meta podle svých zásad. Za statistiky návštěvnosti stránky odpovídáme společně s Meta Platforms Ireland Limited; svá práva k nim můžete uplatnit u ní i u nás.
- **Úřady,** když nám to ukládá zákon.

Údaje z webů společenství a z funkcí s umělou inteligencí zpracováváme pro dané společenství. Komu je předáváme, včetně předání mimo Evropskou unii, popisuje smlouva o zpracování osobních údajů. Umělou inteligenci (služba Claude společnosti Anthropic) lze v nastavení webu vypnout.

## Dopis s nabídkou webu
Výbor oslovujeme papírovým dopisem na adresu společenství. Právním důvodem je oprávněný zájem nabídnout službu těm, komu je určená (čl. 6 odst. 1 písm. f) GDPR). Jméno, funkci a adresu předáme České poště, která dopis vytiskne a doručí; objednávku si může podle svých podmínek uložit až na 10 let.
**Proti tomu můžete kdykoli podat námitku**, nemusíte ji zdůvodňovat a stačí napsat na kontakt v záhlaví. Údaje pak k nabídkám přestaneme používat a další dopis nepošleme; necháme si jen poznámku, koho neoslovovat (čl. 21 GDPR).

## Jak dlouho
- Údaje z dopisů s nabídkou webu 12 měsíců, nebo dokud nepodáte námitku.
- Údaje webu společenství do jeho zrušení; nepoužívaný web v edici Zdarma mažeme po lhůtě uvedené v obchodních podmínkách, vždy s upozorněním předem. Web lze kdykoli zrušit v administraci.
- Faktury po dobu, kterou ukládají účetní a daňové předpisy.
- Otisk IP adresy u čtení zdarma 30 dní, otisk e-mailu 1 rok. IČO s počtem přečtených stránek a dokladů zůstává i po zrušení webu, čtení zdarma má každé společenství jen jednou.
- E-maily zájemců o připravované funkce do spuštění funkce, nebo dokud nepožádáte o výmaz.
- Kontakt z registrace („Ozvěte se mi“) po dobu domluvy o webu, nejdéle 2 roky, nebo dokud nepožádáte o výmaz.
- Odpovědi na náš dopis 2 roky, nebo dokud nepožádáte o výmaz.
- Novinky e-mailem posíláme, dokud souhlas neodvoláte.
- Zprávy a komentáře na naší stránce na Facebooku, dokud je nesmažete Vy nebo my; na požádání je smažeme.
- IP adresa a čas souhlasu z registrace do zrušení webu, abychom doložili, kdo podmínky přijal.
- Hlášení problémů a provozní záznamy po dobu provozu služby: podle hlášení poznáme vracející se chybu, záznamy dokládají, kdo do webů vstoupil a proč. Hlášení na žádost smažeme dřív.
- Označení zařízení pro upozornění, dokud upozornění nevypnete nebo dokud zařízení neodpovídá.

## Cookies
Používáme jen nezbytné cookies: přihlášení, průběh registrace, zvolený světlý nebo tmavý vzhled a v telefonu s Androidem označení, že web otevřela naše aplikace. Žádné reklamní ani sledovací cookies třetích stran, proto nezobrazujeme cookie lištu.

## Vaše práva
Máte právo na přístup ke svým údajům, jejich opravu, výmaz, omezení zpracování, přenositelnost a právo vznést námitku. Souhlas můžete kdykoli odvolat. Napište nám na kontakt uvedený v záhlaví; odpovíme do jednoho měsíce. Stížnost můžete podat u Úřadu pro ochranu osobních údajů (www.uoou.cz).
Správce webu společenství si může v každé edici data svého webu stáhnout (Záloha) a celý web kdykoli zrušit (Předplatné → Zrušit web). Každý uživatel si své vlastní údaje stáhne v kterékoli edici.
TXT;
const PLATFORM_TERMS = <<<'TXT'

## 1. Úvodní ustanovení
Tyto podmínky upravují poskytování služby, která společenstvím vlastníků jednotek a bytovým družstvům (dále „zákazník“) umožňuje provozovat vlastní web s částí pro obyvatele domu a s administrací. Poskytovatelem je provozovatel uvedený v záhlaví této stránky.
Služba je určena právnickým osobám. Zákazník není spotřebitelem a ustanovení o ochraně spotřebitele (včetně práva odstoupit od smlouvy do 14 dnů) se na smlouvu nepoužijí.
Smlouva vzniká dokončením registrace, při které osoba jednající za zákazníka potvrdí souhlas s těmito podmínkami. Tato osoba prohlašuje, že je členem statutárního orgánu zákazníka nebo je jím k založení webu pověřena. Poskytovatel může požádat o doložení tohoto oprávnění.
Poskytovatel se zákazníkem komunikuje elektronicky – e-mailem na adresy správců webu a oznámeními v administraci.

## 2. Edice, doplňky a cena
Služba se poskytuje v edicích uvedených v ceníku na webu poskytovatele. Edice Zdarma je bezplatná a časově neomezená; má limity uvedené v ceníku a web v ní může obsahovat odkaz na službu.
Funkce vyšších edic si zákazník může jednou na dobu uvedenou v administraci bezplatně vyzkoušet. Zkoušením nevzniká povinnost placenou edici objednat.
Placená edice se objednává v administraci na jeden rok. K edici lze objednat doplňky na rok (například úložiště navíc) a jednorázové služby. Rozsah a cenu každé z nich uvádí ceník a objednávka. Kredit služeb (1 kredit = 1 Kč bez DPH) se kupuje předem. Použití AI není v ceně žádné edice: každé použití se platí z kreditu služeb podle zvoleného modelu a délky textu, nejméně částkou za jedno použití uvedenou v ceníku. Z kreditu služeb se platí i další služby podle spotřeby, které uvádí ceník. Kredit nepropadá, nevrací se a nelze jej vyplatit v penězích.
Ceny jsou uvedeny bez daně z přidané hodnoty; je-li poskytovatel jejím plátcem, připočte ji v zákonné výši. Platí se předem bankovním převodem na základě zálohové faktury (výzvy k platbě) se splatností na ní uvedenou. Po připsání platby vystaví poskytovatel fakturu – daňový doklad a zpřístupní ji v administraci. Placená edice nebo doplněk se zapne po připsání platby.
Kredit získaný za doporučení služby se odečte od ceny další roční edice. Nelze ho vyplatit v penězích ani převést na jiného zákazníka.

## 3. Prodloužení, konec placené edice a nepoužívané weby
Předplatné se prodlužuje automaticky: před koncem období poskytovatel vystaví zálohovou fakturu na další rok a zákazníka na to upozorní e-mailem. Nic se nestrhává automaticky. Automatické prodlužování lze kdykoli vypnout v administraci; neuhrazením další zálohové faktury zákazníkovi nevzniká dluh.
Není-li placená edice po skončení zaplaceného období prodloužena, běží ještě po lhůtu uvedenou v administraci a poté web přejde na edici Zdarma. Web se nepozastavuje a data se nemažou; funkce, které edice Zdarma neobsahuje, zůstávají jen pro čtení a nad její limity nelze přidávat nové záznamy.
Web v edici Zdarma, na který se po dobu uvedenou na webu poskytovatele nikdo nepřihlásil, může poskytovatel smazat včetně všech dat. Na chystané smazání předem upozorní e-mailem osobu, která web založila; přihlášení na web lhůtu ruší.
Ceny a limity může poskytovatel změnit s účinností od dalšího období; změnu oznámí nejméně 30 dní předem. Na již zaplacené období se změna ceny nevztahuje.

## 4. Práva a povinnosti zákazníka
Zákazník odpovídá za obsah, který na web vloží on nebo jeho uživatelé, a za to, že má k uveřejnění a ke zpracování údajů právní důvod.
Zákazník určuje, kdo je správcem jeho webu, a odpovídá za jejich jednání. Chrání přístupové údaje správců a bez zbytečného odkladu oznámí poskytovateli podezření na jejich zneužití. Udržuje aktuální kontaktní e-mail a fakturační údaje.
Službu není dovoleno používat k rozesílání nevyžádaných nebo obchodních sdělení, k šíření protiprávního obsahu, k účelům nesouvisejícím se správou domu ani způsobem, který ohrožuje její provoz nebo jiné zákazníky.
Obsah, který je zjevně protiprávní, může poskytovatel znepřístupnit; zákazníka o tom bez odkladu informuje. Poskytovatel nemá povinnost obsah vkládaný zákazníkem sledovat.

## 5. Práva a povinnosti poskytovatele
Poskytovatel zajišťuje provoz služby, její zabezpečení a pravidelné zálohování. Cílová dostupnost placených edic (Standard a Premium) je 99,5 % v kalendářním měsíci (nejvýše asi 3,6 hodiny výpadku); nezapočítávají se ohlášená servisní okna a výpadky mimo vliv poskytovatele (připojení k internetu, doručování e-mailů, služby třetích stran, vyšší moc). Jde o cíl, ne o smluvně zaručenou dostupnost s náhradou. Edice Zdarma se poskytuje bez cíle i záruky dostupnosti. Běžné úpravy se nasazují bez výpadku; větší změny se provádějí v servisním okně (úterý nebo čtvrtek 21–23 h), které poskytovatel oznámí v administraci nejméně 24 hodin předem. Přehled změn služby je na stránce Novinky.
Zálohy slouží k obnově služby po havárii. Zákazníkovi v každé edici poskytovatel umožňuje stáhnout si vlastní úplnou zálohu dat a doporučuje to dělat pravidelně.
Poskytovatel do obsahu webu zákazníka nenahlíží, ledaže o to zákazník požádá při řešení podpory nebo to vyžaduje odstranění závady či plnění právní povinnosti. Dělá to v režimu podpory: do webu vstoupí za některého z jeho uživatelů **pouze pro čtení** – nemůže v něm nic změnit, odeslat ani smazat a soukromé zprávy mezi uživateli nevidí. Každý takový vstup se s důvodem a časem zapíše do záznamů webu, kde ho správce společenství vidí.
Na žádost uživatele může poskytovatel poslat odkaz pro nastavení nového hesla nebo vypnout dvoufázové ověření; hesla uživatelů nezná a nemůže je zobrazit.
Poskytovatel může službu měnit a rozšiřovat. Podstatné omezení funkcí zaplacené edice oznámí nejméně 30 dní předem.
Funkce označené jako připravované jsou jen informací o záměru; poskytovatel se nezavazuje je zavést.

## 6. Pomocník s umělou inteligencí
Některé funkce (návrhy textů, zápis ze shromáždění z poznámek nebo přepisu) využívají službu umělé inteligence třetí strany. Text, který do nich uživatel vloží, se k vytvoření návrhu odešle tomuto poskytovateli; jeho servery mohou být mimo Evropskou unii. Funkci lze v nastavení webu vypnout.
Výstup je návrh, který musí člověk před použitím zkontrolovat. Poskytovatel neodpovídá za jeho věcnou ani právní správnost.

## 7. Reklamace
Vadu služby zákazník oznámí bez zbytečného odkladu formulářem „Podpora webu“ nebo e-mailem na kontaktní adresu poskytovatele a popíše, v čem spočívá. Poskytovatel se k reklamaci vyjádří do 10 pracovních dnů. Na hlášení z formuláře „Podpora webu“ poskytovatel odpovídá zpravidla do 24 hodin; v edici Premium (přednostní podpora) je cílová doba první odpovědi 4 hodiny u hlášení podaných denně mezi 8. a 20. hodinou, u později podaných do 9 hodin následujícího dne. Jde o cíl, ne o smluvně zaručenou lhůtu s náhradou.
Je-li reklamace oprávněná a vada podstatně omezila užívání placené edice, má zákazník právo na přiměřenou slevu, případně na prodloužení zaplaceného období o dobu, po kterou vada trvala.

## 8. Odpovědnost
Služba je poskytována v podobě, v jaké je popsána na webu poskytovatele. Poskytovatel neodpovídá za škodu způsobenou obsahem vloženým zákazníkem, nesprávným použitím služby, vyzrazením přístupových údajů na straně zákazníka ani výpadky mimo jeho vliv (připojení k internetu, doručování e-mailů, služby třetích stran, vyšší moc).
Služba není právní, účetní ani daňovou radou. Vzory dokumentů a výpočty (například usnášeníschopnost nebo výsledky hlasování) jsou pomůckou; za jejich použití v souladu se stanovami a zákonem odpovídá zákazník.
Odpovědnost poskytovatele za škodu je omezena částkou, kterou zákazník za službu zaplatil za posledních 12 měsíců. Omezení se neuplatní u škody způsobené úmyslně nebo z hrubé nedbalosti ani tam, kde to zákon nepřipouští.

## 9. Ukončení
Zákazník může službu kdykoli přestat používat; placená edice skončí uplynutím zaplaceného období, není-li uhrazeno další. Zaplacená cena se při ukončení ze strany zákazníka nevrací.
Správce zákazníka může v administraci požádat o zrušení celého webu. Web se po ochranné lhůtě uvedené v administraci smaže včetně všech dat; do té doby lze žádost vzít zpět. Před zrušením si zákazník v placené edici může stáhnout úplnou zálohu dat.
Poskytovatel může smlouvu vypovědět, porušuje-li zákazník tyto podmínky závažně nebo opakovaně a nezjedná nápravu ani po upozornění. Poměrnou část předplatného za nevyužité období v takovém případě nevrací jen tehdy, bylo-li porušení úmyslné.
Ukončí-li poskytovatel provoz služby, oznámí to nejméně 3 měsíce předem, umožní zákazníkům stáhnout jejich data a vrátí poměrnou část předplatného za nevyužité období.

## 10. Osobní údaje
Při provozu webu zpracovává poskytovatel osobní údaje obyvatel domu jako zpracovatel pro zákazníka, který je jejich správcem. Podmínky upravuje Smlouva o zpracování osobních údajů, která je součástí těchto podmínek.
Údaje o zákazníkovi a osobách, které za něj jednají (registrace, fakturace, podpora), zpracovává poskytovatel jako správce podle Zásad ochrany osobních údajů zveřejněných na webu služby.

## 11. Závěrečná ustanovení
Právní vztahy se řídí českým právem, zejména občanským zákoníkem. Spory rozhodují české soudy příslušné podle sídla poskytovatele.
Poskytovatel může podmínky změnit; změnu oznámí správcům zákazníka nejméně 30 dní předem. Zákazník ji může odmítnout ukončením služby ke dni účinnosti změny; poskytovatel mu pak vrátí poměrnou část předplatného za nevyužité období.
Je-li některé ustanovení neplatné, ostatní zůstávají v platnosti.
TXT;
const PLATFORM_DPA = <<<'TXT'
## 1. Strany a předmět
Správcem osobních údajů je společenství vlastníků nebo družstvo, které si založilo web (dále „správce“). Zpracovatelem je provozovatel služby uvedený v záhlaví této stránky (dále „zpracovatel“).
Tato smlouva podle čl. 28 nařízení (EU) 2016/679 (GDPR) upravuje zpracování osobních údajů, které správce nebo jeho uživatelé do služby vloží. Je uzavřena elektronicky přijetím obchodních podmínek a trvá po dobu poskytování služby.

## 2. Rozsah zpracování
**Účel:** provoz webu společenství, komunikace s vlastníky a obyvateli, organizace shromáždění a hlasování, evidence jednotek a správa domu.
**Subjekty údajů:** vlastníci jednotek, členové jejich domácností, nájemníci, členové výboru a kontrolní komise, kontaktní osoby a pracovníci dodavatelů.
**Kategorie údajů:** jméno a příjmení, e-mail, telefon, adresa, označení jednotky a spoluvlastnický podíl, funkce v orgánech společenství, údaje o účasti a hlasování, předepsané zálohy a stav plateb na jednotku včetně variabilního symbolu, odečty měřidel, evidence klíčů a rezervací, obsah vložených zpráv, hlášení, příloh a dokumentů, technické údaje o přihlášení (čas, IP adresa); u vlastníků, u kterých správce zapne hlídání insolvence nebo lustraci exekucí, také datum narození; evidence oprav, pojistných událostí, přijatých faktur a smluv s dodavateli; účast a hlasování na schůzích výboru; potvrzení úklidu a údržby od dodavatelů (čas, poznámka, fotografie, zkrácená IP adresa).
**Zvláštní kategorie údajů** (například údaje o zdravotním stavu) služba nevyžaduje a správce je do ní nevkládá.
Zpracovatel údaje nepoužívá k vlastním účelům, k marketingu ani k profilování.
**Doba:** po dobu trvání smlouvy o poskytování služby a nejdéle 6 měsíců po jejím skončení.

## 3. Povinnosti zpracovatele
Zpracovatel zpracovává údaje jen na základě doložených pokynů správce, kterými jsou tato smlouva a nastavení provedená správcem ve službě.
Zajišťuje, že osoby s přístupem k údajům jsou vázány mlčenlivostí.
Do webu správce vstupuje jen při řešení podpory, odstraňování závad nebo plnění právní povinnosti, a to v režimu pouze pro čtení; každý vstup se zapisuje do záznamů webu, které má správce k dispozici.
Přijal technická a organizační opatření: šifrovaný přenos, hesla ukládaná jen jako otisk, možnost dvoufázového ověření, oddělená databáze každého společenství, řízení přístupů, neměnné záznamy o činnosti správců a pravidelné zálohy.
Je správci nápomocen při vyřizování žádostí subjektů údajů (služba umožňuje výpis i výmaz údajů uživatele) a při plnění povinností podle čl. 32–36 GDPR.
Porušení zabezpečení osobních údajů oznámí správci bez zbytečného odkladu, nejpozději do 48 hodin poté, co se o něm dozví, a sdělí mu, co je mu o rozsahu a následcích známo.
Na žádost poskytne správci informace potřebné k doložení splnění povinností a umožní audit v přiměřeném rozsahu, nejvýše jednou ročně a po předchozí domluvě.

## 4. Další zpracovatelé
Správce souhlasí se zapojením dalších zpracovatelů v rozsahu nezbytném pro provoz služby: poskytovatele serverů a služby pro odesílání e-mailů; u funkcí s umělou inteligencí také poskytovatele AI služby Anthropic (Claude). AI se předává jen obsah nezbytný pro funkci, kterou uživatel nebo správce spustí: text zadaný do AI pomocníka, poznámky nebo text zápisu, text nahraného dokumentu, z něhož má AI navrhnout údaje, text aktuality či oznámení k překladu do jazykových verzí webu, a u AI asistenta dotaz s vybranými úryvky podkladů domu a s údaji, které by tazatel na webu sám viděl (např. termíny, stav jeho hlášení, odečty a předpis jeho jednotky); údaje jiných jednotek se asistentovi nepředávají. Podle smluvních podmínek poskytovatele se obsah předaný přes jeho rozhraní nepoužívá k trénování modelů. Pokud správce zapne příslušnou funkci, zapojí se také brána pro odesílání SMS a při odeslání papírového dopisu Česká pošta, s. p. (služba DopisOnline), které se předá jméno a adresa adresáta a obsah dopisu; dotazy do veřejných rejstříků (insolvenční rejstřík, katastr nemovitostí, Centrální evidence exekucí) a přihlášení přes Google, Microsoft, Apple nebo Facebook probíhají u jejich provozovatelů jako samostatných správců. Upozornění do telefonu doručují push služby prohlížečů (Apple, Google, Mozilla, Microsoft) v zašifrované podobě, kterou nemohou přečíst. Zpracovatel je zaváže ke stejné ochraně údajů. O zamýšlené změně informuje správce nejméně 30 dní předem; správce může vznést námitku a při nesouhlasu službu ukončit.
Údaje jsou uloženy na serverech v Evropské unii.
Servery poskytovatele AI mohou být mimo Evropskou unii; předání se řídí standardními smluvními doložkami nebo jiným nástrojem podle kapitoly V GDPR. Správce může v nastavení webu vypnout AI celou i jednotlivé funkce a odpovídá za to, jaké údaje do AI jeho uživatelé vkládají.

## 5. Skončení zpracování
Po skončení služby zpracovatel umožní správci stáhnout zálohu dat a poté údaje smaže, nejpozději do 6 měsíců, ledaže právní předpis ukládá jejich další uchování. Ze záloh údaje zmizí s jejich pravidelnou obměnou.
TXT;
const PLATFORM_DEFAULTS = [
    'service_name' => 'Web pro SVJ', 'signup_open' => '1', 'demo_auto' => '1', 'delete_days' => '365', 'price_domain' => '999', 'domain_dns' => '', 'ai_model' => '', 'hosting_note' => '', 'grace_days' => '14',
    'period' => 'year', 'referral_reward' => '300', 'referral_welcome' => '300', 'referral_welcome_premium' => '300', 'storage_pack_mb' => '500', 'price_storage' => '290', 'ai_price_in' => '92', 'ai_price_out' => '460', 'ai_price_in_sonnet' => '46', 'ai_price_out_sonnet' => '230', 'ai_price_in_haiku' => '2.3', 'ai_price_out_haiku' => '11.5', 'ai_markup' => '3', 'ai_min_charge' => '0.2', 'ai_off' => '0', 'ai_op_cap' => '500', 'demo_refresh_days' => '7', 'price_migration' => '900', 'price_standard' => '990', 'price_premium' => '1990',
    'lim_free_admins' => '2', 'lim_free_users' => '100', 'lim_free_mails' => '150', 'lim_free_storage' => '50', 'lim_free_ai' => '0', 'lim_free_polls' => '3',
    'lim_standard_admins' => '3', 'lim_standard_users' => '200', 'lim_standard_mails' => '500', 'lim_standard_storage' => '100', 'lim_standard_ai' => '15', 'lim_standard_polls' => '6',
    'lim_premium_admins' => '0', 'lim_premium_users' => '0', 'lim_premium_mails' => '0', 'lim_premium_storage' => '500', 'lim_premium_ai' => '100', 'lim_premium_polls' => '0',
    'account' => '', 'recipient' => '', 'contact_email' => '', 'reports_mail' => 'stale', 'mail_from' => '',
    'op_name' => '', 'op_ico' => '', 'op_dic' => '', 'op_address' => '', 'op_register' => '', 'op_phone' => '',
    'invoice_note' => 'Dodavatel není plátcem DPH.', 'invoice_due_days' => '14', 'vat_payer' => '0', 'vat_rate' => '21', 'legal_checked' => '0',
    'terms' => PLATFORM_TERMS, 'dpa' => PLATFORM_DPA,
    'partner_discounts' => "5:10\n20:15\n50:20",
    'signup_daily_cap' => '30', 'google_verification' => '', 'seznam_verification' => '', 'bing_verification' => '', 'status_monitor_url' => '',
    'price_flat_units' => '50', 'price_unit_standard' => '20', 'price_unit_premium' => '40', 'free_max_units' => '0', 'price_vote' => '0', 'compare_on' => '0',
    'sales_goal' => '5', 'sales_deadline' => '2027-05-31', 'founding_on' => '0', 'founding_slots' => '10', 'about_name' => '', 'about_role' => '', 'about_story' => '', 'twa_package' => '', 'twa_sha256' => '', 'ios_app_id' => '', 'app_play_url' => '', 'app_store_url' => '',
    'pricelist' => "Provoz webu a zálohy | v ceně\nPodpora e-mailem | v ceně\nÚpravy webu na míru | 900 Kč / hod\nŠkolení výboru (online, 1 hodina) | 900 Kč",
];
const PAYMENT_STATUS = ['pending' => 'čeká na platbu', 'claimed' => 'nahlášeno jako zaplacené', 'paid' => 'zaplaceno', 'cancelled' => 'zrušeno', 'storno' => 'stornováno'];

function pset(string $key): string
{
    static $cache = null;
    if ($cache === null || $key === '__reset') {
        $cache = array_column(pq('SELECT key, value FROM platform_settings')->fetchAll(), 'value', 'key');
    }
    // Smlouva uložená beze změny ve starším výchozím znění se zobrazuje v aktuálním (12/2026: AI funkce a nové kategorie údajů).
    if ($key === 'dpa' && isset($cache['dpa']) && in_array(md5($cache['dpa']), PLATFORM_DPA_OLD, true)) {
        return PLATFORM_DPA;
    }
    return $cache[$key] ?? (PLATFORM_DEFAULTS[$key] ?? '');
}
/** Otisky dřívějších výchozích znění smlouvy o zpracování (správce je neupravil – nahradí je aktuální znění). */
const PLATFORM_DPA_OLD = ['3b96962c08305e373a0a3c5126857fdd', 'fb7df2d030f683a97bb9bd4158059f07', '89171e04c4b5e1c226b9812354eed3d4'];   // druhá: s PSD2, třetí: bez České pošty (obě do 12/2026)
function pset_save(string $key, string $value): void
{
    pq('INSERT INTO platform_settings (key, value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
    pset('__reset');
}
function pset_int(string $key, int $min, int $max): int
{
    $v = pset($key);
    return ctype_digit($v) ? max($min, min($max, (int) $v)) : (int) PLATFORM_DEFAULTS[$key];
}
function platform_url(string $path = '/'): string
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $port = preg_match('/:(\d+)$/', (string) ($_SERVER['HTTP_HOST'] ?? ''), $m) ? ':' . $m[1] : '';
    return ($https ? 'https' : 'http') . '://' . platform_domain() . $port . $path;
}
/** E-mail jménem provozovatele služby (registrace, předplatné). Bez nastaveného odesílatele se neposílá nic. */
function platform_mail(string $to, string $subject, string $text, ?string $replyTo = null): bool
{
    // Odpovědi na e-maily služby chodí na kontaktní adresu provozovatele, ne do schránky odesílatele
    // (u odpovědí na hlášení na schránku pro odpovědi, je-li zapnutá – app/ext/inbound_lib.php).
    return send_mail($to, $subject, $text . "\n\n" . pset('service_name') . "\n" . platform_url() . "\n", null, pset('mail_from'), pset('service_name'),
        $replyTo ?? (filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : pset('mail_from')));
}
function ascii_text(string $s): string
{
    static $map = ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
        'ä' => 'a', 'ľ' => 'l', 'ĺ' => 'l', 'ô' => 'o', 'ŕ' => 'r', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', '–' => '-', '—' => '-'];
    return preg_replace('/[^\x20-\x7E]/', '', strtr(mb_strtolower($s), $map));
}
function slugify(string $s): string
{
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', ascii_text($s)), '-');
    $s = preg_replace('/^(svj|spolecenstvi-vlastniku(-jednotek)?)-(?=.{2})/', '', $s);
    return trim(substr($s, 0, 30), '-');
}
function slug_problem(string $slug): ?string
{
    if (!preg_match('/^[a-z0-9][a-z0-9-]{1,38}$/', $slug) || str_ends_with($slug, '-')) {
        return 'Adresa smí obsahovat jen malá písmena bez diakritiky, číslice a pomlčku (2–39 znaků).';
    }
    if (in_array($slug, RESERVED_SLUGS, true) || in_array($slug, PLATFORM_PATHS, true) || in_array($slug, ['sprava', 'registrace', 'cenik', 'podpora', 'help', 'demo', 'test', 'app', 'blog', 'ns1', 'ns2', 'mx', 'pop', 'imap', 'webmail'], true)) {
        return 'Tato adresa je vyhrazená, zvolte prosím jinou.';
    }
    return tenant_row($slug) ? 'Tato adresa už je obsazená, zvolte prosím jinou.' : null;
}
/** Registrace: u obsazené adresy navíc napoví, že dům už možná web má (adresu si lidé pletou s přihlášením). */
function signup_slug_problem(string $slug): ?string
{
    $problem = slug_problem($slug);
    return $problem !== null && tenant_row($slug) ? $problem . ' Možná už Váš dům web má – podívejte se na ' . tenant_address($slug) . ' a o přístup požádejte výbor.' : $problem;
}
function tenant_create(array $t): void
{
    $t += ['accent' => '', 'tagline' => 'Společenství vlastníků jednotek', 'full' => '', 'address' => '', 'unit_prefix' => '', 'entrances' => 'A', 'look' => 'les', 'lang' => 'cs', 'custom_domain' => '',
        'seed' => '', 'note' => '', 'active' => 1, 'billing' => 0, 'trial_ends' => '', 'paid_until' => '', 'owner_name' => '', 'owner_email' => '', 'demo' => 0, 'terms_at' => '', 'style' => 'klasik', 'obor' => ''];
    if ($t['full'] === '') {
        $t['full'] = $t['name'];
    }
    pq('INSERT INTO tenants (slug, name, title, accent, tagline, "full", address, unit_prefix, entrances, look, lang, custom_domain, seed, note, active, created_at, billing, trial_ends, paid_until, owner_name, owner_email, demo, terms_at, style, obor) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$t['slug'], $t['name'], $t['title'], $t['accent'], $t['tagline'], $t['full'], $t['address'], $t['unit_prefix'], $t['entrances'], $t['look'], $t['lang'], $t['custom_domain'], $t['seed'], $t['note'], $t['active'],
            date('Y-m-d H:i:s'), $t['billing'], $t['trial_ends'], $t['paid_until'], $t['owner_name'], $t['owner_email'], $t['demo'], $t['terms_at'], $t['style'], $t['obor']]);
    tenant_pdo($t['slug']);   // založí databázi a naplní ji výchozím obsahem
}

/**
 * Stav předplatného: free (bez placení, domluveno s provozovatelem), basic (edice Zdarma), trial (dříve založený web ve zkušební době),
 * paid, grace (po splatnosti – placená edice ještě běží). Web se nikdy nepozastavuje: po lhůtě po splatnosti přejde na edici Zdarma.
 * 'until' je poslední den, do kdy je placená edice kryta, 'days' počet dní do tohoto dne (záporné = po splatnosti).
 */
function billing_state(?array $t): array
{
    if (!$t || empty($t['billing'])) {
        // Ukázka: edice podle přepínače v ukázce.
        return ['mode' => 'free', 'until' => '', 'days' => 0, 'edition' => !empty($t['demo']) ? tenant_edition($t) : 'premium'];
    }
    $today = date('Y-m-d');
    $paid = (string) $t['paid_until'];
    $until = max($paid, (string) $t['trial_ends']);
    $edition = tenant_edition($t);
    if ($until === '') {
        return ['mode' => 'basic', 'until' => '', 'days' => 0, 'edition' => 'free'];
    }
    $days = (int) round((strtotime($until) - strtotime($today)) / 86400);
    if ($days >= 0) {
        return ['mode' => $paid !== '' && $paid >= $today ? 'paid' : 'trial', 'until' => $until, 'days' => $days, 'edition' => $edition];
    }
    return ['mode' => $edition !== 'free' ? 'grace' : 'basic', 'until' => $until, 'days' => $days, 'edition' => $edition];
}
/**
 * Hlavní správce nastaví předplatné ručně (dar, sleva, platba mimo systém, oprava): edice a den, do kdy platí.
 * 'free' předplatné ukončí (web přejde na edici Zdarma), 'unlimited' vypne placení úplně.
 */
function billing_set(array $t, string $edition, string $until): bool
{
    if ($edition === 'unlimited') {
        pq("UPDATE tenants SET billing = 0, reminded = '' WHERE slug = ?", [$t['slug']]);
        return true;
    }
    if ($edition === 'free') {
        pq("UPDATE tenants SET billing = 1, paid_until = '', trial_ends = '', plan = '', reminded = '' WHERE slug = ?", [$t['slug']]);
        return true;
    }
    if (!in_array($edition, ['standard', 'premium'], true) || !valid_date($until)) {
        return false;
    }
    // Ruční nastavení platí přesně: běžící zkouška edice se ukončí, jinak by její pozdější konec přebil zadané datum
    // (billing_state bere pozdější z obou dat). trial_used zůstává, takže zkoušku nejde spustit znovu.
    pq("UPDATE tenants SET billing = 1, paid_until = ?, plan = ?, trial_ends = '', reminded = '' WHERE slug = ?", [$until, $edition, $t['slug']]);
    return true;
}
/** Hlavní správce zapne nebo prodlouží zkoušku funkce (i opakovaně), případně ji ukončí. */
function trial_set(string $slug, string $feature, string $ends): void
{
    if (!isset(PLAN_FEATURES[$feature])) {
        return;
    }
    if ($ends === '') {
        pq('UPDATE feature_trials SET ends = ? WHERE tenant = ? AND feature = ?', [date('Y-m-d', strtotime('-1 day')), $slug, $feature]);
        return;
    }
    if (pq('SELECT 1 FROM feature_trials WHERE tenant = ? AND feature = ?', [$slug, $feature])->fetchColumn()) {
        pq("UPDATE feature_trials SET ends = ?, warned = '' WHERE tenant = ? AND feature = ?", [$ends, $slug, $feature]);
    } else {
        pq('INSERT INTO feature_trials (tenant, feature, started, ends) VALUES (?,?,?,?)', [$slug, $feature, date('Y-m-d'), $ends]);
    }
}
/** Otevřená výzva k platbě za edici (nejvýše jedna na společenství), nebo null. */
/** Platí dům předplatné přes správcovskou firmu (společná faktura partnera)? Pak mu web vlastní fakturu nevystavuje. */
function billing_by_partner(array $t): bool
{
    return (int) ($t['partner_billing'] ?? 0) === 1 && ($t['partner_status'] ?? '') === 'active';
}
/**
 * Prodlužuje se předplatné samo (faktura na další rok 14 dní před koncem)? Vrací ['on' => bool, 'text' => proč]
 * pro konzoli – stejné podmínky jako denní úloha v daily_billing().
 */
function billing_renewal(array $t): array
{
    $s = billing_state($t);
    $off = fn(string $why) => ['on' => false, 'text' => $why];
    if (empty($t['billing'])) {
        return $off('neprodlužuje se: není zaškrtnuto „Web je placený“');
    }
    if (!empty($t['demo'])) {
        return $off('ukázka');
    }
    if (billing_by_partner($t)) {
        return $off('platí správcovská firma společnou fakturou');
    }
    if (($t['paid_until'] ?? '') === '' || !in_array($s['mode'], ['paid', 'grace'], true)) {
        return $off('nic k prodloužení: není zaplacená edice');
    }
    if (empty($t['active'])) {
        return $off('neprodlužuje se: web je pozastavený');
    }
    if (trim((string) ($t['owner_email'] ?? '')) === '') {
        return $off('neprodlužuje se: chybí e-mail pro platby');
    }
    if (empty($t['auto_renew'])) {
        return $off('neprodlužuje se: výbor prodlužování vypnul');
    }
    return ['on' => true, 'text' => billing_open($t) ? 'prodlužuje se: faktura na další rok je připravená' : 'prodlužuje se: faktura vznikne 14 dní před ' . cz_date($s['until'])];
}
function billing_open(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'service' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}
/**
 * Kolik Kč zbývá z už zaplacené nižší edice: při přechodu na vyšší se nevyčerpaná část odečte od ceny.
 * Počítá se z poslední přijaté platby za edici a ze zbývajících dnů zaplaceného období.
 */
function billing_credit(array $t, string $edition): int
{
    $now = tenant_edition($t);
    if ($t['paid_until'] === '' || $t['paid_until'] < date('Y-m-d') || !isset(EDITION_RANK[$edition]) || EDITION_RANK[$edition] <= EDITION_RANK[$now]) {
        return 0;
    }
    $p = pq("SELECT amount, period_from, period_to FROM payments WHERE tenant = ? AND kind = 'service' AND status = 'paid' AND period_to = ? ORDER BY id DESC LIMIT 1", [$t['slug'], $t['paid_until']])->fetch();
    if (!$p || $p['period_from'] === '') {
        return 0;   // období nastavil ručně hlavní správce – není z čeho počítat
    }
    $total = max(1, (int) round((strtotime($p['period_to']) - strtotime($p['period_from'])) / 86400) + 1);
    $left = max(0, (int) round((strtotime($p['period_to']) - strtotime(date('Y-m-d'))) / 86400));
    return (int) floor((int) $p['amount'] * min($left, $total) / $total);
}
/** Odkaz „Vyzkoušet Standard 60 dní zdarma“ (Přehled a stránka po oznámení webu); '' když zkouška nejde spustit, platí ji správcovská firma, nebo v aplikaci. */
function edition_trial_link(string $before = '', string $after = ''): string
{
    $t = plan_managed() ? plan_tenant() : null;
    return $t && !billing_by_partner($t) && !edition_trial_problem($t, 'standard') && !edition_trial_offered($t)
        ? shop_link(url('/admin/predplatne') . '#edice', 'Vyzkoušet edici Standard na ' . PLAN_TRIAL_DAYS . ' dní zdarma', $before, $after) : '';
}
/**
 * Nabídnout velkým tlačítkem zkoušku Premium? Až po spuštění webu (oznámení sousedům) a jen domu v edici Zdarma, který zkoušku
 * ještě neměl (rozhodnutí provozovatele 31. 12. 2026). V aplikaci ne: obchody nedovolují vést v ní ke koupi (shop_shown).
 */
function edition_trial_offered(array $t): bool
{
    return is_admin() && empty($_SESSION['partner']) && shop_shown() && start_launched() && !billing_by_partner($t)
        && tenant_edition($t) === 'free' && !edition_trial_problem($t, 'premium');
}
/** Karta s nabídkou zkoušky: Přehled ($hide = jde skrýt) a stránka Spuštění webu; '' když se nenabízí. */
function edition_trial_offer(?array $t, bool $hide = false): string
{
    if (!$t || !edition_trial_offered($t) || ($hide && dash_hidden('premium'))) {
        return '';
    }
    return '<section class="card trial-offer"><h2>Vyzkoušejte Premium na ' . PLAN_TRIAL_DAYS . ' dní zdarma</h2>'
        . '<p>Web pohlídá, kdo nezaplatil, srovná faktury se smlouvami a připraví podklady pro Vaši účetní.</p>'
        . '<form method="post" action="' . url('/admin/predplatne/zkouska-edice') . '">' . csrf_field() . '<input type="hidden" name="edition" value="premium">'
        . '<button class="btn btn-big" type="submit">Zapnout Premium</button></form>'
        . '<p class="hint">Nic neplatíte. Po ' . PLAN_TRIAL_DAYS . ' dnech se web sám vrátí do edice Zdarma a co zapíšete, zůstane uložené. Vyzkoušet jde jednou. '
        . '<a href="' . url('/admin/predplatne') . '#edice">Co je v Premium</a></p>'
        . ($hide ? dash_hide_form('premium') : '') . '</section>';
}
/**
 * Zkouška edice na PLAN_TRIAL_DAYS dní: jednou za web, jen vyšší edice, než web má. Nic se neplatí a po skončení se web
 * sám vrátí do své edice – nic se neprodlužuje ani neobjednává. Vrací chybu, nebo null.
 */
function edition_trial_problem(array $t, string $edition): ?string
{
    if (empty($t['billing']) || !empty($t['demo']) || !isset(EDITION_RANK[$edition]) || $edition === 'free') {
        return 'Zkoušku tady spustit nejde.';
    }
    if (($t['trial_used'] ?? '') !== '') {
        return 'Zkoušku edice jste už využili (' . cz_date(substr((string) $t['trial_used'], 0, 10)) . '). Jednotlivé funkce můžete dál zkoušet v seznamu funkcí.';
    }
    if (EDITION_RANK[$edition] <= EDITION_RANK[tenant_edition($t)]) {
        return 'Edici ' . EDITIONS[$edition] . ' už máte.';
    }
    return null;
}
function edition_trial_start(array $t, string $edition): ?string
{
    if ($why = edition_trial_problem($t, $edition)) {
        return $why;
    }
    pq("UPDATE tenants SET trial_ends = ?, trial_plan = ?, trial_used = ? WHERE slug = ? AND trial_used = ''", [date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day')), $edition, date('Y-m-d H:i:s'), $t['slug']]);
    return null;
}
/** Proč teď edici objednat nejde (nebo null): na nižší edici se přechází až po skončení zaplaceného období. */
function billing_order_problem(array $t, string $edition): ?string
{
    $now = tenant_edition($t);
    if (isset(EDITION_RANK[$edition]) && $t['paid_until'] >= date('Y-m-d') && EDITION_RANK[$edition] < EDITION_RANK[$now]) {
        return 'Edici ' . EDITIONS[$now] . ' máte zaplacenou do ' . cz_date($t['paid_until']) . '. Na edici ' . EDITIONS[$edition] . ' můžete přejít po tomto datu – o zaplacené období tak nepřijdete.';
    }
    return null;
}
/**
 * Z čeho se složí objednávka edice na rok (vše bez DPH): cena edice, odpočet za nevyčerpanou nižší edici, doplňky,
 * sleva na první rok, sleva z kreditu a výsledná částka. Počítá z toho billing_order() i shrnutí před objednáním.
 */
function billing_order_quote(array $t, string $edition): array
{
    $price = edition_price($edition, $t);
    $credit = billing_credit($t, $edition);
    // Doplňky k předplatnému (např. sledování katastru) jsou na téže faktuře jako další řádky.
    $addons = addon_year_lines($t);
    $amount = max(0, $price - $credit) + array_sum(array_column($addons, 'price'));
    // Sleva na první rok (doporučení) a pak kredit; kredit se strhne až při potvrzení platby.
    $welcome = min($amount, welcome_for($t, $edition));
    $amount -= $welcome;
    $discount = min($amount, max(0, (int) ($t['credit'] ?? 0)));
    $amount -= $discount;
    return ['price' => $price, 'credit' => $credit, 'addons' => $addons, 'welcome' => $welcome, 'discount' => $discount, 'amount' => $amount, 'months' => 12];
}
/**
 * Shrnutí do potvrzovacího dialogu před objednáním edice: edice, období, počet jednotek (když na něm cena závisí),
 * cena bez DPH a – jen u provozovatele plátce – že se na faktuře připočte DPH.
 */
function billing_order_confirm(array $t, string $edition, bool $renew = false): string
{
    $q = billing_order_quote($t, $edition);
    $out = ($renew ? 'Prodloužit edici ' : 'Objednat edici ') . EDITIONS[$edition] . ' na 1 rok? Cena ' . money_czk($q['amount']) . bez_dph();
    $sur = function_exists('edition_surcharge') ? edition_surcharge($edition, tenant_unit_count($t)) : 0;
    if ($sur > 0) {
        $out .= ' (dům má ' . tenant_unit_count($t) . ' jednotek, v ceně je přirážka ' . money_czk($sur) . ' za jednotky nad ' . price_flat_units() . ')';
    }
    $out .= '.';
    $parts = [];
    if ($q['addons']) {
        $parts[] = 'jsou v ní doplňky za ' . money_czk((int) array_sum(array_column($q['addons'], 'price')));
    }
    if ($q['credit'] > 0) {
        $parts[] = 'odečetli jsme ' . money_czk($q['credit']) . ' za nevyčerpanou část edice ' . EDITIONS[tenant_edition($t)];
    }
    if ($q['welcome'] > 0) {
        $parts[] = 'slevu na první rok ' . money_czk($q['welcome']);
    }
    if ($q['discount'] > 0) {
        $parts[] = 'slevu z kreditu ' . money_czk($q['discount']);
    }
    if ($parts) {
        $out .= ' Ceník ' . money_czk($q['price']) . ' za rok; ' . implode(', ', $parts) . '.';
    }
    if (vat_payer()) {
        $out .= ' Na faktuře se k ceně připočte DPH ' . vat_rate_now() . "\u{a0}%.";
    }
    return $out . ' Údaje k platbě uvidíte hned a pošleme je i e-mailem. ' . billing_start_text($t, $edition);
}
/** Výzva k platbě za edici na rok; variabilní symbol páruje platbu na účtu. Nahlášenou platbu už nemění. */
function billing_order(array $t, string $edition): ?array
{
    $months = 12;
    if (!isset(EDITIONS[$edition]) || $edition === 'free') {
        return null;
    }
    if (billing_order_problem($t, $edition)) {
        return null;
    }
    ['amount' => $amount, 'addons' => $addons, 'welcome' => $welcome, 'discount' => $discount] = billing_order_quote($t, $edition);
    $addonsJson = $addons ? json_encode($addons, JSON_UNESCAPED_UNICODE) : '';
    $p = billing_open($t);
    if ($p && $p['status'] === 'claimed') {
        return $p;
    }
    if ($p) {
        pq('UPDATE payments SET amount = ?, months = ?, item = ?, discount = ?, welcome = ?, addons = ? WHERE id = ?', [$amount, $months, $edition, $discount, $welcome, $addonsJson, $p['id']]);
        return pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
    }
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item, discount, welcome, addons) VALUES (" . vat_rate_now() . ",?,?,?,?,'service',?,?,?,?)", [$t['slug'], $amount, $months, date('Y-m-d H:i:s'), $edition, $discount, $welcome, $addonsJson]);
    $id = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $id), $id]);
    return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch();
}
/**
 * Zaplacený rok edice, kterou si dům právě zkouší, začne až po konci zkoušky – kdo zaplatí dřív, o dny zdarma nepřijde
 * (12/2026). Vrací poslední den zkoušky, nebo '' (zkouška neběží, je jiné edice, nebo je edice už zaplacená).
 */
function billing_trial_until(array $t, string $edition): string
{
    $today = date('Y-m-d');
    $trial = in_array($t['trial_plan'] ?? '', ['standard', 'premium'], true) ? $t['trial_plan'] : 'standard';
    return ($t['trial_ends'] ?? '') >= $today && $trial === $edition && ($t['paid_until'] ?? '') < $today ? (string) $t['trial_ends'] : '';
}
/** Kdy se objednaná edice zapne a odkdy běží zaplacený rok (dialog, hláška po objednání, karta Platba i e-mail). */
function billing_start_text(array $t, string $edition): string
{
    $trial = billing_trial_until($t, $edition);
    return $trial !== '' ? 'Edici už máte zapnutou na zkoušku a poběží bez přerušení. Zaplacený rok začne až ' . cz_date(date('Y-m-d', strtotime($trial . ' +1 day'))) . ', po konci zkoušky.'
        : 'Edice se zapne po připsání platby.';
}
/** Co na faktuře chybí o domě (sídlo, IČO); [] = nic. Účetní dokladu bez nich nemusí přijmout. */
function invoice_missing(array $t): array
{
    $c = invoice_parties($t)['customer'];
    return array_values(array_filter([trim((string) $c['address']) === '' ? 'sídlo' : '', trim((string) $c['ico']) === '' ? 'IČO' : '']));
}
/**
 * E-maily po objednání edice (12/2026): domu platební údaje a odkaz na zálohovou fakturu – platí často někdo jiný, než kdo objednal,
 * a dřív je web ukázal jen na obrazovce. Provozovateli zpráva, že má čekat platbu.
 */
function billing_order_mails(array $t, array $p, string $orderedBy = ''): void
{
    $edition = EDITIONS[$p['item']] ?? '';
    $due = invoice_view($p)['due'] ?? '';
    $missing = invoice_missing($t);
    $text = "Dobrý den,\n\nděkujeme za objednávku edice " . $edition . ' na 1 rok pro web ' . $t['name'] . ".\n\n";
    if (cz_iban(pset('account'))) {
        $text .= 'K úhradě: ' . pay_money($p) . strip_tags(pay_vat_hint($p)) . "\nČíslo účtu: " . pset('account') . "\nVariabilní symbol: " . $p['vs'] . (pset('recipient') !== '' ? "\nPříjemce: " . pset('recipient') : '')
            . ($due !== '' ? "\nSplatnost: " . cz_date($due) : '') . "\n\n";
    } else {
        $text .= 'K úhradě: ' . pay_money($p) . ', variabilní symbol ' . $p['vs'] . ". Číslo účtu Vám pošleme.\n\n";
    }
    $text .= 'Zálohová faktura' . (cz_iban(pset('account')) ? ' s QR kódem' : '') . ' je po přihlášení zde: ' . tenant_url($t, '/admin/predplatne/doklad/' . $p['id'])
        . "\nPlatí-li za dům účetní nebo správce, stačí jim tento e-mail přeposlat.\n\n" . billing_start_text($t, (string) $p['item']) . ' Platbu Vám potvrdíme e-mailem a fakturu pak najdete v administraci.'
        . ($missing ? "\n\nNa faktuře zatím chybí " . implode(' a ', $missing) . ' společenství. Doplňte je prosím před zaplacením: ' . tenant_url($t, '/admin/nastaveni') : '') . "\n\nDěkujeme.";
    foreach (array_unique(array_filter([$t['owner_email'], $orderedBy], fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))) as $to) {
        platform_mail((string) $to, 'Zálohová faktura č. ' . $p['vs'] . ' – edice ' . $edition . ', ' . $t['name'], $text);
    }
    if (pset('contact_email') !== '') {
        platform_mail(pset('contact_email'), 'Nová objednávka: ' . $edition . ' – ' . $t['name'], 'Web ' . $t['name'] . ' (' . $t['slug'] . ') objednal edici ' . $edition . ' na 1 rok za ' . pay_money($p)
            . ', variabilní symbol ' . $p['vs'] . ".\nAž platba dorazí na účet, potvrďte ji: " . platform_url('/sprava/platby'));
    }
}
/** Dům nahlásil odeslanou platbu: stav a e-mail provozovateli, ať potvrzení nečeká, až se podívá do konzole. Volají všechny druhy plateb. */
function payment_claim(array $p, string $who): void
{
    pq("UPDATE payments SET status = 'claimed', claimed_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), $p['id']]);
    if (pset('contact_email') !== '') {
        platform_mail(pset('contact_email'), 'Nahlášená platba – ' . $who, $who . ' nahlásil(a) odeslanou platbu ' . pay_money($p) . ', variabilní symbol ' . $p['vs']
            . ".\nAž dorazí na účet, potvrďte ji: " . platform_url('/sprava/platby'));
    }
}
/** Potvrzení přijaté platby: prodlouží předplatné o zaplacené období (od konce dosavadního, po splatnosti ode dneška). */
function billing_confirm(array $p, string $by): ?array
{
    if (($p['kind'] ?? '') === 'partner') {
        return partner_billing_confirm($p, $by);
    }
    if (($p['kind'] ?? '') === 'vote') {
        return vote_confirm($p, $by);   // jednorázové hlasování (app/ext/pricing_lib.php)
    }
    if (($p['kind'] ?? '') === 'credit') {
        return credit_topup_confirm($p, $by);   // dobití kreditu služeb (app/ext/credit_lib.php)
    }
    if (($p['kind'] ?? '') === 'addon') {
        return addon_confirm($p, $by);   // doplněk k předplatnému za zbytek období
    }
    $t = tenant_row($p['tenant']);
    if (!$t || !in_array($p['status'], ['pending', 'claimed'], true)) {
        return null;
    }
    if (($p['kind'] ?? '') === 'storage') {
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+12 month -1 day'));
        $year = date('Y');
        $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
        pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
            [date('Y-m-d H:i:s'), $from, $to, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
        pq('UPDATE tenants SET storage_extra = ?, storage_until = ? WHERE slug = ?', [(int) $p['item'], $to, $t['slug']]);
        if ($t['owner_email'] !== '') {
            platform_mail($t['owner_email'], 'Úložiště navíc je zapnuté – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za úložiště navíc. Web " . $t['name'] . " má do "
                . cz_date($to) . " o " . (int) $p['item'] . " MB místa více.\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
        }
        return ['from' => $from, 'to' => $to];
    }
    if (($p['kind'] ?? '') === 'aicredits') {
        $today = date('Y-m-d');
        $year = date('Y');
        $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
        pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
            [date('Y-m-d H:i:s'), $today, $today, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
        // Od 2027 jsou AI kredity v kreditu služeb (1 kredit = 1 Kč): připíše se zaplacená částka.
        if (function_exists('credit_add')) {
            credit_add($t['slug'], (int) $p['amount'] * 100, 'migrate', 'AI kredity z dřívější objednávky ' . $p['vs'], $by);
        }
        if ($t['owner_email'] !== '') {
            platform_mail($t['owner_email'], 'AI kredity připsány – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za AI kredity a připsali jsme ji do kreditu služeb webu " . $t['name'] . " (1 kredit = 1 Kč). Z kreditu služeb se platí AI nad rámec edice i další služby podle spotřeby.\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
        }
        return ['from' => $today, 'to' => $today];
    }
    if (($p['kind'] ?? '') === 'migration') {
        $today = date('Y-m-d');
        $year = date('Y');
        $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
        pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
            [date('Y-m-d H:i:s'), $today, $today, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
        pq("UPDATE migrations SET status = 'paid' WHERE payment_id = ? AND status = 'ordered'", [$p['id']]);
        $m = pq('SELECT * FROM migrations WHERE payment_id = ?', [$p['id']])->fetch();
        $to = $m && filter_var($m['contact_email'], FILTER_VALIDATE_EMAIL) ? $m['contact_email'] : $t['owner_email'];
        if ($to !== '') {
            platform_mail($to, 'Platba za převod obsahu přijata – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za převod obsahu z webu " . $p['item'] . ".\n"
                . "Na převodu začínáme pracovat; obvykle je hotový do 5 pracovních dnů. Kdybychom potřebovali přístup nebo podklady, ozveme se na tento e-mail.\n"
                . "Fakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
        }
        return ['from' => $today, 'to' => $today];
    }
    $domain = ($p['kind'] ?? 'service') === 'domain';
    if (($p['kind'] ?? '') === 'ai') {
        // AI Plus se platí na rok dopředu, při obnově od konce dosavadního období.
        $from = max(date('Y-m-d'), $t['ai_until'] !== '' ? date('Y-m-d', strtotime($t['ai_until'] . ' +1 day')) : '');
        $to = date('Y-m-d', strtotime($from . ' +12 month -1 day'));
        $year = date('Y');
        $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
        pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
            [date('Y-m-d H:i:s'), $from, $to, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
        pq('UPDATE tenants SET ai_until = ? WHERE slug = ?', [$to, $t['slug']]);
        if ($t['owner_email'] !== '') {
            platform_mail($t['owner_email'], 'AI Plus je zapnutý – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za doplněk AI Plus. Do " . cz_date($to) . " má web "
                . $t['name'] . " k dispozici " . pset_int('lim_premium_ai', 0, 100000) . " použití AI pomocníka měsíčně.\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
        }
        return ['from' => $from, 'to' => $to];
    }
    // Doména se platí na rok dopředu: od dneška, při obnově od konce dosavadního období.
    $from = $domain ? max(date('Y-m-d'), $t['domain_until'] !== '' ? date('Y-m-d', strtotime($t['domain_until'] . ' +1 day')) : '')
        : (($edition = isset(EDITIONS[$p['item'] ?? '']) && $p['item'] !== 'free' ? $p['item'] : 'standard') === tenant_edition($t) && $t['paid_until'] >= date('Y-m-d')
            ? date('Y-m-d', strtotime($t['paid_until'] . ' +1 day'))
            : (($trialTo = billing_trial_until($t, $edition)) !== '' ? date('Y-m-d', strtotime($trialTo . ' +1 day')) : date('Y-m-d')));   // stejná edice se prodlužuje od konce období, zkoušená začíná po zkoušce, jiná dnes
    $to = date('Y-m-d', strtotime($from . ' +' . (int) $p['months'] . ' month -1 day'));
    // Faktura dostane pořadové číslo v roce a otisk údajů dodavatele a odběratele platných v den vystavení.
    $year = date('Y');
    $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
    pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
        [date('Y-m-d H:i:s'), $from, $to, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
    if ($domain) {
        pq('UPDATE tenants SET domain_until = ? WHERE slug = ?', [$to, $t['slug']]);
        if ($t['owner_email'] !== '') {
            platform_mail($t['owner_email'], 'Platba za doménu přijata – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " za vlastní doménu " . $p['item'] . " (do " . cz_date($to) . ").\n"
                . ($t['domain_status'] === 'active' ? '' : "Doménu teď zprovozníme a dáme Vám vědět.\n") . "Fakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
        }
        return ['from' => $from, 'to' => $to];
    }
    pq("UPDATE tenants SET paid_until = ?, plan = ?, period = 'year', billing = 1, auto_renew = 1, reminded = '', credit = MAX(0, credit - ?) WHERE slug = ?", [$to, $edition, (int) ($p['discount'] ?? 0), $t['slug']]);
    if ((int) ($p['welcome'] ?? 0) > 0) {
        pq('UPDATE tenants SET welcome_used = 1 WHERE slug = ?', [$t['slug']]);   // sleva na první rok je vyčerpaná
    }
    addons_mark_paid($t['slug'], payment_addons($p), $to);
    referral_reward($t, $p);
    if ($t['owner_email'] !== '') {
        platform_mail($t['owner_email'], 'Platba přijata – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . " (variabilní symbol " . $p['vs'] . ").\nWeb " . $t['name']
            . " má edici " . EDITIONS[$edition] . " do " . cz_date($to) . ".\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
    }
    return ['from' => $from, 'to' => $to];
}
function money_czk(int $amount): string
{
    return number_format($amount, 0, ',', "\u{a0}") . "\u{a0}Kč";
}
/** České číslo účtu („19-2000145399/0800“) nebo IBAN převede na IBAN; neplatný zápis dá null. */
function cz_iban(string $account): ?string
{
    $a = strtoupper(preg_replace('/\s+/', '', $account));
    $mod97 = function (string $digits): int {
        $r = 0;
        foreach (str_split($digits) as $d) {
            $r = ($r * 10 + (int) $d) % 97;
        }
        return $r;
    };
    if (preg_match('/^CZ(\d{2})(\d{20})$/', $a, $m)) {
        return $mod97($m[2] . '1235' . $m[1]) === 1 ? $a : null;
    }
    if (!preg_match('~^(?:(\d{1,6})-)?(\d{2,10})/(\d{4})$~', $a, $m)) {
        return null;
    }
    $weights = [6, 3, 7, 9, 10, 5, 8, 4, 2, 1];
    foreach ([str_pad($m[1], 10, '0', STR_PAD_LEFT), str_pad($m[2], 10, '0', STR_PAD_LEFT)] as $part) {
        $sum = 0;
        foreach (str_split($part) as $i => $d) {
            $sum += (int) $d * $weights[$i];
        }
        if ($sum % 11 !== 0) {
            return null;
        }
    }
    $bban = $m[3] . str_pad($m[1], 6, '0', STR_PAD_LEFT) . str_pad($m[2], 10, '0', STR_PAD_LEFT);
    return 'CZ' . sprintf('%02d', 98 - $mod97($bban . '123500')) . $bban;
}
/** Text QR platby (český standard „QR Platba“, formát SPAYD), který přečte bankovní aplikace. */
/** $amount null: částku doplní ten, kdo platí. */
/** $instant: požádat o okamžitou platbu (pole PT:IP); banka, která ho nezná, provede běžný převod. */
function spayd(string $iban, int|float|null $amount, string $vs, string $message, string $recipient = '', bool $instant = false): string
{
    $clean = fn(string $s, int $max) => substr(trim(str_replace('*', ' ', strtoupper(ascii_text($s)))), 0, $max);
    return 'SPD*1.0*ACC:' . $iban . ($amount === null ? '' : '*AM:' . number_format($amount, 2, '.', '')) . '*CC:CZK' . ($vs !== '' ? '*X-VS:' . $vs : '')
        . ($instant ? '*PT:IP' : '')
        . '*MSG:' . $clean($message, 60) . ($recipient !== '' ? '*RN:' . $clean($recipient, 35) : '');
}
/** Jednou denně: připomene blížící se konec placené edice a přechod na edici Zdarma, konec zkoušky funkcí a uklidí nepoužívané weby. */
function platform_daily(): void
{
    if (pset('last_daily') === date('Y-m-d')) {
        return;
    }
    pset_save('last_daily', date('Y-m-d'));
    if (function_exists('reports_stale_alert')) {
        try {
            reports_stale_alert();
        } catch (Throwable $e) {
        }
    }
    billing_renewals_run();
    trial_reminders();
    tenant_requested_deletions();
    demo_auto_refresh();
    platform_cleanup();
    ai_free_cleanup();   // otisky u bezplatného čtení (app/ext/ai_zdarma_lib.php)
    domain_renewals();
    cert_reminders();
    if (function_exists('credit_daily')) {
        credit_daily();   // propadnutí kreditu po době platnosti (app/ext/credit_lib.php)
    }
    if (function_exists('posta_daily')) {
        posta_daily();   // dokončení potvrzených dopisů výborům (app/ext/posta_lib.php)
    }
    sessions_sweep(ROOT_STORAGE . '/platform-sessions');
}

/** Denně: upozornění na konec předplatného a 14 dní předem faktura na další rok, když se předplatné prodlužuje (billing_renewal()). */
function billing_renewals_run(): void
{
    foreach (pq("SELECT * FROM tenants WHERE billing = 1 AND active = 1 AND demo = 0 AND owner_email <> ''")->fetchAll() as $t) {
        if (billing_by_partner($t)) {
            continue;   // platí správcovská firma společnou fakturou (partner_lib) – vlastní fakturu ani upozornění dům nedostává
        }
        $s = billing_state($t);
        if ($s['until'] === '') {
            continue;   // edice Zdarma od začátku – není co připomínat
        }
        $key = match (true) {
            $s['mode'] === 'basic' => 'free:' . $s['until'],
            $s['mode'] === 'grace' => 'due:' . $s['until'],
            $s['mode'] !== 'grace' && $s['days'] <= 14 => 'soon:' . $s['until'],
            default => '',
        };
        if ($key === '' || $key === $t['reminded']) {
            continue;
        }
        $renews = !empty($t['auto_renew']);
        $trialEd = isset(EDITIONS[$t['trial_plan'] ?? '']) && $t['trial_plan'] !== 'free' ? $t['trial_plan'] : 'standard';
        $trial = $t['paid_until'] === '';
        $what = $trial ? 'Zkouška edice ' . EDITIONS[$trialEd] : 'Předplatné edice ' . EDITIONS[$s['edition'] === 'free' ? ($t['plan'] ?: 'standard') : $s['edition']];
        // Před koncem zaplaceného období rovnou připravíme výzvu k platbě na další rok.
        if ($renews && $s['mode'] !== 'basic' && $t['paid_until'] !== '' && !billing_open($t)) {
            billing_order($t, $s['edition'] === 'free' ? 'standard' : $s['edition']);
        }
        $link = tenant_url($t, '/admin/predplatne');
        [$subject, $body] = match ($s['mode']) {
            'basic' => ['Web přešel na edici Zdarma – ' . $t['name'], $what . ' na webu ' . $t['name'] . ($trial ? ' skončila ' : ' skončilo ') . cz_date($s['until']) . " a web teď běží v edici Zdarma.\nNic jsme nesmazali a web funguje dál; funkce vyšší edice jsou jen pro čtení a platí limity edice Zdarma."],
            'grace' => [$what . ' – po splatnosti, ' . $t['name'], $what . ' na webu ' . $t['name'] . ' skončilo ' . cz_date($s['until']) . ". Web zatím běží beze změny; bez úhrady přejde za " . max(0, pset_int('grace_days', 0, 365) + $s['days']) . " dní na edici Zdarma (nic se nemaže)."],
            default => $renews && $t['paid_until'] !== ''
                ? ['Předplatné se prodlužuje – ' . $t['name'], $what . ' na webu ' . $t['name'] . " končí " . cz_date($s['until']) . " a prodlužuje se automaticky o další rok. Zálohovou fakturu na další období jsme Vám připravili v administraci.\nNechcete pokračovat? V části Předplatné vypněte automatické prodlužování – web pak po skončení období přejde na edici Zdarma a nic dalšího neplatíte."]
                : [$what . ' končí ' . cz_date($s['until']) . ' – ' . $t['name'], $what . ' na webu ' . $t['name'] . " končí " . cz_date($s['until']) . " a " . ($t['paid_until'] !== '' ? 'neprodlužuje se (automatické prodlužování je vypnuté)' : 'neprodlužuje se') . ". Potom web přejde na edici Zdarma – poběží dál, jen s jejími limity."],
        };
        tenant_notify($t, explode(':', $key)[0], $subject, "Dobrý den,\n\n" . $body . "\n\n" . ($trial
            ? 'Chcete v edici ' . EDITIONS[$trialEd] . ' pokračovat? Pro Váš dům stojí ' . money_czk(edition_price($trialEd, $t)) . bez_dph() . ' za rok. Objednáte ji zde, platí se převodem: ' . $link . '#edice'
                . ($s['mode'] === 'trial' ? "\nObjednáte-li teď, o zbývající dny zkoušky nepřijdete: zaplacený rok začne až po ní." : '')
            : 'Edice a platební údaje včetně QR kódu najdete po přihlášení v administraci: ' . $link));
        pq('UPDATE tenants SET reminded = ? WHERE slug = ?', [$key, $t['slug']]);
    }
}

// ---------- Provozovatel, doklady, ukázkový web ----------

function operator(): array
{
    return ['name' => pset('op_name'), 'ico' => pset('op_ico'), 'dic' => pset('op_dic'), 'address' => pset('op_address'), 'register' => pset('op_register'), 'phone' => pset('op_phone'),
        'email' => pset('contact_email'), 'account' => pset('account'), 'iban' => (string) cz_iban(pset('account'))];
}
/** Je provozovatel plátcem DPH? Ceny v nastavení jsou bez daně a k platbě se DPH připočítává. */
function vat_payer(): bool
{
    return pset('vat_payer') === '1';
}
/** Sazba, která se právě teď připočítává k novým platbám (neplátce 0). */
function vat_rate_now(): int
{
    return vat_payer() ? pset_int('vat_rate', 0, 100) : 0;
}
/** Rozpad ceny bez DPH na základ, daň a částku k úhradě. */
function vat_split(int|float $base, int $rate): array
{
    $vat = round($base * $rate / 100, 2);
    return ['base' => (float) $base, 'vat' => $vat, 'total' => round($base + $vat, 2), 'rate' => $rate];
}
/** Částka, kterou má zákazník u platby skutečně poslat (cena + DPH). */
function pay_total(array $p): int|float
{
    $rate = (int) ($p['vat_rate'] ?? 0);
    return $rate > 0 ? vat_split((int) $p['amount'], $rate)['total'] : (int) $p['amount'];
}
function pay_money(array $p): string
{
    return (int) ($p['vat_rate'] ?? 0) > 0 ? money_czk2((float) pay_total($p)) : money_czk((int) $p['amount']);
}
/** Dovětek k částce s DPH: z čeho se skládá. */
function pay_vat_hint(array $p): string
{
    $rate = (int) ($p['vat_rate'] ?? 0);
    return $rate > 0 ? ' <small class="muted">(' . money_czk((int) $p['amount']) . ' + DPH ' . $rate . "\u{a0}%)</small>" : '';
}
/**
 * Dovětek „bez DPH“ u ceny služby: jen když je provozovatel plátce. U neplátce je cena konečná a stojí sama;
 * že není plátce, řekne jednou věta vat_note(). Nikdy nepsat „bez DPH“ u našich cen napevno (hlídá CenyDphTest).
 */
function bez_dph(string $text = ' bez DPH'): string
{
    return vat_payer() ? $text : '';
}
/** Totéž pro hotový text (popisy připravovaných funkcí v konstantách). */
function price_text(string $s): string
{
    return vat_payer() ? $s : str_replace([' (bez DPH)', ' bez DPH'], '', $s);
}
/** Jediná věta o DPH na stránce s ceníkem. */
function vat_note(): string
{
    return vat_payer() ? 'Všechny ceny jsou uvedeny bez DPH. K platbě se připočte DPH ' . pset_int('vat_rate', 0, 100) . "\u{a0}%; po zaplacení dostanete daňový doklad." : 'Nejsme plátci DPH, ceny jsou konečné.';
}
function money_czk2(float $amount): string
{
    return number_format($amount, 2, ',', "\u{a0}") . "\u{a0}Kč";
}
/**
 * Co ještě chybí vyplnit, než službu pustíte mezi zákazníky: [co, proč, odkaz na část nastavení].
 */
function launch_checklist(): array
{
    $todo = [];
    if (pset('op_name') === '' || pset('op_address') === '' || pset('op_ico') === '') {
        $todo[] = ['Provozovatel: jméno nebo název, sídlo a IČO', 'Bez nich nejsou faktury ani obchodní podmínky úplné.', 'provozovatel'];
    }
    if (pset('op_register') === '') {
        $todo[] = ['Zápis v rejstříku', 'Uvádí se na fakturách (např. „Fyzická osoba zapsaná v živnostenském rejstříku“).', 'provozovatel'];
    }
    if (!vat_payer() && pset('op_dic') !== '') {   // neplátce bez DIČ je v pořádku, nic nechybí
        $todo[] = ['Plátce DPH', 'Je vyplněné DIČ, ale plátce DPH není zaškrtnutý. Jste-li plátce, zaškrtněte to – k platbám se DPH připočte a faktury budou daňové doklady. Jinak DIČ smažte.', 'faktury'];
    }
    if (vat_payer() && pset('op_dic') === '') {
        $todo[] = ['DIČ', 'Plátce DPH ho musí mít na každém daňovém dokladu.', 'provozovatel'];
    }
    if (!cz_iban(pset('account'))) {
        $todo[] = ['Číslo účtu pro platby', 'Bez něj se nevytvoří QR kódy a zákazníci nevědí, kam platit.', 'platby'];
    }
    if (pset('mail_from') === '') {
        $todo[] = ['Odesílatel e-mailů služby', 'Bez něj neodcházejí potvrzení plateb, připomínky ani upozornění před smazáním webu.', 'kontakt'];
    }
    if (pset('contact_email') === '') {
        $todo[] = ['Kontaktní e-mail', 'Chodí na něj objednávky převodu, žádosti o doménu a žádosti podle GDPR.', 'kontakt'];
    }
    if (pset('hosting_note') === '') {
        $todo[] = ['Kde jsou data uložena', 'Patří do častých otázek a k zásadám ochrany údajů.', 'provozovatel'];
    }
    if (pset('legal_checked') !== '1') {
        $todo[] = ['Kontrola obchodních podmínek a smlouvy o zpracování údajů', 'Texty jsou vzor. Po kontrole to potvrďte zaškrtnutím v části Obchodní podmínky.', 'podminky'];
    }
    return $todo;
}
/** Dodavatel a odběratel pro doklad: odběratelem je společenství s údaji ze svého webu. */
function invoice_parties(array $t): array
{
    $s = tenant_settings($t['slug']);
    return ['supplier' => operator(), 'note' => pset('invoice_note'), 'vat' => ['payer' => pset('vat_payer') === '1', 'rate' => pset_int('vat_rate', 0, 100)],
        'customer' => ['name' => $s['site_full'] ?? $t['full'], 'address' => $s['address'] ?? $t['address'], 'ico' => $s['ico'] ?? '']];
}
/** Podklady pro tisk dokladu: u čekající platby zálohová faktura, u zaplacené faktura s údaji uloženými při vystavení. */
function invoice_view(array $p): ?array
{
    if (($p['kind'] ?? '') === 'partner') {
        return partner_invoice_view($p);
    }
    $t = tenant_row($p['tenant']);
    $paid = in_array($p['status'], ['paid', 'storno'], true);
    $parties = $paid && $p['invoice_data'] !== '' ? (array) json_decode($p['invoice_data'], true) : ($t ? invoice_parties($t) : null);
    if (!$parties || $p['status'] === 'cancelled') {
        return null;
    }
    $issued = substr((string) ($paid ? $p['paid_at'] : $p['created_at']), 0, 10);
    $iban = (string) ($parties['supplier']['iban'] ?? '');
    $lines = invoice_addon_lines($p);
    return ['lines' => $lines, 'item' => match ($p['kind'] ?? 'service') { 'credit' => credit_invoice_item($p), 'addon' => 'Doplňky k předplatnému', 'domain' => 'Vlastní doména ' . $p['item'] . ' – provoz webu na této doméně', 'ai' => 'Doplněk AI Plus – ' . $p['item'], 'migration' => 'Jednorázový převod obsahu z webu ' . $p['item'], 'storage' => 'Úložiště navíc ' . (int) $p['item'] . ' MB na 1 rok', 'aicredits' => 'AI kredity – ' . (int) $p['item'] . ' kreditů (1 kredit = 1 Kč, nepropadají)', 'vote' => vote_invoice_item($p), default => isset(EDITIONS[$p['item'] ?? '']) ? 'Web společenství – edice ' . EDITIONS[$p['item']] . ' na 1 rok' : null }, 'p' => $p, 'paid' => $paid, 'parties' => $parties, 'issued' => $issued, 'due' => date('Y-m-d', strtotime($issued . ' +' . pset_int('invoice_due_days', 0, 90) . ' day')),
        'site' => $t ? preg_replace('~^https?://~', '', rtrim(tenant_url($t), '/')) : $p['tenant'],
        'storno' => $p['status'] === 'storno', 'credit' => false,
        'qr' => !$paid && $iban !== '' ? qr_svg(spayd($iban, pay_total($p), $p['vs'], 'Web SVJ ' . $p['tenant'], pset('recipient'), true), 'QR kód pro okamžitou platbu') : ''];
}
function demo_tenant(): ?array
{
    $r = pq('SELECT * FROM tenants WHERE demo = 1 AND active = 1 LIMIT 1')->fetch();
    return $r ?: null;
}
/** Znovu založí ukázkový web s čerstvými daty (termíny, zprávy a lhůty se počítají ode dneška). */
function demo_refresh(): void
{
    // Ukázkový web, domy ukázky partnerského portálu (založí se znovu při dalším vstupu do ní) a ukázky oborů (app/ext/obory_lib.php).
    $obory = (bool) pq('SELECT 1 FROM tenants WHERE demo = 3 LIMIT 1')->fetchColumn();
    foreach (pq('SELECT * FROM tenants WHERE demo IN (1, 2, 3)')->fetchAll() as $old) {
        tenant_delete_storage($old['slug']);
        pq('DELETE FROM tenants WHERE slug = ?', [$old['slug']]);
    }
    demo_create();
    if ($obory && function_exists('obor_demos_create')) {
        obor_demos_create();
    }
}
/**
 * Verze ukázkového obsahu. Zvyšte ji při každé změně toho, co ukázka obsahuje (nové části webu, nová ukázková data):
 * ukázka založená starší verzí se pak sama založí znovu, aby v ní nic nechybělo.
 */
const DEMO_CONTENT_VERSION = 17;   // 17 = hlasování přes web s článkem stanov, 16 = sdílení elektřiny, 15 = papíry domu, hlídač přeplatků a úřední pošta, 14 = proběhlé shromáždění pro průvodce ukázkou, 13 = velká oprava s anketou a postupem pro obyvatele (12/2026)

/** Ukázka vznikla ze staršího obsahu, než jaký web umí teď? Pak ji hned obnoví. */
function demo_update_content(): void
{
    if (pset('demo_content') === (string) DEMO_CONTENT_VERSION || !pq('SELECT 1 FROM tenants WHERE demo = 1 LIMIT 1')->fetchColumn()) {
        return;
    }
    try {
        demo_refresh();
        pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Obnovení ukázkového webu', 'demo · nový ukázkový obsah (verze ' . DEMO_CONTENT_VERSION . ')']);
    } catch (Throwable $e) {
        error_log('SVJ web, obnova ukázky: ' . $e->getMessage());
    }
}
/** Jednou za pár dní ukázku obnoví, aby nepůsobila opuštěně. */
function demo_auto_refresh(): void
{
    $days = pset_int('demo_refresh_days', 0, 365);
    $demo = pq('SELECT created_at FROM tenants WHERE demo = 1 LIMIT 1')->fetchColumn();
    if ($days > 0 && $demo && substr((string) $demo, 0, 10) <= date('Y-m-d', strtotime('-' . $days . ' day'))) {
        try {
            demo_refresh();
            pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Obnovení ukázkového webu', 'demo · automaticky po ' . $days . ' dnech']);
        } catch (Throwable $e) {
            error_log('SVJ web, obnova ukázky: ' . $e->getMessage());
        }
    }
}
function demo_create(): void
{
    pset_save('demo_content', (string) DEMO_CONTENT_VERSION);
    tenant_create(['slug' => 'demo', 'name' => 'SVJ Zahradní 12', 'title' => 'Zahradní 12', 'tagline' => 'Společenství vlastníků jednotek · ukázkový web', 'full' => 'Společenství vlastníků jednotek Zahradní 12',
        'address' => 'Zahradní 12, Brno', 'unit_prefix' => '12', 'entrances' => 'A,B', 'look' => 'more', 'seed' => 'demo', 'demo' => 1, 'note' => 'ukázkový web, jen pro čtení']);
}

// ---------- Upozornění společenstvím a automatické mazání nezaplacených zkušebních webů ----------

const NOTICE_KINDS = ['soon' => 'blíží se konec období', 'due' => 'období skončilo', 'free' => 'přechod na edici Zdarma', 'manual' => 'předplatné nastaveno ručně', 'trial7' => 'končí zkouška funkce (7 dní)', 'trial2' => 'končí zkouška funkce (2 dny)', 'locked' => 'web pozastaven', 'del14' => 'web bude smazán (první upozornění)',
    'del3' => 'web bude smazán (poslední upozornění)', 'deleted' => 'web byl smazán', 'domain' => 'končí předplatné vlastní domény', 'cert' => 'končí platnost nahraného certifikátu'];

/** Pošle upozornění kontaktní osobě společenství a zapíše, komu, kdy a zda se ho podařilo odeslat. */
function tenant_notify(array $t, string $kind, string $subject, string $text, ?array $to = null): bool
{
    $to ??= $t['owner_email'] !== '' ? [$t['owner_email']] : [];
    $ok = false;
    foreach ($to as $email) {
        $ok = platform_mail($email, $subject, $text) || $ok;
    }
    pq('INSERT INTO tenant_notices (tenant, tenant_name, at, kind, email, sent, subject) VALUES (?,?,?,?,?,?,?)', [$t['slug'], $t['name'], date('Y-m-d H:i:s'), $kind, mb_substr(implode(', ', $to), 0, 190), $ok ? 1 : 0, mb_substr($subject, 0, 200)]);
    return $ok;
}
/** Kdy byl web naposledy používán: poslední přihlášení kohokoli, jinak den založení. */
function tenant_last_active(array $t): string
{
    $s = tenant_stats($t['slug']);
    return substr(max((string) ($s['last_login'] ?? ''), (string) $t['created_at']), 0, 10);
}
/** Den, kdy bude web smazán: jen web v edici Zdarma, na který se dlouho nikdo nepřihlásil. Jinak null. */
function tenant_delete_date(array $t): ?string
{
    $days = pset_int('delete_days', 0, 3650);
    if ($days === 0 || empty($t['billing']) || !empty($t['demo']) || tenant_edition($t) !== 'free') {
        return null;
    }
    if (pq("SELECT 1 FROM payments WHERE tenant = ? AND status = 'claimed' LIMIT 1", [$t['slug']])->fetchColumn()) {
        return null;   // platba je nahlášená – nemazat
    }
    return date('Y-m-d', strtotime(tenant_last_active($t) . ' +' . $days . ' day'));
}
/**
 * Smaže nepoužívané weby v edici Zdarma a předem na to upozorní všechny správce webu: 60, 14 a 3 dny před smazáním
 * (kdo web založil, už nemusí být ve výboru). Bez prokazatelně odeslaného pozdějšího upozornění (del14, del3) starého aspoň
 * 3 dny se nic nemaže; přihlášení na web lhůtu vynuluje.
 */
function platform_cleanup(): void
{
    $today = date('Y-m-d');
    foreach (pq('SELECT * FROM tenants WHERE billing = 1 AND demo = 0')->fetchAll() as $t) {
        $on = tenant_delete_date($t);
        if ($on === null || $today < date('Y-m-d', strtotime($on . ' -60 day'))) {
            continue;
        }
        $since = tenant_last_active($t);
        $sent = array_column(pq("SELECT kind, MIN(at) AS at FROM tenant_notices WHERE tenant = ? AND sent = 1 AND kind IN ('del60','del14','del3') AND at >= ? GROUP BY kind", [$t['slug'], $since])->fetchAll(), 'at', 'kind');
        $tried = array_column(pq("SELECT kind, MAX(at) AS at FROM tenant_notices WHERE tenant = ? AND kind IN ('del60','del14','del3') AND at >= ? GROUP BY kind", [$t['slug'], $since])->fetchAll(), 'at', 'kind');
        $late = array_diff_key($sent, ['del60' => 1]);
        $warned = $late ? min($late) : null;
        if ($today >= $on && $warned !== null && substr($warned, 0, 10) <= date('Y-m-d', strtotime('-3 day'))) {
            $admins = credit_admin_emails($t['slug']);   // po smazání už by je nebylo odkud vzít
            tenant_delete_storage($t['slug']);
            pq('DELETE FROM tenants WHERE slug = ?', [$t['slug']]);
            pq('DELETE FROM feature_trials WHERE tenant = ?', [$t['slug']]);
            pq("UPDATE payments SET status = 'cancelled', note = 'web smazán pro nečinnost' WHERE tenant = ? AND status = 'pending'", [$t['slug']]);
            pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Automatické smazání společenství',
                $t['slug'] . ' · ' . $t['name'] . ' · bez přihlášení od ' . $since . ', upozorněno ' . substr($warned, 0, 10) . ' na ' . implode(', ', $admins)]);
            tenant_notify($t, 'deleted', 'Web byl smazán – ' . $t['name'], "Dobrý den,\n\nweb " . $t['name'] . " (" . tenant_address($t['slug']) . ") jsme smazali včetně všech dat, protože se na něj od "
                . cz_date($since) . " nikdo nepřihlásil.\n\nKdykoli si můžete založit nový: " . platform_url('/registrace'), $admins);
            continue;
        }
        // Které upozornění je na řadě; každé se zkouší nejvýše jednou denně.
        $kind = $today >= date('Y-m-d', strtotime($on . ' -3 day')) && isset($sent['del14']) && substr($sent['del14'], 0, 10) < $today ? 'del3'
            : ($today >= date('Y-m-d', strtotime($on . ' -14 day')) ? 'del14' : 'del60');
        if ($kind === 'del60' && pset_int('delete_days', 0, 3650) <= 60) {
            continue;   // u krátké lhůty by dvouměsíční upozornění přišlo hned po přihlášení
        }
        if (isset($sent[$kind]) || substr($tried[$kind] ?? '', 0, 10) === $today) {
            continue;
        }
        $when = max($on, date('Y-m-d', strtotime('+3 day')));
        tenant_notify($t, $kind, ($kind === 'del3' ? 'Poslední upozornění: web' : 'Web') . ' bude smazán – ' . $t['name'],
            "Dobrý den,\n\nna web " . $t['name'] . " se od " . cz_date($since) . " nikdo nepřihlásil. Nepoužívané weby v edici Zdarma mažeme, tento nejdříve "
            . cz_date($when) . ".\n\nChcete web zachovat? Stačí se přihlásit: " . tenant_url($t, '/prihlaseni')
            . "\nChcete si jen odnést data? Úplnou zálohu ke stažení máte v každé edici, i ve Zdarma: " . tenant_url($t, '/admin/zaloha') . "\n\nPokud web nepotřebujete, nemusíte dělat nic.", credit_admin_emails($t['slug']));
    }
}
const TENANT_DELETE_WAIT_DAYS = 7;

/** Správce webu požádal o zrušení: web se smaže po týdnu, do té doby lze žádost vzít zpět. Ukázkový web zrušit nelze. */
function tenant_delete_request(array $t, string $by): ?string
{
    if (!empty($t['demo'])) {
        return null;
    }
    $on = date('Y-m-d', strtotime('+' . TENANT_DELETE_WAIT_DAYS . ' day'));
    pq('UPDATE tenants SET delete_at = ?, delete_by = ? WHERE slug = ?', [$on, mb_substr($by, 0, 190), $t['slug']]);
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', client_ip(), 'Žádost o smazání webu', $t['slug'] . ' · ' . $t['name'] . ' · požádal ' . $by . ' · smazat ' . $on]);
    return $on;
}
function tenant_delete_cancel(array $t, string $by): void
{
    pq("UPDATE tenants SET delete_at = '', delete_by = '' WHERE slug = ?", [$t['slug']]);
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', client_ip(), 'Žádost o smazání webu vzata zpět', $t['slug'] . ' · ' . $by]);
}
/** Smaže weby, u kterých uplynula lhůta od žádosti správce. */
function tenant_requested_deletions(): void
{
    foreach (pq("SELECT * FROM tenants WHERE delete_at <> '' AND delete_at <= ? AND demo = 0", [date('Y-m-d')])->fetchAll() as $t) {
        tenant_delete_storage($t['slug']);
        pq('DELETE FROM tenants WHERE slug = ?', [$t['slug']]);
        pq('DELETE FROM feature_trials WHERE tenant = ?', [$t['slug']]);
        pq("UPDATE payments SET status = 'cancelled', note = 'web zrušen na žádost správce' WHERE tenant = ? AND status = 'pending'", [$t['slug']]);
        pq("UPDATE migrations SET status = 'cancelled' WHERE tenant = ? AND status = 'ordered'", [$t['slug']]);
        pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Smazání společenství na žádost správce', $t['slug'] . ' · ' . $t['name'] . ' · požádal ' . $t['delete_by']]);
        tenant_notify($t, 'deleted', 'Web byl smazán – ' . $t['name'], "Dobrý den,\n\nweb " . $t['name'] . " (" . tenant_address($t['slug']) . ") jsme na žádost jeho správce smazali včetně všech dat, účtů a dokumentů.\n"
            . "Vystavené faktury uchováváme po dobu, kterou ukládají účetní předpisy.\n\nKdykoli si můžete založit nový web: " . platform_url('/registrace'));
    }
}
/** Upozorní správce 7 a 2 dny před koncem zkoušky funkce. */
function trial_reminders(): void
{
    $today = date('Y-m-d');
    foreach (pq("SELECT * FROM feature_trials WHERE ends >= ? AND ends <= ? AND warned <> '2'", [$today, date('Y-m-d', strtotime('+7 day'))])->fetchAll() as $r) {
        $left = (int) round((strtotime($r['ends']) - strtotime($today)) / 86400);
        $step = $left <= 2 ? '2' : '7';
        $t = tenant_row($r['tenant']);
        if ($r['warned'] === $step || !$t || !isset(PLAN_FEATURES[$r['feature']]) || EDITION_RANK[tenant_edition($t)] >= EDITION_RANK[PLAN_FEATURES[$r['feature']][0]]) {
            continue;
        }
        [$min, $name] = PLAN_FEATURES[$r['feature']];
        tenant_notify($t, 'trial' . $step, 'Zkouška funkce ' . $name . ' končí ' . cz_date($r['ends']) . ' – ' . $t['name'], "Dobrý den,\n\nzkouška funkce „" . $name . "“ na webu " . $t['name'] . " končí " . cz_date($r['ends'])
            . ".\nPotom zůstane vše, co jste do ní zapsali, uložené a viditelné, jen už nepůjde nic přidávat ani měnit.\n\nFunkce je součástí edice " . EDITIONS[$min] . " (" . money_czk(edition_price($min, $t))
            . " ročně). Objednat ji můžete zde: " . tenant_url($t, '/admin/predplatne'));
        pq('UPDATE feature_trials SET warned = ? WHERE id = ?', [$step, $r['id']]);
    }
}

// ---------- Vlastní doména společenství jako placený doplněk ----------

/** Upraví zadanou doménu na tvar „priklad.cz“; nesmyslný zápis vrátí jako prázdný text. */
function domain_clean(string $d): string
{
    $d = strtolower(trim(preg_replace('~^https?://|/.*$~i', '', trim($d)), '. '));
    $d = preg_replace('/^www\./', '', $d);
    return preg_match('/^(?=.{4,100}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,}$/', $d) ? $d : '';
}
/** Zda doména podle DNS už někomu patří: true = registrovaná, false = vypadá volná, null = nepodařilo se zjistit. */
function domain_registered(string $d): ?bool
{
    if (!function_exists('checkdnsrr')) {
        return null;
    }
    try {
        return @checkdnsrr($d . '.', 'NS') || @checkdnsrr($d . '.', 'SOA') || @checkdnsrr($d . '.', 'A');
    } catch (Throwable $e) {
        return null;
    }
}
function domain_payment(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'domain' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}
/** Výzva k platbě za doménu na rok (jedna otevřená na společenství). */
function domain_payment_create(array $t, string $domain): array
{
    if ($p = domain_payment($t)) {
        pq('UPDATE payments SET item = ?, amount = ? WHERE id = ? AND status = ?', [$domain, pset_int('price_domain', 0, 1000000), $p['id'], 'pending']);
        return pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
    }
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item) VALUES (" . vat_rate_now() . ",?,?,12,?,'domain',?)", [$t['slug'], pset_int('price_domain', 0, 1000000), date('Y-m-d H:i:s'), $domain]);
    $id = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $id), $id]);
    return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch();
}
/** Měsíc před koncem zaplaceného období domény vystaví výzvu na další rok a pošle upozornění. */
function domain_renewals(): void
{
    foreach (pq("SELECT * FROM tenants WHERE domain_status = 'active' AND domain_until <> '' AND domain_until <= ?", [date('Y-m-d', time() + 30 * 86400)])->fetchAll() as $t) {
        if (domain_payment($t)) {
            continue;   // výzva už existuje, upozornění odešlo při jejím vzniku
        }
        $p = domain_payment_create($t, $t['custom_domain'] !== '' ? $t['custom_domain'] : $t['domain_request']);
        tenant_notify($t, 'domain', 'Končí předplatné vlastní domény – ' . $t['name'], "Dobrý den,\n\npředplatné vlastní domény " . $p['item'] . " webu " . $t['name'] . " končí " . cz_date($t['domain_until'])
            . ".\nPlatbu na další rok (" . pay_money($p) . ", variabilní symbol " . $p['vs'] . ") najdete včetně QR kódu v administraci: " . tenant_url($t, '/admin/predplatne')
            . "\n\nBez úhrady web dál poběží na adrese " . tenant_address($t['slug']) . ", vlastní doménu ale po skončení období odpojíme.");
    }
}

// ---------- Doporučení: odměna za přivedení platícího společenství ----------

/** Kód pro doporučení (vznikne při prvním použití) – je součástí odkazu, který společenství posílá dál. */
function referral_code(array $t): string
{
    if (($t['ref_code'] ?? '') !== '') {
        return $t['ref_code'];
    }
    do {
        $code = substr(strtr(base64_encode(random_bytes(8)), ['+' => '', '/' => '', '=' => '']), 0, 8);
    } while (strlen($code) < 8 || pq('SELECT 1 FROM tenants WHERE ref_code = ?', [$code])->fetchColumn());
    pq('UPDATE tenants SET ref_code = ? WHERE slug = ?', [$code, $t['slug']]);
    return $code;
}
function referral_link(array $t): string
{
    return platform_url('/') . '?ref=' . referral_code($t);
}
/** Společenství, kterému kód patří (jen běžný web, ne ukázka). */
function referral_owner(string $code): ?array
{
    if (!preg_match('/^[A-Za-z0-9]{8}$/', $code)) {
        return null;
    }
    $t = pq('SELECT * FROM tenants WHERE ref_code = ? AND demo = 0', [$code])->fetch();
    return $t ?: null;
}
/** Zapíše, že nové společenství přišlo na doporučení; samo sebe (stejný kontaktní e-mail) doporučit nejde. */
function referral_register(string $code, array $new): void
{
    $ref = referral_owner($code);
    if (!$ref || $ref['slug'] === $new['slug'] || ($ref['owner_email'] !== '' && strcasecmp($ref['owner_email'], (string) $new['owner_email']) === 0)) {
        return;
    }
    // Od 2027 bez slevy z faktury: obě společenství dostanou kredit služeb, až nové poprvé zaplatí edici (referral_reward).
    pq('UPDATE tenants SET referred_by = ? WHERE slug = ?', [$ref['slug'], $new['slug']]);
    pq('INSERT OR IGNORE INTO referrals (referrer, referred, referred_name, created_at) VALUES (?,?,?,?)', [$ref['slug'], $new['slug'], $new['name'], date('Y-m-d H:i:s')]);
}
// ---------- Sleva na první rok (doporučení domem i doporučitelem z Obchodu) ----------

/** Text slevy pro nové společenství: „500 Kč na Standard nebo 1 000 Kč na Premium“. */
function welcome_text(int $std, int $prem): string
{
    if ($std && $std === $prem) {
        return money_czk($std);   // stejná sleva v obou edicích (od 2027): bez rozepisování po edicích
    }
    return implode(' nebo ', array_filter([$std ? money_czk($std) . ' na Standard' : '', $prem ? money_czk($prem) . ' na Premium' : '']));
}
/** Poznámka po kliknutí na odkaz doporučení (HTML, escapované): kdo doporučuje a jakou slevu na první rok dostanete. '' = bez doporučení. */
function referral_note(): string
{
    if (!empty($_SESSION['promo']['name'])) {
        $who = (string) $_SESSION['promo']['name'];
        $w = welcome_text((int) ($_SESSION['promo']['discount'] ?? 0), (int) ($_SESSION['promo']['discount_premium'] ?? 0));
        return 'Web Vám doporučuje <strong>' . e($who) . '</strong>' . ($w !== '' ? ' – na první rok máte slevu ' . e($w) . bez_dph(' (bez DPH)') . ', od druhého roku platí běžná cena.' : '.');
    }
    if (!empty($_SESSION['ref']['name'])) {
        $w = pset_int('referral_welcome', 0, 100000);
        return 'Doporučilo Vás <strong>' . e((string) $_SESSION['ref']['name']) . '</strong>' . ($w ? ' – po první platbě za edici dostanete ' . e(money_czk($w)) . ' do kreditu služeb (na AI, kontroly katastru, SMS a další služby).' : '.');
    }
    return '';
}
/** Sleva na první rok z odkazu v této návštěvě (ještě před registrací): [částka, kdo doporučuje]. */
function session_welcome(string $edition): array
{
    if (!in_array($edition, ['standard', 'premium'], true)) {
        return [0, ''];
    }
    if (!empty($_SESSION['promo']['name'])) {
        return [(int) ($_SESSION['promo'][$edition === 'premium' ? 'discount_premium' : 'discount'] ?? 0), (string) $_SESSION['promo']['name']];
    }
    return [0, ''];   // doporučení domem: od 2027 kredit služeb po první platbě, ne sleva z ceny
}
/**
 * Cena na první rok po slevě z doporučení (u ceny edice): přeškrtnutá běžná cena, cena prvního roku a upozornění,
 * že od druhého roku se účtuje běžná cena platná v den prodloužení. '' = bez slevy.
 */
function welcome_price_html(int $price, int $welcome, string $who): string
{
    $welcome = min($welcome, $price);
    if ($price <= 0 || $welcome <= 0) {
        return '';
    }
    return '<p class="price-welcome"><span class="price-welcome-now"><s>' . e(money_czk($price)) . '</s> <strong>' . e(money_czk($price - $welcome)) . '</strong> za první rok</span>'
        . '<span>Díky doporučení' . ($who !== '' ? ' (' . e($who) . ')' : '') . ' sleva ' . e(money_czk($welcome)) . bez_dph() . '. Platí jen pro první roční platbu; od druhého roku se účtuje běžná cena edice platná v den prodloužení.</span></p>';
}
/** Nové společenství dostane slevu na první roční platbu za edici; $from = kdo ho doporučil (zobrazí se v administraci a na faktuře). */
function welcome_grant(string $slug, int $std, int $prem, string $from): void
{
    if ($std <= 0 && $prem <= 0) {
        return;
    }
    pq('UPDATE tenants SET welcome_std = ?, welcome_prem = ?, welcome_used = 0, welcome_from = ? WHERE slug = ? AND welcome_used = 0', [$std, $prem, mb_substr($from, 0, 120), $slug]);
}
/** Sleva na první rok pro danou edici: jen dokud web nemá žádnou zaplacenou platbu za edici. */
function welcome_for(array $t, string $edition): int
{
    if ((int) ($t['welcome_used'] ?? 1) || !in_array($edition, ['standard', 'premium'], true)) {
        return 0;
    }
    $v = (int) ($edition === 'premium' ? ($t['welcome_prem'] ?? 0) : ($t['welcome_std'] ?? 0));
    if ($v <= 0 || pq("SELECT 1 FROM payments WHERE tenant = ? AND kind = 'service' AND status = 'paid' LIMIT 1", [$t['slug']])->fetchColumn()) {
        return 0;
    }
    return $v;
}

/**
 * Odměna za doporučení (od 2027 kredit služeb, ne sleva z faktury – tržba za edice zůstává celá): ve chvíli, kdy doporučené
 * společenství poprvé zaplatí roční edici, dostane doporučující referral_reward a nové referral_welcome Kč kreditu služeb
 * (platí credit_valid_months měsíců). Za každé doporučené společenství jen jednou.
 */
function referral_reward(array $paid, array $payment): void
{
    $r = pq("SELECT * FROM referrals WHERE referred = ? AND rewarded_at = ''", [$paid['slug']])->fetch();
    $amount = pset_int('referral_reward', 0, 100000);
    $welcome = pset_int('referral_welcome', 0, 100000);
    if (!$r || ($amount === 0 && $welcome === 0) || !function_exists('credit_add')) {
        return;
    }
    $ref = tenant_row($r['referrer']);
    if (!$ref) {
        return;
    }
    pq('UPDATE referrals SET rewarded_at = ?, amount = ? WHERE id = ?', [date('Y-m-d H:i:s'), $amount, $r['id']]);
    if ($amount) {
        credit_add($ref['slug'], $amount * 100, 'bonus', 'Odměna za doporučení: ' . $paid['name'], 'provozovatel');
    }
    if ($welcome) {
        credit_add($paid['slug'], $welcome * 100, 'bonus', 'Uvítací kredit – doporučení od ' . $ref['name'], 'provozovatel');
    }
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Odměna za doporučení', $ref['slug'] . ' · +' . $amount . ' Kč kreditu, ' . $paid['slug'] . ' · +' . $welcome . ' Kč kreditu']);
    if ($amount && $ref['owner_email'] !== '') {
        platform_mail($ref['owner_email'], 'Odměna za doporučení: ' . money_czk($amount) . ' kreditu – ' . $ref['name'], "Dobrý den,\n\nspolečenství " . $paid['name'] . ", které jste nám doporučili, si zaplatilo edici. Děkujeme!\n"
            . "Webu " . $ref['name'] . " jsme připsali " . money_czk($amount) . " do kreditu služeb – můžete ho použít na AI, kontroly katastru, SMS a další služby. Kredit platí " . credit_setting('credit_valid_months') . " měsíců.\n\nPřehled doporučení: " . tenant_url($ref, '/admin/predplatne') . '#doporuceni');
    }
    if ($welcome && $paid['owner_email'] !== '') {
        platform_mail($paid['owner_email'], 'Uvítací kredit ' . money_czk($welcome) . ' – ' . $paid['name'], "Dobrý den,\n\ndíky doporučení od " . $ref['name'] . " jsme webu " . $paid['name'] . " připsali " . money_czk($welcome)
            . " do kreditu služeb – na AI, kontroly katastru, SMS a další služby. Kredit platí " . credit_setting('credit_valid_months') . " měsíců.\n\nKredit služeb: " . tenant_url($paid, '/admin/kredit') . "\n");
    }
}

/**
 * Přehled doporučení jednoho společenství: každé doporučené s aktuálním stavem a souhrn.
 * Stavy: registered (jen se zaregistrovalo), trying (zkouší placené funkce), ordered (objednalo edici, čeká se na platbu),
 * converted (zaplatilo – kredit připsán), gone (web už neexistuje).
 */
function referral_overview(array $t): array
{
    $rows = [];
    $reward = pset_int('referral_reward', 0, 100000);
    foreach (pq('SELECT * FROM referrals WHERE referrer = ? ORDER BY id DESC', [$t['slug']])->fetchAll() as $r) {
        $ref = tenant_row($r['referred']);
        $state = 'registered';
        $note = '';
        if ($r['rewarded_at'] !== '') {
            $state = 'converted';
        } elseif (!$ref) {
            $state = 'gone';
        } else {
            if (pq("SELECT 1 FROM payments WHERE tenant = ? AND kind = 'service' AND status IN ('pending','claimed') LIMIT 1", [$ref['slug']])->fetchColumn()) {
                $state = 'ordered';
            } elseif (pq('SELECT 1 FROM feature_trials WHERE tenant = ? AND ends >= ? LIMIT 1', [$ref['slug'], date('Y-m-d')])->fetchColumn()) {
                $state = 'trying';
            }
        }
        $rows[] = $r + ['state' => $state, 'note' => $note];
    }
    $converted = array_filter($rows, fn($r) => $r['state'] === 'converted');
    $used = (int) pq("SELECT COALESCE(SUM(discount), 0) FROM payments WHERE tenant = ? AND status = 'paid'", [$t['slug']])->fetchColumn();
    return ['rows' => $rows, 'clicks' => (int) ($t['ref_clicks'] ?? 0), 'registered' => count($rows), 'converted' => count($converted),
        'earned' => array_sum(array_map(fn($r) => (int) $r['amount'], $converted)), 'used' => $used, 'credit' => (int) ($t['credit'] ?? 0), 'reward' => $reward];
}
const REFERRAL_STATES = ['registered' => ['Zaregistrovalo se', 'new'], 'trying' => ['Zkouší placené funkce', 'in_progress'], 'ordered' => ['Objednalo edici, čeká se na platbu', 'in_progress'],
    'converted' => ['Zaplatilo – kredit připsán', 'done'], 'gone' => ['Web už neexistuje', 'new']];

// ---------- Úložiště navíc: balíčky nad limit edice, placené na rok ----------

/** Kolik MB navíc má web právě zaplaceno. */
function storage_extra_mb(?array $t): int
{
    return $t && ($t['storage_until'] ?? '') !== '' && $t['storage_until'] >= date('Y-m-d') ? (int) $t['storage_extra'] : 0;
}
function storage_payment(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'storage' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}
/** Objednávka balíčků úložiště na rok; 'item' nese počet MB. Platí pro celý počet balíčků (nahrazuje dosavadní). */
function storage_order(array $t, int $packs): ?array
{
    $packs = max(1, min(20, $packs));
    $mb = $packs * pset_int('storage_pack_mb', 1, 100000);
    $amount = $packs * pset_int('price_storage', 0, 1000000);
    if ($p = storage_payment($t)) {
        if ($p['status'] === 'claimed') {
            return $p;
        }
        pq('UPDATE payments SET amount = ?, item = ? WHERE id = ?', [$amount, (string) $mb, $p['id']]);
        return pq('SELECT * FROM payments WHERE id = ?', [$p['id']])->fetch();
    }
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item) VALUES (" . vat_rate_now() . ",?,?,12,?,'storage',?)", [$t['slug'], $amount, date('Y-m-d H:i:s'), (string) $mb]);
    $id = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $id), $id]);
    return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch();
}

// ---------- Jednorázový převod obsahu ze starého webu ----------

/** Co lze převést (klíč => popis) a v jakém stavu může objednávka být. */
const MIGRATION_SCOPE = ['aktuality' => 'Aktuality a oznámení', 'dokumenty' => 'Dokumenty ke stažení (PDF, Word, Excel)', 'kontakty' => 'Kontakty na výbor a správce', 'stranky' => 'Texty stránek (o domě, domovní řád…)', 'fotky' => 'Fotografie'];
const MIGRATION_ACCESS = ['public' => 'Vše je na starém webu veřejně vidět', 'login' => 'Část je za přihlášením – přístup pošleme e-mailem', 'export' => 'Máme export nebo zálohu, pošleme ji'];
const MIGRATION_STATUS = ['ordered' => 'čeká na platbu', 'paid' => 'zaplaceno, pracujeme na převodu', 'done' => 'hotovo', 'cancelled' => 'zrušeno'];

/** Obsah ze starého webu už je převedený: hotová objednávka převodu, nebo import obsahu v konzoli. Vrací datum, nebo ''. */
function tenant_migrated(string $slug): string
{
    $m = pq("SELECT done_at FROM migrations WHERE tenant = ? AND status = 'done' ORDER BY id DESC LIMIT 1", [$slug])->fetchColumn();
    if ($m) {
        return substr((string) $m, 0, 10);
    }
    try {
        $st = tenant_pdo($slug)->prepare("SELECT value FROM settings WHERE `key` = 'content_imported_at'");
        $st->execute();
        if ($v = (string) $st->fetchColumn()) {
            return $v;
        }
    } catch (Throwable $e) {
    }
    // Weby převedené dřív, než se import začal značit: poznají se podle záznamu v konzoli.
    $log = pq("SELECT at FROM platform_log WHERE action = 'Import obsahu' AND (detail = ? OR detail LIKE ?) ORDER BY id LIMIT 1", [$slug, $slug . ' ·%'])->fetchColumn();
    return $log ? substr((string) $log, 0, 10) : '';
}
/** Poslední nezrušená objednávka převodu tohoto webu (nebo null). */
function migration_row(string $slug): ?array
{
    $m = pq("SELECT * FROM migrations WHERE tenant = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$slug])->fetch();
    return $m ?: null;
}
function migration_payment(?array $m): ?array
{
    $p = $m && $m['payment_id'] ? pq('SELECT * FROM payments WHERE id = ?', [$m['payment_id']])->fetch() : null;
    return $p ?: null;
}
/**
 * Příloha k objednávce převodu (export ze starého webu nebo z portálu správce): uloží se mimo veřejné soubory a mimo
 * zálohy do storage/prevody/, stáhnout ji může jen hlavní správce; po dokončení převodu se smaže (obsahuje osobní údaje).
 */
const MIGRATION_EXPORT_EXT = ['zip', '7z', 'rar', 'pdf', 'xlsx', 'xls', 'csv', 'json', 'xml', 'docx', 'doc', 'odt', 'ods', 'txt'];
function migration_export_dir(): string
{
    $d = ROOT_STORAGE . '/prevody';
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
        @file_put_contents($d . '/.htaccess', "Require all denied\n");
    }
    return $d;
}
/** Uloží nahraný export; vrací [soubor, původní název], nebo text chyby. */
function migration_export_store(array $f, string $slug): array|string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Soubor je větší, než server přijme (' . ini_get('upload_max_filesize') . '). Rozdělte ho, nebo vložte odkaz ke stažení (OneDrive, Google Disk, Úschovna…).'
            : 'Soubor se nepodařilo nahrát.';
    }
    $orig = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 150);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, MIGRATION_EXPORT_EXT, true)) {
        return 'Export nahrajte jako ' . implode(', ', MIGRATION_EXPORT_EXT) . '.';
    }
    $name = $slug . '-' . bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file((string) $f['tmp_name'], migration_export_dir() . '/' . $name) && !@rename((string) $f['tmp_name'], migration_export_dir() . '/' . $name)) {
        return 'Soubor se nepodařilo uložit.';
    }
    return [$name, $orig];
}
/** Odkud se převádí: adresa starého webu, nebo „přiložený export“. */
function migration_source(array $m): string
{
    return $m['url'] === 'export' ? 'přiloženého exportu' . (($m['export_name'] ?? '') !== '' ? ' (' . $m['export_name'] . ')' : '') : (string) $m['url'];
}
function migration_export_delete(array $m): void
{
    if (($m['export_file'] ?? '') !== '' && preg_match('/^[a-z0-9-]+\.[a-z0-9]+$/', $m['export_file'])) {
        @unlink(migration_export_dir() . '/' . $m['export_file']);
    }
    pq("UPDATE migrations SET export_file = '' WHERE id = ?", [$m['id']]);
}
/** Založí objednávku a výzvu k platbě. */
function migration_order(array $t, array $in): array
{
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item) VALUES (" . vat_rate_now() . ",?,?,0,?,'migration',?)", [$t['slug'], migration_price($t), date('Y-m-d H:i:s'), mb_substr($in['url'], 0, 150)]);
    $pid = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $pid), $pid]);
    // Zakládající dům má převod zdarma: bez výzvy k platbě, rovnou „pracujeme na převodu“.
    $free = migration_price($t) === 0;
    if ($free) {
        pq("UPDATE payments SET status = 'paid', paid_at = ?, confirmed_by = 'převod zdarma' WHERE id = ?", [date('Y-m-d H:i:s'), $pid]);
    }
    pq('INSERT INTO migrations (tenant, url, scope, access, note, contact_name, contact_email, contact_phone, payment_id, created_at, export_file, export_name, export_url) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$t['slug'], $in['url'], $in['scope'], $in['access'], $in['note'], $in['contact_name'], $in['contact_email'], $in['contact_phone'], $pid, date('Y-m-d H:i:s'),
            $in['export_file'] ?? '', $in['export_name'] ?? '', $in['export_url'] ?? '']);
    if ($free) {
        pq("UPDATE migrations SET status = 'paid' WHERE payment_id = ?", [$pid]);
    }
    return migration_row($t['slug']);
}

// ---------- AI Plus: placený doplněk s vyšším měsíčním limitem AI pomocníka ----------

/**
 * Spotřeba AI všech webů za měsíc: [použití, vstupní tokeny, výstupní tokeny, odhad Kč, [slug => [název, použití, in, out, Kč]]].
 */
function ai_cost_overview(?string $ym = null): array
{
    $ym ??= date('Y-m');
    $rows = [];
    $tot = [0, 0, 0, 0.0];
    foreach (pq('SELECT slug, name FROM tenants ORDER BY name')->fetchAll() as $t) {
        try {
            $pdo = tenant_pdo($t['slug']);
        } catch (Throwable $e) {
            continue;
        }
        $get = function (string $k) use ($pdo): int { $st = $pdo->prepare('SELECT value FROM settings WHERE `key` = ?'); $st->execute([$k]); return (int) $st->fetchColumn(); };
        $uses = $get('ai_used_' . $ym);
        $in = $get('ai_tin_' . $ym);
        $out = $get('ai_tout_' . $ym);
        if ($uses + $in + $out === 0) {
            continue;
        }
        // Od 12/2026 se ukládá skutečný náklad podle modelu domu; dřívější měsíce podle ceníku Opusu.
        $mczk = $get('ai_mczk_' . $ym);
        $czk = $mczk > 0 ? $mczk / 1000 : ai_cost_czk($in, $out, 'claude-opus-5-5');
        $rows[$t['slug']] = [$t['name'], $uses, $in, $out, $czk];
        $tot = [$tot[0] + $uses, $tot[1] + $in, $tot[2] + $out, $tot[3] + $czk];
    }
    uasort($rows, fn($a, $b) => $b[4] <=> $a[4] ?: $b[2] <=> $a[2]);
    return [...$tot, $rows];
}
/** Rozpracovaná objednávka AI kreditů (nebo null). */
function ai_credits_payment(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'aicredits' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}
/**
 * Orientační spotřeba kreditů (odhad z velikosti požadavků při cenách tokenů Opus 5.5 a přirážce 3×; skutečnost závisí
 * na délce textů a dokumentů domu): [co, kolik kreditů].
 */
const AI_CREDIT_EXAMPLES = [['text pro výbor (oznámení, pozvánka, odpověď na hlášení)', 'asi 2'], ['otázka AI asistentovi', 'asi 3'],
    ['přečtení nahraného dokumentu', 'asi 4'], ['zápis ze schůze z přepisu', '15–20']];
/** Doporučení pro běžný provoz: [velikost domu, kolik kreditů ročně]. */
const AI_CREDIT_ADVICE = [['malý dům (do 20 bytů), AI hlavně výbor', '300 kreditů vystačí zhruba na rok'],
    ['střední dům (20–60 bytů), výbor i asistent pro obyvatele', '1 000 kreditů zhruba na rok'],
    ['velký dům nebo hodně dotazů obyvatel', '1 000 kreditů na půl roku až rok – spotřebu vidíte ve výpisu kreditu']];
function ai_plus_active(?array $t): bool
{
    return $t && ($t['ai_until'] ?? '') !== '' && $t['ai_until'] >= date('Y-m-d');
}
function ai_payment(array $t): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'ai' AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug']])->fetch();
    return $p ?: null;
}

/** Z toho, co člověk napsal do pole adresy, nechá jen název: pevnou část (doménu) i protokol odstraní. */
function slug_input(string $v): string
{
    $v = strtolower(trim(preg_replace('~^https?://~i', '', trim($v))));
    foreach (array_unique([platform_main_domain(), platform_domain()]) as $fixed) {
        $v = preg_replace('~' . preg_quote($fixed, '~') . '(:\d+)?~', '', $v);
    }
    return trim(substr(preg_replace('/-{2,}/', '-', preg_replace('/[^a-z0-9-]/', '', preg_replace('~[\s_./]+~', '-', ascii_text($v)))), 0, 39), '-');
}

// ---------- Vlastní certifikát HTTPS pro vlastní doménu společenství ----------
// Aplikace certifikát jen přijme, zkontroluje a uloží do storage/certs/<doména>/. Používat ho musí webový server (viz README).

function cert_dir(string $domain): string
{
    return ROOT_STORAGE . '/certs/' . $domain;
}
/**
 * Zkontroluje certifikát a soukromý klíč pro danou doménu. Vrací údaje o certifikátu, nebo text chyby.
 * Klíč chráněný heslem se nepřijímá – server by ho neuměl načíst.
 */
function cert_check(string $certPem, string $keyPem, string $domain): array|string
{
    if (!function_exists('openssl_x509_read')) {
        return 'Na serveru chybí rozšíření OpenSSL, certifikát nejde zkontrolovat.';
    }
    $certPem = trim(str_replace("\r", '', $certPem)) . "\n";
    $keyPem = trim(str_replace("\r", '', $keyPem)) . "\n";
    if (!str_contains($certPem, '-----BEGIN CERTIFICATE-----') || !($cert = @openssl_x509_read($certPem))) {
        return 'Certifikát se nepodařilo přečíst. Vložte ho ve formátu PEM (začíná řádkem -----BEGIN CERTIFICATE-----), nejlépe celý řetězec včetně mezilehlých certifikátů.';
    }
    if (str_contains($keyPem, 'ENCRYPTED')) {
        return 'Soukromý klíč je chráněný heslem. Nahrajte klíč bez hesla.';
    }
    if (!preg_match('/-----BEGIN (RSA |EC )?PRIVATE KEY-----/', $keyPem) || !($key = @openssl_pkey_get_private($keyPem))) {
        return 'Soukromý klíč se nepodařilo přečíst. Vložte ho ve formátu PEM (začíná řádkem -----BEGIN PRIVATE KEY-----).';
    }
    if (!openssl_x509_check_private_key($cert, $key)) {
        return 'Soukromý klíč nepatří k tomuto certifikátu.';
    }
    $info = openssl_x509_parse($cert) ?: [];
    $names = [];
    foreach (explode(',', (string) ($info['extensions']['subjectAltName'] ?? '')) as $part) {
        if (preg_match('/^\s*DNS:(.+)$/', $part, $m)) {
            $names[] = strtolower(trim($m[1]));
        }
    }
    if (!$names && !empty($info['subject']['CN'])) {
        $names[] = strtolower((string) $info['subject']['CN']);
    }
    $covers = function (string $host) use ($names): bool {
        foreach ($names as $n) {
            if ($n === $host || (str_starts_with($n, '*.') && substr($host, strpos($host, '.') + 1) === substr($n, 2))) {
                return true;
            }
        }
        return false;
    };
    if (!$covers($domain)) {
        return 'Certifikát není vydaný pro doménu ' . $domain . ' (je pro: ' . implode(', ', array_slice($names, 0, 6)) . ').';
    }
    $to = (int) ($info['validTo_time_t'] ?? 0);
    if ($to < time()) {
        return 'Platnost certifikátu skončila ' . date('j. n. Y', $to) . '.';
    }
    if ((int) ($info['validFrom_time_t'] ?? 0) > time() + 86400) {
        return 'Certifikát ještě nezačal platit.';
    }
    return ['cert' => $certPem, 'key' => $keyPem, 'valid_to' => date('Y-m-d', $to), 'names' => $names, 'www' => $covers('www.' . $domain),
        'issuer' => (string) ($info['issuer']['O'] ?? $info['issuer']['CN'] ?? ''), 'self_signed' => ($info['subject'] ?? []) == ($info['issuer'] ?? [])];
}
function cert_store(string $domain, array $checked): void
{
    $dir = cert_dir($domain);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    @file_put_contents(ROOT_STORAGE . '/certs/index.html', '');
    // Nejdřív do dočasných souborů a pak přejmenovat, aby server nikdy nenačetl napůl zapsaný soubor nebo nový certifikát se starým klíčem.
    foreach (['fullchain.pem' => $checked['cert'], 'privkey.pem' => $checked['key']] as $name => $content) {
        $tmp = $dir . '/.' . $name . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, $content);
        chmod($tmp, $name === 'privkey.pem' ? 0640 : 0644);
        rename($tmp, $dir . '/' . $name);
    }
}
/** Údaje o uloženém certifikátu domény (bez klíče), nebo null. */
function cert_info(string $domain): ?array
{
    $file = cert_dir($domain) . '/fullchain.pem';
    if ($domain === '' || !is_file($file) || !function_exists('openssl_x509_parse') || !($info = @openssl_x509_parse((string) file_get_contents($file)))) {
        return null;
    }
    $to = (int) ($info['validTo_time_t'] ?? 0);
    return ['valid_to' => date('Y-m-d', $to), 'days' => (int) floor(($to - time()) / 86400), 'issuer' => (string) ($info['issuer']['O'] ?? $info['issuer']['CN'] ?? ''),
        'uploaded' => date('Y-m-d H:i', (int) filemtime($file)), 'self_signed' => ($info['subject'] ?? []) == ($info['issuer'] ?? [])];
}
function cert_remove(string $domain): void
{
    foreach (glob(cert_dir($domain) . '/{,.}*.pem*', GLOB_BRACE) ?: [] as $f) {
        @unlink($f);
    }
    @rmdir(cert_dir($domain));
}
/** Přijme certifikát z formuláře (soubory nebo vložený text) pro doménu společenství. Vrací zprávu pro uživatele a zda se povedlo. */
function cert_upload(array $t): array
{
    $domain = $t['custom_domain'] !== '' ? $t['custom_domain'] : $t['domain_request'];
    if ($domain === '') {
        return [false, 'Společenství nemá nastavenou vlastní doménu.'];
    }
    $read = function (string $field): string {
        $f = $_FILES[$field . '_file'] ?? null;
        if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && $f['size'] <= 200000) {
            return (string) file_get_contents($f['tmp_name']);
        }
        return mb_substr((string) ($_POST[$field] ?? ''), 0, 200000);
    };
    $checked = cert_check($read('cert'), $read('key'), $domain);
    if (is_string($checked)) {
        return [false, $checked];
    }
    cert_store($domain, $checked);
    return [true, 'Certifikát pro ' . $domain . ' je uložen, platí do ' . cz_date($checked['valid_to']) . '.'
        . ($checked['www'] ? '' : ' Pozor: nepokrývá adresu www.' . $domain . '.') . ($checked['self_signed'] ? ' Je podepsaný sám sebou, prohlížeče před ním budou varovat.' : ''), $domain];
}
/** Tři týdny před koncem platnosti nahraného certifikátu upozorní kontaktní osobu (nejvýše jednou za 10 dní). */
function cert_reminders(): void
{
    foreach (pq("SELECT * FROM tenants WHERE custom_domain <> ''")->fetchAll() as $t) {
        $c = cert_info($t['custom_domain']);
        if (!$c || $c['days'] > 21 || pq("SELECT 1 FROM tenant_notices WHERE tenant = ? AND kind = 'cert' AND at >= ?", [$t['slug'], date('Y-m-d H:i:s', time() - 10 * 86400)])->fetchColumn()) {
            continue;
        }
        tenant_notify($t, 'cert', 'Končí platnost certifikátu – ' . $t['custom_domain'], "Dobrý den,\n\ncertifikát HTTPS, který jste nahráli pro doménu " . $t['custom_domain'] . ", "
            . ($c['days'] < 0 ? 'už neplatí' : 'platí jen do ' . cz_date($c['valid_to'])) . ".\nNový nahrajte po přihlášení v části Předplatné: " . tenant_url(['custom_domain' => ''] + $t, '/admin/predplatne')
            . "\n\nBez platného certifikátu budou prohlížeče návštěvníky před webem varovat.");
    }
}

// ---------- Připravované funkce a zájem o ně ----------

/** klíč → [název, popis, předpokládaná cena nebo ''] – funkce, které ještě nejsou hotové; zájem o ně se sbírá tlačítkem. */
/**
 * Připravované funkce: klíč => [název, popis, kde a za kolik budou, krátký název do menu administrace].
 * Edice a ceny jsou předběžné – slouží k tomu, aby zájem odpovídal skutečné nabídce.
 */
const PLANNED_FEATURES = [
    // Nejdřív to, co je hotové a čeká jen na zájem (28. 12. 2026).
    'mobilni-aplikace' => ['Aplikace v App Store a Google Play', 'Web domu jako aplikace, kterou obyvatelé najdou v obchodě se svým telefonem.', 'aplikace zdarma ve všech edicích · upozornění do telefonu od edice Standard', 'Mobilní aplikace'],
    'ai-zapis-nahravka' => ['Zápis ze shromáždění z nahrávky', 'Nahrajete zvukový záznam schůze a AI z něj připraví zápis. (Zápis z poznámek a z nahraného přepisu už funguje.)', 'všechny edice · z kreditu služeb', 'Zápis z nahrávky'],
    'sms' => ['SMS upozornění', 'Důležitá oznámení a pozvánky i vlastníkům, kteří nečtou e-mail.', 'z kreditu služeb · 1,50 Kč za SMS, v Premium 100 SMS ročně v ceně', 'SMS upozornění'],
    'dopisy' => ['Dopisy poštou z webu', 'Pozvánku, hlasování nebo vyúčtování pošlete z webu jako papírový dopis tomu, kdo nechce e-mail.', 'všechny edice · z kreditu služeb · {dopis_obyc} za obyčejný dopis, {dopis_dop} za doporučený', 'Dopisy poštou'],
    'katastr' => ['Hlídání změn v katastru', 'Web sám pozná, že se u jednotky změnil vlastník, a upozorní výbor.', 'všechny edice · plánovaný způsob: hlídání zdarma, 120 Kč za výpis jen když u jednotky probíhá řízení · do jeho spuštění 120 Kč za každou kontrolu listu vlastnictví', 'Hlídání katastru'],
    'insolvence' => ['Hlídání insolvencí a exekucí', 'Upozornění, když se vlastník ocitne v insolvenčním rejstříku, aby výbor stihl přihlásit pohledávku.', 'Standard i Premium · v ceně', 'Hlídání insolvencí'],
    'bankid' => ['Hlasování s bankovní identitou', 'Ověření hlasujícího přes banku pro rozhodnutí, kde záleží na průkaznosti.', 'z kreditu služeb · 19 Kč za ověřený hlas', 'Bankovní identita'],
    'prihlaseni' => ['Přihlášení přes Google', 'Obyvatelé se přihlásí účtem, který už mají, a nemusí si pamatovat další heslo.', 'všechny edice · v ceně', 'Přihlášení přes Google'],
    'banky-api' => ['Přímé napojení dalších bank', 'Pohyby z účtu u České spořitelny, KB, ČSOB, Raiffeisenbank nebo MONETA se budou stahovat samy, jako dnes u Fio.', 'Premium · v ceně, bez poplatků za platbu', 'Napojení dalších bank'],
    // Návrh #21: druhý způsob ověření vedle bankovní identity – až stát ověřování přes svou peněženku otevře i soukromým službám.
    'eudi' => ['Ověření totožnosti občankou v mobilu', 'Hlasující se ověří občanským průkazem v telefonu (eDoklady, evropská peněženka digitální identity) – i bez bankovní identity.', 'edici a cenu upřesníme podle podmínek, za kterých stát ověřování zpřístupní', 'Občanka v mobilu'],
    // Doplněno 28. 12. 2026: co je rozmyšlené nebo hotové a v oddílu chybělo.
    'exekuce' => ['Ověření vlastníka v evidenci exekucí', 'Než začnete vymáhat dluh, zjistíte, jestli vlastník nemá exekuce.', 'všechny edice · z kreditu služeb · 99 Kč za dotaz', 'Evidence exekucí'],
    'datova-schranka' => ['Napojení datové schránky', 'Zprávy z datové schránky se na webu objeví samy. Dnes je do Úřední pošty nahrajete ze souboru.', 'Premium', 'Datová schránka'],
    'spravcovske-programy' => ['Napojení na další programy správců', 'Předpisy a platby z programů DOMUS nebo INTEGRI rovnou u bytu, jako dnes z POHODY.', 'předběžně Premium · cenu upřesníme', 'Programy správců'],
    'odecty-firem' => ['Odečty stažené od odečtové firmy', 'Web si stavy vodoměrů a měřičů tepla stáhne sám. Dnes je firma musí poslat, nebo je nahrajete ze souboru.', 'edici a cenu upřesníme podle podmínek odečtových firem', 'Odečty od firem'],
    'prihlaseni-dalsi' => ['Přihlášení přes Apple a Microsoft', 'Pro ty, kdo nemají účet Google a nechtějí si pamatovat další heslo.', 'předběžně všechny edice · v ceně', 'Další přihlášení'],
];
/** Které funkce beta programu „připravovanou“ funkci nahrazují: jakmile je některá vidět, mezi připravovanými se už nenabízí. */
const PLANNED_BETA = ['sms' => ['sms'], 'dopisy' => ['dopisy'], 'katastr' => ['katastr'], 'insolvence' => ['insolvence'], 'exekuce' => ['exekuce'], 'bankid' => ['bankid'], 'prihlaseni' => ['sso']];
/**
 * Připravované funkce k zobrazení. Na webu domu bez těch, které dům už vidí v betě nebo spuštěné; na veřejném webu služby
 * ($public) bez těch, které už v betě nebo spuštěné jsou (pro kohokoli).
 */
function planned_features(bool $public = false): array
{
    $out = [];
    foreach (PLANNED_FEATURES as $key => $f) {
        $live = false;
        foreach (PLANNED_BETA[$key] ?? [] as $b) {
            if (function_exists('beta_stage') && ($public ? beta_stage($b) === 'on' && beta_ready($b) : beta_visible($b))) {
                $live = true;
            }
        }
        if (!$live) {
            $out[$key] = $f;
        }
    }
    return function_exists('dopis_price_fill') ? dopis_price_fill($out) : $out;
}
/**
 * Podrobný popis připravovaných funkcí pro stránku s detailem:
 * lead = jednou větou, problem = jaký problém řeší, how = co přesně bude dělat, note = cena a omezení.
 * Nepovinně: areas = [skupina => [[kde, co, proč, 'hotovo' | 'první' | '']]] a areas_head = [nadpis, úvod] (bez něj platí nadpis o AI),
 *   state = [štítek místo „zvažujeme“, vysvětlení stavu], links = [cesta na webu služby => text odkazu].
 */
const PLANNED_DETAILS = [
    'ai-zapis-nahravka' => [
        'lead' => 'Schůzi nahrajete na telefon, nahrávku vložíte na web a dostanete návrh zápisu.',
        'problem' => 'Zápis ze shromáždění bývá nejméně oblíbená práce ve výboru. Zapisovatel během schůze nestíhá poslouchat i psát, zápis pak vzniká týdny po schůzi z paměti a vlastníci se dohadují, co kdo vlastně řekl. Dnes už pomocník umí zápis napsat z poznámek nebo z hotového přepisu – přepis si ale musíte obstarat sami.',
        'how' => ['Nahrajete zvukový soubor ze schůze (telefon, diktafon, záznam online schůzky).', 'Služba nahrávku přepíše do textu a rozliší, kdy mluví kdo.', 'AI z přepisu sestaví zápis podle programu: průběh jednání, návrhy, výsledky hlasování, úkoly a termíny.', 'Před spuštěním uvidíte, kolik kreditu služeb zpracování spotřebuje, a potvrdíte ho.', 'Zapisovatel návrh projde, opraví a vytiskne nebo uloží do Dokumentů. Nahrávka se po zpracování smaže.'],
        'note' => 'Bude ve všech edicích a poběží celé automaticky. Platit se bude z předplaceného kreditu služeb podle délky nahrávky (odhadem 100 Kč za hodinu). Když se zpracování technicky nepovede, nic se nestrhne. Výsledek je návrh od umělé inteligence – jeho kvalita závisí na nahrávce a ručně ho nikdo neupravuje, kontrola je na zapisovateli. Účastníci musí o nahrávání vědět.',
    ],
    'sms' => [
        'lead' => 'Důležité zprávy dojdou i těm, kdo e-mail nečtou.',
        'problem' => 'Část vlastníků, hlavně starších, e-maily nečte nebo e-mail vůbec nemá. O odstávce vody, havárii nebo termínu shromáždění se tak dozvědí pozdě a výbor jim musí volat nebo obcházet byty.',
        'how' => ['U oznámení, pozvánky nebo havárie zaškrtnete „poslat i SMS“.', 'Zpráva odejde na telefonní čísla, která mají vlastníci a nájemníci na webu uvedená.', 'Vyberete příjemce: celý dům, jeden vchod, nebo jen ty, kdo nemají e-mail.', 'U každé zprávy uvidíte, komu byla doručena.'],
        'note' => 'Ve všech edicích. Platí se z kreditu služeb podle počtu odeslaných zpráv (1,50 Kč bez DPH za SMS), bez měsíčního paušálu; edice Premium má 100 SMS ročně v ceně.',
    ],
    'dopisy' => [
        'lead' => 'Kdo nechce e-mail ani web, dostane totéž v obálce.',
        'problem' => 'Někteří vlastníci chtějí jen papír. Výbor kvůli nim dopisy tiskne, nadepisuje obálky, stojí frontu na poště a schovává podací lístky.',
        'how' => ['Výbor u zprávy zvolí, komu půjde e-mailem a komu dopisem. Vlastníky bez e-mailu web vybere sám.', 'Web předvyplní adresy a ukáže cenu. Výbor obojí zkontroluje a potvrdí.', 'Do obálky přidáte vlastní PDF, třeba co posílá družstvo nebo správce: pozvánku, plnou moc a další informace.', 'Dopisy vytiskne, vloží do obálek a doručí Česká pošta. Výbor nic netiskne a nikam nechodí.', 'Na webu zůstane datum odeslání, samotný dopis a u doporučeného i podací číslo.'],
        'areas_head' => ['Na co všechno se dopisy hodí', 'Začneme tím, co je označené. O dalším pořadí rozhodne zájem výborů.'],
        'areas' => [
            'Shromáždění' => [
                ['Pozvánka na shromáždění', 'Program, místo a čas přijdou poštou každému, kdo nemá e-mail.', 'Ve stejné obálce může být plná moc i vyúčtování, takže platíte jeden dopis.', 'první'],
                ['Zápis a přijatá usnesení', 'Kdo na shromáždění nebyl, dostane zápis do schránky.', 'Nemusí o něj výbor žádat.', ''],
            ],
            'Hlasování mimo zasedání' => [
                ['Návrh rozhodnutí a hlasovací lístek', 'Vlastník dostane celé znění návrhu a lístek, který podepíše a vrátí výboru.', 'Zákon počítá s vlastnoručním podpisem na listině (§ 1212 občanského zákoníku). Podepsaný lístek výbor zapíše na webu k ostatním hlasům.', ''],
                ['Oznámení výsledku', 'Výsledek i plné znění přijatého rozhodnutí přijde poštou.', 'Výsledek se vlastníkům oznamuje písemně (§ 1213 občanského zákoníku).', ''],
            ],
            'Peníze' => [
                ['Roční vyúčtování', 'Každá jednotka dostane svoje vyúčtování doporučeně, na přání s dodejkou.', 'Výbor doloží, kdy ho odeslal, a s dodejkou i kdy ho vlastník převzal.', 'první'],
                ['Nový předpis záloh', 'Vlastník se dozví, kolik má platit a od kdy.', 'Méně plateb ve staré výši.', ''],
                ['Upomínka a výstraha', 'Dlužníkovi odejde doporučený dopis s podacím číslem.', 'Doklad se hodí, když dluh skončí u soudu.', ''],
            ],
            'Každodenní provoz' => [
                ['Odečty, revize a odstávky', 'Oznámení dostane i ten, kdo v domě nebydlí a nástěnku nevidí.', 'Text předvyplní web, nebo vložíte PDF od technika.', 'první'],
                ['Přivítání nového vlastníka', 'Dopis s kontakty na výbor a pozvánkou na web domu.', 'Část lidí si potom e-mail sama doplní.', ''],
            ],
        ],
        'note' => 'Ve všech edicích. Platí se z kreditu služeb za každý dopis: obyčejný {dopis_obyc}, doporučený {dopis_dop}, s dodejkou {dopis_dod} bez DPH za jeden list. Dopis, který pošta nepřijme, se do kreditu vrátí.',
    ],
    'katastr' => [
        'lead' => 'Web sám pozná, že byt změnil majitele.',
        'problem' => 'Vlastník má změnu nahlásit, ale často to neudělá. Výbor pak posílá pozvánky a předpisy záloh původnímu majiteli, seznam pro hlasování neodpovídá skutečnosti a usnesení se dá kvůli tomu napadnout.',
        'how' => ['Web každý týden zdarma zkontroluje, jestli u některé jednotky domu neprobíhá v katastru řízení (typicky prodej).', 'Jen když řízení probíhá, stáhne výpis z listu vlastnictví a porovná vlastníky a podíly s evidencí. Při změně upozorní výbor e-mailem a v administraci.', 'Jedním kliknutím změnu převezmete do evidence jednotek, včetně hlasovacích podílů.', 'Před shromážděním dostanete přehled změn od posledního hlasování.'],
        'note' => 'Ve všech edicích, bez ročního poplatku: samotné hlídání je zdarma (bezplatné rozhraní ČÚZK). Platí se jen výpis z listu vlastnictví, když u jednotky probíhá řízení – předběžně 120 Kč bez DPH z kreditu služeb (výpis je zpoplatněný státem). Výpis lze stáhnout i kdykoli na vyžádání. Do spuštění tohoto způsobu se platí každá kontrola: 120 Kč bez DPH za list vlastnictví z kreditu služeb, jak uvádí ceník (Kontrola změn v katastru).',
    ],
    'insolvence' => [
        'lead' => 'Upozornění, když se dlužník dostane do insolvence – dokud je čas přihlásit pohledávku.',
        'problem' => 'Na přihlášení pohledávky do insolvenčního řízení má společenství jen dva měsíce od rozhodnutí o úpadku. Když si toho výbor nevšimne, o dlužné zálohy zpravidla přijde a doplatí je ostatní vlastníci.',
        'how' => ['Web denně kontroluje vlastníky jednotek v insolvenčním rejstříku.', 'Při nálezu pošle výboru upozornění s číslem řízení a lhůtou pro přihlášení pohledávky.', 'U jednotky uvidíte stav řízení a dlužnou částku z evidence plateb.', 'Volitelně i hlídání exekucí a zástav zapsaných u jednotky v katastru.'],
        'note' => 'V ceně edice Standard i Premium. Insolvenční rejstřík je veřejný, kontrola se týká jen vlastníků Vašich jednotek.',
    ],
    'bankid' => [
        'lead' => 'Hlasující se ověří přes svou banku – stejně jako na úřadech.',
        'problem' => 'U hlasování mimo zasedání (per rollam) se dá namítnout, že hlasoval někdo jiný než vlastník. U běžných věcí to nevadí, u půjčky, velké rekonstrukce nebo změny stanov ale může spor o platnost stát roky.',
        'how' => ['U vybraného hlasování zapnete ověření bankovní identitou.', 'Vlastník před odesláním hlasu potvrdí totožnost ve svém bankovnictví.', 'K hlasu se uloží záznam, kdo a kdy se ověřil, a přiloží se k protokolu.', 'Ostatní hlasování běží dál bez ověřování, jako dnes.', 'Pro rozhodnutí s velkými důsledky (úvěr, změna stanov) připravujeme i hlas podepsaný elektronickým podpisem přes banku – cenu upřesníme podle nabídky Bankovní identity.'],
        'note' => 'Platí ho společenství z kreditu služeb podle počtu ověření, 19 Kč bez DPH za jedno; vlastníci za ověření nic neplatí. Ověření totožnosti nenahrazuje podpis vlastní rukou, který u per rollam vyžaduje § 1212 občanského zákoníku. Jak hlasovat online podle stanov, popisuje nápověda.',
    ],
    'eudi' => [
        'lead' => 'Vlastník potvrdí, že hlasuje opravdu on, občanským průkazem ve svém telefonu.',
        'problem' => 'Ověření přes bankovní identitu nemá každý – část vlastníků bankovnictví v telefonu nepoužívá nebo jejich banka službu nenabízí. U hlasování, kde záleží na průkaznosti, pak zbývá jen papírový lístek s podpisem.',
        'how' => ['U vybraného hlasování zapnete ověření totožnosti.', 'Vlastník si vybere, zda se ověří přes banku, nebo státní peněženkou digitální identity v telefonu (eDoklady, evropská peněženka EUDI).', 'K hlasu se uloží záznam o ověření, stejně jako u bankovní identity.', 'Ostatní hlasování běží dál bez ověřování, jako dnes.'],
        'note' => 'Zatím jen zvažujeme: záleží na tom, kdy a za jakých podmínek stát umožní ověřování přes svou peněženku i soukromým službám. Když Vás funkce zajímá, dejte nám vědět tlačítkem níže.',
    ],
    'prihlaseni' => [
        'lead' => 'Přihlášení jedním klepnutím účtem Google.',
        'problem' => 'Obyvatelé web otevírají párkrát do roka a heslo si nepamatují. Pak volají výboru, posílají si nové heslo a část z nich to vzdá – a oznámení, dokumenty i hlasování jim unikají.',
        'how' => ['Obyvatel si v Mém účtu jednou propojí svůj účet Google.', 'Příště klepne na „Přihlásit přes Google“ a je přihlášený, bez hesla.', 'Propojit jde jen účet, který na webu domu už existuje – nikdo cizí se tak do webu nedostane.', 'Propojení jde kdykoli zrušit a přihlašovat se zase heslem.'],
        'note' => 'Ve všech edicích v ceně. Od Googlu web nepřebírá nic kromě jména a e-mailu.',
    ],
    'banky-api' => [
        'lead' => 'Platby z účtu u jakékoli velké banky se spárují samy, bez nahrávání výpisů.',
        'problem' => 'S účtem u Fio web stahuje pohyby sám. Domy s účtem u jiné banky musí výpis jednou za čas stáhnout z bankovnictví a nahrát – a když na to výbor zapomene, přehled plateb a nedoplatků neodpovídá.',
        'how' => ['Účet u České spořitelny, Komerční banky, ČSOB, Raiffeisenbank nebo MONETA jednou propojíte s webem a schválíte přístup ve svém bankovnictví.', 'Web pak každý den stáhne nové pohyby a zůstatek.', 'Zálohy se spárují s jednotkami a odchozí platby s fakturami, jako dnes u Fio.', 'Účet se započítá do hospodaření za rok.'],
        'note' => 'V edici Premium v ceně. Napojení přes placené zprostředkovatele s poplatkem z každé platby jsme odmítli – připravujeme přímé napojení na rozhraní bank. Které banky půjdou jako první, záleží na jejich podmínkách. Do té doby funguje nahrání výpisu (CAMT.053, MT940, GPC, CSV).',
    ],
    'mobilni-aplikace' => [
        'lead' => 'Web domu jako aplikace z App Store a Google Play.',
        'problem' => 'Web domu si dnes jde přidat na plochu telefonu a posílá upozornění. Řada lidí ale hledá aplikaci v obchodě a přidání na plochu nezná – a výbor pak vysvětluje postup každému zvlášť.',
        'how' => ['Obyvatelé si aplikaci stáhnou z App Store nebo Google Play.', 'Při prvním spuštění vyberou svůj dům: zadají adresu webu, nebo naskenují QR kód. Pak se přihlásí stejně jako na webu.', 'Upozornění do telefonu chodí přímo z aplikace, pokud je má dům ve své edici (od Standardu).', 'Obsah je stejný jako na webu domu – nic se nevyplňuje dvakrát.'],
        'note' => 'Stažení i používání aplikace je zdarma ve všech edicích; upozornění do telefonu mají domy od edice Standard, stejně jako dnes na webu.',
        'state' => ['hotové, čekáme na zájem SVJ', 'Aplikace pro Android i iPhone máme naprogramované. Do obchodů je dáme, až o ně společenství projeví zájem. Před spuštěním je ještě čeká zkouška na různých telefonech a schválení Googlem a Applem, proto termín neslibujeme.'],
    ],
    'exekuce' => [
        'lead' => 'Jedno kliknutí ukáže, jestli má dlužník exekuce a kdo je vede.',
        'problem' => 'Když vlastník dlouho neplatí zálohy, výbor se rozhoduje, jestli dluh vymáhat. Bez údajů o exekucích neví, kolik dalších věřitelů už na peníze čeká, a může zbytečně platit soud i právníka.',
        'how' => ['U jednotky s dluhem kliknete na ověření v Centrální evidenci exekucí.', 'Předem uvidíte cenu dotazu a potvrdíte ho.', 'Web ukáže, jestli má vlastník exekuce a u kterých exekutorů.', 'Výsledek vidí jen výbor.'],
        'note' => 'Platí se z kreditu služeb, 99 Kč bez DPH za dotaz. Když se dotaz nepovede, nic se nestrhne. Výsledek nenahrazuje radu právníka.',
    ],
    'datova-schranka' => [
        'lead' => 'Zprávy ze schránky se na webu objeví samy, bez stahování a nahrávání.',
        'problem' => 'Do datové schránky společenství chodí zprávy od úřadů a soudů, často s krátkou lhůtou. Přístup do ní mívá jeden člověk, a když je na dovolené nebo ve výboru skončí, zpráva zapadne.',
        'how' => ['Výbor v nastavení své datové schránky jednou povolí přístup naší službě. Heslo nám nedává a povolení může kdykoli zrušit.', 'Web upozorní výbor, že ve schránce čeká nová zpráva.', 'Výbor ji převezme a zpráva se uloží do Úřední pošty. Převzetím je doručená a běží lhůta.', 'AI zprávu shrne a najde lhůtu. Termín potvrdí člověk.'],
        'note' => 'Už dnes můžete zprávu ze schránky stáhnout a nahrát do Úřední pošty, web ji přečte a lhůtu pohlídá. Automatické napojení zákon dovoluje jen přes certifikát služby, ten zatím nemáme a napojení jsme nezkoušeli.',
    ],
    'spravcovske-programy' => [
        'lead' => 'Vlastník uvidí předpis záloh a platby, i když je správce vede v jiném programu.',
        'problem' => 'Správcovská firma vede předpisy a platby ve svém programu a vlastníci k nim nemají přístup. Ptají se proto výboru, výbor se ptá správce a odpověď přijde za několik dní.',
        'how' => ['Správce z programu předá data webu, u DOMUS (ANASOFT) a INTEGRI G5 bez ručního přepisování.', 'Každý vlastník uvidí jen svůj předpis, platby a nedoplatek.', 'Změny se promítnou při dalším předání dat.'],
        'note' => 'Napojení na POHODU už funguje a data z ostatních programů jde nahrát v tabulce (CSV). Napište nám, který program používá Váš správce. Podle toho rozhodneme, čím začít.',
        'links' => ['/funkce#napojeni' => 'S čím je web už napojený'],
    ],
    'odecty-firem' => [
        'lead' => 'Stavy měřidel se na webu objeví samy, bez souborů a bez domlouvání s technikem.',
        'problem' => 'Web dnes umí odečty přijmout, když je odečtová firma sama pošle, nebo když výbor nahraje soubor. Některé firmy ale data neposílají a výbor je každý měsíc stahuje z jejich portálu.',
        'how' => ['Výbor na webu vybere odečtovou firmu a jednou povolí přístup k datům domu.', 'Web si každý měsíc stáhne nové stavy.', 'Obyvatelé dostanou informaci o spotřebě a web upozorní na podezřelý odečet, jako dnes.'],
        'note' => 'Záleží na tom, která firma data takto zpřístupní. Napište nám, která firma odečítá u Vás. Odesílání dat odečtovou firmou a nahrání souboru fungují už dnes.',
    ],
    'prihlaseni-dalsi' => [
        'lead' => 'Přihlášení účtem, který už máte v telefonu nebo v počítači.',
        'problem' => 'Kdo nemá účet Google, přihlašuje se na web heslem nebo odkazem z e-mailu. Část lidí to odradí a přestanou web používat.',
        'how' => ['Obyvatel si v Mém účtu jednou propojí svůj účet Apple nebo Microsoft.', 'Příště na přihlašovací stránce klepne na jeho tlačítko a je přihlášený.', 'Propojit jde jen účet, který už na webu domu existuje, a propojení jde kdykoli zrušit.'],
        'note' => 'Všechny edice, v ceně. Které přihlášení přidáme jako první, určí zájem.',
    ],
];
/** Otisk návštěvníka pro počítání unikátních prokliků; mění se každý den a nedá se z něj zjistit adresa. */
function visitor_hash(): string
{
    return substr(hash('sha256', client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . date('Y-m-d') . '|' . basename((string) (glob(ROOT_STORAGE . '/platform-*.sqlite')[0] ?? ''))), 0, 16);
}
/** Zapíše proklik na detail funkce (roboty nepočítá). */
function feature_view(string $feature, string $tenant = ''): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!isset(PLANNED_FEATURES[$feature]) || $ua === '' || preg_match('~bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless(?!chrome)~i', $ua)) {
        return;
    }
    pq('INSERT INTO feature_views (feature, tenant, visitor, day, at) VALUES (?,?,?,?,?)', [$feature, $tenant, visitor_hash(), date('Y-m-d'), date('Y-m-d H:i:s')]);
}
/** Přehled pro konzoli: prokliky celkem, unikátní návštěvníci (za den), počet společenství a žádosti o zprávu. */
function feature_stats(int $days = 0): array
{
    $out = array_fill_keys(array_keys(PLANNED_FEATURES), ['views' => 0, 'visitors' => 0, 'tenants' => 0, 'notify' => 0, 'last' => '']);
    $since = $days > 0 ? date('Y-m-d', time() - $days * 86400) : '0000-00-00';
    foreach (pq("SELECT feature, COUNT(*) AS views, COUNT(DISTINCT visitor || day) AS visitors, COUNT(DISTINCT NULLIF(tenant, '')) AS tenants, MAX(at) AS last FROM feature_views WHERE day >= ? GROUP BY feature", [$since])->fetchAll() as $r) {
        if (isset($out[$r['feature']])) {
            $out[$r['feature']] = ['views' => (int) $r['views'], 'visitors' => (int) $r['visitors'], 'tenants' => (int) $r['tenants'], 'notify' => 0, 'last' => (string) $r['last']];
        }
    }
    foreach (pq('SELECT feature, COUNT(*) AS n FROM feature_interest WHERE at >= ? GROUP BY feature', [$since . ' 00:00:00'])->fetchAll() as $r) {
        if (isset($out[$r['feature']])) {
            $out[$r['feature']]['notify'] = (int) $r['n'];
        }
    }
    return $out;
}
/** Zapíše zájem; od jednoho společenství (nebo z jedné adresy) se každá funkce počítá jednou. Vrací, zda šlo o nový hlas. */
/**
 * Napojení na programy správy domů a účetnictví (11/2026): stav pro veřejné stránky a sběr požadavků na další.
 * 'done' = hotové, 'consider' = zvažujeme (12/2026: nic neslibujeme, dokud o napojení není doložený zájem). Ostatní programy se jen sbírají (integration_requests).
 */
const INTEGRATIONS = [
    'pohoda' => ['POHODA (Stormware)', 'done', 'Konto bytu z XML exportu: předpis záloh po položkách, pohledávky a platby; export předpisů a plateb do POHODY.'],
    'money' => ['Money S3', 'done', 'Export adresáře, předpisů a plateb (XML).'],
    'flexi' => ['ABRA Flexi', 'done', 'Export adresáře, předpisů a plateb (XML).'],
    'csv' => ['Excel / CSV', 'done', 'Import jednotek, předpisů a stavů účtů s přiřazením sloupců; export do CSV.'],
    'domus' => ['DOMUS (ANASOFT)', 'consider', 'Napojení zvažujeme. Pokud by právě ono rozhodlo o tom, že si web založíte, ozvěte se nám.'],
    'integri' => ['INTEGRI G5', 'consider', 'Napojení zvažujeme. Pokud by právě ono rozhodlo o tom, že si web založíte, ozvěte se nám.'],
];
const INTEGRATION_ASK = ['domus' => 'DOMUS', 'integri' => 'INTEGRI G5', 'domsys' => 'DOMSYS', 'ides' => 'IDES', 'mecom' => 'MECOM', 'money' => 'Money S3 (import)', 'flexi' => 'ABRA Flexi (import)', 'helios' => 'Helios', 'other' => 'Jiný program'];
/** Uloží požadavek na napojení. Vrací chybu, nebo null. Omezení: 5 požadavků za den z jedné adresy. */
function integration_request_add(string $program, string $other, string $what, string $contact, string $tenant = ''): ?string
{
    if (!isset(INTEGRATION_ASK[$program])) {
        return 'Vyberte program.';
    }
    if ($program === 'other' && trim($other) === '') {
        return 'Napište, o jaký program jde.';
    }
    if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return 'E-mail nemá správný tvar (nebo ho nechte prázdný).';
    }
    if ((int) pq('SELECT COUNT(*) FROM integration_requests WHERE ip = ? AND at >= ?', [client_ip(), date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 5) {
        return 'Z Vaší adresy jsme dnes už několik požadavků přijali, děkujeme.';
    }
    pq('INSERT INTO integration_requests (program, other, what, contact, tenant, at, ip) VALUES (?,?,?,?,?,?,?)',
        [$program, mb_substr(trim($other), 0, 100), mb_substr(trim($what), 0, 1000), mb_substr($contact, 0, 190), $tenant, date('Y-m-d H:i:s'), client_ip()]);
    return null;
}
function interest_add(string $feature, string $tenant, string $contact): bool
{
    if (!isset(PLANNED_FEATURES[$feature])) {
        return false;
    }
    $dup = $tenant !== '' ? pq('SELECT 1 FROM feature_interest WHERE feature = ? AND tenant = ?', [$feature, $tenant])->fetchColumn()
        : pq("SELECT 1 FROM feature_interest WHERE feature = ? AND tenant = '' AND ip = ? AND at >= ?", [$feature, client_ip(), date('Y-m-d H:i:s', time() - 30 * 86400)])->fetchColumn();
    if ($dup) {
        return false;
    }
    pq('INSERT INTO feature_interest (feature, tenant, contact, at, ip) VALUES (?,?,?,?,?)', [$feature, $tenant, mb_substr($contact, 0, 190), date('Y-m-d H:i:s'), client_ip()]);
    return true;
}
function interest_counts(): array
{
    $out = array_fill_keys(array_keys(PLANNED_FEATURES), ['tenants' => 0, 'visitors' => 0]);
    foreach (pq("SELECT feature, SUM(tenant <> '') AS tenants, SUM(tenant = '') AS visitors FROM feature_interest GROUP BY feature")->fetchAll() as $r) {
        if (isset($out[$r['feature']])) {
            $out[$r['feature']] = ['tenants' => (int) $r['tenants'], 'visitors' => (int) $r['visitors']];
        }
    }
    return $out;
}

/**
 * Pro webcron: otevře úvodní stránku webů, které dnes ještě neproběhly denní úlohy (první návštěva dne je spouští).
 * Nejvýš $seconds sekund; zbytek dokončí další spuštění. Vrací [spuštěno, zbývá].
 */
function cron_wake_tenants(int $seconds): array
{
    $start = time();
    $woke = 0;
    $todo = [];
    foreach (pq('SELECT * FROM tenants WHERE active = 1 ORDER BY slug')->fetchAll() as $t) {
        try {
            if ((tenant_settings($t['slug'])['last_daily'] ?? '') !== date('Y-m-d')) {
                $todo[] = $t;
            }
        } catch (Throwable $e) {
            continue;
        }
    }
    foreach ($todo as $i => $t) {
        if (time() - $start >= $seconds) {
            return [$woke, count($todo) - $i];
        }
        $ch = curl_init(tenant_url($t, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'spolecnyweb-cron/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        curl_exec($ch);
        $woke += curl_getinfo($ch, CURLINFO_RESPONSE_CODE) > 0 ? 1 : 0;
        curl_close($ch);
    }
    return [$woke, 0];
}

/**
 * Storno zaplacené faktury: vystaví opravný doklad (vlastní řada D+rok+pořadí), platbu označí jako stornovanou
 * a vrátí, co platba zapnula – jen tam, kde to jde jednoznačně (období končí právě touto platbou).
 * Vrací [číslo opravného dokladu, seznam vět o tom, co se vrátilo nebo co je potřeba zkontrolovat], nebo null.
 */
function billing_storno(array $p, string $by, string $reason): ?array
{
    if ($p['status'] !== 'paid' || $p['invoice_no'] === '') {
        return null;
    }
    $year = date('Y');
    $no = 'D' . $year . sprintf('%04d', 1 + (int) pq("SELECT COUNT(*) FROM payments WHERE storno_no LIKE ?", ['D' . $year . '%'])->fetchColumn());
    pq("UPDATE payments SET status = 'storno', storno_no = ?, storno_at = ?, storno_by = ?, storno_reason = ? WHERE id = ? AND status = 'paid'",
        [$no, date('Y-m-d H:i:s'), $by, mb_substr(trim($reason), 0, 300), $p['id']]);
    if (($p['kind'] ?? '') === 'partner') {
        return [$no, partner_storno_revert($p)];
    }
    $t = tenant_row($p['tenant']);
    $notes = [];
    if ($t) {
        $before = fn(string $d) => date('Y-m-d', strtotime($d . ' -1 day'));
        switch ($p['kind'] ?? 'service') {
            case 'migration':
                pq("UPDATE migrations SET status = 'cancelled' WHERE payment_id = ?", [$p['id']]);
                $notes[] = 'Objednávka převodu obsahu je zrušená (už převedený obsah na webu zůstává).';
                break;
            case 'vote':
                $notes[] = 'Jednorázové hlasování už neplatí (hlasování, které web mezitím vypsal, zůstává).';
                break;
            case 'aicredits':
                $notes[] = function_exists('credit_storno_take') ? credit_storno_take($t['slug'], (int) $p['amount'] * 100, 'storno faktury ' . $p['invoice_no'], $by) : '';
                break;
            case 'credit':
                $notes[] = credit_storno_take($t['slug'], (int) $p['amount'] * 100, 'storno faktury ' . $p['invoice_no'], $by);
                break;
            case 'addon':
                $notes = [...$notes, ...addons_storno($t['slug'], payment_addons($p))];
                break;
            case 'storage':
                if ($t['storage_until'] === $p['period_to']) {
                    pq("UPDATE tenants SET storage_extra = 0, storage_until = '' WHERE slug = ?", [$t['slug']]);
                    $notes[] = 'Úložiště navíc je vypnuté.';
                } else {
                    $notes[] = 'Úložiště navíc mezitím prodloužila jiná platba – zkontrolujte ho ručně.';
                }
                break;
            case 'ai':
                if ($t['ai_until'] === $p['period_to']) {
                    pq('UPDATE tenants SET ai_until = ? WHERE slug = ?', [$before($p['period_from']), $t['slug']]);
                    $notes[] = 'Doplněk AI Plus platí jen do ' . cz_date($before($p['period_from'])) . '.';
                } else {
                    $notes[] = 'AI Plus mezitím prodloužila jiná platba – zkontrolujte ho ručně.';
                }
                break;
            case 'domain':
                if ($t['domain_until'] === $p['period_to']) {
                    pq('UPDATE tenants SET domain_until = ? WHERE slug = ?', [$before($p['period_from']), $t['slug']]);
                    $notes[] = 'Vlastní doména je zaplacená jen do ' . cz_date($before($p['period_from'])) . '.';
                } else {
                    $notes[] = 'Doménu mezitím prodloužila jiná platba – zkontrolujte ji ručně.';
                }
                break;
            default:
                if ($t['paid_until'] === $p['period_to']) {
                    $until = $before($p['period_from']);
                    pq('UPDATE tenants SET paid_until = ? WHERE slug = ?', [$until < date('Y-m-d') ? '' : $until, $t['slug']]);
                    $notes[] = $until < date('Y-m-d') ? 'Placená edice touto platbou končí – web přechází podle předplatného (zkontrolujte u společenství).' : 'Edice je zaplacená jen do ' . cz_date($until) . '.';
                } else {
                    $notes[] = 'Předplatné mezitím prodloužila jiná platba – zkontrolujte ho u společenství ručně.';
                }
                if ((int) ($p['discount'] ?? 0) > 0) {
                    $notes[] = 'Platba čerpala slevu ' . money_czk((int) $p['discount']) . ' – kredit se nevrací automaticky.';
                }
                $notes = [...$notes, ...addons_storno($t['slug'], payment_addons($p))];
        }
        if ($t['owner_email'] !== '') {
            platform_mail($t['owner_email'], 'Opravný doklad k faktuře ' . $p['invoice_no'] . ' – ' . $t['name'], "Dobrý den,\n\nfakturu č. " . $p['invoice_no'] . " (" . pay_money($p) . ") jsme stornovali opravným dokladem č. $no."
                . (trim($reason) !== '' ? "\nDůvod: " . trim($reason) : '') . "\n\nOpravný doklad si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/opravny-doklad/' . $p['id']) . "\n\nDěkujeme za pochopení.");
        }
    }
    return [$no, $notes];
}

/** Podklady pro tisk opravného dokladu ke stornované faktuře. */
function credit_view(array $p): ?array
{
    if ($p['status'] !== 'storno' || $p['storno_no'] === '') {
        return null;
    }
    $d = invoice_view($p);
    if (!$d) {
        return null;
    }
    $d['credit'] = true;
    $d['issued'] = substr((string) $p['storno_at'], 0, 10);
    $d['qr'] = '';
    return $d;
}

/**
 * Čistý začátek plateb: jde jen tehdy, když jsou všechny platby zrušené nebo stornované (zkušební provoz, nový provozovatel).
 * Uhrazená nebo čekající platba smazání vylučuje – faktury se podle zákona uchovávají a zákazník by přišel o výzvu.
 */
function payments_reset_allowed(): bool
{
    $r = pq("SELECT COUNT(*) AS n, SUM(CASE WHEN status IN ('cancelled', 'storno') THEN 0 ELSE 1 END) AS live FROM payments")->fetch();
    return (int) $r['n'] > 0 && (int) $r['live'] === 0;
}
/**
 * Smaže zrušené a stornované platby i s doklady; variabilní symboly, faktury a opravné doklady pak začínají od 1.
 * Vrací počet smazaných plateb, nebo null, když to nejde (něco je uhrazené nebo čeká na platbu).
 */
function payments_reset(string $by): ?int
{
    $db = platform_db();
    $own = !$db->inTransaction();
    if ($own) {
        $db->exec('BEGIN IMMEDIATE');   // výzva k platbě nesmí vzniknout mezi kontrolou a smazáním
    }
    try {
        if (!payments_reset_allowed()) {
            $own && $db->exec('ROLLBACK');
            return null;
        }
        // Objednávky převodu obsahu by jinak ukazovaly na novou platbu se stejným číslem.
        pq('UPDATE migrations SET payment_id = 0');
        $n = pq('DELETE FROM payments')->rowCount();
        pq("DELETE FROM sqlite_sequence WHERE name = 'payments'");   // z pořadí platby se skládá variabilní symbol
        platform_log('Smazání starých plateb', $n . ' zrušených a stornovaných plateb, číslování od začátku · ' . $by);
        $own && $db->exec('COMMIT');
    } catch (Throwable $e) {
        $own && $db->exec('ROLLBACK');
        throw $e;
    }
    return $n;
}

// ---------- Doplňky k ročnímu předplatnému (opakované, např. sledování katastru) ----------

/*
 * Modul doplněk zaregistruje: $GLOBALS['BILLING_ADDONS']['klic'] = ['name' => 'Název na faktuře', 'price' => fn(int $qty): int (Kč za rok bez DPH),
 *   'qty' => fn(int $qty): string (popis množství, nepovinné)].
 * Zapnutí: addon_set() – v zaplaceném období vystaví výzvu k platbě za zbytek období (poměrně do paid_until domu),
 * při dalším ročním prodloužení je doplněk řádkem faktury za edici (billing_order, u partnera partner_order). Vypnutí: addon_stop()
 * – zaplacené se nevrací. Domy bez předplatného (billing = 0) a ukázka se fakturou neúčtují (addon_billable).
 */

function addons_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS tenant_addons (tenant TEXT NOT NULL, addon TEXT NOT NULL, qty INTEGER NOT NULL DEFAULT 1, active INTEGER NOT NULL DEFAULT 1,
        since TEXT NOT NULL DEFAULT '', paid_until TEXT NOT NULL DEFAULT '', paid_qty INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (tenant, addon))");
    $cols = array_column($pdo->query('PRAGMA table_info(payments)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('addons', $cols, true)) {
        $pdo->exec("ALTER TABLE payments ADD COLUMN addons TEXT NOT NULL DEFAULT ''");
    }
}
function addon_def(string $key): ?array
{
    $d = $GLOBALS['BILLING_ADDONS'][$key] ?? null;
    return is_array($d) && isset($d['name'], $d['price']) ? $d : null;
}
/** Roční cena doplňku pro dané množství (Kč bez DPH). */
function addon_price(string $key, int $qty): int
{
    $d = addon_def($key);
    return $d && $qty > 0 ? max(0, (int) ($d['price'])($qty)) : 0;
}
/** Popis doplňku na faktuře: „Sledování změn v katastru (2 LV)“. */
function addon_label(string $key, int $qty): string
{
    $d = addon_def($key);
    if (!$d) {
        return $key;
    }
    return $d['name'] . (isset($d['qty']) ? ' (' . ($d['qty'])($qty) . ')' : '');
}
function addon_row(string $slug, string $key): ?array
{
    $r = pq('SELECT * FROM tenant_addons WHERE tenant = ? AND addon = ?', [$slug, $key])->fetch();
    return $r ?: null;
}
/** Zapnuté doplňky domu. */
function addons_active(string $slug): array
{
    return pq('SELECT * FROM tenant_addons WHERE tenant = ? AND active = 1 ORDER BY addon', [$slug])->fetchAll();
}
/** Účtuje se domu doplněk fakturou? Jen dům s předplatným (billing = 1), ne ukázka. */
function addon_billable(?array $t): bool
{
    return $t && !empty($t['billing']) && empty($t['demo']);
}
/** Poměrná část roční ceny od $today do $until (obojí včetně); rok = 365/366 dní končících dnem $until. */
function addon_prorate(int $yearPrice, string $until, ?string $today = null): int
{
    $today ??= date('Y-m-d');
    if ($yearPrice <= 0 || $until === '' || $until < $today) {
        return 0;
    }
    $total = (int) round((strtotime($until) - strtotime($until . ' -1 year')) / 86400);
    $left = (int) round((strtotime($until) - strtotime($today)) / 86400) + 1;
    return (int) round($yearPrice * min($left, $total) / max(1, $total));
}
/** Řádky doplňků na roční fakturu za předplatné: [['addon', 'qty', 'name', 'price', 'year' => true]]. */
function addon_year_lines(array $t): array
{
    if (!addon_billable($t)) {
        return [];
    }
    $out = [];
    foreach (addons_active($t['slug']) as $a) {
        if (addon_def($a['addon']) && ($price = addon_price($a['addon'], (int) $a['qty'])) > 0) {
            $out[] = ['addon' => $a['addon'], 'qty' => (int) $a['qty'], 'name' => addon_label($a['addon'], (int) $a['qty']), 'price' => $price, 'year' => true];
        }
    }
    return $out;
}
/** Řádky doplňků uložené u platby. */
function payment_addons(array $p): array
{
    return array_values(array_filter((array) json_decode((string) ($p['addons'] ?? ''), true), 'is_array'));
}
/** Otevřená výzva k platbě za doplněk (zbytek období), nebo null. */
function addon_payment(array $t, string $key): ?array
{
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'addon' AND item = ? AND status IN ('pending','claimed') ORDER BY id DESC LIMIT 1", [$t['slug'], $key])->fetch();
    return $p ?: null;
}
/**
 * Zapne doplněk nebo změní jeho množství. U domu s předplatným vystaví výzvu k platbě za zbytek zaplaceného období
 * (jen za to, co ještě zaplacené není); dům, za který platí partner, ji dostane na fakturu partnera. Připravenou
 * (nezaplacenou) fakturu za další rok přepočítá. Vrací vystavenou platbu (nebo null, když se teď nic neplatí).
 */
function addon_set(array $t, string $key, int $qty): ?array
{
    if (!addon_def($key)) {
        return null;
    }
    $qty = max(1, $qty);
    $today = date('Y-m-d');
    if (addon_row($t['slug'], $key)) {
        pq('UPDATE tenant_addons SET qty = ?, since = CASE WHEN active = 1 THEN since ELSE ? END, active = 1 WHERE tenant = ? AND addon = ?', [$qty, $today, $t['slug'], $key]);
    } else {
        pq('INSERT INTO tenant_addons (tenant, addon, qty, active, since) VALUES (?,?,?,1,?)', [$t['slug'], $key, $qty, $today]);
    }
    $t = tenant_row($t['slug']) ?? $t;
    if (!addon_billable($t)) {
        return null;
    }
    // Připravená roční faktura (nezaplacená) se přepočítá, ať doplněk obsahuje.
    if (($open = billing_open($t)) && $open['status'] === 'pending' && isset(EDITIONS[$open['item']]) && $open['item'] !== 'free') {
        billing_order($t, $open['item']);
    }
    $until = (string) $t['paid_until'];
    if ($until < $today) {
        return null;   // bez zaplaceného období: doplněk bude na příští faktuře za předplatné
    }
    $row = addon_row($t['slug'], $key);
    $paidQty = $row['paid_until'] >= $today ? (int) $row['paid_qty'] : 0;
    $pending = addon_payment($t, $key);
    if ($pending && $pending['status'] === 'claimed') {
        $paidQty = max($paidQty, (int) (payment_addons($pending)[0]['qty'] ?? 0));   // nahlášenou platbu už neměníme
        $pending = null;
    }
    $amount = addon_prorate(addon_price($key, $qty) - addon_price($key, $paidQty), $until);
    $qtyText = addon_def($key)['qty'] ?? fn(int $q) => (string) $q;
    $line = ['addon' => $key, 'qty' => $qty, 'name' => addon_label($key, $qty) . ($paidQty ? ' – navýšení z ' . $qtyText($paidQty) : ''),
        'price' => $amount, 'from' => $today, 'to' => $until];
    if ((int) ($t['partner_billing'] ?? 0) && ($t['partner_status'] ?? '') === 'active') {
        $r = $amount > 0 ? partner_extra_line($t, ['kind' => 'addon', 'label' => $line['name']] + $line) : null;
        return is_array($r) ? $r : null;
    }
    if ($amount <= 0) {
        if ($pending) {
            pq("UPDATE payments SET status = 'cancelled', note = 'doplněk změněn – není co doplácet' WHERE id = ?", [$pending['id']]);
        }
        return null;
    }
    $json = json_encode([$line], JSON_UNESCAPED_UNICODE);
    if ($pending) {
        pq('UPDATE payments SET amount = ?, addons = ?, vat_rate = ? WHERE id = ?', [$amount, $json, vat_rate_now(), $pending['id']]);
        return pq('SELECT * FROM payments WHERE id = ?', [$pending['id']])->fetch();
    }
    pq("INSERT INTO payments (vat_rate, tenant, amount, months, created_at, kind, item, addons) VALUES (" . vat_rate_now() . ",?,?,0,?,'addon',?,?)", [$t['slug'], $amount, date('Y-m-d H:i:s'), $key, $json]);
    $id = (int) platform_db()->lastInsertId();
    pq('UPDATE payments SET vs = ? WHERE id = ?', [date('y') . sprintf('%06d', $id), $id]);
    return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch();
}
/** Vypne doplněk: další roční faktura ho už nebude obsahovat. Zaplacené období se nevrací, nezaplacená výzva se zruší. */
function addon_stop(array $t, string $key): void
{
    pq('UPDATE tenant_addons SET active = 0 WHERE tenant = ? AND addon = ?', [$t['slug'], $key]);
    if (($p = addon_payment($t, $key)) && $p['status'] === 'pending') {
        pq("UPDATE payments SET status = 'cancelled', note = 'doplněk vypnut' WHERE id = ?", [$p['id']]);
    }
    $t = tenant_row($t['slug']) ?? $t;
    if (($open = billing_open($t)) && $open['status'] === 'pending' && isset(EDITIONS[$open['item']]) && $open['item'] !== 'free') {
        billing_order($t, $open['item']);
    }
}
/** Po zaplacení: doplňky z řádků platby jsou zaplacené do $to (roční řádky) nebo do svého 'to' (zbytek období). */
function addons_mark_paid(string $slug, array $lines, string $to): void
{
    foreach ($lines as $l) {
        $row = addon_row($slug, (string) ($l['addon'] ?? ''));
        if (!$row) {
            continue;
        }
        $until = !empty($l['year']) ? $to : (string) ($l['to'] ?? $to);
        $qty = (int) $l['qty'];
        if (empty($l['year']) && $row['paid_until'] >= date('Y-m-d')) {
            $qty = max($qty, (int) $row['paid_qty']);
        }
        pq('UPDATE tenant_addons SET paid_until = ?, paid_qty = ? WHERE tenant = ? AND addon = ?', [max($until, (string) $row['paid_until']), $qty, $slug, $l['addon']]);
    }
}
/** Potvrzení platby za doplněk (zbytek období). */
function addon_confirm(array $p, string $by): ?array
{
    $t = tenant_row((string) $p['tenant']);
    if (!$t || !in_array($p['status'], ['pending', 'claimed'], true)) {
        return null;
    }
    $lines = payment_addons($p);
    $today = date('Y-m-d');
    $to = (string) ($lines[0]['to'] ?? $today);
    $year = date('Y');
    $no = $year . sprintf('%04d', 1 + (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [$year . '%'])->fetchColumn());
    pq("UPDATE payments SET status = 'paid', paid_at = ?, period_from = ?, period_to = ?, confirmed_by = ?, invoice_no = ?, invoice_data = ? WHERE id = ?",
        [date('Y-m-d H:i:s'), $today, $to, $by, $no, json_encode(invoice_parties($t), JSON_UNESCAPED_UNICODE), $p['id']]);
    addons_mark_paid($t['slug'], $lines, $to);
    if ($t['owner_email'] !== '') {
        platform_mail($t['owner_email'], 'Platba za doplněk přijata – ' . $t['name'], "Dobrý den,\n\npřijali jsme platbu " . pay_money($p) . ' za ' . implode(', ', array_column($lines, 'name'))
            . ' do ' . cz_date($to) . ".\nDál se doplněk platí spolu s ročním předplatným.\nFakturu č. $no si můžete stáhnout po přihlášení do administrace: " . tenant_url($t, '/admin/predplatne/doklad/' . $p['id']) . "\n\nDěkujeme.");
    }
    return ['from' => $today, 'to' => $to];
}
/** Storno platby s doplňky: doplněk zaplacený touto platbou se vede jako nezaplacený (když ho mezitím neprodloužila jiná). */
function addons_storno(string $slug, array $lines): array
{
    $notes = [];
    foreach ($lines as $l) {
        $row = addon_row($slug, (string) ($l['addon'] ?? ''));
        if (!$row) {
            continue;
        }
        $until = !empty($l['year']) ? '' : (string) ($l['to'] ?? '');
        if ($until === '' || $row['paid_until'] === $until) {
            pq("UPDATE tenant_addons SET paid_until = '', paid_qty = 0 WHERE tenant = ? AND addon = ?", [$slug, $l['addon']]);
            $notes[] = 'Doplněk „' . $l['name'] . '“ je veden jako nezaplacený – zkontrolujte, zda ho dům má dál používat.';
        }
    }
    return $notes;
}
/** Řádky faktury, když platba obsahuje doplňky: předplatné, doplňky, sleva. Bez doplňků [] (faktura má jeden řádek). */
function invoice_addon_lines(array $p): array
{
    $addons = payment_addons($p);
    if (!$addons && (int) ($p['discount'] ?? 0) <= 0 && (int) ($p['welcome'] ?? 0) <= 0) {
        return [];
    }
    $paid = in_array($p['status'], ['paid', 'storno'], true);
    $period = $paid && (string) $p['period_from'] !== '' ? ' v období ' . cz_date($p['period_from']) . ' – ' . cz_date($p['period_to']) : ' na 1 rok';
    $lines = [];
    $sum = array_sum(array_map(fn($a) => (int) $a['price'], $addons));
    if (($p['kind'] ?? 'service') === 'service') {
        $lines[] = ['Web společenství – edice ' . (EDITIONS[$p['item']] ?? $p['item']) . $period, (int) $p['amount'] + (int) ($p['discount'] ?? 0) + (int) ($p['welcome'] ?? 0) - $sum];
    }
    foreach ($addons as $a) {
        $lines[] = [(string) $a['name'] . (!empty($a['year']) ? $period : ' – zbytek období ' . cz_date((string) $a['from']) . ' – ' . cz_date((string) $a['to'])), (int) $a['price']];
    }
    if ((int) ($p['welcome'] ?? 0) > 0) {
        $lines[] = ['Sleva na první rok (doporučení)', -(int) $p['welcome']];
    }
    if ((int) ($p['discount'] ?? 0) > 0) {
        $lines[] = ['Sleva (kredit za doporučení)', -(int) $p['discount']];
    }
    return $lines;
}
