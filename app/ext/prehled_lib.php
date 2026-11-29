<?php
declare(strict_types=1);

/*
 * Přehled administrace (/admin): kompletní stav domu na jedné obrazovce.
 * admin_dash() sbírá čísla ze všech částí, které dům má (edice + zapnuté funkce). Každá část je samostatná:
 * chyba nebo chybějící tabulka v jedné neshodí ostatní (vrátí null a karta se nezobrazí). Žádná AI, jen data webu.
 * Grafy jsou SVG s atributy (žádné inline styly – CSP).
 * Upozornění na Přehledu jde skrýt („Příště nezobrazovat“): dash_hidden()/dash_hide(), pro každého správce zvlášť;
 * upozornění s podpisem ($sig, např. termíny revizí) se vrátí, když se obsah změní.
 */

const DASH_MONTHS = ['led', 'úno', 'bře', 'dub', 'kvě', 'čer', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];

/** Bezpečné spuštění jedné části přehledu: chyba = null (karta se nezobrazí), do protokolu serveru. */
function dash_try(callable $fn)
{
    try {
        return $fn();
    } catch (Throwable $e) {
        error_log('SVJ web, přehled: ' . $e->getMessage());
        return null;
    }
}

/** Posledních $n měsíců jako ['Y-m' => 'led'] od nejstaršího. */
function dash_months(int $n, string $today): array
{
    $out = [];
    $base = strtotime(substr($today, 0, 7) . '-01');
    for ($i = $n - 1; $i >= 0; $i--) {
        $t = strtotime("-$i months", $base);
        $out[date('Y-m', $t)] = DASH_MONTHS[(int) date('n', $t) - 1];
    }
    return $out;
}

function admin_dash(?string $today = null): array
{
    $today ??= date('Y-m-d');
    $d = ['today' => $today];
    $d['todo'] = dash_try(fn() => dash_todo($today));
    $d['tickets'] = dash_try(fn() => feature_on('zavady') ? dash_tickets($today) : null);
    $d['money'] = dash_try(fn() => function_exists('plan_has') && plan_has('platby') && feature_on('platby') ? dash_money($today) : null);
    $d['fund'] = dash_try(fn() => plan_has('plan-oprav') && function_exists('modf_fund_settings') ? dash_fund() : null);
    $d['invoices'] = dash_try(fn() => plan_has('vydaje') && function_exists('vyd_ready') ? dash_invoices($today) : null);
    $d['revize'] = dash_try(fn() => dash_revize($today));
    $d['upcoming'] = dash_try(fn() => house_dashboard(db(), 30, true)['upcoming'] ?? []);
    $d['people'] = dash_try(fn() => dash_people());
    $d['comms'] = dash_try(fn() => dash_comms($today));
    $d['polls'] = dash_try(fn() => feature_on('hlasovani') ? dash_polls() : null);
    $d['water'] = dash_try(fn() => plan_has('odecty') && feature_on('odecty') ? dash_water($today) : null);
    $d['tasks'] = dash_try(fn() => plan_has('ukoly') && function_exists('task_list') ? dash_tasks() : null);
    $d['ai'] = dash_try(fn() => function_exists('ai_available') && ai_available() ? ['used' => ai_used(), 'limit' => (int) ai_settings()['limit'], 'credits' => ai_credits()] : null);
    return $d;
}

/** Co je potřeba (autopilot): počty a prvních 5 položek, doporučení od AI, je-li. */
function dash_todo(string $today): ?array
{
    if (!function_exists('ap_items')) {
        return null;
    }
    $items = ap_items($today);
    return ['counts' => ap_counts($items), 'items' => array_slice($items, 0, 5), 'brief' => function_exists('ap_brief') ? ap_brief($today) : null];
}

/** Závady: podle stavu, stáří otevřených a 12 měsíců nové / vyřešené. */
function dash_tickets(string $today): array
{
    ticket_ready();
    $by = ['new' => 0, 'in_progress' => 0];
    foreach (all("SELECT status, COUNT(*) n FROM tickets WHERE status <> 'done' GROUP BY status") as $r) {
        $by[$r['status']] = (int) $r['n'];
    }
    $age = ['do 7 dní' => 0, '8–30 dní' => 0, 'přes 30 dní' => 0];
    foreach (all("SELECT created_at FROM tickets WHERE status <> 'done'") as $r) {
        $days = (int) floor((strtotime($today) - strtotime(substr((string) $r['created_at'], 0, 10))) / 86400);
        $age[$days <= 7 ? 'do 7 dní' : ($days <= 30 ? '8–30 dní' : 'přes 30 dní')]++;
    }
    $months = dash_months(12, $today);
    $from = array_key_first($months) . '-01';
    $series = [];
    foreach ($months as $ym => $label) {
        $series[$ym] = ['label' => $label, 'a' => 0, 'b' => 0];
    }
    foreach (all('SELECT substr(created_at, 1, 7) ym, COUNT(*) n FROM tickets WHERE created_at >= ? GROUP BY ym', [$from]) as $r) {
        if (isset($series[$r['ym']])) {
            $series[$r['ym']]['a'] = (int) $r['n'];
        }
    }
    foreach (all("SELECT substr(updated_at, 1, 7) ym, COUNT(*) n FROM tickets WHERE status = 'done' AND updated_at >= ? GROUP BY ym", [$from]) as $r) {
        if (isset($series[$r['ym']])) {
            $series[$r['ym']]['b'] = (int) $r['n'];
        }
    }
    $late = 0;
    foreach (all("SELECT * FROM tickets WHERE status <> 'done'") as $t) {
        $late += function_exists('ticket_overdue') && ticket_overdue($t) ? 1 : 0;
    }
    return ['open' => array_sum($by), 'by' => $by, 'age' => $age, 'late' => $late, 'series' => array_values($series)];
}

/** Platby: předpis měsíčně, nedoplatky (po započtení plateb z banky) a letošní měsíce předpis vs. přijato. */
function dash_money(string $today): ?array
{
    $prescribed = (float) val('SELECT COALESCE(SUM(prescribed), 0) FROM unit_accounts');
    $paidSince = function_exists('bank_paid_since') ? bank_paid_since() : [];
    $debt = 0.0;
    $debtUnits = 0;
    foreach (all('SELECT unit_id, balance FROM unit_accounts') as $r) {
        $b = (float) $r['balance'] + (float) ($paidSince[(int) $r['unit_id']] ?? 0);
        if ($b < -0.5) {
            $debt += -$b;
            $debtUnits++;
        }
    }
    if ($prescribed <= 0 && $debtUnits === 0) {
        return null;
    }
    $year = substr($today, 0, 4);
    $received = [];
    if (function_exists('bank_ready')) {
        bank_ready();
        foreach (all("SELECT substr(tx_date, 1, 7) ym, SUM(amount) s FROM bank_tx WHERE amount > 0 AND tx_date >= ? AND unit_id > 0 GROUP BY ym", [$year . '-01-01']) as $r) {
            $received[$r['ym']] = (float) $r['s'];
        }
    }
    $series = [];
    // Rozběhnutý měsíc jen tehdy, když už v něm nějaké platby přišly (jinak by vypadal jako nezaplacený).
    $lastMonth = (int) substr($today, 5, 2) - (isset($received[substr($today, 0, 7)]) ? 0 : 1);
    for ($m = 1; $m <= $lastMonth; $m++) {
        $ym = $year . '-' . sprintf('%02d', $m);
        $series[] = ['label' => DASH_MONTHS[$m - 1], 'a' => $prescribed, 'b' => $received[$ym] ?? 0.0];
    }
    $paidYear = array_sum($received);
    return ['prescribed' => $prescribed, 'debt' => $debt, 'debt_units' => $debtUnits, 'series' => $received ? $series : [],
        'paid_year' => $paidYear, 'expected_year' => $prescribed * count($series)];
}

/** Fond oprav: zůstatek, měsíční příjem a první rok, kdy by podle plánu oprav šel do mínusu. */
function dash_fund(): ?array
{
    $s = modf_fund_settings();
    if ((float) ($s['balance'] ?? 0) == 0.0 && (float) ($s['monthly'] ?? 0) == 0.0) {
        return null;
    }
    $units = (int) val('SELECT COUNT(*) FROM units');
    $monthly = function_exists('modf_fund_monthly_total') ? modf_fund_monthly_total($s, $units) : (float) ($s['monthly'] ?? 0);
    $negative = null;
    $years = [];
    if (function_exists('modf_fund_projection') && function_exists('modf_repairs')) {
        $p = modf_fund_projection($s, modf_repairs(), $units);
        $negative = $p['first_negative'] ?? null;
        $years = array_slice(array_map(fn($y) => ['label' => (string) $y['year'], 'v' => (float) $y['end']], (array) ($p['years'] ?? [])), 0, 10);
    }
    return ['balance' => (float) $s['balance'], 'date' => (string) ($s['balance_date'] ?? ''), 'monthly' => (float) $monthly, 'negative' => $negative, 'years' => $years];
}

/** Faktury: neuhrazené, po splatnosti, ke schválení a letošní výdaje po kategoriích. */
function dash_invoices(string $today): array
{
    vyd_ready();
    $unpaid = all("SELECT due_on, amount, approval FROM vyd_invoices WHERE status = 'unpaid'");
    $late = array_filter($unpaid, fn($v) => (string) $v['due_on'] !== '' && $v['due_on'] < $today);
    $sum = vyd_summary((int) substr($today, 0, 4));
    $cats = array_values(array_filter($sum['cats'] ?? [], fn($c) => (float) $c['sum'] > 0));
    usort($cats, fn($a, $b) => $b['sum'] <=> $a['sum']);
    return ['unpaid' => count($unpaid), 'unpaid_sum' => array_sum(array_column($unpaid, 'amount')), 'late' => count($late),
        'late_sum' => array_sum(array_column($late, 'amount')), 'pending' => count(array_filter($unpaid, fn($v) => $v['approval'] === 'pending')),
        'year_total' => (float) ($sum['total'] ?? 0), 'cats' => array_slice($cats, 0, 5)];
}

/** Revize: po termínu, do 30 dní, nejbližší a otevřené nálezy. */
function dash_revize(string $today): array
{
    $soonDate = date('Y-m-d', strtotime($today . ' +30 days'));
    $late = (int) val('SELECT COUNT(*) FROM maintenance WHERE next_date IS NOT NULL AND next_date <> \'\' AND next_date < ?', [$today]);
    $soon = all('SELECT id, title, next_date FROM maintenance WHERE next_date IS NOT NULL AND next_date >= ? AND next_date <= ? ORDER BY next_date', [$today, $soonDate]);
    $total = (int) val('SELECT COUNT(*) FROM maintenance');
    $findings = function_exists('revf_counts') && plan_has('revize') ? revf_counts($today) : null;
    return ['total' => $total, 'late' => $late, 'soon' => $soon, 'findings' => $findings];
}

/** Lidé a jednotky: kolik jednotek má na webu aspoň jeden účet, čekající žádosti a pozvánky. */
function dash_people(): array
{
    $units = (int) val('SELECT COUNT(*) FROM units');
    $covered = (int) val('SELECT COUNT(DISTINCT uu.unit_id) FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1');
    $accounts = (int) val('SELECT COUNT(*) FROM users WHERE active = 1');
    $active30 = (int) val("SELECT COUNT(*) FROM users WHERE active = 1 AND last_login_at >= datetime('now', 'localtime', '-30 days')");
    $invites = (int) val("SELECT COUNT(*) FROM users WHERE invite_hash IS NOT NULL AND invite_hash <> ''");
    return ['units' => $units, 'covered' => min($covered, $units), 'accounts' => $accounts, 'active30' => $active30, 'invites' => $invites,
        'join' => function_exists('join_pending_count') ? join_pending_count() : 0];
}

/** Komunikace za 90 dní: aktuality, rozeslané e-maily a podíl otevřených. */
function dash_comms(string $today): array
{
    $from = date('Y-m-d', strtotime($today . ' -90 days'));
    $posts = (int) val('SELECT COUNT(*) FROM posts WHERE published_at >= ?', [$from]);
    $last = (string) val('SELECT MAX(published_at) FROM posts');
    $mail = one('SELECT COUNT(*) n, COALESCE(SUM(sent_count), 0) sent FROM mailings WHERE sent_at >= ?', [$from]) ?? ['n' => 0, 'sent' => 0];
    $open = val('SELECT ROUND(100.0 * SUM(r.opened_at IS NOT NULL) / NULLIF(COUNT(*), 0)) FROM mailing_recipients r JOIN mailings m ON m.id = r.mailing_id WHERE m.tracked = 1 AND m.sent_at >= ?', [$from]);
    return ['posts' => $posts, 'last_post' => $last, 'mailings' => (int) $mail['n'], 'sent' => (int) $mail['sent'], 'open' => $open === null || $open === false ? null : (int) $open];
}

/** Hlasování: otevřená a naplánovaná s účastí. */
function dash_polls(): array
{
    $out = [];
    foreach (all('SELECT * FROM polls WHERE published = 1 ORDER BY closes_at') as $p) {
        $state = poll_state($p);
        if ($state === 'closed') {
            continue;
        }
        $r = $state === 'open' ? poll_results((int) $p['id']) : null;
        $out[] = ['id' => (int) $p['id'], 'title' => $p['title'], 'state' => $state, 'closes' => (string) $p['closes_at'], 'turnout' => $r ? (float) $r['turnout'] : 0.0];
    }
    return array_slice($out, 0, 4);
}

/** Spotřeba vody v domě po měsících (studená + teplá) za 12 měsíců a nová upozornění na neobvyklou spotřebu. */
function dash_water(string $today): ?array
{
    $ids = array_map('intval', array_column(all('SELECT id FROM units'), 'id'));
    if (!$ids) {
        return null;
    }
    $m = monthly_consumption($ids, 12);
    if (!$m) {
        return null;
    }
    $series = [];
    foreach (array_reverse($m, true) as $ym => $rows) {
        $sum = 0.0;
        foreach ($rows as $r) {
            $sum += in_array($r[1], ['sv', 'tv'], true) ? (float) $r[3] : 0.0;   // monthly_consumption: [jednotka, druh, měřidlo, spotřeba, stav]
        }
        $series[] = ['label' => DASH_MONTHS[(int) substr((string) $ym, 5, 2) - 1], 'a' => round($sum, 1)];
    }
    $alerts = function_exists('spot_ready') ? (function () { spot_ready(); return (int) val("SELECT COUNT(*) FROM spot_alerts WHERE created_at >= datetime('now', 'localtime', '-30 days')"); })() : 0;
    return array_sum(array_column($series, 'a')) > 0 ? ['series' => $series, 'alerts' => $alerts] : null;
}

/** Úkoly výboru: otevřené, po termínu a nejbližší schůze výboru. */
function dash_tasks(): array
{
    task_ready();
    [, $counts] = task_list('otevrene', (int) (user()['id'] ?? 0));
    return ['open' => (int) ($counts['otevrene'] ?? 0), 'late' => (int) ($counts['po-terminu'] ?? 0), 'mine' => (int) ($counts['moje'] ?? 0),
        'meeting' => function_exists('cm_next') && plan_has('schuze-vyboru') ? cm_next() : null];
}

// ---------- Grafy (SVG, bez inline stylů) ----------

/**
 * Sloupcový graf: $series = [['label', 'a', 'b'?]], dva sloupce vedle sebe (a = světlejší „předpis/nové“, b = plný).
 * $fmt formátuje hodnotu pro popisky (title). Vrací <svg> s role="img" a popisem $desc.
 */
function dash_bars_svg(array $series, string $desc, ?callable $fmt = null, bool $pair = true): string
{
    $fmt ??= fn($v) => (string) $v;
    $n = max(1, count($series));
    $W = 600;
    $H = 200;
    $top = 10;
    $base = 172;
    $max = 0.0;
    foreach ($series as $s) {
        $max = max($max, (float) $s['a'], (float) ($s['b'] ?? 0));
    }
    $max = $max > 0 ? $max : 1.0;
    $slot = $W / $n;
    $bw = $pair ? min(18, $slot * .32) : min(30, $slot * .55);
    $out = '<svg class="dsh-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e($desc) . '" preserveAspectRatio="none">';
    foreach ([0.25, 0.5, 0.75, 1] as $g) {
        $y = round($base - ($base - $top) * $g, 1);
        $out .= '<line class="dsh-grid" x1="0" x2="' . $W . '" y1="' . $y . '" y2="' . $y . '"></line>';
    }
    foreach (array_values($series) as $i => $s) {
        $cx = $slot * $i + $slot / 2;
        $vals = $pair ? [['a', $cx - $bw - 1], ['b', $cx + 1]] : [['a', $cx - $bw / 2]];
        foreach ($vals as [$k, $x]) {
            $v = (float) ($s[$k] ?? 0);
            $h = round(($base - $top) * $v / $max, 1);
            $out .= '<rect class="dsh-bar dsh-bar-' . $k . '" x="' . round($x, 1) . '" y="' . round($base - $h, 1) . '" width="' . round($bw, 1) . '" height="' . max(0.0, $h) . '" rx="3"><title>'
                . e($s['label'] . ': ' . $fmt($v)) . '</title></rect>';
        }
        $out .= '<text class="dsh-x" x="' . round($cx, 1) . '" y="192" text-anchor="middle">' . e($s['label']) . '</text>';
    }
    return $out . '<line class="dsh-axis" x1="0" x2="' . $W . '" y1="' . $base . '" y2="' . $base . '"></line></svg>';
}

/** Vodorovný ukazatel 0–100 % (SVG). */
function dash_meter_svg(float $pct, string $label, string $tone = ''): string
{
    $w = round(max(0, min(100, $pct)) * 2, 1);
    return '<svg class="dsh-meter' . ($tone !== '' ? ' is-' . $tone : '') . '" viewBox="0 0 200 8" role="img" aria-label="' . e($label) . '" preserveAspectRatio="none">'
        . '<rect class="dsh-meter-bg" x="0" y="0" width="200" height="8" rx="4"></rect><rect class="dsh-meter-fg" x="0" y="0" width="' . $w . '" height="8" rx="4"></rect></svg>';
}

function dash_czk(float $v): string
{
    return abs($v) >= 1000000 ? number_format($v / 1000000, 2, ',', "\u{a0}") . "\u{a0}mil.\u{a0}Kč" : number_format($v, 0, ',', "\u{a0}") . "\u{a0}Kč";
}

// ---------- Skrytá upozornění („Příště nezobrazovat“) ----------

/** Klíče upozornění, která jde na Přehledu skrýt. */
const DASH_NOTICES = ['2fa' => 'dvoufázové ověření', 'revize' => 'blížící se revize'];

/** Skryl si tento správce upozornění $key? S podpisem: jen dokud se obsah ($sig) nezmění. */
function dash_hidden(string $key, string $sig = ''): bool
{
    $uid = (int) (user()['id'] ?? 0);
    $v = setting('dash_hide_' . $key . '_' . $uid);
    return $v !== '' && ($sig === '' || $v === md5($sig));
}
/** $sigHash = md5 podpisu z formuláře (dash_hide_form), '' = skrýt natrvalo. */
function dash_hide(string $key, string $sigHash = ''): void
{
    $uid = (int) (user()['id'] ?? 0);
    $sigHash = preg_match('/^[a-f0-9]{32}$/', $sigHash) ? $sigHash : '1';
    q('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['dash_hide_' . $key . '_' . $uid, $sigHash]);
    setting('__reset');
}
/** Formulář „Příště nezobrazovat“ do upozornění. */
function dash_hide_form(string $key, string $sig = ''): string
{
    return '<form method="post" action="' . url('/admin/prehled/skryt') . '" class="dash-hide">' . csrf_field()
        . '<input type="hidden" name="key" value="' . e($key) . '"><input type="hidden" name="sig" value="' . e($sig === '' ? '' : md5($sig)) . '">'
        . '<button class="link" type="submit">Příště nezobrazovat</button></form>';
}
