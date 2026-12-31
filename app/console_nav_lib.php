<?php
declare(strict_types=1);

/*
 * Menu konzole provozovatele (12/2026): stejné uspořádání a vzhled jako administrace domu – levé menu s oblastmi podle
 * práce provozovatele, horní lišta, drobečková navigace a spodní lišta na telefonu. Každá stránka konzole má v menu
 * právě jedno místo; související věci jsou v jedné oblasti. Použití: app/views/platform/layout.php.
 *
 * Položka: [adresa, název, další předpony adres, které k ní patří, klíč pro počet čekajících, (nepoužito, '')].
 * Nastavení služby je od 12/2026 v Provozu a Ceník a edice v Obchodu a penězích; části obou stránek jsou záložky
 * přímo na stránce (app/console_settings_lib.php), ne položky menu.
 */
const CONSOLE_AREAS = [
    'prehled' => ['Přehled', 'home', [
        ['/prehled', 'Přehled', [], '', ''],
    ]],
    'zakaznici' => ['Zákazníci', 'user', [
        ['/', 'Weby domů', ['/svj'], '', ''],
        ['/priprava', 'Příprava webů', [], 'prep', ''],
        ['/partneri', 'Partneři', [], 'partner_req', ''],
    ]],
    'obchod' => ['Obchod a peníze', 'wallet', [
        ['/obchod', 'Prodej a kontakty', [], '', ''],
        ['/platby', 'Platby a faktury', [], 'claimed', ''],
        ['/kredit', 'Kredit služeb', [], '', ''],
        ['/cenik-edice', 'Ceník a edice', [], '', ''],
        ['/posta', 'Dopisy výborům', [], '', ''],
        ['/ceny-posty', 'Ceny pošty', [], 'postcost', ''],
        ['/odpovedi', 'Odpovědi na dopisy', [], '', ''],
    ]],
    'podpora' => ['Podpora a vývoj', 'chat', [
        ['/hlaseni', 'Hlášení', [], 'reports', ''],
        ['/zarizeni', 'Co je potřeba zařídit', [], 'todo', ''],
        ['/navrhy', 'Návrhy zlepšení', [], 'proposals', ''],
        ['/podklad-ucetni', 'Podklad pro účetní', [], '', ''],
        ['/podklad-pravnik', 'Podklad pro právníka', [], '', ''],
        ['/agenti', 'Agenti', [], 'agents', ''],
        ['/pristup-ai', 'Přístup pro AI k hlášením', [], '', ''],
    ]],
    'obsah' => ['Obsah a napojení', 'doc', [
        ['/legislativa', 'Legislativní novinky', [], 'law', ''],
        ['/rejstriky', 'Katastr a rejstříky', [], '', ''],
        ['/sms', 'SMS brána', [], '', ''],
    ]],
    'provoz' => ['Provoz', 'wrench', [
        ['/provoz', 'Servisní okno a verze', [], '', ''],
        ['/nastaveni', 'Nastavení služby', [], '', ''],
        ['/ucet', 'Můj účet a správci', [], '', ''],
        ['/misto', 'Místo na hostingu', [], '', ''],
        ['/zalohy', 'Kontrola záloh', [], '', ''],
        ['/pomale', 'Pomalé požadavky', [], '', ''],
        ['/sken', 'Sken zranitelností', [], 'sken', ''],
        ['/zaznamy', 'Záznamy', [], '', ''],
    ]],
    'statistiky' => ['Statistiky', 'meter', [
        ['/navstevnost', 'Návštěvnost', [], '', ''],
        ['/zajem', 'Zájem o funkce', [], '', ''],
        ['/vyuziti', 'Využití funkcí', [], '', ''],
    ]],
    'projekty' => ['Vedlejší projekty', 'sparkle', [
        ['/kompas-sprava', 'Kompas', [], '', ''],
    ]],
];
/** Oblasti ve spodní liště na telefonu (zbytek je pod „Vše“); uprostřed je tlačítko +, stejně jako v administraci domu. */
const CONSOLE_DOCK = ['prehled' => 'Přehled', 'podpora' => 'Podpora', 'statistiky' => 'Statistiky'];
/** Tlačítko + na telefonu: [adresa, název, popis, ikona]. */
const CONSOLE_CREATE = [
    ['/svj/nove', 'Nový web domu', 'Založíte ho za zákazníka', 'home'],
    ['/obchod#kontakty', 'Zapsat kontakt', 'Zájemce z telefonu nebo ze schůzky', 'user'],
    ['/legislativa/nova', 'Nová legislativní novinka', 'Zpráva pro výbory domů', 'doc'],
];

/**
 * Kam vede tlačítko oblasti ve spodní liště: na první stránku oblasti, kde něco čeká (číslo u tlačítka je součet
 * celé oblasti, takže by nemělo vést na prázdnou stránku), jinak na první stránku oblasti.
 */
function console_dock_target(string $area, array $counts): string
{
    $items = CONSOLE_AREAS[$area][2];
    foreach ($items as $it) {
        if ($it[3] !== '' && ($counts[$it[3]] ?? 0) > 0) {
            return $it[0];
        }
    }
    return $items[0][0];
}
/**
 * Součet čekajících věcí oblasti – číslo v odznaku menu, ve spodní liště i na kartě oblasti na Přehledu (všude stejné).
 * Počítá jen klíče položek oblasti, tedy nic z „fronty“ (todo_queue).
 */
function console_area_due(string $area, array $counts): int
{
    return array_sum(array_map(fn($it) => $it[3] !== '' ? (int) ($counts[$it[3]] ?? 0) : 0, CONSOLE_AREAS[$area][2] ?? []));
}
/** Patří adresa stránky k položce menu? (/nastaveni/export apod. patří k /nastaveni) */
function console_item_active(array $item, string $path): bool
{
    [$href, , $prefixes] = $item;
    if ($href === '/') {
        $hit = $path === '/';
    } else {
        $hit = $path === $href || str_starts_with($path, $href . '/');
    }
    foreach ($prefixes as $p) {
        $hit = $hit || $path === $p || str_starts_with($path, $p . '/');
    }
    return $hit;
}

/** [klíč oblasti, položka] pro stránku; neznámá stránka → Přehled. */
function console_current(string $path): array
{
    foreach (CONSOLE_AREAS as $ak => [, , $items]) {
        foreach ($items as $it) {
            if (console_item_active($it, $path)) {
                return [$ak, $it];
            }
        }
    }
    return ['prehled', CONSOLE_AREAS['prehled'][2][0]];
}

/** Počty čekajících věcí pro menu a Přehled (klíč → číslo). Každý zdroj jen když modul existuje. */
function console_counts(): array
{
    $law = 0;
    if (function_exists('law_ready')) {
        try {
            law_ready();
            $law = (int) pq("SELECT COUNT(*) FROM law_candidates WHERE status = 'new'")->fetchColumn();
        } catch (\Throwable $e) {
            $law = 0;
        }
    }
    return [
        'prep' => function_exists('prep_pending_count') ? prep_pending_count() : 0,
        'claimed' => (int) pq("SELECT COUNT(*) FROM payments WHERE status = 'claimed'")->fetchColumn(),
        'reports' => function_exists('reports_open_count') ? reports_open_count() : 0,
        // Do odznaku jen naléhavé úkoly; dlouhodobé (todo_queue) menu ukazuje šedě jako „N ve frontě“.
        'todo' => function_exists('operator_todo_urgent') ? operator_todo_urgent() : 0,
        'todo_queue' => function_exists('operator_todo_queue') ? operator_todo_queue() : 0,
        'proposals' => function_exists('proposals_waiting') ? proposals_waiting() : 0,
        'agents' => function_exists('agents_waiting') ? agents_waiting() : 0,
        'law' => $law,
        'sken' => function_exists('sken_problem') && sken_problem() !== null ? 1 : 0,
        'postcost' => function_exists('dopis_cost_changes') ? count(dopis_cost_changes()) : 0,
        'partner_req' => (int) pq("SELECT COUNT(*) FROM partner_requests WHERE status = 'new'")->fetchColumn(),
    ];
}

/** Data Přehledu konzole: čekající úkoly (s odkazy), čísla služby a stav provozu. */
function console_overview(): array
{
    $c = console_counts();
    $tenants = pq('SELECT * FROM tenants WHERE demo = 0')->fetchAll();
    $active = array_values(array_filter($tenants, fn($t) => (int) $t['active'] === 1));
    $by = ['paid_standard' => 0, 'paid_premium' => 0, 'trial' => 0, 'grace' => 0, 'basic' => 0];
    foreach ($active as $t) {
        $b = billing_state($t);
        if ($b['mode'] === 'paid') {
            $by[$b['edition'] === 'premium' ? 'paid_premium' : 'paid_standard']++;
        } elseif (isset($by[$b['mode']])) {
            $by[$b['mode']]++;
        }
    }
    $since = date('Y-m-d', strtotime('-30 day'));
    $new30 = count(array_filter($tenants, fn($t) => substr((string) $t['created_at'], 0, 10) >= $since));
    $deleting = array_values(array_filter($active, fn($t) => ($t['delete_at'] ?? '') !== ''));
    $launch = function_exists('launch_checklist') ? count(launch_checklist()) : 0;
    $plural = fn(int $n, string $one, string $few, string $many) => $n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many);
    // Co čeká na Vás: [počet, text, odkaz]; jen nenulové.
    $waiting = array_values(array_filter([
        [$c['reports'], $plural($c['reports'], 'nové hlášení', 'nová hlášení', 'nových hlášení'), '/hlaseni'],
        [$c['prep'], $plural($c['prep'], 'web čeká na přípravu za výbor', 'weby čekají na přípravu za výbor', 'webů čeká na přípravu za výbor'), '/priprava'],
        [$c['claimed'], $plural($c['claimed'], 'platba čeká na potvrzení', 'platby čekají na potvrzení', 'plateb čeká na potvrzení'), '/platby'],
        [$c['proposals'], $plural($c['proposals'], 'návrh zlepšení čeká na rozhodnutí', 'návrhy zlepšení čekají na rozhodnutí', 'návrhů zlepšení čeká na rozhodnutí'), '/navrhy'],
        [$c['agents'], $plural($c['agents'], 'věc od agentů čeká na Vás (vydání ke schválení)', 'věci od agentů čekají na Vás (vydání ke schválení)', 'věcí od agentů čeká na Vás (vydání ke schválení)'), '/agenti'],
        [$c['todo'], $plural($c['todo'], 'naléhavá věc je potřeba zařídit', 'naléhavé věci je potřeba zařídit', 'naléhavých věcí je potřeba zařídit'), '/zarizeni'],
        [$c['law'], $plural($c['law'], 'kandidát na legislativní novinku', 'kandidáti na legislativní novinku', 'kandidátů na legislativní novinku'), '/legislativa'],
        [$launch, $plural($launch, 'údaj chybí v nastavení před spuštěním', 'údaje chybí v nastavení před spuštěním', 'údajů chybí v nastavení před spuštěním'), '/nastaveni#spusteni'],
        [count($deleting), $plural(count($deleting), 'společenství žádá o smazání webu', 'společenství žádají o smazání webu', 'společenství žádá o smazání webu'), '/'],
    ], fn($w) => $w[0] > 0));
    usort($tenants, fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
    return [
        'waiting' => $waiting,
        'numbers' => ['webs' => count($active), 'off' => count($tenants) - count($active), 'new30' => $new30,
            'partners' => (int) pq('SELECT COUNT(*) FROM partners')->fetchColumn()] + $by,
        'latest' => array_slice($tenants, 0, 5),
        'version' => function_exists('app_version') ? app_version() : '',
        'maint' => function_exists('maintenance_window') ? maintenance_window() : null,
        'live' => function_exists('meeting_live_anywhere') && meeting_live_anywhere(),
    ];
}

/** Konzole a portál na telefonu: šipka u nadpisu otevře ostatní stránky oblasti a dlouhé řady filtrů jeden řádek (jako v administraci domu). */
function pro_area_pick(string $content, array $pro): string
{
    [$label, , $items, $sum] = $pro['areas'][$pro['current']];
    if (count($items) > 1 && str_contains($content, 'page-head')) {
        $here = array_sum(array_map(fn($i) => $i[0] === $pro['page'] ? $i[2] : 0, $items));
        $pick = '<button class="app-pick" type="button" popovertarget="app-oblast" aria-label="Další stránky: ' . e($label) . '">' . icon('chevron') . ceka_badge(max(0, $sum - $here), 'app-n') . '</button>';
        $content = page_help_attach($content, $pick);
    }
    return chips_sheet($content);
}
