<?php
declare(strict_types=1);

/*
 * Kokpit správce (partnerský portál → Přehled správy, 12/2026): po přihlášení jedna obrazovka přes všechny domy ve správě,
 * která říká, co udělat jako první. Skládá jen to, co portál už umí zjistit (partner_calendar(), house_dashboard(),
 * billing_state(), partner_open_payment(), žádosti obyvatel) – nic neukládá a nikam nevolá. Vzhled sdílí s kokpitem
 * výboru a provozovatele (.kok-*).
 *
 *  - Čeká na Vás: jediný seznam úkolů – konkrétní věci s domem, nejdřív po termínu, pak tento týden. Prvních
 *    PARTNER_KOKPIT_MAX je vidět hned, zbytek pod „Další položky“; počet v nadpisu je počet všech položek.
 * Pod kokpitem zůstávají jen čísla a tabulka domů (app/views/partner/overview.php). Karty oblastí se semaforem
 * (12/2026 zrušeny) opakovaly položky z Čeká na Vás, nebo jen říkaly „V pořádku“.
 */
const PARTNER_KOKPIT_MAX = 6;
const PARTNER_KOKPIT_AREAS = ['hlaseni', 'terminy', 'domy', 'fakturace'];   // druh položky (oblast portálu); karty oblastí už nejsou
const PARTNER_KOKPIT_LEVEL = ['late' => 'Po termínu', 'week' => 'Tento týden', 'wait' => 'Čeká'];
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
    if ($open && $open['status'] === 'pending' && shop_shown()) {
        $add('fakturace', 'week', 'Zálohová faktura čeká na zaplacení', 'Po připsání platby se předplatné domů prodlouží o rok.', '/fakturace#platba');
    }
    foreach ($active as $h) {
        if (!(int) ($h['partner_billing'] ?? 0) || !shop_shown()) {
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
    return [
        'waiting' => array_slice($items, 0, PARTNER_KOKPIT_MAX),
        'rest' => array_slice($items, PARTNER_KOKPIT_MAX),
        'more' => max(0, count($items) - PARTNER_KOKPIT_MAX),
        'all' => count($items),
        'houses' => count(array_filter($houses, fn($h) => ($h['partner_status'] ?? '') === 'active')),
    ];
}

/**
 * Čísla v menu portálu: [adresa položky => kolik věcí čeká], u Přehledu součet. Stejné položky jako Čeká na Vás; počítá se nejvýš jednou
 * za KOKPIT_BELL_TTL (prochází databáze všech domů), Přehled správy a každé uložení je přepočítá.
 */
function partner_menu_counts(array $partner, ?array $items = null): array
{
    $c = $_SESSION['partner_menu'] ?? null;
    if ($items === null && is_array($c) && $c['p'] === (int) $partner['id'] && time() - (int) $c['at'] < KOKPIT_BELL_TTL) {
        return $c['n'];
    }
    try {
        if ($items === null) {
            $rows = [];
            foreach (partner_tenants((int) $partner['id']) as $h) {
                $rows[] = ['unassigned' => (int) tenant_pdo($h['slug'])->query("SELECT COUNT(*) FROM tickets WHERE status <> 'done' AND assignee_id = 0")->fetchColumn()];
            }
            $items = partner_kokpit_items($partner, partner_tenants((int) $partner['id'], ''), $rows);
        }
        // Věc z konkrétního domu vede rovnou do domu; v menu patří k Hlášení z domů nebo ke Kalendáři.
        $n = ceka_by_path(array_map(fn($i) => ['href' => ['hlaseni' => '/hlaseni', 'terminy' => '/kalendar'][$i['area']] ?? $i['href']], $items));
        $n['/prehled'] = count($items);
    } catch (\Throwable $e) {
        error_log('SVJ partner, čísla v menu: ' . $e->getMessage());
        $n = [];
    }
    $_SESSION['partner_menu'] = ['p' => (int) $partner['id'], 'at' => time(), 'n' => $n];
    return $n;
}
