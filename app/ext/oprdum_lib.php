<?php
declare(strict_types=1);

/*
 * Oprava a dům (součást Oprav, edice Standard): anketa a hlasování mimo zasedání založené z opravy a postup, který vidí obyvatelé.
 * Vazby drží tabulka opr_links (zakládá ji opr_ready()). Obyvatelé nikdy nevidí ceny, nabídky, vady ani popis opravy,
 * a jen opravy, u kterých to výbor zapnul (shown = 1).
 */

$GLOBALS['EXT_RESIDENT_NAV']['/opravy'] = ['Opravy v domě', fn() => (bool) opr_shown()];

/** Vazby opravy: poll_id (hlasování per rollam), survey_id (anketa), shown (vidí ji obyvatelé). */
function opr_links(int $repairId): array
{
    opr_ready();
    $l = one('SELECT * FROM opr_links WHERE repair_id = ?', [$repairId]) ?? [];
    return array_map('intval', $l) + ['repair_id' => $repairId, 'poll_id' => 0, 'survey_id' => 0, 'shown' => 0];
}
function opr_links_set(int $repairId, array $set): void
{
    $l = array_intersect_key($set, ['poll_id' => 1, 'survey_id' => 1, 'shown' => 1]) + opr_links($repairId);
    q('DELETE FROM opr_links WHERE repair_id = ?', [$repairId]);
    q('INSERT INTO opr_links (repair_id, poll_id, survey_id, shown) VALUES (?,?,?,?)', [$repairId, (int) $l['poll_id'], (int) $l['survey_id'], (int) $l['shown']]);
}
/** Oprava z adresy (?oprava=ID) ve formuláři ankety nebo hlasování; null = bez vazby. */
function opr_from_query(): ?array
{
    $id = $_GET['oprava'] ?? '';
    return is_string($id) && ctype_digit($id) && plan_has('opravy') ? opr_get((int) $id) : null;
}

// ---------- Hlasování mimo zasedání (per rollam) ----------

/** Předvyplněné hlasování o opravě: název, odůvodnění a návrh usnesení. Co chybí, označí [doplnit]. */
function opr_poll_prefill(array $r): array
{
    $c = opr_choice((int) $r['id']);
    $body = 'Výbor navrhuje opravu „' . $r['title'] . '“.' . (trim((string) $r['description']) !== '' ? "\n\n" . trim((string) $r['description']) : '');
    if ($c['chosen_at'] !== '') {
        $body .= "\n\nVybraná firma: " . $c['supplier'] . ((float) $c['price'] > 0 ? ', cena ' . modf_money((float) $c['price']) . ' bez DPH' : '') . '.'
            . (trim((string) $c['reason']) !== '' ? "\nDůvod výběru: " . trim((string) $c['reason']) : '');
    }
    return ['title' => mb_substr((preg_match('/^oprav/iu', $r['title']) ? '' : 'Oprava: ') . $r['title'], 0, 200), 'body' => $body . "\n\nNabídky a další podklady: [doplnit, kde jsou k nahlédnutí]", 'items' => opr_motion($r, $c)];
}
/** Zůstalo v hlasování něco k doplnění? Vrací větu s chybou, nebo prázdné. */
function opr_poll_unfilled(string ...$texts): string
{
    return str_contains(implode("\n", $texts), '[doplnit') ? 'Doplňte místa označená [doplnit] v odůvodnění a v návrhu usnesení.' : '';
}
/** Nové hlasování patří k opravě: výsledek prvního bodu si oprava převezme. Dřívější zařazení do programu shromáždění tím přestává platit. */
function opr_poll_link(int $repairId, int $pollId): void
{
    opr_links_set($repairId, ['poll_id' => $pollId]);
    opr_steps_set($repairId, ['event_id' => 0, 'motion' => '', 'approved_on' => '']);
}
/**
 * Výsledek hlasování per rollam k opravě: ['state' => 'ceka' | 'ano' | 'ne', 'date' => konec hlasování, 'poll' => řádek]; null = žádné není.
 * Rozhoduje první bod a většina všech hlasů (§ 1214 OZ) – stejně jako protokol hlasování.
 */
function opr_poll_result(int $pollId): ?array
{
    $p = $pollId ? one('SELECT * FROM polls WHERE id = ?', [$pollId]) : null;
    if (!$p) {
        return null;
    }
    $state = 'ceka';
    if ((int) $p['published'] && poll_state($p) === 'closed') {   // koncept nikdo nehlasoval, výsledek nemá
        $item = poll_results($pollId)['items'][0] ?? null;
        $state = $item && $item['percent']['yes'] > max(POLL_LEGAL_MAJORITY, (int) $p['threshold']) ? 'ano' : 'ne';
    }
    return ['state' => $state, 'date' => (string) $p['closes_at'], 'poll' => $p];
}

// ---------- Anketa ----------

/** Předvyplněná anketa k opravě: otázka, upřesnění a možnosti. */
function opr_survey_prefill(array $r): array
{
    return ['title' => mb_strimwidth($r['title'], 0, 180, '…') . ': kdy by Vám práce vyhovovaly nejvíc?',
        'body' => 'Chystáme opravu a chceme znát Váš názor dřív, než oslovíme firmy. Anketa je jen orientační, o opravě nerozhoduje.',
        'options' => "Co nejdřív\nNa jaře\nV létě\nNa podzim\nJe mi to jedno"];
}
/** Anketa k opravě s výsledkem: survey_load() + 'lead' (nejčastější odpověď; při shodě nebo bez odpovědí prázdné); null = žádná není. */
function opr_survey(int $surveyId): ?array
{
    $s = $surveyId ? survey_load($surveyId) : null;
    if (!$s) {
        return null;
    }
    $max = $s['options'] ? max(array_map(fn($o) => (int) $o['votes'], $s['options'])) : 0;
    $top = array_values(array_filter($s['options'], fn($o) => $max > 0 && (int) $o['votes'] === $max));
    return $s + ['lead' => count($top) === 1 ? (string) $top[0]['label'] : ''];
}

// ---------- Postup pro obyvatele ----------

/** Opravy, které výbor ukazuje obyvatelům: rozpracované první, pak hotové. */
function opr_shown(): array
{
    if (!plan_has('opravy')) {
        return [];
    }
    opr_ready();
    return all("SELECT r.* FROM opr_repairs r JOIN opr_links l ON l.repair_id = r.id WHERE l.shown = 1 ORDER BY CASE WHEN r.status = 'hotovo' THEN 1 ELSE 0 END, r.id DESC LIMIT 30");
}
/**
 * Postup opravy pro obyvatele: [['title', 'state' => hotovo | ted | ceka, 'text'], …]. Bez cen, nabídek, vad a popisu;
 * firma až po objednání. $p = opr_postup_data().
 */
function opr_public_steps(array $r, array $p): array
{
    $by = array_column($p['steps'], null, 'key');
    $ok = fn(string $k) => ($by[$k]['state'] ?? '') === 'hotovo';
    $ordered = $r['status'] !== 'poptavka';
    $done = $r['status'] === 'hotovo';
    $firm = $ordered ? opr_supplier_label($r) : '';
    $out = [['Příprava', $ok('vyber') || $ordered, $ok('vyber') || $ordered ? 'Firma je vybraná.' : 'Výbor zjišťuje podmínky a vybírá firmu.']];
    if (isset($by['shromazdeni'])) {
        $a = $p['app'];
        $out[] = ['Schválení vlastníky', $a['state'] === 'ano' || ($done && $a['state'] === ''), match (true) {
            $a['state'] === 'ano' => 'Schváleno ' . cz_date($a['date']) . '.',
            $a['state'] === 'ne' => 'Návrh neprošel, výbor připraví další postup.',
            $a['state'] === 'ceka' && $a['poll'] !== null => (int) $a['poll']['published'] && poll_state($a['poll']) === 'open'
                ? 'Hlasuje se mimo zasedání do ' . cz_date($a['date']) . '.' : 'O opravě rozhodnou vlastníci.',   // nespuštěné hlasování se sousedům nehlásí
            $a['state'] === 'ceka' => 'Je v programu: ' . $a['event']['title'] . ' ' . cz_date($a['date']) . '.',
            $done => 'Oprava je hotová.',
            default => 'O opravě rozhodnou vlastníci.',
        }];
    }
    $out[] = ['Objednání', $ordered, $ordered ? 'Objednáno' . ($r['ordered_on'] !== '' ? ' ' . cz_date($r['ordered_on']) : '') . ($firm !== '' ? ', provede firma ' . $firm : '') . '.' : 'Zatím není objednaná.'];
    $over = $p['s']['handover_on'];
    $open = (bool) array_filter($p['defects'], fn($d) => $d['done_on'] === '');
    $out[] = ['Dokončení', $done && !$open, $done ? 'Práce jsou hotové' . ($over !== '' ? ', převzaté ' . cz_date($over) : '') . '.' . ($open ? ' Firma ještě dodělává nedostatky.' : '') : 'Čeká na dokončení prací.'];
    $now = false;
    return array_map(function (array $x) use (&$now): array {
        $state = $x[1] ? 'hotovo' : ($now ? 'ceka' : 'ted');
        $now = $now || !$x[1];
        return ['title' => $x[0], 'state' => $state, 'text' => $x[2]];
    }, $out);
}
/** Vše pro stránku /opravy: [['r', 'steps', 'poll' => běžící hlasování pro vlastníky, 'survey' => běžící anketa], …]. */
function opr_public_list(): array
{
    $tenant = (user()['kind'] ?? 'owner') === 'tenant';
    return array_map(function (array $r) use ($tenant): array {
        $id = (int) $r['id'];
        $p = opr_postup_data($r, opr_offers($id), opr_choice($id));
        $poll = $p['app']['poll'];
        $s = $p['survey'];
        return ['r' => $r, 'steps' => opr_public_steps($r, $p),
            'poll' => $poll && !$tenant && feature_on('hlasovani') && (int) $poll['published'] && poll_state($poll) === 'open' ? $poll : null,
            'survey' => $s && (int) $s['published'] && $s['open'] && feature_on('ankety') && plan_has('ankety') ? $s : null];
    }, opr_shown());
}
/** Opravy domu pro AI asistenta obyvatel: totéž, co vidí na stránce /opravy. */
function opr_asist(): ?array
{
    $lines = [];
    foreach (array_slice(opr_public_list(), 0, 6) as $x) {
        $now = current(array_filter($x['steps'], fn($s) => $s['state'] === 'ted')) ?: end($x['steps']);
        $lines[] = '- „' . $x['r']['title'] . '“ – ' . $now['title'] . ': ' . $now['text'];
    }
    return $lines ? ['Opravy v domě', '/opravy', implode("\n", $lines)] : null;
}
