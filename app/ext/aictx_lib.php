<?php
declare(strict_types=1);

/*
 * AI blok G – kontext domu pro AI pomocníka výboru (app/ai_lib.php, ai_run).
 *
 * K úkolům, které text o domě píší (oznámení, pozvánka, usnesení…), se na serveru přidá krátký kontext domu:
 * název, adresa, počet jednotek, funkce ve výboru (bez jmen), kontakt na správu a pravidla hlasování ze stanov.
 * Kontext je pro dům stejný u všech úkolů, proto jde v systémové zprávě hned za obecnými pravidly a označí se
 * pro prompt caching (ai_system_blocks). Co se mění podle úkolu (jména do podpisu, upozornění na většinu),
 * jde až do zprávy uživatele.
 *
 * Pravidla hlasování se ze stanov v Dokumentech vytahují bez AI (věty o usnášeníschopnosti a většinách),
 * výsledek se uloží do nastavení (klíč ai_rules) a znovu se počítá jen při změně stanov. Výbor je může
 * zkontrolovat a opravit na stránce /admin/ai-pravidla; pak se použije jeho znění.
 *
 * Vypínače: hlavní je ai_available() (ai_enabled); kontext domu jde vypnout klíčem ai_house_context (výchozí zapnuto).
 */

/** Úkoly pomocníka, ke kterým se přidá kontext domu (uhlazení, zkrácení, SMS a inzerát ho nepotřebují). */
const AICTX_TASKS = ['draft', 'objection', 'minutes', 'program', 'resolution', 'rationale', 'invite', 'reply'];
/** Úkoly, u kterých má AI upozornit, že věc podle stanov potřebuje kvalifikovanou většinu. */
const AICTX_MAJORITY_TASKS = ['program', 'resolution', 'rationale', 'invite'];
/** Úkoly, do kterých patří jména (podpis výboru). */
const AICTX_NAME_TASKS = ['invite'];
/** Značka řádku s upozorněním; server ho z textu vyjme a ukáže zvlášť (do pole se nevloží). */
const AICTX_NOTE_MARK = 'UPOZORNĚNÍ:';
/** Nejvýše znaků pravidel hlasování v kontextu. */
const AICTX_RULES_MAX = 1800;
/** Verze výtahu pravidel ze stanov – při změně se automatický (ne ručně uložený) výtah přepočítá. */
const AICTX_EXTRACT_V = '2';

$GLOBALS['EXT_ADMIN_NAV']['/admin/ai-pravidla'] = ['Pravidla pro AI', 'Správa webu', fn() => function_exists('ai_available') && ai_available()];

/** Uloží hodnotu do nastavení domu. */
function aictx_setting_save(string $key, string $value): void
{
    q('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$key, $value]);
    setting('__reset');
}

// ---------- Pravidla hlasování ze stanov ----------

/** Dokument se stanovami: v názvu „stanov“, s textem; přednost má platné znění (ne „návrh“ / „změny“) a novější. */
function aictx_rules_document(): ?array
{
    if (!feature_on('dokumenty')) {
        return null;
    }
    $best = null;
    $bestScore = -1;
    foreach (all("SELECT id, title, category, content FROM documents WHERE content IS NOT NULL AND content <> '' ORDER BY id DESC LIMIT 500") as $d) {
        $t = search_norm($d['title']);
        if (!str_contains($t, 'stanov')) {
            continue;
        }
        $score = ($d['category'] === 'zakladni' ? 2 : 0) + (preg_match('/navrh|zmen|vyznacen|koncept/', $t) ? 0 : 4);
        if ($score > $bestScore) {
            [$best, $bestScore] = [$d, $score];
        }
    }
    return $best;
}

/**
 * Věty stanov o usnášeníschopnosti, kvóru a většinách – bez AI. Každá s označením článku („Čl. 12: …“),
 * bez opakování, nejvýše AICTX_RULES_MAX znaků.
 */
function aictx_rules_extract(string $content): string
{
    $keys = '/usnasen|vetsin|kvor|ctvrtin|tretin|3\/4|2\/3|souhlas vsech|per rollam|mimo zasedani|potrebny pocet hlasu|korespondencn|1210|(pisemn\S*\s+(hlasov|rozhod|form))/';
    // Text ze PDF má konce řádků uprostřed vět: nejdřív složit odstavce (nový odstavec = nadpis článku, číslovaný
    // bod „(2)“, „2.“, „a)“, nebo předchozí řádek skončil tečkou či středníkem), teprve pak dělit na věty (12/2026).
    $paras = [];
    $buf = '';
    $article = '';
    $flush = function () use (&$buf, &$paras, &$article) {
        if (trim($buf) !== '') {
            $paras[] = [$article, trim($buf)];
        }
        $buf = '';
    };
    foreach (preg_split('/\R/u', str_replace("\r", '', $content)) as $line) {
        $line = trim(preg_replace('/\s+/u', ' ', $line));
        if ($line === '') {
            $flush();
            continue;
        }
        if (preg_match('/^(Čl\.|Článek|čl\.)\s*([0-9]+[a-z]?|[IVXLC]+)\b\.?/u', $line, $m)) {
            $flush();
            $article = 'Čl. ' . $m[2];
            // Samotný nadpis článku („Čl. 13 Kvalifikovaná většina“) není pravidlo.
            if (mb_strlen($line) < 80 && !preg_match('/[.;:]\s*\S/u', mb_substr($line, mb_strlen($m[0])))) {
                continue;
            }
        } elseif (preg_match('/^(\(?\d{1,2}[.)]|[a-z]\))\s/u', $line) || preg_match('/[.;:!?]$/u', $buf)) {
            $flush();
        }
        // Rozdělené slovo na konci řádku („většino-“ + „u“) se spojí bez mezery.
        $buf = preg_match('/\p{L}-$/u', $buf) && preg_match('/^\p{Ll}/u', $line) ? mb_substr($buf, 0, -1) . $line : ($buf === '' ? $line : $buf . ' ' . $line);
    }
    $flush();
    $out = [];
    $seen = [];
    $len = 0;
    foreach ($paras as [$art, $para]) {
        foreach (preg_split('/(?<=[.;!?])(?<!Čl\.)(?<!čl\.)(?<!odst\.)(?<!písm\.)(?<!tzv\.)(?<!např\.)\s+(?=\p{Lu}|\(\d)/u', $para) as $sentence) {
            $n = search_norm($sentence);
            if (!preg_match($keys, $n) || mb_strlen($sentence) < 15) {
                continue;
            }
            $sig = mb_substr(preg_replace('/[^a-z0-9]/', '', $n), 0, 80);
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $sentence = mb_strlen($sentence) > 400 ? mb_substr($sentence, 0, 397) . '…' : $sentence;
            $item = '- ' . ($art !== '' && !str_starts_with($sentence, $art) ? $art . ': ' : '') . $sentence;
            if ($len + mb_strlen($item) > AICTX_RULES_MAX) {
                break 2;
            }
            $out[] = $item;
            $len += mb_strlen($item) + 1;
        }
    }
    return implode("\n", $out);
}

/**
 * Pravidla hlasování pro AI: ['text', 'manual' (výbor je zkontroloval), 'doc' (id stanov | null), 'title', 'stale' (stanovy se od kontroly změnily), 'at'].
 * Automatický výtah se počítá jen při změně stanov (bez volání AI) a ukládá do nastavení ai_rules.
 */
function aictx_rules(): array
{
    $saved = json_decode(setting('ai_rules'), true);
    $saved = is_array($saved) ? $saved : [];
    $doc = aictx_rules_document();
    $hash = $doc ? md5((string) $doc['content']) : '';
    if (!empty($saved['manual'])) {
        return ['text' => (string) ($saved['text'] ?? ''), 'manual' => true, 'doc' => $saved['doc'] ?? null, 'title' => (string) ($saved['title'] ?? ''),
            'stale' => $doc !== null && $hash !== ($saved['hash'] ?? ''), 'at' => (string) ($saved['at'] ?? '')];
    }
    // Výtah se přepočítá při změně stanov i při nové verzi výtahu (12/2026: celé věty místo útržků řádků z PDF).
    if (!$saved || ($saved['hash'] ?? '') !== $hash || ($saved['xv'] ?? '') !== AICTX_EXTRACT_V) {
        $saved = ['text' => $doc ? aictx_rules_extract((string) $doc['content']) : '', 'manual' => false, 'doc' => $doc ? (int) $doc['id'] : null,
            'title' => $doc ? $doc['title'] : '', 'hash' => $hash, 'xv' => AICTX_EXTRACT_V, 'at' => date('Y-m-d H:i')];
        aictx_setting_save('ai_rules', json_encode($saved, JSON_UNESCAPED_UNICODE));
    }
    return ['text' => (string) $saved['text'], 'manual' => false, 'doc' => $saved['doc'], 'title' => (string) $saved['title'], 'stale' => false, 'at' => (string) $saved['at']];
}

/** Výbor uloží zkontrolované znění pravidel. Prázdný text = zpět k automatickému výtahu ze stanov. */
function aictx_rules_save(string $text): void
{
    $text = trim(str_replace("\r", '', $text));
    if ($text === '') {
        aictx_setting_save('ai_rules', '');
        return;
    }
    $doc = aictx_rules_document();
    aictx_setting_save('ai_rules', json_encode(['text' => mb_substr($text, 0, 3000), 'manual' => true, 'doc' => $doc ? (int) $doc['id'] : null, 'title' => $doc ? $doc['title'] : '',
        'hash' => $doc ? md5((string) $doc['content']) : '', 'xv' => AICTX_EXTRACT_V, 'at' => date('Y-m-d H:i')], JSON_UNESCAPED_UNICODE));
}

/** Zestručnění výtahu pomocí AI (jedno použití, počítá se do limitu). Výsledek se neukládá – výbor ho zkontroluje a uloží sám. */
function aictx_rules_summarize(string $text): array
{
    if (!ai_available()) {
        return ['error' => 'AI pomocník není na tomto webu zapnutý.'];
    }
    $text = trim($text);
    if ($text === '') {
        return ['error' => 'Není z čeho vycházet – v Dokumentech chybí stanovy s textem, nebo v nich nejsou pravidla hlasování.'];
    }
    if ($quota = ai_quota_error()) {
        return ['error' => $quota];
    }
    $r = ai_text_call('Z úryvků stanov níže stručně vypiš pravidla hlasování shromáždění vlastníků: kdy je usnášeníschopné, jaká většina stačí běžně a které věci potřebují kvalifikovanou většinu '
        . '(jakou), případně souhlas všech, a jak se rozhoduje mimo zasedání (per rollam). Každé pravidlo na samostatný řádek začínající „- “ a na konci řádku v závorce článek (Čl. …). '
        . 'U kvalifikované většiny a souhlasu všech vyjmenuj konkrétní věci, jak je stanovy uvádějí. Drž se znění stanov a nic nedoplňuj ze zákona ani z obecných znalostí. '
        . 'Nepiš zástupné poznámky typu [doplnit]; co z úryvků jasně nevyplývá, vynech. Pravidla výboru uveď zvlášť až za pravidly shromáždění.', 'polish', mb_substr($text, 0, 4000));
    if (isset($r['message'])) {
        ai_count_use($r['message'], 'Pravidla hlasování ze stanov');
        ai_track_tokens($r['message']);
        unset($r['message']);
    }
    return $r;
}

// ---------- Kontext domu ----------

/** Funkce ve výboru a kontrolní komisi bez jmen („Předseda výboru, 2× Člen výboru“). */
function aictx_positions(): string
{
    $count = [];
    foreach (array_keys(POSITIONS) as $p) {
        if ($p !== '') {
            $count[POSITIONS[$p]] = 0;   // pořadí jako ve výběru funkcí (předseda první)
        }
    }
    foreach (all("SELECT position FROM users WHERE active = 1 AND position <> ''") as $r) {
        if (isset(POSITIONS[$r['position']]) && $r['position'] !== '') {
            $count[POSITIONS[$r['position']]]++;
        }
    }
    $count = array_filter($count);
    return implode(', ', array_map(fn($l, $n) => ($n > 1 ? $n . '× ' : '') . $l, array_keys($count), $count));
}

/** Kontakt na správu domu (první kontakt ve skupině Správa a účetnictví). */
function aictx_manager(): string
{
    $c = one("SELECT * FROM contacts WHERE grp = 'sprava' ORDER BY sort, id LIMIT 1");
    if (!$c) {
        return '';
    }
    return trim(($c['role'] !== '' ? $c['role'] . ': ' : '') . $c['name'] . ($c['phone'] !== '' ? ', tel. ' . $c['phone'] : '') . ($c['email'] !== '' ? ', ' . $c['email'] : ''));
}

/** Statický kontext domu (stejný pro všechny úkoly – kvůli prompt cachingu). */
function aictx_house(): string
{
    $lines = ['Společenství: ' . site('full')];
    if (($a = trim(setting('address'))) !== '') {
        $lines[] = 'Adresa domu: ' . $a;
    }
    if (($n = (int) val('SELECT COUNT(*) FROM units')) > 0) {
        $lines[] = 'Počet jednotek: ' . $n;
    }
    if (($p = aictx_positions()) !== '') {
        $lines[] = 'Funkce ve společenství: ' . $p;
    }
    if (($m = aictx_manager()) !== '') {
        $lines[] = 'Správa domu: ' . $m;
    }
    $rules = aictx_rules();
    if ($rules['text'] !== '') {
        $lines[] = 'Pravidla hlasování podle stanov' . ($rules['manual'] ? ' (zkontroloval výbor)' : ' (výtah ze stanov, neověřený)') . ":\n" . $rules['text'];
    }
    return "Údaje o domě (použij je jen tam, kde je text potřebuje; nic dalšího o domě nedomýšlej):\n<dum>\n" . implode("\n", $lines) . "\n</dum>";
}

/** Doplněk zadání podle úkolu: podpis se jmény jen u pozvánky, upozornění na kvalifikovanou většinu jen u hlasování. */
function aictx_task_extra(string $task, bool $hasRules): string
{
    $out = [];
    if (in_array($task, AICTX_NAME_TASKS, true) && function_exists('cm_members') && ($m = cm_members())) {
        $head = $m[0];
        $out[] = 'Pozvánku zakonči podpisem (výjimka z pravidla bez podpisu): „Za výbor ' . site('full') . "\n" . $head['name'] . ', ' . mb_strtolower(POSITIONS[$head['position']] ?? 'člen výboru') . '“.';
    }
    if ($hasRules && in_array($task, AICTX_MAJORITY_TASKS, true)) {
        $out[] = 'Porovnej věci, o kterých se má hlasovat, s pravidly hlasování v <dum>. Když některá podle nich potřebuje jinou než prostou většinu (kvalifikovanou většinu, souhlas všech…), '
            . 'přidej na úplný konec samostatný řádek začínající „' . AICTX_NOTE_MARK . '“: která věc, jakou většinu potřebuje a podle kterého článku. Jinak ten řádek vůbec nepiš.';
    }
    return implode("\n\n", $out);
}

/** Kontext pro ai_run: ['house' => statický blok do systémové zprávy, 'extra' => doplněk zadání]; prázdné, když se kontext nepoužije. */
function aictx_for_task(string $task): array
{
    if (!in_array($task, AICTX_TASKS, true) || !setting_on('ai_house_context', true)) {
        return ['house' => '', 'extra' => ''];
    }
    $house = aictx_house();
    return ['house' => $house, 'extra' => aictx_task_extra($task, str_contains($house, 'Pravidla hlasování podle stanov'))];
}

/** Vyjme z odpovědi řádky „UPOZORNĚNÍ: …“: vrací [text do pole, upozornění | '']. */
function aictx_split_note(string $text): array
{
    $notes = [];
    $keep = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $plain = trim(str_replace('*', '', $line));
        if (mb_stripos($plain, AICTX_NOTE_MARK) === 0) {
            $notes[] = trim(mb_substr($plain, mb_strlen(AICTX_NOTE_MARK)));
        } else {
            $keep[] = $line;
        }
    }
    return [trim(implode("\n", $keep)), implode(' ', array_filter($notes))];
}
