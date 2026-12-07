<?php
declare(strict_types=1);

/*
 * Kompas – celé testy „naostro“ (čtyřleté obory, 9. ročník): stavba, čas a bodování podle pravidel jednotné přijímací zkoušky.
 *
 * Pravidla hodnocení (CERMAT, Hodnocení didaktických testů JPZ): jen celé body, žádné záporné; výběr z možností vše nebo nic;
 * svazek dichotomických úloh se boduje jako celek podle počtu správných podúloh; přiřazování po podúlohách; uspořádání vše
 * nebo nic; otevřená úloha s více dílčími odpověďmi = maximum minus chyby (chybějící i nadbytečná odpověď je chyba); široce
 * otevřené a konstrukční úlohy hodnotí u zkoušky člověk – tady si je řešitel boduje sám podle vzorového řešení.
 *
 * Cvičné testy: app/ext/kompas_testy/{id}.php (vlastní úlohy). Oficiální testy: app/ext/kompas_oficialni.php – jen odkazy
 * na web CERMAT a body za úlohy; body po úlohách zapisuje rodič podle oficiálního klíče.
 */

const KOMPAS_FORMAT = [
    'M' => ['items' => 16, 'points' => 50, 'minutes' => 70, 'aids' => 'pouze psací a rýsovací potřeby'],
    'CJ' => ['items' => 30, 'points' => 50, 'minutes' => 60, 'aids' => 'psací potřeby'],
];
const KOMPAS_TOPICS = [
    'M' => ['Čísla a počty', 'Zlomky', 'Výrazy', 'Rovnice', 'Procenta', 'Poměr a úměrnost', 'Slovní úlohy', 'Rovinné útvary', 'Konstrukční úlohy', 'Tělesa', 'Data a grafy', 'Nestandardní úlohy'],
    'CJ' => ['Pravopis', 'Porozumění textu', 'Slovní zásoba', 'Tvarosloví', 'Skladba', 'Sloh a komunikace', 'Literatura'],
];
const KOMPAS_ITEM_TYPES = ['choice', 'dich', 'match', 'order', 'open', 'wide'];
const KOMPAS_CERMAT_URL = 'https://prijimacky.cermat.cz';
/** O kolik sekund po limitu se odevzdání ještě přijme (pomalé připojení); déle = test se uzavře s tím, co bylo uloženo. */
const KOMPAS_GRACE = 90;

// ---------- Cvičné testy ----------

/** Všechny cvičné testy [id => test]; soubor s chybou stavby se nenačte (hlídá unit test). */
function kompas_exams(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (glob(__DIR__ . '/kompas_testy/*.php') ?: [] as $f) {
            $t = require $f;
            if (is_array($t) && ($t['id'] ?? '') === basename($f, '.php') && kompas_exam_problems($t) === []) {
                $cache[$t['id']] = $t;
            }
        }
        ksort($cache);
    }
    return $cache;
}
function kompas_exam(string $id): ?array
{
    return kompas_exams()[$id] ?? null;
}

const KOMPAS_SVG_ELEMENTS = ['svg', 'g', 'line', 'polyline', 'polygon', 'path', 'rect', 'circle', 'ellipse', 'text', 'tspan', 'title', 'desc', 'marker', 'defs'];
const KOMPAS_SVG_ATTRS = ['class', 'viewBox', 'role', 'aria-label', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'width', 'height', 'd', 'points',
    'transform', 'text-anchor', 'dominant-baseline', 'font-size', 'font-weight', 'fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'marker-end', 'marker-start',
    'id', 'refX', 'refY', 'markerWidth', 'markerHeight', 'orient', 'dx', 'dy', 'xmlns'];
/**
 * Obrázek úlohy (vkládá se do stránky bez úprav): jen dobře utvořené SVG z povolených prvků a atributů. Žádné skripty, styly,
 * odkazy, vložené objekty, animace, komentáře ani CDATA; hodnota atributu nesmí obsahovat „<“, „javascript:“ ani „url(“
 * (kromě marker-start/marker-end ve tvaru url(#id)).
 */
function kompas_svg_ok(string $svg): bool
{
    $svg = trim($svg);
    if (!str_starts_with($svg, '<svg') || preg_match('/<!|<\?/', $svg)) {   // DOCTYPE, entity, komentáře, CDATA, instrukce
        return false;
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($svg, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok || $doc->documentElement === null || $doc->documentElement->localName !== 'svg' || $doc->doctype !== null) {
        return false;
    }
    $check = function (DOMNode $n) use (&$check): bool {
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText && !($c instanceof DOMCdataSection)) {
                continue;
            }
            if (!($c instanceof DOMElement) || !$check($c)) {
                return false;
            }
        }
        if (!($n instanceof DOMElement)) {
            return true;
        }
        if (!in_array($n->namespaceURI, [null, 'http://www.w3.org/2000/svg'], true) || $n->prefix !== '' || !in_array($n->localName, KOMPAS_SVG_ELEMENTS, true)) {
            return false;
        }
        foreach ($n->attributes as $a) {
            $v = (string) $a->value;
            if ($a->namespaceURI !== null || !in_array($a->nodeName, KOMPAS_SVG_ATTRS, true) || str_contains($v, '<') || preg_match('/javascript\s*:/i', $v)) {
                return false;
            }
            if (stripos($v, 'url(') !== false && !(in_array($a->nodeName, ['marker-start', 'marker-end'], true) && preg_match('/^url\(#[A-Za-z][\w-]*\)$/', $v))) {
                return false;
            }
        }
        return true;
    };
    return $check($doc);
}

/** Kontrola stavby testu proti skutečné zkoušce; [] = v pořádku. */
function kompas_exam_problems(array $t): array
{
    $p = [];
    $f = KOMPAS_FORMAT[$t['subject'] ?? ''] ?? null;
    if ($f === null) {
        return ['neznámý předmět'];
    }
    $items = $t['items'] ?? [];
    if (count($items) !== $f['items']) {
        $p[] = 'počet úloh ' . count($items) . ' místo ' . $f['items'];
    }
    if (array_sum(array_column($items, 'max')) !== $f['points']) {
        $p[] = 'součet bodů ' . array_sum(array_column($items, 'max')) . ' místo ' . $f['points'];
    }
    if ((int) ($t['minutes'] ?? 0) !== $f['minutes']) {
        $p[] = 'časový limit';
    }
    foreach (array_values($items) as $i => $it) {
        $n = (int) ($it['n'] ?? 0);
        $w = "úloha $n: ";
        if ($n !== $i + 1) {
            $p[] = $w . 'číslo neodpovídá pořadí';
        }
        $type = $it['type'] ?? '';
        $max = (int) ($it['max'] ?? 0);
        if (!in_array($type, KOMPAS_ITEM_TYPES, true) || $max < 1) {
            $p[] = $w . 'typ nebo body';
            continue;
        }
        if (!in_array($it['topic'] ?? '', KOMPAS_TOPICS[$t['subject']], true)) {
            $p[] = $w . 'neznámé téma';
        }
        if (trim((string) ($it['text'] ?? '')) === '' || trim((string) ($it['explain'] ?? '')) === '') {
            $p[] = $w . 'chybí zadání nebo komentované řešení';
        }
        if (isset($it['context_of']) && !isset($items[(int) $it['context_of'] - 1]['context'])) {
            $p[] = $w . 'odkaz na výchozí text, který neexistuje';
        }
        foreach (array_merge([$it['figure'] ?? ''], array_column($it['parts'] ?? [], 'figure')) as $svg) {
            if ($svg !== '' && !kompas_svg_ok((string) $svg)) {
                $p[] = $w . 'obrázek smí být jen SVG z povolených prvků a atributů (bez stylů, skriptů a odkazů)';
            }
        }
        $parts = $it['parts'] ?? [];
        if ($type === 'choice') {
            $want = $t['subject'] === 'M' ? 5 : 4;
            if (count($it['options'] ?? []) !== $want || !isset($it['options'][$it['correct'] ?? -1]) || count(array_unique($it['options'])) !== $want) {
                $p[] = $w . "výběr má mít $want různých možností a jednu správnou";
            }
        } elseif ($type === 'dich') {
            $score = $it['score'] ?? [];
            if (count($parts) < 2 || count($it['labels'] ?? []) !== 2 || ($score[count($parts)] ?? 0) !== $max) {
                $p[] = $w . 'svazek: podúlohy, dvojice štítků a body za vše správně = maximum';
            }
            foreach ($parts as $pt) {
                if (!is_bool($pt['correct'] ?? null)) {
                    $p[] = $w . 'svazek: správná odpověď musí být true/false';
                }
            }
        } elseif ($type === 'match') {
            $keys = array_column($parts, 'correct');
            if ($parts === [] || (int) ($it['per'] ?? 0) * count($parts) !== $max || count(array_unique($keys)) !== count($keys) || array_diff($keys, array_keys($it['options'] ?? [])) !== []) {
                $p[] = $w . 'přiřazování: body, různé správné odpovědi z nabídky';
            }
        } elseif ($type === 'order') {
            $letters = array_keys($it['pieces'] ?? []);
            $c = str_split((string) ($it['correct'] ?? ''));
            sort($c);
            if (count($letters) !== 6 || $c !== $letters) {
                $p[] = $w . 'uspořádání: šest částí a správné pořadí ze stejných písmen';
            }
        } else {
            if ($parts === [] || array_sum(array_column($parts, 'pts')) !== $max) {
                $p[] = $w . 'součet bodů podúloh neodpovídá maximu';
            }
            foreach ($parts as $pt) {
                if ($type === 'open' && empty($pt['accept']) && empty($pt['words'])) {
                    $p[] = $w . 'otevřená podúloha bez správné odpovědi';
                }
                if ($type === 'open' && !empty($pt['words']) && count($pt['words']) < (int) $pt['pts']) {
                    $p[] = $w . 'výpis slov: méně slov než bodů';
                }
                if ($type === 'wide' && (trim((string) ($pt['solution'] ?? '')) === '' || trim((string) ($pt['rubric'] ?? '')) === '')) {
                    $p[] = $w . 'široce otevřená podúloha bez vzorového řešení nebo pravidel bodování';
                }
            }
        }
    }
    return $p;
}

// ---------- Bodování ----------

/** Zápis odpovědi pro porovnání: bez mezer, malá písmena, sjednocené znaky (čárka = tečka, − = -, ² = ^2; znak násobení, stupně a tečka na konci se nepočítají). */
function kompas_norm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['−' => '-', '–' => '-', '·' => '', '×' => '', '*' => '', '°' => '', '²' => '^2', '³' => '^3', ',' => '.', '÷' => ':']);
    return rtrim((string) preg_replace('/\s+/u', '', $s), '.');
}
/** Číselná hodnota zápisu (celé číslo, desetinné číslo, zlomek a/b, smíšené číslo „1 1/2“ nezná); null = není číslo. */
function kompas_number(string $s): ?float
{
    $s = kompas_norm($s);
    if (preg_match('/^(-?\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)$/', $s, $m)) {
        return (float) $m[2] == 0.0 ? null : (float) $m[1] / (float) $m[2];
    }
    return preg_match('/^-?\d+(?:\.\d+)?$/', $s) ? (float) $s : null;
}
/** Je odpověď na otevřenou podúlohu s jedním výsledkem správně? Jednotku na konci (jak je u políčka) smí řešitel připsat. */
function kompas_open_ok(array $part, string $answer): bool
{
    $a = kompas_norm($answer);
    if ($a === '') {
        return false;
    }
    $unit = kompas_norm((string) ($part['unit'] ?? ''));
    $variants = [$a];
    if ($unit !== '' && str_ends_with($a, $unit)) {
        $variants[] = substr($a, 0, -strlen($unit));
    }
    foreach ((array) ($part['accept'] ?? []) as $ok) {
        $ok = kompas_norm((string) $ok);
        foreach ($variants as $v) {
            if ($v === $ok) {
                return true;
            }
            if (!empty($part['numeric']) && ($x = kompas_number($v)) !== null && ($y = kompas_number($ok)) !== null && abs($x - $y) < 1e-9) {
                return true;
            }
        }
    }
    return false;
}
/** Výpis slov: [body, chyby]. Chyba = chybějící správné slovo i každé slovo navíc; diakritika přesně, velikost písmen jen když se zkouší. */
function kompas_words_score(array $part, string $answer): array
{
    $norm = fn(string $w): string => empty($part['exact_case']) ? mb_strtolower(trim($w)) : trim($w);
    $given = array_values(array_unique(array_filter(array_map($norm, preg_split('/[,;\n]+/u', $answer) ?: []), fn($w) => $w !== '')));
    $want = array_map($norm, $part['words']);
    $need = (int) $part['pts'];
    $hit = count(array_intersect($given, $want));
    $errors = max(0, $need - $hit) + count(array_diff($given, $want)) + max(0, $hit - $need);
    return [$given === [] ? 0 : max(0, $need - $errors), $errors];
}

/**
 * Body za jednu úlohu. $answer podle typu: choice = index možnosti; dich = [podúloha => 'A'|'N' (první/druhý štítek)];
 * match = [podúloha => písmeno]; order = řetězec šesti písmen; open = [podúloha => text]; wide = nic (body v $self [podúloha => body]).
 * Vrací ['pts', 'max', 'parts' => [[ok|null, pts, given]], 'pending' => čeká na vlastní obodování].
 */
function kompas_score_item(array $it, mixed $answer, ?array $self = null): array
{
    $max = (int) $it['max'];
    $out = ['pts' => 0, 'max' => $max, 'parts' => [], 'pending' => false];
    switch ($it['type']) {
        case 'choice':
            $given = is_numeric($answer) ? (int) $answer : null;
            $ok = $given !== null && $given === (int) $it['correct'];
            $out['pts'] = $ok ? $max : 0;
            $out['parts'][] = ['ok' => $ok, 'pts' => $out['pts'], 'given' => $given];
            break;
        case 'dich':
            $right = 0;
            foreach (array_values($it['parts']) as $i => $pt) {
                $g = is_array($answer) ? ($answer[$i] ?? '') : '';
                $ok = ($g === 'A' || $g === 'N') && ($g === 'A') === $pt['correct'];
                $right += $ok ? 1 : 0;
                $out['parts'][] = ['ok' => $ok, 'pts' => 0, 'given' => $g];
            }
            $out['pts'] = (int) ($it['score'][$right] ?? 0);
            break;
        case 'match':
            $used = [];
            foreach (array_values($it['parts']) as $i => $pt) {
                $g = is_array($answer) ? strtoupper(trim((string) ($answer[$i] ?? ''))) : '';
                $ok = $g !== '' && $g === $pt['correct'];
                $out['parts'][] = ['ok' => $ok, 'pts' => $ok ? (int) $it['per'] : 0, 'given' => $g];
                $out['pts'] += $ok ? (int) $it['per'] : 0;
                $used[] = $g;
            }
            break;
        case 'order':
            $g = strtoupper((string) preg_replace('/[^a-fA-F]/', '', is_array($answer) ? implode('', $answer) : (string) $answer));
            $ok = $g === $it['correct'];
            $out['pts'] = $ok ? $max : 0;
            $out['parts'][] = ['ok' => $ok, 'pts' => $out['pts'], 'given' => $g];
            break;
        case 'open':
            foreach (array_values($it['parts']) as $i => $pt) {
                $g = is_array($answer) ? trim((string) ($answer[$i] ?? '')) : '';
                if (!empty($pt['words'])) {
                    [$pts] = kompas_words_score($pt, $g);
                    $ok = $pts === (int) $pt['pts'];
                } else {
                    $ok = kompas_open_ok($pt, $g);
                    $pts = $ok ? (int) $pt['pts'] : 0;
                }
                $out['parts'][] = ['ok' => $ok, 'pts' => $pts, 'given' => $g];
                $out['pts'] += $pts;
            }
            break;
        case 'wide':
            foreach (array_values($it['parts']) as $i => $pt) {
                $has = $self !== null && isset($self[$i]) && is_numeric($self[$i]);
                $pts = $has ? max(0, min((int) $pt['pts'], (int) $self[$i])) : 0;
                $out['pending'] = $out['pending'] || !$has;
                $out['parts'][] = ['ok' => $has ? $pts === (int) $pt['pts'] : null, 'pts' => $pts, 'given' => ''];
                $out['pts'] += $pts;
            }
            break;
    }
    return $out;
}

/** Vyhodnocení celého testu: ['score', 'max', 'items' => [n => výsledek úlohy], 'topics' => [téma => [pts, max]], 'pending'].
 *  $answers [n => odpověď], $self [n => [podúloha => body]]. */
function kompas_score_exam(array $t, array $answers, array $self = []): array
{
    $out = ['score' => 0, 'max' => 0, 'items' => [], 'topics' => [], 'pending' => false];
    foreach ($t['items'] as $it) {
        $n = (int) $it['n'];
        $r = kompas_score_item($it, $answers[$n] ?? null, $self[$n] ?? null);
        $out['items'][$n] = $r;
        $out['score'] += $r['pts'];
        $out['max'] += $r['max'];
        $out['pending'] = $out['pending'] || $r['pending'];
        $out['topics'][$it['topic']] ??= ['pts' => 0, 'max' => 0];
        $out['topics'][$it['topic']]['pts'] += $r['pts'];
        $out['topics'][$it['topic']]['max'] += $r['max'];
    }
    uasort($out['topics'], fn($a, $b) => $a['pts'] / $a['max'] <=> $b['pts'] / $b['max']);
    return $out;
}

// ---------- Pokusy (test na čas) ----------

function kompas_exam_schema(): void
{
    static $for = '';
    if ($for === kompas_file()) {
        return;
    }
    $for = kompas_file();
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_attempts (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE,
        exam_id TEXT NOT NULL, subject TEXT NOT NULL, started_at INTEGER NOT NULL, deadline INTEGER NOT NULL, answers TEXT NOT NULL DEFAULT \'{}\', self TEXT NOT NULL DEFAULT \'{}\',
        submitted_at INTEGER, late INTEGER NOT NULL DEFAULT 0, score INTEGER, topics TEXT)');
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_official (id INTEGER PRIMARY KEY, child_id INTEGER NOT NULL REFERENCES kompas_children(id) ON DELETE CASCADE,
        ref TEXT NOT NULL, subject TEXT NOT NULL, date TEXT NOT NULL, points TEXT NOT NULL DEFAULT \'[]\', score INTEGER NOT NULL)');
}

/** Začne test na čas; rozdělaný pokus téhož testu se nezakládá znovu (vrátí se jeho číslo). */
function kompas_attempt_start(int $child, string $examId, ?int $now = null): ?int
{
    $t = kompas_exam($examId);
    if ($t === null) {
        return null;
    }
    kompas_exam_schema();
    $now ??= time();
    $open = kq('SELECT id, deadline FROM kompas_attempts WHERE child_id = ? AND exam_id = ? AND submitted_at IS NULL', [$child, $examId])->fetch();
    if ($open) {
        if ($now <= (int) $open['deadline'] + KOMPAS_GRACE) {
            return (int) $open['id'];
        }
        kompas_attempt_close(kompas_attempt($child, (int) $open['id']), $now, true);   // čas vypršel bez odevzdání
    }
    if (kompas_count('kompas_attempts', $child, 'started_at', $now - 86400) >= KOMPAS_LIMITS['attempts_day']) {
        return null;   // denní strop testů na nečisto
    }
    kq('INSERT INTO kompas_attempts (child_id, exam_id, subject, started_at, deadline) VALUES (?,?,?,?,?)', [$child, $examId, $t['subject'], $now, $now + 60 * (int) $t['minutes']]);
    return (int) kompas_pdo()->lastInsertId();
}
function kompas_attempt(int $child, int $id): ?array
{
    kompas_exam_schema();
    $a = kq('SELECT * FROM kompas_attempts WHERE id = ? AND child_id = ?', [$id, $child])->fetch();
    if (!$a) {
        return null;
    }
    $a['answers'] = json_decode($a['answers'], true) ?: [];
    $a['self'] = json_decode($a['self'], true) ?: [];
    $a['topics'] = $a['topics'] !== null ? (json_decode($a['topics'], true) ?: []) : null;
    return $a;
}
/** Odpovědi z formuláře do tvaru pro bodování (jen úlohy a podúlohy, které test má; délky omezené). */
function kompas_answers_clean(array $t, array $raw): array
{
    $out = [];
    foreach ($t['items'] as $it) {
        $n = (int) $it['n'];
        $v = $raw[$n] ?? null;
        if ($it['type'] === 'choice') {
            if (is_numeric($v) && isset($it['options'][(int) $v])) {
                $out[$n] = (int) $v;
            }
        } elseif ($it['type'] === 'order') {
            $s = strtoupper((string) preg_replace('/[^a-fA-F]/', '', is_array($v) ? implode('', $v) : (string) $v));
            if ($s !== '') {
                $out[$n] = substr($s, 0, 6);
            }
        } elseif ($it['type'] !== 'wide' && is_array($v)) {
            foreach (array_keys(array_values($it['parts'])) as $i) {
                $x = trim((string) ($v[$i] ?? ''));
                if ($x !== '') {
                    $out[$n][$i] = mb_substr($x, 0, 200);
                }
            }
        }
    }
    return $out;
}
/** Uloží odpovědi rozdělaného testu (průběžně i při odevzdání). Po limitu už nic nepřijme. */
function kompas_attempt_save(array $a, array $raw, ?int $now = null): bool
{
    $now ??= time();
    $t = kompas_exam($a['exam_id']);
    if ($t === null || $a['submitted_at'] !== null || $now > (int) $a['deadline'] + KOMPAS_GRACE) {
        return false;
    }
    // Souběh s odevzdáním (průběžné uložení dorazí až po něm): odevzdaný pokus se už nepřepíše.
    return kq('UPDATE kompas_attempts SET answers = ? WHERE id = ? AND submitted_at IS NULL', [json_encode(kompas_answers_clean($t, $raw), JSON_UNESCAPED_UNICODE), $a['id']])->rowCount() > 0;
}
/** Odevzdání: uzavře pokus a spočítá body (široce otevřené úlohy zatím za 0, dokud si je řešitel neoboduje). */
function kompas_attempt_close(?array $a, ?int $now = null, bool $late = false): void
{
    if ($a === null || $a['submitted_at'] !== null) {
        return;
    }
    $now ??= time();
    kq('UPDATE kompas_attempts SET submitted_at = ?, late = ? WHERE id = ?', [min($now, (int) $a['deadline'] + KOMPAS_GRACE), $late ? 1 : 0, $a['id']]);
    kompas_attempt_rescore((int) $a['child_id'], (int) $a['id']);
}
/** Vlastní obodování široce otevřených úloh podle vzorového řešení: $self [n => [podúloha => body]]. */
function kompas_attempt_self(array $a, array $self): void
{
    $t = kompas_exam($a['exam_id']);
    if ($t === null || $a['submitted_at'] === null) {
        return;
    }
    $clean = $a['self'];
    foreach ($t['items'] as $it) {
        if ($it['type'] !== 'wide') {
            continue;
        }
        foreach (array_values($it['parts']) as $i => $pt) {
            $v = $self[$it['n']][$i] ?? null;
            if (is_numeric($v) && (int) $v >= 0 && (int) $v <= (int) $pt['pts']) {
                $clean[$it['n']][$i] = (int) $v;
            }
        }
    }
    kq('UPDATE kompas_attempts SET self = ? WHERE id = ?', [json_encode($clean), $a['id']]);
    kompas_attempt_rescore((int) $a['child_id'], (int) $a['id']);
}
function kompas_attempt_rescore(int $child, int $id): void
{
    $a = kompas_attempt($child, $id);
    $t = $a ? kompas_exam($a['exam_id']) : null;
    if ($t === null) {
        return;
    }
    $r = kompas_score_exam($t, $a['answers'], $a['self']);
    kq('UPDATE kompas_attempts SET score = ?, topics = ? WHERE id = ?', [$r['score'], json_encode($r['topics'], JSON_UNESCAPED_UNICODE), $id]);
}
function kompas_attempts(int $child): array
{
    kompas_exam_schema();
    return kq('SELECT id, exam_id, subject, started_at, deadline, submitted_at, late, score FROM kompas_attempts WHERE child_id = ? ORDER BY started_at', [$child])->fetchAll();
}

// ---------- Oficiální testy (odkazy na CERMAT, body zapisuje rodič podle klíče) ----------

function kompas_official_list(): array
{
    static $list = null;
    return $list ??= (array) require __DIR__ . '/kompas_oficialni.php';
}
function kompas_official_url(string $path): string
{
    return $path === '' ? '' : KOMPAS_CERMAT_URL . $path;
}
/** Zápis výsledku oficiálního testu. $points = body po úlohách (když je seznam maxim známý), jinak $total = celkem. Vrací chybu nebo null. */
function kompas_official_add(int $child, string $ref, string $date, array $points, string $total = '', ?string $today = null): ?string
{
    $o = kompas_official_list()[$ref] ?? null;
    $today ??= date('Y-m-d');
    if ($o === null) {
        return 'Tento test v seznamu není.';
    }
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date || $date > $today || $date < '2020-01-01') {
        return 'Zadejte datum, kdy se test psal (ne v budoucnosti).';
    }
    $clean = [];
    if ($o['max'] !== []) {
        foreach ($o['max'] as $i => $max) {
            $v = trim((string) ($points[$i + 1] ?? ''));
            if ($v === '' || !ctype_digit($v) || (int) $v > $max) {
                return 'U úlohy ' . ($i + 1) . ' zadejte celé body od 0 do ' . $max . '.';
            }
            $clean[] = (int) $v;
        }
        $score = array_sum($clean);
    } else {
        if (!ctype_digit(trim($total)) || (int) $total > 50) {
            return 'Zadejte celkový počet bodů od 0 do 50.';
        }
        $score = (int) $total;
    }
    kompas_exam_schema();
    if (kompas_count('kompas_official', $child) >= KOMPAS_LIMITS['official']) {
        return 'Oficiálních výsledků je už ' . KOMPAS_LIMITS['official'] . '. Starší smažte, ať je místo pro nové.';
    }
    kq('INSERT INTO kompas_official (child_id, ref, subject, date, points, score) VALUES (?,?,?,?,?,?)', [$child, $ref, $o['s'], $date, json_encode($clean), $score]);
    return null;
}
function kompas_official_results(int $child): array
{
    kompas_exam_schema();
    $rows = kq('SELECT * FROM kompas_official WHERE child_id = ? ORDER BY date, id', [$child])->fetchAll();
    foreach ($rows as &$r) {
        $r['points'] = json_decode($r['points'], true) ?: [];
    }
    return $rows;
}
function kompas_official_delete(int $child, int $id): void
{
    kompas_exam_schema();
    kq('DELETE FROM kompas_official WHERE id = ? AND child_id = ?', [$id, $child]);
}

// ---------- Výsledky celých testů dohromady a trend v bodech zkoušky ----------

/**
 * Všechny celé testy dítěte v čase: cvičné na čas (odevzdané, obodované), oficiální a ručně zapsané body.
 * Řádek: ['date', 'subject' (M|CJ), 'score' (0–50), 'kind' (cvicny|oficialni|rucne), 'label', 'pending'].
 */
function kompas_exam_results(int $child): array
{
    $out = [];
    foreach (kompas_attempts($child) as $a) {
        if ($a['submitted_at'] === null) {
            continue;
        }
        $t = kompas_exam($a['exam_id']);
        $full = kompas_attempt($child, (int) $a['id']);
        $out[] = ['date' => date('Y-m-d', (int) $a['submitted_at']), 'subject' => $a['subject'], 'score' => (int) $a['score'], 'kind' => 'cvicny', 'label' => $t['title'] ?? $a['exam_id'],
            'pending' => $t !== null && kompas_score_exam($t, $full['answers'], $full['self'])['pending'], 'id' => (int) $a['id']];
    }
    $list = kompas_official_list();
    foreach (kompas_official_results($child) as $r) {
        $o = $list[$r['ref']] ?? null;
        $out[] = ['date' => $r['date'], 'subject' => $r['subject'], 'score' => (int) $r['score'], 'kind' => 'oficialni', 'label' => $o ? $o['year'] . ' · ' . $o['term'] : $r['ref'], 'pending' => false, 'id' => (int) $r['id']];
    }
    foreach (kompas_tests($child) as $r) {
        foreach (['M' => 'm', 'CJ' => 'cj'] as $s => $col) {
            if ($r[$col] !== null) {
                $out[] = ['date' => $r['date'], 'subject' => $s, 'score' => (int) $r[$col], 'kind' => 'rucne', 'label' => $r['note'] !== '' ? $r['note'] : 'zapsané body', 'pending' => false, 'id' => (int) $r['id']];
            }
        }
    }
    usort($out, fn($a, $b) => [$a['date'], $a['kind']] <=> [$b['date'], $b['kind']]);
    return $out;
}

/** Trend v bodech zkoušky po předmětech: [M|CJ => ['count','last','prev_diff','first_diff','best','avg3' (průměr posledních tří)]] a 'total' = součet posledních výsledků obou předmětů (ze 100) nebo null. */
function kompas_exam_trend(array $results): array
{
    $out = ['total' => null];
    foreach (array_keys(KOMPAS_SUBJECTS) as $s) {
        $sc = array_values(array_map(fn($r) => $r['score'], array_filter($results, fn($r) => $r['subject'] === $s)));
        $n = count($sc);
        $out[$s] = $n === 0 ? null : ['count' => $n, 'last' => $sc[$n - 1], 'prev_diff' => $n > 1 ? $sc[$n - 1] - $sc[$n - 2] : null, 'first_diff' => $n > 1 ? $sc[$n - 1] - $sc[0] : null,
            'best' => max($sc), 'avg3' => (int) round(array_sum(array_slice($sc, -3)) / min(3, $n))];
    }
    if ($out['M'] !== null && $out['CJ'] !== null) {
        $out['total'] = $out['M']['last'] + $out['CJ']['last'];
    }
    return $out;
}

/** Úspěšnost po tématech ze všech odevzdaných cvičných testů: [předmět => [téma => [pts, max, pct]]], nejslabší první. */
function kompas_exam_topics(int $child): array
{
    kompas_exam_schema();
    $out = [];
    foreach (kq('SELECT subject, topics FROM kompas_attempts WHERE child_id = ? AND submitted_at IS NOT NULL AND topics IS NOT NULL', [$child]) as $row) {
        foreach (json_decode($row['topics'], true) ?: [] as $topic => $v) {
            $out[$row['subject']][$topic]['pts'] = ($out[$row['subject']][$topic]['pts'] ?? 0) + $v['pts'];
            $out[$row['subject']][$topic]['max'] = ($out[$row['subject']][$topic]['max'] ?? 0) + $v['max'];
        }
    }
    foreach ($out as &$topics) {
        foreach ($topics as &$v) {
            $v['pct'] = (int) round(100 * $v['pts'] / $v['max']);
        }
        unset($v);
        uasort($topics, fn($a, $b) => $a['pct'] <=> $b['pct']);
    }
    return $out;
}

/** Čárový graf bodů z celých testů po předmětech (0–50), s čarou cíle na předmět (polovina cíle ze 100). Bez dat ''. */
function kompas_chart_exams(array $results, int $target): string
{
    $series = [];
    foreach ($results as $r) {
        $series[$r['subject']][] = $r;
    }
    if ($series === []) {
        return '';
    }
    $dates = array_values(array_unique(array_column($results, 'date')));
    sort($dates);
    $W = 640; $H = 250; $L = 34; $R = 70; $T = 14; $B = 30;
    $x = fn(string $d): float => count($dates) === 1 ? $L + ($W - $L - $R) / 2 : $L + array_search($d, $dates, true) * ($W - $L - $R) / (count($dates) - 1);
    $y = fn(float $v): float => $T + ($H - $T - $B) * (1 - $v / 50);
    $svg = '<svg class="kc" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Body z celých testů v čase, matematika a čeština, nejvýše 50 bodů"><title>Body z celých testů</title>';
    foreach ([0, 10, 20, 30, 40, 50] as $g) {
        $svg .= sprintf('<line class="kc-grid" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/><text class="kc-axis" x="%d" y="%.1f" text-anchor="end">%d</text>', $L, $W - $R, $y($g), $y($g), $L - 6, $y($g) + 4, $g);
    }
    $half = $target / 2;
    $svg .= sprintf('<line class="kc-target" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/><text class="kc-axis" x="%d" y="%.1f">cíl %s</text>', $L, $W - $R, $y($half), $y($half), $W - $R + 6, $y($half) + 4, rtrim(rtrim(number_format($half, 1, ',', ''), '0'), ','));
    $first = $dates[0]; $last = $dates[count($dates) - 1];
    $svg .= sprintf('<text class="kc-axis" x="%d" y="%d">%s</text>', $L, $H - 8, e(cz_date($first)));
    if ($last !== $first) {
        $svg .= sprintf('<text class="kc-axis" x="%d" y="%d" text-anchor="end">%s</text>', $W - $R, $H - 8, e(cz_date($last)));
    }
    foreach (['M' => ['kc-s1', 'M'], 'CJ' => ['kc-s2', 'ČJ']] as $s => [$cls, $short]) {
        $rows = $series[$s] ?? [];
        if ($rows === []) {
            continue;
        }
        $pts = array_map(fn($r) => sprintf('%.1f,%.1f', $x($r['date']), $y($r['score'])), $rows);
        if (count($pts) > 1) {
            $svg .= '<polyline class="kc-line ' . $cls . '" points="' . implode(' ', $pts) . '"/>';
        }
        foreach ($rows as $r) {
            $svg .= sprintf('<circle class="kc-dot %s" cx="%.1f" cy="%.1f" r="4.5"><title>%s · %s · %s: %d b. z 50</title></circle>', $cls, $x($r['date']), $y($r['score']), e(cz_date($r['date'])), e(KOMPAS_SUBJECTS[$s]), e($r['label']), $r['score']);
        }
        $end = $rows[count($rows) - 1];
        $svg .= sprintf('<text class="kc-label" x="%.1f" y="%.1f">%s %d</text>', min($x($end['date']) + 9, $W - $R + 4), $y($end['score']) + ($s === 'M' ? -6 : 14), $short, $end['score']);
    }
    return $svg . '</svg>';
}
