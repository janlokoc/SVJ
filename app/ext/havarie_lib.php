<?php
declare(strict_types=1);

/*
 * Rozpoznání havárie u nahlášené závady (AI blok H) – bez AI, ve všech edicích.
 *
 * - Podle slov naléhavé situace (teče voda, prasklá trubka, zatéká, vytopený byt; zápach plynu; jiskří, kouř, hoří;
 *   člověk uvízlý ve výtahu; vylomené dveře, vloupání) se pozná havárie už během psaní (assets/app.js, „AI blok H“,
 *   stejné vzory dostane jako JSON) i po odeslání na serveru.
 * - Proti falešným poplachům: slova v záporu („neteče“, „není cítit plyn“, „žádný kouř“), věty o tom, co už bylo
 *   („loni zatékalo, už je opraveno“), a běžné stížnosti („teče jen studená voda“, „hoří světlo na chodbě“) se nepočítají.
 *   Rozpoznává se jen nové hlášení – stará hlášení se zpětně neoznačují. Správce může prioritu kdykoli změnit.
 * - Naléhavé hlášení: e-mail správcům hned s předmětem „HAVÁRIE: …“, v e-mailu pokyny a vhodný dodavatel z evidence.
 * Priorita je ve vlastní tabulce ticket_urgency (tabulka tickets se nemění).
 */

/** Druhy havárie: název, pokyn pro obyvatele, klíčová slova oboru dodavatele a vzory (na textu bez diakritiky, malými písmeny). */
const HAVARIE_KINDS = [
    'voda' => [
        'label' => 'únik vody',
        'advice' => 'Zavřete hlavní uzávěr vody (bývá ve sklepě nebo u vodoměru v bytě) a vypněte elektřinu v místech, kam teče voda. Upozorněte sousedy pod Vámi.',
        'fields' => ['instal', 'vod', 'topen', 'kanaliz'],
        'patterns' => [
            // „teče jen studená“, „teče rezavá voda“ apod. jsou běžné stížnosti, ne havárie
            '\b(tece|teci|crci|strika|prysti|tryska)\b(?!\s+(jen\s+|pouze\s+|jenom\s+)?(tepla|teple|studena|studene|vlazna|vlazne|horka|rezava|hneda|kalna|zluta|slabe|malo|jen|pouze|jenom)\b)',
            '\bprask(l|la|le|lo|ly|nuta|nute|nuty|nuto)\b[^.!?\n]{0,30}\b(trubk|potrubi|stoupack|vodovod|radiator|topeni|hadic|bojler)',
            '\b(trubk|potrubi|stoupack|vodovod|radiator|hadic|bojler)\w*\b[^.!?\n]{0,30}\bprask',
            '\bzatek(a|aji|lo|la|l)?\b',
            '\b(vytop|zatop)(eny|ena|eno|en|enou|il|ila|ili|ilo)\b',
            '\bvytapi\s+(nas|me|mi|byt|sklep|sousedy|chodbu)\b',
            '\b(nas|me|byt|sklep|sousedy|chodbu)\s+vytapi\b',
            '\bzaplav\w*',
        ],
    ],
    'plyn' => [
        'label' => 'zápach plynu',
        'advice' => 'Nepoužívejte oheň ani elektrické spínače a zvonky, otevřete okna, zavřete hlavní uzávěr plynu, odejděte z domu a volejte 1239.',
        'fields' => ['plyn', 'instal'],
        'patterns' => [
            '\b(zapach|smrad|smrdi|citit|citim|citi|citime|citil|unik|unika|syci)\w*\b[^.!?\n]{0,25}\bplyn',
            '\bplyn\w*\b[^.!?\n]{0,25}\b(zapach|smrad|smrdi|citit|citim|citi|citime|citil|unik|unika|syci)',
        ],
    ],
    'elektro' => [
        'label' => 'elektřina, kouř nebo oheň',
        'advice' => 'Při ohni nebo kouři volejte hasiče 150. Na nic jiskřícího nesahejte; je-li to bezpečné, vypněte jistič v rozvaděči. Nepoužívejte výtah.',
        'fields' => ['elektr'],
        'patterns' => [
            '\bjiskr\w*',
            '\b(kour|kouri|kourilo|dym|dymi|dymilo)\b',
            '\b(hori|horelo|pozar|plamen|plameny|ohen)\b(?!\s+(\w+\s+)?(svetl|zarovk|lamp|kontrolk)\w*)',
            '\b(zasuvk|rozvadec|rozvadeci|rozvodn|vypinac|kabel|drat|elektr|jistic)\w*\b[^.!?\n]{0,30}\b(spalen|tavi|pali|smrdi|probij|kope|horka|hori)\w*',
            '\b(kopl|kopla|kope|probij|dala ranu|dal ranu)\w*\b[^.!?\n]{0,20}\b(proud|elektr)\w*',
            '\b(odhalen|vytrzen|visi)\w*\b[^.!?\n]{0,20}\bdrat',
        ],
    ],
    'vytah' => [
        'label' => 'člověk uvízlý ve výtahu',
        'advice' => 'Volejte servis výtahu (číslo bývá na štítku v kabině). Uvízlého uklidněte a dveře neotvírejte násilím.',
        'fields' => ['vytah'],
        'patterns' => [
            '\b(uvizl|uvazl|uvezn|zavren|zasekl\w*\s+(jsem\s+|jsme\s+)?se)\w*\b[^.!?\n]{0,30}\bv(e)?\s+vytah',
            '^(?=.*\b(uvizl|uvazl|uvezn|zasekl|zasekn|zaseknut|zavren|nejde otevrit|nejdou otevrit|stoji mezi))(?=.*\b(clovek|cloveka|nekdo|nekoho|osoba|dite|deti|lide|lidi|soused\w*|pani|pan|babick\w*|deda|uvnitr|v kabine)\b).*\bvytah',
        ],
    ],
    'vloupani' => [
        'label' => 'vloupání',
        'advice' => 'Na nic nesahejte (stopy), volejte policii 158 a zajistěte dveře.',
        'fields' => ['zamec', 'zamk', 'dver'],
        'patterns' => [
            '\b(vylom|vypac|vloupa|vykrad)\w*',
        ],
    ],
];
/** Slova záporu před nalezeným slovem (do tří slov) nebo uvnitř nalezeného úseku. */
const HAVARIE_NEGATION = '\b(ne|neni|nejsou|nebyl\w*|nic|zadn\w*|bez|nikde|nikdo|nehrozi)\b';
/** Věta o tom, co už bylo (a nevrátilo se) – nepočítá se. */
const HAVARIE_STALE = '\b(loni|predloni|kdysi|minul\w*\s+(tyden|tydne|mesic|rok|zim\w*|let\w*)|pred\s+(tydnem|mesicem|rokem|lety|\d+\s+(dny|tydny|mesici|lety))|uz\s+(je|bylo|jsou|byla|byl)\s+(opraven\w*|vyresen\w*|v\s+poradku|pryc)|opraveno|vyreseno)\b';
const HAVARIE_STALE_BUT = '\b(znovu|zase|opet|ted|prave|porad|stale|dnes)\b';
/** Obecná tísňová čísla. */
const HAVARIE_NUMBERS = ['112' => 'tísňová linka', '150' => 'hasiči', '155' => 'záchranná služba', '158' => 'policie', '1239' => 'únik plynu'];

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'havarie_ready', 'tables' => ['ticket_urgency']];
$GLOBALS['EXT_TICKET_ACTIONS'][] = 'havarie_admin_block';

function havarie_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_urgency (ticket_id $int NOT NULL PRIMARY KEY, level {$s(10)}, kinds {$s(100)}, auto $int NOT NULL DEFAULT 0,"
        . " changed_by $int NOT NULL DEFAULT 0, changed_at {$s(19)})" . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}

/** Text pro porovnání: malá písmena bez diakritiky, mezery sjednocené (stejně jako v JS: NFD bez diakritických znamének). */
function havarie_norm(string $text): string
{
    $text = mb_strtolower($text);
    $text = strtr($text, ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't',
        'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z', 'ä' => 'a', 'ľ' => 'l', 'ĺ' => 'l', 'ŕ' => 'r', 'ô' => 'o', 'ö' => 'o', 'ü' => 'u']);
    return preg_replace('/[ \t\x{00a0}]+/u', ' ', $text);
}

/** Rozpozná druhy havárie v textu hlášení; vrací klíče z HAVARIE_KINDS (prázdné pole = běžné hlášení). */
function havarie_detect(string $text): array
{
    $found = [];
    foreach (preg_split('/[.!?;\n]+/', havarie_norm($text)) as $sentence) {
        $sentence = trim($sentence);
        if ($sentence === '' || (preg_match('/' . HAVARIE_STALE . '/', $sentence) && !preg_match('/' . HAVARIE_STALE_BUT . '/', $sentence))) {
            continue;
        }
        foreach (HAVARIE_KINDS as $kind => $k) {
            if (isset($found[$kind])) {
                continue;
            }
            foreach ($k['patterns'] as $p) {
                if (!preg_match_all('/' . $p . '/', $sentence, $mm, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                foreach ($mm[0] as [$match, $pos]) {
                    $before = implode(' ', array_slice(preg_split('/\s+/', trim(substr($sentence, 0, $pos))), -3));
                    if (!preg_match('/' . HAVARIE_NEGATION . '/', $before . ' ' . $match)) {
                        $found[$kind] = true;
                        break 2;
                    }
                }
            }
        }
    }
    return array_values(array_filter(array_keys(HAVARIE_KINDS), fn($k) => isset($found[$k])));
}

/** Vzory pro rozpoznání v prohlížeči (stejné jako na serveru). */
function havarie_js_rules(): array
{
    return ['kinds' => array_map(fn($k) => $k['patterns'], HAVARIE_KINDS), 'neg' => HAVARIE_NEGATION, 'stale' => HAVARIE_STALE, 'staleBut' => HAVARIE_STALE_BUT];
}

/** Havarijní kontakty domu s telefonem (stránka Kontakty, skupina Havarijní servis). */
function havarie_contacts(): array
{
    return all("SELECT role, name, phone FROM contacts WHERE grp = 'havarie' AND phone <> '' ORDER BY sort, id LIMIT 8");
}

/** Dodavatelé z evidence, jejichž obor (nebo název) odpovídá druhům havárie. */
function havarie_suppliers(array $kinds): array
{
    $words = [];
    foreach ($kinds as $kind) {
        $words = array_merge($words, HAVARIE_KINDS[$kind]['fields'] ?? []);
    }
    if (!$words) {
        return [];
    }
    try {
        $rows = all('SELECT id, name, field, phone, email FROM suppliers ORDER BY name');
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $s) {
        $hay = havarie_norm($s['field'] . ' ' . $s['name']);
        foreach ($words as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '/', $hay)) {
                $out[] = $s;
                break;
            }
        }
    }
    return array_slice($out, 0, 4);
}

/** Priorita hlášení: ['level' => 'urgent'|'normal', 'kinds' => [...], 'auto' => bool], nebo null (nikdy nenastavená = běžná). */
function havarie_get(int $ticketId): ?array
{
    havarie_ready();
    $r = db_once('ticket_urgency', fn() => array_column(all('SELECT * FROM ticket_urgency'), null, 'ticket_id'))[$ticketId] ?? null;
    return $r ? ['level' => $r['level'], 'kinds' => array_values(array_filter(explode(',', $r['kinds']))), 'auto' => (bool) $r['auto']] : null;
}
function havarie_urgent(int $ticketId): bool
{
    return (havarie_get($ticketId)['level'] ?? '') === 'urgent';
}
/** Naléhavá hlášení z daného výběru: [id => druhy]. */
function havarie_urgent_map(array $ticketIds): array
{
    havarie_ready();
    $ids = array_values(array_filter(array_map('intval', $ticketIds)));
    if (!$ids) {
        return [];
    }
    $out = [];
    foreach (all("SELECT ticket_id, kinds FROM ticket_urgency WHERE level = 'urgent' AND ticket_id IN (" . implode(',', $ids) . ')') as $r) {
        $out[(int) $r['ticket_id']] = array_values(array_filter(explode(',', $r['kinds'])));
    }
    return $out;
}
function havarie_save(int $ticketId, string $level, array $kinds, bool $auto, int $by = 0): void
{
    havarie_ready();
    q('DELETE FROM ticket_urgency WHERE ticket_id = ?', [$ticketId]);
    q('INSERT INTO ticket_urgency (ticket_id, level, kinds, auto, changed_by, changed_at) VALUES (?,?,?,?,?,?)',
        [$ticketId, $level === 'urgent' ? 'urgent' : 'normal', implode(',', array_intersect($kinds, array_keys(HAVARIE_KINDS))), $auto ? 1 : 0, $by, date('Y-m-d H:i:s')]);
}
function havarie_labels(array $kinds): string
{
    return implode(', ', array_map(fn($k) => HAVARIE_KINDS[$k]['label'] ?? $k, $kinds));
}

/** Nové hlášení: rozpozná havárii a uloží prioritu „naléhavé“. Vrací druhy havárie (prázdné = běžné hlášení). */
function havarie_on_new_ticket(int $ticketId, string $text): array
{
    $kinds = havarie_detect($text);
    if ($kinds) {
        havarie_save($ticketId, 'urgent', $kinds, true);
        if (function_exists('ticket_log_add')) {
            ticket_log_add($ticketId, 'priority', 'Naléhavé – rozpoznána havárie: ' . havarie_labels($kinds), ['id' => 0, 'name' => 'Web']);
        }
    }
    return $kinds;
}

/** Správce změnil prioritu. */
function havarie_set(int $ticketId, bool $urgent, ?array $by = null): void
{
    $old = havarie_get($ticketId);
    if (($old['level'] ?? 'normal') === ($urgent ? 'urgent' : 'normal')) {
        return;
    }
    havarie_save($ticketId, $urgent ? 'urgent' : 'normal', $old['kinds'] ?? [], false, (int) ($by['id'] ?? 0));
    if (function_exists('ticket_log_add')) {
        ticket_log_add($ticketId, 'priority', $urgent ? 'Naléhavé' : 'Běžná priorita (není havárie)', $by);
    }
}

/** Úvod e-mailu správcům u naléhavého hlášení: co se děje, pokyny a vhodný dodavatel z evidence. */
function havarie_mail_text(array $kinds): string
{
    $lines = ['Web podle popisu rozpoznal možnou HAVÁRII (' . havarie_labels($kinds) . '). Hlášení má prioritu „naléhavé“; pokud nejde o havárii, změňte ji u hlášení.', ''];
    foreach ($kinds as $k) {
        $lines[] = '- ' . HAVARIE_KINDS[$k]['advice'];
    }
    $sup = havarie_suppliers($kinds);
    if ($sup) {
        $lines[] = '';
        $lines[] = 'Dodavatel z evidence:';
        foreach ($sup as $s) {
            $lines[] = '- ' . $s['name'] . ($s['field'] !== '' ? ' (' . $s['field'] . ')' : '') . ($s['phone'] !== '' ? ', tel. ' . $s['phone'] : '');
        }
    }
    return implode("\n", $lines);
}

/** Řazení v administraci: otevřená naléhavá hlášení nahoru (jinak pořadí beze změny). */
function havarie_sort(array $tickets): array
{
    $urgent = havarie_urgent_map(array_column($tickets, 'id'));
    $top = $rest = [];
    foreach ($tickets as $t) {
        isset($urgent[(int) $t['id']]) && $t['status'] !== 'done' ? $top[] = $t : $rest[] = $t;
    }
    return array_merge($top, $rest);
}

/** Blok u hlášení v administraci (EXT_TICKET_ACTIONS): priorita, pokyny, návrh dodavatele, změna priority. */
function havarie_admin_block(array $t): string
{
    $h = havarie_get((int) $t['id']);
    $urgent = ($h['level'] ?? '') === 'urgent';
    $act = url('/admin/zavady/' . (int) $t['id'] . '/priorita');
    $ro = is_audit();
    $csrf = csrf_field();
    if (!$urgent) {
        return $ro || $t['status'] === 'done' ? '' : '<form method="post" action="' . $act . '" class="hav-admin-mark">' . $csrf . '<input type="hidden" name="do" value="urgent">'
            . '<button class="link" type="submit">Označit jako naléhavé (havárie)</button></form>';
    }
    $out = '<div class="hav-admin" role="note"><p><span class="tag hav-tag">Naléhavé</span> <strong>Možná havárie'
        . ($h['kinds'] ? ': ' . e(havarie_labels($h['kinds'])) : '') . '</strong>' . ($h['auto'] ? ' <small class="muted">(rozpoznáno podle popisu)</small>' : '') . '</p>';
    $sup = havarie_suppliers($h['kinds']);
    if ($sup) {
        $out .= '<p>Dodavatel z evidence:</p><ul class="plain-list">';
        foreach ($sup as $s) {
            $out .= '<li>' . e($s['name']) . ($s['field'] !== '' ? ' <small class="muted">(' . e($s['field']) . ')</small>' : '')
                . ($s['phone'] !== '' ? ' · <a href="' . e(tel_href($s['phone'])) . '">' . e($s['phone']) . '</a>' : '');
            if (!$ro && (int) ($t['supplier_id'] ?? 0) !== (int) $s['id']) {
                $out .= ' <form method="post" action="' . $act . '" class="inline-form">' . $csrf . '<input type="hidden" name="do" value="supplier"><input type="hidden" name="supplier_id" value="' . (int) $s['id'] . '">'
                    . '<button class="btn btn-small btn-ghost" type="submit">Přiřadit k hlášení</button></form>';
            } elseif ((int) ($t['supplier_id'] ?? 0) === (int) $s['id']) {
                $out .= ' <small class="muted">– přiřazen</small>';
            }
            $out .= '</li>';
        }
        $out .= '</ul>';
    }
    if (!$ro) {
        $out .= '<form method="post" action="' . $act . '">' . $csrf . '<input type="hidden" name="do" value="normal"><button class="link" type="submit">Není havárie – nastavit běžnou prioritu</button></form>';
    }
    return $out . '</div>';
}
