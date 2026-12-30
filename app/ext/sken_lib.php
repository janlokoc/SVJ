<?php
declare(strict_types=1);

/*
 * Denní sken zranitelností (12/2026): výsledek posílá GitHub Actions (sken.yml, tools/sken) na /cron/<klíč>/sken.
 * Konzole (Provoz → Sken zranitelností) ukazuje nálezy, veřejná stránka /bezpecnost jen datum, výsledek a rozsah.
 * Podrobnosti otevřeného nálezu se nikdy nezveřejňují. Část, která neproběhla, se nevydává za čistou.
 */
const SKEN_PARTS = ['kod' => 'Program webu', 'knihovny' => 'Knihovny', 'web' => 'Nastavení webu zvenku'];
const SKEN_MAX_BYTES = 200000;
const SKEN_KEEP = 60;          // kolik posledních běhů si web pamatuje
const SKEN_STALE = 3 * 86400;  // starší sken už veřejně neuvádíme a konzole upozorní

/** Uloží přijatý výsledek. Nálezy drží jen u posledního běhu, u starších stačí počet. */
function sken_receive(string $body, ?int $now = null): bool
{
    $in = strlen($body) <= SKEN_MAX_BYTES ? json_decode($body, true) : null;
    if (!is_array($in) || !is_array($in['parts'] ?? null)) {
        return false;
    }
    $run = ['at' => $now ?? time(), 'ok' => true, 'count' => 0, 'parts' => []];
    $findings = [];
    foreach (SKEN_PARTS as $k => $_) {
        $p = $in['parts'][$k] ?? null;
        if (!is_array($p) || !is_bool($p['ok'] ?? null) || !is_int($p['checked'] ?? null) || !is_array($p['findings'] ?? null)) {
            return false;
        }
        $ok = $p['ok'] && $p['checked'] > 0;
        $run['ok'] = $run['ok'] && $ok;
        $run['count'] += count($p['findings']);
        $run['parts'][$k] = ['ok' => $ok, 'checked' => max(0, $p['checked']), 'count' => count($p['findings'])];
        foreach (array_slice($p['findings'], 0, 50) as $f) {
            $s = fn(string $key, int $max) => is_string($f[$key] ?? null) ? mb_substr($f[$key], 0, $max) : '';
            $findings[] = ['part' => $k, 'title' => $s('title', 160), 'where' => $s('where', 200), 'detail' => $s('detail', 600)];
        }
    }
    pset_save('sken_nalezy', (string) json_encode($findings, JSON_UNESCAPED_UNICODE));
    pset_save('sken_behy', (string) json_encode(array_slice([$run, ...sken_runs()], 0, SKEN_KEEP)));
    return true;
}
/** Uložené běhy, nejnovější první. */
function sken_runs(): array
{
    return json_decode(pset('sken_behy'), true) ?: [];
}
/** Nálezy posledního běhu: [['part', 'title', 'where', 'detail'], …]. */
function sken_findings(): array
{
    return json_decode(pset('sken_nalezy'), true) ?: [];
}
/** Co je se skenem potřeba řešit: [nadpis, vysvětlení], nebo null. Dokud sken nikdy neběžel, nic nehlásí. */
function sken_problem(?int $now = null): ?array
{
    $r = sken_runs()[0] ?? null;
    return match (true) {
        $r === null => null,
        $r['count'] > 0 => ['Sken zranitelností něco našel (' . $r['count'] . ')', 'Nález je potřeba posoudit a opravit, nebo označit jako planý poplach.'],
        $r['at'] < ($now ?? time()) - SKEN_STALE => ['Sken zranitelností neběží', 'Naposledy proběhl ' . cz_datetime(date('Y-m-d H:i:s', $r['at'])) . '.'],
        !$r['ok'] => ['Sken zranitelností neproběhl celý', 'Část kontroly se poslední noc nepovedla. Obvykle se spraví sama další nocí.'],
        default => null,
    };
}
/**
 * Co smí vidět veřejnost: ['at', 'clean', 'parts' => [klíč => počet zkontrolovaných]]. Neúplný běh bez nálezu se
 * přeskočí (platí poslední úplný); když žádný dost čerstvý není, null a oddíl se na stránce neukáže.
 */
function sken_public(?int $now = null): ?array
{
    foreach (sken_runs() as $r) {
        if ($r['at'] < ($now ?? time()) - SKEN_STALE) {
            break;
        }
        if ($r['ok'] || $r['count'] > 0) {
            return ['at' => $r['at'], 'clean' => $r['count'] === 0, 'parts' => array_map(fn($p) => $p['checked'], $r['parts'])];
        }
    }
    return null;
}
