<?php
declare(strict_types=1);
require_once __DIR__ . '/db_lib.php';

date_default_timezone_set('Europe/Prague');
putenv('TZ=Europe/Prague');   // stejný čas používá i SQLite pro výchozí hodnoty sloupců, ať je server v jakémkoli pásmu

// Kořen úložiště. Při provozu pro více SVJ má každé společenství vlastní podsložku (data, databázi i soubory zcela oddělené).
// Proměnná prostředí SVJ_STORAGE dovolí spustit web nad jinou složkou – používá ji ověřování návodů (tools/napoveda),
// aby nikdy nesáhlo na skutečná data.
define('ROOT_STORAGE', (($env = getenv('SVJ_STORAGE')) && is_dir($env)) ? rtrim($env, '/') : __DIR__ . '/../storage');

/** Určí, pro které společenství tento požadavek běží ('' = jediný web bez platformy), a nastaví cesty k jeho datům. */
function boot_tenant(string $slug): void
{
    define('TENANT', $slug);
    define('STORAGE_DIR', $slug === '' ? ROOT_STORAGE : ROOT_STORAGE . '/tenants/' . $slug);
    define('UPLOAD_DIR', STORAGE_DIR . '/uploads');
}
// Nástroje z příkazové řádky: společenství se volí proměnnou prostředí, např. SVJ_TENANT=zahradni php tools/…
if (PHP_SAPI === 'cli') {
    $cliTenant = (string) getenv('SVJ_TENANT');
    boot_tenant(preg_match('/^[a-z0-9][a-z0-9-]{1,38}$/', $cliTenant) ? $cliTenant : '');
}

const LANGS = ['cs' => 'Čeština', 'sk' => 'Slovenčina', 'en' => 'English', 'uk' => 'Українська', 'vi' => 'Tiếng Việt'];
/** Šablony zanikly (12/2026): web má jeden vzhled a deset barevných variant; Zdarma má Les, dalších devět je od edice Standard.
 *  Konstanta STYLES zůstává jednoprvková kvůli starším datům (sloupec tenants.style, nastavení site_style). */
const STYLES = ['klasik' => 'Jednotný vzhled'];
const LOOK_COLORS = ['les' => '#1d5446', 'more' => '#1b4f72', 'cihla' => '#8c3b2a', 'grafit' => '#2f3a45', 'svestka' => '#5b2a6e',
    'nebe' => '#225f8a', 'oliva' => '#4a5a24', 'petrolej' => '#0e5a62', 'pulnoc' => '#1e2b5e', 'malina' => '#8b1d4d'];
const LOOKS = ['les' => 'Les – lesní zelená', 'more' => 'Moře – tmavě modrá', 'cihla' => 'Cihla – cihlově červená', 'grafit' => 'Grafit – tmavě šedá', 'svestka' => 'Švestka – fialová',
    'nebe' => 'Nebe – modrá', 'oliva' => 'Oliva – olivově zelená', 'petrolej' => 'Petrolej – petrolejová', 'pulnoc' => 'Půlnoc – noční modrá', 'malina' => 'Malina – malinová'];
/** Barevná varianta, kterou web skutečně použije: edice Zdarma má jen Les, ostatních devět je od edice Standard. */
function site_look_used(): string
{
    $look = site('look');
    if (plan_managed() && !plan_has('sablony')) {
        return 'les';
    }
    return isset(LOOKS[$look]) ? $look : 'les';
}
/** Vlastní logo se ukazuje od edice Standard; v edici Zdarma web nemá žádné přizpůsobení vzhledu. */
function site_logo_used(): string
{
    return plan_managed() && !plan_has('sablony') ? '' : setting('logo');
}
/** Části webu, které může správce společenství schovat z menu: klíč → [název, adresy pro obyvatele, adresy v administraci]. */
const FEATURES = [
    'aktuality' => ['Aktuality', ['/aktuality'], ['/admin/aktuality']],
    'dokumenty' => ['Dokumenty', ['/dokumenty'], []],
    'kontakty' => ['Kontakty', ['/kontakty'], ['/admin/kontakty']],
    'diskuze' => ['Diskuze', ['/diskuze'], ['/admin/diskuze']],
    'zavady' => ['Závady a požadavky', ['/zavady'], ['/admin/zavady']],
    'hlasovani' => ['Hlasování', ['/hlasovani'], ['/admin/hlasovani']],
    'ankety' => ['Ankety', ['/ankety'], ['/admin/ankety']],
    'platby' => ['Platby a zálohy', ['/platby'], ['/admin/platby']],
    'terminy' => ['Termíny', ['/terminy'], []],
    'zpravy' => ['Zprávy mezi sousedy', ['/zpravy'], []],
    'odecty' => ['Odečty měřidel', ['/odecty'], ['/admin/odecty']],
    'rezervace' => ['Rezervace', ['/rezervace'], ['/admin/rezervace', '/admin/prostory']],
    'asistent' => ['AI asistent', ['/asistent'], []],
];
const ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods', 'jpg', 'jpeg', 'png'];

const CATEGORIES = [
    'zakladni' => 'Stanovy a smlouvy',
    'pozvanky' => 'Pozvánky',
    'zapisy' => 'Zápisy ze shromáždění',
    'uzaverky' => 'Účetní závěrky',
    'oznameni' => 'Oznámení',
    'nabidky' => 'Nabídky a projekty',
    'formulare' => 'Formuláře',
    'technicke' => 'Revize a technická dokumentace',   // revizní zprávy, PENB, návody k zařízením (11/2026)
];
/**
 * Návrh kategorie dokumentu podle názvu souboru (12/2026, bez AI): první shoda v tomto pořadí. Slova jsou bez diakritiky
 * a malými písmeny (porovnává se se search_norm() názvu, v prohlížeči stejně). Pozvánka a zápis jsou před smlouvou a revizí,
 * protože „Pozvánka – revize výtahu“ je pozvánka.
 */
const DOC_CATEGORY_WORDS = [
    ['pozvank', 'pozvanky'], ['zapis', 'zapisy'], ['usneseni', 'zapisy'], ['stanov', 'zakladni'], ['smlouv', 'zakladni'], ['dodatek', 'zakladni'],
    ['domovni rad', 'zakladni'], ['vyuctovani', 'oznameni'], ['zaverk', 'uzaverky'], ['rozvah', 'uzaverky'], ['hospodareni', 'uzaverky'],
    ['vykaz', 'uzaverky'], ['reviz', 'technicke'], ['penb', 'technicke'], ['prukaz energet', 'technicke'], ['navod', 'technicke'],
    ['projektova dokumentace', 'technicke'], ['nabid', 'nabidky'], ['rozpoc', 'nabidky'], ['projekt', 'nabidky'], ['formular', 'formulare'],
    ['prihlask', 'formulare'], ['plna moc', 'formulare'], ['zadost', 'formulare'], ['oznameni', 'oznameni'],
];
/** Název dokumentu z názvu souboru: bez přípony, podtržítka a pomlčky jako mezery, první písmeno velké („zapis_2025-06.pdf“ → „Zapis 2025 06“). */
function doc_title_from_filename(string $name): string
{
    $base = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', basename(str_replace('\\', '/', $name)));
    $t = trim(preg_replace('/\s+/u', ' ', str_replace(['_', '-'], ' ', (string) $base)));
    return $t === '' ? '' : mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
}
/** Kategorie (klíč CATEGORIES) navržená podle názvu souboru, nebo '' když nic nesedí. */
function doc_category_guess(string $name): string
{
    $n = ' ' . search_norm(doc_title_from_filename($name)) . ' ';
    foreach (DOC_CATEGORY_WORDS as [$word, $cat]) {
        if (str_contains($n, $word)) {
            return $cat;
        }
    }
    return '';
}
const CONTACT_GROUPS = ['vybor' => 'Výbor SVJ', 'sprava' => 'Správa a účetnictví', 'havarie' => 'Havarijní servis'];
const TICKET_STATUS = ['new' => 'Nová', 'in_progress' => 'Řeší se', 'done' => 'Vyřešeno'];
// „Jen vlastníci“ (12/2026): uloženo jako visibility = 'residents' + owners_only = 1 (sloupec doplní owners_only_ready()).
const VISIBILITY = ['public' => 'Veřejné', 'residents' => 'Jen pro přihlášené', 'owners' => 'Jen vlastníci'];
/** Druh jednotky (z katastru, nebo odhad podle podílu při importu; správce ho může změnit). */
const UNIT_KINDS = ['byt' => 'Byt', 'garaz' => 'Garáž', 'nebyt' => 'Nebytový prostor (obchod, kancelář, sklep…)'];
/** Podíl „141/2500“ v procentech (5.64), nebo null. */
function share_percent(string $share): ?float
{
    return preg_match('~^\s*(\d+)\s*/\s*(\d+)\s*$~', $share, $m) && (int) $m[2] > 0 ? round(100 * (int) $m[1] / (int) $m[2], 2) : null;
}
function share_percent_cz(string $share): string
{
    $p = share_percent($share);
    return $p === null ? '' : str_replace('.', ',', rtrim(rtrim(number_format($p, 2, '.', ''), '0'), '.')) . ' %';
}
const KINDS = ['owner' => 'Vlastník', 'tenant' => 'Nájemník'];
const AUDIENCES = ['owners' => 'Vlastníci', 'all' => 'Všichni obyvatelé (vlastníci i nájemníci)'];
const NO_PASSWORD = '!'; // účet čeká na přijetí pozvánky, přihlásit se zatím nejde
const ROLES = ['resident' => 'Obyvatel domu', 'admin' => 'Správce webu', 'kontrola' => 'Kontrolní komise (administrace jen pro čtení)',
    'ucetni' => 'Účetní domu (jen platby, faktury, banka a vyúčtování)'];
/** Kontrolní komise (11/2026): vidí celou administraci, ale nic v ní nezmění (každé odeslání formuláře se odmítne). */
function is_audit(): bool
{
    return (user()['role'] ?? '') === 'kontrola';
}
/** Smí přihlášený do administrace (správce, nebo kontrolní komise jen pro čtení)? */
function can_view_admin(): bool
{
    return in_array(user()['role'] ?? '', ['admin', 'kontrola'], true);
}
/** Funkce ve společenství. Je vidět u jména všude na webu; s oprávněním na webu nesouvisí (to určuje role). */
const POSITIONS = ['' => '– bez funkce –', 'predseda_svj' => 'Předseda společenství', 'predseda' => 'Předseda výboru', 'mistopredseda' => 'Místopředseda výboru', 'clen_vyboru' => 'Člen výboru',
    'predseda_kk' => 'Předseda kontrolní komise', 'clen_kk' => 'Člen kontrolní komise', 'spravce_domu' => 'Správce domu'];

// ---------- „Kdo to je“: jeden výběr místo role, vztahu k domu a funkce (12/2026) ----------
// Formulář uživatele nabízí jednu volbu; role (users.role), vztah k domu (users.kind) a funkce (users.position) se z ní
// dopočítají a ukládají do stávajících sloupců. Stávající účty se zobrazí podle uložených hodnot (user_who).

const WHO = ['owner' => 'Vlastník', 'tenant' => 'Nájemník', 'board' => 'Člen výboru', 'chair' => 'Předseda výboru', 'kk' => 'Člen kontrolní komise', 'acct' => 'Účetní domu', 'admin' => 'Správce webu (bez bytu)'];
const WHO_HINTS = ['owner' => 'má byt v domě (bydlí v něm, nebo ho pronajímá)', 'tenant' => 'bydlí v bytě v nájmu; zprávy jen pro vlastníky nedostává',
    'board' => 'spravuje dům; může zároveň vlastnit byt', 'chair' => 'vede výbor; může zároveň vlastnit byt', 'kk' => 'kontroluje výbor; administraci vidí jen pro čtení',
    'acct' => 'platby, faktury, banka, deník a vyúčtování; zprávy, hlasování ani účty lidí nevidí', 'admin' => 'např. správcovská firma nebo pomocník s webem'];
/** Funkce, které k volbě patří (users.position); první je výchozí, ostatní jsou v „Další možnosti“. */
const WHO_POSITIONS = ['owner' => ['', 'spravce_domu'], 'tenant' => ['', 'spravce_domu'], 'board' => ['clen_vyboru', 'mistopredseda'], 'chair' => ['predseda', 'predseda_svj'],
    'kk' => ['clen_kk', 'predseda_kk'], 'acct' => [''], 'admin' => ['', 'spravce_domu']];
/** Přístup do administrace (users.role) – v „Další možnosti“; u nového účtu se dopočítá z volby (WHO_ACCESS). */
const ACCESS = ['resident' => 'Bez administrace (obyvatel)', 'kontrola' => 'Administrace jen pro čtení', 'admin' => 'Spravuje web (upravuje obsah a účty)'];
const WHO_ACCESS = ['owner' => 'resident', 'tenant' => 'resident', 'board' => 'admin', 'chair' => 'admin', 'kk' => 'kontrola', 'acct' => 'ucetni', 'admin' => 'admin'];
/** Volby s přístupem, který k nim patří napevno: „Další možnosti“ ho nemění a jiná volba ho dát nemůže. */
const WHO_FIXED = ['acct', 'admin'];

/** „Kdo to je“ podle uložených hodnot účtu. $hasUnits: má účet přiřazenou jednotku. */
function user_who(array $u, bool $hasUnits): string
{
    $pos = (string) ($u['position'] ?? '');
    if (($u['role'] ?? '') === 'ucetni') {
        return 'acct';
    }
    foreach (['chair', 'board', 'kk'] as $who) {
        if ($pos !== '' && in_array($pos, WHO_POSITIONS[$who], true)) {
            return $who;
        }
    }
    if (($u['role'] ?? '') === 'admin' && !$hasUnits) {
        return 'admin';
    }
    return ($u['kind'] ?? '') === 'tenant' ? 'tenant' : 'owner';
}
/**
 * Volba „Kdo to je“ → hodnoty k uložení ['role', 'kind', 'position']. $access je klíč z ACCESS, nebo '' (podle volby –
 * u nového účtu). $position je přesná funkce z „Další možnosti“ (platí, jen když k volbě patří). $current jsou uložené
 * hodnoty upravovaného účtu ([] u nového): funkce a vztah k domu se bez důvodu nemění.
 * Správce webu (role admin) vznikne jen volbou „Správce webu“, výslovným přístupem „Spravuje web“, nebo u nového účtu
 * s volbou výbor/předseda – formulář smí odeslat jen správce webu (require_admin).
 */
function user_who_fields(string $who, string $access, string $position, array $current = []): array
{
    $who = isset(WHO[$who]) ? $who : 'owner';
    $allowed = WHO_POSITIONS[$who];
    $pos = in_array($position, $allowed, true) ? $position : (in_array((string) ($current['position'] ?? '-'), $allowed, true) ? (string) $current['position'] : $allowed[0]);
    $role = in_array($who, WHO_FIXED, true) || !isset(ACCESS[$access]) ? WHO_ACCESS[$who] : $access;
    $kind = match ($who) {
        'owner', 'tenant' => $who,
        default => isset(KINDS[$current['kind'] ?? '']) ? (string) $current['kind'] : 'owner',
    };
    return ['role' => $role, 'kind' => $kind, 'position' => $pos];
}
/** Text do seznamu uživatelů: funkce (nebo volba Kdo to je) a přístup do administrace, když není běžný. */
function user_who_label(array $u, bool $hasUnits): string
{
    $who = user_who($u, $hasUnits);
    $label = ($u['position'] ?? '') !== '' ? (POSITIONS[$u['position']] ?? WHO[$who]) : WHO[$who];
    $role = (string) ($u['role'] ?? 'resident');
    if (in_array($who, WHO_FIXED, true) || $role === WHO_ACCESS[$who]) {
        return $label;
    }
    return $label . ' · ' . ['resident' => 'bez administrace', 'kontrola' => 'administrace jen pro čtení', 'admin' => 'spravuje web'][$role];
}

// ---------- Databáze ----------

/** Nastavení ze souboru storage/config.php (viz config.example.php); bez něj se použije SQLite. */
function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = ROOT_STORAGE . '/config.php';
        $config = is_file($file) ? (array) require $file : [];
    }
    return $config;
}
function db_driver(): string
{
    return (app_config()['db']['driver'] ?? 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';
}
/** Dotazy jsou psané pro SQLite; pro MySQL/MariaDB se těch několik odlišných zápisů převede zde. */
/**
 * Čas pro sql(): teď (nebo $now) posunutý o $shift, v českém čase ($local), nebo v UTC. Posun se počítá v tom pásmu,
 * ve kterém se výsledek vypisuje – stejně jako v SQLite. Dřív se UTC varianta posouvala v českém čase a přes změnu
 * letního času vyšel mezi 0:00 a 1:00 UTC jiný den než v SQLite.
 */
function sql_time(string $format, string $shift, bool $local, ?int $now = null): string
{
    $t = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new DateTimeZone($local ? date_default_timezone_get() : 'UTC'));
    return ($shift !== '' ? $t->modify($shift) : $t)->format($format);
}
function sql(string $sql): string
{
    $mysql = db_driver() === 'mysql';
    // Aktuální čas dosazuje PHP (český čas), aby výsledek nezávisel na časovém pásmu serveru ani databáze –
    // i s posunem: date('now','localtime','-60 day'), datetime('now', 'localtime', '+24 months'), strftime('%Y-%m', 'now', '-1 month').
    // Bez 'localtime' je to v SQLite čas UTC; v SQLite se takový zápis nechá, pro MySQL se dosadí stejný čas UTC.
    $sql = preg_replace_callback(
        "/\\b(date|datetime|strftime)\\(\\s*(?:'([^']*)'\\s*,\\s*)?'now'\\s*(,\\s*'localtime'\\s*)?(?:,\\s*'([+-]\\d+) (day|month|year|hour|minute)s?'\\s*)?\\)/i",
        function (array $m) use ($mysql): string {
            $fn = strtolower($m[1]);
            $local = ($m[3] ?? '') !== '';
            if ((!$local && !$mysql) || ($fn === 'strftime') !== (($m[2] ?? '') !== '')) {
                return $m[0];
            }
            $format = match ($fn) { 'date' => 'Y-m-d', 'datetime' => 'Y-m-d H:i:s', default => strtr($m[2], ['%Y' => 'Y', '%m' => 'm', '%d' => 'd', '%H' => 'H', '%M' => 'i', '%S' => 's', '%%' => '%']) };
            return "'" . sql_time($format, ($m[4] ?? '') !== '' ? $m[4] . ' ' . $m[5] : '', $local) . "'";
        },
        $sql
    );
    if (!$mysql) {
        return $sql;
    }
    $sql = preg_replace('/\\bINSERT OR IGNORE\\b/', 'INSERT IGNORE', $sql);
    $sql = preg_replace('/\\bINSERT OR REPLACE\\b/', 'REPLACE', $sql);
    $sql = preg_replace('/ON CONFLICT\\s*\\([^)]*\\)\\s*DO UPDATE SET/', 'ON DUPLICATE KEY UPDATE', $sql);
    return preg_replace('/\\bexcluded\\.(\\w+)/', 'VALUES($1)', $sql);
}
function db_mysql(string $tenant): SvjPdo
{
    $c = app_config()['db'];
    $name = (string) ($c['name'] ?? '');
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STATEMENT_CLASS => [SvjStatement::class]];
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'] ?? 'localhost', (int) ($c['port'] ?? 3306));
    if ($tenant !== '') {
        // Každé společenství má vlastní databázi; v názvu musí být zástupný text {tenant}, jinak by se data smíchala.
        if (!str_contains($name, '{tenant}')) {
            throw new RuntimeException('Pro provoz více SVJ na MySQL musí název databáze v storage/config.php obsahovat {tenant}, např. svj_{tenant}.');
        }
        $name = str_replace('{tenant}', str_replace('-', '_', $tenant), $name);
    }
    $connect = fn(string $dsn) => new SvjPdo($dsn, (string) ($c['user'] ?? ''), (string) ($c['password'] ?? ''), $options);
    try {
        $pdo = $connect($dsn . ';dbname=' . $name);
    } catch (PDOException $e) {
        // Databáze domu ještě neexistuje (1049; bez práv k ní hlásí server 1044): založí se. Dřív se zakládala při každém otevření stránky.
        if ($tenant === '' || !in_array((int) ($e->errorInfo[1] ?? $e->getCode()), [1044, 1049], true)) {
            throw $e;
        }
        try {
            $connect($dsn)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            // Bez práva zakládat databáze ji musí předem založit správce serveru; připojení níže pak buď projde, nebo ohlásí chybu.
        }
        $pdo = $connect($dsn . ';dbname=' . $name);
    }
    // Dotazy jsou psané pro SQLite: || spojuje texty (bez PIPES_AS_CONCAT by v MySQL znamenalo „nebo“ a tiše vrátilo 0/1)
    // a zpětné lomítko v textu je obyčejný znak (např. LIKE 'ai\_%' ESCAPE '\').
    $pdo->exec("SET time_zone = '" . date('P') . "', SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'PIPES_AS_CONCAT', 'NO_BACKSLASH_ESCAPES')");
    if (!$pdo->hasTable('users')) {
        foreach (array_filter(array_map('trim', explode(";\n", file_get_contents(__DIR__ . '/schema.mysql.sql')))) as $statement) {
            $pdo->exec($statement);
        }
        require_once __DIR__ . '/seed.php';
        $pdo->beginTransaction();
        seed_for($pdo, $tenant);
        $pdo->exec("INSERT INTO settings (`key`, value) VALUES ('schema_version', '6')");
        $pdo->commit();
        schema_v7($pdo, true);
        schema_v8($pdo, true);
        schema_v9($pdo, true);
        schema_v10($pdo, true);
        schema_v11($pdo, true);
        schema_v12($pdo, true);
        schema_v13($pdo, true);
        schema_v14($pdo, true);
        schema_v15($pdo, true);
        schema_v16($pdo, true);
        schema_v17($pdo, true);
        schema_v18($pdo, true);
        schema_v19($pdo, true);
        schema_v20($pdo, true);
        schema_v21($pdo, true);
        schema_v22($pdo, true);
        seed_after($pdo, $tenant);
        return $pdo;
    }
    $mysqlVersion = (int) $pdo->query("SELECT value FROM settings WHERE `key` = 'schema_version'")->fetchColumn();
    if ($mysqlVersion < 6) {
        $pdo->exec('ALTER TABLE documents ADD COLUMN unit_id INT NULL, ADD FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL');
        $pdo->exec("ALTER TABLE units ADD COLUMN owner_contact VARCHAR(2000) NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE events ADD COLUMN program VARCHAR(4000) NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE event_rsvp ADD COLUMN proxy_name VARCHAR(191) NOT NULL DEFAULT ''");
        foreach (array_filter(array_map('trim', explode(";\n", file_get_contents(__DIR__ . '/schema.v6.mysql.sql')))) as $statement) {
            $pdo->exec($statement);
        }
    }
    if ($mysqlVersion < 5) {
        $pdo->exec("ALTER TABLE audit_log ADD COLUMN user_name VARCHAR(191) NOT NULL DEFAULT '', ADD COLUMN chain CHAR(64) NULL, MODIFY action VARCHAR(100) NOT NULL, MODIFY detail VARCHAR(1000) NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE forum_posts ADD COLUMN edited_note VARCHAR(191) NOT NULL DEFAULT ''");
    }
    if ($mysqlVersion < 6) {
        $pdo->exec("UPDATE settings SET value = '6' WHERE `key` = 'schema_version'");
    }
    if ($mysqlVersion < 7) {
        schema_v7($pdo, true);
    }
    if ($mysqlVersion < 8) {
        schema_v8($pdo, true);
    }
    if ($mysqlVersion < 9) {
        schema_v9($pdo, true);
    }
    if ($mysqlVersion < 10) {
        schema_v10($pdo, true);
    }
    if ($mysqlVersion < 11) {
        schema_v11($pdo, true);
    }
    if ($mysqlVersion < 12) {
        schema_v12($pdo, true);
    }
    if ($mysqlVersion < 13) {
        schema_v13($pdo, true);
    }
    if ($mysqlVersion < 14) {
        schema_v14($pdo, true);
    }
    if ($mysqlVersion < 15) {
        schema_v15($pdo, true);
    }
    if ($mysqlVersion < 16) {
        schema_v16($pdo, true);
    }
    if ($mysqlVersion < 17) {
        schema_v17($pdo, true);
    }
    if ($mysqlVersion < 18) {
        schema_v18($pdo, true);
    }
    if ($mysqlVersion < 19) {
        schema_v19($pdo, true);
    }
    if ($mysqlVersion < 20) {
        schema_v20($pdo, true);
    }
    if ($mysqlVersion < 21) {
        schema_v21($pdo, true);
    }
    if ($mysqlVersion < 22) {
        schema_v22($pdo, true);
    }
    return $pdo;
}
/**
 * Dvacátá první verze: v MySQL delší vchod, číslo a podlaží jednotky (VARCHAR 20 místo 5/10/10) – import přes API a z katastru
 * přijímá až 20 znaků a v MySQL s přísným režimem by delší údaj skončil chybou. SQLite délku textu neomezuje (jen verze).
 */
function schema_v21(PDO $pdo, bool $mysql): void
{
    if ($mysql) {
        $pdo->exec("ALTER TABLE units MODIFY entrance VARCHAR(20) NOT NULL DEFAULT '', MODIFY number VARCHAR(20) NOT NULL, MODIFY floor VARCHAR(20) NOT NULL DEFAULT ''");
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '21' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 21');
}
/**
 * Dvacátá druhá verze: role „ucetni“ (účetní domu, app/ext/ucetni_lib.php). V SQLite se jen rozšíří podmínka CHECK u users.role
 * (stejně jako u kontrolní komise ve verzi 18), data se nekopírují. V MySQL podmínka není.
 */
function schema_v22(PDO $pdo, bool $mysql): void
{
    if (!$mysql) {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
        $new = preg_replace("/CHECK\s*\(\s*role\s+IN\s*\('admin'\s*,\s*'resident'\s*,\s*'kontrola'\)\s*\)/i", "CHECK (role IN ('admin','resident','kontrola','ucetni'))", $sql);
        if ($new !== null && $new !== $sql) {
            $ver = (int) $pdo->query('PRAGMA schema_version')->fetchColumn();
            $pdo->exec('PRAGMA writable_schema = ON');
            $pdo->prepare("UPDATE sqlite_master SET sql = ? WHERE type = 'table' AND name = 'users'")->execute([$new]);
            $pdo->exec('PRAGMA schema_version = ' . ($ver + 1));
            $pdo->exec('PRAGMA writable_schema = OFF');
            if ((string) $pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('Databáze po rozšíření rolí neprošla kontrolou integrity.');
            }
        }
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '22' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 22');
}
/** Dvacátá verze: druh jednotky zadaný ručně (1) – import z katastru ho pak nepřepíše; odhad z importu ano. */
function schema_v20(PDO $pdo, bool $mysql): void
{
    $cols = db_columns($pdo, 'units');
    if (!in_array('kind_manual', $cols, true)) {
        $pdo->exec('ALTER TABLE units ADD COLUMN kind_manual ' . ($mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'));
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '20' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 20');
}
/** Devatenáctá verze databáze: druh jednotky (byt, garáž, nebytový prostor; '' = nezadáno). */
function schema_v19(PDO $pdo, bool $mysql): void
{
    $cols = db_columns($pdo, 'units');
    if (!in_array('kind', $cols, true)) {
        $pdo->exec('ALTER TABLE units ADD COLUMN kind ' . ($mysql ? "VARCHAR(20) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''"));
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '19' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 19');
}
/**
 * Osmnáctá verze databáze: role „kontrolní komise“ (kontrola). SQLite: rozšíření omezení CHECK u users.role postupem
 * z dokumentace SQLite (https://www.sqlite.org/lang_altertable.html#otheralter – úprava sqlite_schema, zvýšení
 * schema_version, kontrola integrity); omezení je volnější, takže stávající data platí. MySQL omezení nemá.
 */
function schema_v18(PDO $pdo, bool $mysql): void
{
    if (!$mysql) {
        $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
        $new = preg_replace("/CHECK\s*\(\s*role\s+IN\s*\('admin'\s*,\s*'resident'\)\s*\)/i", "CHECK (role IN ('admin','resident','kontrola'))", $sql);
        if ($new !== null && $new !== $sql) {
            $ver = (int) $pdo->query('PRAGMA schema_version')->fetchColumn();
            $pdo->exec('PRAGMA writable_schema = ON');
            $pdo->prepare("UPDATE sqlite_master SET sql = ? WHERE type = 'table' AND name = 'users'")->execute([$new]);
            $pdo->exec('PRAGMA schema_version = ' . ($ver + 1));
            $pdo->exec('PRAGMA writable_schema = OFF');
            if ((string) $pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('Databáze po rozšíření rolí neprošla kontrolou integrity.');
            }
        }
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '18' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 18');
}
/** Sedmnáctá verze databáze: podlahová plocha jednotky v m² (nepovinná; NULL = nezadáno). */
function schema_v17(PDO $pdo, bool $mysql): void
{
    $pdo->exec('ALTER TABLE units ADD COLUMN area ' . ($mysql ? 'DECIMAL(8,2) NULL' : 'REAL'));
    $mysql ? $pdo->exec("UPDATE settings SET value = '17' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 17');
}
/** Šestnáctá verze databáze: text z dokumentů pro hledání (NULL = zatím nepřečteno). */
function schema_v16(PDO $pdo, bool $mysql): void
{
    $pdo->exec('ALTER TABLE documents ADD COLUMN content ' . ($mysql ? 'MEDIUMTEXT NULL' : 'TEXT'));
    $mysql ? $pdo->exec("UPDATE settings SET value = '16' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 16');
}
/** Patnáctá verze databáze: uživatel si volí, zda chce upozornění do telefonu (vedle e-mailu). */
function schema_v15(PDO $pdo, bool $mysql): void
{
    $pdo->exec('ALTER TABLE users ADD COLUMN push_notify ' . ($mysql ? 'TINYINT' : 'INTEGER') . ' NOT NULL DEFAULT 1');
    $mysql ? $pdo->exec("UPDATE settings SET value = '15' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 15');
}
/** Čtrnáctá verze databáze: zařízení přihlášená k upozorněním do telefonu (Web Push). */
function schema_v14(PDO $pdo, bool $mysql): void
{
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec('CREATE TABLE push_subs (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", user_id $int NOT NULL, endpoint " . ($mysql ? 'VARCHAR(700) NOT NULL' : 'TEXT NOT NULL')
        . ", p256dh {$s(120)}, auth {$s(40)}, device {$s(120)}, created_at {$s(19)}, last_ok {$s(19)}, fails $int NOT NULL DEFAULT 0)$end");
    $pdo->exec('CREATE INDEX push_subs_user ON push_subs (user_id)');
    $mysql ? $pdo->exec("UPDATE settings SET value = '14' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 14');
}
/** Třináctá verze databáze: u zastoupení na shromáždění je vidět, že zmocněnec předložil plnou moc (papírově). */
function schema_v13(PDO $pdo, bool $mysql): void
{
    $pdo->exec('ALTER TABLE event_presence ADD COLUMN proxy_ok ' . ($mysql ? 'TINYINT' : 'INTEGER') . ' NOT NULL DEFAULT 0');
    $mysql ? $pdo->exec("UPDATE settings SET value = '13' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 13');
}
/** Dvanáctá verze databáze: prezence na shromáždění a nahrané podepsané plné moci. */
function schema_v12(PDO $pdo, bool $mysql): void
{
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec("CREATE TABLE event_presence (event_id $int NOT NULL, unit_id $int NOT NULL, mode {$s(10)}, proxy_name {$s(190)}, checked_by $int NULL, checked_at {$s(19)}, PRIMARY KEY (event_id, unit_id))$end");
    $pdo->exec('CREATE TABLE event_proxy_files (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", event_id $int NOT NULL, unit_id $int NOT NULL, filename {$s(80)}, original_name {$s(255)}, size $int NOT NULL DEFAULT 0, uploaded_by $int NULL, uploaded_at {$s(19)})$end");
    $pdo->exec('CREATE INDEX event_proxy_files_unit ON event_proxy_files (event_id, unit_id)');
    $pdo->exec('CREATE TABLE meeting_motions (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", event_id $int NOT NULL, title {$s(300)}, majority {$s(20)}, sort $int NOT NULL DEFAULT 0, status {$s(10)}, result " . ($mysql ? 'TEXT NULL' : 'TEXT') . ", closed_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE meeting_votes (motion_id $int NOT NULL, unit_id $int NOT NULL, choice {$s(10)}, PRIMARY KEY (motion_id, unit_id))$end");
    $mysql ? $pdo->exec("UPDATE settings SET value = '12' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 12');
}
/** Jedenáctá verze databáze: u odečtu je vidět, odkud přišel (ruční zadání, import souboru, automatický příjem). */
function schema_v11(PDO $pdo, bool $mysql): void
{
    $pdo->exec('ALTER TABLE readings ADD COLUMN source ' . ($mysql ? "VARCHAR(10) NOT NULL DEFAULT 'manual'" : "TEXT NOT NULL DEFAULT 'manual'"));
    $mysql ? $pdo->exec("UPDATE settings SET value = '11' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 11');
}
/** Desátá verze databáze: žádosti obyvatel o přiřazení k jednotce (přes odkaz od výboru, schvaluje správce). */
function schema_v10(PDO $pdo, bool $mysql): void
{
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec('CREATE TABLE unit_requests (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", name {$s(120)}, email {$s(190)}, phone {$s(40)}, kind {$s(10)}, unit_id $int NOT NULL, note {$s(500)}, status {$s(10)},"
        . " created_at {$s(19)}, decided_at {$s(19)}, decided_by $int NULL, decision_note {$s(300)}, user_id $int NULL, ip {$s(45)})$end");
    $pdo->exec('CREATE INDEX unit_requests_status ON unit_requests (status)');
    $mysql ? $pdo->exec("UPDATE settings SET value = '10' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 10');
}
/** Devátá verze databáze: přílohy (fotografie, dokumenty) u nahlášených závad. */
function schema_v9(PDO $pdo, bool $mysql): void
{
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec('CREATE TABLE ticket_files (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ', ticket_id ' . ($mysql ? 'INT' : 'INTEGER') . ' NOT NULL, filename '
        . ($mysql ? 'VARCHAR(80) NOT NULL' : 'TEXT NOT NULL') . ', original_name ' . ($mysql ? "VARCHAR(255) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''") . ', size ' . ($mysql ? 'INT' : 'INTEGER')
        . " NOT NULL DEFAULT 0, FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE)$end");
    $mysql ? $pdo->exec("UPDATE settings SET value = '9' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 9');
}
/** Přílohy závad seskupené podle čísla závady. */
function ticket_files(array $ticketIds): array
{
    $out = [];
    if ($ticketIds) {
        foreach (all('SELECT * FROM ticket_files WHERE ticket_id IN (' . implode(',', array_map('intval', $ticketIds)) . ') ORDER BY id') as $f) {
            $out[(int) $f['ticket_id']][] = $f;
        }
    }
    return $out;
}
/** Osmá verze databáze: funkce ve společenství (výbor, kontrolní komise) a zprávy mezi účty. */
function schema_v8(PDO $pdo, bool $mysql): void
{
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $int = $mysql ? 'INT' : 'INTEGER';
    foreach ([
        'ALTER TABLE users ADD COLUMN position ' . ($mysql ? "VARCHAR(30) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''"),
        "ALTER TABLE users ADD COLUMN chat_off $int NOT NULL DEFAULT 0",
        'CREATE TABLE messages (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", from_id $int NOT NULL, to_id $int NOT NULL, body TEXT NOT NULL, created_at "
            . ($mysql ? 'VARCHAR(19) NOT NULL' : 'TEXT NOT NULL') . ', read_at ' . ($mysql ? 'VARCHAR(19) NULL' : 'TEXT') . ", FOREIGN KEY (from_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (to_id) REFERENCES users(id) ON DELETE CASCADE)$end",
        'CREATE INDEX messages_to ON messages (to_id, read_at)',
        'CREATE INDEX messages_pair ON messages (from_id, to_id)',
    ] as $sql) {
        $pdo->exec($sql);
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '8' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 8');
}
/** Sedmá verze databáze: ankety, úkoly výboru, dodavatelé, platby na jednotku a dodavatel u závady. */
function schema_v7(PDO $pdo, bool $mysql): void
{
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $int = $mysql ? 'INT' : 'INTEGER';
    $statements = [
        "CREATE TABLE surveys (id $id, title {$s(255)}, body $text, closes_at {$s(10)}, anonymous $int NOT NULL DEFAULT 1, published $int NOT NULL DEFAULT 1, created_at {$s(19)})$end",
        "CREATE TABLE survey_options (id $id, survey_id $int NOT NULL, label {$s(255)}, sort $int NOT NULL DEFAULT 0, FOREIGN KEY (survey_id) REFERENCES surveys(id) ON DELETE CASCADE)$end",
        "CREATE TABLE survey_answers (survey_id $int NOT NULL, user_id $int NOT NULL, option_id $int NOT NULL, answered_at {$s(19)}, PRIMARY KEY (survey_id, user_id),
            FOREIGN KEY (survey_id) REFERENCES surveys(id) ON DELETE CASCADE, FOREIGN KEY (option_id) REFERENCES survey_options(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)$end",
        "CREATE TABLE tasks (id $id, title {$s(255)}, note $text, assignee {$s(191)}, due_date " . ($mysql ? 'DATE NULL' : 'TEXT') . ", done $int NOT NULL DEFAULT 0, source {$s(255)}, created_at {$s(19)})$end",
        "CREATE TABLE suppliers (id $id, name {$s(191)}, field {$s(191)}, phone {$s(60)}, email {$s(191)}, note $text)$end",
        "CREATE TABLE unit_accounts (unit_id $int PRIMARY KEY, prescribed " . ($mysql ? 'DECIMAL(12,2)' : 'REAL') . " NOT NULL DEFAULT 0, balance " . ($mysql ? 'DECIMAL(12,2)' : 'REAL') . " NOT NULL DEFAULT 0, vs {$s(20)},
            as_of {$s(10)}, note {$s(255)}, reminded_at {$s(19)}, FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE)$end",
        'ALTER TABLE tickets ADD COLUMN supplier_id ' . $int . ' NULL',
    ];
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
    $mysql ? $pdo->exec("UPDATE settings SET value = '7' WHERE `key` = 'schema_version'") : $pdo->exec('PRAGMA user_version = 7');
}
/**
 * Číslo připojení pro poznámku „tabulky už tu jsou“ (funkce *_ready). Každé připojení má vlastní a nikdy se nepoužije znovu –
 * spl_object_id() přidělí po zavření databáze stejné číslo další, a té by pak tabulky chyběly (úlohy, které jdou dům po domu).
 */
function pdo_key(PDO $pdo): int
{
    static $keys = new WeakMap(), $last = 0;
    return $keys[$pdo] ??= ++$last;
}
function db(): SvjPdo
{
    static $pdo = null;
    return $pdo ??= open_database(STORAGE_DIR, TENANT);
}
/** Otevře databázi jednoho společenství ve složce $storage; při prvním otevření ji založí a naplní, starší doplní. */
function open_database(string $storage, string $tenant): SvjPdo
{
    if (!is_dir($storage . '/uploads')) {
        mkdir($storage . '/uploads', 0775, true);
    }
    foreach (['', '/uploads'] as $dir) {
        if (!is_file($storage . $dir . '/index.html')) {
            @file_put_contents($storage . $dir . '/index.html', '');
        }
    }
    if (db_driver() === 'mysql') {
        return db_mysql($tenant);
    }
    // Databáze má náhodný název, aby ji nešlo stáhnout ani na serveru, který by nerespektoval zákaz přístupu do složky storage.
    if (is_file($storage . '/svj.sqlite')) {
        rename($storage . '/svj.sqlite', $storage . '/svj-' . bin2hex(random_bytes(12)) . '.sqlite');
    }
    $found = glob($storage . '/svj-*.sqlite');
    $file = $found ? $found[0] : $storage . '/svj-' . bin2hex(random_bytes(12)) . '.sqlite';
    $fresh = !$found;
    $pdo = new SvjPdo('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_STATEMENT_CLASS => [SvjStatement::class],
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    if ($fresh) {
        $pdo->beginTransaction();
        $pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
        require_once __DIR__ . '/seed.php';
        seed_for($pdo, $tenant);
        $pdo->exec('PRAGMA user_version = 6');
        $pdo->commit();
        schema_v7($pdo, false);
        schema_v8($pdo, false);
        schema_v9($pdo, false);
        schema_v10($pdo, false);
        schema_v11($pdo, false);
        schema_v12($pdo, false);
        schema_v13($pdo, false);
        schema_v14($pdo, false);
        schema_v15($pdo, false);
        schema_v16($pdo, false);
        schema_v17($pdo, false);
        schema_v18($pdo, false);
        schema_v19($pdo, false);
        schema_v20($pdo, false);
        schema_v21($pdo, false);
        schema_v22($pdo, false);
        seed_after($pdo, $tenant);
        return $pdo;
    }
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version < 1) {
        // Doplnění starší databáze o rozesílání e-mailů.
        $pdo->beginTransaction();
        $pdo->exec("ALTER TABLE users ADD COLUMN kind TEXT NOT NULL DEFAULT 'owner' CHECK (kind IN ('owner','tenant'))");
        $pdo->exec('ALTER TABLE users ADD COLUMN email_notify INTEGER NOT NULL DEFAULT 1');
        $pdo->exec("CREATE TABLE mailings (id INTEGER PRIMARY KEY AUTOINCREMENT, subject TEXT NOT NULL, body TEXT NOT NULL,
            audience TEXT NOT NULL CHECK (audience IN ('owners','all')), sent_count INTEGER NOT NULL DEFAULT 0, failed_count INTEGER NOT NULL DEFAULT 0,
            failed_list TEXT NOT NULL DEFAULT '', sent_by INTEGER REFERENCES users(id) ON DELETE SET NULL, sent_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
        $pdo->exec('PRAGMA user_version = 1');
        $pdo->commit();
    }
    if ($version < 2) {
        // Doplnění starší databáze o seznam jednotek a pozvánky; dosavadní vchod a číslo bytu u účtů se převedou na jednotky.
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
CREATE TABLE units (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  entrance TEXT NOT NULL DEFAULT '',
  number TEXT NOT NULL,
  floor TEXT NOT NULL DEFAULT '',
  share TEXT NOT NULL DEFAULT '',
  owner_note TEXT NOT NULL DEFAULT '',
  note TEXT NOT NULL DEFAULT '',
  UNIQUE (entrance, number)
);
CREATE TABLE user_units (
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  unit_id INTEGER NOT NULL REFERENCES units(id) ON DELETE CASCADE,
  PRIMARY KEY (user_id, unit_id)
);
ALTER TABLE users ADD COLUMN invited_by INTEGER REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE users ADD COLUMN invite_hash TEXT;
ALTER TABLE users ADD COLUMN invite_expires TEXT;
INSERT OR IGNORE INTO units (entrance, number) SELECT DISTINCT entrance, unit FROM users WHERE unit <> '';
INSERT INTO user_units (user_id, unit_id) SELECT u.id, n.id FROM users u JOIN units n ON n.entrance = u.entrance AND n.number = u.unit WHERE u.unit <> '';
SQL);
        $pdo->exec('PRAGMA user_version = 2');
        $pdo->commit();
    }
    if ($version < 3) {
        // Doplnění starší databáze o účast na shromáždění a evidenci příjemců e-mailů.
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE events ADD COLUMN rsvp INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mailings ADD COLUMN tracked INTEGER NOT NULL DEFAULT 0;
CREATE TABLE event_rsvp (
  event_id INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  unit_id INTEGER NOT NULL REFERENCES units(id) ON DELETE CASCADE,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  status TEXT NOT NULL CHECK (status IN ('yes','proxy','no')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  PRIMARY KEY (event_id, unit_id)
);
CREATE TABLE mailing_recipients (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  mailing_id INTEGER NOT NULL REFERENCES mailings(id) ON DELETE CASCADE,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  token TEXT NOT NULL UNIQUE,
  sent_ok INTEGER NOT NULL DEFAULT 0,
  opened_at TEXT,
  clicked_at TEXT
);
SQL);
        $pdo->exec('PRAGMA user_version = 3');
        $pdo->commit();
    }
    if ($version < 4) {
        // Doplnění starší databáze o dvoufázové ověření, zámek účtu a záznamy událostí.
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE users ADD COLUMN totp_secret TEXT;
ALTER TABLE users ADD COLUMN totp_enabled INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0;
ALTER TABLE login_attempts ADD COLUMN email TEXT NOT NULL DEFAULT '';
CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL, ip TEXT NOT NULL DEFAULT '', action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '');
SQL);
        $pdo->exec('PRAGMA user_version = 4');
        $pdo->commit();
    }
    if ($version < 5) {
        // Doplnění starší databáze: jméno a otisk u záznamů činnosti, poznámka o úpravě příspěvku správcem.
        $pdo->beginTransaction();
        $pdo->exec("ALTER TABLE audit_log ADD COLUMN user_name TEXT NOT NULL DEFAULT ''");
        $pdo->exec('ALTER TABLE audit_log ADD COLUMN chain TEXT');
        $pdo->exec("ALTER TABLE forum_posts ADD COLUMN edited_note TEXT NOT NULL DEFAULT ''");
        $pdo->exec('PRAGMA user_version = 5');
        $pdo->commit();
    }
    if ($version < 6) {
        // Doplnění starší databáze: hlasování, dokumenty jednotek, revize, odečty, rezervace, klíče, podklady shromáždění.
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE documents ADD COLUMN unit_id INTEGER REFERENCES units(id) ON DELETE SET NULL');
        $pdo->exec("ALTER TABLE units ADD COLUMN owner_contact TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE events ADD COLUMN program TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE event_rsvp ADD COLUMN proxy_name TEXT NOT NULL DEFAULT ''");
        $pdo->exec(file_get_contents(__DIR__ . '/schema.v6.sql'));
        $pdo->exec('PRAGMA user_version = 6');
        $pdo->commit();
    }
    if ($version < 7) {
        schema_v7($pdo, false);
    }
    if ($version < 8) {
        schema_v8($pdo, false);
    }
    if ($version < 9) {
        schema_v9($pdo, false);
    }
    if ($version < 10) {
        schema_v10($pdo, false);
    }
    if ($version < 11) {
        schema_v11($pdo, false);
    }
    if ($version < 12) {
        schema_v12($pdo, false);
    }
    if ($version < 13) {
        schema_v13($pdo, false);
    }
    if ($version < 14) {
        schema_v14($pdo, false);
    }
    if ($version < 15) {
        schema_v15($pdo, false);
    }
    if ($version < 16) {
        schema_v16($pdo, false);
    }
    if ($version < 17) {
        schema_v17($pdo, false);
    }
    if ($version < 18) {
        schema_v18($pdo, false);
    }
    if ($version < 19) {
        schema_v19($pdo, false);
    }
    if ($version < 20) {
        schema_v20($pdo, false);
    }
    if ($version < 21) {
        schema_v21($pdo, false);
    }
    if ($version < 22) {
        schema_v22($pdo, false);
    }
    return $pdo;
}

/** Je do webu přihlášena podpora provozovatele? Pak je web jen pro čtení. */
function support_mode(): bool
{
    return !empty($_SESSION['support']);
}
/** Zapne nebo vypne zámek zápisu přímo v databázi (SQLite; u MySQL hlídá zápisy funkce q). */
function support_lock(bool $on): void
{
    if (db_driver() !== 'mysql') {
        db()->exec('PRAGMA query_only = ' . ($on ? 'ON' : 'OFF'));
    }
}
/** Založí chybějící tabulku i při zámku zápisu (podpora, kontrolní komise): stránka by jinak v domě, kde funkci nikdo neotevřel, spadla. */
function schema_exec(PDO $pdo, string $sql): void
{
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && (int) $pdo->query('PRAGMA query_only')->fetchColumn() === 1;
    $lock && $pdo->exec('PRAGMA query_only = OFF');
    try {
        $pdo->exec($sql);
    } finally {
        $lock && $pdo->exec('PRAGMA query_only = ON');
    }
}
function q(string $sql, array $params = []): PDOStatement
{
    // Režim podpory: nic se nezapisuje. Výjimkou je jen zápis do záznamů o vstupu a odchodu podpory.
    // Kontrolní komise v administraci: stejný zámek (pojistka pro stránky, které by při zobrazení něco zapsaly).
    if ((support_mode() || !empty($GLOBALS['AUDIT_READONLY'])) && empty($GLOBALS['SUPPORT_AUDIT']) && preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP)\b/i', $sql)) {
        return db()->query('SELECT 1 FROM (SELECT 1 AS x) t WHERE 1 = 0');
    }
    $st = db()->prepare(sql($sql));
    $st->execute($params);
    return $st;
}
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}
function one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}
function val(string $sql, array $params = []): mixed
{
    return q($sql, $params)->fetchColumn();
}
/** Výchozí pojmenování webu, dokud si ho správce nenastaví (smyšlený dům). */
const SITE_DEFAULTS = ['name' => 'SVJ Zahradní 12', 'title' => 'Zahradní 12', 'accent' => '', 'tagline' => 'Společenství vlastníků jednotek',
    'full' => 'Společenství vlastníků jednotek Zahradní 12', 'unit_prefix' => '12', 'entrances' => 'A,B', 'look' => 'les', 'style' => 'klasik', 'lang' => 'cs'];
/** Pojmenování webu daného společenství (nastavuje se v Nastavení → Vzhled a název). */
function site(string $key): string
{
    $v = setting('site_' . $key, "\0");
    if ($v !== "\0") {
        return $v;
    }
    // Dům na platformě, kterému údaj v nastavení chybí, ho převezme ze seznamu společenství; smyšlené výchozí hodnoty jsou až poslední.
    static $rows = [];
    $tenant = defined('TENANT') ? TENANT : '';
    $row = $tenant !== '' && function_exists('tenant_row') ? ($rows[$tenant] ??= tenant_row($tenant) ?? []) : [];
    return (string) ($row[$key] ?? SITE_DEFAULTS[$key]);
}
/** Označení vchodů v domě; první prázdná položka znamená „bez vchodu“. */
function entrances(): array
{
    $list = array_values(array_unique(array_filter(array_map(fn($x) => mb_strtoupper(trim($x)), explode(',', site('entrances'))), fn($x) => preg_match('/^[\p{L}\p{N}]{1,5}$/u', $x))));
    return ['', ...array_slice($list, 0, 26)];
}
function unit_prefix(): string
{
    return mb_substr(preg_replace('/[^\p{L}\p{N} .\-]/u', '', site('unit_prefix')), 0, 10);
}
/**
 * Části webu z modulů, které jde vypnout v Nastavení → Menu (vedle FEATURES):
 * $GLOBALS['EXT_MENU'][klíč] = [název, fn(): bool zapnuto?, fn(bool $on): void uložit].
 * Uloží stav podle zaškrtnutých klíčů z formuláře.
 */
function ext_menu_save(array $shown): void
{
    foreach ((array) ($GLOBALS['EXT_MENU'] ?? []) as $key => $item) {
        ($item[2])(in_array($key, $shown, true));
    }
}
function feature_on(string $key): bool
{
    return !in_array($key, array_filter(explode(',', setting('hidden_features'))), true);
}
/**
 * Telefon obyvatele: '' (nevyplněno), číslo s předvolbou ve tvaru „+420 777 123 456“, nebo null (nejde přečíst).
 * Devět číslic bez předvolby se bere jako české číslo; přijímá „+“, „00“, mezery, pomlčky, závorky (11/2026).
 */
const PHONE_ERROR = 'Telefon zadejte i s předvolbou, např. +420 777 123 456.';
function phone_clean(string $phone): ?string
{
    $p = preg_replace('/[\s\-\/().\x{00a0}]/u', '', trim($phone));
    if ($p === '') {
        return '';
    }
    if (!preg_match('/^(\+|00)?\d+$/', $p)) {
        return null;
    }
    if (str_starts_with($p, '00')) {
        $p = '+' . substr($p, 2);
    }
    if ($p[0] !== '+') {
        if (strlen($p) === 9) {
            $p = '+420' . $p;
        } elseif (strlen($p) === 12 && (str_starts_with($p, '420') || str_starts_with($p, '421'))) {
            $p = '+' . $p;
        } else {
            return null;
        }
    }
    $d = substr($p, 1);
    if ($d[0] === '0' || strlen($d) < 8 || strlen($d) > 15) {
        return null;
    }
    if ((str_starts_with($d, '420') || str_starts_with($d, '421')) && strlen($d) !== 12) {
        return null;   // Česko a Slovensko: po předvolbě přesně 9 číslic
    }
    // Česká a slovenská čísla: předvolba a tři trojice; ostatní necháme bez mezer.
    return preg_match('/^(420|421)(\d{3})(\d{3})(\d{3})$/', $d, $m) ? "+$m[1] $m[2] $m[3] $m[4]" : $p;
}
/**
 * Snímek posledního importu z katastru (údaje o stavbě a vlastníci podle jednotek) – při dalším importu náhled ukáže,
 * co se od minula změnilo (nový vlastník, nová nebo zmizelá jednotka). Uloženo v nastavení domu (vidí jen správci).
 */
function cadastre_snapshot(): ?array
{
    $s = json_decode(setting('cadastre_snapshot'), true);
    return is_array($s) && isset($s['units']) ? $s : null;
}
function cadastre_snapshot_save(array $parsed): void
{
    $units = [];
    foreach ($parsed['units'] as $key => $u) {
        $units[$key] = ['owner' => (string) $u['owner_note'], 'share' => (string) $u['share'],
            'lines' => array_values(array_unique(array_map(fn($a) => adr_line_hash($a['raw']), adr_evidence((string) ($u['owner_contact'] ?? '')))))];   // podle otisku se pozná adresa z katastru
    }
    q('DELETE FROM settings WHERE `key` = ?', ['cadastre_snapshot']);
    q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['cadastre_snapshot', json_encode(['at' => date('Y-m-d H:i:s'), 'meta' => $parsed['meta'] ?? [], 'units' => $units], JSON_UNESCAPED_UNICODE)]);
    setting('__reset');
}
/** Rozdíly proti snímku: [['unit', 'what' => owner|share|new|gone, 'old', 'new'], …]. */
function cadastre_diff(array $parsed, ?array $snap): array
{
    if (!$snap) {
        return [];
    }
    $out = [];
    foreach ($parsed['units'] as $key => $u) {
        $old = $snap['units'][$key] ?? null;
        if ($old === null) {
            $out[] = ['unit' => $key, 'what' => 'new', 'old' => '', 'new' => (string) $u['owner_note']];
        } elseif ($old['owner'] !== (string) $u['owner_note']) {
            $out[] = ['unit' => $key, 'what' => 'owner', 'old' => $old['owner'], 'new' => (string) $u['owner_note']];
        } elseif ($old['share'] !== (string) $u['share']) {
            $out[] = ['unit' => $key, 'what' => 'share', 'old' => $old['share'], 'new' => (string) $u['share']];
        }
    }
    foreach (array_diff_key($snap['units'], $parsed['units']) as $key => $old) {
        $out[] = ['unit' => (string) $key, 'what' => 'gone', 'old' => $old['owner'], 'new' => ''];
    }
    return $out;
}
/**
 * Upozornění z posledního importu z katastru (sdílené podíly, nečitelné řádky), která má správce ověřit.
 * Uloží se při importu a připomínají se na Přehledu a u Jednotek, dokud je správce neodškrtne (11/2026 – dřív
 * byla vidět jen v náhledu a po uložení se ztratila).
 */
function cadastre_todo(): array
{
    $l = json_decode(setting('cadastre_todo'), true);
    return is_array($l) ? array_values(array_filter($l, fn($x) => is_string($x) && $x !== '')) : [];
}
function cadastre_todo_save(array $list): void
{
    $list = array_values(array_slice(array_filter($list, fn($x) => is_string($x) && $x !== ''), 0, 200));
    q('DELETE FROM settings WHERE `key` = ?', ['cadastre_todo']);
    if ($list) {
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['cadastre_todo', json_encode($list, JSON_UNESCAPED_UNICODE)]);
    }
    setting('__reset');
}
function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null || $key === '__reset') {
        $cache = array_column(all('SELECT `key`, value FROM settings'), 'value', 'key');
    }
    // Ukázka s názvem domu návštěvníka: jen název a sídlo, jen v jeho relaci (app/ext/nahled_lib.php).
    if (!empty($GLOBALS['DEMO']) && !empty($_SESSION['demo_house']) && function_exists('demo_house_settings') && isset(demo_house_settings()[$key])) {
        return demo_house_settings()[$key];
    }
    return $cache[$key] ?? $default;
}

// ---------- Výstup a formátování ----------

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function url(string $path = '/'): string
{
    return ($GLOBALS['BASE'] ?? '') . $path;
}
function asset(string $path): string
{
    $f = __DIR__ . '/../assets/' . $path;
    return ($GLOBALS['ASSET_BASE'] ?? $GLOBALS['BASE'] ?? '') . '/assets/' . $path . (is_file($f) ? '?v=' . filemtime($f) : '');
}
/** Vzhled zvolený návštěvníkem: 'light', 'dark', nebo '' (podle nastavení zařízení). */
/**
 * Barva, kterou web vidí tento návštěvník (23. 12. 2026): vlastní volba z panelu Vzhled webu (cookie, u přihlášeného i u jeho účtu;
 * platí jen pro něj a tento dům), jinak barva domu od výboru. Jen kde edice barvy má (Standard, Premium); ikona aplikace, PDF a e-maily drží barvu domu.
 */
function look_visitor(): string
{
    $v = (string) ($_COOKIE['svj_look'] ?? '');
    return isset(LOOKS[$v]) && plan_has('sablony') ? $v : site_look_used();
}
/** Posílá odpověď soubor ke stažení? (hlavičky odpovědi) Prohlížeč pak zůstane na stránce a čekání musí skončit samo. */
function sends_attachment(array $headers): bool
{
    return (bool) preg_grep('~^Content-Disposition:\s*attachment~i', $headers);
}
function theme(): string
{
    $t = (string) ($_COOKIE['svj_theme'] ?? '');
    return in_array($t, ['light', 'dark'], true) ? $t : '';
}
function theme_set(string $theme): void
{
    $opt = ['expires' => $theme === '' ? time() - 3600 : time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'];
    // Na platformě platí volba pro hlavní adresu i weby všech společenství (zahradni.svj.cz).
    $main = function_exists('platform_main_domain') ? platform_main_domain() : '';
    $host = strtolower((string) preg_replace('~:\d+$~', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($main !== '' && str_contains($main, '.') && !filter_var($main, FILTER_VALIDATE_IP) && ($host === $main || str_ends_with($host, '.' . $main))) {
        $opt['domain'] = $main;
    }
    setcookie('svj_theme', $theme, $opt);
}
/** Atribut pro <html>; bez volby se vzhled řídí nastavením zařízení. */
function theme_attr(): string
{
    return theme() !== '' ? ' data-theme="' . theme() . '"' : '';
}
/**
 * Od kdy se smí vánoční vzhled ukazovat a nabízet. Provozovatel ho 1. 1. 2027 vypnul všude do dalších Vánoc;
 * od tohoto dne se v období sám vrátí domům, které ho mají zapnutý, webu služby i ukázkám.
 */
const FESTIVE_FROM = '2027-12-01';
/** Vánoční období (1. 12. – 6. 1., nejdřív od FESTIVE_FROM), kdy může běžet vánoční vzhled. Mimo něj se ani nenabízí. */
function festive_period(?string $today = null): bool
{
    $today ??= date('Y-m-d');
    $md = substr($today, 5);
    return $today >= FESTIVE_FROM && ($md >= '12-01' || $md <= '01-06');
}
/** Vánoční vzhled webu domu: výbor ho zapnul (Nastavení → Vzhled) a je vánoční období. */
function festive_available(?string $today = null): bool
{
    try {
        // Web služby (FESTIVE_PAGE nastaví site_layout) a ukázkové weby (DEMO) mají ozdoby v období vždy (12/2026).
        return festive_period($today) && (!empty($GLOBALS['FESTIVE_PAGE']) || !empty($GLOBALS['DEMO'])
            || (defined('TENANT') && function_exists('setting') && setting('site_festive') === '1'));
    } catch (Throwable) {
        return false;
    }
}
/** Ukázat ozdoby tomuto návštěvníkovi? (Může si je vypnout v patičce – volba platí pro celou službu.) */
function festive_on(?string $today = null): bool
{
    return festive_available($today) && ($_COOKIE['svj_festive'] ?? '') !== 'off';
}
/** Hustota sněhu, kterou si návštěvník zvolil v patičce: low / mid (výchozí) / high. */
function festive_snow(): string
{
    $v = (string) ($_COOKIE['svj_snow'] ?? '');
    return in_array($v, ['low', 'high'], true) ? $v : 'mid';
}
/** Svítí světýlka? Návštěvník je může vypnout zvlášť a nechat jen sníh. */
function festive_lights_on(): bool
{
    return ($_COOKIE['svj_lights'] ?? '') !== 'off';
}
/** Vrstva se sněhem v hustotě podle volby návštěvníka. */
function festive_snow_html(): string
{
    return '<div class="festive-snow festive-snow-' . festive_snow() . '" aria-hidden="true"></div>';
}
/** Přepínač vzhledu do patičky. */
/** Tlačítko „Vzhled webu“ v patičce s panelem voleb (theme_panel). */
function theme_switch(bool $colors = false, bool $account = false): string
{
    return '<details class="theme-menu" data-theme-menu translate="no"><summary class="theme-menu-btn">' . (function_exists('icon') ? icon('gear') . ' ' : '') . '<span>Vzhled webu</span></summary>'
        . theme_panel($colors, $account) . '</details>';
}
/** Volby vzhledu (v patičce a v Nastavení na telefonu); $colors = i vlastní barva návštěvníka (jen weby domů s edicí, která barvy má); $account = přihlášený, volba se ukládá k účtu. */
function theme_panel(bool $colors = false, bool $account = false): string
{
    // 23. 12. 2026: přehledné nastavení s přepínači (dřív řady tlačítek). Přepínače jsou odkazy – fungují i bez skriptu.
    $ico = fn(string $d) => '<span class="tset-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg></span>';
    $row = fn(string $key, string $icon, string $label, string $sub, bool $on, string $slugOn, string $slugOff) =>
        '<a class="tset-row" data-tset="' . $key . '" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" href="' . url('/vzhled/' . ($on ? $slugOff : $slugOn))
        . '" data-on="' . url('/vzhled/' . $slugOn) . '" data-off="' . url('/vzhled/' . $slugOff) . '" rel="nofollow">' . $ico($icon)
        . '<span class="tset-text"><strong>' . $label . '</strong><small>' . $sub . '</small></span><span class="tset-sw" aria-hidden="true"></span></a>';
    $out = '<div class="theme-switches"><p class="tset-head">Vzhled webu</p><div class="tset-card">'
        . $row('dark', '<path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a7 7 0 0 0 10.5 10.5z"/>', 'Tmavý režim', 'Šetří oči večer', theme() === 'dark', 'tmavy', 'svetly')
        . $row('auto', '<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>', 'Podle zařízení', 'Střídá se s nastavením telefonu či počítače', theme() === '', 'system', 'svetly')
        . '</div>';
    if ($colors) {
        $out .= '<div class="tset-card tset-colors"><p><strong>Barva webu</strong><small>Změní se jen Vám, ostatní uvidí barvu domu.</small></p><span class="tset-dots" role="group" aria-label="Barva webu">';
        foreach (LOOKS as $k => $label) {
            $name = explode(' – ', $label)[0];
            $out .= '<a class="tset-dot" data-look="' . $k . '" data-color="' . LOOK_COLORS[$k] . '" href="' . url('/vzhled/barva-' . ($k === site_look_used() ? 'domu' : $k)) . '" rel="nofollow" title="' . $name . '" aria-label="' . $name . '"'
                . (look_visitor() === $k ? ' aria-current="true"' : '') . '><i></i></a>';
        }
        $out .= '</span></div>';
    }
    if (festive_available()) {
        $out .= '<div class="tset-card">' . $row('festive', '<path d="M12 3 7.5 9H10l-4 5h4l-4 4.5h12L14 14h4l-4-5h2.5zM12 18.5V21"/>', 'Vánoční výzdoba', 'Sníh a světýlka na stránce', festive_on(), 'vanoce', 'bez-ozdob');
        if (festive_on()) {
            $out .= $row('lights', '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>', 'Světýlka', 'Blikající řetěz', festive_lights_on(), 'svetla-zapnout', 'svetla-vypnout')
                . '<div class="tset-row">' . $ico('<path d="M12 3v18M4.2 7.5l15.6 9M4.2 16.5l15.6-9M9.5 4.5 12 7l2.5-2.5M9.5 19.5 12 17l2.5 2.5"/>') . '<span class="tset-text"><strong>Sníh</strong></span><span class="tset-seg" role="group" aria-label="Sníh">';
            foreach (['snih-malo' => ['low', 'Málo'], 'snih-stredne' => ['mid', 'Středně'], 'snih-hodne' => ['high', 'Hodně']] as $slug => [$val, $label]) {
                $out .= '<a href="' . url('/vzhled/' . $slug) . '" rel="nofollow"' . (festive_snow() === $val ? ' aria-current="true"' : '') . '>' . $label . '</a>';
            }
            $out .= '</span></div>';
        }
        $out .= '</div>';
    }
    return $out . '<p class="tset-note">' . ($account ? 'Uloží se k Vašemu účtu a platí na všech Vašich zařízeních.' : 'Platí jen pro toto zařízení.') . '</p></div>';
}
/** Zkušební prostředí (v storage/config.php: 'env' => 'staging'). */
function is_staging(): bool
{
    return (app_config()['env'] ?? '') === 'staging';
}
/** Pruh nahoře na každé stránce zkušebního prostředí. */
/** Pruh přes celou šířku, dokud je do webu přihlášena podpora provozovatele za některého uživatele. */
function support_bar(): string
{
    if (empty($_SESSION['support']) || !($u = user())) {
        return '';
    }
    return '<div class="support-bar" role="status"><span><strong>Režim podpory – jen pro čtení.</strong> Díváte se jako ' . e($u['name']) . ' (' . e($u['email']) . '). Nic nejde změnit, odeslat ani smazat.</span>'
        . '<form method="post" action="' . url('/odhlaseni') . '">' . csrf_field() . '<button type="submit">Ukončit režim podpory</button></form></div>';
}
function staging_bar(): string
{
    // Pruhy nahoře na každé stránce: zkušební prostředí a ohlášené servisní okno (app/ext/novinky_lib.php).
    return (is_staging() ? '<div class="staging-bar" role="note">Zkušební prostředí – data se mohou kdykoli smazat, e-maily neodcházejí skutečným lidem.</div>' : '')
        . (function_exists('maintenance_bar') ? maintenance_bar() : '');
}
function redirect(string $path): never
{
    admin_audit_flush();
    if (isset($_SESSION['old_input']) && $_SESSION['old_input']['back'] === null) {
        $_SESSION['old_input']['back'] = $path;   // uschovaný text se vrátí na stránce, kam obsluha přesměrovala
    }
    // Aplikace pro Android otevřela adresu, která přesměrovává (přihlášení, předání): označení se nesmí cestou ztratit.
    header('Location: ' . (($_GET['aplikace'] ?? '') === 'android' ? app_android_url(url($path)) : url($path)), true, 303);
    exit;
}
/** Nastavení webu: adresa pro návrat po uložení – k části (kotvě), jejíž tlačítko Uložit správce stiskl. */
function settings_return_path(string $section): string
{
    return '/admin/nastaveni' . (preg_match('/^[a-z]{2,20}$/', $section) ? '#' . $section : '');
}
/**
 * Přechod na cizí web (banka, přihlášení u Googlu…) po odeslání formuláře. Přesměrování hlavičkou Location by prohlížeč
 * zablokoval: zásada CSP form-action 'self' platí i pro přesměrování odeslaného formuláře (Chrome, Firefox). Proto krátká
 * stránka s odkazem a automatickým přechodem (meta refresh – běžná navigace, ne odeslání formuláře).
 */
function redirect_external(string $target, string $label = 'Pokračovat'): never
{
    admin_audit_flush();
    $html = external_redirect_page($target, $label);
    if ($html === null) {
        redirect('/');
    }
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}
/** Stránka pro redirect_external(): odkaz a meta refresh; jen adresy https (jinak null). */
function external_redirect_page(string $target, string $label = 'Pokračovat'): ?string
{
    if (!preg_match('~^https://[^\s"<>]+$~i', $target)) {
        return null;
    }
    $t = e($target);
    return '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta http-equiv="refresh" content="0;url=' . $t . '"><title>' . e($label) . '</title></head>'
        . '<body><p><a href="' . $t . '">' . e($label) . '</a></p></body></html>';
}
/** Slova z adresy jako návrh hledání na stránce „nenalezena“: /aktuality/vytah-oprava → „vytah oprava“; samá čísla nic. */
function not_found_guess(string $path): string
{
    $words = trim((string) preg_replace('~[^\p{L}\p{N}]+~u', ' ', (string) preg_replace('~^/((admin/)?(aktuality|dokumenty|terminy|napoveda)|admin)(/|$)~', '', rawurldecode($path))));
    return preg_match('~^[\d ]*$~', $words) ? '' : mb_substr($words, 0, 60);
}
function not_found(): never
{
    http_response_code(404);
    render('error', ['title' => 'Stránka nenalezena', 'message' => 'Tato stránka neexistuje, nebo byla přesunuta.', 'notFound' => true,
        'guess' => not_found_guess((string) ($GLOBALS['PATH'] ?? ''))]);
    exit;
}
/**
 * Stránka při chybě serveru: srozumitelně, s kódem pro hlášení a s cestou zpět. Odeslaný text se uschová (keep_input),
 * takže po návratu k formuláři v něm zůstane.
 */
function server_error_page(Throwable $e): string
{
    $ref = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    error_log('SVJ web: kód chyby pro návštěvníka ' . $ref);
    $back = null;
    try {
        if (function_exists('keep_input') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($GLOBALS['IS_PLATFORM'])) {
            $back = form_back_path();
            keep_input($back);
        }
    } catch (Throwable) {
        $back = null;
    }
    $u = fn(string $p) => htmlspecialchars(function_exists('url') ? url($p) : $p, ENT_QUOTES);
    $css = function_exists('asset') ? htmlspecialchars(asset('style.css'), ENT_QUOTES) : '';
    return '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Něco se pokazilo</title>'
        . ($css !== '' ? '<link rel="stylesheet" href="' . $css . '">' : '') . '</head><body><main class="wrap page narrow center">'
        . '<h1>Něco se na webu pokazilo</h1>'
        . '<p class="lead">Omlouváme se. Chybu jsme zaznamenali a podíváme se na ni. Zkuste to prosím za chvíli znovu.</p>'
        . ($back !== null ? '<p>Co jste do formuláře napsali, se neztratilo – po návratu ho najdete vyplněný.</p><p><a class="btn" href="' . $u($back) . '">Zpět k formuláři</a> <a class="btn btn-ghost" href="' . $u('/') . '">Na úvod</a></p>'
            : '<p><a class="btn" href="' . $u('/') . '">Na úvod</a></p>')
        . '<p class="muted"><small>Když se chyba opakuje, napište prosím výboru nebo podpoře a uveďte kód <strong>' . $ref . '</strong>.</small></p>'
        . '</main></body></html>';
}

/** Část webu, kterou dům nemá zapnutou: místo „stránka neexistuje“ řekne, proč tu nic není a kdo to může změnit. */
function feature_off_page(string $label, bool $edition = false): never
{
    http_response_code(404);
    $admin = is_admin();
    $msg = $edition
        ? 'Část „' . $label . '“ tento dům ve své edici webu nemá.'
        : 'Část „' . $label . '“ výbor na webu domu nezapnul, nebo ji dočasně schoval.';
    $msg .= $admin ? '' : ' Pokud ji potřebujete, napište prosím výboru.';
    render('error', ['title' => 'Tato část webu není zapnutá', 'message' => $msg,
        'action' => $admin ? ($edition ? (shop_shown() ? ['/admin/predplatne#funkce', 'Zobrazit edice a funkce'] : ['/admin', 'Zpět na přehled']) : ['/admin/nastaveni#menu', 'Zapnout v Nastavení → Obyvatelé a menu']) : null]);
    exit;
}
function render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $t0 = microtime(true);
    ob_start();
    require __DIR__ . '/views/' . $view . '.php';
    $content = ob_get_clean();
    if (($viewer = user()) && is_accountant($viewer)) {
        $content = accountant_clean_html($content, $viewer);
    }
    $t1 = microtime(true);
    ob_start();
    require __DIR__ . '/views/' . ($GLOBALS['LAYOUT'] ?? 'layout') . '.php';
    $html = ob_get_clean();
    $t2 = microtime(true);
    $out = page_translatable() ? translate_html($html, current_lang()) : $html;
    if (function_exists('obor') && obor() !== '') {
        $out = obor_html($out, obor(), obor_live());   // ukázky oborů mimo SVJ mají vlastní názvy (app/ext/obory_lib.php)
    }
    $GLOBALS['TIMING_RENDER'] = ['view' => $t1 - $t0, 'layout' => $t2 - $t1, 'translate' => microtime(true) - $t2];   // měření na stagingu (index.php)
    echo $out;
}
/**
 * Značky do <head> jedné stránky (náhled při sdílení na Facebooku či WhatsAppu, kanonická adresa). Trasa je nastaví
 * do $GLOBALS['PAGE_META'] před render(): ['description' => …, 'canonical' => url, 'og:title' => …, 'twitter:card' => …].
 * Klíče og:* jsou atribut property, ostatní name; vše se escapuje.
 */
function page_meta_html(array $meta): string
{
    $out = '';
    foreach ($meta as $k => $v) {
        $k = (string) $k;
        if ($v === null || $v === '' || !preg_match('/^[a-z][a-z0-9:_]*$/', $k)) {
            continue;
        }
        if ($k === 'canonical') {
            $out .= '<link rel="canonical" href="' . e($v) . '">' . "\n";
        } elseif ($k !== 'description') {
            $out .= '<meta ' . (str_starts_with($k, 'og:') ? 'property' : 'name') . '="' . e($k) . '" content="' . e($v) . '">' . "\n";
        }
    }
    return $out;
}
/** Stránky, které si aplikace z plochy telefonu uloží pro čtení bez signálu (assets/app.js, /sw.js). */
const NOSIG_PAGES = ['/', '/muj-byt', '/kontakty', '/terminy', '/aktuality'];
function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        if ($type === 'error') {
            unset($GLOBALS['ADMIN_AUDIT']);   // akce se nepovedla, nezapisuje se jako provedená
            if (!isset($_SESSION['old_input']['back']) && ($GLOBALS['LAYOUT'] ?? 'layout') === 'layout') {
                keep_input();   // obsluha se nejspíš vrátí na formulář: vyplněný text nesmí zmizet
            }
        }
        if (!empty($GLOBALS['SESSION_LAZY'])) {
            session_boot();
        }
        $_SESSION['flash'] = ['msg' => shop_text($msg), 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
/** K právě nastavené hlášce přidá odkaz (adresa uvnitř webu a text) – např. kam se uložená věc přesunula. Zobrazuje ho rozvržení webu domu. */
function flash_link(string $href, string $label): void
{
    if (isset($_SESSION['flash'])) {
        $_SESSION['flash']['link'] = [$href, $label];
    }
}

const MONTHS = ['', 'ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
const MONTHS_NOM = ['', 'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
/** Měsíc jako období („říjen 2026“, „za říjen 2026“) – na rozdíl od month_name(), která je pro data („3. října“). */
function month_label(string $ym): string
{
    $n = (int) substr($ym, 5, 2);
    return (current_lang() === 'cs' || !page_translatable() ? (MONTHS_NOM[$n] ?? '') : month_name($n)) . ' ' . substr($ym, 0, 4);
}
const MONTHS_SHORT = ['', 'led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];
const WEEKDAYS = ['neděle', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota'];

function cz_date(?string $iso, bool $long = false): string
{
    if (!$iso || !($t = strtotime($iso))) {
        return '';
    }
    if (!$long) {
        return date('j. n. Y', $t);
    }
    $month = month_name((int) date('n', $t));
    $lang = page_translatable() ? current_lang() : 'cs';
    return in_array($lang, ['en', 'uk', 'vi'], true) ? date('j', $t) . ' ' . $month . ($lang === 'vi' ? ', ' : ' ') . date('Y', $t) : date('j', $t) . '. ' . $month . ' ' . date('Y', $t);
}
function cz_datetime(?string $iso): string
{
    return $iso && ($t = strtotime($iso)) ? date('j. n. Y H:i', $t) : '';
}
function file_size(int $bytes): string
{
    if ($bytes <= 0) {
        return '';
    }
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', ' ') . ' MB' : max(1, (int) round($bytes / 1024)) . ' kB';
}
function valid_date(string $s): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}
function tel_href(string $phone): string
{
    $n = preg_replace('/[^0-9+]/', '', $phone);
    return 'tel:' . (strlen($n) === 9 ? '+420' . $n : $n);
}

/** Bezpečné formátování textu: odstavce, odrážky (- ), nadpisy (## ), **tučně**, odkazy. */
/**
 * Jednoduché formátování textu. $notes: řádek bez pomlčky hned pod bodem výčtu je poznámka k tomuto bodu
 * (program termínu: „- Volba výboru“ + „Schvaluje se…“), ne nový odstavec.
 */
function format_text(string $text, bool $notes = false): string
{
    $inline = function (string $s): string {
        $s = e($s);
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        return preg_replace_callback('~https?://[^\s<]+[^\s<.,;:!?)]~u', fn($m) => '<a href="' . $m[0] . '" rel="noopener noreferrer">' . $m[0] . '</a>', $s);
    };
    $out = '';
    $paragraph = [];
    $list = [];
    $flush = function () use (&$out, &$paragraph, &$list, $inline) {
        if ($paragraph) {
            $out .= '<p>' . implode('<br>', array_map($inline, $paragraph)) . '</p>';
        }
        if ($list) {
            $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . implode('<br><span class="li-note">', array_map($inline, (array) $l)) . str_repeat('</span>', count((array) $l) - 1) . '</li>', $list)) . '</ul>';
        }
        $paragraph = $list = [];
    };
    foreach (explode("\n", trim(str_replace("\r", '', $text))) as $line) {
        $line = trim($line);
        if ($line === '') {
            $flush();
        } elseif (str_starts_with($line, '## ')) {
            $flush();
            $out .= '<h3>' . $inline(substr($line, 3)) . '</h3>';
        } elseif (str_starts_with($line, '- ')) {
            if ($paragraph) {
                $flush();
            }
            $list[] = substr($line, 2);
        } elseif ($notes && $list) {
            $list[count($list) - 1] = array_merge((array) $list[count($list) - 1], [$line]);
        } else {
            if ($list) {
                $flush();
            }
            $paragraph[] = $line;
        }
    }
    $flush();
    return $out;
}
function excerpt(string $text, int $len = 180): string
{
    $t = trim(preg_replace('/\s+/u', ' ', str_replace(['**', '## '], '', $text)));
    return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len)) . '…' : $t;
}
function icon(string $name): string
{
    static $paths = [
        'doc' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'pin' => '<path d="M12 17v5M8 3h8l-1 6 3 4H6l3-4z"/>',
        'chevron' => '<path d="M6 9l6 6 6-6"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'alert' => '<path d="M12 3 2 20h20zM12 10v4M12 17.5v.5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'flag' => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
        'wrench' => '<path d="M14.5 6.5a4 4 0 0 0 5 5L11 20a2.1 2.1 0 0 1-3-3l8.5-8.5a4 4 0 0 1-2-2z"/><path d="m14.5 6.5 3-3"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'download' => '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
        // 12/2026: ikony funkcí webu (plakát „Zkoušíme nový web“, přehledy)
        'megaphone' => '<path d="M3 10v4h3l7 4V6L6 10z"/><path d="M17 8.5a4 4 0 0 1 0 7M6 14l1.5 5h2.5L9 14"/>',
        'vote' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="m8 12 2.5 2.5L16 9"/>',
        'meter' => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/><path d="M9.5 15a2.5 2.5 0 0 0 2.5 2.5"/>',
        'wallet' => '<rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18M16 15h2M7 3h10"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l2 2"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'grid' => '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'building' => '<path d="M5 21V4h9v17M14 9h5v12M3 21h18M8 8h3M8 12h3M8 16h3"/>',
        'drop' => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'logout' => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M9 16l-4-4 4-4M5 12h11"/>',
        'home' => '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10M10 20v-6h4v6"/>',
        'sparkle' => '<path d="M12 3l2 5.5L19.5 10.5 14 12.5 12 18l-2-5.5L4.5 10.5 10 8.5z"/><path d="M19 17v4M17 19h4"/>',
        'phone-mobile' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
        'camera' => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.5"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'check' => '<path d="m5 12 4.5 4.5L19 7"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

// ---------- Přihlášení a oprávnění ----------

/** Přihlášený uživatel (v rámci požadavku se načte jednou). $reload = načíst znovu (testy, změna přihlášení v témže běhu). */
function user(bool $reload = false): ?array
{
    static $u = false;
    if ($u === false || $reload) {
        $u = empty($_SESSION['uid']) ? null : one('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
        // Po změně hesla (i správcem) přestávají platit všechna dřívější přihlášení.
        if ($u && !hash_equals(pw_fingerprint($u['password_hash']), (string) ($_SESSION['pv'] ?? ''))) {
            $u = null;
        }
        // Účet pracovníka správcovské firmy funguje jen po vstupu z partnerského portálu (ne heslem, odkazem ani SSO).
        if ($u && function_exists('partner_session_ok') && !partner_session_ok((int) $u['id'])) {
            $u = null;
        }
        // Vstup provozovatele pro přípravu webu platí jen do odeslání odkazu výboru (app/ext/priprava_lib.php).
        if ($u && !empty($_SESSION['prep']) && (!function_exists('prep_open') || !prep_open(TENANT))) {
            $u = null;
            unset($_SESSION['prep']);
        }
        if (!$u && isset($_SESSION['uid'])) {   // bez uid patří 'pv' přihlášení do konzole, tomu se nesmí nic smazat
            unset($_SESSION['uid'], $_SESSION['pv']);
        }
    }
    return $u;
}
function is_admin(): bool
{
    return (user()['role'] ?? '') === 'admin';
}
function require_login(): array
{
    if (!user()) {
        // i s parametry (?zpet=admin, filtr…), aby se po přihlášení otevřelo přesně to, co návštěvník chtěl
        $q = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
        $_SESSION['after_login'] = ($GLOBALS['PATH'] ?? '/') . (($GLOBALS['METHOD'] ?? 'GET') === 'GET' && $q !== '' ? '?' . $q : '');
        flash('Tato část webu je jen pro obyvatele domu. Přihlaste se prosím.', 'info');
        redirect('/prihlaseni');
    }
    return user();
}
function require_admin(): array
{
    $u = require_login();
    // Kontrolní komise: jen prohlížení – stránky administrace (GET) ano, jakákoli změna (POST) ne.
    if ($u['role'] === 'kontrola' && in_array($GLOBALS['METHOD'] ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true)) {
        $GLOBALS['AUDIT_READONLY'] = true;
        return $u;
    }
    if ($u['role'] === 'kontrola') {
        http_response_code(403);
        render('error', ['title' => 'Jen pro čtení', 'message' => 'Kontrolní komise má do administrace přístup jen pro čtení – změny může udělat správce webu (výbor).']);
        exit;
    }
    // Účetní domu: jen trasy, které před spuštěním obsluhy povolil accountant_gate() (app/ext/ucetni_lib.php).
    if ($u['role'] === 'ucetni') {
        return !empty($GLOBALS['ACCOUNTANT_OK']) ? $u : accountant_denied();
    }
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        render('error', ['title' => 'Přístup odepřen', 'message' => 'Tato část je určena jen správcům webu.']);
        exit;
    }
    return $u;
}
/** SQL podmínka viditelnosti aktualit pro aktuálního návštěvníka (nájemník nevidí obsah „Jen vlastníci“). */
function vis_sql(string $alias = ''): string
{
    $a = $alias ? "$alias." : '';
    if (!user()) {
        return "{$a}visibility = 'public'";
    }
    owners_only_ready();
    return viewer_is_tenant() ? "{$a}owners_only = 0" : '1=1';
}
/** Přihlášený je nájemník (ne správce): nevidí aktuality a dokumenty „Jen vlastníci“ a nedostává k nim upozornění. */
function viewer_is_tenant(?array $u = null): bool
{
    $u ??= user();
    return $u !== null && ($u['role'] ?? '') !== 'admin' && ($u['kind'] ?? '') === 'tenant';
}
/**
 * Smí obyvatel vidět výzvu k doplacení nedoplatku jednotky (upozornění na úvodu, blok „Doplatit nedoplatek“ s QR)?
 * Nájemník ne – nedoplatek jednotky platí vlastník (rozhodnutí provozovatele 12/2026); zálohu a předpis vidí dál.
 */
function pay_debt_visible(?array $u = null): bool
{
    return !viewer_is_tenant($u);
}
/**
 * Smí obyvatel vidět stav plateb jednotky (nedoplatek / přeplatek, kniha pohledávek)? Nájemník ne – je to informace
 * pro vlastníka, který si to s nájemníkem vyřídí sám (rozhodnutí provozovatele 12/2026). Měsíční zálohu vidí dál.
 */
function pay_state_visible(?array $u = null): bool
{
    return !viewer_is_tenant($u);
}
/** Sloupec owners_only u aktualit a dokumentů (12/2026), doplní se při prvním použití. */
function owners_only_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[pdo_key($pdo)])) {
        return;
    }
    $done[pdo_key($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    foreach (['posts', 'documents'] as $t) {
        $cols = db_columns($pdo, $t);
        if ($cols && !in_array('owners_only', $cols, true)) {
            $pdo->exec("ALTER TABLE $t ADD COLUMN owners_only " . ($mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'));
        }
    }
}
/** Volba ve formuláři (klíč VISIBILITY) → [visibility, owners_only] k uložení. */
function vis_store(string $key): array
{
    return match ($key) { 'owners' => ['residents', 1], 'residents' => ['residents', 0], default => ['public', 0] };
}
/** Uložený řádek (nebo rozpracovaný formulář) → klíč VISIBILITY. */
function vis_key(array $row): string
{
    $v = (string) ($row['visibility'] ?? 'public');
    return $v === 'owners' || !empty($row['owners_only']) ? 'owners' : ($v === 'residents' ? 'residents' : 'public');
}
/** Z uživatelů vybere ty, kterým obsah s danou viditelností smí přijít (u „Jen vlastníci“ bez nájemníků). */
function vis_recipient_ids(array $ids, string $key): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if ($key !== 'owners' || !$ids) {
        return $ids;
    }
    return array_map('intval', array_column(all("SELECT id FROM users WHERE id IN (" . implode(',', $ids) . ") AND (role = 'admin' OR kind <> 'tenant')"), 'id'));
}
function csrf_token(): string
{
    if (!empty($GLOBALS['SESSION_LAZY'])) {
        session_boot();   // stránka bez relace vykresluje formulář: relace (a její cookie) vznikne teď, hlavičky ještě neodešly
    }
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}
/**
 * Pole s formulářovým tokenem pro okno hlášení vložené do každé stránky. Na stránce bez relace (session_lazy_ok) zůstane
 * prázdné a skript si token vyžádá až při otevření okna (GET /hlaseni/token, assets/app.js) – jinak by okno v patičce
 * založilo relaci každému návštěvníkovi i robotovi. Kontrola při odeslání (check_csrf) se nemění.
 */
function csrf_field_deferred(): string
{
    return empty($GLOBALS['SESSION_LAZY']) ? csrf_field() : '<input type="hidden" name="_csrf" value="" data-csrf-url="' . e(url('/hlaseni/token')) . '">';
}

// ---------- Relace až když je potřeba a krátká mezipaměť veřejných stránek webu služby (12/2026) ----------

/** Veřejné stránky webu služby stejné pro každého nepřihlášeného: bez formuláře odesílaného POSTem a bez údajů návštěvníka. */
const SESSION_FREE_PAGES = ['/', '/cenik', '/o-nas', '/proc-my', '/povinnosti-vyboru', '/pruvodce', '/stav', '/novinky', '/bezpecnost', '/bezpecnost/protokol', '/pristupnost',
    '/podminky', '/ochrana-udaju', '/smazani-udaju', '/zpracovani-udaju', '/umela-inteligence', '/mesicni-informace-o-spotrebe', '/cena-servisu-vytahu', '/srovnani', '/vzory',
    '/doporuceni', '/pro-spravce/program', '/video', '/aplikace'];
/** Podstránky oblastí funkcí, články průvodce a vzory. */
const SESSION_FREE_PATTERN = '~^/(?:funkce|pruvodce|vzory)/[a-z][a-z-]{0,60}$~';
const PUBLIC_CACHE_SECONDS = 300;

function session_free_page(string $path): bool
{
    return in_array($path, SESSION_FREE_PAGES, true) || preg_match(SESSION_FREE_PATTERN, $path) === 1;
}
/**
 * Smí požadavek proběhnout bez relace? Jen veřejný web služby, čtení (GET/HEAD) stránky ze seznamu, bez parametrů
 * v adrese (označené odkazy ?z=…, ?ref=…, ?od=… si relaci ukládají) a jen když prohlížeč cookie relace neposlal.
 */
function session_lazy_ok(bool $platform, string $method, string $path, bool $hasSessionCookie, string $query): bool
{
    return $platform && !$hasSessionCookie && $query === '' && in_array($method, ['GET', 'HEAD'], true) && session_free_page($path);
}
/**
 * Smí odpověď na pět minut do mezipaměti (i sdílené)? Jen když relace nevznikla, odpověď je 200, požadavek nenesl žádnou
 * cookie (svj_theme, svj_festive, svj_snow a svj_lights mění HTML) ani parametry a odpověď sama žádnou cookie nenastavuje.
 * $headers = headers_list().
 */
function public_cache_ok(bool $sessionActive, int $status, array $cookies, string $query, array $headers): bool
{
    if ($sessionActive || $status !== 200 || $cookies !== [] || $query !== '') {
        return false;
    }
    foreach ($headers as $h) {
        if (stripos($h, 'Set-Cookie:') === 0 || (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false)) {
            return false;
        }
    }
    return true;
}
/**
 * Založí relaci (název, cookie a složku nastavil index.php). Volá se hned na začátku požadavku, nebo později ze stránky
 * bez relace, když ji něco opravdu potřebuje (csrf_token, flash). Po odeslání hlaviček už relaci založit nejde – vrátí false.
 */
function session_boot(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($GLOBALS['SESSION_LAZY']);
        return true;
    }
    if (headers_sent()) {
        return false;
    }
    $pending = !empty($GLOBALS['SESSION_LAZY']) && isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [];
    unset($GLOBALS['SESSION_LAZY']);
    session_start();
    // Přihlášení platí jen pro web, na kterém vzniklo: relaci nejde přenést na web jiného společenství ani do konzole platformy.
    $owner = (string) ($GLOBALS['SESSION_OWNER'] ?? (defined('TENANT') ? TENANT : ''));
    if (($_SESSION['t'] ?? $owner) !== $owner) {
        $_SESSION = [];
        session_regenerate_id(false);   // původní relaci nemažeme, patří jinému webu
    }
    $_SESSION['t'] = $owner;
    $_SESSION += $pending;   // co si stránka bez relace mezitím zapsala, se neztratí
    return true;
}
/**
 * Ukládání souboru v prohlížeči. Neveřejný soubor (dokument pro obyvatele, příloha, snímek) se neukládá vůbec: na společném
 * počítači by šel otevřít i po odhlášení. Veřejný si prohlížeč návštěvníka smí nechat ($seconds), sdílené mezipaměti ne.
 */
function file_cache(bool $public, int $seconds = 3600): void
{
    header('Cache-Control: private, ' . ($public ? 'max-age=' . $seconds : 'no-store'));
    header('Expires: ' . ($public ? gmdate('D, d M Y H:i:s', time() + $seconds) . ' GMT' : 'Thu, 19 Nov 1981 08:52:00 GMT'));   // jinak hosting doplní max-age=7200
    header_remove('Pragma');
}
/**
 * Konec požadavku, který začal bez relace (index.php, výstup je v bufferu): zapsala-li si stránka něco do relace, založí
 * ji dodatečně; jinak rozhodne o mezipaměti. Bez relace PHP hlavičky proti ukládání neposílá, proto je tu doplníme sami.
 */
function session_lazy_finish(): void
{
    if (headers_sent()) {
        return;
    }
    if (!empty($GLOBALS['SESSION_LAZY']) && !empty($_SESSION)) {
        session_boot();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;   // relace vznikla: hlavičky no-store poslalo PHP při jejím založení
    }
    $headers = headers_list();
    foreach ($headers as $h) {
        if (stripos($h, 'Cache-Control:') === 0) {
            return;   // stránka si o ukládání rozhodla sama
        }
    }
    if (public_cache_ok(false, (int) http_response_code(), $_COOKIE, (string) ($_SERVER['QUERY_STRING'] ?? ''), $headers)) {
        // private: jen prohlížeč návštěvníka, ne sdílené mezipaměti po cestě (tam by se návštěvy přestaly počítat úplně).
        header('Cache-Control: private, max-age=' . PUBLIC_CACHE_SECONDS);
        header('Vary: Cookie', false);   // návštěvník s cookie (relace, vzhled) dostane vždy vlastní odpověď
        // Vlastní Expires: bez něj hosting (mod_expires) přidá druhé Cache-Control s max-age=7200 a stránka by se držela 2 hodiny.
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + PUBLIC_CACHE_SECONDS) . ' GMT');
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');   // stejně jako PHP u relace; jinak by hosting doplnil max-age=7200
}
/**
 * Smazání v řádku seznamu (12/2026, jednotně pro kontakty, odečty a další evidence, hlášení, dokumenty a aktuality):
 * nevypadá jako Upravit vedle něj – je schované v nabídce „…“ řádku a označené jako nebezpečná akce. Potvrzení zůstává
 * ($confirm v data-confirm), odesílá se POST s CSRF. $name pojmenuje řádek pro čtečky obrazovky.
 */
function row_delete(string $action, string $confirm, string $name = '', string $label = 'Smazat'): string
{
    return '<details class="row-more" data-row-more><summary title="Další akce"><span aria-hidden="true">…</span><span class="sr-only">Další akce'
        . ($name !== '' ? ': ' . e($name) : '') . '</span></summary><div class="row-more-menu">'
        . '<form method="post" action="' . e(url($action)) . '" data-confirm="' . e($confirm) . '">' . csrf_field()
        . '<button class="row-delete" type="submit">' . icon('trash') . e($label) . '</button></form></div></details>';
}
/** Byl požadavek větší, než PHP přijme (post_max_size)? PHP pak zahodí celý obsah formuláře včetně _csrf. */
function post_too_large(): bool
{
    $limit = ini_size_bytes((string) ini_get('post_max_size'));
    return $_POST === [] && $_FILES === [] && $limit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit;
}
/** Hodnota z php.ini typu „8M“ v bajtech. */
function ini_size_bytes(string $v): int
{
    $v = trim($v);
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
}
/** Čeká volající odpověď JSON (odeslání na pozadí)? */
function wants_json(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}
/** Kód a text chyby, když formulář neprošel kontrolou CSRF: příliš velký požadavek (413), jinak vypršelý formulář (400). */
function csrf_error(): array
{
    return post_too_large()
        ? [413, 'Soubor je příliš velký', 'Odesílaný soubor je příliš velký – zmenšete ho nebo přiložte menší a zkuste to znovu.']
        : [400, 'Formulář vypršel', 'Vraťte se prosím zpět, načtěte stránku znovu a odešlete formulář ještě jednou.'];
}
function check_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
        [$code, $title, $msg] = csrf_error();
        http_response_code($code);
        if (wants_json()) {   // odeslání na pozadí (okno hlášení apod.) dostane srozumitelnou chybu v JSON, ne stránku
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'errors' => [$msg]], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($code === 400 && ($GLOBALS['LAYOUT'] ?? 'layout') === 'layout') {
            csrf_expired_recover();
        }
        render('error', ['title' => $title, 'message' => $msg]);
        exit;
    }
}

// ---------- Rozepsaný text: po chybě, vypršení formuláře nebo odhlášení se vrátí do formuláře ----------

const KEEP_INPUT_TTL = 1800;   // jak dlouho čeká uschovaný text na návrat do formuláře (s)

/** Textová pole odeslaného formuláře (bez hesel, kódů, tokenů a skrytých identifikátorů s podtržítkem); vnořená jako name[klic]. */
function keep_input_fields(array $post, string $prefix = ''): array
{
    $out = [];
    foreach ($post as $k => $v) {
        $name = $prefix === '' ? (string) $k : $prefix . '[' . $k . ']';
        if (preg_match('/(^_|pass|heslo|token|csrf|totp|otp|secret|tajn|(^|_)(kod|code|pin|iban|key|klic|sig)$)/i', (string) $k)) {
            continue;
        }
        if (is_array($v)) {
            if (!array_is_list($v)) {
                $out += keep_input_fields($v, $name);
            }
        } elseif (is_string($v) && $v !== '' && strlen($v) <= 20000) {
            $out[$name] = $v;
        }
    }
    return $out;
}
/**
 * Uschová, co návštěvník právě odeslal, aby se mu text vrátil do formuláře (formulář se pozná podle adresy odeslání).
 * $back = stránka, na které se má vrátit; jinak ji určí nejbližší redirect().
 */
function keep_input(?string $back = null, ?int $owner = null): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_SESSION)) {
        return;
    }
    $fields = keep_input_fields($_POST);
    if (!$fields || strlen((string) json_encode($fields)) > 60000) {
        return;
    }
    $_SESSION['old_input'] = ['action' => url($GLOBALS['PATH'] ?? '/'), 'fields' => $fields, 'at' => time(),
        'owner' => $owner ?? (int) ($_SESSION['uid'] ?? 0), 'back' => $back];
}
/** Kam se vrátit k formuláři: adresa stránky, ze které byl odeslán (jen z téhož webu), jinak adresa odeslání. */
function form_back_path(): string
{
    $ref = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    $host = strtolower((string) ($ref['host'] ?? '')) . (isset($ref['port']) ? ':' . $ref['port'] : '');
    $base = $GLOBALS['BASE'] ?? '';
    $path = (string) ($ref['path'] ?? '');
    if ($host !== '' && $host === strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) && ($base === '' || str_starts_with($path, $base . '/') || $path === $base)) {
        $path = substr($path, strlen($base)) ?: '/';
        if (preg_match('~^/(?![/\\\\])~', $path)) {
            return $path . (isset($ref['query']) ? '?' . $ref['query'] : '');
        }
    }
    return $GLOBALS['PATH'] ?? '/';
}
/**
 * Odeslání přišlo z vlastního webu: prohlížeč poslal cookie relace (cizí web ji při odeslání formuláře kvůli SameSite
 * nepošle) a hlavička Sec-Fetch-Site, případně Origin, neukazuje na cizí web.
 */
function form_from_own_site(): bool
{
    if (!isset($_COOKIE[session_name()])) {
        return false;
    }
    $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($site !== '') {
        return $site === 'same-origin';
    }
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '' || $origin === 'null') {
        return $origin === '';
    }
    $o = parse_url($origin);
    $host = strtolower((string) ($o['host'] ?? '')) . (isset($o['port']) ? ':' . $o['port'] : '');
    return $host === strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
}
/** Uschovaný text pro tuto stránku (jednorázově) – pro data-old-input v rozvržení; null = nic. */
function old_input_take(): ?array
{
    $o = $_SESSION['old_input'] ?? null;
    if (!$o) {
        return null;
    }
    $uid = (int) ($_SESSION['uid'] ?? 0);
    if (time() - (int) $o['at'] > KEEP_INPUT_TTL || ((int) $o['owner'] !== 0 && (int) $o['owner'] !== $uid && $uid !== 0)) {
        unset($_SESSION['old_input']);   // prošlé, nebo se mezitím přihlásil někdo jiný
        return null;
    }
    if ($o['back'] === null) {
        unset($_SESSION['old_input']);   // obsluha formulář vykreslila sama i s hodnotami
        return null;
    }
    if ($uid !== (int) $o['owner'] || strtok((string) $o['back'], '?#') !== ($GLOBALS['PATH'] ?? '/')) {
        return null;   // ještě nejsme zpátky u formuláře (např. přihlašovací stránka cestou)
    }
    unset($_SESSION['old_input']);
    return ['action' => $o['action'], 'fields' => $o['fields']];
}
/**
 * Formulář neprošel kontrolou, protože relace mezitím skončila (nečinnost, nové přihlášení) nebo stránka byla otevřená dlouho.
 * Text se uschová a návštěvník se vrátí k formuláři; byl-li odhlášen, nejdřív přes přihlášení. Přihlašovací stránka se jen
 * znovu ukáže s vyplněným e-mailem.
 */
function csrf_expired_recover(): void
{
    $path = $GLOBALS['PATH'] ?? '/';
    if ($path === '/prihlaseni') {
        http_response_code(422);
        render('login', ['title' => 'Přihlášení', 'email' => mb_substr(post('email'), 0, 200), 'error' => 'Přihlašovací stránka byla otevřená dlouho. Zadejte prosím heslo znovu.']);
        exit;
    }
    if ($path === '/odhlaseni') {
        if (form_from_own_site()) {
            apns_logout();
        }
        redirect('/');
    }
    $back = form_back_path();
    $expired = (int) ($GLOBALS['EXPIRED_UID'] ?? 0);
    if (form_from_own_site()) {
        keep_input($back, $expired ?: null);   // cizí web nesmí návštěvníkovi předvyplnit formulář
    }
    if ($expired) {
        $_SESSION['after_login'] = $back;
        flash('Po delší nečinnosti jsme Vás z bezpečnostních důvodů odhlásili. Přihlaste se prosím – co jste napsali, Vám vrátíme do formuláře.', 'info');
        redirect('/prihlaseni');
    }
    flash('Stránka byla otevřená dlouho, a tak se formulář neodeslal. Text jsme Vám ve formuláři ponechali – zkontrolujte ho a odešlete znovu.', 'error');
    redirect($back);
}
function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function random_password(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $p = '';
    for ($i = 0; $i < 12; $i++) {
        $p .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $p;
}
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// ---------- Soubory ----------

/** Uloží nahraný soubor a vrátí [filename, original_name, size], nebo text chyby. */
function store_upload(array $f): array|string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Soubor je příliš velký (limit serveru je ' . ini_get('upload_max_filesize') . ').'
            : 'Soubor se nepodařilo nahrát.';
    }
    $orig = basename((string) $f['name']);
    if ($error = upload_check($orig, (string) $f['tmp_name'], (int) ($f['size'] ?? 0))) {
        return $error;
    }
    $name = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        return 'Soubor se nepodařilo uložit. Zkontrolujte práva zápisu do složky storage.';
    }
    return [$name, $orig, (int) filesize(UPLOAD_DIR . '/' . $name)];
}
/** Kontrola souboru před uložením (limit úložiště, povolená přípona, obsah odpovídá příponě); vrací text chyby, nebo null. */
function upload_check(string $orig, string $path, int $size): ?string
{
    if ($limitError = plan_limit_error('storage', (int) ceil($size / 1048576))) {
        return $limitError;
    }
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXT, true)) {
        return 'Nepovolený typ souboru. Povolené jsou: ' . implode(', ', ALLOWED_EXT) . '.';
    }
    if (!upload_mime_ok($ext, $path)) {
        return 'Obsah souboru neodpovídá jeho příponě (.' . $ext . '). Soubor nebyl nahrán.';
    }
    return null;
}
/** Obsah souboru odpovídá příponě – přejmenovaný program nebo skript se nenahraje (i ve stažení ze starého webu). */
function upload_mime_ok(string $ext, string $path): bool
{
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $expected = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']][$ext]
        ?? ['application/zip', 'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream', 'application/x-ole-storage', 'application/CDFV2',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.spreadsheet'];
    return in_array($mime, $expected, true);
}
/** Uloží soubor z paměti (např. přílohu e-mailu) se stejnými kontrolami jako nahraný soubor; vrací [filename, original_name, size], nebo text chyby. */
function store_file_data(string $orig, string $data): array|string
{
    $orig = basename(str_replace('\\', '/', $orig));
    $tmp = UPLOAD_DIR . '/.tmp-' . bin2hex(random_bytes(8));
    if (@file_put_contents($tmp, $data) === false) {
        return 'Soubor se nepodařilo uložit. Zkontrolujte práva zápisu do složky storage.';
    }
    if ($error = upload_check($orig, $tmp, strlen($data))) {
        @unlink($tmp);
        return $error;
    }
    $name = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!@rename($tmp, UPLOAD_DIR . '/' . $name)) {
        @unlink($tmp);
        return 'Soubor se nepodařilo uložit.';
    }
    return [$name, $orig, strlen($data)];
}
/** Převede $_FILES['x'] s atributem multiple na seznam jednotlivých souborů. */
function uploaded_list(string $key): array
{
    $f = $_FILES[$key] ?? null;
    if (!$f || !is_array($f['name'])) {
        return [];
    }
    $out = [];
    foreach ($f['name'] as $i => $n) {
        if ($f['error'][$i] !== UPLOAD_ERR_NO_FILE) {
            $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
    }
    return $out;
}
function delete_document(int $id): void
{
    $d = one('SELECT filename FROM documents WHERE id = ?', [$id]);
    if ($d && $d['filename'] && preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $d['filename'])) {
        @unlink(UPLOAD_DIR . '/' . $d['filename']);
    }
    q('DELETE FROM documents WHERE id = ?', [$id]);
    if (function_exists('docver_purge')) {
        docver_purge($id);   // starší verze souboru (app/ext/docver_lib.php)
    }
}
function http_download(string $url, bool $allowHttp = false): ?string
{
    if (!preg_match($allowHttp ? '~^https?://~i' : '~^https://~i', $url)) {
        return null;
    }
    if (function_exists('curl_init')) {
        $proto = $allowHttp ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROTOCOLS => $proto, CURLOPT_REDIR_PROTOCOLS => $proto, CURLOPT_MAXREDIRS => 5, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; prevod-webu-SVJ)']);
        $data = curl_exec($ch);
        $ok = $data !== false && curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
        curl_close($ch);
        return $ok ? $data : null;
    }
    $data = @file_get_contents($url);
    return $data === false ? null : $data;
}
/** Stáhne soubory, které zatím leží jen na starém webu, do úložiště tohoto webu. Vrací [staženo, chyb, zbývá]. */
function import_external_files(int $limit): array
{
    return import_external_files_into(db(), UPLOAD_DIR, $limit);
}
/**
 * Totéž pro libovolnou databázi a složku (konzole platformy stahuje za společenství).
 * Převzatý dokument nesmí zůstat jen odkazem na starý web – ten může kdykoli zaniknout.
 * $seconds omezí, jak dlouho se stahuje v jednom požadavku (0 = bez omezení, jen podle $limit).
 */
function import_external_files_into(PDO $pdo, string $uploadDir, int $limit, int $seconds = 0, bool $retryFailed = false): array
{
    $done = $failed = 0;
    if ($retryFailed) {
        // Výslovně „zkusit znovu“: dříve neúspěšné se vrátí mezi čekající.
        $pdo->exec("UPDATE documents SET external_url = substr(external_url, 8) WHERE external_url LIKE 'failed:%'");
        $pdo->exec("UPDATE documents SET external_url = replace(external_url, 'https-failed://', 'https://') WHERE external_url LIKE 'https-failed://%'");
    }
    $start = time();
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }
    // Neúspěšné pokusy se označí předponou „failed:“ a zkusí se znovu, až nezbude nic nevyzkoušeného.
    $rows = $pdo->query("SELECT id, external_url, original_name FROM documents WHERE filename IS NULL AND (external_url LIKE 'https://%' OR external_url LIKE 'http://%') ORDER BY id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        if ($seconds > 0 && time() - $start >= $seconds) {
            break;
        }
        $url = (string) $r['external_url'];
        $ext = external_doc_ext($r);
        $data = in_array($ext, ALLOWED_EXT, true) ? http_download($url, true) : null;
        if (($data === null || $data === '') && in_array($ext, ALLOWED_EXT, true)) {
            // Některé soubory má původní web uložené pod názvem bez diakritiky, i když na ně odkazuje s diakritikou.
            $cut = strrpos($url, '/') + 1;
            $plain = rawurlencode(strip_accents(rawurldecode(substr($url, $cut))));
            if ($plain !== substr($url, $cut)) {
                $data = http_download(substr($url, 0, $cut) . $plain, true);
            }
        }
        if ($data === null || $data === '') {
            $failed++;
            $pdo->prepare("UPDATE documents SET external_url = ? WHERE id = ?")->execute(['failed:' . $url, $r['id']]);
            continue;
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        file_put_contents($uploadDir . '/' . $name, $data);
        $pdo->prepare('UPDATE documents SET filename = ?, size = ?, external_url = NULL, content = NULL WHERE id = ?')->execute([$name, strlen($data), $r['id']]);
        $done++;
    }
    $untried = (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE filename IS NULL AND (external_url LIKE 'https://%' OR external_url LIKE 'http://%')")->fetchColumn();
    // Neúspěšné zůstávají označené („failed:“), aby je konzole vypsala s důvodem; znovu se zkusí jen na výslovné přání.
    return [$done, $failed, $untried];
}
/** Přípona souboru dokumentu – z původního názvu, jinak z adresy. */
function external_doc_ext(array $d): string
{
    $ext = strtolower(pathinfo((string) ($d['original_name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === '') {
        $url = preg_replace('~^(failed:|https-failed://)~', 'https://', (string) ($d['external_url'] ?? ''));
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    }
    return $ext;
}
/** Kolik dokumentů je pořád jen odkazem na cizí web (převod souborů není dokončený). */
function external_doc_count(PDO $pdo): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE filename IS NULL AND external_url IS NOT NULL AND external_url <> ''")->fetchColumn();
}
/** Dokumenty, které zůstaly jen odkazem, s důvodem, proč je nejde stáhnout automaticky. */
function external_doc_list(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query("SELECT id, title, category, original_name, external_url, doc_date FROM documents WHERE filename IS NULL AND external_url IS NOT NULL AND external_url <> '' ORDER BY doc_date DESC, id")->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $raw = (string) $d['external_url'];
        $url = preg_replace(['~^failed:~', '~^https-failed://~'], ['', 'https://'], $raw);
        $ext = external_doc_ext($d);
        $d['url'] = $url;
        $d['reason'] = !preg_match('~^https?://~i', $url) ? 'Neplatná adresa souboru – soubor je potřeba nahrát ručně.'
            : (!in_array($ext, ALLOWED_EXT, true) ? 'Typ souboru „' . ($ext !== '' ? $ext : 'bez přípony') . '“ web neukládá (povolené: ' . implode(', ', ALLOWED_EXT) . '). Převeďte ho např. do PDF a nahrajte ručně.'
            : (str_starts_with($raw, 'failed:') || str_starts_with($raw, 'https-failed://') ? 'Starý web soubor nevydal (smazaný, přejmenovaný nebo za přihlášením).' : 'Zatím nezkoušeno.'));
        $out[] = $d;
    }
    return $out;
}
function strip_accents(string $s): string
{
    static $map = ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
        'Á' => 'A', 'Č' => 'C', 'Ď' => 'D', 'É' => 'E', 'Ě' => 'E', 'Í' => 'I', 'Ň' => 'N', 'Ó' => 'O', 'Ř' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ů' => 'U', 'Ý' => 'Y', 'Ž' => 'Z',
        'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ľ' => 'l', 'ĺ' => 'l', 'ô' => 'o', 'ŕ' => 'r', 'Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'Ľ' => 'L', 'Ô' => 'O'];
    return strtr($s, $map);
}
function post_documents(int $postId): array
{
    return all('SELECT d.* FROM documents d JOIN post_documents pd ON pd.document_id = d.id WHERE pd.post_id = ? ORDER BY d.title', [$postId]);
}
/**
 * Nápověda k této stránce (malé „?“, app/views/_page_help.php a _resident_help.php) se připojí vpravo vedle prvního
 * nadpisu H1 stránky – obsah neodsouvá. Stránka bez H1 dostane „?“ v pravém horním rohu obsahu.
 */
/**
 * Řady filtrů s pěti a více volbami: na telefonu je nahradí jeden řádek „Kategorie: Vše“ s nabídkou odspodu (styly v ds-app.css),
 * na počítači zůstanou tlačítka. Řady bez vybrané volby (odkazy na části stránky) se nemění.
 */
function chips_sheet(string $content): string
{
    $i = 0;
    return (string) preg_replace_callback('~<nav class="chips" aria-label="([^"]*)">(.*?)</nav>~s', function (array $m) use (&$i): string {
        if (preg_match_all('~<a\b([^>]*)>(.*?)</a>~s', $m[2], $links, PREG_SET_ORDER) < 5 || str_contains($m[2], '<span')) {
            return $m[0];
        }
        $rows = $now = '';
        foreach ($links as $l) {
            $on = str_contains($l[1], 'aria-current');
            $now = $on ? $l[2] : $now;
            $rows .= '<a class="app-row"' . (preg_match('~\shref="[^"]*"~', $l[1], $h) ? $h[0] : '') . ($on ? ' aria-current="true"' : '') . '><span class="app-text"><strong>' . $l[2] . '</strong></span></a>';
        }
        if ($now === '') {
            return $m[0];
        }
        $id = 'app-filtr-' . ++$i;
        return '<button class="chips-pick" type="button" popovertarget="' . $id . '"><span class="chips-pick-label">' . $m[1] . '</span><strong>' . $now . '</strong>' . icon('chevron') . '</button>'
            . '<nav class="chips chips-many" aria-label="' . $m[1] . '">' . $m[2] . '</nav>'
            . '<div class="app-sheet" id="' . $id . '" popover aria-label="' . $m[1] . '"><h2>' . $m[1] . '</h2><div class="app-list">' . $rows . '</div></div>';
    }, $content);
}
/**
 * Záložky uvnitř stránky nastavení (konzole i web domu; přepíná je assets/app.js, „data-set-tabs“). Na telefonu je – stejně jako
 * dlouhé řady filtrů výš – nahradí řádek „Část: E-maily“ s nabídkou odspodu, řadu záložek tam styly (ds-app.css) skrývají.
 * $tabs = klíč => název, $open = část k otevření, $moved = dřívější kotva => nová adresa.
 */
function set_tabs_html(array $tabs, string $label, string $open = '', array $moved = []): string
{
    $nav = $rows = '';
    foreach ($tabs as $k => $name) {
        $nav .= '<a href="#' . e($k) . '" data-set-tab="' . e($k) . '">' . e($name) . '</a>';
        $rows .= '<a class="app-row" href="#' . e($k) . '" data-set-go="' . e($k) . '"><span class="app-text"><strong>' . e($name) . '</strong></span></a>';
    }
    return '<button class="chips-pick" type="button" popovertarget="app-cast" data-set-pick><span class="chips-pick-label">Část</span><strong>' . e((string) reset($tabs)) . '</strong>' . icon('chevron') . '</button>'
        . '<nav class="admin-tabs set-tabs" data-set-tabs aria-label="' . e($label) . '"' . ($open !== '' ? ' data-set-open="' . e($open) . '"' : '')
        . ($moved ? ' data-set-moved="' . e((string) json_encode($moved, JSON_UNESCAPED_SLASHES)) . '"' : '') . '>' . $nav . '</nav>'
        . '<div class="app-sheet" id="app-cast" popover aria-label="' . e($label) . '"><h2>' . e($label) . '</h2><div class="app-list">' . $rows . '</div></div>';
}
/**
 * Tlačítka „+ …“ v záhlaví stránky administrace: [obsah s označenými tlačítky (btn-create), [[adresa, název], …]].
 * Na telefonu je v záhlaví nahradí tlačítko + ve spodní liště, které je nabídne jako první (app/views/_app_nav.php).
 * Totéž platí pro sbalený formulář uvnitř stránky: <details class="… add-form" id="…"><summary>+ Název</summary>.
 * Formulář, který je na stránce vidět pořád, zůstává a + na něj sjede: id="…" data-create="Název".
 */
function page_create(string $content): array
{
    $items = [];
    $out = preg_replace_callback('~<header class="page-head[^>]*>.*?</header>~s', function (array $head) use (&$items): string {
        return (string) preg_replace_callback('~<a class="(btn[^"]*)" href="([^"]*)"([^>]*)>\+ (.*?)</a>~s', function (array $m) use (&$items): string {
            $items[] = [$m[2], trim(strip_tags($m[4]))];
            return '<a class="' . $m[1] . ' btn-create" href="' . $m[2] . '"' . $m[3] . '>+ ' . $m[4] . '</a>';
        }, $head[0]);
    }, $content, 1);
    $content = is_string($out) ? $out : $content;
    $out = preg_replace_callback('~(<details class="[^"]*\badd-form\b[^"]*" id="([a-z0-9-]+)"[^>]*><summary>(?:<strong>)?)\+ ([^<]+)~', function (array $m) use (&$items): string {
        $items[] = ['#' . $m[2], trim($m[3])];
        return $m[1] . '<span><span class="add-plus">+ </span>' . $m[3] . '</span>';   // jeden obal: summary je flex a rozhodil by + od názvu
    }, $content);
    $content = is_string($out) ? $out : $content;
    preg_match_all('~ id="([a-z0-9-]+)" data-create="([^"]+)"~', $content, $m, PREG_SET_ORDER);
    foreach ($m as [, $id, $label]) {
        $items[] = ['#' . $id, $label];
    }
    return [$content, $items];
}
/**
 * Šipka zpět v hlavičce na telefonu (hlášení 24. 12. 2026: „nevím, jak se dostat zpět tam, kde jsem byl“): vede na předchozí stránku,
 * kterou si pamatuje prohlížeč (assets/app.js). Kdo přišel rovnou (z e-mailu), toho vrátí na nadřazenou stránku z odkazu „← …“ na stránce.
 * Vrací [obsah, adresa nadřazené stránky nebo '']. Odkazy „← …“ dostanou třídu zpet-up a na telefonu je šipka zastoupí, ať nejsou dvě;
 * výjimkou je listování po letech („← 2025“) a odkaz na jinou část téže stránky ($path).
 */
function page_back(string $content, string $path = ''): array
{
    $up = '';
    $out = preg_replace_callback('~<a ([^>]*?)href="([^"]*)"([^>]*)>\s*←\s*([^<]*)</a>(\s*·\s*)?~u', function (array $m) use (&$up, $path): string {
        if (preg_match('~^\d{4}\s*$~', $m[4]) || ($path !== '' && explode('#', explode('?', $m[2])[0])[0] === url($path))) {
            return $m[0];
        }
        $up = $up !== '' ? $up : $m[2];
        $attr = $m[1] . 'href="' . $m[2] . '"' . $m[3];
        $attr = preg_match('~\bclass="~', $attr) ? preg_replace('~\bclass="~', 'class="zpet-up ', $attr, 1) : 'class="zpet-up" ' . $attr;
        return '<a ' . $attr . '>← ' . $m[4] . '</a>' . (isset($m[5]) ? '<span class="zpet-up">' . $m[5] . '</span>' : '');
    }, $content);
    $out = is_string($out) ? $out : $content;
    $one = preg_replace('~<p class="crumbs([^"]*)">(\s*<a class="zpet-up"[^>]*>[^<]*</a>\s*</p>)~u', '<p class="crumbs crumbs-up$1">$2', $out);
    return [is_string($one) ? $one : $out, $up];
}
function page_back_button(string $home, string $up): string
{
    return '<a class="app-set app-zpet" href="' . ($up !== '' ? $up : $home) . '" data-zpet data-home="' . $home . '" aria-label="Zpět" title="Zpět"' . ($up === '' ? ' hidden' : '') . '>' . icon('chevron') . '</a>';
}
function page_help_attach(string $content, string $help): string
{
    if ($help === '') {
        return $content;
    }
    $out = preg_replace_callback('~<h1\b[^>]*>.*?</h1>~s', fn($m) => '<div class="page-title-row">' . $m[0] . $help . '</div>', $content, 1, $n);
    return $n && is_string($out) ? $out : '<div class="wrap page-help-solo">' . $help . '</div>' . $content;
}
function author_label(?array $row): string
{
    if (!$row || empty($row['author_name'])) {
        return 'Bývalý uživatel';
    }
    $position = position_label(['id' => (int) ($row['author_id'] ?? $row['user_id'] ?? 0)]);
    return $row['author_name'] . (!empty($row['author_units']) ? ' (' . $row['author_units'] . ')' : '') . ($position !== '' ? ' · ' . mb_strtolower($position) : '');
}
/** Funkce člověka ve společenství („Předseda výboru“), nebo prázdný text. Stačí řádek s id; funkce všech se načtou jednou. */
function position_label(array $user): string
{
    static $map = null;
    if (isset($user['position'])) {
        return $user['position'] !== '' ? (POSITIONS[$user['position']] ?? '') : '';
    }
    $map ??= array_column(all("SELECT id, position FROM users WHERE position <> ''"), 'position', 'id');
    $p = $map[(int) ($user['id'] ?? 0)] ?? '';
    return $p !== '' ? (POSITIONS[$p] ?? '') : '';
}
/** Štítek s funkcí za jménem (HTML), nebo nic. */
function position_tag(array $user): string
{
    $label = position_label($user);
    return $label !== '' ? ' <span class="tag tag-position">' . e($label) . '</span>' : '';
}

// ---------- E-maily ----------

/** Úplná adresa webu včetně domény – pro odkazy v e-mailech. */
function absolute_url(string $path = '/'): string
{
    // Pevně nastavená adresa webu má přednost – odkazy v e-mailech pak nejde podvrhnout upravenou hlavičkou požadavku.
    $fixed = setting('site_url');
    if (preg_match('~^https?://[A-Za-z0-9.\-]+(:\d+)?(/[^\s]*)?$~', $fixed)) {
        return rtrim($fixed, '/') . $path;
    }
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}
function mail_recipients(string $audience): array
{
    // Účty založené správcem dostávají zprávy i před prvním přihlášením; lidé pozvaní jiným obyvatelem až po přijetí pozvánky.
    return db_once('mail_recipients:' . TENANT . ':' . $audience, fn() => all("SELECT id, name, email FROM users WHERE active = 1 AND email_notify = 1 AND (password_hash <> '!' OR invited_by IS NULL) AND " . not_accountant_sql()
        . ($audience === 'owners' ? " AND kind = 'owner'" : '') . ' ORDER BY name'));
}
/** Odešle jeden e-mail jako prostý text v UTF-8. Vrací, zda ho server přijal k odeslání. */
function send_mail(string $to, string $subject, string $text, ?string $html = null, ?string $from = null, ?string $fromName = null, ?string $replyTo = null): bool
{
    $from ??= setting('mail_from');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL) || $to === LETTER_NO_EMAIL) {   // web z dopisu, který ještě nikdo nepřevzal
        return false;
    }
    $logTo = $to;
    $logSubject = $subject;
    // Zkušební prostředí: e-maily nejdou skutečným lidem, ale na jednu adresu z nastavení (nebo se neodešlou vůbec).
    if (is_staging()) {
        $catch = (string) (app_config()['staging_mail'] ?? '');
        if (!filter_var($catch, FILTER_VALIDATE_EMAIL)) {
            // Bez adresy pro zachytávání se ve zkušebním prostředí nic neodesílá – jen se zapíše, co by odešlo.
            @file_put_contents(ROOT_STORAGE . '/mail-staging.log', date('Y-m-d H:i:s') . "\t$to\t$subject\n", FILE_APPEND);
            $GLOBALS['MAIL_LAST'] = 'staging-off';
            return true;
        }
        $subject = '[STAGING pro ' . $to . '] ' . $subject;
        $to = $catch;
    }
    $name = trim(preg_replace('/[\r\n"<>]+/', ' ', $fromName ?? setting('mail_from_name', site('name'))));
    $subject = trim(preg_replace('/\s+/u', ' ', $subject));
    // Odpovědi: na adresu, kterou výbor nastavil; bez ní správci webu domu, jehož adresa je i v patičce (12/2026).
    // Odesílatel bývá schránka služby – odpověď souseda by tam výbor nikdy neviděl.
    if ($replyTo === null && defined('TENANT')) {
        $replyTo = array_values(array_filter([setting('mail_reply_to'), setting('webmaster_email')], fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)))[0] ?? null;
    }
    $replyTo ??= $from;
    if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $replyTo = $from;
    }
    $domain = substr(strrchr($from, '@'), 1);
    $headers = [
        'From' => mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n") . ' <' . $from . '>',
        'Reply-To' => $replyTo,
        'Date' => date('r'),
        // Identifikátor na doméně odesílatele (jinak ho doplní server s cizí doménou, což filtry hodnotí hůř).
        'Message-ID' => '<' . bin2hex(random_bytes(12)) . '.' . time() . '@' . $domain . '>',
        'MIME-Version' => '1.0',
        'Auto-Submitted' => 'auto-generated',
    ];
    // Text i HTML verze; kódování quoted-printable (u čitelného textu ho filtry hodnotí lépe než base64).
    $plain = quoted_printable_encode(str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $text)));
    $html ??= mail_text_html($text);
    $b = 'svj-' . bin2hex(random_bytes(12));
    $headers['Content-Type'] = 'multipart/alternative; boundary="' . $b . '"';
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n$plain\r\n"
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode(str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\r\n"], $html)) . "\r\n--$b--\r\n";
    $msg = ['to' => $to, 'from' => $from, 'subject' => mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n"), 'headers' => $headers, 'body' => $body];
    $ok = function_exists('mailq_send') ? mailq_send($msg) : mail_deliver($msg);
    if (function_exists('sentlog_mail')) {
        sentlog_mail($logTo, $logSubject, $ok);   // záznam odeslaných e-mailů pro výbor (app/ext/odeslane_lib.php)
    }
    return $ok;
}
/**
 * Základ vzhledu e-mailů (12/2026, sladěno s novým vzhledem webu): bezpatkové systémové písmo a neutrální barvy textu
 * (--ink #1d1d1f, --muted #6e6e73, --line #d2d2d7). E-maily jsou záměrně prostý text s odkazy, bez tlačítek a obrázků.
 */
const MAIL_BASE_STYLE = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.5;color:#1d1d1f";
/** Prostý text e-mailu jako jednoduché HTML (odstavce, řádky, odkazy) – zprávy s oběma verzemi méně padají do spamu. */
function mail_text_html(string $text): string
{
    $html = '';
    foreach (preg_split('/\n\s*\n/u', trim(str_replace(["\r\n", "\r"], "\n", $text))) as $para) {
        $p = nl2br(e($para), false);
        $p = preg_replace('~(https?://[^\s<]+[^\s<.,;:!?)])~u', '<a href="$1">$1</a>', $p);
        $html .= '<p style="margin:0 0 14px">' . $p . "</p>\n";
    }
    return '<!doctype html><html lang="cs"><head><meta charset="utf-8"></head><body style="' . MAIL_BASE_STYLE . '">'
        . '<div style="max-width:600px">' . $html . '</div></body></html>';
}
/** Předá hotovou zprávu serveru (SMTP z config.php, jinak PHP mail()). */
function mail_deliver(array $msg): bool
{
    // Testy: zprávy se jen zapíší do souboru (SVJ_MAIL_CAPTURE), nic se neodešle.
    if (($capture = getenv('SVJ_MAIL_CAPTURE')) && in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
        file_put_contents($capture, json_encode(['to' => $msg['to'], 'subject' => $msg['subject'], 'body' => $msg['body'], 'reply_to' => (string) ($msg['headers']['Reply-To'] ?? '')], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        $GLOBALS['MAIL_LAST'] = 'capture';
        return true;
    }
    $smtp = app_config()['smtp'] ?? null;
    if (is_array($smtp) && !empty($smtp['host'])) {
        $GLOBALS['MAIL_LAST'] = 'smtp';
        return smtp_send($smtp, $msg['from'], $msg['to'], $msg['subject'], $msg['headers'], $msg['body']);
    }
    $GLOBALS['MAIL_LAST'] = 'mail';
    $params = preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+$/', $msg['from']) ? '-f' . $msg['from'] : '';
    return @mail($msg['to'], $msg['subject'], $msg['body'], $msg['headers'], $params);
}
/**
 * Odeslání přes SMTP server (Seznam, Gmail, Brevo, hosting…). Konfigurace v storage/config.php:
 * 'smtp' => ['host' => 'smtp.seznam.cz', 'port' => 465, 'secure' => 'ssl', 'user' => '…', 'password' => '…'].
 * secure: 'ssl' (port 465), 'tls' (STARTTLS, port 587) nebo '' (bez šifrování – jen pro místní testovací server).
 */
function smtp_send(array $c, string $from, string $to, string $subject, array $headers, string $body): bool
{
    $secure = strtolower((string) ($c['secure'] ?? ((int) ($c['port'] ?? 587) === 465 ? 'ssl' : 'tls')));
    $port = (int) ($c['port'] ?? ($secure === 'ssl' ? 465 : 587));
    $err = '';
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT,
        stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]));
    if (!$fp) {
        $GLOBALS['MAIL_ERROR'] = 'Nepodařilo se připojit k ' . $c['host'] . ':' . $port . ' (' . $errstr . ').';
        return false;
    }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };
    $cmd = function (string $line, array $ok) use ($fp, $read, &$err): bool {
        if ($line !== '') {
            fwrite($fp, $line . "\r\n");
        }
        $res = $read();
        if (!in_array((int) substr($res, 0, 3), $ok, true)) {
            $err = trim($res) !== '' ? trim(preg_replace('/\s+/', ' ', $res)) : 'server neodpověděl';
            return false;
        }
        return true;
    };
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
    $ok = $cmd('', [220]) && $cmd('EHLO ' . $host, [250]);
    if ($ok && $secure === 'tls') {
        $ok = $cmd('STARTTLS', [220]) && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) && $cmd('EHLO ' . $host, [250]);
    }
    if ($ok && !empty($c['user'])) {
        $ok = $cmd('AUTH LOGIN', [334]) && $cmd(base64_encode((string) $c['user']), [334]) && $cmd(base64_encode((string) ($c['password'] ?? '')), [235]);
    }
    $ok = $ok && $cmd('MAIL FROM:<' . $from . '>', [250]) && $cmd('RCPT TO:<' . $to . '>', [250, 251]) && $cmd('DATA', [354]);
    if ($ok) {
        $head = ['Date' => date('r'), 'To' => '<' . $to . '>', 'Subject' => $subject, 'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? $host) . '>'] + $headers;
        $msg = '';
        foreach ($head as $k => $v) {
            $msg .= $k . ': ' . $v . "\r\n";
        }
        $msg .= "\r\n" . preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $body));
        fwrite($fp, $msg . "\r\n.\r\n");
        $ok = $cmd('', [250]);
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    if (!$ok) {
        $hint = match (true) {
            str_contains($err, '5.7.9') || str_contains($err, 'InvalidSecondFactor') => ' Účet má dvoufázové ověření: místo běžného hesla vytvořte „heslo aplikace“ (u Googlu: myaccount.google.com/apppasswords) a vložte ho do storage/config.php.',
            str_starts_with($err, '535') || str_contains($err, '5.7.8') => ' Jméno nebo heslo nesedí – zkontrolujte user a password v storage/config.php.',
            default => '',
        };
        $GLOBALS['MAIL_ERROR'] = 'SMTP server odmítl zprávu: ' . mb_substr($err, 0, 200) . $hint;
    }
    return $ok;
}
/** Jak web posílá e-maily – pro poctivou zprávu správci, kam e-mail opravdu odešel. */
function mail_route(): string
{
    if (is_staging()) {
        return filter_var((string) (app_config()['staging_mail'] ?? ''), FILTER_VALIDATE_EMAIL) ? 'staging-catch' : 'staging-off';
    }
    if (!empty(app_config()['smtp']['host'])) {
        return 'smtp';
    }
    // Na vlastním počítači (vestavěný server PHP) funkce mail() zprávu jen předá místnímu programu, který ji obvykle nikam nedoručí.
    // Kdo má na počítači nastavené vlastní doručování (sendmail_path v php.ini), tomu věříme.
    $custom = !in_array(trim((string) ini_get('sendmail_path')), ['', '/usr/sbin/sendmail -t -i', '/usr/sbin/sendmail -t'], true);
    return PHP_SAPI === 'cli-server' && !$custom ? 'local' : 'mail';
}
function mail_route_note(): string
{
    return match (mail_route()) {
        'staging-off' => 'Web běží jako zkušební prostředí bez adresy pro zachytávání e-mailů, takže se nic neodeslalo (jen se zapsalo do storage/mail-staging.log). Doplňte v storage/config.php staging_mail.',
        'staging-catch' => 'Zkušební prostředí: e-mail šel na adresu ' . app_config()['staging_mail'] . ', ne skutečným příjemcům.',
        'smtp' => (($u = strtolower((string) (app_config()['smtp']['user'] ?? ''))) !== '' && str_contains($u, '@') && $u !== strtolower((string) setting('mail_from')))
            ? 'Pozor: přihlašujete se k SMTP jako ' . $u . ', ale odesílatel v Nastavení je ' . setting('mail_from') . '. Gmail, Seznam a další služby odesílatele obvykle přepíšou na přihlašovací účet; odpovědi lidí ale půjdou na ' . setting('mail_from') . '. Pro správného odesílatele použijte SMTP poštovní schránky této adresy.'
            : '',
        'local' => 'Web běží na Vašem počítači bez nastaveného SMTP serveru. Počítač zprávu převzal, ale skutečně doručit ji nejspíš neumí. Pro opravdové odesílání doplňte v storage/config.php údaje SMTP (viz config.example.php).',
        default => '',
    };
}

// ---------- Jednotky ----------

/** SQL výraz: označení jednotek uživatele (např. „12A/2“), pro tabulku s aliasem $alias. */
function units_sql(string $alias): string
{
    $prefix = db()->quote(unit_prefix());
    $names = db_driver() === 'mysql' ? "GROUP_CONCAT(CONCAT($prefix, un.entrance, '/', un.number) ORDER BY un.entrance, un.number SEPARATOR ', ')" : "group_concat($prefix || un.entrance || '/' || un.number, ', ')";
    return "(SELECT $names FROM user_units uu JOIN units un ON un.id = uu.unit_id WHERE uu.user_id = $alias.id)";
}
function unit_name(array $unit): string
{
    if (function_exists('obor') && ($obor = obor()) !== '') {   // ukázky oborů: člen, u zahrádek parcela
        return $obor === 'zahradky' || ($unit['owner_note'] ?? '') === '' ? 'č. ' . $unit['number'] : (string) $unit['owner_note'];
    }
    return unit_prefix() . $unit['entrance'] . '/' . $unit['number'];
}
function user_unit_ids(int $userId): array
{
    $map = db_once('user_units', function () {
        $map = [];
        foreach (all('SELECT user_id, unit_id FROM user_units ORDER BY user_id, unit_id') as $r) {
            $map[(int) $r['user_id']][] = (int) $r['unit_id'];
        }
        return $map;
    });
    return $map[$userId] ?? [];
}
/** Plocha jednotky z formuláře nebo importu („54,3“, „54.3 m²“): číslo, null (prázdné), nebo false (nečitelné / mimo 1–10 000 m²). */
function unit_area_parse(string $s): float|null|false
{
    $s = trim(preg_replace('/\s*m(²|2)\s*$/iu', '', str_replace("\u{a0}", ' ', trim($s))));
    if ($s === '') {
        return null;
    }
    $s = str_replace([' ', ','], ['', '.'], $s);
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s) || (float) $s < 1 || (float) $s > 10000) {
        return false;
    }
    return round((float) $s, 2);
}
/** Plocha k zobrazení („54,3 m²“); bez plochy prázdný text. */
function unit_area_label(mixed $area): string
{
    if ($area === null || $area === '' || (float) $area <= 0) {
        return '';
    }
    $f = (float) $area;
    return str_replace('.', ',', rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.')) . "\u{a0}m²";
}
/**
 * Položky menu administrace spojené do jedné (12/2026): [název v menu, [adresy částí v pořadí záložek]].
 * V menu je odkaz na první dostupnou část, na stránce části se ostatní ukážou jako záložky.
 */
/**
 * Stránky administrace k hledání: [adresa => [název, slova]] – základní menu, moduly (jen viditelné) a části spojených
 * položek (název skupiny jako další slova).
 */
function admin_search_pages(): array
{
    $pages = ADMIN_NAV_BASE;
    foreach ((array) ($GLOBALS['EXT_ADMIN_NAV'] ?? []) as $href => $item) {
        if (!isset($item[2]) || ($item[2])()) {
            $pages[$href] = $item[0];
        }
    }
    $out = [];
    foreach ($pages as $href => $label) {
        $out[$href] = [$label, ADMIN_SEARCH_WORDS[$href] ?? ''];
    }
    $out = array_filter($out, fn($href) => !shop_blocked((string) $href), ARRAY_FILTER_USE_KEY);
    foreach (ADMIN_HUBS as [$hub, $members]) {
        foreach ($members as $m) {
            if (isset($out[$m])) {
                $out[$m][1] = trim($out[$m][1] . ' ' . $hub);
            }
        }
    }
    return $out;
}
/**
 * Je položka menu administrace aktivní na adrese $path? Podle začátku adresy, s výjimkami: stránky shromáždění
 * pod /admin/terminy/{id}/… patří k Shromáždění; Rok výboru (/admin/autopilot/rok) je vlastní záložka vedle Co je potřeba,
 * takže se Co je potřeba na něm nezvýrazní. Stránky „Zvažujeme“ (/admin/predplatne/funkce/…) patří k Předplatnému (12/2026).
 */
function admin_nav_active(string $href, string $path): bool
{
    if ($href === '/admin') {
        return $path === '/admin';
    }
    $assemblyPage = (bool) preg_match('~^/admin/terminy/\d+/(ucast|prezence|podklady|zapis|protokol-hlasovani)~', $path);
    return match ($href) {
        '/admin/shromazdeni' => $path === $href || str_starts_with($path, $href . '/') || $assemblyPage,
        '/admin/terminy' => str_starts_with($path, $href) && !$assemblyPage,
        '/admin/autopilot' => str_starts_with($path, $href) && !str_starts_with($path, '/admin/autopilot/rok'),
        '/admin/vydaje' => str_starts_with($path, $href) && !str_starts_with($path, '/admin/vydaje/denik'),
        default => str_starts_with($path, $href) || ($href === '/admin/rezervace' && str_starts_with($path, '/admin/prostory'))
            || ($href === '/admin/rejstriky' && str_starts_with($path, '/admin/insolvence')),
    };
}
/**
 * Tiskové sestavy (12/2026): odkud sestava je – adresa stránky na webu, kterou ukáže QR kód v patičce každé vytištěné
 * stránky. Sestavy pro obyvatele vedou na stránku, kterou obyvatel otevře (zápis → stránka shromáždění), sestavy pro výbor
 * na sebe. Null = stránka není tisková sestava, nebo QR kód nemá (štítky na zvonky, listy s QR pro úklid, plakát a pozvánky – ty QR mají).
 */
function print_source_url(string $path): ?string
{
    $assembly = fn(int $id) => function_exists('assembly_event_path') ? assembly_event_path($id) : '/terminy/' . $id;
    return match (true) {
        $path === '/admin/vyveska/tisk' => '/aktuality',
        $path === '/admin/kontakty/tisk' => '/kontakty',
        (bool) preg_match('~^/admin/terminy/(\d+)/(podklady|prezence|zapis|protokol-hlasovani)$~', $path, $m) => $assembly((int) $m[1]),
        (bool) preg_match('~^/terminy/(\d+)/plna-moc$~', $path, $m) => $assembly((int) $m[1]),
        (bool) preg_match('~^/admin/hlasovani/(\d+)/(listky|protokol)$~', $path, $m) => '/hlasovani/' . $m[1],
        (bool) preg_match('~^/admin/(predani|data-domu/gdpr|data-domu/smlouva|odecty/protokol/\d{4}-\d{2}|jednotky/\d+/potvrzeni-dluhy|schuze-vyboru/\d+/zapis)$~', $path) => $path,
        default => null,
    };
}
/** Odkaz na styl patičky tiskové sestavy (do <head> za style.css), nebo '' – stránka není tisková sestava. */
function print_source_link(string $path): string
{
    return print_source_url($path) === null ? '' : '<link rel="stylesheet" media="print" href="' . e(url('/tisk/zdroj.css?z=' . rawurlencode($path))) . '">';
}
/**
 * Patička na každé vytištěné stránce sestavy: v dolním okraji stránky (@page okrajová pole – opakují se na každé stránce
 * a nepřekryjí text) QR kód a adresa zdroje. Samostatný soubor CSS, protože CSP nepovoluje vložené styly.
 */
function print_source_css(string $path, ?string $today = null): string
{
    $src = print_source_url($path);
    if ($src === null) {
        return '';
    }
    $url = absolute_url($src);
    $svg = preg_replace('~^<svg ~', '<svg width="62" height="62" ', qr_svg($url, 'QR kód zdroje sestavy'));
    $text = 'Online: ' . preg_replace('~^https?://~', '', $url) . '  ·  vytištěno ' . cz_date($today ?? date('Y-m-d'));
    $q = fn(string $v) => '"' . addcslashes($v, "\"\\\n") . '"';
    return "@page {\n  margin-bottom: 24mm;\n"
        . '  @bottom-right { content: url(' . $q('data:image/svg+xml;base64,' . base64_encode((string) $svg)) . "); vertical-align: middle; text-align: right; }\n"
        . '  @bottom-left { content: ' . $q($text) . "; font-size: 8pt; color: #444; vertical-align: middle; }\n}\n";
}
/**
 * Menu přihlášeného obyvatele (12/2026): čtyři skupiny, „Můj byt“ první. Položka, která tu chybí (nový modul),
 * spadne do skupiny Dům. Co obyvatel nevidí (vypnuté, mimo edici, nájemník…), rozhoduje layout.php ještě před seskupením.
 */
const RESIDENT_NAV_GROUPS = [
    'Můj byt' => ['/clenstvi', '/muj-byt', '/platby', '/odecty', '/vyuctovani'],
    'Dům' => ['/aktuality', '/terminy', '/dokumenty', '/galerie', '/kontakty', '/hospodareni', '/revize-domu', '/opravy', '/uklid', '/zpravy', '/diskuze', '/inzeraty', '/asistent'],
    'Hlášení a žádosti' => ['/zavady', '/byt', '/zadosti', '/rezervace'],
    'Hlasování' => ['/hlasovani', '/ankety', '/shromazdeni'],
];
/**
 * Popisky v menu obyvatele, které se liší od názvu stránky. Od 12/2026 jedna položka „Nahlásit závadu“ pro závady v domě
 * i v bytě; „Závady v bytě“ jsou v menu samostatně, jen když má dům závady pro výbor vypnuté.
 */
const RESIDENT_NAV_LABELS = ['/zavady' => 'Nahlásit závadu', '/byt' => 'Závady v bytě'];
/**
 * Položky menu obyvatele [adresa => název] rozdělené do skupin RESIDENT_NAV_GROUPS; prázdné skupiny vynechá.
 * @return array<string, array<string, string>> [název skupiny => [adresa => název položky]]
 */
function resident_nav_groups(array $items): array
{
    $groups = array_fill_keys(array_keys(RESIDENT_NAV_GROUPS), []);
    foreach (RESIDENT_NAV_GROUPS as $group => $hrefs) {
        foreach ($hrefs as $href) {
            if (isset($items[$href])) {
                $groups[$group][$href] = RESIDENT_NAV_LABELS[$href] ?? $items[$href];
                unset($items[$href]);
            }
        }
    }
    unset($items['/']);   // Úvod zůstává samostatně před skupinami
    foreach ($items as $href => $label) {
        $groups['Dům'][$href] = RESIDENT_NAV_LABELS[$href] ?? $label;
    }
    return array_filter($groups);
}
/** Krátké vysvětlení pod položkou menu obyvatele (kam hlášení půjde); '' = bez vysvětlení. */
function resident_nav_hint(string $href, ?array $u = null): string
{
    $u ??= user();
    return match ($href) {
        '/byt' => ($u['kind'] ?? 'owner') === 'tenant' ? 'uvnitř bytu – píšete vlastníkovi' : 'uvnitř bytu – píšete nájemníkovi',
        default => '',
    };
}
/** Základní položky menu administrace (moduly přidávají další přes $GLOBALS['EXT_ADMIN_NAV']). */
const ADMIN_NAV_BASE = ['/admin' => 'Přehled', '/admin/prehled-spravy' => 'Statistiky správy', '/admin/aktuality' => 'Aktuality', '/admin/dokumenty' => 'Dokumenty', '/admin/zpravy' => 'E-maily', '/admin/shromazdeni' => 'Shromáždění', '/admin/terminy' => 'Termíny',
    '/admin/hlasovani' => 'Hlasování', '/admin/ankety' => 'Ankety', '/admin/ukoly' => 'Úkoly a usnesení', '/admin/dodavatele' => 'Dodavatelé', '/admin/platby' => 'Platby na jednotku',
    '/admin/vyveska' => 'Vývěska', '/admin/kontakty' => 'Kontakty', '/admin/jednotky' => 'Jednotky', '/admin/uzivatele' => 'Uživatelé', '/admin/zavady' => 'Závady a požadavky',
    '/admin/odecty' => 'Odečty měřidel', '/admin/revize' => 'Revize a údržba', '/admin/rezervace' => 'Prostory a rezervace', '/admin/klice' => 'Klíče a čipy',
    '/admin/pruvodce' => 'Průvodce nastavením', '/admin/napoveda' => 'Nápověda', '/admin/nastaveni' => 'Nastavení webu', '/admin/zaznamy' => 'Záznamy', '/admin/zaloha' => 'Záloha dat'];
/** Slova, podle kterých hledání (i pole v menu) najde stránku administrace, i když nejsou v jejím názvu. */
const ADMIN_SEARCH_WORDS = [
    '/admin/banka' => 'banka fio bankovní účet token zůstatek příkaz výpis gpc camt párování', '/admin/ucetnictvi' => 'pohoda money abra konto bytu tabulka csv předpis stav účtů import export', '/admin/platby' => 'zálohy dluh nedoplatek upomínka předpis variabilní symbol banka výpis',
    '/admin/tisk' => 'tisk vytisknout pdf nástěnka sestava papír', '/admin/vyveska' => 'nástěnka qr obrazovka', '/admin/plakat' => 'qr registrace pozvánka vchod',
    '/admin/zpravy' => 'email e-mail rozeslat zpráva obyvatelům', '/admin/uzivatele' => 'účty registrace pozvat obyvatele heslo přístup', '/admin/jednotky' => 'byty podíly vlastníci katastr štítky zvonky',
    '/admin/nastaveni' => 'logo barvy vzhled adresa číslo účtu', '/admin/odecty' => 'vodoměry teplo měřidla spotřeba dálkové', '/admin/shromazdeni' => 'schůze vlastníků prezence zápis plná moc program karty',
    '/admin/hlasovani' => 'per rollam lístky', '/admin/zaloha' => 'export stáhnout', '/admin/data-domu' => 'gdpr export smlouva osobní údaje', '/admin/predplatne' => 'edice cena faktura platba',
    '/admin/kredit' => 'dobít sms bank id', '/admin/vydaje' => 'faktury náklady výdaje', '/admin/vydaje/denik' => 'deník zaúčtování účetnictví účetní předkontace', '/admin/preplatky' => 'úspora ušetřit zdražení drahý dodavatel servis výtahu úklid porovnat cena', '/admin/dokumenty' => 'stanovy soubory pdf', '/admin/zavady' => 'porucha havárie hlášení',
    '/admin/revize' => 'revize kontrola výtah plyn elektro', '/admin/papiry' => 'krabice šanon archiv sken vyfotit staré smlouvy faktury ai', '/admin/plan-oprav' => 'fond oprav dlouhodobá záloha', '/admin/kontakty' => 'telefon výbor havárie',
];
const ADMIN_HUBS = [
    ['Shromáždění', ['/admin/shromazdeni', '/admin/shromazdeni-online']],
    ['Termíny a brigády', ['/admin/terminy', '/admin/brigady']],
    ['Tisk a nástěnka', ['/admin/tisk', '/admin/vyveska', '/admin/plakat']],
    ['E-maily', ['/admin/zpravy', '/admin/naplanovano', '/admin/skupiny-prijemcu', '/admin/texty-emailu', '/admin/sms', '/admin/odeslane']],
    ['Hlasování a ankety', ['/admin/hlasovani', '/admin/ankety']],
    ['Platby a účetnictví', ['/admin/platby', '/admin/banka', '/admin/ucetnictvi']],
    ['Faktury a účetní deník', ['/admin/vydaje', '/admin/vydaje/denik']],
    ['Katastr a rejstříky', ['/admin/rejstriky', '/admin/insolvence']],
    ['Agenda výboru', ['/admin/schuze-vyboru', '/admin/ukoly', '/admin/predani', '/admin/zapis-v-rejstriku', '/admin/uredni-posta', '/admin/stavebni-rizeni', '/admin/stanovy-rozbor']],
    ['Revize a údržba', ['/admin/revize', '/admin/cinnosti']],
    ['Dodavatelé a smlouvy', ['/admin/dodavatele', '/admin/smlouvy', '/admin/dodavatele/doporuceni']],
    ['Odečty a vyúčtování', ['/admin/odecty', '/admin/vyuctovani']],
    ['Předplatné a kredit', ['/admin/predplatne', '/admin/kredit']],
    ['Data a záloha', ['/admin/data-domu', '/admin/zaloha', '/admin/zaznamy']],
    ['Převod a napojení', ['/admin/prevod', '/admin/api']],
    ['Nápověda a novinky', ['/admin/napoveda', '/admin/novinky']],
    ['Co je potřeba', ['/admin/autopilot', '/admin/autopilot/rok', '/admin/prehled-spravy']],
    ['Závady a žádosti obyvatel', ['/admin/zavady', '/admin/zadosti']],
    ['Prostory, klíče a rezervace', ['/admin/rezervace', '/admin/klice']],
];
/**
 * Oblasti administrace podle práce výboru (12/2026): v menu je rozbalená jen oblast, ve které správce je.
 * Pořadí položek v oblasti = pořadí v menu; část skupiny ADMIN_HUBS zastupuje v menu její první dostupná část.
 * Nastavení je samostatně dole. Položka z modulu, která tu není, spadne do oblasti podle své staré skupiny (ADMIN_AREA_FALLBACK).
 */
const ADMIN_AREAS = [
    'prehled' => ['Přehled', 'home', ['/admin', '/admin/autopilot', '/admin/autopilot/rok', '/admin/prehled-spravy', '/admin/pruvodce', '/admin/novinky-legislativa']],
    'lide' => ['Lidé a jednotky', 'user', ['/admin/jednotky', '/admin/uzivatele', '/admin/rejstriky', '/admin/insolvence', '/admin/inzeraty']],
    'finance' => ['Finance', 'wallet', ['/admin/platby', '/admin/banka', '/admin/ucetnictvi', '/admin/vydaje', '/admin/vydaje/denik', '/admin/preplatky', '/admin/odecty', '/admin/vyuctovani', '/admin/hospodareni']],
    'technika' => ['Technická správa', 'wrench', ['/admin/zavady', '/admin/zadosti', '/admin/revize', '/admin/cinnosti', '/admin/plan-oprav', '/admin/opravy', '/admin/dodavatele', '/admin/smlouvy', '/admin/dodavatele/doporuceni', '/admin/papiry', '/admin/rezervace', '/admin/klice']],
    'rozhodovani' => ['Rozhodování', 'vote', ['/admin/shromazdeni', '/admin/shromazdeni-online', '/admin/hlasovani', '/admin/ankety', '/admin/schuze-vyboru', '/admin/ukoly', '/admin/predani', '/admin/zapis-v-rejstriku', '/admin/uredni-posta', '/admin/stavebni-rizeni', '/admin/stanovy-rozbor']],
    'komunikace' => ['Komunikace a web', 'megaphone', ['/admin/aktuality', '/admin/zpravy', '/admin/nahlaseni', '/admin/naplanovano', '/admin/skupiny-prijemcu', '/admin/texty-emailu', '/admin/sms', '/admin/odeslane', '/admin/dokumenty', '/admin/terminy', '/admin/brigady', '/admin/galerie', '/admin/tisk', '/admin/vyveska', '/admin/plakat', '/admin/vzory', '/admin/kontakty', '/admin/preklady']],
    'nastaveni' => ['Nastavení', 'gear', ['/admin/nastaveni', '/admin/predplatne', '/admin/kredit', '/admin/data-domu', '/admin/zaloha', '/admin/zaznamy', '/admin/prevod', '/admin/api', '/admin/ai-pravidla', '/admin/spravce-domu', '/admin/hlaseni', '/admin/napoveda', '/admin/novinky']],
];
/**
 * Tlačítko + ve spodní liště telefonu (23. 12. 2026): co lidé dělají nejčastěji [adresa, stránka v menu, název, vysvětlení, ikona].
 * Položka se ukáže, jen když je její stránka v menu (vypnutá funkce, edice, oprávnění).
 */
const APP_CREATE = [
    'obyvatel' => [['/zavady', '/zavady', 'Nahlásit závadu', 'Světlo, výtah, voda nebo závada v bytě', 'wrench'], ['/odecty', '/odecty', 'Zapsat odečet', 'Stav vodoměrů a dalších měřidel', 'drop'],
        ['/zpravy', '/zpravy', 'Napsat zprávu', 'Výboru nebo sousedovi', 'chat'], ['/rezervace', '/rezervace', 'Rezervovat prostor', 'Společné prostory domu', 'calendar']],
    'vybor' => [['/admin/aktuality/nova', '/admin/aktuality', 'Nová aktualita', 'Na web a volitelně i e-mailem', 'megaphone'], ['/admin/zpravy/nova', '/admin/zpravy', 'Zpráva e-mailem', 'Obyvatelům nebo vybrané skupině', 'mail'],
        ['/admin/dokumenty/novy', '/admin/dokumenty', 'Nahrát dokument', 'Název a kategorie se předvyplní', 'doc'], ['/admin/papiry', '/admin/papiry', 'Vyfotit papíry domu', 'AI z nich navrhne smlouvy, revize a termíny', 'camera'], ['/admin/uzivatele/novy', '/admin/uzivatele', 'Přidat obyvatele', 'Založí účet pro přístup na web', 'user'], ['/admin/vydaje/nova', '/admin/vydaje', 'Nahrát fakturu', 'Zapíše výdaj domu', 'wallet'],
        ['/admin/shromazdeni/svolat', '/admin/shromazdeni', 'Svolat shromáždění', 'Průvodce ve čtyřech krocích', 'calendar'], ['/admin/hlasovani/nove', '/admin/hlasovani', 'Nové hlasování', 'Mimo zasedání (per rollam)', 'vote']],
];
/** Tlačítko + na skutečném webu jiného oboru než SVJ (app/ext/oborweb_lib.php). */
const APP_CREATE_OBOR = [['/admin/aktuality/nova', '/admin/aktuality', 'Nová aktualita', 'Na web a volitelně i e-mailem', 'megaphone'], ['/admin/clenove/novy', '/admin/clenove', 'Přidat člena', 'S pozvánkou na web', 'user'],
    ['/admin/schuze/nova', '/admin/schuze', 'Svolat schůzi', 'Pozvánka s pořadem jednání', 'calendar'], ['/admin/schuze/nova?druh=akce', '/admin/schuze', 'Nová akce', 'Brigáda, výlet nebo jiný termín', 'calendar'],
    ['/admin/rozhodovani/nove', '/admin/rozhodovani', 'Rozhodnutí mimo schůzi', 'Členové hlasují na webu', 'vote'], ['/admin/dokumenty/novy', '/admin/dokumenty', 'Nahrát dokument', 'Stanovy, zápisy a smlouvy', 'doc']];
/**
 * Totéž pro výbor na webu domu (hlášení 24. 12. 2026: „Jak přidám novou anketu na mobilu?“): na stránce obyvatel nabídne
 * tlačítko + jako první to, co se na ní vytváří v administraci: stránka => [adresa, stránka v menu administrace, název].
 */
const APP_CREATE_HERE = [
    '/ankety' => ['/admin/ankety/nova', '/admin/ankety', 'Nová anketa'], '/hlasovani' => ['/admin/hlasovani/nove', '/admin/hlasovani', 'Nové hlasování'],
    '/aktuality' => ['/admin/aktuality/nova', '/admin/aktuality', 'Nová aktualita'], '/dokumenty' => ['/admin/dokumenty/novy', '/admin/dokumenty', 'Nahrát dokument'],
    '/terminy' => ['/admin/terminy/novy', '/admin/terminy', 'Nový termín'], '/kontakty' => ['/admin/kontakty/novy', '/admin/kontakty', 'Nový kontakt'],
    '/shromazdeni' => ['/admin/shromazdeni/svolat', '/admin/shromazdeni', 'Svolat shromáždění'], '/rezervace' => ['/admin/prostory/novy', '/admin/rezervace', 'Přidat prostor k rezervaci'],
    '/revize-domu' => ['/admin/revize/novy', '/admin/revize', 'Přidat revizi'], '/opravy' => ['/admin/opravy/nova', '/admin/opravy', 'Nová oprava'], '/uklid' => ['/admin/cinnosti/nova', '/admin/cinnosti', 'Přidat činnost'],
    '/hospodareni' => ['/admin/vydaje/nova', '/admin/vydaje', 'Zapsat fakturu'], '/vyuctovani' => ['/admin/vyuctovani#nove-vyuctovani', '/admin/vyuctovani', 'Nové vyúčtování'],
    '/galerie' => ['/admin/galerie#nove-album', '/admin/galerie', 'Nové album'],
];
/** Co může výbor vytvořit k otevřené stránce webu domu: [[adresa, název]], nebo []. */
function app_create_here(string $path, array $adminNav): array
{
    $i = APP_CREATE_HERE[$path] ?? null;
    return $i && isset($adminNav[$i[1]]) ? [[url($i[0]), $i[2]]] : [];
}
/** Ikony stránek obyvatele v nabídce Vše na telefonu; co tu chybí, má ikonu dokumentu. */
const APP_ICONS = ['/' => 'home', '/clenstvi' => 'user', '/muj-byt' => 'key', '/platby' => 'wallet', '/odecty' => 'drop', '/vyuctovani' => 'doc', '/aktuality' => 'megaphone', '/terminy' => 'calendar', '/dokumenty' => 'doc', '/galerie' => 'grid',
    '/kontakty' => 'phone', '/hospodareni' => 'wallet', '/revize-domu' => 'wrench', '/opravy' => 'wrench', '/uklid' => 'calendar', '/zpravy' => 'mail', '/diskuze' => 'chat', '/inzeraty' => 'pin', '/asistent' => 'chat',
    '/zavady' => 'wrench', '/byt' => 'wrench', '/zadosti' => 'edit', '/rezervace' => 'calendar', '/hlasovani' => 'vote', '/ankety' => 'vote', '/shromazdeni' => 'user'];
/** Položky tlačítka + pro daný pohled ('obyvatel' | 'vybor') podle stránek, které jsou v menu ($nav: adresa => název). */
function app_create(string $view, array $nav): array
{
    $items = $view === 'vybor' && function_exists('obor') && obor() !== '' ? (obor_live() ? APP_CREATE_OBOR : []) : APP_CREATE[$view] ?? [];
    return array_values(array_filter($items, fn(array $i) => isset($nav[$i[1]])));
}
/**
 * Stránky, které mají v administraci své místo (oblast, drobečková navigace), ale v menu nejsou samostatnou položkou
 * (12/2026 – jeden seznam „Co čeká“): Průvodce nastavením je jako sekce „Nastavení webu“ na stránce Co je potřeba.
 * Vzory dokumentů jsou odkaz „Vzory pro papírovou agendu“ na stránce Tisk a nástěnka (pozvánku, prezenci, plné moci
 * i zápis umí web sám ve Shromáždění); adresa /admin/vzory platí dál.
 */
const ADMIN_MENU_HIDDEN = ['/admin/pruvodce', '/admin/vzory'];
const ADMIN_AREA_FALLBACK = ['Obsah webu' => 'komunikace', 'Komunikace' => 'komunikace', 'Dům a lidé' => 'lide', 'Provoz domu' => 'technika', 'Správa webu' => 'nastaveni'];

/** Oblast administrace, do které stránka patří (podle položky menu, která je pro adresu aktivní); '' mimo administraci. */
function admin_area_of(string $href): string
{
    foreach (ADMIN_AREAS as $key => [, , $hrefs]) {
        if (in_array($href, $hrefs, true)) {
            return $key;
        }
    }
    foreach (ADMIN_AREAS as $key => [, , $hrefs]) {   // podstránka položky menu (např. /admin/odecty/upozorneni)
        foreach ($hrefs as $h) {
            if ($h !== '/admin' && str_starts_with($href, $h . '/')) {
                return $key;
            }
        }
    }
    $old = $GLOBALS['EXT_ADMIN_NAV'][$href][1] ?? '';
    return ADMIN_AREA_FALLBACK[$old] ?? (str_starts_with($href, '/admin') ? 'nastaveni' : '');
}

function all_units(): array
{
    return db_once('all_units', fn() => all('SELECT * FROM units ORDER BY entrance, number + 0, number'));
}

// ---------- Nastavení, účast na shromáždění, sledování e-mailů ----------

const RSVP = ['yes' => 'Přijdu osobně', 'proxy' => 'Zastoupí mě zmocněnec', 'no' => 'Nepřijdu'];

function setting_on(string $key, bool $default = true): bool
{
    return setting($key, $default ? '1' : '0') === '1';
}
function setting_int(string $key, int $default, int $min, int $max): int
{
    $v = setting($key, (string) $default);
    return ctype_digit($v) ? max($min, min($max, (int) $v)) : $default;
}
/** Kolik jednotek je a kolika chybí (nebo je nečitelný) spoluvlastnický podíl: ['units' => n, 'missing' => n]. */
function shares_gap(): array
{
    $shares = array_column(all('SELECT share FROM units'), 'share');
    return ['units' => count($shares), 'missing' => count(array_filter($shares, fn($s) => share_value((string) $s) <= 0))];
}
/** Hlasování (usnesení, shromáždění) se počítá podle podílů – bez podílů u všech jednotek ho nejde spustit. */
function shares_ready(): bool
{
    $g = shares_gap();
    return $g['units'] > 0 && $g['missing'] === 0;
}
/** Převede zápis podílu („652/100000“, „0,65 %“) na číslo; nečitelný zápis dá 0. */
function share_value(string $share): float
{
    $s = str_replace([' ', ','], ['', '.'], trim($share));
    if (preg_match('~^(\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$~', $s, $m)) {
        return (float) $m[2] > 0 ? (float) $m[1] / (float) $m[2] : 0.0;
    }
    return preg_match('~^(\d+(?:\.\d+)?)%$~', $s, $m) ? (float) $m[1] / 100 : 0.0;
}
/** „1 měsíc“, „3 měsíce“, „12 měsíců“ – počet se správným tvarem slova. */
function cz_plural(int $n, string $one, string $few, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many));
}
/**
 * Co je v databázi navázané na jednotky a smazáním jednotky zanikne nebo ztratí vazbu: [unit_id => [prescribed, balance,
 * readings, votes, rsvp, users, keys, documents]] (jen jednotky, u kterých něco je). Předpis a stav plateb, odečty, hlasy
 * v hlasováních a přihlášky na shromáždění se smažou s jednotkou, účty obyvatel se jen odpojí, záznamy o klíčích zůstanou
 * bez jednotky; jednotku s dokumenty smazat nejde.
 */
function units_attached(): array
{
    $out = [];
    foreach (all('SELECT unit_id, prescribed, balance FROM unit_accounts') as $r) {
        if ((float) $r['prescribed'] != 0 || (float) $r['balance'] != 0) {
            $out[(int) $r['unit_id']] = ['prescribed' => (float) $r['prescribed'], 'balance' => (float) $r['balance']];
        }
    }
    foreach (['readings' => 'readings', 'votes' => 'poll_votes', 'rsvp' => 'event_rsvp', 'users' => 'user_units', 'keys' => 'keys_log', 'documents' => 'documents'] as $key => $table) {
        foreach (all("SELECT unit_id, COUNT(*) AS n FROM $table WHERE unit_id IS NOT NULL GROUP BY unit_id") as $r) {
            $out[(int) $r['unit_id']][$key] = (int) $r['n'];
        }
    }
    return $out;
}
/** Dává součet podílů všech jednotek právě 100 %? (Po smazání jednotky s podílem už nebude.) */
function shares_full(): bool
{
    return abs(array_sum(array_map(fn($s) => share_value((string) $s), array_column(all('SELECT share FROM units'), 'share'))) - 1) < 0.0005;
}
/**
 * Otázka před smazáním jednotky: vyjmenuje, co s ní zmizí ($attached = její položka z units_attached()).
 * Když na jednotce nic nevisí, zůstane krátká otázka.
 */
function unit_delete_confirm(array $unit, array $attached = [], bool $sharesFull = false): string
{
    $name = unit_name($unit);
    if (($n = (int) ($attached['documents'] ?? 0)) > 0) {
        return "Jednotka $name má " . cz_plural($n, 'přiřazený dokument', 'přiřazené dokumenty', 'přiřazených dokumentů')
            . ' – dokud je nesmažete nebo nepřiřadíte jinam, smazat ji nepůjde. Přesto zkusit?';
    }
    $kc = fn(float $v) => number_format(abs($v), 0, ',', ' ') . ' Kč';
    $gone = [];
    if ((float) ($attached['prescribed'] ?? 0) != 0) {
        $gone[] = 'předpis plateb (' . $kc((float) $attached['prescribed']) . ')';
    }
    if (($bal = (float) ($attached['balance'] ?? 0)) != 0) {
        $gone[] = ($bal < 0 ? 'evidovaný nedoplatek ' : 'evidovaný přeplatek ') . $kc($bal);
    }
    if (($n = (int) ($attached['readings'] ?? 0)) > 0) {
        $gone[] = cz_plural($n, 'odečet', 'odečty', 'odečtů');
    }
    if (($n = (int) ($attached['votes'] ?? 0)) > 0) {
        $gone[] = cz_plural($n, 'hlas', 'hlasy', 'hlasů') . ' v hlasováních';
    }
    if (($n = (int) ($attached['rsvp'] ?? 0)) > 0) {
        $gone[] = cz_plural($n, 'přihláška', 'přihlášky', 'přihlášek') . ' na shromáždění';
    }
    $share = share_value((string) ($unit['share'] ?? ''));
    if ($share > 0) {   // podíl vždy poslední – navazuje na něj dovětek o součtu
        $gone[] = 'podíl ' . str_replace('.', ',', rtrim(rtrim(number_format(100 * $share, 2, '.', ''), '0'), '.')) . ' %'
            . ($sharesFull ? ' – součet podílů domu pak nebude 100 %' : '');
    }
    $more = [];
    if (($n = (int) ($attached['users'] ?? 0)) > 0) {
        $more[] = 'Od jednotky se ' . ($n === 1 ? 'odpojí 1 účet' : ($n <= 4 ? "odpojí $n účty" : "odpojí $n účtů")) . ' na webu (účty samotné zůstanou).';
    }
    if (($n = (int) ($attached['keys'] ?? 0)) > 0) {
        $more[] = cz_plural($n, 'záznam o klíčích zůstane', 'záznamy o klíčích zůstanou', 'záznamů o klíčích zůstane') . ' bez jednotky.';
    }
    if (!$gone && !$more) {
        return "Opravdu smazat jednotku $name?";
    }
    $last = array_pop($gone);
    $list = $gone ? implode(', ', $gone) . ' a ' . $last : $last;
    return "Smazat jednotku $name?" . ($list !== null ? " Smaže se s ní i $list." : '') . ($more ? ' ' . implode(' ', $more) : '') . ' Smazání nelze vzít zpět.';
}
/**
 * Přehled přihlášené účasti na termínu a odhad usnášeníschopnosti.
 * Váhou jednotky je její spoluvlastnický podíl; pokud ho některá jednotka nemá vyplněný, počítá se každá jednotka stejně.
 */
function attendance(int $eventId): array
{
    $rows = all('SELECT un.*, r.status, r.proxy_name, r.updated_at, u.name responder, f.id AS file_id FROM units un
        LEFT JOIN event_rsvp r ON r.unit_id = un.id AND r.event_id = ?
        LEFT JOIN users u ON u.id = r.user_id
        LEFT JOIN event_proxy_files f ON f.unit_id = un.id AND f.event_id = ? ORDER BY un.entrance, un.number + 0, un.number', [$eventId, $eventId]);
    $byShare = (bool) $rows;
    foreach ($rows as $r) {
        $byShare = $byShare && share_value($r['share']) > 0;
    }
    $total = $present = 0.0;
    $counts = ['yes' => 0, 'proxy' => 0, 'no' => 0, 'none' => 0];
    foreach ($rows as &$r) {
        $r['weight'] = $byShare ? share_value($r['share']) : 1.0;
        $total += $r['weight'];
        $counts[$r['status'] ?? 'none']++;
        if ($r['status'] === 'yes' || $r['status'] === 'proxy') {
            $present += $r['weight'];
        }
    }
    unset($r);
    $percent = $total > 0 ? $present / $total * 100 : 0.0;
    [$threshold, $quorate] = function_exists('assembly_quorum') ? assembly_quorum($eventId, $percent) : [setting_int('quorum_percent', 50, 50, 99), $percent > setting_int('quorum_percent', 50, 50, 99)];
    return ['rows' => $rows, 'byShare' => $byShare, 'percent' => $percent, 'threshold' => $threshold,
        'quorate' => $quorate, 'counts' => $counts, 'units' => count($rows)];
}
function percent_cz(float $p): string
{
    return number_format($p, 1, ',', ' ') . ' %';
}
/** Sestaví textovou a HTML podobu zprávy; s $token přepíše odkazy na tento web na sledované a přidá měřicí obrázek. */
function build_mail(string $body, ?string $token): array
{
    $base = rtrim(absolute_url('/'), '/');
    $track = fn(string $url): string => $token === null ? $url
        : $base . '/e/' . $token . '?u=' . rawurlencode(substr($url, strlen($base)) ?: '/');
    $pattern = '~' . preg_quote($base, '~') . '(?:/[^\s<"]*[^\s<".,;:!?)])?~u';
    $isObor = function_exists('obor') && obor() !== '';
    $footer = $isObor ? 'Zprávu posílá ' . site('name') . ' členům s účtem na webu.' : 'Zprávu posílá výbor ' . site('name') . ' obyvatelům domu s účtem na webu.';
    $notice = $token === null ? '' : ' Web eviduje otevření zprávy a odkazů v ní, aby ' . ($isObor ? 'vedení vědělo' : 'výbor věděl') . ', ke komu se informace dostala.';
    $text = preg_replace_callback($pattern, fn($m) => $track($m[0]), trim(str_replace('**', '', $body)))
        . "\n\n-- \n" . $footer . $notice . "\nZasílání zpráv si můžete vypnout ve svém účtu: " . absolute_url('/muj-ucet') . "\n";
    $html = preg_replace_callback('~href="(' . preg_quote(e($base), '~') . '[^"]*)"~u', fn($m) => 'href="' . e($track(html_entity_decode($m[1], ENT_QUOTES))) . '"', format_text($body));
    $html = '<div style="' . MAIL_BASE_STYLE . ';max-width:600px">' . $html
        . '<p style="font-size:13px;color:#6e6e73;border-top:1px solid #d2d2d7;padding-top:12px;margin-top:24px">' . e($footer . $notice)
        . ' Zasílání zpráv si můžete vypnout ve <a href="' . e(absolute_url('/muj-ucet')) . '">svém účtu</a>.</p>'
        . ($token === null ? '' : '<img src="' . e($base . '/e/' . $token . '.gif') . '" width="1" height="1" alt="">') . '</div>';
    return [$text, $html];
}

// ---------- Zabezpečení ----------

const IDLE_LIMIT = 7200;      // odhlášení po 2 hodinách nečinnosti
const SESSION_LIMIT = 43200;  // nejdéle 12 hodin na jedno přihlášení

/** Otisk hesla uložený v relaci: po změně hesla přestanou platit všechna ostatní přihlášení. */
function pw_fingerprint(string $hash): string
{
    return substr(hash('sha256', 'svj-session|' . $hash), 0, 32);
}
function login_user(array $u): void
{
    session_regenerate_id(true);
    // 't' váže přihlášení ke konkrétnímu společenství: relaci nejde přenést na web jiného SVJ.
    $old = $_SESSION['old_input'] ?? null;
    $_SESSION = ['t' => TENANT, 'uid' => (int) $u['id'], 'pv' => pw_fingerprint($u['password_hash']), 'start' => time(), 'seen' => time(), 'uvitani' => 1];   // uvitani: první stránka po přihlášení se otevře pozdravem (layout)
    if ($old && (int) $old['owner'] === (int) $u['id']) {
        $_SESSION['old_input'] = ['owner' => (int) $u['id']] + $old;   // rozepsaný text z doby před odhlášením patří jen tomu, kdo ho psal
    }
}
/**
 * Zapíše událost do záznamů. Záznamy se nikdy nemažou ani neupravují; každý nese otisk navazující na předchozí,
 * takže dodatečný zásah přímo v databázi je poznat (viz audit_chain_check).
 */
function audit(string $action, string $detail = '', ?int $userId = null): void
{
    $GLOBALS['AUDITED'] = true;
    // V režimu podpory se zapisuje jen vstup a odchod podpory; nic jiného se stát nemůže.
    if (support_mode()) {
        if (!in_array($action, ['support_login', 'support_logout'], true)) {
            return;
        }
        $GLOBALS['SUPPORT_AUDIT'] = true;
        support_lock(false);
    }
    $uid = $userId ?? ($_SESSION['uid'] ?? null);
    $name = $uid ? (string) val('SELECT name FROM users WHERE id = ?', [$uid]) : '';
    $detail = mb_substr($detail, 0, 1000);
    $ip = PHP_SAPI === 'cli' ? 'příkazová řádka' : client_ip();
    $pdo = db();
    // Zápisy jdou po jednom, aby otisky navazovaly i při souběžných požadavcích: v MySQL hlídá pořadí zámek,
    // v SQLite transakce, která začíná zápisem (další zapisující počká).
    $mysql = db_driver() === 'mysql';
    $own = !$pdo->inTransaction();
    if ($mysql) {
        $pdo->query("SELECT GET_LOCK('svj_audit', 5)");
    }
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        $at = date('Y-m-d H:i:s');
        q('INSERT INTO audit_log (at, user_id, user_name, ip, action, detail) VALUES (?,?,?,?,?,?)', [$at, $uid, $name, $ip, $action, $detail]);
        $id = (int) $pdo->lastInsertId();
        $prev = (string) val('SELECT chain FROM audit_log WHERE id < ? AND chain IS NOT NULL ORDER BY id DESC LIMIT 1', [$id]);
        q('UPDATE audit_log SET chain = ? WHERE id = ?', [hash('sha256', implode('|', [$prev, $at, $name, $ip, $action, $detail])), $id]);
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        if ($mysql) {
            $pdo->query("SELECT RELEASE_LOCK('svj_audit')");
        }
        unset($GLOBALS['SUPPORT_AUDIT']);
    }
}
/**
 * Ochrana proti hádání hesel za 15 minut: nejvýše 8 chyb z jedné adresy, 10 chyb na účet z jedné adresy a 50 chyb na účet
 * celkem (útok z mnoha adres). Bezpečnost 11/2026: dřív stačilo 10 chyb odkudkoli a kdokoli mohl cizí účet trvale
 * zablokovat; teď to vyžaduje mnoho adres a majitel se i tak přihlásí odkazem z e-mailu nebo přes Google/Microsoft/Apple.
 */
const LOGIN_FAIL_IP = 8;
const LOGIN_FAIL_ACCOUNT_IP = 10;
const LOGIN_FAIL_ACCOUNT = 50;
function login_blocked(string $email): bool
{
    q('DELETE FROM login_attempts WHERE at < ?', [time() - 900]);
    if ((int) val('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [client_ip()]) >= LOGIN_FAIL_IP) {
        return true;
    }
    if ($email === '') {
        return false;
    }
    $email = mb_strtolower($email);
    return (int) val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ?', [$email, client_ip()]) >= LOGIN_FAIL_ACCOUNT_IP
        || (int) val('SELECT COUNT(*) FROM login_attempts WHERE email = ?', [$email]) >= LOGIN_FAIL_ACCOUNT;
}
function login_failed(string $email, string $what = 'login_failed'): void
{
    q('INSERT INTO login_attempts (ip, at, email) VALUES (?,?,?)', [client_ip(), time(), mb_strtolower($email)]);
    audit($what, $email);
}
function finish_login(array $u, mixed $after, string $method = 'password'): never
{
    login_user($u);
    // Kdo se nepřihlásil passkey, tomu web jednou nabídne přihlašování otiskem / Face ID (passkey_offer_html v rozvržení).
    if ($method !== 'passkey') {
        $_SESSION['pk_offer'] = 1;
    }
    q("UPDATE users SET last_login_at = datetime('now','localtime') WHERE id = ?", [$u['id']]);
    q('DELETE FROM login_attempts WHERE ip = ? OR email = ?', [client_ip(), mb_strtolower($u['email'])]);
    audit('login', $u['email']);
    redirect(is_string($after) && preg_match('~^/(?![/\\\\])~', $after) ? $after : (in_array($u['role'], ['admin', 'ucetni'], true) ? '/admin' : '/'));
}
/**
 * Po nastavení nového hesla z odkazu „Zapomenuté heslo“ (odkaz je jednorázový, už je zneplatněný): přihlásí uživatele
 * a vrátí adresu, kam pokračovat. Má-li zapnuté dvoufázové ověření, nepřihlásí ho – připraví jen ověření kódem z aplikace
 * (stejně jako po zadání hesla na stránce Přihlášení) a pošle ho tam.
 */
function password_reset_login(array $u): string
{
    if (!empty($u['totp_enabled'])) {
        session_regenerate_id(true);
        $_SESSION = ['t' => TENANT, 'pending' => ['uid' => (int) $u['id'], 'at' => time(), 'after' => null]];
        flash('Heslo je změněno. Pro přihlášení ještě zadejte kód z ověřovací aplikace.');
        return '/prihlaseni/overeni';
    }
    login_user($u);
    $_SESSION['pk_offer'] = 1;
    q("UPDATE users SET last_login_at = datetime('now','localtime') WHERE id = ?", [$u['id']]);
    audit('login', $u['email'] . ' (po obnově hesla)');
    flash('Heslo je změněno a jste přihlášeni.');
    return in_array($u['role'], ['admin', 'ucetni'], true) ? '/admin' : '/';
}
/** Vrátí důvod, proč heslo nelze použít, nebo null, když je v pořádku. */
function password_problem(string $pass, string $email = '', string $name = ''): ?string
{
    static $common = ['1234567890', '0123456789', '12345678910', '0987654321', 'qwertyuiop', 'qwertzuiop', 'asdfghjkl1', 'password123', 'password1234',
        'heslo12345', 'heslo123456', 'heslo1234567', 'hesloheslo', 'administrator', 'adminadmin', 'zahradni12zahradni12', 'svjzahradni12', 'iloveyou123', 'qwerty12345', 'abcdefghij', 'aaaaaaaaaa', '1q2w3e4r5t', '1q2w3e4r5t6z', 'milujutebe', 'nevimheslo'];
    $low = mb_strtolower($pass);
    if (mb_strlen($pass) < 10) {
        return 'Heslo musí mít alespoň 10 znaků.';
    }
    if (mb_strlen($pass) > 200) {
        return 'Heslo je příliš dlouhé (nejvýše 200 znaků).';
    }
    if (in_array($low, $common, true) || preg_match('/^(.)\1+$/u', $pass) || ctype_digit($pass)) {
        return 'Toto heslo je příliš snadné uhodnout. Zvolte jiné – nejlépe několik nesouvisejících slov.';
    }
    $local = mb_strtolower(strstr($email, '@', true) ?: '');
    if (($local !== '' && mb_strlen($local) >= 4 && str_contains($low, $local)) || ($name !== '' && $low === mb_strtolower($name))) {
        return 'Heslo nesmí obsahovat Váš e-mail ani jméno.';
    }
    return null;
}
/** Instalační kód pro první spuštění; leží v souboru s náhodným názvem ve složce storage, kam se dostane jen ten, kdo web nahrál. */
function setup_code(?string $storage = null): string
{
    $storage ??= STORAGE_DIR;
    $files = glob($storage . '/instalacni-kod-*.txt');
    if ($files) {
        return trim((string) file_get_contents($files[0]));
    }
    $code = strtoupper(bin2hex(random_bytes(6)));
    file_put_contents($storage . '/instalacni-kod-' . bin2hex(random_bytes(8)) . '.txt', $code . "\n");
    return $code;
}

// ---------- Dvoufázové ověření (TOTP, RFC 6238) ----------

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function totp_new_secret(): string
{
    $s = '';
    foreach (str_split(random_bytes(20)) as $byte) {
        $s .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    }
    return implode('', array_map(fn($c) => BASE32[bindec($c)], str_split($s, 5)));
}
/**
 * Odkaz otpauth:// pro ověřovací aplikace (Microsoft/Google Authenticator, Aegis…): jako QR kód, nebo k otevření v telefonu.
 * Standardní nastavení: SHA-1, 6 číslic, 30 sekund.
 */
function totp_uri(string $secret, string $issuer, string $account): string
{
    $issuer = trim(str_replace(':', ' ', $issuer));
    return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}
/** QR kód (SVG) k naskenování v ověřovací aplikaci; když se dlouhý název nevejde, použije kratší. */
function totp_qr(string $secret, string $issuer, string $account, string $short): string
{
    require_once __DIR__ . '/qr.php';
    foreach ([[$issuer, $account], [$short, $account], [$short, '']] as [$i, $a]) {
        $svg = qr_svg(totp_uri($secret, $i, $a), 'QR kód pro ověřovací aplikaci');
        if ($svg !== '') {
            return $svg;
        }
    }
    return '';
}
function totp_code(string $secret, int $counter): string
{
    $bits = '';
    foreach (str_split(strtoupper($secret)) as $c) {
        $bits .= str_pad(decbin((int) strpos(BASE32, $c)), 5, '0', STR_PAD_LEFT);
    }
    $key = implode('', array_map(fn($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn($b) => strlen($b) === 8)));
    $h = hash_hmac('sha1', pack('J', $counter), $key, true);
    $o = ord($h[19]) & 0x0f;
    return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Ověří kód (s tolerancí ±30 s). Vrátí časový krok použitého kódu, nebo null; krok ≤ $last odmítne, aby kód nešel použít dvakrát. */
function totp_verify(string $secret, string $code, int $last = 0): ?int
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $now = intdiv(time(), 30);
    foreach ([$now, $now - 1, $now + 1] as $step) {
        if ($step > $last && hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

// ---------- Import vlastníků z katastru nemovitostí ----------

function gcd_int(int $a, int $b): int
{
    while ($b !== 0) {
        [$a, $b] = [$b, $a % $b];
    }
    return max(1, abs($a));
}
/**
 * Zpracuje text zkopírovaný z Nahlížení do KN (stránka stavby, část „Vlastníci, jiní oprávnění“).
 * Vrací jednotky s vlastníky a podílem (součet podílů vlastníků jednotky) a případná upozornění.
 */
/**
 * Typické podíly v domě: ['byt' => zlomek, 'garaz' => zlomek] (nejčastější velký a nejčastější malý podíl jednotek
 * s vlastním podílem; malý = méně než 35 % největšího). Prázdné pole, když se nedají určit.
 */
function cadastre_typical_shares(array $values): array
{
    $values = array_values(array_filter($values, fn($v) => $v > 0));
    if (!$values) {
        return [];
    }
    $max = max($values);
    $mode = function (array $vs): ?float {
        if (!$vs) {
            return null;
        }
        $c = [];
        foreach ($vs as $v) {
            $c[(string) round($v, 8)] = ($c[(string) round($v, 8)] ?? 0) + 1;
        }
        arsort($c);
        return (float) array_key_first($c);
    };
    $big = $mode(array_filter($values, fn($v) => $v >= 0.35 * $max));
    $small = $mode(array_filter($values, fn($v) => $v < 0.35 * $max));
    return array_filter(['byt' => $big, 'garaz' => $small], fn($v) => $v !== null);
}
/**
 * Rozdělí společný podíl $total na $n jednotek podle typických podílů: najde kombinaci byt/garáž, jejíž součet
 * se nejvíc blíží $total (odchylka do 3 %), a podíl rozdělí v tomto poměru. Vrací [[[čitatel, jmenovatel], druh], …] nebo null.
 */
function cadastre_split_share(float $total, int $n, array $typical, array $exact = [], array $prior = []): ?array
{
    if ($n < 2 || $n > 6 || !isset($typical['byt'])) {
        return null;
    }
    $kinds = array_keys($typical);
    $best = null;
    $combos = [[]];
    for ($i = 0; $i < $n; $i++) {
        $next = [];
        foreach ($combos as $c) {
            foreach ($kinds as $k) {
                $next[] = [...$c, $k];
            }
        }
        $combos = $next;
    }
    foreach ($combos as $c) {
        $sum = array_sum(array_map(fn($k) => $typical[$k], $c));
        $err = abs($sum - $total) / $total;
        // Při stejné odchylce rozhodne číslování: jednotka v řadě čísel, kde jsou garáže (např. 101–108), je spíš garáž.
        $match = 0;
        foreach ($c as $i => $k) {
            $match += isset($prior[$i]) && $prior[$i] === $k ? 1 : 0;
        }
        if ($best === null || $err < $best[0] - 1e-9 || (abs($err - $best[0]) <= 1e-9 && $match > $best[3])) {
            $best = [$err, $c, $sum, $match];
        }
    }
    if ($best === null || $best[0] > 0.03) {
        return null;
    }
    // Zlomky: jednotky dostanou přesně typický podíl, kromě poslední garáže (nebo posledního bytu), která dostane zbytek do celku
    // – součet sedí přesně (331/5000 = byt 141/2500 + garáž 49/5000).
    [$tn, $td] = $exact ?: float_fraction($total);
    $rest = array_key_last(array_filter($best[1], fn($k) => $k === 'garaz')) ?? array_key_last($best[1]);
    [$sn, $sd] = [0, 1];
    $typ = [];
    foreach ($best[1] as $i => $k) {
        if ($i !== $rest) {
            $typ[$i] = float_fraction($typical[$k]);
            [$sn, $sd] = [$sn * $typ[$i][1] + $typ[$i][0] * $sd, $sd * $typ[$i][1]];
        }
    }
    $rn = $tn * $sd - $sn * $td;
    if ($rn > 0) {
        $out = [];
        foreach ($best[1] as $i => $k) {
            [$pn, $pd] = $i === $rest ? [$rn, $td * $sd] : $typ[$i];
            $g = gcd_int($pn, $pd) ?: 1;
            $out[] = [[intdiv($pn, $g), intdiv($pd, $g)], $k];
        }
        return $out;
    }
    $out = [];
    [$sn, $sd] = [0, 1];
    foreach ($best[1] as $i => $k) {
        if ($i < $n - 1) {
            [$pn, $pd] = float_fraction($total * $typical[$k] / $best[2]);
            [$sn, $sd] = [$sn * $pd + $pn * $sd, $sd * $pd];
        } else {
            [$pn, $pd] = [$tn * $sd - $sn * $td, $td * $sd];
        }
        $g = gcd_int(abs($pn), $pd) ?: 1;
        $out[] = [[intdiv($pn, $g), intdiv($pd, $g)], $k];
        $g = gcd_int(abs($sn), $sd) ?: 1;
        [$sn, $sd] = [intdiv($sn, $g), intdiv($sd, $g)];
    }
    return $out[array_key_last($out)][0][0] > 0 ? $out : null;
}
/** Desetinné číslo → zlomek [čitatel, jmenovatel] (řetězové zlomky, jmenovatel nejvýše $maxDen). */
function float_fraction(float $x, int $maxDen = 100000): array
{
    [$h0, $h1, $k0, $k1] = [0, 1, 1, 0];
    $v = $x;
    for ($i = 0; $i < 30; $i++) {
        $a = (int) floor($v);
        [$h0, $h1] = [$h1, $a * $h1 + $h0];
        [$k0, $k1] = [$k1, $a * $k1 + $k0];
        if ($k1 > $maxDen) {
            [$h1, $k1] = [$h0, $k0];
            break;
        }
        if (abs($x - $h1 / $k1) < 1e-12 || $v - $a < 1e-12) {
            break;
        }
        $v = 1 / ($v - $a);
    }
    return [$h1, max(1, $k1)];
}
function parse_cadastre(string $text): array
{
    $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text);   // odkazy ve tvaru [text](adresa) → text
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn($l) => $l !== ''));
    $start = 0;
    foreach ($lines as $i => $l) {
        if (str_starts_with($l, 'Vlastnické právo')) {
            $start = $i + 1;
        }
    }
    $units = [];
    $warnings = [];
    $rows = [];   // [jméno, kontakt, jednotky, čitatel, jmenovatel]
    for ($i = $start; $i < count($lines) - 1; $i++) {
        if (!preg_match('/^Jednotk[ay]\s*:\s*(.+)$/u', $lines[$i + 1], $m) || str_starts_with($lines[$i], 'Jednotk')) {
            continue;
        }
        preg_match_all('~\d+\s*/\s*\d+~', $m[1], $f);
        $fractions = array_map(fn($x) => preg_replace('/\s+/', '', $x), $f[0]);
        if (count($fractions) < 2) {
            $warnings[] = 'Řádek „' . mb_substr($lines[$i + 1], 0, 60) . '“ se nepodařilo přečíst (chybí jednotka nebo podíl).';
            continue;
        }
        [$num, $den] = array_map('intval', explode('/', array_pop($fractions)));
        $name = trim(explode(',', $lines[$i])[0]);
        $contact = $lines[$i];
        // U společného jmění manželů bez společné adresy následují řádky s adresou každého z nich.
        for ($j = $i + 2; str_starts_with($name, 'SJ ') && $j <= $i + 3 && isset($lines[$j]) && str_contains($lines[$j], ',')
            && !str_starts_with($lines[$j], 'Jednotk') && !str_starts_with($lines[$j + 1] ?? '', 'Jednotk'); $j++) {
            $contact .= ' | ' . $lines[$j];
        }
        if ($den > 0 && $name !== '') {
            $rows[] = [$name, $contact, $fractions, $num, $den];
        }
        $i++;
    }
    // Typické podíly bytu a garáže v domě z jednotek s vlastním podílem (11/2026): společný podíl více jednotek
    // („371/101, 372/3 – 331/5000“) se pak rozdělí podle nich (byt + garáž), ne rovným dílem.
    $single = [];
    foreach ($rows as [, , $fr, $num, $den]) {
        if (count($fr) === 1) {
            $single[$fr[0]] = ($single[$fr[0]] ?? 0) + $num / $den;
        }
    }
    $typical = cadastre_typical_shares(array_values($single));
    // Řady čísel (stovky) jednotek, které jsou podle vlastního podílu byty, resp. garáže – vodítko pro společné podíly.
    $hundreds = ['byt' => [], 'garaz' => []];
    if (isset($typical['byt'], $typical['garaz'])) {
        foreach ($single as $k => $v) {
            $kind = abs(log($v / $typical['byt'])) <= abs(log($v / $typical['garaz'])) ? 'byt' : 'garaz';
            $hundreds[$kind][intdiv((int) explode('/', $k)[1], 100)] = true;
        }
    }
    $priorOf = function (string $unitKey) use ($hundreds): ?string {
        $h = intdiv((int) explode('/', $unitKey)[1], 100);
        $g = isset($hundreds['garaz'][$h]);
        $b = isset($hundreds['byt'][$h]);
        return $g && !$b ? 'garaz' : ($b && !$g ? 'byt' : null);
    };
    $split = [];   // jednotka => [podíl jako zlomek, odhadnutý druh]
    foreach ($rows as [$name, $contact, $fractions, $num, $den]) {
        $parts = null;
        if (count($fractions) > 1 && $typical) {
            $parts = cadastre_split_share($num / $den, count($fractions), $typical, [$num, $den], array_map($priorOf, $fractions));
        }
        if (count($fractions) > 1) {
            $warnings[] = $name . ': jeden podíl ' . $num . '/' . $den . ' je v katastru uveden společně pro jednotky ' . implode(', ', $fractions) . '. '
                . ($parts ? 'Rozdělil se podle typických podílů v domě (' . implode(', ', array_map(fn($k, $kind) => $k . ' ' . (UNIT_KINDS[$kind] ?? ''), $fractions, array_column($parts, 1))) . ')'
                    : 'Rozdělil se mezi ně rovným dílem') . ' – skutečné rozdělení ověřte v prohlášení vlastníka.';
        }
        foreach ($fractions as $idx => $unitKey) {
            [$cp, $number] = explode('/', $unitKey);
            $units[$unitKey] ??= ['cp' => (int) $cp, 'number' => $number, 'owners' => [], 'num' => 0, 'den' => 1];
            $u = &$units[$unitKey];
            $u['owners'][] = ['name' => $name, 'share' => $num . '/' . $den, 'contact' => $contact];
            if ($parts) {
                [$addNum, $addDen] = $parts[$idx][0];
                $split[$unitKey] = $parts[$idx][1];
            } else {
                [$addNum, $addDen] = [$num, $den * count($fractions)];
            }
            // přičtení podílu: a/b + c/d
            $u['num'] = $u['num'] * $addDen + $addNum * $u['den'];
            $u['den'] *= $addDen;
            $g = gcd_int($u['num'], $u['den']);
            $u['num'] = intdiv($u['num'], $g);
            $u['den'] = intdiv($u['den'], $g);
            unset($u);
        }
    }
    // Čísla popisná → vchody A, B, C, D podle pořadí.
    $cps = array_values(array_unique(array_column($units, 'cp')));
    sort($cps);
    $letters = array_values(array_filter(entrances()));
    // Má-li dům víc čísel popisných, než kolik je nastaveno vchodů (typicky dům, kde se jednotky značí „3024/7“),
    // označí se vchody přímo čísly popisnými a jednotka se jmenuje stejně jako v katastru.
    $byCp = count($cps) > count($letters);
    $total = 0.0;
    foreach ($units as &$u) {
        $u['entrance'] = $byCp ? (string) $u['cp'] : ($letters[array_search($u['cp'], $cps, true)] ?? '');
        $u['share'] = $u['num'] . '/' . $u['den'];
        $u['owner_contact'] = mb_substr(implode("\n", array_map(fn($o) => $o['contact'], $u['owners'])), 0, 2000);
        $u['owner_note'] = mb_substr(implode('; ', array_map(fn($o) => $o['name'] . (count($u['owners']) > 1 ? ' (' . $o['share'] . ')' : ''), $u['owners'])), 0, 255);
        $total += $u['num'] / $u['den'];
    }
    unset($u);
    // Druh jednotky: když ho vložený text u jednotky uvádí („371/1 byt“, „371/101 (garáž)“), převezme se;
    // jinak odhad podle podílu – garáže a sklepy mají výrazně menší podíl než byty (méně než 35 % mediánu).
    $explicit = [];
    if (preg_match_all('~(\d+\s*/\s*\d+)[\s,(:–-]*\b(byt|garáž|garaz|jiný nebytový prostor|nebytový prostor|ateliér|dílna nebo provozovna)\b~iu', $text, $km, PREG_SET_ORDER)) {
        foreach ($km as $k) {
            $t = mb_strtolower($k[2]);
            $explicit[preg_replace('/\s+/', '', $k[1])] = $t === 'byt' ? 'byt' : (in_array($t, ['garáž', 'garaz'], true) ? 'garaz' : 'nebyt');
        }
    }
    $vals = array_map(fn($u) => $u['num'] / $u['den'], $units);
    sort($vals);
    $median = $vals ? $vals[intdiv(count($vals), 2)] : 0;
    foreach ($units as $key => &$u) {
        if (isset($explicit[$key])) {
            [$u['kind'], $u['kind_est']] = [$explicit[$key], false];
        } elseif (isset($split[$key])) {
            [$u['kind'], $u['kind_est']] = [$split[$key], true];
        } else {
            $v = $u['num'] / $u['den'];
            if (isset($typical['byt'], $typical['garaz'])) {   // blíž typickému bytu, nebo garáži (poměrově)
                $kind = abs(log($v / $typical['byt'])) <= abs(log($v / $typical['garaz'])) ? 'byt' : 'garaz';
            } else {
                $kind = $median > 0 && $v < 0.35 * $median ? 'garaz' : 'byt';
            }
            [$u['kind'], $u['kind_est']] = [$kind, true];
        }
    }
    unset($u);
    uasort($units, fn($a, $b) => [$a['cp'], (int) $a['number']] <=> [$b['cp'], (int) $b['number']]);
    // Údaje o stavbě pro pozdější kontroly (číslo LV, katastrální území, pozemek, k jakému datu data platí).
    $meta = [];
    foreach (['stavba' => 'Stavba', 'obec' => 'Obec', 'ku' => 'Katastrální území', 'lv' => 'Číslo LV', 'pozemek' => 'Stavba stojí na pozemku', 'vyuziti' => 'Způsob využití'] as $mk => $label) {
        if (preg_match('/^' . preg_quote($label, '/') . '\s*:\s*(.+)$/mu', $text, $mm)) {
            $meta[$mk] = mb_substr(trim($mm[1]), 0, 200);
        }
    }
    if (preg_match('/Platnost dat k\s+(\d{1,2})\.(\d{1,2})\.(\d{4})/u', $text, $pd)) {
        $meta['platnost'] = sprintf('%04d-%02d-%02d', $pd[3], $pd[2], $pd[1]);
    }
    return ['units' => $units, 'warnings' => $warnings, 'total' => $total, 'by_cp' => $byCp ? array_map('strval', $cps) : [], 'meta' => $meta];
}

// ---------- Import uživatelů a pozvánky od správce ----------

/**
 * Zpracuje seznam uživatelů vložený z tabulky (sloupce: jméno, příjmení, telefon, e-mail, vlastník/nájemník, volitelně jednotka).
 * Oddělovačem může být tabulátor (kopie z Excelu), středník nebo čárka. Vrací řádky se stavem „ok“, „exists“ nebo „error“.
 */
/**
 * Založí účet z formuláře Nový uživatel. $args = [jméno, e-mail, role, telefon, aktivní, druh, e-mailové zprávy, funkce].
 * Web hesla negeneruje (11/2026): účet je bez hesla a uživatel dostane e-mail s odkazem, kde si heslo zvolí sám – tím
 * zároveň potvrdí, že e-mail je jeho. Vrací [id, 'invite'], nebo [id, 'link', odkaz], když e-mail odeslat nešlo.
 */
function user_create_new(array $args): array
{
    q('INSERT INTO users (name, email, role, phone, active, kind, email_notify, position, password_hash) VALUES (?,?,?,?,?,?,?,?,?)', [...$args, NO_PASSWORD]);
    $id = (int) db()->lastInsertId();
    audit('user_created', $args[1] . ' · ' . $args[2] . ' · pozvánka e-mailem');
    [$sent, $link] = send_account_invite(one('SELECT * FROM users WHERE id = ?', [$id]));
    return $sent ? [$id, 'invite', ''] : [$id, 'link', $link];
}
/**
 * Vlastník z formuláře jednotky (12/2026): e-mail vyplněný u jednotky rovnou založí účet vlastníka a pošle pozvánku –
 * přidání vlastníka s jednotkou je jeden formulář. Kontrola před uložením jednotky: chyba (text), nebo null.
 * Účet se zakládá vždy jako obyvatel (role resident, vlastník) – oprávnění správce tudy vzniknout nemůže.
 */
function unit_owner_invite_error(string $name, string $email): ?string
{
    if ($email === '') {
        return null;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'E-mail vlastníka nemá správný tvar.';
    }
    $existing = one('SELECT kind, active FROM users WHERE email = ?', [$email]);
    if ($existing) {
        return $existing['kind'] === 'tenant' ? 'Účet s e-mailem ' . $email . ' už existuje a je veden jako nájemník. Vlastníka s tímto e-mailem tudy přidat nejde – upravte účet v Uživatelích.' : null;
    }
    if ($name === '') {
        return 'Vyplňte jméno vlastníka – web mu s ním založí účet.';
    }
    return plan_limit_error('users');
}
/**
 * Založí (nebo najde) účet vlastníka s e-mailem a přiřadí ho k jednotce; nový účet dostane pozvánku e-mailem.
 * Vrací [id účtu, 'invite' | 'link' | 'existing', odkaz při neodeslaném e-mailu]. Volat až po unit_owner_invite_error().
 */
function unit_owner_invite(int $unitId, string $name, string $email): array
{
    $id = (int) val('SELECT id FROM users WHERE email = ?', [$email]);
    $how = 'existing';
    $link = '';
    if (!$id) {
        [$id, $how, $link] = user_create_new([$name, $email, 'resident', '', 1, 'owner', 1, '']);
        q('UPDATE users SET invited_by = ? WHERE id = ?', [user()['id'] ?? null, $id]);
    }
    q('INSERT OR IGNORE INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $unitId]);
    return [$id, $how, $link];
}
function parse_user_import(string $text): array
{
    $lines = array_values(array_filter(preg_split('/\R/u', $text), fn($l) => trim($l) !== ''));
    $rows = [];
    $seen = [];
    $unitIndex = [];
    foreach (all_units() as $un) {
        $unitIndex[mb_strtoupper($un['entrance']) . '/' . $un['number']] = $un;
    }
    foreach ($lines as $n => $line) {
        $delimiter = str_contains($line, "\t") ? "\t" : (substr_count($line, ';') >= substr_count($line, ',') && str_contains($line, ';') ? ';' : ',');
        $c = array_map(fn($v) => trim((string) $v), str_getcsv($line, $delimiter, '"', ''));
        $c = array_pad($c, 6, '');
        // Záhlaví tabulky (první řádek bez e-mailové adresy) se přeskočí.
        if ($n === 0 && !str_contains($line, '@')) {
            continue;
        }
        $row = ['line' => $n + 1, 'name' => trim($c[0] . ' ' . $c[1]), 'phone' => $c[2], 'email' => $c[3],
            'kind' => preg_match('/^(n|t)/iu', $c[4]) ? 'tenant' : 'owner', 'units' => [], 'status' => 'ok', 'message' => ''];
        if ($row['name'] === '') {
            $row['status'] = 'error';
            $row['message'] = 'Chybí jméno.';
        } elseif (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $row['status'] = 'error';
            $row['message'] = 'E-mail nemá správný tvar.';
        } elseif (isset($seen[mb_strtolower($row['email'])])) {
            $row['status'] = 'error';
            $row['message'] = 'Stejný e-mail je v seznamu dvakrát.';
        } elseif (val('SELECT 1 FROM users WHERE email = ?', [$row['email']])) {
            $row['status'] = 'exists';
            $row['message'] = 'Účet s tímto e-mailem už existuje – přeskočí se.';
        }
        $seen[mb_strtolower($row['email'])] = true;
        if ($c[5] !== '') {
            preg_match_all('~(?:' . preg_quote(unit_prefix(), '~') . '\s*)?([\p{L}])\s*/?\s*(\d+)~u', $c[5], $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                $key = mb_strtoupper($hit[1]) . '/' . $hit[2];
                isset($unitIndex[$key]) ? $row['units'][] = $unitIndex[$key] : $row['message'] = trim($row['message'] . ' Jednotka ' . unit_prefix() . $key . ' v seznamu jednotek není.');
            }
            if (!$m) {
                $row['message'] = trim($row['message'] . ' Jednotku „' . $c[5] . '“ se nepodařilo přečíst (pište např. 12A/9).');
            }
        }
        $rows[] = $row;
    }
    // Nájemník bez vlastníka nevznikne (11/2026): jednotka nájemníka musí mít vlastníka s účtem – už na webu, nebo v tomto seznamu.
    $owned = array_flip(units_with_owner());
    foreach ($rows as $r) {
        if ($r['kind'] === 'owner' && $r['status'] !== 'error') {
            foreach ($r['units'] as $un) {
                $owned[(int) $un['id']] = true;
            }
        }
    }
    foreach ($rows as &$r) {
        if ($r['kind'] === 'tenant' && $r['status'] === 'ok') {
            $missing = array_filter($r['units'], fn($un) => !isset($owned[(int) $un['id']]));
            if (!$r['units'] || $missing) {
                $r['status'] = 'error';
                $r['message'] = trim($r['message'] . ' ' . (!$r['units'] ? 'Nájemník musí mít uvedenou jednotku.' : 'Jednotka ' . implode(', ', array_map('unit_name', $missing)) . ' nemá vlastníka s účtem – nejdřív přidejte vlastníka.'));
            }
        }
    }
    unset($r);
    return $rows;
}
/**
 * Zůstali by po změně účtu $userId nájemníci bez vlastníka? $keepUnits = jednotky, u kterých účet zůstane aktivním vlastníkem.
 * Vrací chybu, nebo null (11/2026: nájemník bez vlastníka nevznikne – ani odebráním vlastníka).
 */
function owner_change_error(int $userId, array $keepUnits): ?string
{
    if ($userId <= 0) {
        return null;
    }
    $was = array_map('intval', array_column(all("SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.id = ? AND u.active = 1 AND u.kind = 'owner'", [$userId]), 'unit_id'));
    $lost = array_diff($was, array_map('intval', $keepUnits));
    if (!$lost) {
        return null;
    }
    $owned = array_flip(units_with_owner($userId));
    $names = unit_options();
    $orphan = [];
    foreach ($lost as $unitId) {
        if (!isset($owned[$unitId]) && val("SELECT 1 FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'tenant'", [$unitId])) {
            $orphan[] = $names[$unitId] ?? (string) $unitId;
        }
    }
    return $orphan ? 'V jednotce ' . implode(', ', $orphan) . ' bydlí nájemník a jiný vlastník s účtem tam není. Nájemník bez vlastníka zůstat nemůže – nejdřív přiřaďte jiného vlastníka, nebo odeberte nájemníka.' : null;
}
/** Jednotky, ke kterým je přiřazený aktivní účet vlastníka (kromě $exceptUser). */
function units_with_owner(int $exceptUser = 0): array
{
    return array_map('intval', array_column(all("SELECT DISTINCT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1 AND u.kind = 'owner' AND u.id <> ?", [$exceptUser]), 'unit_id'));
}
/** Chyba, když by nájemník vznikl bez vlastníka (žádná jednotka, nebo jednotka bez účtu vlastníka), jinak null. */
function tenant_units_error(array $unitIds, int $exceptUser = 0): ?string
{
    if (!$unitIds) {
        return 'Nájemník musí být přiřazený k jednotce – vyberte byt, ve kterém bydlí.';
    }
    $missing = array_diff(array_map('intval', $unitIds), units_with_owner($exceptUser));
    if (!$missing) {
        return null;
    }
    $names = unit_options();
    return 'Jednotka ' . implode(', ', array_map(fn($id) => $names[$id] ?? (string) $id, $missing)) . ' nemá vlastníka s účtem na webu. Nájemník bez vlastníka vzniknout nemůže – nejdřív založte účet vlastníka.';
}
/** Vystaví účtu, který ještě nemá heslo, pozvánku a pošle ji e-mailem. Vrací [odesláno?, odkaz]. */
function send_account_invite(array $user): array
{
    if (function_exists('partner_tenant_user_ids') && in_array((int) $user['id'], partner_tenant_user_ids(), true)) {
        return [false, ''];   // pracovník partnera se do domu dostane jen z partnerského portálu
    }
    $days = setting_int('invite_days', 14, 1, 90);
    $token = bin2hex(random_bytes(32));
    q('UPDATE users SET invite_hash = ?, invite_expires = ? WHERE id = ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() + $days * 86400), $user['id']]);
    $link = absolute_url('/pozvanka/' . $token);
    // Úvod a závěr si výbor může upravit (app/ext/textyemailu_lib.php); odkaz a jeho platnost jsou povinné.
    $text = function_exists('obor') && obor() !== '' ? "Dobrý den,\n\n" . site('name') . " má nový web a máte na něm účet. Najdete tam aktuality, dokumenty a pozvánky na schůze.\n\nÚčet si aktivujete nastavením hesla na této adrese (platí $days dní):\n$link\n\nPřihlašovat se budete tímto e-mailem.\n\nPokud zprávu nečekáte, ignorujte ji prosím."
        : mail_tpl_text('pozvanka-ucet', ['jmeno' => (string) ($user['name'] ?? '')], "Účet si aktivujete nastavením hesla na této adrese (platí $days dní):\n$link\n\nPřihlašovat se budete tímto e-mailem.");
    return [send_mail($user['email'], 'Váš účet na webu ' . site('name'), $text), $link];
}

// ---------- Záznam činnosti správců ----------

/** Akce v administraci: vzor adresy → [popis, tabulka, sloupec s názvem záznamu]. Co tu chybí, zapíše se s adresou. */
const ADMIN_ACTIONS = [
    '/admin/aktuality/nova' => ['Nová aktualita', null, null],
    '/admin/aktuality/(\d+)' => ['Úprava aktuality', 'posts', 'title'],
    '/admin/aktuality/(\d+)/smazat' => ['Smazání aktuality', 'posts', 'title'],
    '/admin/dokumenty/novy' => ['Nový dokument', null, null],
    '/admin/dokumenty/(\d+)' => ['Úprava dokumentu', 'documents', 'title'],
    '/admin/dokumenty/(\d+)/smazat' => ['Smazání dokumentu', 'documents', 'title'],
    '/admin/kontakty/novy' => ['Nový kontakt', null, null],
    '/admin/kontakty/(\d+)' => ['Úprava kontaktu', 'contacts', 'name'],
    '/admin/kontakty/(\d+)/smazat' => ['Smazání kontaktu', 'contacts', 'name'],
    '/admin/terminy/novy' => ['Nový termín', null, null],
    '/admin/terminy/(\d+)' => ['Úprava termínu', 'events', 'title'],
    '/admin/terminy/(\d+)/smazat' => ['Smazání termínu', 'events', 'title'],
    '/admin/ankety/nova' => ['Nová anketa', null, null],
    '/admin/ankety/(\d+)' => ['Úprava ankety', 'surveys', 'title'],
    '/admin/ankety/(\d+)/smazat' => ['Smazání ankety', 'surveys', 'title'],
    '/admin/terminy/(\d+)/ucast' => ['Zápis účasti na shromáždění', 'events', 'title'],
    '/admin/shromazdeni/(\d+)' => ['Svolání a zápis shromáždění', 'events', 'title'],
    '/admin/shromazdeni/(\d+)/program' => ['Program shromáždění', 'events', 'title'],
    '/admin/shromazdeni/(\d+)/hlasovani' => ['Hlasování na shromáždění (karty, mobily)', 'events', 'title'],
    '/admin/shromazdeni/skupiny' => ['Skupiny hlasovacích karet', null, null],
    '/admin/shromazdeni/svolat' => ['Svolání shromáždění (průvodce, krok 1)', null, null],
    '/admin/shromazdeni/(\d+)/svolat/([1-4])' => ['Svolání shromáždění (průvodce)', 'events', 'title'],
    '/admin/uzivatele/novy' => ['Založení účtu', null, null],
    '/admin/uzivatele/(\d+)' => ['Úprava účtu', 'users', 'email'],
    '/admin/uzivatele/(\d+)/smazat' => ['Smazání účtu', 'users', 'email'],
    '/admin/zavady/(\d+)' => ['Úprava závady / požadavku', 'tickets', 'subject'],
    '/admin/zavady/(\d+)/smazat' => ['Smazání závady / požadavku', 'tickets', 'subject'],
    '/admin/jednotky/nova' => ['Nová jednotka', null, null],
    '/admin/jednotky/(\d+)' => ['Úprava jednotky', 'units', null],
    '/admin/jednotky/(\d+)/smazat' => ['Smazání jednotky', 'units', null],
    '/admin/jednotky/hromadne' => ['Hromadné založení jednotek', null, null],
    '/admin/diskuze/(\d+)' => ['Úprava příspěvku v diskuzi', 'forum_posts', 'title'],
    '/admin/nastaveni' => ['Změna nastavení', 'settings', null],
    '/admin/import' => ['Stažení souborů ze starého webu', null, null],
    '/admin/hlasovani/nove' => ['Nové hlasování', null, null],
    '/admin/hlasovani/(\d+)' => ['Úprava hlasování', 'polls', 'title'],
    '/admin/hlasovani/(\d+)/smazat' => ['Smazání hlasování', 'polls', 'title'],
    '/admin/revize/(\d+)/provedeno' => ['Revize zapsána jako provedená', 'maintenance', 'title'],
];
const AUDIT_FIELDS = ['title' => 'nadpis', 'body' => 'text', 'visibility' => 'viditelnost', 'pinned' => 'připnuto', 'published_at' => 'datum zveřejnění',
    'name' => 'jméno', 'phone' => 'telefon', 'role' => 'role', 'kind' => 'typ', 'active' => 'aktivní', 'email_notify' => 'zasílání e-mailů',
    'share' => 'podíl', 'owner_note' => 'vlastník dle evidence', 'floor' => 'patro', 'entrance' => 'vchod', 'number' => 'číslo', 'note' => 'poznámka',
    'status' => 'stav', 'admin_note' => 'odpověď výboru', 'subject' => 'předmět', 'location' => 'místo', 'category' => 'kategorie', 'doc_date' => 'datum',
    'original_name' => 'soubor', 'event_date' => 'datum', 'event_time' => 'čas', 'place' => 'místo', 'rsvp' => 'sbírat účast', 'grp' => 'skupina', 'sort' => 'pořadí',
    'must_change_password' => 'vynucená změna hesla', 'totp_enabled' => 'dvoufázové ověření', 'email' => 'e-mail', 'owner_contact' => 'adresa pro doručování', 'program' => 'program', 'unit_id' => 'jednotka', 'opens_at' => 'začátek', 'closes_at' => 'konec',
    'threshold' => 'hranice přijetí (%)', 'online' => 'hlasování přes web', 'published' => 'zveřejnit výsledky', 'contractor' => 'kdo provádí', 'last_date' => 'naposledy provedeno',
    'interval_months' => 'interval (měsíce)', 'next_date' => 'příští termín', 'label' => 'označení', 'holder' => 'komu vydáno', 'issued_at' => 'vydáno', 'returned_at' => 'vráceno',
    'kind_reading' => 'měřidlo', 'meter_no' => 'číslo měřidla', 'amount' => 'stav', 'read_date' => 'datum odečtu', 'res_date' => 'den', 'time_from' => 'od', 'time_to' => 'do', 'privacy_text' => 'text o ochraně údajů',
    // nastavení webu
    'site_look' => 'barvy webu', 'site_style' => 'styl webu', 'site_name' => 'název webu', 'site_title' => 'nadpis webu', 'site_accent' => 'doplněk názvu', 'site_tagline' => 'řádek nad názvem', 'site_full' => 'celý název společenství',
    'site_unit_prefix' => 'číslo před označením jednotky', 'site_entrances' => 'vchody', 'site_lang' => 'jazyk webu', 'site_glass' => 'vzhled Glassy', 'site_festive' => 'vánoční vzhled', 'mail_reply_to' => 'adresa pro odpovědi',
    'site_url' => 'adresa webu', 'intro' => 'úvodní text', 'address' => 'adresa domu', 'ico' => 'IČ', 'account' => 'číslo účtu', 'emergency_note' => 'pravidla havarijního servisu',
    'forum_note' => 'úvodní text diskuze', 'webmaster_email' => 'e-mail správce webu', 'mail_from' => 'adresa odesílatele', 'mail_from_name' => 'jméno odesílatele',
    'mail_tracking' => 'sledování e-mailů', 'invite_enabled' => 'pozvánky vlastníků', 'invite_by_tenants' => 'pozvánky od nájemníků', 'invite_kind' => 'pozvaný je veden jako',
    'invite_max' => 'nejvíc účtů na jednotku', 'invite_days' => 'platnost pozvánky (dní)', 'quorum_percent' => 'hranice usnášeníschopnosti (%)'];
const AUDIT_SKIP = ['reminded_for', 'event_id', 'created_by', 'resource_id', 'id', 'password_hash', 'totp_secret', 'totp_last', 'invite_hash', 'invite_expires', 'last_login_at', 'created_at', 'updated_at', 'filename', 'size', 'external_url', 'edited_note', 'last_activity_at', 'author_id', 'user_id', 'invited_by'];

function audit_row(?string $table, int $id): ?array
{
    if ($table === 'settings') {
        return array_column(all('SELECT `key`, value FROM settings'), 'value', 'key');
    }
    return $table && $id ? one("SELECT * FROM $table WHERE id = ?", [$id]) : null;
}
function audit_value(mixed $v, string $col = ''): string
{
    $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
    $named = match ($col) {
        'kind' => KINDS, 'role' => ROLES, 'status' => TICKET_STATUS, 'visibility' => VISIBILITY, 'category' => CATEGORIES, 'grp' => CONTACT_GROUPS, 'invite_kind' => KINDS, 'site_look' => LOOKS,
        'pinned', 'active', 'email_notify', 'rsvp', 'must_change_password', 'totp_enabled', 'mail_tracking', 'invite_enabled', 'invite_by_tenants', 'site_glass', 'site_festive' => ['0' => 'ne', '1' => 'ano'],
        default => [],
    };
    if (isset($named[$v])) {
        return mb_strtolower($named[$v]);
    }
    return $v === '' ? '(prázdné)' : '„' . (mb_strlen($v) > 40 ? mb_substr($v, 0, 40) . '…' : $v) . '“';
}
/** Zavolá se před obsluhou požadavku správce: zapamatuje si akci a stav záznamu před změnou. */
function admin_audit_begin(string $pattern, array $args): void
{
    $known = ADMIN_ACTIONS[$pattern] ?? null;
    // Obecné evidence (revize, prostory, rezervace, klíče, odečty).
    if (!$known && preg_match('~^/admin/([a-z]+)(/novy|/\(\\d\+\)(/smazat)?)$~', $pattern, $m) && isset(crud_defs()[$m[1]])) {
        $def = crud_defs()[$m[1]];
        $known = [($m[2] === '/novy' ? 'Nový záznam' : (isset($m[3]) ? 'Smazání záznamu' : 'Úprava záznamu')) . ' – ' . $def['title'], $def['table'], $def['name']];
    }
    [$label, $table, $nameCol] = $known ?? ['Akce v administraci (' . ($GLOBALS['PATH'] ?? '') . ')', null, null];
    $id = isset($args[0]) && is_int($args[0]) ? $args[0] : 0;
    $GLOBALS['ADMIN_AUDIT'] = ['label' => $label, 'table' => $table, 'id' => $id, 'nameCol' => $nameCol, 'before' => audit_row($table, $id)];
}
/** Zavolá se po úspěšném dokončení akce (před přesměrováním): zapíše, co se změnilo. */
function admin_audit_flush(): void
{
    $a = $GLOBALS['ADMIN_AUDIT'] ?? null;
    unset($GLOBALS['ADMIN_AUDIT']);
    if (!$a || !empty($GLOBALS['AUDITED'])) {
        return;   // nic nečeká, nebo akce už zapsala vlastní podrobnější záznam
    }
    $before = $a['before'];
    $after = audit_row($a['table'], $a['id']);
    $row = $after ?? $before ?? [];
    $name = match (true) {
        $a['table'] === 'units' && $row => unit_name($row),
        $a['table'] === 'settings' => '',
        $a['nameCol'] && !empty($row[$a['nameCol']]) => (string) $row[$a['nameCol']],
        $a['table'] === 'forum_posts' => 'příspěvek č. ' . $a['id'],
        default => (string) ($_POST['title'] ?? $_POST['name'] ?? $_POST['subject'] ?? (isset($_POST['number']) ? unit_prefix() . ($_POST['entrance'] ?? '') . '/' . $_POST['number'] : '')),
    };
    $changes = [];
    if ($before && $after) {
        foreach ($after as $col => $new) {
            $old = $before[$col] ?? '';
            $same = fn($x) => trim(str_replace("\r\n", "\n", (string) $x));   // formulář vrací jiné konce řádků, to změna není
            if ($same($old) === $same($new) || in_array($col, AUDIT_SKIP, true)) {
                continue;
            }
            $field = AUDIT_FIELDS[$col] ?? $col;
            $changes[] = mb_strlen((string) $old . (string) $new) > 160 ? "$field: text změněn" : $field . ': ' . audit_value($old, $col) . ' → ' . audit_value($new, $col);
        }
        foreach (array_diff_key($before, $after) as $col => $old) {
            $changes[] = (AUDIT_FIELDS[$col] ?? $col) . ': odstraněno';
        }
    }
    if ($a['label'] === 'Zápis účasti na shromáždění') {
        $unit = one('SELECT * FROM units WHERE id = ?', [(int) ($_POST['unit_id'] ?? 0)]);
        $changes[] = ($unit ? unit_name($unit) : 'jednotka') . ': ' . (RSVP[$_POST['status'] ?? ''] ?? 'bez odpovědi');
    }
    if ($a['table'] === 'users' && $before && $after) {
        $units = (string) val('SELECT ' . units_sql('u') . ' FROM users u WHERE u.id = ?', [$a['id']]);
        $changes[] = 'jednotky: ' . ($units !== '' ? $units : 'žádné');
    }
    audit($a['label'], ltrim($name . ($changes ? ' · ' . implode('; ', $changes) : ($before && $after ? ' · beze změny údajů' : '')), ' ·'));
}
/** Ověří, že do záznamů nikdo nezasáhl: každý záznam nese otisk navazující na předchozí. Vrací [v pořádku?, id prvního vadného, počet ověřených]. */
function audit_chain_check(): array
{
    $prev = null;
    $checked = 0;
    $st = q('SELECT id, at, user_name, ip, action, detail, chain FROM audit_log ORDER BY id');
    while ($r = $st->fetch()) {
        if ($r['chain'] === null && $prev === null) {
            continue;   // starší záznamy z doby před zavedením otisků
        }
        $expected = hash('sha256', implode('|', [$prev ?? '', $r['at'], $r['user_name'], $r['ip'], $r['action'], $r['detail']]));
        if ($r['chain'] === null || !hash_equals($expected, $r['chain'])) {
            // První záznam s otiskem může navazovat na starší záznam bez otisku.
            if ($prev !== null || $r['chain'] === null) {
                return [false, (int) $r['id'], $checked];
            }
        }
        $prev = $r['chain'];
        $checked++;
    }
    return [true, 0, $checked];
}

// ---------- Zapomenuté heslo ----------

/**
 * Jednorázový odkaz uložený v nastavení: spotřebuje ho jen správný token (bezpečnost 11/2026 – dřív ho smazal
 * i pokus se špatným tokenem, takže šlo platný odkaz zneplatnit). Smazání je podmíněné původní hodnotou, takže
 * ho dvě souběžná otevření nepoužijí obě. $check dostane uloženou hodnotu a vrací, zda token sedí.
 */
/** Adresy, které jdou otevřít i na webu čekajícím na potvrzení e-mailu (přihlášení, potvrzení, technické soubory). */
function verify_pending_path_ok(string $path): bool
{
    return in_array($path, ['/prihlaseni', '/prihlaseni/overeni', '/odhlaseni', '/zapomenute-heslo', '/sw.js', '/manifest.webmanifest', '/apple-touch-icon.png', '/robots.txt', '/favicon.ico'], true)
        || (bool) preg_match('~^/(vitejte|overit-email|obnova-hesla|pozvanka|podpora-vstup|spravce-vstup|priprava-vstup|prihlaseni/predani)/~', $path) || str_starts_with($path, '/sso/');
}
function setting_consume(string $key, callable $check): ?string
{
    $value = (string) (one('SELECT value FROM settings WHERE `key` = ?', [$key])['value'] ?? '');
    if ($value === '' || !$check($value)) {
        return null;
    }
    return q('DELETE FROM settings WHERE `key` = ? AND value = ?', [$key, $value])->rowCount() === 1 ? $value : null;
}
/** Pošle odkaz na nastavení nového hesla (platí hodinu). Účtu, který heslo ještě nemá, pošle znovu pozvánku. */
function send_password_reset(array $user): bool
{
    if (function_exists('partner_tenant_user_ids') && in_array((int) $user['id'], partner_tenant_user_ids(), true)) {
        return true;   // účet pracovníka partnera: heslo ani pozvánka se neposílá, vstup je jen z partnerského portálu (stejná odpověď kvůli výčtu účtů)
    }
    if ($user['password_hash'] === NO_PASSWORD) {
        return send_account_invite($user)[0];
    }
    $token = bin2hex(random_bytes(32));
    q('UPDATE users SET invite_hash = ?, invite_expires = ? WHERE id = ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $user['id']]);
    $text = "Dobrý den,\n\nna webu " . site('name') . " někdo požádal o nové heslo k Vašemu účtu. Nové heslo si nastavíte na této adrese (platí 1 hodinu):\n"
        . absolute_url('/obnova-hesla/' . $token) . "\n\nPokud jste o to nežádali, zprávu ignorujte – heslo zůstává beze změny.\n";
    return send_mail($user['email'], 'Nové heslo na webu ' . site('name'), $text);
}
/** Krátké označení přihlášeného pod jeho jménem: vlastník/nájemník a jednotky. */
function user_badge(array $u): string
{
    $units = (string) val('SELECT ' . units_sql('u') . ' FROM users u WHERE u.id = ?', [$u['id']]);
    $position = position_label($u);
    if ($u['role'] === 'ucetni') {
        return 'účetní domu' . ($units !== '' ? ' · ' . $units : '');
    }
    if (function_exists('obor') && obor() !== '') {
        return $u['role'] === 'admin' ? (obor_live() ? 'správa webu' : OBORY[obor()]['head']) : 'člen';
    }
    return ($position !== '' ? mb_strtolower($position) : mb_strtolower(KINDS[$u['kind']] ?? '')) . ($units !== '' ? ' · ' . $units : '');
}

// Části aplikace, které knihovna potřebuje vždy (i v nástrojích z příkazové řádky).
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/console_nav_lib.php';
require_once __DIR__ . '/console_settings_lib.php';
require_once __DIR__ . '/house_settings_lib.php';
require_once __DIR__ . '/partner_nav_lib.php';
require_once __DIR__ . '/partner_lib.php';
require_once __DIR__ . '/sales_lib.php';
require_once __DIR__ . '/start_lib.php';
require_once __DIR__ . '/plan_lib.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/reports_lib.php';
require_once __DIR__ . '/ai_lib.php';
require_once __DIR__ . '/meters_lib.php';
require_once __DIR__ . '/push_lib.php';
require_once __DIR__ . '/search_lib.php';
require_once __DIR__ . '/assistant_lib.php';
require_once __DIR__ . '/extra_lib.php';
require_once __DIR__ . '/prazdno_lib.php';
require_once __DIR__ . '/ares_lib.php';
require_once __DIR__ . '/cadastre_lib.php';
require_once __DIR__ . '/mailq_lib.php';
require_once __DIR__ . '/backup_lib.php';
require_once __DIR__ . '/bank_lib.php';
require_once __DIR__ . '/isir_lib.php';
require_once __DIR__ . '/ticket_lib.php';
require_once __DIR__ . '/dashboard_lib.php';
// Rozšíření (samostatné moduly): app/ext/*_lib.php se načtou samy, v abecedním pořadí.
foreach (glob(__DIR__ . '/ext/*_lib.php') ?: [] as $extLib) {
    require_once $extLib;
}
unset($extLib);
/** Oslovení křestním jménem v 5. pádě (Jan → Jane, Jana → Jano, Tomáš → Tomáši). Neznámé tvary nechá beze změny. */
function cz_vocative(string $name): string
{
    $n = trim($name);
    if ($n === '' || !preg_match('/^\p{Lu}\p{Ll}+$/u', $n)) {
        return $n;
    }
    $fixed = ['Pavel' => 'Pavle', 'Karel' => 'Karle', 'Petr' => 'Petře', 'Alexandr' => 'Alexandře', 'Kryštof' => 'Kryštofe', 'Leoš' => 'Leoši', 'Zdeněk' => 'Zdeňku', 'Hynek' => 'Hynku', 'Daniel' => 'Danieli', 'Gabriel' => 'Gabrieli', 'Michael' => 'Michaeli', 'Rafael' => 'Rafaeli', 'Samuel' => 'Samueli', 'Emanuel' => 'Emanueli', 'Ivo' => 'Ivo', 'Hugo' => 'Hugo', 'Oto' => 'Oto'];
    if (isset($fixed[$n])) {
        return $fixed[$n];
    }
    // Ženská jména zakončená souhláskou se neskloňují.
    if (in_array($n, ['Dagmar', 'Ester', 'Karin', 'Miriam', 'Ingrid', 'Carmen', 'Nikol', 'Ivet', 'Rút', 'Edit', 'Judit', 'Elizabet', 'Margit', 'Doris', 'Iris', 'Agnes', 'Kim'], true)) {
        return $n;
    }
    $last = mb_substr($n, -1);
    $last2 = mb_substr($n, -2);
    return match (true) {
        $last === 'a' => mb_substr($n, 0, -1) . 'o',                                   // Jana → Jano
        $last2 === 'ek' && mb_strlen($n) > 3 => mb_substr($n, 0, -2) . 'ku',           // Marek → Marku
        $last2 === 'ch' => $n . 'u',                                                   // Vojtěch → Vojtěchu
        in_array($last, ['k', 'h', 'g'], true) => $n . 'u',                            // Dominik → Dominiku
        in_array($last, ['š', 'ž', 'č', 'ř', 'c', 'j', 'x', 's', 'z'], true) => $n . 'i', // Tomáš → Tomáši, Matěj → Matěji
        $last === 'r' && preg_match('/[^aeiouyáéíóúůý]r$/u', $n) => mb_substr($n, 0, -1) . 'ře',
        (bool) preg_match('/[bdfjlmnprtv]$/u', $n) => $n . 'e',                         // Jan → Jane, Lukáš… Michal → Michale
        default => $n,                                                                 // Marie, Lucie, Jiří, Ivo
    };
}

/** /favicon.ico: ikona webu (16, 32 a 48 px) se stálou adresou a dlouhou platností v mezipaměti. */
function favicon_send(): never
{
    header('Content-Type: image/x-icon');
    header('Cache-Control: public, max-age=604800');
    header('X-Content-Type-Options: nosniff');
    readfile(dirname(__DIR__) . '/assets/favicon.ico');
    exit;
}

/** Odkazy na ikonu v hlavičce: SVG pro prohlížeče, PNG 96 px a /favicon.ico na stálé adrese (bez ?v=) pro vyhledávače. */
function favicon_links(): string
{
    return '<link rel="icon" href="' . e(url('/favicon.ico')) . '" sizes="48x48">' . "\n"
        . '<link rel="icon" href="' . e(url('/assets/favicon-96.png')) . '" type="image/png" sizes="96x96">' . "\n"
        . '<link rel="icon" href="' . e(asset('favicon.svg')) . '" type="image/svg+xml">';
}

