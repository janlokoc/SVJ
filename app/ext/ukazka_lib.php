<?php
declare(strict_types=1);

/*
 * Jednodušší ukázka pro nové zájemce (rozhodnutí provozovatele 29. 12. 2026; lidem v ní vadilo moc funkcí a informací):
 * 1. průvodce shromážděním ve čtyřech krocích nad skutečnými obrazovkami ukázky (/ukazka/1 až 4) – pozvánka, kdo přijde,
 *    schůze a zápis; dá se kdykoli ukončit a nic se neukládá,
 * 2. krátké menu a Přehled výboru, celé se ukážou odkazem „Zobrazit všechny funkce“ (/ukazka/vse).
 * Platí jen pro ukázku SVJ (demo = 1). Weby skutečných domů, ukázky jiných oborů a vstup z partnerského portálu se nemění.
 */

/** Krátké menu výboru v ukázce: stránka => název. */
const DEMO_MENU = ['/admin' => 'Přehled', '/admin/shromazdeni' => 'Shromáždění', '/admin/hlasovani' => 'Hlasování a ankety', '/admin/zavady' => 'Závady a žádosti',
    '/admin/aktuality' => 'Aktuality', '/admin/dokumenty' => 'Dokumenty', '/admin/platby' => 'Platby', '/admin/uzivatele' => 'Lidé v domě'];
/** Kroky průvodce: [pohled, cesta (%d = shromáždění), připravované|proběhlé, věta v pruhu, tlačítko dál]. */
const DEMO_TOUR = [
    1 => ['admin', '/admin/shromazdeni/%d/svolat/4', 'next', 'Pozvánka je napsaná z programu. Výbor ji jen pošle.', 'Co uvidí vlastník'],
    2 => ['owner', '/shromazdeni/%d', 'next', 'Vlastník odpoví jedním klepnutím. Web počítá, kolik hlasů přijde.', 'Jak to šlo minule'],
    3 => ['admin', '/admin/terminy/%d/prezence-na-miste', 'past', 'Na schůzi web sečte podíly a řekne, zda se dá hlasovat.', 'Hotový zápis'],
    4 => ['admin', '/admin/terminy/%d/zapis', 'past', 'Účast a výsledky doplnil do zápisu web. S průběhem pomůže AI.', ''],
];

/** Ukázka SVJ pro zájemce – ne ukázka jiného oboru, ukázkový dům partnera ani vstup z partnerského portálu. */
function demo_visitor(): bool
{
    return !empty($GLOBALS['DEMO']) && empty($_SESSION['partner']) && function_exists('plan_tenant') && (int) (plan_tenant()['demo'] ?? 0) === 1;
}
/** Má výbor v ukázce vidět jen krátké menu a stručný Přehled? */
function demo_simple(): bool
{
    return demo_visitor() && empty($_SESSION['demo_full']);
}
/** Shromáždění pro průvodce: ['next' => id připravovaného, 'past' => id proběhlého s prezencí], nebo null, když ukázka data nemá. */
function demo_tour_events(): ?array
{
    static $cache = [];
    if (!demo_visitor()) {
        return null;
    }
    if (!array_key_exists(TENANT, $cache)) {
        $today = date('Y-m-d');
        $next = (int) val("SELECT id FROM events WHERE rsvp = 1 AND program <> '' AND event_date >= ? ORDER BY event_date, id LIMIT 1", [$today]);
        $past = (int) val('SELECT id FROM events WHERE event_date < ? AND id IN (SELECT event_id FROM event_presence) AND id IN (SELECT event_id FROM meeting_motions) ORDER BY event_date DESC, id DESC LIMIT 1', [$today]);
        $cache[TENANT] = $next && $past ? ['next' => $next, 'past' => $past] : null;
    }
    return $cache[TENANT];
}
function demo_tour_path(int $step, array $events): string
{
    return sprintf(DEMO_TOUR[$step][1], $events[DEMO_TOUR[$step][2]]);
}
/** Odkaz na krok průvodce: rovnou na jeho stránku (?ukazka=N), bez přesměrování – na telefonu ušetří celou jednu cestu na server. */
function demo_tour_link(int $step): string
{
    $ev = demo_tour_events();
    return url($ev && isset(DEMO_TOUR[$step]) ? demo_tour_path($step, $ev) . '?ukazka=' . $step : '/ukazka/' . $step);
}
/**
 * Vstup do ukázky pro Statistiky (návrh #62). Server si ho jen poznamená do relace návštěvníka; započítá se, až ho ohlásí prohlížeč
 * člověka (demo_visit_attrs → assets/app.js → POST /navsteva → demo_beacon). Roboti a naše zkoušky se tak nepočítají.
 * Každá událost jednou za návštěvu, takže obnovení stránky ani přepínání pohledů tam a zpět čísla nezvedá.
 */
function demo_count(string $event): void
{
    if (!support_mode() && !isset($_SESSION['demo_counts'][$event])) {
        $_SESSION['demo_counts'][$event] = 0;   // 0 = čeká na ohlášení, 1 = započítáno
    }
}
/** Začátek a konec průvodce. Konec jen u toho, kdo průvodce začal, aby konců nemohlo být víc než začátků. */
function demo_tour_count(int $step): void
{
    if ($step === 1) {
        demo_count('pruvodce');
    } elseif ($step === 4 && isset($_SESSION['demo_counts']['pruvodce'])) {
        demo_count('pruvodce-konec');
    }
}
/** Atribut <body> v ukázce, když něco čeká na započítání; jinak ''. */
function demo_visit_attrs(): string
{
    return !empty($GLOBALS['DEMO']) && in_array(0, (array) ($_SESSION['demo_counts'] ?? []), true) ? ' data-visit="' . e(url('/navsteva')) . '" data-visit-csrf="' . csrf_token() . '"' : '';
}
/** Hlášení z prohlížeče: započítá, co v relaci čeká. Vrací počet započítaných událostí; robot a návštěva bez relace nezapočítá nic. */
function demo_beacon(string $ua): int
{
    $n = 0;
    if ($ua === '' || preg_match(VISIT_BOTS, $ua) || support_mode()) {
        return 0;
    }
    foreach ((array) ($_SESSION['demo_counts'] ?? []) as $event => $done) {
        if (!$done) {
            signup_stat(SIGNUP_DEMO_KIND . $event);
            $_SESSION['demo_counts'][$event] = 1;
            $n++;
        }
    }
    return $n;
}
/** Pruh průvodce na stránce $path: [krok, je na své stránce?], nebo null, když průvodce neběží. Krok určuje stránka, aby fungovalo i Zpět v prohlížeči. */
function demo_tour_now(string $path): ?array
{
    if (empty($_SESSION['demo_tour']) || !isset(DEMO_TOUR[(int) $_SESSION['demo_tour']]) || !($ev = demo_tour_events())) {
        return null;
    }
    foreach (array_keys(DEMO_TOUR) as $n) {
        if ($path === demo_tour_path($n, $ev)) {
            return [$n, true];
        }
    }
    return [(int) $_SESSION['demo_tour'], false];
}
/** Obsluha /ukazka/…: kroky průvodce, jeho konec a přepnutí krátkého a celého menu. Vrací adresu, kam pokračovat. */
function demo_tour_go(string $what): string
{
    if ($what === 'vse' || $what === 'zaklad') {
        unset($_SESSION['demo_tour'], $_SESSION['demo_full']);
        if ($what === 'vse') {
            $_SESSION['demo_full'] = 1;
        }
        return is_admin() ? '/admin' : '/vstup';
    }
    $step = (int) $what;
    $ev = demo_tour_events();
    if (!isset(DEMO_TOUR[$step]) || !$ev) {
        unset($_SESSION['demo_tour']);
        return is_admin() ? '/admin' : '/vstup';
    }
    $who = DEMO_TOUR[$step][0] === 'admin' ? one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1")
        : one("SELECT * FROM users WHERE role = 'resident' AND kind = 'owner' AND active = 1 ORDER BY id LIMIT 1");
    if (!$who) {
        return '/vstup';
    }
    if ((int) (user()['id'] ?? 0) !== (int) $who['id']) {
        $keep = demo_session_keep();
        login_user($who);
        unset($_SESSION['uvitani']);   // uvítání po přihlášení by průvodce zdrželo při každé změně pohledu
        $_SESSION += $keep;
    }
    $_SESSION['demo_tour'] = $step;
    return demo_tour_path($step, $ev);
}

// ---------- Ze vzoru dokumentu rovnou tam, kde s ním web pracuje (/vstup?vzor=…) ----------

/** Vzor z /vzory => [pohled, cesta; %d = id, které najde demo_vzor_target()]. Přání provozovatele 1. 1. 2027: ne na začátek průvodce shromážděním. */
const DEMO_VZORY = [
    'pozvanka-na-shromazdeni' => ['admin', '/admin/shromazdeni/%d/svolat/4'],
    'plna-moc-na-shromazdeni' => ['owner', '/terminy/%d/plna-moc?jednotka=%d'],
    'prezencni-listina' => ['admin', '/admin/terminy/%d/prezence'],
    'zapis-ze-shromazdeni' => ['admin', '/admin/terminy/%d/zapis'],
    'hlasovaci-listek-per-rollam' => ['admin', '/admin/hlasovani/%d/vysledky'],
    'upominka-dluznikovi' => ['admin', '/admin/platby/vymahani/%d'],
    'predavaci-protokol-vyboru' => ['admin', '/admin/predani?protokol'],
    'oznameni-o-spotrebe' => ['owner', '/odecty'],
];
/** Odkaz „Vyzkoušet v ukázce“ u vzoru. $demo = řádek ukázkového domu (demo_tenant()). */
function demo_vzor_url(array $demo, string $slug): string
{
    return tenant_url($demo, '/vstup') . '?vzor=' . rawurlencode($slug);
}
/** Kam v ukázce vzor vede: ['who' => řádek účtu, 'path' => cesta], nebo null, když vzor neznáme nebo k němu ukázka nemá data. */
function demo_vzor_target(string $slug): ?array
{
    if (!isset(DEMO_VZORY[$slug]) || !demo_visitor()) {
        return null;
    }
    [$view, $path] = DEMO_VZORY[$slug];
    $ev = demo_tour_events() ?? ['next' => 0, 'past' => 0];
    $proxy = $slug === 'plna-moc-na-shromazdeni' ? one("SELECT r.user_id, r.unit_id FROM event_rsvp r JOIN user_units x ON x.user_id = r.user_id AND x.unit_id = r.unit_id JOIN users u ON u.id = r.user_id
        WHERE r.event_id = ? AND r.status = 'proxy' AND r.proxy_name <> '' AND u.role = 'resident' AND u.active = 1 ORDER BY r.unit_id LIMIT 1", [$ev['next']]) : null;
    $ids = match ($slug) {
        'pozvanka-na-shromazdeni' => [$ev['next']],
        'plna-moc-na-shromazdeni' => [$proxy ? $ev['next'] : 0, (int) ($proxy['unit_id'] ?? 0)],
        'prezencni-listina', 'zapis-ze-shromazdeni' => [$ev['past']],
        'hlasovaci-listek-per-rollam' => [(int) val('SELECT id FROM polls WHERE published = 1 AND event_id IS NULL ORDER BY closes_at DESC, id DESC LIMIT 1')],
        'upominka-dluznikovi' => [demo_vzor_debtor()],
        default => [],
    };
    $who = $proxy ? one('SELECT * FROM users WHERE id = ?', [$proxy['user_id']])
        : ($view === 'admin' ? one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1")
        : one("SELECT * FROM users WHERE role = 'resident' AND kind = 'owner' AND active = 1 ORDER BY id LIMIT 1"));
    return $who && !in_array(0, $ids, true) ? ['who' => $who, 'path' => vsprintf($path, $ids)] : null;
}
/** Jednotka s nejvyšším dluhem v ukázce; 0 = nikdo nedluží. */
function demo_vzor_debtor(): int
{
    $best = [0, 0.0];
    foreach (all('SELECT id FROM units ORDER BY id') as $r) {
        $debt = (float) (vym_case((int) $r['id'])['debt'] ?? 0);
        if ($debt > $best[1]) {
            $best = [(int) $r['id'], $debt];
        }
    }
    return $best[0];
}
