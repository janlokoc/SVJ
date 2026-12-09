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
