<?php
declare(strict_types=1);

/*
 * AI blok G – data domu pro AI asistenta (app/assistant_lib.php).
 *
 * Záměr dotazu se pozná levně, podle klíčových slov (bez AI). Jen když se tazatel ptá, přidá se k podkladům
 * odpovídající výřez dat – a jen to, co by na webu sám viděl:
 *  - příští termíny (přihlášený, Termíny zapnuté) → /terminy,
 *  - spotřeba a odečty JEHO jednotek (Odečty zapnuté) → /odecty,
 *  - stav JEHO hlášení závad (Závady zapnuté) a jeho hlášení o webu → /zavady, /hlaseni,
 *  - předpis a nedoplatek JEHO jednotek, jen u vlastníka a když dům má Platby → /platby.
 *  - opravy, které výbor ukazuje obyvatelům (bez cen a nabídek) → /opravy.
 * Osobní data (spotřeba, závady, platby) jdou vypnout klíčem ai_assistant_data (výchozí zapnuto).
 * Údaje jiných jednotek se nikdy nepřidávají; jména se neposílají (místo jména správce „výbor“).
 */

/** Slova, podle kterých se pozná, že se tazatel ptá na sebe („moje“, „kolik mám“…). Bez diakritiky. */
const ASIST_SELF = '/(?<![a-z])(moj|muj|mym|mou|mne|mi|jsem|mam|mame|nas|nase|nam|platim|platime|dluzim|kolik|spotreboval|nahlasil|poslal)/';
const ASIST_INTENTS = [
    'terminy' => ['/(?<![a-z])(termin|shromazd|schuz|akce|akci|pristi|nejbliz|kalendar|odstavk|brigad|kdy (bude|je) (dalsi|pristi))/', false],
    'spotreba' => ['/(?<![a-z])(odect|odecet|spotreb|vodomer|merid|meric|protop|natoc|kubik|m3)/', true],
    'zavady' => ['/(?<![a-z])(zavad|hlasen|pozadav|porouch|reklamac)/', true],
    'platby' => ['/(?<![a-z])(predpis|nedoplat|dluh|preplat|zaloh|platb|zaplat|uhrad|variabil|kolik platim|kolik platime)/', true],
    'opravy' => ['/(?<![a-z])(oprav(a|y|u|e|ou)|rekonstrukc[a-z]*)(?![a-z])/', false],
];

/** Záměry dotazu: ['terminy', 'spotreba', …]. Osobní záměry jen s osobním slovem („moje závada“, „kolik mám zaplatit“). */
function asist_intents(string $q): array
{
    $n = search_norm($q);
    $self = (bool) preg_match(ASIST_SELF, $n);
    $out = [];
    foreach (ASIST_INTENTS as $key => [$re, $personal]) {
        if (preg_match($re, $n) && (!$personal || $self)) {
            $out[] = $key;
        }
    }
    return $out;
}

/** Měsíc „10/2026“. */
function asist_month(string $ym): string
{
    return (int) substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
}
/** Částka v Kč bez haléřů, je-li celá. */
function asist_czk(float $x): string
{
    return number_format($x, abs($x - round($x)) < 0.005 ? 0 : 2, ',', "\u{a0}") . "\u{a0}Kč";
}

/** Příští termíny (nejvýše 5), program jen zkrácený. */
function asist_events(): ?array
{
    $rows = all("SELECT * FROM events WHERE event_date >= date('now','localtime') ORDER BY event_date, event_time LIMIT 5");
    if (!$rows) {
        return ['Termíny domu', '/terminy', 'Žádné budoucí termíny nejsou na webu zapsané.'];
    }
    $lines = [];
    foreach ($rows as $ev) {
        $line = '- ' . cz_date($ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . ': ' . $ev['title'] . ($ev['place'] !== '' ? ', ' . $ev['place'] : '');
        $prog = trim(preg_replace('/\s+/u', ' ', (string) $ev['program']));
        if ($prog !== '') {
            $line .= '. Program: ' . (mb_strlen($prog) > 300 ? mb_substr($prog, 0, 297) . '…' : $prog);
        }
        $lines[] = $line;
    }
    return ['Příští termíny', '/terminy', implode("\n", $lines)];
}

/** Spotřeba za poslední 3 uzavřené měsíce a poslední stavy měřidel – jen jednotky tazatele. */
function asist_consumption(array $units): ?array
{
    if (!$units) {
        return null;
    }
    $names = [];
    foreach (all('SELECT * FROM units WHERE id IN (' . implode(',', array_map('intval', $units)) . ')') as $un) {
        $names[(int) $un['id']] = unit_name($un);
    }
    $lines = [];
    $byKind = [];
    foreach (array_slice(monthly_consumption($units, 4), 0, 3, true) as $ym => $items) {
        foreach ($items as [$unitId, $kind, , $use]) {
            $byKind[$unitId . '|' . $kind][$ym] = ($byKind[$unitId . '|' . $kind][$ym] ?? 0) + $use;
        }
    }
    foreach ($byKind as $key => $months) {
        [$unitId, $kind] = explode('|', $key);
        $parts = [];
        foreach ($months as $ym => $use) {
            $parts[] = asist_month($ym) . ' ' . str_replace('.', ',', (string) round($use, 2)) . ' ' . meter_unit_label($kind);
        }
        $lines[] = '- ' . ($names[(int) $unitId] ?? 'jednotka') . ', ' . (READING_KINDS[$kind] ?? $kind) . ' – spotřeba: ' . implode('; ', $parts);
    }
    foreach (all('SELECT r.unit_id, r.kind, r.meter_no, r.amount, r.read_date FROM readings r WHERE r.unit_id IN (' . implode(',', array_map('intval', $units)) . ')
        AND r.id = (SELECT r2.id FROM readings r2 WHERE r2.unit_id = r.unit_id AND r2.kind = r.kind AND r2.meter_no = r.meter_no ORDER BY r2.read_date DESC, r2.id DESC LIMIT 1) ORDER BY r.unit_id, r.kind LIMIT 12') as $r) {
        $lines[] = '- ' . ($names[(int) $r['unit_id']] ?? 'jednotka') . ', ' . (READING_KINDS[$r['kind']] ?? $r['kind']) . ($r['meter_no'] !== '' ? ' (měřidlo ' . $r['meter_no'] . ')' : '')
            . ' – poslední odečet ' . cz_date($r['read_date']) . ': stav ' . str_replace('.', ',', (string) (float) $r['amount']) . ' ' . meter_unit_label($r['kind']);
    }
    return ['Vaše spotřeba a odečty', '/odecty', $lines ? "Údaje jednotek tazatele (jiné jednotky asistent nevidí):\n" . implode("\n", $lines) : 'Pro jednotky tazatele nejsou na webu zatím žádné odečty.'];
}

/** Stav hlášení závad tazatele (posledních 5) a jeho hlášení o webu (posledních 3). */
function asist_tickets(array $u): array
{
    $out = [];
    if (feature_on('zavady')) {
        ticket_ready();
        $rows = all('SELECT id, subject, status, created_at, updated_at FROM tickets WHERE user_id = ? ORDER BY id DESC LIMIT 5', [(int) $u['id']]);
        $log = ticket_log(array_column($rows, 'id'), true);
        $lines = [];
        foreach ($rows as $t) {
            $line = '- „' . $t['subject'] . '“ – stav: ' . (TICKET_STATUS[$t['status']] ?? $t['status']) . ', nahlášeno ' . cz_date(substr((string) $t['created_at'], 0, 10));
            $msgs = array_values(array_filter($log[(int) $t['id']] ?? [], fn($l) => $l['kind'] === 'msg_admin'));
            if ($msgs) {
                $m = end($msgs);
                $text = trim(preg_replace('/\s+/u', ' ', (string) $m['text']));
                $line .= '; poslední zpráva výboru (' . cz_date(substr((string) $m['at'], 0, 10)) . '): ' . (mb_strlen($text) > 200 ? mb_substr($text, 0, 197) . '…' : $text);
            }
            $lines[] = $line;
        }
        $out[] = ['Vaše hlášení závad', '/zavady', $lines ? implode("\n", $lines) : 'Tazatel zatím nenahlásil žádnou závadu.'];
    }
    try {
        $reports = rq('SELECT type, body, status, reply, created_at FROM reports WHERE tenant = ? AND user_id = ? ORDER BY id DESC LIMIT 3', [TENANT, (int) $u['id']])->fetchAll();
    } catch (Throwable $e) {
        $reports = [];
    }
    if ($reports) {
        $lines = array_map(fn($r) => '- ' . (REPORT_TYPES[$r['type']] ?? 'Hlášení') . ' z ' . cz_date(substr((string) $r['created_at'], 0, 10)) . ': „' . mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $r['body'])), 0, 80)
            . '“ – stav: ' . (REPORT_STATUS[$r['status']] ?? $r['status']) . ((string) $r['reply'] !== '' ? '; odpověď: ' . mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $r['reply'])), 0, 160) : ''), $reports);
        $out[] = ['Vaše hlášení o webu', '/hlaseni', implode("\n", $lines)];
    }
    return $out;
}

/** Předpis záloh a stav účtu jednotek tazatele – stejné výpočty jako stránka Platby (včetně plateb z banky po dni stavu). */
function asist_payments(array $units): ?array
{
    if (!$units) {
        return null;
    }
    $rows = all('SELECT un.*, a.prescribed, a.balance, a.vs, a.as_of FROM units un JOIN unit_accounts a ON a.unit_id = un.id WHERE un.id IN (' . implode(',', array_map('intval', $units)) . ') ORDER BY un.entrance, un.number');
    if (!$rows) {
        return ['Vaše platby', '/platby', 'Pro jednotky tazatele zatím nejsou na webu údaje o zálohách.'];
    }
    $bank = bank_paid_since();
    $lines = [];
    foreach ($rows as $r) {
        $paid = (float) ($bank[(int) $r['id']] ?? 0);
        $bal = (float) $r['balance'] + $paid;
        $state = $bal < -0.005 ? 'nedoplatek ' . asist_czk(-$bal) : ($bal > 0.005 ? 'přeplatek ' . asist_czk($bal) : 'vyrovnáno');
        $lines[] = '- ' . unit_name($r) . ': měsíční předpis záloh ' . asist_czk((float) $r['prescribed']) . '; stav účtu' . ((string) $r['as_of'] !== '' ? ' k ' . cz_date((string) $r['as_of']) : '')
            . ($paid > 0 ? ' včetně plateb z banky po tomto dni' : '') . ': ' . $state . ((string) $r['vs'] !== '' ? '; variabilní symbol ' . $r['vs'] : '');
    }
    return ['Vaše platby a zálohy', '/platby', implode("\n", $lines)];
}

/**
 * Data domu k dotazu: [[název, adresa, text], …]. Prázdné, když se tazatel na nic takového neptá nebo to na webu nevidí.
 * $prev = předchozí otázka – použije se jen u krátkého doplňujícího dotazu bez vlastního záměru („a minulý měsíc?“).
 */
function asist_data_sources(string $q, string $prev = ''): array
{
    $u = user();
    if (!$u) {
        return [];
    }
    $intents = asist_intents($q);
    if (!$intents && $prev !== '' && preg_match('/^(a|i|jeste|tak|a co|a jak)\s/u', search_norm(trim($q))) && count(preg_split('/\s+/u', trim($q))) <= 8) {
        $intents = asist_intents($prev);
    }
    $personal = setting_on('ai_assistant_data', true);
    $units = my_unit_ids();
    $out = [];
    foreach ($intents as $intent) {
        $src = match ($intent) {
            'terminy' => feature_on('terminy') ? [asist_events()] : [],
            'spotreba' => $personal && feature_on('odecty') ? [asist_consumption($units)] : [],
            'zavady' => $personal ? asist_tickets($u) : [],
            'platby' => $personal && ($u['kind'] ?? '') === 'owner' && feature_on('platby') && (!function_exists('plan_has') || plan_has('platby')) ? [asist_payments($units)] : [],
            'opravy' => function_exists('opr_asist') ? [opr_asist()] : [],
            default => [],
        };
        foreach ($src as $s) {
            if ($s !== null) {
                $out[] = $s;
            }
        }
    }
    return $out;
}

/**
 * Ukázkový web (DEMO): asistent nevolá AI. Když k otázce našel data domu nebo úryvky, sestaví z nich odpověď bez AI,
 * aby bylo vidět, že data zná; jinak vrací null (o zbytek se postará pojistka v ai_call).
 */
function asist_demo_answer(array $sources): ?string
{
    if (!$sources) {
        return null;
    }
    $parts = ['Ukázka: na ukázkovém webu asistent odpovídá bez AI, jen z nalezených podkladů.'];
    foreach (array_slice($sources, 0, 2) as $s) {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $s[3])), fn($l) => $l !== '' && !str_starts_with($l, 'Údaje jednotek tazatele')));
        $text = implode("\n", array_slice($lines, 0, 3));
        $parts[] = $s[1] . ' [' . $s[0] . "]:\n" . (mb_strlen($text) > 400 ? mb_substr($text, 0, 397) . '…' : $text);
    }
    return implode("\n\n", $parts);
}
