<?php
declare(strict_types=1);

/*
 * Úkoly ze zápisu (AI blok H; edice Standard, funkce 'ukoly') – u zápisu schůze výboru a zápisu shromáždění.
 *
 * - Bez AI (bez tokenů): každé přijaté usnesení → úkol s vazbou na bod schůze výboru (cm_item_id) nebo na usnesení
 *   shromáždění (motion_id). Usnesení, ke kterému úkol už je, se nenabízí znovu.
 * - S AI jen na klepnutí „Navrhnout úkoly ze zápisu“: model dostane ořezaný text zápisu (nejvýše ZU_MAX_INPUT znaků),
 *   jména lidí, kteří mohou úkoly řešit (bez e-mailů), a očíslované body / usnesení. Vrátí řádky „úkol | kdo | termín | bod“;
 *   správce zaškrtne, které založit. Řídí se hlavním vypínačem AI domu (ai_available) a měsíční kvótou;
 *   stejný text se v jedné relaci podruhé neposílá (výsledek se pamatuje).
 * - Ukázkový web (DEMO): AI se nevolá – návrh se sestaví bez AI z usnesení a vět typu „zajistí… do 15. 12.“ (poznámka „ukázka“).
 */

const ZU_MAX_INPUT = 6000;
const ZU_MAX_TASKS = 15;
const ZU_INSTRUCTION = 'Z textu zápisu níže vypiš úkoly, které z jednání vyplývají – co je potřeba zařídit. '
    . 'Každý úkol napiš na samostatný řádek přesně ve tvaru: úkol | kdo | termín | bod. '
    . '„úkol“: krátce, co udělat, začni slovesem (nejvýše 120 znaků). '
    . '„kdo“: jméno přesně ze seznamu lidí v kontextu, jen když text výslovně říká, že to má udělat ta osoba; jinak nech prázdné. '
    . '„termín“: datum RRRR-MM-DD, jen když je v textu (relativní termín převeď podle data jednání); jinak prázdné. '
    . '„bod“: číslo bodu z kontextu, ke kterému úkol patří; jinak prázdné. '
    . 'Nevypisuj nic jiného – žádný úvod, číslování ani odrážky. Nejvýše 15 úkolů. Nic nevymýšlej. Když žádný úkol nevyplývá, vrať jen slovo ŽÁDNÉ.';
/** Věty, které v ukázce bez AI vypadají jako úkol. */
const ZU_DEMO_VERBS = '/\b(zajistí|zajistit|zařídí|zařídit|připraví|připravit|objedná|objednat|osloví|oslovit|pošle|poslat|prověří|prověřit|nechá|vyřídí|předloží)\b/iu';

/** AI návrh je na tomto webu k dispozici (hlavní vypínač AI domu, klíč, edice s úkoly). Na ukázce se ukazuje vždy (bez AI). */
function zu_ai_on(): bool
{
    if (!empty($GLOBALS['DEMO'])) {
        return true;
    }
    return function_exists('ai_available') && ai_available() && (!function_exists('plan_has') || plan_has('ukoly'));
}

/** Text bez nadbytečných mezer, oříznutý na $max znaků (šetří tokeny). */
function zu_trim(string $text, int $max = ZU_MAX_INPUT): string
{
    $text = trim(preg_replace(['~[^\S\n]+~u', '~\n\s*\n+~u'], [' ', "\n\n"], str_replace("\r", '', $text)));
    return mb_strlen($text) > $max ? mb_substr($text, 0, $max) . ' …' : $text;
}

/**
 * Podklady pro úkoly ze zápisu: [title, date, source, back, text, points => [n => [label, link]], resolutions => [[title, link, source, exists]]], nebo null.
 * $kind 'schuze' (schůze výboru) nebo 'shromazdeni' (termín shromáždění); u shromáždění se text zápisu neukládá – přijde z formuláře.
 */
function zu_source(string $kind, int $id, string $postedText = ''): ?array
{
    task_ready();
    if ($kind === 'schuze' && function_exists('cm_get')) {
        $m = cm_get($id);
        if (!$m) {
            return null;
        }
        $att = cm_attendance($id);
        $src = ['kind' => $kind, 'id' => $id, 'title' => $m['title'] . ' ' . cz_date($m['meet_date']), 'date' => $m['meet_date'],
            'source' => 'Schůze výboru ' . cz_date($m['meet_date']), 'back' => '/admin/schuze-vyboru/' . $id, 'points' => [], 'resolutions' => []];
        $parts = [];
        $have = array_flip(array_map('intval', array_column(all('SELECT cm_item_id FROM task_meta WHERE cm_item_id > 0'), 'cm_item_id')));
        foreach (cm_items($id) as $i => $it) {
            $n = $i + 1;
            $src['points'][$n] = ['label' => $it['title'], 'link' => ['cm_item_id' => (int) $it['id']]];
            $r = cm_result((int) $it['id'], $att);
            $parts[] = "$n. " . $it['title'] . ($it['body'] !== '' ? "\n" . $it['body'] : '')
                . ($it['resolution'] !== '' ? "\nNávrh usnesení: " . $it['resolution'] . ' (' . $r['verdict'] . ')' : '');
            if ($it['resolution'] !== '' && $r['passed']) {
                $src['resolutions'][] = ['title' => mb_substr($it['resolution'], 0, 250), 'link' => ['cm_item_id' => (int) $it['id']], 'point' => $n,
                    'source' => $src['source'] . ': ' . $it['title'], 'exists' => isset($have[(int) $it['id']])];
            }
        }
        if (trim($m['notes']) !== '') {
            $parts[] = "Průběh jednání:\n" . $m['notes'];
        }
        $src['text'] = zu_trim(implode("\n\n", $parts));
        return $src;
    }
    if ($kind === 'shromazdeni') {
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]);
        if (!$ev) {
            return null;
        }
        $src = ['kind' => $kind, 'id' => $id, 'title' => $ev['title'] . ' ' . cz_date($ev['event_date']), 'date' => $ev['event_date'],
            'source' => 'Usnesení shromáždění ' . cz_date($ev['event_date']) . ' (' . $ev['title'] . ')', 'back' => '/admin/terminy/' . $id . '/zapis', 'points' => [], 'resolutions' => []];
        $have = array_flip(array_map('intval', array_column(all('SELECT motion_id FROM task_meta WHERE motion_id > 0'), 'motion_id')));
        $n = 0;
        foreach (all('SELECT * FROM meeting_motions WHERE event_id = ? ORDER BY sort, id', [$id]) as $mo) {
            $src['points'][++$n] = ['label' => $mo['title'], 'link' => ['motion_id' => (int) $mo['id']]];
            $res = $mo['status'] === 'closed' && $mo['result'] ? (array) json_decode((string) $mo['result'], true) : [];
            if (!empty($res['passed'])) {
                $src['resolutions'][] = ['title' => mb_substr($mo['title'], 0, 250), 'link' => ['motion_id' => (int) $mo['id']], 'point' => $n, 'source' => $src['source'], 'exists' => isset($have[(int) $mo['id']])];
            }
        }
        // Hlasování (per rollam / online) přiřazené k termínu: přijaté body po skončení hlasování.
        foreach (all('SELECT * FROM polls WHERE event_id = ? ORDER BY id', [$id]) as $p) {
            if (poll_state($p) !== 'closed') {
                continue;
            }
            foreach (poll_results((int) $p['id'])['items'] as $it) {
                if ($it['passed']) {
                    $source = 'Usnesení – hlasování „' . $p['title'] . '“';
                    $src['resolutions'][] = ['title' => mb_substr($it['question'], 0, 250), 'link' => [], 'point' => 0, 'source' => mb_substr($source, 0, 250),
                        'exists' => (bool) val('SELECT 1 FROM tasks WHERE source = ? AND title = ?', [mb_substr($source, 0, 250), mb_substr($it['question'], 0, 250)])];
                }
            }
        }
        $text = str_replace('Sem doplňte průběh jednání, přednesené zprávy a diskuzi.', '', $postedText);
        $src['text'] = zu_trim(($ev['program'] !== '' && trim($text) !== '' ? "Program:\n" . $ev['program'] . "\n\n" : '') . $text);
        return $src;
    }
    return null;
}

/** Kontext pro model: datum, jména řešitelů (bez kontaktů) a očíslované body. */
function zu_context(array $src, array $people): string
{
    $lines = ['Datum jednání: ' . $src['date'], 'Lidé, kteří mohou úkoly řešit: ' . implode('; ', array_column($people, 'name'))];
    if ($src['points']) {
        $lines[] = $src['kind'] === 'schuze' ? 'Body programu:' : 'Usnesení (návrhy) shromáždění:';
        foreach ($src['points'] as $n => $p) {
            $lines[] = $n . '. ' . mb_substr($p['label'], 0, 150);
        }
    }
    return implode("\n", $lines);
}

/** Osoba ze seznamu podle jména z textu (celé jméno, nebo jednoznačné příjmení); 0 = nenalezena. */
function zu_person(string $name, array $people): int
{
    $name = trim(havarie_norm($name));
    if ($name === '') {
        return 0;
    }
    foreach ($people as $p) {
        if (havarie_norm($p['name']) === $name) {
            return (int) $p['id'];
        }
    }
    $words = preg_split('/\s+/', $name);
    $hits = [];
    foreach ($people as $p) {
        $parts = preg_split('/\s+/', havarie_norm($p['name']));
        $surname = end($parts);
        if ($surname !== '' && mb_strlen($surname) > 2 && in_array($surname, $words, true)) {
            $hits[] = (int) $p['id'];
        }
    }
    return count($hits) === 1 ? $hits[0] : 0;
}

/** Odpověď modelu → návrhy [title, assignee_id, due_date, point]. */
function zu_parse(string $out, array $people, int $points): array
{
    $items = [];
    $seen = [];
    foreach (preg_split('~\R~u', $out) as $line) {
        $line = trim(preg_replace('~^\s*(?:[-*•]|\d+[.)])\s*~u', '', $line));
        if ($line === '' || mb_strtoupper($line) === 'ŽÁDNÉ') {
            continue;
        }
        $f = array_map('trim', explode('|', $line)) + ['', '', '', ''];
        $title = mb_substr(trim($f[0], " \t*"), 0, 250);
        $key = havarie_norm($title);
        if ($title === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $point = ctype_digit($f[3]) && (int) $f[3] >= 1 && (int) $f[3] <= $points ? (int) $f[3] : 0;
        $items[] = ['title' => $title, 'assignee_id' => zu_person($f[1], $people), 'due_date' => valid_date($f[2]) ? $f[2] : '', 'point' => $point];
        if (count($items) >= ZU_MAX_TASKS) {
            break;
        }
    }
    return $items;
}

/** Datum v textu („do 15. 12. 2026“, „15.12.“) → RRRR-MM-DD; rok chybí = rok jednání (nebo další, je-li datum dřív). */
function zu_date_in(string $text, string $base): string
{
    if (!preg_match('~\b(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})?~u', $text, $m)) {
        return '';
    }
    $year = $m[3] ?? '';
    $year = $year !== '' ? (int) $year : (int) substr($base, 0, 4);
    $d = sprintf('%04d-%02d-%02d', $year, (int) $m[2], (int) $m[1]);
    if (($m[3] ?? '') === '' && $d < $base) {
        $d = sprintf('%04d-%02d-%02d', $year + 1, (int) $m[2], (int) $m[1]);
    }
    return valid_date($d) ? $d : '';
}

/** Ukázka bez AI: přijatá usnesení a věty „kdo zajistí co (do kdy)“ ze zápisu. */
function zu_demo_items(array $src, array $people): array
{
    $items = [];
    foreach ($src['resolutions'] as $r) {
        if (!$r['exists']) {
            $items[] = ['title' => $r['title'], 'assignee_id' => 0, 'due_date' => '', 'point' => (int) $r['point']];
        }
    }
    foreach (preg_split('~(?<=[.!?])\s+(?=\p{Lu})|\n+~u', $src['text']) as $s) {
        $s = trim($s);
        if ($s === '' || !preg_match(ZU_DEMO_VERBS, $s)) {
            continue;
        }
        $who = 0;
        foreach ($people as $p) {
            $parts = preg_split('/\s+/', havarie_norm($p['name']));
            if (str_contains(havarie_norm($s), havarie_norm($p['name'])) || (mb_strlen((string) end($parts)) > 2 && preg_match('/\b' . preg_quote((string) end($parts), '/') . '\b/', havarie_norm($s)))) {
                $who = (int) $p['id'];
                break;
            }
        }
        $items[] = ['title' => mb_substr(rtrim($s, '.'), 0, 250), 'assignee_id' => $who, 'due_date' => zu_date_in($s, $src['date']), 'point' => 0];
    }
    $out = [];
    foreach ($items as $it) {
        $out[havarie_norm($it['title'])] ??= $it;
    }
    return array_slice(array_values($out), 0, ZU_MAX_TASKS);
}

/**
 * Návrh úkolů ze zápisu (na klepnutí). Vrací ['items' => [...], 'demo' => bool] nebo ['error' => …].
 * Hlídá hlavní vypínač AI, edici, kvótu; stejný text v jedné relaci podruhé neposílá.
 */
function zu_propose(array $src, array $people): array
{
    if (trim($src['text']) === '' && !$src['resolutions']) {
        return ['error' => 'Zápis je zatím prázdný – nejdřív doplňte průběh jednání.'];
    }
    if (!empty($GLOBALS['DEMO'])) {
        return ['items' => zu_demo_items($src, $people), 'demo' => true];
    }
    if (!function_exists('ai_available') || !ai_available()) {
        return ['error' => 'AI pomocník není na tomto webu zapnutý. Úkoly můžete založit z přijatých usnesení níže.'];
    }
    if (function_exists('plan_has') && !plan_has('ukoly')) {
        return ['error' => 'Úkoly jsou součástí edice Standard.'];
    }
    if (trim($src['text']) === '') {
        return ['error' => 'Zápis je zatím prázdný – nejdřív doplňte průběh jednání. Úkoly z přijatých usnesení založíte i bez AI níže.'];
    }
    $context = zu_context($src, $people);
    $hash = md5($src['kind'] . $src['id'] . "\n" . $context . "\n" . $src['text']);
    if (isset($_SESSION['zu_cache'][$hash])) {
        return ['items' => $_SESSION['zu_cache'][$hash], 'demo' => false, 'cached' => true];
    }
    if ($quota = ai_quota_error()) {
        return ['error' => $quota];
    }
    $r = ai_text_call(ZU_INSTRUCTION . "\n\nSpolečenství: " . site('full'), 'ukoly', $src['text'], $context);
    if (isset($r['message'])) {
        ai_count_use($r['message'], 'Úkoly a usnesení ze zápisu');
        ai_track_tokens($r['message']);
    }
    if (isset($r['error'])) {
        return ['error' => $r['error']];
    }
    $items = zu_parse((string) $r['text'], $people, count($src['points']));
    $_SESSION['zu_cache'] = array_slice((array) ($_SESSION['zu_cache'] ?? []), -4, null, true) + [$hash => $items];
    return ['items' => $items, 'demo' => false];
}

/**
 * Založí zaškrtnuté úkoly: $rows = [[on, title, assignee_id, due_date, point], …]. Vazba podle bodu (bod schůze / usnesení),
 * zdroj „Schůze výboru …“ / „Usnesení shromáždění …“. Vrací [počet založených, chyby].
 */
function zu_create(array $src, array $rows): array
{
    $n = 0;
    $errors = [];
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['on'])) {
            continue;
        }
        [$d, $err] = task_validate(['title' => $row['title'] ?? '', 'assignee_id' => $row['assignee_id'] ?? 0, 'due_date' => $row['due_date'] ?? '',
            'source' => (string) ($row['source'] ?? '') !== '' ? $row['source'] : $src['source'], 'remind_days' => TASK_REMIND_DEFAULT]);
        if ($err) {
            $errors[] = '„' . mb_substr((string) ($row['title'] ?? ''), 0, 60) . '“: ' . implode(' ', $err);
            continue;
        }
        $point = (int) ($row['point'] ?? 0);
        task_save($d, 0, $src['points'][$point]['link'] ?? []);
        $n++;
    }
    return [$n, $errors];
}

/** Založí úkoly z vybraných přijatých usnesení (indexy do $src['resolutions']); už založené přeskočí. */
function zu_create_resolutions(array $src, array $picked): int
{
    $rows = [];
    foreach ($picked as $i) {
        $r = $src['resolutions'][(int) $i] ?? null;
        if ($r && !$r['exists']) {
            $rows[] = ['on' => 1, 'title' => $r['title'], 'source' => $r['source'], 'point' => (int) $r['point']];
        }
    }
    return zu_create($src, $rows)[0];
}

/** Začátek formuláře „Navrhnout úkoly“: POST s tokenem; na ukázkovém webu GET (ukázka bez AI, nic se neukládá). */
function zu_ai_form_open(string $act, string $attrs = ''): string
{
    return !empty($GLOBALS['DEMO'])
        ? '<form method="get" action="' . $act . '"' . $attrs . '><input type="hidden" name="navrh" value="1">'
        : '<form method="post" action="' . $act . '"' . $attrs . '>' . csrf_field() . '<input type="hidden" name="do" value="ai">';
}

/** Tlačítka u zápisu (schůze výboru / shromáždění). Nic, když web nemá úkoly nebo jde o kontrolní komisi. */
function zu_buttons(string $kind, int $id): string
{
    if (!function_exists('task_ready') || (function_exists('plan_has') && !plan_has('ukoly')) || is_audit()) {
        return '';
    }
    $act = url('/admin/ukoly/ze-zapisu/' . $kind . '/' . $id);
    $out = '<div class="zu-buttons no-print">';
    if (zu_ai_on()) {
        $out .= zu_ai_form_open($act, $kind === 'shromazdeni' ? ' class="inline-form" data-zu-minutes' : ' class="inline-form"') . '<input type="hidden" name="text" value="">'
            . '<button class="btn btn-small" type="submit">Navrhnout úkoly ze zápisu</button></form> ';
    }
    $out .= '<a class="btn btn-small btn-ghost" href="' . $act . '">Úkoly z přijatých usnesení</a>';
    $out .= '<p class="hint">' . (zu_ai_on() ? 'Návrh úkolů napíše AI pomocník z textu zápisu (jedno použití); vy pak vyberete, které založit. ' : '')
        . 'Úkoly z přijatých usnesení založíte i bez AI.</p></div>';
    return $out;
}
