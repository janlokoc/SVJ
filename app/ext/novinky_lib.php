<?php
declare(strict_types=1);

/*
 * Novinky a verze služby (11/2026): change log v app/changelog_data.php (zápis s každým nasazením do produkce),
 * verze RRRR.MM.DD.N, veřejná stránka /novinky na webu služby a „Co je nového“ v administraci domu (štítek s počtem
 * novinek od poslední návštěvy). Servisní okno: provozovatel ho ohlásí v konzoli (maint_from/maint_to/maint_note),
 * od 24 hodin předem do konce okna se ukazuje pruh na všech stránkách.
 */

$GLOBALS['EXT_ADMIN_NAV']['/admin/novinky'] = ['Co je nového', 'Správa webu'];

/** Poslední automatický test přístupnosti (axe-core, WCAG 2.1 AA) – stránka /pristupnost. Při novém testu aktualizovat. */
const ACCESSIBILITY_TESTED = '2026-12-02';

/** Do Novinek patří jen nové funkce a opravy chyb (ne ceny, edice a způsob provozu). */
const CHANGELOG_KINDS = ['new' => 'Novinka', 'fix' => 'Oprava'];

/** Záznamy change logu (nejnovější první). Na produkci bez těch, které jsou zatím jen na stagingu. */
function changelog(?bool $withPending = null): array
{
    static $all = null;
    $all ??= (array) require __DIR__ . '/../changelog_data.php';
    $withPending ??= function_exists('is_staging') && is_staging();
    return array_values(array_filter($all, fn($r) => $withPending || empty($r['pending'])));
}
const CHANGELOG_MONTHS = ['', 'Leden', 'Únor', 'Březen', 'Duben', 'Květen', 'Červen', 'Červenec', 'Srpen', 'Září', 'Říjen', 'Listopad', 'Prosinec'];

/**
 * Novinky po dnech (12/2026): verze téhož dne (….1, ….2, ….3) jsou sloučené do jednoho bloku.
 * Vrací [['date', 'id' (kotva), 'rows', 'versions' (popisek verzí), 'new', 'fix', 'unseen'], …], nejnovější první.
 * $unseen = kolik prvních vydání správce ještě neviděl (den dostane štítek „nové“). Dny se nesbalují, jen celé měsíce.
 */
function changelog_days(array $rows, int $unseen = 0): array
{
    $days = [];
    foreach (array_values($rows) as $i => $r) {
        $d = (string) ($r['date'] ?? '');
        $days[$d] ??= ['date' => $d, 'id' => 'den-' . $d, 'rows' => [], 'versions' => '', 'new' => 0, 'fix' => 0, 'unseen' => 0];
        $days[$d]['rows'][] = $r + ['is_new' => $i < $unseen];
        $days[$d]['unseen'] += $i < $unseen ? 1 : 0;
        foreach ((array) ($r['items'] ?? []) as $it) {
            $k = ($it[0] ?? '') === 'fix' ? 'fix' : 'new';
            $days[$d][$k]++;
        }
    }
    $days = array_values($days);
    foreach ($days as $i => &$day) {
        $v = array_column($day['rows'], 'version');   // nejnovější první
        $day['versions'] = count($v) > 1 ? 'Verze ' . end($v) . ' až ' . $v[0] : 'Verze ' . ($v[0] ?? '');
    }
    unset($day);
    return $days;
}
/**
 * Novinky po měsících: jeden blok na měsíc, v něm dny. [['label' => 'Prosinec 2026', 'id', 'days', 'new', 'fix', 'open', 'unseen'], …].
 * Rozbalený je jen poslední měsíc a měsíce s vydáním, které správce ještě neviděl.
 */
function changelog_months(array $days): array
{
    $out = [];
    foreach ($days as $day) {
        $ym = substr($day['date'], 0, 7);
        $out[$ym] ??= ['label' => (CHANGELOG_MONTHS[(int) substr($ym, 5, 2)] ?? $ym) . ' ' . substr($ym, 0, 4), 'id' => 'mesic-' . $ym, 'days' => [], 'new' => 0, 'fix' => 0, 'open' => false, 'unseen' => 0];
        $out[$ym]['days'][] = $day;
        foreach (['new', 'fix', 'unseen'] as $k) {
            $out[$ym][$k] += $day[$k];
        }
    }
    $out = array_values($out);
    foreach ($out as $i => &$m) {
        $m['open'] = $i === 0 || $m['unseen'] > 0;
    }
    unset($m);
    return $out;
}
/** Od tohoto dne musí mít zápis s novinkou snímek ('image' => [soubor, popis]), nebo výslovně 'image' => false (rozhodnutí provozovatele 23. 12. 2026). */
const CHANGELOG_IMAGE_FROM = '2026-12-24';
/** Snímek k vydání: ['src' => adresa, 'alt', 'w', 'h'], nebo null (bez snímku či soubor chybí). Cesta je uvnitř assets/. */
function changelog_image(array $r): ?array
{
    $img = $r['image'] ?? null;
    if (!is_array($img) || !preg_match('~^(help|novinky|landing)/[a-z0-9-]+\.(jpg|png)$~', (string) ($img[0] ?? ''))) {
        return null;
    }
    $file = __DIR__ . '/../../assets/' . $img[0];
    $size = is_file($file) ? @getimagesize($file) : false;
    return $size ? ['src' => asset($img[0]), 'alt' => (string) ($img[1] ?? ''), 'w' => (int) $size[0], 'h' => (int) $size[1]] : null;
}
/** „3 novinky“, „1 oprava“ – počty do souhrnu dne. */
function changelog_count_label(int $n, string $kind): string
{
    $w = $kind === 'fix' ? ['oprava', 'opravy', 'oprav'] : ['novinka', 'novinky', 'novinek'];
    return $n . ' ' . ($n === 1 ? $w[0] : ($n >= 2 && $n <= 4 ? $w[1] : $w[2]));
}
/** Verze běžící služby (nejnovější záznam change logu). */
function app_version(): string
{
    return (string) (changelog()[0]['version'] ?? '');
}
/** Je zápis verze platný? RRRR.MM.DD.N, datum odpovídá. */
function changelog_version_ok(array $r): bool
{
    return (bool) preg_match('/^(\d{4})\.(\d{2})\.(\d{2})\.(\d+)$/', (string) ($r['version'] ?? ''), $m)
        && sprintf('%s-%s-%s', $m[1], $m[2], $m[3]) === ($r['date'] ?? '') && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[4] >= 1;
}
/** Kolik verzí je novějších než $seen (pro štítek „Co je nového“); prázdné $seen = nikdy neviděl → 0 (nový uživatel nemá být zahlcený). */
function changelog_unseen(string $seen): int
{
    if ($seen === '') {
        return 0;
    }
    return count(array_filter(changelog(), fn($r) => version_compare((string) $r['version'], $seen, '>')));
}

// ---------- „Co je nového“ v administraci domu ----------

function novinky_seen_key(int $userId): string
{
    return 'novinky_seen_' . $userId;
}
/** Kolik novinek správce ještě neviděl; první návštěva administrace si zapamatuje aktuální verzi. */
function novinky_unseen_for(array $u): int
{
    $seen = setting(novinky_seen_key((int) $u['id']));
    if ($seen === '') {
        novinky_mark_seen($u);
        return 0;
    }
    return changelog_unseen($seen);
}
function novinky_mark_seen(array $u): void
{
    $v = app_version();
    if ($v === '') {
        return;
    }
    q('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [novinky_seen_key((int) $u['id']), $v]);
    setting('__reset');
}

// ---------- Servisní okno ----------

/** Ohlášené servisní okno, které se má teď ukazovat (od 24 h předem do konce): ['from', 'to', 'note'], nebo null. */
function maintenance_window(?int $now = null): ?array
{
    if (!function_exists('pset') || !function_exists('platform_enabled') || !platform_enabled()) {
        return null;
    }
    $from = pset('maint_from');
    $to = pset('maint_to');
    if ($from === '' || $to === '' || ($tFrom = strtotime($from)) === false || ($tTo = strtotime($to)) === false || $tTo <= $tFrom) {
        return null;
    }
    $now ??= time();
    return $now >= $tFrom - 86400 && $now <= $tTo ? ['from' => $from, 'to' => $to, 'note' => pset('maint_note')] : null;
}
/** Pruh se servisním oknem (HTML), nebo ''. */
function maintenance_bar(): string
{
    $w = maintenance_window();
    $host = function_exists('hosting_bar') ? hosting_bar() : '';   // odstávka hostingu se ukáže i vedle našeho okna
    if (!$w) {
        return $host;
    }
    $from = strtotime($w['from']);
    $to = strtotime($w['to']);
    $when = cz_date(date('Y-m-d', $from)) . ' ' . date('G:i', $from) . '–' . (date('Y-m-d', $from) === date('Y-m-d', $to) ? date('G:i', $to) : cz_date(date('Y-m-d', $to)) . ' ' . date('G:i', $to));
    return '<div class="maint-bar" role="status"><strong>Servisní okno ' . e($when) . ':</strong> web může být krátce nedostupný.' . ($w['note'] !== '' ? ' ' . e($w['note']) : '') . '</div>' . $host;
}

// ---------- Probíhající online shromáždění (do produkce se nenasazuje) ----------

/** Poznamená, že se v tomto domě dnes někdo připojil ke shromáždění online – konzole pak nemusí otevírat databáze všech domů. */
function meeting_live_mark(): void
{
    if (TENANT !== '') {
        @mkdir(ROOT_STORAGE . '/live', 0700, true);
        @touch(ROOT_STORAGE . '/live/' . TENANT);
    }
}
/** Probíhá teď v některém domě online nebo hybridní shromáždění (někdo je připojený)? Jen ano/ne, bez údajů domu. */
function meeting_live_anywhere(): bool
{
    if (!function_exists('platform_db') || !function_exists('tenant_pdo')) {
        return false;
    }
    $today = date('Y-m-d');
    foreach (glob(ROOT_STORAGE . '/live/*') ?: [] as $file) {   // jen domy, kde se dnes někdo připojil (meeting_live_mark)
        $slug = basename($file);
        if (date('Y-m-d', (int) @filemtime($file)) !== $today) {
            @unlink($file);
            continue;
        }
        if (!tenant_row($slug)) {
            continue;
        }
        try {
            $pdo = tenant_pdo((string) $slug);
            if (!db_has_table($pdo, 'hybrid_attendance')) {
                continue;
            }
            $st = $pdo->prepare("SELECT 1 FROM hybrid_attendance WHERE joined_at >= ? AND left_at = '' LIMIT 1");
            $st->execute([$today]);
            if ($st->fetchColumn()) {
                return true;
            }
        } catch (Throwable $e) {
            continue;
        }
    }
    return false;
}
