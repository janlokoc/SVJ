<?php
declare(strict_types=1);

/*
 * Kokpit provozovatele (konzole → Přehled, 12/2026): po přihlášení jedna obrazovka, která říká, co má provozovatel
 * udělat jako první. Skládá jen to, co konzole už ví (console_overview(), operator_todo(), agents_overview(),
 * visits_funnel(), uptime_data()) – nic nového neukládá a nikam nevolá. Vzhled sdílí s kokpitem výboru (.kok-*).
 *
 *  - Čeká na Vás: jediný seznam úkolů. Prvních KONZOLE_KOKPIT_MAX je vidět hned, zbytek pod „Další položky“; počet
 *    v nadpisu je počet všech položek. Čísla v položkách jsou tatáž jako odznaky v menu (console_counts()).
 *  - Cesta k platícímu zákazníkovi: návštěvy → registrace → weby → zkoušejí → platí.
 *  - Co běží samo: agenti, denní úlohy, měření dostupnosti, nasazování a servisní okno.
 * Karty oblastí se semaforem (12/2026 zrušeny): opakovaly položky z Čeká na Vás, nebo jen říkaly „V pořádku“.
 */
const KONZOLE_KOKPIT_MAX = 6;
const KONZOLE_KOKPIT_LEVEL = ['must' => 'Hned', 'wait' => 'Čeká', 'ok' => 'V pořádku'];

/** Jedna věc k řešení: [oblast menu (klíč CONSOLE_AREAS), úroveň must|wait, nadpis, proč, odkaz]. */
function konzole_kokpit_item(string $area, string $level, string $title, string $why, string $href): array
{
    return compact('area', 'level', 'title', 'why', 'href');
}

/** Počet s českým tvarem: 1 web, 2 weby, 5 webů. */
function konzole_kokpit_n(int $n, string $one, string $few, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many));
}

/** Všechny věci, které čekají na provozovatele, seřazené podle naléhavosti. $o = console_overview(). */
function konzole_kokpit_items(array $o): array
{
    $c = console_counts();
    $n = fn(int $x, string $a, string $b, string $m) => konzole_kokpit_n($x, $a, $b, $m);
    $it = [];
    $release = function_exists('release_pending') ? release_pending() : null;
    if ($release) {
        $it[] = konzole_kokpit_item('podpora', 'must', 'Vydání čeká na schválení',
            mb_strimwidth(trim((string) ($release['summary'] ?? '')), 0, 160, '…') ?: 'Agent Vydání připravil změny ze stagingu k nasazení.', '/agenti');
    }
    if (function_exists('signup_cap_reached') && signup_cap_reached()) {
        $it[] = konzole_kokpit_item('provoz', 'must', 'Registrace jsou pozastavené: dosažen denní strop',
            'Za 24 hodin vzniklo ' . signup_daily_cap() . ' nových webů. Skutečný zájem: zvyšte strop v Nastavení služby. Zneužití: zkontrolujte nejnovější weby.', '/nastaveni');
    }
    if (ai_paused()) {
        $it[] = konzole_kokpit_item('provoz', 'must', 'AI je vypnutá na všech webech', 'Vypnuli jste ji v Nastavení služby. Domy ji do zapnutí nemohou použít.', '/nastaveni#ai-pojistky');
    } elseif (ai_op_blocked()) {
        $it[] = konzole_kokpit_item('provoz', 'must', 'AI, kterou platíte Vy, dosáhla měsíčního stropu',
            'Do konce měsíce se nevolá. Strop ' . ai_op_cap() . ' Kč změníte v Nastavení služby.', '/nastaveni#ai-pojistky');
    }
    if (($freeAlert = ai_free_alert_today()) !== '') {
        $it[] = konzole_kokpit_item('provoz', 'must', 'Neobvyklé čerpání bezplatného čtení', $freeAlert . ' Zkontrolujte nejnovější weby.', '/');
    }
    if ($c['claimed'] > 0) {
        $it[] = konzole_kokpit_item('obchod', 'must', $n($c['claimed'], 'platba čeká', 'platby čekají', 'plateb čeká') . ' na potvrzení',
            'Dům nahlásil, že zaplatil. Po potvrzení se mu prodlouží předplatné nebo připíše kredit.', '/platby');
    }
    if (($c['postcost'] ?? 0) > 0) {
        $it[] = konzole_kokpit_item('obchod', 'must', 'Česká pošta změnila cenu dopisu', 'Zkontrolujte návrh nové ceny pro domy a potvrďte ho.', '/ceny-posty');
    }
    if ($c['prep'] > 0) {
        $it[] = konzole_kokpit_item('zakaznici', 'must', $n($c['prep'], 'web čeká', 'weby čekají', 'webů čeká') . ' na přípravu za výbor',
            'Na webu slibujeme přípravu do jednoho pracovního dne.', '/priprava');
    }
    if (($c['partner_req'] ?? 0) > 0) {
        $it[] = konzole_kokpit_item('zakaznici', 'must', $n($c['partner_req'], 'správcovská firma čeká', 'správcovské firmy čekají', 'správcovských firem čeká') . ' na partnerský účet',
            'Na webu slibujeme ozvat se do jednoho pracovního dne. Účet založíte jedním tlačítkem.', '/partneri#zadosti');
    }
    if ($c['reports'] > 0) {
        $it[] = konzole_kokpit_item('podpora', 'must', $n($c['reports'], 'nové hlášení', 'nová hlášení', 'nových hlášení'),
            'Agent Hlášení je třídí čtyřikrát denně; co nevyřeší sám, čeká na Vás.', '/hlaseni');
    }
    foreach (function_exists('agents_overview') ? agents_overview() : [] as $a) {
        $bad = ($a['last']['status'] ?? '') === 'problem' && !empty($a['open']);
        if (!empty($a['late']) || $bad) {
            $it[] = konzole_kokpit_item('provoz', 'must', 'Agent ' . $a['name'] . ($bad ? ' hlásí problém' : ' se zpozdil'),
                $bad ? mb_strimwidth(trim((string) $a['last']['summary']), 0, 160, '…') : 'Naposledy běžel ' . cz_datetime((string) $a['last']['created_at']) . '.', '/agenti#agent-' . $a['slug']);
        }
    }
    if (function_exists('cron_healthy') && !cron_healthy()) {
        $it[] = konzole_kokpit_item('provoz', 'must', 'Denní úlohy webů neběží',
            'Plánovač za posledních 26 hodin neproběhl – připomínky, hlídání a týdenní e-maily domům stojí.', '/zarizeni');
    }
    if ($sken = sken_problem()) {
        $it[] = konzole_kokpit_item('provoz', 'must', $sken[0], $sken[1], '/sken');
    }
    if (($copy = kopie_problem()) !== '') {
        $it[] = konzole_kokpit_item('provoz', 'must', 'Druhá kopie záloh nevzniká', $copy, '/zalohy');
    }
    if (($space = misto_state()) && $space['pct'] >= MISTO_WARN) {
        $it[] = konzole_kokpit_item('provoz', 'must', 'Na hostingu dochází místo: ' . $space['pct'] . ' %',
            $space['files_pct'] >= $space['disk_pct'] ? 'Blíží se limit počtu souborů. Podívejte se, co je tvoří.' : 'Blíží se limit velikosti. Podívejte se, co místo zabírá, a objednejte navýšení.', '/misto');
    }
    foreach (function_exists('agents_needing_you') ? agents_needing_you() : [] as $slug => $run) {
        $it[] = konzole_kokpit_item('podpora', 'must', 'Agent ' . AGENTS[$slug]['name'] . ' čeká na Vás',
            mb_strimwidth(trim((string) $run['summary']), 0, 160, '…'), '/agenti#agent-' . $slug);
    }
    foreach (function_exists('operator_todo') ? operator_todo() : [] as $t) {
        if (!$t['ready'] && !$t['parked'] && $t['priority']) {
            $it[] = konzole_kokpit_item('podpora', 'must', (string) $t['title'], mb_strimwidth(trim(strip_tags((string) $t['why'])), 0, 160, '…'), '/zarizeni#' . $t['key']);
        }
    }
    $deleting = count(array_filter(pq('SELECT * FROM tenants WHERE demo = 0 AND active = 1')->fetchAll(), fn($t) => ($t['delete_at'] ?? '') !== ''));
    if ($deleting > 0) {
        $it[] = konzole_kokpit_item('zakaznici', 'wait', $n($deleting, 'společenství žádá', 'společenství žádají', 'společenství žádá') . ' o smazání webu',
            'Web se smaže sám po uplynutí lhůty; do té doby lze žádost vzít zpět.', '/?vyber=mazani');
    }
    if (($o['numbers']['grace'] ?? 0) > 0) {
        $it[] = konzole_kokpit_item('obchod', 'wait', $n((int) $o['numbers']['grace'], 'dům je', 'domy jsou', 'domů je') . ' po splatnosti',
            'Předplatné vypršelo a běží lhůta na zaplacení.', '/?vyber=dluzi');
    }
    if ($c['proposals'] > 0) {
        $it[] = konzole_kokpit_item('podpora', 'wait', $n($c['proposals'], 'návrh zlepšení čeká', 'návrhy zlepšení čekají', 'návrhů zlepšení čeká') . ' na rozhodnutí',
            'Stavitel staví jen to, co schválíte.', '/navrhy');
    }
    // Dlouhodobé úkoly z „Co je potřeba zařídit“ sem nepatří – nečekají na akci teď; menu je ukazuje šedě jako „N ve frontě“.
    if ($c['law'] > 0) {
        $it[] = konzole_kokpit_item('podpora', 'wait', $n($c['law'], 'kandidát', 'kandidáti', 'kandidátů') . ' na legislativní novinku',
            'Po schválení se novinka ukáže výborům.', '/legislativa');
    }
    $launch = function_exists('launch_checklist') ? count(launch_checklist()) : 0;
    if ($launch > 0) {
        $it[] = konzole_kokpit_item('provoz', 'wait', $n($launch, 'údaj chybí', 'údaje chybí', 'údajů chybí') . ' v nastavení služby',
            'Bez nich nejsou úplné faktury nebo právní texty.', '/nastaveni#spusteni');
    }
    usort($it, fn($a, $b) => ($a['level'] === 'must' ? 0 : 1) <=> ($b['level'] === 'must' ? 0 : 1));   // stabilní: pořadí výše platí uvnitř úrovně
    return $it;
}

/** Cesta k platícímu zákazníkovi za posledních 30 dní; poslední dva kroky jsou současný stav, ne přírůstek. */
function konzole_kokpit_path(array $o): array
{
    $steps = [];
    if (function_exists('visits_funnel')) {
        try {
            foreach (visits_funnel(30)['steps'] as $s) {
                $steps[] = ['label' => $s['label'], 'n' => (int) $s['n'], 'hint' => 'za 30 dní'];
            }
        } catch (\Throwable $e) {
            $steps = [];
        }
    }
    $steps[] = ['label' => 'Zkoušejí', 'n' => (int) ($o['numbers']['trial'] ?? 0), 'hint' => 'právě teď'];
    $steps[] = ['label' => 'Platí', 'n' => (int) ($o['numbers']['paid_standard'] ?? 0) + (int) ($o['numbers']['paid_premium'] ?? 0), 'hint' => 'právě teď'];
    return $steps;
}

/** Co běží samo: [název, stav on|bad|off, věta]. $o = console_overview() (live, maint – nepovinné). */
function konzole_kokpit_auto(array $o = []): array
{
    $out = [];
    foreach (function_exists('agents_overview') ? agents_overview() : [] as $a) {
        $last = $a['last'] ?? null;
        $state = !$last ? 'off' : ((!empty($a['late']) || ($last['status'] === 'problem' && !empty($a['open']))) ? 'bad' : 'on');
        $out[] = ['Agent ' . $a['name'], $state, ($last ? 'naposledy ' . cz_datetime((string) $last['created_at']) . ' (' . (AGENT_RUN_STATUS[$last['status']] ?? $last['status']) . ')' : 'zatím neběžel')
            . ' · příště ' . $a['next']];
    }
    $cronAt = (int) pset('cron_last');
    $out[] = ['Denní úlohy webů', function_exists('cron_healthy') && cron_healthy() ? 'on' : ($cronAt ? 'bad' : 'off'),
        $cronAt ? 'naposledy ' . cz_datetime(date('Y-m-d H:i:s', $cronAt)) : 'zatím neběžely'];
    $up = function_exists('uptime_data') ? uptime_data() : null;
    if ($up) {
        $month = array_filter(array_column($up['monitors'], 'month'), fn($v) => $v !== null);
        $down = array_filter($up['monitors'], fn($m) => ($m['state'] ?? '') === 'down');
        $min = $month ? min($month) : null;
        $out[] = ['Měření dostupnosti', $down || ($min !== null && $min < UPTIME_TARGET) ? 'bad' : 'on',
            $down ? 'některý web je právě nedostupný' : ($min !== null ? 'tento měsíc ' . uptime_fmt($min) . ' (cíl ' . uptime_fmt(UPTIME_TARGET) . ')' : 'měří se, čísla za tento měsíc zatím nejsou')];
    } else {
        $out[] = ['Měření dostupnosti', 'off', 'čísla nejsou k dispozici'];
    }
    if (function_exists('hosting_watch_state')) {
        [$hState, $hText] = hosting_watch_state();
        $out[] = ['Odstávky a výpadky hostingu', $hState, $hText];
    }
    // Dříve samostatná karta Provoz na Přehledu: nasazení čeká na konec online shromáždění, ohlášené servisní okno.
    $out[] = ['Nasazování', !empty($o['live']) ? 'off' : 'on',
        !empty($o['live']) ? 'probíhá online shromáždění – nasazení počká, až skončí' : 'žádné online shromáždění neprobíhá, nasazení nic nebrzdí'];
    $maint = $o['maint'] ?? null;
    $out[] = ['Servisní okno', $maint ? 'on' : 'off',
        $maint ? 'ohlášené ' . cz_datetime((string) $maint['from']) . ' – ' . cz_datetime((string) $maint['to']) : 'žádné není ohlášené'];
    return $out;
}

/** Data kokpitu pro app/views/platform/_kokpit.php. $o = console_overview() (stačí 'numbers'). */
function konzole_kokpit(array $o): array
{
    $items = konzole_kokpit_items($o);
    return [
        'waiting' => array_slice($items, 0, KONZOLE_KOKPIT_MAX),
        'rest' => array_slice($items, KONZOLE_KOKPIT_MAX),
        'more' => max(0, count($items) - KONZOLE_KOKPIT_MAX),
        'all' => count($items),
        'path' => konzole_kokpit_path($o),
        'auto' => konzole_kokpit_auto($o),
        'version' => (string) ($o['version'] ?? ''),
    ];
}
