<?php
declare(strict_types=1);

/*
 * Návštěvnost veřejného webu služby (úvodní stránka, ceník, kampaně…) pro konzoli provozovatele (/sprava/navstevnost).
 * Bez cookies a bez uložených IP adres: součty za den, stránku a zdroj (doména, odkud návštěvník přišel, nebo ?utm_source).
 * Roboti, náhledy odkazů, přednačítání a přihlášený provozovatel se nepočítají. Záznamy starší než 400 dní se mažou.
 *
 * Stránku nezapočítá server při vykreslení, ale až prohlížeč, když ji člověk opravdu vidí (visit_attrs → assets/app.js → POST
 * /navsteva, visit_beacon). Dřív se počítali i roboti a naši agenti, kteří se hlásí jako běžný prohlížeč. Skript se nehlásí
 * v prohlížeči ovládaném programem (navigator.webdriver) a čeká na sekundu zobrazení nebo první dotek. Nic neukládá a cookies
 * neposílá. Od kterého dne jsou čísla bez robotů, říká visit_clean_since().
 *
 * Od 12/2026 navíc jednodenní anonymní návštěvník (site_visitors): otisk = HMAC z IP adresy a prohlížeče s náhodnou solí,
 * která se každý den vymění a stará se přepíše (visit_salt). Otisk tedy nejde převést zpět na adresu ani spojit dva dny.
 * Ukládá se zdroj, první a poslední stránka, krátká cesta webem a jak daleko člověk došel v registraci; po 90 dnech se maže.
 * Když ten den založí web, poznamená se k němu zdroj (tenants.signup_source) – tak se pozná, odkud přicházejí noví zákazníci.
 * Označené odkazy (campaign_links): provozovatel si v konzoli vytvoří odkaz ?utm_source=KÓD pro leták, e-mail nebo partnera.
 */

const VISIT_KEEP_DAYS = 400;
/** Období ve Statistikách konzole (návštěvnost i zájem o funkce): dní => popisek; 0 = vše. */
const STATS_PERIODS = [7 => '7 dní', 30 => '30 dní', 90 => '90 dní', 365 => 'rok', 0 => 'vše'];
const VISIT_BOTS = '~bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|headless|lighthouse|python|curl|wget|httpclient|monitor|uptime|scan|fetch|java/|go-http|okhttp|axios~i';

function visits_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec('CREATE TABLE IF NOT EXISTS site_visits (day TEXT NOT NULL, path TEXT NOT NULL, source TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, path, source))');
        $done = true;
    }
}

/** Zdroj návštěvy: utm_source, cizí doména z Refereru (bez www.), „web“ = proklik z vlastních stránek, „přímo“ = bez odkazu. */
function visit_source(string $referer, string $ownHost, array $query = []): string
{
    $utm = strtolower(trim((string) ($query['utm_source'] ?? '')));
    if ($utm !== '' && preg_match('~^[a-z0-9._-]{1,40}$~', $utm)) {
        return $utm;
    }
    $host = strtolower((string) parse_url($referer, PHP_URL_HOST));
    if ($host === '') {
        return 'přímo';
    }
    $host = preg_replace('~^(www\.|m\.)~', '', $host);
    $own = preg_replace('~^www\.~', '', strtolower($ownHost));
    if ($host === $own || str_ends_with($host, '.' . $own)) {
        return 'web';
    }
    return mb_substr($host, 0, 60);
}

/** Má se návštěva počítat? (jen GET stránky, ne roboti, přednačítání ani provozovatel) */
function visit_countable(string $method, string $path, string $ua, array $server = [], array $session = []): bool
{
    if ($method !== 'GET' || $ua === '' || preg_match(VISIT_BOTS, $ua)) {
        return false;
    }
    if (strtolower((string) ($server['HTTP_PURPOSE'] ?? $server['HTTP_SEC_PURPOSE'] ?? '')) !== '' || !empty($session['sid'])) {
        return false;
    }
    return (bool) preg_match('~^/[a-z0-9/-]{0,80}$~', $path) && !preg_match('~\.(ico|txt|xml|png|jpe?g|webp|svg|css|js)$|^/(kdo-za-tim-stoji/foto|registrace/(?!spravce$))~', $path);
}

function visit_record(string $path, string $source, ?string $day = null): void
{
    visits_schema();
    $day ??= date('Y-m-d');
    pq('INSERT INTO site_visits (day, path, source, n) VALUES (?,?,?,1) ON CONFLICT (day, path, source) DO UPDATE SET n = n + 1', [$day, $path, $source]);
    if (random_int(1, 500) === 1) {
        pq('DELETE FROM site_visits WHERE day < ?', [date('Y-m-d', strtotime('-' . VISIT_KEEP_DAYS . ' day'))]);
    }
}

/** Podpis stránky pro hlášení návštěvy: započítat jde jen stránka, kterou web opravdu vykreslil (ne libovolný text). */
function visit_sign(string $path): string
{
    $key = pset('visit_key');
    if (strlen($key) !== 64) {
        $key = bin2hex(random_bytes(32));
        pset_save('visit_key', $key);
    }
    return substr(hash_hmac('sha256', $path, $key), 0, 24);
}

/** Atributy <body> stránky webu služby, podle kterých prohlížeč návštěvu ohlásí; '' = stránka se nepočítá. */
function visit_attrs(string $method, string $path, int $status = 200): string
{
    if ($status !== 200 || !visit_countable($method, $path, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $_SERVER, $_SESSION ?? [])) {
        return '';
    }
    return ' data-visit="' . e(url('/navsteva')) . '" data-visit-page="' . e($path) . '" data-visit-sign="' . visit_sign($path) . '"';
}

/**
 * Hlášení z prohlížeče (POST /navsteva, index.php – bez relace a cookies): p = stránka, s = podpis, r = odkud člověk přišel,
 * u = utm_source. Vrací, zda se návštěva započítala.
 */
function visit_beacon(array $post): bool
{
    $in = fn(string $k, int $max) => is_string($post[$k] ?? null) ? mb_substr($post[$k], 0, $max) : '';
    $path = $in('p', 100);
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!visit_countable('GET', $path, $ua) || !hash_equals(visit_sign($path), $in('s', 64))) {
        return false;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $referer = $in('r', 500);
    $source = visit_source($referer, $host, ['utm_source' => $in('u', 60)]);
    if ((in_array($source, ['web', 'přímo'], true) || str_contains($source, '.')) && visit_house_referer($referer, $host)) {
        $source = VISIT_HOUSE_SOURCE;
    }
    if (pset('visit_clean_from') === '') {
        pset_save('visit_clean_from', date('Y-m-d', strtotime('+1 day')));   // dnešek ještě obsahuje i čísla počítaná po staru
    }
    visit_record($path, $source);
    visitor_record(visit_vid(client_ip(), $ua), $path, $source);
    if ($path === '/registrace') {
        signup_stat('k1:otevreni');
    }
    return true;
}

/** První celý den, od kterého se počítají jen lidé (bez robotů a našich agentů); '' = takový den ještě nezačal. */
function visit_clean_since(): string
{
    $d = pset('visit_clean_from');
    return $d !== '' && $d <= date('Y-m-d') ? $d : '';
}

/** Začátek období statistik: starší dny s roboty se do trychtýře nepočítají, jakmile máme čistá čísla. */
function visits_from(int $days): string
{
    return max($days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00', visit_clean_since());
}

/** Přehled za posledních $days dní: po dnech, stránkách a zdrojích (bez prokliků v rámci webu). */
function visits_summary(int $days = 30): array
{
    visits_schema();
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
    $q = fn(string $sql) => pq($sql, [$from])->fetchAll(PDO::FETCH_ASSOC);
    return [
        'from' => $from,
        'clean_since' => visit_clean_since(),   // starší dny obsahují i roboty a naše agenty
        'total' => (int) pq('SELECT COALESCE(SUM(n), 0) FROM site_visits WHERE day >= ?', [$from])->fetchColumn(),
        'entries' => (int) pq("SELECT COALESCE(SUM(n), 0) FROM site_visits WHERE day >= ? AND source <> 'web'", [$from])->fetchColumn(),
        'days' => $q("SELECT day, SUM(n) AS n, SUM(CASE WHEN source <> 'web' THEN n ELSE 0 END) AS entries FROM site_visits WHERE day >= ? GROUP BY day ORDER BY day DESC"),
        'pages' => $q('SELECT path, SUM(n) AS n FROM site_visits WHERE day >= ? GROUP BY path ORDER BY n DESC, path LIMIT 30'),
        'sources' => $q("SELECT source, SUM(n) AS n, MAX(day) AS last FROM site_visits WHERE day >= ? AND source <> 'web' GROUP BY source ORDER BY n DESC, source LIMIT 30"),
        'landings' => $q("SELECT source, path, SUM(n) AS n FROM site_visits WHERE day >= ? AND source NOT IN ('web', 'přímo') GROUP BY source, path ORDER BY n DESC LIMIT 30"),
    ];
}

/** Od kdy se počítá krok Účet správce (nasazení 9. 12. 2026); dřív se krok registrace nezapisoval. */
const VISIT_FUNNEL_SINCE = '2026-12-09';

/**
 * Kde lidé odpadají: příchody na web → začali registraci (/registrace) → vyplnili společenství (/registrace/spravce)
 * → web vznikl (nové weby mimo ukázkové a založené partnerem). Ke každému kroku podíl z předchozího a kolik lidí odpadlo;
 * 'leak' = index kroku, kde odpadá nejvíc lidí. Jsou to zobrazení stránek, ne jednotliví lidé (bez cookies je nejde spojit).
 */
function visits_funnel(int $days = 30): array
{
    visits_schema();
    $from = visits_from($days);
    $sum = fn(string $where, array $args) => (int) pq("SELECT COALESCE(SUM(n), 0) FROM site_visits WHERE day >= ? AND $where", array_merge([$from], $args))->fetchColumn();
    try {
        $created = (int) pq("SELECT COUNT(*) FROM tenants WHERE demo = 0 AND partner_id = 0 AND substr(created_at, 1, 10) >= ?", [$from])->fetchColumn();
    } catch (Throwable $e) {
        $created = (int) pq("SELECT COUNT(*) FROM tenants WHERE demo = 0 AND substr(created_at, 1, 10) >= ?", [$from])->fetchColumn();
    }
    $steps = [
        ['label' => 'Přišli na web', 'hint' => 'první stránka návštěvy', 'n' => $sum("source <> 'web'", [])],
        ['label' => 'Začali registraci', 'hint' => 'otevřeli /registrace', 'n' => $sum('path = ?', ['/registrace'])],
        ['label' => 'Vyplnili společenství', 'hint' => 'došli na krok Účet správce', 'n' => $sum('path = ?', ['/registrace/spravce'])],
        ['label' => 'Web vznikl', 'hint' => 'nové weby bez ukázkových a partnerských', 'n' => $created],
    ];
    $leak = null;
    $worst = -1;
    foreach ($steps as $i => &$s) {
        $prev = $i ? $steps[$i - 1]['n'] : 0;
        $s['pct'] = $i && $prev > 0 ? round(min($s['n'], $prev) / $prev * 100, 1) : null;
        $s['lost'] = $i ? max(0, $prev - $s['n']) : 0;
        if ($i && $prev > 0 && $s['lost'] > $worst) {
            $worst = $s['lost'];
            $leak = $i;
        }
    }
    unset($s);
    return ['steps' => $steps, 'leak' => $worst > 0 ? $leak : null, 'partial' => $from < VISIT_FUNNEL_SINCE];
}

/** Marketingový trychtýř (12/2026): fáze v řeči obchodu, co znamenají lidsky a kolik z nich zůstalo. */
const MARKETING_STAGES = [
    ['Návštěvníci', 'přišli na web služby'],
    ['Zájem', 'otevřeli registraci'],
    ['Rozhodnutí', 'vyplnili své společenství'],
    ['Nový web', 'založili web domu'],
    ['Zkouška', 'zkoušejí placenou edici'],
    ['Zákazníci', 'platí předplatné'],
];

/**
 * Statistiky jako marketingový trychtýř: čtyři kroky z návštěvnosti (visits_funnel) za období a dva stavy „právě teď“
 * (weby na zkoušku a platící). U každé fáze: n, šířka pruhu (% první fáze, nejméně 6), kolik to je ze 100 návštěv
 * a kolik procent předchozí fáze. $now = ['trial' => n, 'paid' => n]; bez něj se spočítá z předplatného webů.
 */
function marketing_funnel(int $days = 30, ?array $now = null): array
{
    $f = visits_funnel($days);
    // Od nasazení jednodenního návštěvníka počítají první tři fáze lidi, ne zobrazení (a nový web za stejné dny).
    $people = visitors_funnel_counts($days);
    if ($people !== null) {
        foreach ([0, 1, 2, 3] as $k) {
            $f['steps'][$k]['n'] = $people[$k];
        }
        $f['leak'] = null;
        $worst = 0;
        foreach ([1, 2, 3] as $k) {
            $lost = $people[$k - 1] - $people[$k];
            if ($people[$k - 1] > 0 && $lost > $worst) {
                $worst = $lost;
                $f['leak'] = $k;
            }
        }
    }
    if ($now === null) {
        $now = ['trial' => 0, 'paid' => 0];
        foreach (pq('SELECT * FROM tenants WHERE demo = 0 AND active = 1')->fetchAll() as $t) {
            $mode = function_exists('billing_state') ? billing_state($t)['mode'] : '';
            if ($mode === 'trial' || $mode === 'paid') {
                $now[$mode]++;
            }
        }
    }
    $ns = array_merge(array_map(fn($s) => (int) $s['n'], $f['steps']), [(int) $now['trial'], (int) $now['paid']]);
    $first = max(1, $ns[0]);
    $stages = [];
    foreach (MARKETING_STAGES as $i => [$name, $what]) {
        $prev = $i ? $ns[$i - 1] : 0;
        $period = $i < 4;
        $stages[] = [
            'name' => $name, 'what' => $what, 'n' => $ns[$i], 'period' => $period,
            'width' => $ns[0] > 0 ? max(6.0, min(100.0, round($ns[$i] / $first * 100, 1))) : 6.0,
            // Ze 100 návštěv a podíl z předchozí fáze jen u kroků za stejné období; stavy „právě teď“ se s obdobím nesrovnávají.
            'per100' => $period && $i && $ns[0] > 0 ? round(min($ns[$i], $ns[0]) / $ns[0] * 100, 1) : null,
            'of_prev' => $period && $i && $prev > 0 ? round(min($ns[$i], $prev) / $prev * 100, 1) : null,
            'lost' => $period && $i ? max(0, $prev - $ns[$i]) : 0,
            'leak' => $period && $f['leak'] === $i,
        ];
    }
    $verdict = [];
    if ($ns[0] > 0) {
        $num = fn(float $x) => str_replace('.', ',', (string) $x);
        $verdict[] = ($people !== null ? 'Ze 100 lidí, kteří přišli na web, jich registraci otevře ' : 'Ze 100 návštěv webu jich registraci otevře ') . $num($stages[1]['per100']) . ' a web domu vznikne u ' . $num($stages[3]['per100']) . '.';
        if ($f['leak'] !== null) {
            $verdict[] = 'Nejvíc lidí ztrácíme mezi fázemi ' . $stages[$f['leak'] - 1]['name'] . ' a ' . $stages[$f['leak']]['name'] . ': z ' . $ns[$f['leak'] - 1] . ' jich pokračovalo ' . $ns[$f['leak']] . '.';
        }
    }
    $verdict[] = $ns[5] > 0 ? 'Právě teď platí ' . $ns[5] . ' ' . ($ns[5] === 1 ? 'web' : ($ns[5] < 5 ? 'weby' : 'webů')) . ' a ' . $ns[4] . ' je na zkoušku.'
        : 'Platícího zákazníka zatím nemáme' . ($ns[4] > 0 ? '; na zkoušku ' . ($ns[4] === 1 ? 'je 1 web' : ($ns[4] < 5 ? 'jsou ' . $ns[4] . ' weby' : 'je ' . $ns[4] . ' webů')) . '.' : '.');
    $firstDay = $people !== null ? visitors_first_day() : '';
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
    return ['stages' => $stages, 'verdict' => $verdict, 'small' => $ns[0] < 100, 'partial' => $f['partial'], 'people' => $people !== null,
        'since' => $firstDay !== '' && $from < $firstDay ? $firstDay : ''];
}

/* ---------- Jednodenní anonymní návštěvník a označené odkazy ---------- */

const VISITOR_KEEP_DAYS = 90;
/** Kolik stránek cesty webem si u návštěvníka pamatujeme (dál se jen počítají). */
const VISITOR_TRAIL_MAX = 12;
/** Kroky registrace: 1 = otevřel registraci, 2 = vyplnil společenství, 3 = web vznikl. */
const VISITOR_STEPS = ['/registrace' => 1, '/registrace/spravce' => 2];
/** Kam může označený odkaz vést (stránka webu služby => popisek). */
const CAMPAIGN_TARGETS = ['/' => 'Úvodní stránka', '/cenik' => 'Ceník', '/funkce' => 'Funkce', '/mesicni-informace-o-spotrebe' => 'Měsíční informace o spotřebě', '/cena-servisu-vytahu' => 'Kalkulačka ceny servisu výtahu',
    '/povinnosti-vyboru' => 'Povinnosti a lhůty výboru', '/umela-inteligence' => 'Umělá inteligence', '/pro-spravce' => 'Pro správcovské firmy',
    '/honebni-spolecenstva' => 'Honební společenstva', '/zahradkarske-osady' => 'Zahrádkářské osady', '/spolky' => 'Spolky',
    '/pruvodce' => 'Průvodce pro výbory', '/vzory' => 'Vzory dokumentů', '/jak-zacit' => 'Jak začít', '/registrace' => 'Rovnou registrace'];

function visitors_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS site_visitors (day TEXT NOT NULL, vid TEXT NOT NULL, source TEXT NOT NULL, landing TEXT NOT NULL,
            pages INTEGER NOT NULL DEFAULT 1, last_path TEXT NOT NULL DEFAULT '', trail TEXT NOT NULL DEFAULT '', step INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, vid));
            CREATE TABLE IF NOT EXISTS campaign_links (code TEXT PRIMARY KEY, label TEXT NOT NULL, target TEXT NOT NULL, created_at TEXT NOT NULL)");
        $done = true;
    }
}

/**
 * Náhodná sůl pro daný den. Při prvním požadavku nového dne se vygeneruje nová a přepíše starou – včerejší otisky
 * se tím nedají znovu spočítat ani spojit s dnešními. Uchovává se jen v databázi platformy.
 */
function visit_salt(?string $day = null): string
{
    $day ??= date('Y-m-d');
    [$d, $salt] = array_pad(explode(':', pset('visit_salt'), 2), 2, '');
    if ($d === $day && strlen($salt) === 64) {
        return $salt;
    }
    $salt = bin2hex(random_bytes(32));
    pset_save('visit_salt', $day . ':' . $salt);
    return $salt;
}

/** Otisk návštěvníka pro dnešek (16 znaků). IP adresa se nikam neukládá, jen vstoupí do výpočtu. */
function visit_vid(string $ip, string $ua, ?string $day = null): string
{
    return substr(hash_hmac('sha256', $ip . '|' . $ua, visit_salt($day)), 0, 16);
}

/**
 * Zapíše zobrazení stránky k dnešnímu návštěvníkovi: počet stránek, poslední stránka, krátká cesta webem a krok registrace.
 * Zdroj a první stránka platí z prvního příchodu dne; přijde-li později z odkazu (cizí web nebo utm), zdroj se upřesní.
 */
function visitor_record(string $vid, string $path, string $source, ?string $day = null): void
{
    visitors_schema();
    $day ??= date('Y-m-d');
    $step = VISITOR_STEPS[$path] ?? 0;
    $row = pq('SELECT * FROM site_visitors WHERE day = ? AND vid = ?', [$day, $vid])->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        pq('INSERT INTO site_visitors (day, vid, source, landing, pages, last_path, trail, step) VALUES (?,?,?,?,1,?,?,?)', [$day, $vid, $source, $path, $path, $path, $step]);
    } else {
        $trail = explode(' ', (string) $row['trail']);
        if (end($trail) !== $path && count($trail) < VISITOR_TRAIL_MAX) {
            $trail[] = $path;
        }
        $better = in_array($row['source'], ['web', 'přímo'], true) && !in_array($source, ['web', 'přímo'], true);
        pq('UPDATE site_visitors SET pages = pages + 1, last_path = ?, trail = ?, step = ?, source = ?, landing = ? WHERE day = ? AND vid = ?',
            [$path, implode(' ', $trail), max((int) $row['step'], $step), $better ? $source : $row['source'], $better ? $path : $row['landing'], $day, $vid]);
    }
    if (random_int(1, 500) === 1) {
        pq('DELETE FROM site_visitors WHERE day < ?', [date('Y-m-d', strtotime('-' . VISITOR_KEEP_DAYS . ' day'))]);
    }
}

/**
 * Po založení webu (nebo žádosti „Připravíme web za Vás“): dnešní návštěvník z téhož prohlížeče došel na konec registrace
 * a k webu se poznamená, odkud ten den přišel. Když ho nenajdeme (jiný den, jiné zařízení), zdroj zůstane prázdný.
 */
function visitor_signup(string $slug, ?string $vid = null, ?string $day = null): void
{
    visitors_schema();
    $day ??= date('Y-m-d');
    $vid ??= visit_vid(client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $day);
    $row = pq('SELECT source, landing FROM site_visitors WHERE day = ? AND vid = ?', [$day, $vid])->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return;
    }
    pq('UPDATE site_visitors SET step = 3 WHERE day = ? AND vid = ?', [$day, $vid]);
    pq('UPDATE tenants SET signup_source = ?, signup_landing = ? WHERE slug = ?', [$row['source'], $row['landing'], $slug]);
}

/** První den, za který máme lidi (nasazení 12/2026); dřívější dny mají jen součty zobrazení. '' = zatím žádný. */
function visitors_first_day(): string
{
    visitors_schema();
    return (string) pq('SELECT MIN(day) FROM site_visitors')->fetchColumn();
}

/** Od kterého dne období počítat lidi (období před nasazením jednodenního návštěvníka se zkrátí). */
function visitors_from(int $days): string
{
    $from = visits_from($days);
    return max($from, visitors_first_day());
}

/** Trychtýř v lidech: [přišli, otevřeli registraci, vyplnili společenství, web vznikl]; null = za období žádní lidé (starší data). */
function visitors_funnel_counts(int $days): ?array
{
    visitors_schema();
    $from = visitors_from($days);
    $r = pq('SELECT COUNT(*) AS n, SUM(step >= 1) AS reg, SUM(step >= 2) AS form FROM site_visitors WHERE day >= ?', [$from])->fetch(PDO::FETCH_ASSOC);
    if (!(int) $r['n']) {
        return null;
    }
    try {
        $created = (int) pq("SELECT COUNT(*) FROM tenants WHERE demo = 0 AND partner_id = 0 AND substr(created_at, 1, 10) >= ?", [$from])->fetchColumn();
    } catch (Throwable $e) {
        $created = (int) pq("SELECT COUNT(*) FROM tenants WHERE demo = 0 AND substr(created_at, 1, 10) >= ?", [$from])->fetchColumn();
    }
    return [(int) $r['n'], (int) $r['reg'], (int) $r['form'], $created];
}

/**
 * Lidé za období: kolik jich přišlo, kolik stránek si prohlédli, kolik odešlo po první stránce; po zdrojích s tím,
 * jak daleko došli; kde odcházejí ti, kdo registraci neotevřeli; a nejčastější cesty webem k registraci.
 */
function visitors_summary(int $days = 30): array
{
    visitors_schema();
    $from = visitors_from($days);
    $one = pq('SELECT COUNT(*) AS n, COALESCE(AVG(pages), 0) AS pages, SUM(pages = 1) AS bounce FROM site_visitors WHERE day >= ?', [$from])->fetch(PDO::FETCH_ASSOC);
    $sources = pq("SELECT source, COUNT(*) AS n, ROUND(AVG(pages), 1) AS pages, SUM(step >= 1) AS reg, SUM(step >= 2) AS form, SUM(step >= 3) AS web
        FROM site_visitors WHERE day >= ? AND source <> 'web' GROUP BY source ORDER BY n DESC, source LIMIT 30", [$from])->fetchAll(PDO::FETCH_ASSOC);
    $exits = pq('SELECT last_path AS path, COUNT(*) AS n FROM site_visitors WHERE day >= ? AND step = 0 GROUP BY last_path ORDER BY n DESC, last_path LIMIT 12', [$from])->fetchAll(PDO::FETCH_ASSOC);
    $paths = [];
    foreach (pq('SELECT trail FROM site_visitors WHERE day >= ? AND step >= 1', [$from])->fetchAll(PDO::FETCH_COLUMN) as $trail) {
        $steps = [];
        foreach (explode(' ', (string) $trail) as $p) {
            $steps[] = $p;
            if ($p === '/registrace') {
                break;
            }
        }
        $key = implode(' → ', $steps);
        $paths[$key] = ($paths[$key] ?? 0) + 1;
    }
    arsort($paths);
    return ['from' => $from, 'n' => (int) $one['n'], 'pages' => round((float) $one['pages'], 1), 'bounce' => (int) $one['bounce'],
        'sources' => $sources, 'exits' => $exits, 'paths' => array_slice($paths, 0, 10, true)];
}

/**
 * Podklad nástroje get_statistics (app/platform_mcp.php): jen součty, žádné osobní údaje ani adresy domů.
 * 'people' = lidé po zdrojích a jak daleko došli v registraci – podle něj se vyhodnotí reklama i letáky (?utm_source=KÓD).
 */
function service_statistics(int $days): array
{
    $house = house_visits_summary($days);
    unset($house['rows']);
    $signup = signup_stats_summary($days);
    $signup['texts'] = array_slice(array_map(fn($t) => mb_substr(is_array($t) ? json_encode($t, JSON_UNESCAPED_UNICODE) : (string) $t, 0, 300), (array) ($signup['texts'] ?? [])), 0, 20);
    return ['days' => $days, 'visits' => visits_summary($days), 'funnel' => visits_funnel($days), 'people' => visitors_summary($days),
        'signup' => $signup, 'house_usage' => $house, 'interest' => interest_counts()];
}

/** Kód označeného odkazu z názvu: malá písmena bez diakritiky, číslice a pomlčky, nejvýš 40 znaků, jedinečný. */
function campaign_code(string $label): string
{
    visitors_schema();
    $base = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', ascii_text($label)), '-'), 0, 36), '-');
    if ($base === '' || in_array($base, ['web', 'primo', 'web-domu'], true)) {
        $base = 'odkaz' . ($base !== '' ? '-' . $base : '');
    }
    $code = $base;
    for ($i = 2; pq('SELECT 1 FROM campaign_links WHERE code = ?', [$code])->fetchColumn(); $i++) {
        $code = $base . '-' . $i;
    }
    return $code;
}

/** Vytvoří označený odkaz; vrací [chyba|null, kód]. */
function campaign_save(string $label, string $target): array
{
    visitors_schema();
    $label = trim(preg_replace('/\s+/u', ' ', $label));
    if (mb_strlen($label) < 2 || mb_strlen($label) > 80) {
        return ['Pojmenujte odkaz tak, abyste ho poznal (2–80 znaků), například „Leták Brno, prosinec“.', ''];
    }
    if (!isset(CAMPAIGN_TARGETS[$target])) {
        return ['Vyberte stránku, kam má odkaz vést.', ''];
    }
    $code = campaign_code($label);
    pq('INSERT INTO campaign_links (code, label, target, created_at) VALUES (?,?,?,?)', [$code, $label, $target, date('Y-m-d H:i:s')]);
    return [null, $code];
}

function campaign_delete(string $code): void
{
    visitors_schema();
    pq('DELETE FROM campaign_links WHERE code = ?', [$code]);
}

/** Celá adresa označeného odkazu. */
function campaign_url(array $c): string
{
    return platform_url($c['target']) . (str_contains($c['target'], '?') ? '&' : '?') . 'utm_source=' . rawurlencode($c['code']);
}

/** Označené odkazy s výsledky za období: lidé, kolik otevřelo registraci, kolik webů vzniklo (vždy od vytvoření odkazu). */
function campaign_list(int $days = 30): array
{
    visitors_schema();
    $from = visitors_from($days);
    $out = [];
    foreach (pq('SELECT * FROM campaign_links ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $r = pq('SELECT COUNT(*) AS n, SUM(step >= 1) AS reg FROM site_visitors WHERE day >= ? AND source = ?', [$from, $c['code']])->fetch(PDO::FETCH_ASSOC);
        $webs = (int) pq('SELECT COUNT(*) FROM tenants WHERE signup_source = ?', [$c['code']])->fetchColumn();
        $out[] = $c + ['url' => campaign_url($c), 'people' => (int) $r['n'], 'reg' => (int) $r['reg'], 'webs' => $webs];
    }
    return $out;
}

/** Popisek zdroje pro tabulky: označený odkaz jeho názvem, ostatní srozumitelně. */
function visit_source_label(string $source): string
{
    static $labels = null;
    if ($labels === null) {
        visitors_schema();
        $labels = array_column(pq('SELECT code, label FROM campaign_links')->fetchAll(PDO::FETCH_ASSOC), 'label', 'code');
    }
    if (isset($labels[$source])) {
        return $labels[$source] . ' (označený odkaz)';
    }
    return ['přímo' => 'přímo (bez odkazu, záložka, e-mail, aplikace)', VISIT_HOUSE_SOURCE => 'z webu domu (odkaz z webu existujícího SVJ)', 'web' => 'z vlastních stránek'][$source] ?? $source;
}


/* ---------- Weby domů: odkud přišli na web služby a kolik se weby domů používají ---------- */

/** Zdroj „web domu“: proklik z webu existujícího společenství (adresa /slug, subdoména slug.domena nebo vlastní doména domu). */
const VISIT_HOUSE_SOURCE = 'web domu';
/** Kdo si stránku webu domu zobrazil: nepřihlášený návštěvník, přihlášený obyvatel, výbor (správce webu). */
const HOUSE_VISIT_WHO = ['host' => 'veřejnost', 'obyvatel' => 'obyvatelé', 'vybor' => 'výbor'];

/** Přišel návštěvník z webu některého domu? Ukázkové weby se nepočítají. */
function visit_house_referer(string $referer, string $ownHost): bool
{
    $host = strtolower((string) parse_url($referer, PHP_URL_HOST));
    if ($host === '') {
        return false;
    }
    $host = preg_replace('~^www\.~', '', $host);
    $own = preg_replace('~^www\.~', '', strtolower($ownHost));
    $slug = null;
    if ($host === $own) {
        $seg = explode('/', trim((string) parse_url($referer, PHP_URL_PATH), '/'))[0] ?? '';
        $slug = preg_match('~^[a-z0-9-]{2,40}$~', $seg) ? $seg : null;
    } elseif (str_ends_with($host, '.' . $own)) {
        $slug = substr($host, 0, -strlen('.' . $own));
    }
    if ($slug !== null) {
        return (bool) pq('SELECT 1 FROM tenants WHERE slug = ? AND demo = 0', [$slug])->fetchColumn();
    }
    return (bool) pq("SELECT 1 FROM tenants WHERE custom_domain <> '' AND custom_domain = ? AND demo = 0", [$host])->fetchColumn();
}

function house_visits_schema(): void
{
    static $done = false;
    if (!$done) {
        platform_db()->exec('CREATE TABLE IF NOT EXISTS house_visits (day TEXT NOT NULL, tenant TEXT NOT NULL, who TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (day, tenant, who))');
        $done = true;
    }
}

function house_visit_record(string $tenant, string $who, ?string $day = null): void
{
    house_visits_schema();
    $day ??= date('Y-m-d');
    pq('INSERT INTO house_visits (day, tenant, who, n) VALUES (?,?,?,1) ON CONFLICT (day, tenant, who) DO UPDATE SET n = n + 1', [$day, $tenant, $who]);
    if (random_int(1, 500) === 1) {
        pq('DELETE FROM house_visits WHERE day < ?', [date('Y-m-d', strtotime('-' . VISIT_KEEP_DAYS . ' day'))]);
    }
}

/** Má se zobrazení stránky webu domu počítat? Jen GET stránky, ne roboti, přednačítání, podpora provozovatele ani API. */
function house_visit_countable(string $method, string $path, string $ua, array $server = [], bool $support = false): bool
{
    if ($support || $method !== 'GET' || $ua === '' || preg_match(VISIT_BOTS, $ua)) {
        return false;
    }
    if (strtolower((string) ($server['HTTP_PURPOSE'] ?? $server['HTTP_SEC_PURPOSE'] ?? '')) !== '') {
        return false;
    }
    return (bool) preg_match('~^/[a-z0-9/._-]{0,120}$~', $path) && !preg_match('~\.(ico|txt|xml|png|jpe?g|webp|svg|css|js|json|ics|pdf)$|^/(api|mcp|cron|push|sw)(/|$)~', $path);
}

/** Zavolá se u webu domu: zobrazení se zapíše až po vykreslení, jen když stránka existuje (200, HTML). Bez cookies a IP. */
function house_visit_track(string $tenant, string $method, string $path): void
{
    if ($tenant === '' || !house_visit_countable($method, $path, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $_SERVER, function_exists('support_mode') && support_mode())) {
        return;
    }
    register_shutdown_function(function () use ($tenant) {
        if (http_response_code() !== 200) {
            return;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) {
                return;
            }
        }
        try {
            $u = function_exists('user') ? user() : null;
            house_visit_record($tenant, !$u ? 'host' : (($u['role'] ?? '') === 'admin' ? 'vybor' : 'obyvatel'));
        } catch (Throwable $e) {
            error_log('SVJ web, návštěvnost domu: ' . $e->getMessage());
        }
    });
}

/** Používání webů domů za období: součty podle toho, kdo stránky zobrazil, a tabulka po domech (bez ukázkových webů). */
function house_visits_summary(int $days = 30): array
{
    house_visits_schema();
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
    $tot = array_fill_keys(array_keys(HOUSE_VISIT_WHO), 0);
    foreach (pq('SELECT who, SUM(n) AS n FROM house_visits WHERE day >= ? GROUP BY who', [$from]) as $r) {
        if (isset($tot[$r['who']])) {
            $tot[$r['who']] = (int) $r['n'];
        }
    }
    $rows = pq("SELECT v.tenant, COALESCE(t.name, v.tenant) AS name,
            SUM(CASE WHEN v.who = 'host' THEN v.n ELSE 0 END) AS host,
            SUM(CASE WHEN v.who = 'obyvatel' THEN v.n ELSE 0 END) AS obyvatel,
            SUM(CASE WHEN v.who = 'vybor' THEN v.n ELSE 0 END) AS vybor,
            SUM(v.n) AS n, MAX(v.day) AS last
        FROM house_visits v LEFT JOIN tenants t ON t.slug = v.tenant
        WHERE v.day >= ? AND COALESCE(t.demo, 0) = 0
        GROUP BY v.tenant ORDER BY n DESC, v.tenant LIMIT 100", [$from])->fetchAll(PDO::FETCH_ASSOC);
    $active = (int) pq('SELECT COUNT(*) FROM tenants WHERE demo = 0 AND active = 1')->fetchColumn();
    return ['tot' => $tot, 'total' => array_sum($tot), 'rows' => $rows, 'houses' => $active, 'quiet' => max(0, $active - count($rows))];
}
