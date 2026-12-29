<?php
declare(strict_types=1);

/*
 * Konzole při stovkách domů (12/2026, zátěžový test s 1 000 domy – tools/zatez). Seznamy se vybírají, hledají a stránkují
 * na serveru a databáze domů se otevírají jen pro řádky, které jsou vidět. Souhrny přes všechny domy (Využití funkcí, Prodej
 * a kontakty) čtou tabulku tenant_facts v databázi platformy; tu jednou denně obnoví každý dům sám v denních úlohách.
 */
const DOMY_NA_STRANU = 50;
/** Rychlý výběr nad seznamem webů domů: klíč => název. */
const DOMY_VYBER = ['' => 'Všechny', 'plati' => 'Platí', 'zkousi' => 'Zkoušejí', 'dluzi' => 'Po splatnosti', 'zdarma' => 'Zdarma', 'mazani' => 'Žádají o smazání', 'stoji' => 'Pozastavené'];
const DOMY_RAZENI = ['nazev' => 'podle názvu', 'nove' => 'nejnovější nahoře', 'konec' => 'podle konce období'];
const FACTS_MAX_AGE = 26 * 3600;

$GLOBALS['EXT_DAILY'][] = 'tenant_facts_daily';

/** Text pro hledání: malá písmena bez háčků a čárek. */
function hledat_norm(string $s): string
{
    return mb_strtolower(ascii_text($s));
}
/** Vyhoví text všem hledaným slovům (v libovolném pořadí, bez ohledu na diakritiku)? */
function hledat_ok(string $needle, string ...$texts): bool
{
    $hay = hledat_norm(implode(' ', $texts));
    foreach (preg_split('/\s+/', trim(hledat_norm($needle))) ?: [] as $word) {
        if ($word !== '' && !str_contains($hay, $word)) {
            return false;
        }
    }
    return true;
}
/** Jedna strana seznamu: ['rows', 'total', 'page', 'pages', 'from' (pořadí prvního řádku)]. */
function stranka(array $rows, int $page, int $per = DOMY_NA_STRANU): array
{
    $total = count($rows);
    $pages = max(1, (int) ceil($total / $per));
    $page = max(1, min($pages, $page));
    return ['rows' => array_slice(array_values($rows), ($page - 1) * $per, $per), 'total' => $total, 'page' => $page, 'pages' => $pages, 'from' => $total ? ($page - 1) * $per + 1 : 0];
}
/** Odkazy na další strany; $path je adresa v konzoli, $query ostatní parametry, $anchor část stránky. Jediná strana = nic. */
function strankovani(array $p, string $path, array $query = [], string $anchor = ''): string
{
    if ($p['pages'] < 2) {
        return '';
    }
    $link = fn(int $n, string $label) => '<a class="btn btn-small btn-ghost" href="' . e(url($path) . '?' . http_build_query(array_filter($query, fn($v) => $v !== '') + ['strana' => $n]) . $anchor) . '">' . $label . '</a>';
    return '<nav class="strankovani" aria-label="Strany seznamu">' . ($p['page'] > 1 ? $link($p['page'] - 1, '← Předchozí') : '')
        . '<span>' . $p['from'] . '–' . ($p['from'] + count($p['rows']) - 1) . ' z ' . $p['total'] . '</span>' . ($p['page'] < $p['pages'] ? $link($p['page'] + 1, 'Další →') : '') . '</nav>';
}
/** Do které skupiny rychlého výběru web patří (klíče DOMY_VYBER; web může být ve více). */
function domy_skupiny(array $t): array
{
    if (empty($t['active'])) {
        return ['stoji'];
    }
    $out = match ($t['billing_state']['mode']) { 'paid' => ['plati'], 'trial' => ['zkousi'], 'grace' => ['dluzi'], 'basic' => ['zdarma'], default => [] };
    if (($t['delete_at'] ?? '') !== '') {
        $out[] = 'mazani';
    }
    return $out;
}
/**
 * Seznam webů domů pro konzoli. $rows = řádky tenants, $in = hledat, vyber, razeni, strana.
 * Vrací stranka() a k tomu 'counts' (počet webů v každé skupině), 'q', 'vyber', 'razeni'. Databáze domů neotevírá.
 */
function domy_seznam(array $rows, array $in): array
{
    $text = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
    $q = mb_substr($text('hledat'), 0, 100);
    $pick = isset(DOMY_VYBER[$text('vyber')]) ? $text('vyber') : '';
    $sort = isset(DOMY_RAZENI[$text('razeni')]) ? $text('razeni') : 'nazev';
    $counts = array_fill_keys(array_keys(DOMY_VYBER), 0);
    $out = [];
    foreach ($rows as $t) {
        $t['billing_state'] = billing_state($t);
        if ($q !== '' && !hledat_ok($q, ...array_map(fn($k) => (string) ($t[$k] ?? ''), ['name', 'slug', 'address', 'custom_domain', 'owner_name', 'owner_email', 'note']))) {
            continue;
        }
        $groups = domy_skupiny($t);
        $counts['']++;
        foreach ($groups as $g) {
            $counts[$g]++;
        }
        if ($pick === '' || in_array($pick, $groups, true)) {
            $out[] = $t;
        }
    }
    if ($sort === 'nove') {
        usort($out, fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
    } elseif ($sort === 'konec') {
        usort($out, fn($a, $b) => strcmp($a['billing_state']['until'] ?: '9999', $b['billing_state']['until'] ?: '9999'));
    }
    return stranka($out, (int) $text('strana')) + ['counts' => $counts, 'q' => $q, 'vyber' => $pick, 'razeni' => $sort];
}

// ---------- Denní souhrn domu v databázi platformy ----------

function tenant_facts_ready(): void
{
    platform_db()->exec('CREATE TABLE IF NOT EXISTS tenant_facts (slug TEXT PRIMARY KEY, at INTEGER NOT NULL, data TEXT NOT NULL)');
}
/** Přečte souhrn z databáze domu a uloží ho: ['use' => tenant_usage(), 'launched' => bool]. */
function tenant_facts_refresh(string $slug): array
{
    tenant_facts_ready();
    $facts = ['use' => tenant_usage($slug), 'launched' => sales_tenant_launched($slug)];
    pq('INSERT INTO tenant_facts (slug, at, data) VALUES (?,?,?) ON CONFLICT(slug) DO UPDATE SET at = excluded.at, data = excluded.data', [$slug, time(), json_encode($facts)]);
    return $facts;
}
function tenant_facts_daily(): void
{
    if (function_exists('platform_enabled') && platform_enabled() && TENANT !== '') {
        tenant_facts_refresh(TENANT);
    }
}
/**
 * Souhrny domů: slug => facts. Chybějící a starší než den se dopočítají hned, nejdéle $seconds sekund; na co čas nezbude,
 * to se vrátí staré, nebo chybí (doplní ho denní úlohy domu nebo další otevření stránky).
 */
function tenant_facts(array $slugs, float $seconds = 4.0): array
{
    tenant_facts_ready();
    $have = array_column(pq('SELECT * FROM tenant_facts')->fetchAll(), null, 'slug');
    $start = microtime(true);
    $out = [];
    foreach ($slugs as $slug) {
        $row = $have[$slug] ?? null;
        if ((!$row || (int) $row['at'] < time() - FACTS_MAX_AGE) && microtime(true) - $start < $seconds) {
            try {
                $out[$slug] = tenant_facts_refresh($slug);
                continue;
            } catch (Throwable $e) {
                error_log('SVJ konzole, souhrn domu ' . $slug . ': ' . $e->getMessage());
            }
        }
        if ($row) {
            $out[$slug] = (array) json_decode((string) $row['data'], true);
        }
    }
    return $out;
}
