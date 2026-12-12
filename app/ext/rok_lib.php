<?php
declare(strict_types=1);

/*
 * Rok výboru na časové ose (12/2026): jeden pohled na 12 měsíců – co je hotové, co se blíží a co je po termínu.
 * Nic nového neukládá ani nehlídá; skládá to, co web už má: úkoly s termínem (včetně ročního kalendáře povinností),
 * revize, shromáždění a měsíční hlášení JMHZ. Povinnost ročního kalendáře, kterou výbor nezaložil jako úkol,
 * je na ose jako „nehlídá se“.
 */

/** Stav položky na ose => [popisek, třída semaforu]. */
const ROK_STATES = [
    'late' => ['Po termínu', 'must'],
    'plan' => ['Plánováno', 'wait'],
    'done' => ['Hotovo', 'done'],
    'past' => ['Proběhlo', 'done'],
    'todo' => ['Nehlídá se', 'skip'],
];
/** Zkratky měsíců na ose (červen a červenec se nesmí plést). */
const ROK_MONTHS_SHORT = ['led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];
/** Pořadí závažnosti (nejhorší stav měsíce určuje barvu na ose). */
const ROK_WORST = ['late', 'plan', 'todo', 'done', 'past'];

/**
 * Časová osa roku. Vrací ['year', 'months' => [1..12 => ['label', 'current', 'worst', 'items' => [...]]], 'counts' => stav => počet].
 * Položka: ['title', 'due', 'state', 'kind', 'href'].
 */
function rok_timeline(int $year, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $from = $year . '-01-01';
    $to = $year . '-12-31';
    $items = [];
    $add = function (string $title, string $due, string $state, string $kind, string $href) use (&$items): void {
        $items[] = ['title' => $title, 'due' => $due, 'state' => $state, 'kind' => $kind, 'href' => $href];
    };

    // Úkoly a usnesení s termínem (patří sem i úkoly založené z ročního kalendáře).
    $taskKeys = [];
    if (function_exists('task_ready') && ap_has('ukoly')) {
        task_ready();
        foreach (all("SELECT id, title, due_date, done FROM tasks WHERE due_date IS NOT NULL AND due_date >= ? AND due_date <= ? ORDER BY due_date", [$from, $to]) as $t) {
            $due = substr((string) $t['due_date'], 0, 10);
            $taskKeys[$t['title'] . '|' . $due] = true;
            $add((string) $t['title'], $due, (int) $t['done'] === 1 ? 'done' : ($due < $today ? 'late' : 'plan'), 'Úkol', '/admin/ukoly/' . (int) $t['id']);
        }
    }
    // Roční kalendář povinností: co výbor nezaložil jako úkol.
    $calHref = ap_on() && ap_calendar_year($today) === $year ? '/admin/autopilot/kalendar' : '/admin/autopilot';
    foreach (ap_calendar_items($year) as [$title, $due, $_note]) {
        if (!isset($taskKeys[$title . '|' . $due])) {
            $add($title, $due, 'todo', 'Roční povinnost', $calHref);
        }
    }
    // Revize: provedené v tomto roce a příští termín v tomto roce.
    if (ap_has('revize')) {
        foreach (all("SELECT title, last_date, next_date FROM maintenance ORDER BY title") as $m) {
            $last = substr((string) $m['last_date'], 0, 10);
            $next = substr((string) $m['next_date'], 0, 10);
            if ($last >= $from && $last <= $to) {
                $add('Revize: ' . $m['title'], $last, 'done', 'Revize', '/admin/revize');
            }
            if ($next >= $from && $next <= $to && $next !== $last) {
                $add('Revize: ' . $m['title'], $next, $next < $today ? 'late' : 'plan', 'Revize', '/admin/revize');
            }
        }
    }
    // Shromáždění.
    if (feature_on('terminy')) {
        foreach (all('SELECT title, event_date FROM events WHERE ' . ap_meeting_sql() . ' AND event_date >= ? AND event_date <= ? ORDER BY event_date', [$from, $to]) as $ev) {
            $d = substr((string) $ev['event_date'], 0, 10);
            $add((string) $ev['title'], $d, $d < $today ? 'past' : 'plan', 'Shromáždění', '/admin/shromazdeni');
        }
    }
    // JMHZ: každý měsíc do 20. dne za předchozí měsíc (jen když SVJ vyplácí odměny).
    if (setting('ap_jmhz', '0') === '1') {
        $open = [];
        foreach (ap_src_jmhz($today) as $it) {
            $open[(string) $it['due']] = true;
        }
        $hidden = ap_jmhz_open($today);
        for ($mth = 1; $mth <= 12; $mth++) {
            $due = sprintf('%04d-%02d-%02d', $year, $mth, AP_JMHZ_DAY);
            if ($due < '2026-04-01') {
                continue;
            }
            $prev = AP_MONTHS[($mth + 10) % 12];
            $state = $due >= $today ? 'plan' : (isset($open[$due]) && $hidden ? 'late' : 'past');
            $add('JMHZ za ' . $prev, $due, $state, 'Odměny výboru', '/admin/autopilot');
        }
    }

    // Pasport domu: konec platnosti energetického průkazu a výročí pojistné smlouvy.
    if (function_exists('pasport_get')) {
        $pas = pasport_get();
        if ($pas['penb_do'] >= $from && $pas['penb_do'] <= $to) {
            $add('Konec platnosti energetického průkazu', $pas['penb_do'], $pas['penb_do'] < $today ? 'late' : 'plan', 'Pasport domu', '/admin/revize/pasport-domu');
        }
        if ($pas['pojisteni_vyroci'] !== '') {
            $md = substr($pas['pojisteni_vyroci'], 5, 5) === '02-29' ? '02-28' : substr($pas['pojisteni_vyroci'], 5, 5);
            $add('Výročí pojištění domu', $year . '-' . $md, $year . '-' . $md < $today ? 'past' : 'plan', 'Pasport domu', '/admin/revize/pasport-domu');
        }
    }

    usort($items, fn($a, $b) => [$a['due'], $a['title']] <=> [$b['due'], $b['title']]);
    $months = [];
    $counts = array_fill_keys(array_keys(ROK_STATES), 0);
    for ($mth = 1; $mth <= 12; $mth++) {
        $months[$mth] = ['label' => AP_MONTHS[$mth - 1], 'current' => substr($today, 0, 7) === sprintf('%04d-%02d', $year, $mth), 'worst' => '', 'items' => []];
    }
    foreach ($items as $n => $it) {
        $it['n'] = $n;
        $mth = (int) substr($it['due'], 5, 2);
        $months[$mth]['items'][] = $it;
        $counts[$it['state']]++;
        $w = $months[$mth]['worst'];
        if ($w === '' || array_search($it['state'], ROK_WORST, true) < array_search($w, ROK_WORST, true)) {
            $months[$mth]['worst'] = $it['state'];
        }
    }
    return ['year' => $year, 'months' => $months, 'counts' => $counts, 'today' => $today];
}
/** Je hlášení JMHZ za minulý měsíc ještě otevřené? (Výbor ho v „Co je potřeba“ neoznačil jako vyřízené.) */
function ap_jmhz_open(string $today): bool
{
    foreach (ap_items($today) as $it) {
        if (str_starts_with((string) $it['key'], 'jmhz:')) {
            return true;
        }
    }
    return false;
}

/** Rozměry vodorovné osy (jednotky SVG): šířka, levý okraj, délka linky, rozteč bodů nad sebou, poloměr bodu. */
const ROK_AXIS = ['w' => 900, 'x0' => 30, 'len' => 840, 'step' => 18, 'r' => 6.5];

/**
 * Vodorovná osa roku pro SVG: body podle data (ty, které by se překryly, se skládají nad sebe), začátky měsíců a značka „dnes“.
 * Vrací ['h', 'y' (linka), 'dots' => [['x', 'y', 'state', 'n', 'label']], 'months' => [['x', 'xm', 'n']], 'today' => x | null].
 */
function rok_axis(array $t): array
{
    $year = (int) $t['year'];
    $days = (int) date('z', mktime(0, 0, 0, 12, 31, $year)) + 1;
    $x = fn(string $date): float => round(ROK_AXIS['x0'] + ((int) date('z', strtotime($date))) / $days * ROK_AXIS['len'], 1);
    $dots = [];
    $last = [];   // úroveň => x posledního bodu
    foreach ($t['months'] as $m) {
        foreach ($m['items'] as $it) {
            $px = $x($it['due']);
            $level = 0;
            while (isset($last[$level]) && $px - $last[$level] < ROK_AXIS['r'] * 2 + 3) {
                $level++;
            }
            $last[$level] = $px;
            $dots[] = ['x' => $px, 'level' => $level, 'state' => $it['state'], 'n' => $it['n'],
                'label' => cz_date($it['due']) . ' · ' . $it['title'] . ' · ' . ROK_STATES[$it['state']][0]];
        }
    }
    $levels = $last ? max(array_keys($last)) + 1 : 1;
    $y = 34 + $levels * ROK_AXIS['step'];
    foreach ($dots as &$d) {
        $d['y'] = $y - 16 - $d['level'] * ROK_AXIS['step'];
    }
    unset($d);
    $months = [];
    for ($mth = 1; $mth <= 12; $mth++) {
        $a = $x(sprintf('%04d-%02d-01', $year, $mth));
        $b = $mth < 12 ? $x(sprintf('%04d-%02d-01', $year, $mth + 1)) : ROK_AXIS['x0'] + ROK_AXIS['len'];
        $months[] = ['x' => $a, 'xm' => round(($a + $b) / 2, 1), 'n' => $mth];
    }
    $today = substr((string) $t['today'], 0, 4) === (string) $year ? $x((string) $t['today']) : null;
    return ['h' => $y + 40, 'y' => $y, 'dots' => $dots, 'months' => $months, 'today' => $today];
}
