<?php
declare(strict_types=1);

/*
 * Návštěvnost veřejného webu služby (úvodní stránka, ceník, kampaně…) pro konzoli provozovatele (/sprava/navstevnost).
 * Bez cookies a bez IP adres: ukládají se jen součty za den, stránku a zdroj (doména, odkud návštěvník přišel, nebo ?utm_source).
 * Roboti, náhledy odkazů, přednačítání a přihlášený provozovatel se nepočítají. Záznamy starší než 400 dní se mažou.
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

/** Zavolá se na začátku veřejného webu služby: návštěva se zapíše až po vykreslení, a jen když stránka existuje (200, HTML). */
function visit_track(string $method, string $path): void
{
    if (!visit_countable($method, $path, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $_SERVER, $_SESSION ?? [])) {
        return;
    }
    $source = visit_source((string) ($_SERVER['HTTP_REFERER'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? ''), $_GET);
    if (in_array($source, ['web', 'přímo'], true) || str_contains($source, '.')) {
        try {
            if (visit_house_referer((string) ($_SERVER['HTTP_REFERER'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? ''))) {
                $source = VISIT_HOUSE_SOURCE;
            }
        } catch (Throwable $e) {
        }
    }
    register_shutdown_function(function () use ($path, $source) {
        if (http_response_code() !== 200) {
            return;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) {
                return;
            }
        }
        try {
            visit_record($path, $source);
        } catch (Throwable $e) {
            error_log('SVJ web, návštěvnost: ' . $e->getMessage());
        }
    });
}

/** Přehled za posledních $days dní: po dnech, stránkách a zdrojích (bez prokliků v rámci webu). */
function visits_summary(int $days = 30): array
{
    visits_schema();
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
    $q = fn(string $sql) => pq($sql, [$from])->fetchAll(PDO::FETCH_ASSOC);
    return [
        'from' => $from,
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
    $from = $days > 0 ? date('Y-m-d', strtotime('-' . ($days - 1) . ' day')) : '0000-00-00';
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
        $verdict[] = 'Ze 100 návštěv webu jich registraci otevře ' . $num($stages[1]['per100']) . ' a web domu vznikne u ' . $num($stages[3]['per100']) . '.';
        if ($f['leak'] !== null) {
            $verdict[] = 'Nejvíc lidí ztrácíme mezi fázemi ' . $stages[$f['leak'] - 1]['name'] . ' a ' . $stages[$f['leak']]['name'] . ': z ' . $ns[$f['leak'] - 1] . ' jich pokračovalo ' . $ns[$f['leak']] . '.';
        }
    }
    $verdict[] = $ns[5] > 0 ? 'Právě teď platí ' . $ns[5] . ' ' . ($ns[5] === 1 ? 'web' : ($ns[5] < 5 ? 'weby' : 'webů')) . ' a ' . $ns[4] . ' je na zkoušku.'
        : 'Platícího zákazníka zatím nemáme' . ($ns[4] > 0 ? '; na zkoušku ' . ($ns[4] === 1 ? 'je 1 web' : ($ns[4] < 5 ? 'jsou ' . $ns[4] . ' weby' : 'je ' . $ns[4] . ' webů')) . '.' : '.');
    return ['stages' => $stages, 'verdict' => $verdict, 'small' => $ns[0] < 100, 'partial' => $f['partial']];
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
