<?php
declare(strict_types=1);

/*
 * „Připravíme web za Vás“ (12/2026): výbor zadá v registraci IČO a e-mail, web vznikne hned skrytý a předvyplněný
 * (ARES: název, adresa, výbor; havarijní čísla, úvodní aktualita), provozovatel ho do 1 pracovního dne doplní
 * v konzoli → Příprava webů (jednotky z katastru, stanovy, dokumenty ze starého webu) a pošle výboru odkaz
 * na první přihlášení. Když to do 2 pracovních dnů neudělá, odkaz odejde sám (prep_cron).
 * Dokumenty ze starého webu stahuje prep_crawl: jen veřejné servery, stránky jen z toho webu, limity počtu a velikosti.
 */

$GLOBALS['EXT_CRON'][] = 'prep_cron';

/** Lhůty v pracovních dnech: slib výboru a automatické odeslání odkazu. */
const PREP_DUE_DAYS = 1;
const PREP_DUE_DAYS_MIGRATION = 3;
const PREP_AUTO_DAYS = 2;
const PREP_AUTO_DAYS_MIGRATION = 4;
/** Limity stahování ze starého webu. */
const PREP_MAX_PAGES = 200;
const PREP_MAX_FILES = 60;
const PREP_MAX_FILE_BYTES = 10485760;   // 10 MB
const PREP_MAX_TOTAL_BYTES = 41943040;  // 40 MB (edice Zdarma má 50 MB úložiště)
const PREP_DOC_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods'];
/** Havarijní čísla, která dostane každý připravený web (výbor doplní vlastní servis). */
const PREP_EMERGENCY = [['Integrovaný záchranný systém', '112'], ['Hasiči', '150'], ['Záchranná služba', '155'], ['Policie', '158'], ['Únik plynu (pohotovost distributora)', '1239']];

function prep_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS site_preps (slug TEXT PRIMARY KEY, ico TEXT NOT NULL DEFAULT '', person TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', old_web TEXT NOT NULL DEFAULT '', requested_at TEXT NOT NULL, due_on TEXT NOT NULL,
            auto_on TEXT NOT NULL, sent_at TEXT NOT NULL DEFAULT '', sent_by TEXT NOT NULL DEFAULT '', crawl_state TEXT NOT NULL DEFAULT '',
            crawl_status TEXT NOT NULL DEFAULT '', docs_found INTEGER NOT NULL DEFAULT 0)");
        $done = true;
    }
}

// ---------- Pracovní dny ----------

/** Je den pracovní (ne sobota, neděle ani státní svátek ČR)? */
function prep_workday(string $date): bool
{
    $ts = strtotime($date);
    if ((int) date('N', $ts) >= 6) {
        return false;
    }
    $y = (int) date('Y', $ts);
    // Velikonoce (gregoriánský výpočet): Velký pátek a Velikonoční pondělí
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $easter = mktime(0, 0, 0, intdiv($h + $l - 7 * $m + 114, 31), (($h + $l - 7 * $m + 114) % 31) + 1, $y);
    $holidays = ['01-01', '05-01', '05-08', '07-05', '07-06', '09-28', '10-28', '11-17', '12-24', '12-25', '12-26',
        date('m-d', strtotime('-2 day', $easter)), date('m-d', strtotime('+1 day', $easter))];
    return !in_array(date('m-d', $ts), $holidays, true);
}

/** Datum o $n pracovních dnů později (počítá se od následujícího dne). */
function prep_workdays_add(string $from, int $n): string
{
    $d = date('Y-m-d', strtotime($from));
    while ($n > 0) {
        $d = date('Y-m-d', strtotime($d . ' +1 day'));
        if (prep_workday($d)) {
            $n--;
        }
    }
    return $d;
}

// ---------- Žádost z registrace ----------

/** Adresa starého webu z formuláře: doplní https://, jinak '' (neplatná). */
function prep_old_web_clean(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    $p = parse_url($url);
    $host = strtolower((string) ($p['host'] ?? ''));
    if ($p === false || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host) || isset($p['user']) || isset($p['pass']) || !in_array((int) ($p['port'] ?? 0), [0, 80, 443], true)) {
        return '';
    }
    return mb_substr($url, 0, 300);
}

/** Volná adresa webu pro připravovaný dům: z názvu, při obsazení s číslem. */
function prep_free_slug(string $name): string
{
    $base = substr(slugify($name), 0, 34) ?: 'svj';
    $base = rtrim($base, '-');
    for ($i = 1; $i < 100; $i++) {
        $slug = $i === 1 ? $base : $base . '-' . $i;
        if (slug_problem($slug) === null) {
            return $slug;
        }
    }
    return $base . '-' . bin2hex(random_bytes(2));
}

/**
 * Založí skrytý web, předvyplní ho a uloží žádost o přípravu. $s = údaje z prvního kroku registrace (name, address, ico, full, slug, officers),
 * $in = person, email, phone, old_web. Vrací slug. Kontroly (IČO, limity, souhlas) dělá volající.
 */
function prep_request(array $s, array $in, string $edition = ''): string
{
    prep_schema();
    $slug = ($s['slug'] ?? '') !== '' && slug_problem((string) $s['slug']) === null ? (string) $s['slug'] : prep_free_slug((string) $s['name']);
    $title = trim(preg_replace('/^(SVJ|Společenství vlastníků( jednotek)?)\s+/iu', '', $s['name'])) ?: $s['name'];
    tenant_create(['slug' => $slug, 'name' => $s['name'], 'title' => $title, 'full' => $s['full'] ?? '', 'address' => $s['address'] ?? '', 'billing' => 1,
        'terms_at' => date('Y-m-d H:i:s'), 'owner_name' => $in['person'], 'owner_email' => $in['email'], 'note' => 'registrace: připravíme web za Vás']);
    if ($edition !== '') {
        edition_trial_start(tenant_row($slug), $edition);
    }
    // Zakladatel: účet správce bez hesla, heslo si nastaví z odkazu, až bude web připravený.
    $position = '';
    foreach ($s['officers'] ?? [] as $o) {
        if (ares_name_key($o['name']) === ares_name_key($in['person'])) {
            $position = (string) $o['position'];
        }
    }
    tenant_pdo($slug)->prepare("INSERT INTO users (name, email, phone, role, kind, position, password_hash) VALUES (?,?,?,'admin','owner',?,?)")
        ->execute([$in['person'], $in['email'], $in['phone'] ?? '', $position, NO_PASSWORD]);
    tenant_set($slug, 'webmaster_email', $in['email']);
    tenant_set($slug, 'ico', $s['ico']);
    if (pset('mail_from') !== '') {
        tenant_set($slug, 'mail_from', pset('mail_from'));
    }
    // Dokud výbor nepřevezme web pozvánkou, návštěvníci vidí jen „Web se připravuje“ (verify_pending; pozvánka ho zruší).
    signup_verify_token($slug, $in['email']);
    prep_auto($slug, $s['officers'] ?? []);
    $migr = ($in['old_web'] ?? '') !== '';
    $now = date('Y-m-d H:i:s');
    pq('INSERT INTO site_preps (slug, ico, person, email, phone, old_web, requested_at, due_on, auto_on, crawl_status) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$slug, $s['ico'], $in['person'], $in['email'], $in['phone'] ?? '', $in['old_web'] ?? '', $now, prep_workdays_add($now, $migr ? PREP_DUE_DAYS_MIGRATION : PREP_DUE_DAYS),
            prep_workdays_add($now, $migr ? PREP_AUTO_DAYS_MIGRATION : PREP_AUTO_DAYS), $migr ? 'ceka' : '']);
    return $slug;
}

/** Automatická část přípravy: výbor z ARES na stránku Kontakty, havarijní čísla, úvodní aktualita. Opakované spuštění nic nezdvojí. */
function prep_auto(string $slug, array $officers): void
{
    $pdo = tenant_pdo($slug);
    $has = fn(string $grp) => (int) $pdo->query('SELECT COUNT(*) FROM contacts WHERE grp = ' . $pdo->quote($grp))->fetchColumn() > 0;
    $ins = $pdo->prepare("INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES (?,?,?,'','',?,?)");
    if (!$has('vybor')) {
        foreach (array_values($officers) as $i => $o) {
            $ins->execute(['vybor', mb_substr((string) ($o['function'] ?: $o['body']), 0, 80), (string) $o['name'], '', $i + 1]);
        }
    }
    if (!$has('havarie')) {
        foreach (PREP_EMERGENCY as $i => [$role, $phone]) {
            $pdo->prepare("INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES ('havarie',?,'',?,'','',?)")->execute([$role, $phone, $i + 1]);
        }
    }
    $name = (string) (tenant_row($slug)['name'] ?? '');
    $pdo->prepare("UPDATE posts SET body = ? WHERE title = 'Vítejte na novém webu' AND pinned = 1")->execute(['Vítejte na webu ' . $name . '. Výbor tu bude zveřejňovat oznámení, '
        . 'dokumenty a termíny shromáždění. Vlastníci se mohou přihlásit a hlasovat online, hlásit závady a od roku 2027 tu najdou i měsíční informace o spotřebě energií.']);
}

/** Čekající přípravy (nejstarší první) s doplněným stavem kontrolního seznamu. */
function prep_pending(): array
{
    prep_schema();
    $out = [];
    foreach (pq("SELECT p.*, t.name FROM site_preps p JOIN tenants t ON t.slug = p.slug WHERE p.sent_at = '' ORDER BY p.requested_at")->fetchAll() as $p) {
        $out[] = $p + prep_checklist($p['slug']);
    }
    return $out;
}

/** Kolik připrav čeká (pro číslo v menu konzole). */
function prep_pending_count(): int
{
    try {
        prep_schema();
        return (int) pq("SELECT COUNT(*) FROM site_preps WHERE sent_at = ''")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Stav webu pro kontrolní seznam: výbor v kontaktech, jednotky, stanovy, dokumenty ze starého webu. */
function prep_checklist(string $slug): array
{
    $pdo = tenant_pdo($slug);
    $n = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();
    // Výbor v Kontaktech: ruční kontakty z rejstříku, nebo účty s funkcí (ruční se po prvním otevření Kontaktů převedou k účtům).
    return ['c_vybor' => max($n("SELECT COUNT(*) FROM contacts WHERE grp = 'vybor'"), $n("SELECT COUNT(*) FROM users WHERE active = 1 AND position <> ''")), 'c_units' => $n('SELECT COUNT(*) FROM units'),
        'c_stanovy' => $n("SELECT COUNT(*) FROM documents WHERE filename IS NOT NULL AND (category = 'zakladni' OR lower(title) LIKE '%stanov%')"),
        'c_imported' => count(prep_imported($slug))];
}

/** Dokumenty stažené ze starého webu (id → název) – k roztřídění v přípravě. */
function prep_imported(string $slug): array
{
    $ids = array_map('intval', (array) json_decode((string) (tenant_settings($slug)['prep_imported'] ?? ''), true));
    if (!$ids) {
        return [];
    }
    $st = tenant_pdo($slug)->query('SELECT id, title, category, visibility, original_name FROM documents WHERE id IN (' . implode(',', $ids) . ') ORDER BY id');
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// ---------- Odeslání odkazu výboru ----------

/** Pošle zakladateli odkaz na první přihlášení (pozvánka na 14 dní). $auto = po lhůtě bez zásahu provozovatele. Vrací false, když už odešel. */
function prep_send(string $slug, string $by, bool $auto = false): bool
{
    prep_schema();
    $p = pq("SELECT * FROM site_preps WHERE slug = ? AND sent_at = ''", [$slug])->fetch();
    $t = tenant_row($slug);
    if (!$p || !$t) {
        return false;
    }
    $pdo = tenant_pdo($slug);
    $u = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin' AND active = 1");
    $u->execute([$p['email']]);
    $u = $u->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        return false;
    }
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('UPDATE users SET invite_hash = ?, invite_expires = ? WHERE id = ?')->execute([hash('sha256', $token), date('Y-m-d H:i:s', time() + 14 * 86400), $u['id']]);
    if ($u['password_hash'] !== NO_PASSWORD) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([NO_PASSWORD, $u['id']]);   // web převzal někdo jiný jen pozvánkou
    }
    pq('UPDATE site_preps SET sent_at = ?, sent_by = ? WHERE slug = ?', [date('Y-m-d H:i:s'), $auto ? 'automaticky' : $by, $slug]);
    $c = prep_checklist($slug);
    $done = array_filter([
        $c['c_vybor'] ? 'výbor podle veřejného rejstříku na stránce Kontakty' : '',
        $c['c_units'] ? $c['c_units'] . ' jednotek s vlastníky a podíly z katastru' : '',
        $c['c_stanovy'] ? 'stanovy v Dokumentech' : '',
        $c['c_imported'] ? $c['c_imported'] . ' dokumentů z Vašeho dosavadního webu (jsou jen pro přihlášené, zkontrolujte je)' : '',
        'havarijní čísla a úvodní aktualitu',
    ]);
    platform_mail($p['email'], 'Web ' . $t['name'] . ' je připravený', "Dobrý den,\n\nweb společenství " . $t['name'] . ' je připravený na adrese ' . rtrim(tenant_url($t), '/') . ".\n\n"
        . "Připravili jsme:\n- " . implode("\n- ", $done) . "\n\n"
        . ($c['c_units'] ? '' : "Jednotky si načtete v administraci v části Jednotky → Import z katastru (zabere asi 3 minuty).\n\n")
        . "Nastavte si heslo a přihlaste se (odkaz platí 14 dní):\n" . tenant_url($t, '/pozvanka/' . $token) . "\n\n"
        . 'Dokud se nepřihlásíte, návštěvníci uvidí jen „Web se připravuje“.' . (pset('contact_email') !== '' ? "\n\nS čímkoli Vám rádi pomůžeme: " . pset('contact_email') : ''));
    platform_log($auto ? 'Příprava webu: odkaz odeslán automaticky' : 'Příprava webu: odkaz odeslán', $slug . ' · ' . $by);
    return true;
}

/** Odkaz pro provozovatele: vstup do připravovaného webu i se zápisem (jen dokud příprava čeká; 2 minuty, jednorázově). */
function prep_entry_link(string $slug, string $by): ?string
{
    prep_schema();
    $t = tenant_row($slug);
    if (!$t || !pq("SELECT 1 FROM site_preps WHERE slug = ? AND sent_at = ''", [$slug])->fetchColumn()) {
        return null;
    }
    $uid = (int) tenant_pdo($slug)->query("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1")->fetchColumn();
    if ($uid === 0) {
        return null;
    }
    $token = bin2hex(random_bytes(32));
    tenant_set($slug, 'prep_login', json_encode(['hash' => hash('sha256', $token), 'expires' => time() + 120, 'uid' => $uid, 'by' => $by]));
    platform_log('Příprava webu: vstup provozovatele', $slug . ' · ' . $by);
    return tenant_url($t, '/priprava-vstup/' . $token);
}

/** Na webu domu: platí příprava ještě (odkaz výboru zatím neodešel)? Po odeslání se vstup pro přípravu uzavře. */
function prep_open(string $slug): bool
{
    try {
        prep_schema();
        return (bool) pq("SELECT 1 FROM site_preps WHERE slug = ? AND sent_at = ''", [$slug])->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// ---------- Dokumenty ze starého webu ----------

/** Je adresa hostitele veřejná? Vrací IPv4 adresu pro připojení, nebo null (soukromé, místní a vyhrazené sítě se nestahují). */
function prep_public_ip(string $host): ?string
{
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;   // jediná neveřejná adresa stačí k odmítnutí (DNS by mohlo střídat)
        }
    }
    return $ips[0] ?? null;
}

/**
 * Stáhne jednu adresu: jen http(s) na portech 80/443, jen veřejné servery (připojení na ověřenou adresu), přesměrování ověří znovu.
 * Vrací ['url', 'type', 'body'], nebo null. Testy podstrčí vlastní funkci v $GLOBALS['PREP_FETCH'] (nic nesmí volat síť).
 */
function prep_fetch(string $url, int $maxBytes): ?array
{
    if (isset($GLOBALS['PREP_FETCH'])) {
        return ($GLOBALS['PREP_FETCH'])($url, $maxBytes);
    }
    for ($hop = 0; $hop < 4; $hop++) {
        $p = parse_url($url);
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $host = strtolower((string) ($p['host'] ?? ''));
        $port = (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || !in_array($port, [80, 443], true) || isset($p['user'])) {
            return null;
        }
        $ip = prep_public_ip($host);
        if ($ip === null) {
            return null;
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; prevod-webu-SVJ)',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, $maxBytes) {
                $body .= $chunk;
                return strlen($body) > $maxBytes ? 0 : strlen($chunk);   // příliš velký soubor: přerušit
            }]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $next !== '') {
            $url = $next;
            continue;
        }
        return $ok !== false && $code === 200 ? ['url' => $url, 'type' => $type, 'body' => $body] : null;
    }
    return null;
}

/** Absolutní adresa odkazu vůči stránce (bez kotvy); jiné než http(s) odkazy vrací ''. */
function prep_resolve(string $base, string $href): string
{
    $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
    $href = preg_replace('/#.*$/', '', $href);
    if ($href === '' || preg_match('~^(mailto|tel|javascript|data):~i', $href)) {
        return '';
    }
    if (preg_match('~^https?://~i', $href)) {
        return $href;
    }
    $b = parse_url($base);
    $root = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($href, '//')) {
        return ($b['scheme'] ?? 'https') . ':' . $href;
    }
    if (str_starts_with($href, '/')) {
        $path = $href;
    } else {
        $dir = preg_replace('~/[^/]*$~', '/', (string) ($b['path'] ?? '/'));
        $path = ($dir === '' ? '/' : $dir) . $href;
    }
    $q = '';
    if (($pos = strpos($path, '?')) !== false) {
        [$path, $q] = [substr($path, 0, $pos), substr($path, $pos)];
    }
    $parts = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '..') {
            array_pop($parts);
        } elseif ($seg !== '.') {
            $parts[] = $seg;
        }
    }
    return $root . '/' . ltrim(implode('/', $parts), '/') . $q;
}

/** Stejný web (www. se nepočítá)? */
function prep_same_site(string $a, string $b): bool
{
    $h = fn(string $u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
    return $h($a) !== '' && $h($a) === $h($b);
}

/** Odkazy na stránce: [[adresa, text odkazu], …]. */
function prep_links(string $html, string $base): array
{
    $out = [];
    if (!preg_match_all('~<a\b[^>]*\bhref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))[^>]*>(.*?)</a>~is', $html, $m, PREG_SET_ORDER)) {
        return [];
    }
    foreach ($m as $a) {
        $url = prep_resolve($base, $a[2] !== '' ? $a[2] : ($a[3] !== '' ? $a[3] : ($a[4] ?? '')));
        if ($url !== '') {
            $out[] = [$url, trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($a[5]), ENT_QUOTES | ENT_HTML5)))];
        }
    }
    return $out;
}

/** Kategorie dokumentu podle názvu (výbor ji při kontrole může změnit). */
function prep_guess_category(string $title): string
{
    $t = mb_strtolower(strip_accents($title));
    foreach (['zakladni' => ['stanov', 'smlouv', 'prohlaseni vlastnika'], 'pozvanky' => ['pozvank'], 'zapisy' => ['zapis', 'usneseni'],
        'uzaverky' => ['zaverk', 'rozvah', 'vysledovk', 'rozpocet', 'vyuctovani'], 'technicke' => ['reviz', 'penb', 'prukaz energet', 'projekt'],
        'formulare' => ['formular', 'zadost', 'prihlask', 'plna moc'], 'nabidky' => ['nabidk', 'poptavk']] as $cat => $words) {
        foreach ($words as $w) {
            if (str_contains($t, $w)) {
                return $cat;
            }
        }
    }
    return 'oznameni';
}

/**
 * Projde starý web a stáhne dokumenty (PDF, Word, Excel, OpenOffice) do webu domu jako „jen pro přihlášené“.
 * Pokračuje tam, kde minule skončil (stav v site_preps.crawl_state); $seconds = časový limit jednoho běhu.
 * Vrací stav: 'hotovo', 'pokracuje', 'chyba', nebo '' (není co dělat).
 */
function prep_crawl(string $slug, int $seconds = 60): string
{
    prep_schema();
    $p = pq('SELECT * FROM site_preps WHERE slug = ?', [$slug])->fetch();
    if (!$p || $p['old_web'] === '' || in_array($p['crawl_status'], ['', 'hotovo', 'chyba'], true)) {
        return '';
    }
    $start = time();
    $st = (array) json_decode((string) $p['crawl_state'], true) + ['q' => [$p['old_web']], 'seen' => [], 'pages' => 0, 'files' => 0, 'bytes' => 0, 'failed' => 0];
    $pdo = tenant_pdo($slug);
    $dir = tenant_storage($slug) . '/uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $imported = array_map('intval', (array) json_decode((string) (tenant_settings($slug)['prep_imported'] ?? ''), true));
    $seen = array_flip($st['seen']);
    $files = [];   // dokumenty nalezené v tomto běhu: adresa → text odkazu
    while ($st['q'] && $st['pages'] < PREP_MAX_PAGES && time() - $start < $seconds) {
        $url = array_shift($st['q']);
        $r = prep_fetch($url, 3145728);
        $st['pages']++;
        if ($r === null || !str_contains($r['type'], 'html')) {
            if ($st['pages'] === 1) {
                pq("UPDATE site_preps SET crawl_status = 'chyba', crawl_state = '' WHERE slug = ?", [$slug]);
                return 'chyba';   // úvodní stránka starého webu nejde načíst
            }
            continue;
        }
        foreach (prep_links($r['body'], $r['url']) as [$link, $text]) {
            $key = md5(preg_replace('~^https?://(www\.)?~i', '', $link));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = 1;
            $ext = strtolower(pathinfo((string) parse_url($link, PHP_URL_PATH), PATHINFO_EXTENSION));
            if (in_array($ext, PREP_DOC_EXT, true)) {
                $files[$link] = $text;
            } elseif (prep_same_site($link, $p['old_web']) && ($ext === '' || in_array($ext, ['html', 'htm', 'php', 'asp', 'aspx'], true)) && count($st['q']) < 500) {
                $st['q'][] = $link;
            }
        }
        foreach ($files as $link => $text) {
            if ($st['files'] >= PREP_MAX_FILES || $st['bytes'] >= PREP_MAX_TOTAL_BYTES || time() - $start >= $seconds) {
                break;
            }
            unset($files[$link]);
            $f = prep_fetch($link, PREP_MAX_FILE_BYTES);
            $ext = strtolower(pathinfo((string) parse_url($link, PHP_URL_PATH), PATHINFO_EXTENSION));
            $orig = basename(rawurldecode((string) parse_url($link, PHP_URL_PATH)));
            $name = bin2hex(random_bytes(16)) . '.' . $ext;
            if ($f === null || $f['body'] === '' || @file_put_contents($dir . '/' . $name, $f['body']) === false) {
                $st['failed']++;
                continue;
            }
            if (!upload_mime_ok($ext, $dir . '/' . $name)) {
                @unlink($dir . '/' . $name);   // obsah neodpovídá příponě (např. stránka s chybou místo PDF)
                $st['failed']++;
                continue;
            }
            $title = mb_substr($text !== '' && mb_strlen($text) >= 3 ? $text : pathinfo($orig, PATHINFO_FILENAME), 0, 150);
            $pdo->prepare("INSERT INTO documents (title, category, visibility, filename, original_name, size, doc_date) VALUES (?,?,'residents',?,?,?,?)")
                ->execute([$title, prep_guess_category($title . ' ' . $orig), $name, mb_substr($orig, 0, 200), strlen($f['body']), date('Y-m-d')]);
            $imported[] = (int) $pdo->lastInsertId();
            $st['files']++;
            $st['bytes'] += strlen($f['body']);
        }
    }
    $st['seen'] = array_keys($seen);
    tenant_set($slug, 'prep_imported', json_encode($imported));
    $finished = !$st['q'] || $st['pages'] >= PREP_MAX_PAGES || $st['files'] >= PREP_MAX_FILES || $st['bytes'] >= PREP_MAX_TOTAL_BYTES;
    // Dokumenty nalezené na poslední stránce, na které už nezbyl čas: stránka se projde znovu příště.
    if ($files && !$finished) {
        $st['pages']--;
        array_unshift($st['q'], $url);
        foreach (array_keys($files) as $link) {
            unset($seen[md5(preg_replace('~^https?://(www\.)?~i', '', $link))]);
        }
        $st['seen'] = array_keys($seen);
    }
    pq('UPDATE site_preps SET crawl_state = ?, crawl_status = ?, docs_found = ? WHERE slug = ?',
        [$finished ? '' : json_encode($st), $finished ? 'hotovo' : 'pokracuje', count($imported), $slug]);
    return $finished ? 'hotovo' : 'pokracuje';
}

// ---------- Plánovač ----------

/** Noční běh: dokončit stahování ze starých webů a po lhůtě poslat odkaz výborům, na které se nedostalo. */
function prep_cron(): string
{
    if (!platform_enabled()) {
        return '';
    }
    prep_schema();
    $crawled = $sent = 0;
    $start = time();
    foreach (pq("SELECT slug FROM site_preps WHERE sent_at = '' AND crawl_status IN ('ceka','pokracuje') ORDER BY requested_at")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (time() - $start > 60) {
            break;
        }
        try {
            prep_crawl($slug, 60 - (time() - $start));
            $crawled++;
        } catch (Throwable $e) {
            error_log('SVJ web, příprava webu: ' . $e->getMessage());
        }
    }
    foreach (pq("SELECT slug FROM site_preps WHERE sent_at = '' AND auto_on <= ?", [date('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        try {
            $sent += prep_send($slug, 'automaticky', true) ? 1 : 0;
        } catch (Throwable $e) {
            error_log('SVJ web, příprava webu: ' . $e->getMessage());
        }
    }
    return $crawled || $sent ? "Příprava webů: stahování $crawled, odkaz odeslán automaticky $sent\n" : '';
}
