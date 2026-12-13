<?php
declare(strict_types=1);

/*
 * Kokpit správce (partnerský portál → Přehled správy, 12/2026): po přihlášení jedna obrazovka přes všechny domy ve správě,
 * která říká, co udělat jako první. Skládá jen to, co portál už umí zjistit (partner_calendar(), house_dashboard(),
 * billing_state(), partner_open_payment(), žádosti obyvatel) – nic neukládá a nikam nevolá. Vzhled sdílí s kokpitem
 * výboru a provozovatele (.kok-*).
 *
 *  - Čeká na Vás: nejvýš PARTNER_KOKPIT_MAX konkrétních věcí s domem, nejdřív po termínu, pak tento týden.
 *  - Čtyři oblasti se semaforem (Hlášení, Revize a termíny, Žádosti a domy, Fakturace).
 */
const PARTNER_KOKPIT_MAX = 6;
const PARTNER_KOKPIT_AREAS = ['hlaseni' => ['Hlášení z domů', '/hlaseni'], 'terminy' => ['Revize a termíny', '/kalendar'],
    'domy' => ['Žádosti a domy', '/zadosti'], 'fakturace' => ['Fakturace', '/fakturace']];
const PARTNER_KOKPIT_LEVEL = ['late' => 'Po termínu', 'week' => 'Tento týden', 'wait' => 'Čeká', 'ok' => 'V pořádku'];
const PARTNER_KOKPIT_RANK = ['late' => 0, 'week' => 1, 'wait' => 2];

/** Kolik žádostí obyvatel čeká na vyřízení ve všech domech (stejný zdroj jako stránka Žádosti obyvatel). */
function partner_kokpit_requests(array $houses): int
{
    $n = 0;
    foreach ($houses as $h) {
        try {
            $pdo = tenant_pdo($h['slug']);
            if (function_exists('zadost_ready')) {
                zadost_ready($pdo);
                $n += (int) $pdo->query("SELECT COUNT(*) FROM zadosti WHERE status = 'new'")->fetchColumn();
            }
        } catch (\Throwable $e) {
            error_log('SVJ partner, kokpit – žádosti domu ' . $h['slug'] . ': ' . $e->getMessage());
        }
    }
    return $n;
}

/**
 * Věci k řešení: [area, level late|week|wait, title, why, href, due]. $houses = všechny domy partnera (i čekající na souhlas),
 * $rows = řádky Přehledu správy (['h' => dům] + house_dashboard()), $today pro testy.
 */
function partner_kokpit_items(array $partner, array $houses, array $rows, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $week = date('Y-m-d', strtotime($today . ' +7 day'));
    $active = array_values(array_filter($houses, fn($h) => ($h['partner_status'] ?? '') === 'active'));
    $it = [];
    $add = function (string $area, string $level, string $title, string $why, string $href, string $due = '') use (&$it): void {
        $it[] = compact('area', 'level', 'title', 'why', 'href', 'due');
    };
    $n = fn(int $x, string $a, string $b, string $m) => $x . ' ' . ($x === 1 ? $a : ($x >= 2 && $x <= 4 ? $b : $m));
    // Konkrétní termíny z domů: hlášení a revize po termínu nebo do týdne.
    foreach (partner_calendar($active, $today, $week . ' 23:59') as $c) {   // konec hlasování má i čas
        if (!in_array($c['kind'], ['revize', 'zavada', 'hlasovani'], true)) {
            continue;
        }
        $href = '/domy/' . $c['slug'] . '/vstoupit' . ($c['k'] !== '' ? '?' . (str_starts_with($c['k'], 'zavada=') ? $c['k'] : 'k=' . $c['k']) : '');
        $add($c['kind'] === 'zavada' ? 'hlaseni' : 'terminy', $c['late'] ? 'late' : 'week', (string) $c['title'],
            $c['house'] . ' · ' . PARTNER_CAL_KINDS[$c['kind']], $href, substr((string) $c['date'], 0, 10));
    }
    $unassigned = array_sum(array_column($rows, 'unassigned'));
    if ($unassigned > 0) {
        $add('hlaseni', 'wait', $n($unassigned, 'hlášení nemá', 'hlášení nemají', 'hlášení nemá') . ' řešitele', 'Dokud hlášení nikdo nepřevezme, obyvatel nedostane odpověď.', '/hlaseni');
    }
    $requests = partner_kokpit_requests($active);
    if ($requests > 0) {
        $add('domy', 'wait', $n($requests, 'žádost obyvatele čeká', 'žádosti obyvatel čekají', 'žádostí obyvatel čeká') . ' na vyřízení', 'Žádosti ze všech domů na jednom místě.', '/zadosti');
    }
    $pending = array_values(array_filter($houses, fn($h) => ($h['partner_status'] ?? '') === 'pending'));
    if ($pending) {
        $add('domy', 'wait', $n(count($pending), 'dům čeká', 'domy čekají', 'domů čeká') . ' na souhlas výboru',
            'Správu musí potvrdit výbor domu: ' . implode(', ', array_slice(array_column($pending, 'name'), 0, 3)) . (count($pending) > 3 ? '…' : '') . '.', '/');
    }
    $open = partner_open_payment((int) $partner['id']);
    if ($open && $open['status'] === 'pending') {
        $add('fakturace', 'week', 'Zálohová faktura čeká na zaplacení', 'Po připsání platby se předplatné domů prodlouží o rok.', '/fakturace#platba');
    }
    foreach ($active as $h) {
        if (!(int) ($h['partner_billing'] ?? 0)) {
            continue;
        }
        $b = billing_state($h);
        if ($b['mode'] === 'grace') {
            $add('fakturace', 'late', $h['name'] . ': předplatné je po splatnosti', 'Dům přejde do edice Zdarma, pokud předplatné neobnovíte.', '/fakturace', (string) $b['until']);
        } elseif (in_array($b['mode'], ['paid', 'trial'], true) && $b['until'] !== '' && (int) $b['days'] <= 14) {
            $add('fakturace', 'week', $h['name'] . ': ' . ($b['mode'] === 'trial' ? 'zkušební doba' : 'předplatné') . ' končí', 'Obnovíte ve Fakturaci jednou fakturou za všechny domy.', '/fakturace', (string) $b['until']);
        }
    }
    usort($it, fn($a, $b) => [PARTNER_KOKPIT_RANK[$a['level']], $a['due'] === '' ? '9999' : $a['due']] <=> [PARTNER_KOKPIT_RANK[$b['level']], $b['due'] === '' ? '9999' : $b['due']]);
    return $it;
}

/** Data kokpitu pro app/views/partner/_kokpit.php. */
function partner_kokpit(array $partner, array $houses, array $rows, ?string $today = null): array
{
    $items = partner_kokpit_items($partner, $houses, $rows, $today);
    $areas = [];
    foreach (PARTNER_KOKPIT_AREAS as $key => [$label, $href]) {
        $mine = array_values(array_filter($items, fn($i) => $i['area'] === $key));
        $areas[$key] = ['label' => $label, 'href' => $href, 'count' => count($mine), 'top' => $mine[0] ?? null, 'level' => $mine ? $mine[0]['level'] : 'ok'];
    }
    return [
        'waiting' => array_slice($items, 0, PARTNER_KOKPIT_MAX),
        'more' => max(0, count($items) - PARTNER_KOKPIT_MAX),
        'all' => count($items),
        'areas' => $areas,
        'houses' => count(array_filter($houses, fn($h) => ($h['partner_status'] ?? '') === 'active')),
    ];
}
