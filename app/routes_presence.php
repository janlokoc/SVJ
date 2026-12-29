<?php
/*
 * Prezence na shromáždění: správce na místě odklikává, kdo je přítomen (osobně nebo přes zmocněnce),
 * web průběžně sčítá spoluvlastnické podíly a hlídá usnášeníschopnost. K zastoupení lze nahrát
 * podepsanou plnou moc předem na stránce termínu; na místě zmocněnec předkládá papírovou a správce to jen zaškrtne.
 */

const PRESENCE = ['self' => 'Osobně', 'proxy' => 'Zmocněnec'];

/** Prezenci a hlasování na shromáždění nejde začít bez podílů u všech jednotek (už rozjetá prezence se dokončí). */
function presence_blocked(int $eventId): bool
{
    return !shares_ready() && !val('SELECT 1 FROM event_presence WHERE event_id = ? UNION SELECT 1 FROM meeting_motions WHERE event_id = ? LIMIT 1', [$eventId, $eventId]);
}
/** Prezence na místě: stejné klíče jako attendance(), aby ji uměl použít i zápis ze shromáždění. */
function presence(int $eventId): array
{
    $rows = all('SELECT un.*, p.mode, p.proxy_name AS p_proxy, p.proxy_ok, p.checked_at, r.status AS rsvp, r.proxy_name AS rsvp_proxy, f.id AS file_id, f.original_name AS file_name, f.uploaded_at AS file_at
        FROM units un
        LEFT JOIN event_presence p ON p.unit_id = un.id AND p.event_id = ?
        LEFT JOIN event_rsvp r ON r.unit_id = un.id AND r.event_id = ?
        LEFT JOIN event_proxy_files f ON f.unit_id = un.id AND f.event_id = ?
        ORDER BY un.entrance, un.number + 0, un.number', [$eventId, $eventId, $eventId]);
    $byShare = (bool) $rows;
    foreach ($rows as $r) {
        $byShare = $byShare && share_value($r['share']) > 0;
    }
    foreach ($rows as &$r) {
        $r['weight'] = $byShare ? share_value($r['share']) : 1.0;
    }
    unset($r);
    // Sloučené jednotky (byt + garáž téhož vlastníka, app/ext/shromazdeni_lib.php): jeden řádek hlavní jednotky se součtem
    // podílů – jedna prezence, jeden hlas, jedna karta, jeden lístek. Prezence a hlasy připojené jednotky se nepoužijí.
    $merge = function_exists('unit_merge_map') ? unit_merge_map() : [];
    if ($merge) {
        $idx = [];
        foreach ($rows as $i => $r) {
            $idx[(int) $r['id']] = $i;
        }
        foreach ($rows as $i => $r) {
            $pi = $idx[$merge[(int) $r['id']] ?? 0] ?? null;
            if ($pi === null) {
                continue;
            }
            $rows[$pi]['weight'] += $r['weight'];
            $rows[$pi]['share_own'] ??= $rows[$pi]['share'];
            $rows[$pi]['merged'][] = $r;
            unset($rows[$i]);
        }
        $rows = array_values($rows);
        foreach ($rows as &$r) {
            if (!empty($r['merged'])) {
                $r['share'] = share_sum(array_merge([(string) $r['share_own']], array_map(fn($x) => (string) $x['share'], $r['merged'])));
            }
        }
        unset($r);
    }
    $total = $present = 0.0;
    $counts = ['yes' => 0, 'proxy' => 0, 'online' => 0, 'no' => 0, 'none' => 0];
    $missingDocs = 0;
    $granted = array_filter(grant_list('event', $eventId), fn($g) => $g['status'] === 'ok');   // plnou moc výbor viděl, když ji potvrzoval
    foreach ($rows as &$r) {
        if ($r['mode'] === 'proxy' && isset($granted[(int) $r['id']])) {
            $r['proxy_ok'] = 1;
        }
        $total += $r['weight'];
        if ($r['mode'] === 'self' || $r['mode'] === 'proxy' || $r['mode'] === 'online') {   // online = modul H (app/ext/hybrid_lib.php)
            $present += $r['weight'];
            $counts[$r['mode'] === 'self' ? 'yes' : $r['mode']]++;
            $missingDocs += $r['mode'] === 'proxy' && !$r['proxy_ok'] && !$r['file_id'] ? 1 : 0;
        } else {
            $counts['no']++;
        }
    }
    unset($r);
    foreach ($rows as &$r) {
        $r['pct'] = $total > 0 ? $r['weight'] / $total * 100 : 0.0;
    }
    unset($r);
    $percent = $total > 0 ? $present / $total * 100 : 0.0;
    // Ne méně než většina všech hlasů (§ 1206 odst. 2 OZ; stanovy ji smí jen zvýšit); náhradní shromáždění alespoň 40 % (§ 1210).
    [$threshold, $quorate] = function_exists('assembly_quorum') ? assembly_quorum($eventId, $percent) : [setting_int('quorum_percent', 50, 50, 99), $percent > setting_int('quorum_percent', 50, 50, 99)];
    return ['rows' => $rows, 'byShare' => $byShare, 'percent' => $percent, 'threshold' => $threshold, 'quorate' => $quorate,
        'counts' => $counts, 'units' => count($rows), 'missingDocs' => $missingDocs, 'started' => (bool) val('SELECT 1 FROM event_presence WHERE event_id = ?', [$eventId])];
}
/** Potřebná většina pro přijetí návrhu: [popis, základ (present|all), čitatel, jmenovatel, ostře větší?]. */
const MAJORITY = [
    'half' => ['nadpoloviční většina přítomných', 'present', 1, 2, true],
    'two_thirds' => ['alespoň 2/3 hlasů přítomných', 'present', 2, 3, false],
    'three_quarters' => ['alespoň 3/4 hlasů přítomných', 'present', 3, 4, false],
    'all_half' => ['nadpoloviční většina všech vlastníků', 'all', 1, 2, true],
    'all_three_quarters' => ['alespoň 3/4 hlasů všech vlastníků', 'all', 3, 4, false],
    'all_unanimous' => ['souhlas všech vlastníků', 'all', 1, 1, false],
];
const MOTION_CHOICES = ['yes' => 'Pro', 'no' => 'Proti', 'abstain' => 'Zdržel se'];

/**
 * Negativní hlasování v sále („kdo se nepřihlásí jako proti nebo zdržel se, je pro“) – jen když ho výbor zapnul s odkazem
 * na článek stanov (bez výslovné úpravy ve stanovách nelze z mlčení dovozovat hlas pro: NS 26 Cdo 3777/2019, 26 Cdo 3787/2022).
 * Jinak se hlasuje aktivně a přítomný bez zapsaného hlasu se počítá jako „zdržel se“.
 */
function meeting_negative(): bool
{
    return setting('meeting_negative') === '1' && trim(setting('meeting_negative_ref')) !== '';
}
/**
 * Výsledek hlasování o návrhu na shromáždění. Kdo je přítomen a neřekl jinak, hlasuje pro
 * („Kdo je proti? Kdo se zdržel?“). Uzavřený návrh vrací uložený výsledek – pozdější odchody ho nezmění.
 * Hlasy přicházejí čtyřmi způsoby (app/ext/shromazdeni_lib.php): jmenovitě v sále (zapisuje výbor), počty karet po skupinách
 * stejných podílů (u návrhu přepnutého na karty), mobilem v sále (osobně přítomný hlasuje na webu) a online (modul H).
 * Zmocněnec s plnou mocí potvrzenou výborem hlasuje také ze svého účtu, v sále i online (app/ext/zmocneni_lib.php).
 */
function motion_result(array $m, array $p): array
{
    if ($m['status'] === 'closed' && $m['result']) {
        return json_decode($m['result'], true) + ['closed' => true];
    }
    $votes = [];
    foreach (all('SELECT unit_id, choice FROM meeting_votes WHERE motion_id = ?', [$m['id']]) as $v) {
        $votes[(int) $v['unit_id']] = $v['choice'];
    }
    $sum = ['yes' => 0.0, 'no' => 0.0, 'abstain' => 0.0];
    $count = ['yes' => 0, 'no' => 0, 'abstain' => 0];
    $byMode = ['site' => $count, 'online' => $count];
    $present = $all = 0.0;
    $negative = meeting_negative();
    $eventId = (int) ($m['event_id'] ?? 0);
    $phone = $eventId && function_exists('inroom_phone_units') ? inroom_phone_units($eventId) : [];
    $tally = function_exists('card_tally') ? card_tally((int) $m['id']) : null;   // null = jmenovité hlasování
    $groupOf = $tally !== null ? card_unit_groups() : [];
    $cards = $tally !== null ? card_voters($eventId, $p) : [];
    $units = [];   // jmenovitý stav k zafixování při uzavření (protokol hlasování)
    foreach ($p['rows'] as $r) {
        $all += $r['weight'];
        if ($r['mode'] === 'self' || $r['mode'] === 'proxy' || $r['mode'] === 'online') {
            $uid = (int) $r['id'];
            $isPhone = $r['mode'] !== 'online' && isset($phone[$uid]);   // vlastník mobilem, nebo zmocněnec ze svého účtu
            $via = $r['mode'] === 'proxy' ? 'grant' : 'phone';
            $who = $r['mode'] === 'proxy' ? ['proxy' => (string) ($r['p_proxy'] ?? '')] : [];
            $present += $r['weight'];
            if ($tally !== null && !$isPhone && $r['mode'] !== 'online') {
                // Karta: hlas se sčítá po skupinách (card_apply níže), jmenovitě není známý.
                $units[$uid] = ['mode' => $r['mode'], 'choice' => 'card', 'group' => $groupOf[$uid]['id'] ?? 0, 'pct' => round((float) ($r['pct'] ?? 0), 4)] + $who;
                continue;
            }
            // Online i mobilem v sále: kdo nehlasoval, zdržel se (mlčení může být jen výpadek spojení).
            $c = $votes[$uid] ?? ($r['mode'] !== 'online' && !$isPhone && $negative ? 'yes' : 'abstain');
            $units[$uid] = ['mode' => $r['mode'], 'choice' => $c, 'pct' => round((float) ($r['pct'] ?? 0), 4)] + ($isPhone ? ['via' => $via] : []) + $who;
            $sum[$c] += $r['weight'];
            $count[$c]++;
            if ($isPhone) {
                $byMode[$via] ??= ['yes' => 0, 'no' => 0, 'abstain' => 0];
                $byMode[$via][$c]++;
            } else {
                $byMode[$r['mode'] === 'online' ? 'online' : 'site'][$c]++;
            }
        }
    }
    $cardRes = $tally !== null ? card_apply($cards, $tally, $negative ? 'yes' : 'abstain', $sum, $count, $byMode) : null;
    [$label, $basis, $num, $den, $strict] = MAJORITY[$m['majority']] ?? MAJORITY['half'];
    $base = $basis === 'all' ? $all : $present;
    $ratio = $base > 0 ? $sum['yes'] / $base : 0.0;
    $need = $num / $den;
    $enough = $strict ? $ratio > $need + 1e-9 : $ratio >= $need - 1e-9;
    $pct = fn(float $x) => $present > 0 ? $x / $present * 100 : 0.0;
    return ['yes' => $pct($sum['yes']), 'no' => $pct($sum['no']), 'abstain' => $pct($sum['abstain']), 'count' => $count,
        'yesOfAll' => $all > 0 ? $sum['yes'] / $all * 100 : 0.0, 'basis' => $basis, 'label' => $label, 'quorate' => $p['quorate'],
        'passed' => $p['quorate'] && $enough && $base > 0 && !($cardRes['over'] ?? []), 'presentPct' => $p['percent'], 'closed' => false, 'votes' => $votes, 'byMode' => $byMode, 'units' => $units, 'negative' => $negative]
        + ($cardRes !== null ? ['cards' => $cardRes['groups'], 'cardsOver' => $cardRes['over']] : []);
}
function motion_verdict(array $r): string
{
    if (!empty($r['cardsOver'])) {
        return 'Počty karet nesedí: ve skupině ' . implode(', ', $r['cardsOver']) . ' je zvednutých karet víc, než kolik je v sále hlasujících kartou. Přepočítejte je, nebo opravte prezenci.';
    }
    if (!$r['quorate']) {
        return 'Shromáždění není usnášeníschopné – usnesení nelze přijmout.';
    }
    return ($r['passed'] ? 'Návrh prošel' : 'Návrh neprošel') . ' – pro hlasovalo ' . percent_cz($r['basis'] === 'all' ? $r['yesOfAll'] : $r['yes']) . ($r['basis'] === 'all' ? ' všech vlastníků' : ' přítomných') . ', potřeba je ' . $r['label'] . '.';
}
function motion_summary(array $r): array
{
    return ['yes' => percent_cz($r['yes']), 'no' => percent_cz($r['no']), 'abstain' => percent_cz($r['abstain']), 'cyes' => $r['count']['yes'], 'cno' => $r['count']['no'], 'cabstain' => $r['count']['abstain'],
        'wyes' => round($r['yes'], 1), 'wno' => round($r['no'], 1), 'wabstain' => round($r['abstain'], 1), 'passed' => $r['passed'], 'verdict' => motion_verdict($r)];
}
/**
 * Body programu jako kandidáti na hlasování: [text, hlasuje se?]. Procedurální body (zahájení, diskuze,
 * ukončení) a poznámky typu „Účast nutná“ web předvybere jako nehlasované; správce volbu může změnit.
 */
function program_points(string $program): array
{
    $out = [];
    $bullet = '/^\s*(?:[-–•*]|\d+[.)])\s+/u';
    $lines = preg_split('/\R/u', $program);
    // Má-li program odrážky, řádky bez odrážky jsou jen poznámky k bodu („Účast nutná“), ne samostatné body.
    $hasBullets = (bool) preg_grep($bullet, $lines);
    foreach ($lines as $line) {
        if ($hasBullets && !preg_match($bullet, $line)) {
            // Upřesnění pod bodem, které říká, o čem se rozhoduje („Schvaluje se zvýšení z 110 na 170 Kč“), patří ke znění návrhu.
            $note = trim(str_replace('**', '', $line));
            if ($out && $out[count($out) - 1][1] && preg_match('/^(schval|volí|volba|bere se na vědomí|bere na vědomí|návrh)/iu', $note)) {
                $out[count($out) - 1][0] = mb_substr($out[count($out) - 1][0] . ' – ' . mb_strtolower(mb_substr($note, 0, 1)) . mb_substr($note, 1), 0, 300);
            }
            continue;
        }
        $t = trim(str_replace('**', '', preg_replace($bullet, '', $line)));   // tučné zvýraznění do názvu návrhu nepatří
        if ($t === '' || mb_strlen($t) < 4) {
            continue;
        }
        $skip = (bool) preg_match('/^(zahájení|ukončení|závěr|podněty|diskuz|různé|informace|zpráva|účast|prezence|kontrola usnášeníschopnosti)/iu', $t);
        // „Zahájení a volba zapisovatele“: o volbě (předsedajícího, zapisovatele, ověřovatele) se hlasuje, i když je ve stejném bodě se zahájením.
        if ($skip && preg_match('/(?<!\pL)(volba|volí|zvolení|schválení|schvaluje)(?!\pL)/iu', $t)) {
            $skip = false;
        }
        $out[] = [mb_substr($t, 0, 300), !$skip];
    }
    return $out;
}
/**
 * Kandidáti na návrhy k hlasování: [[znění, hlasuje se?, většina], …]. U shromáždění z bodů programu (přepínač „hlasuje se“,
 * znění návrhu usnesení – app/ext/shromazdeni_lib.php), jinak odhadem z textového programu.
 */
function meeting_program_candidates(array $ev): array
{
    if (function_exists('assembly_points') && assembly_is($ev) && ($pts = assembly_points((int) $ev['id']))) {
        return array_map(fn($pt) => [assembly_point_motion($pt), (bool) $pt['vote'], isset(MAJORITY[$pt['majority']]) ? $pt['majority'] : 'half'], $pts);
    }
    return array_map(fn($x) => [$x[0], $x[1], 'half'], program_points((string) ($ev['program'] ?? '')));
}
/** Návrhy k termínu s výsledky. */
function meeting_motions(int $eventId, array $p): array
{
    $out = [];
    foreach (all('SELECT * FROM meeting_motions WHERE event_id = ? ORDER BY sort, id', [$eventId]) as $m) {
        $out[] = $m + ['res' => motion_result($m, $p)];
    }
    return $out;
}

/** Souhrn pro průběžnou aktualizaci stránky (JSON). */
function presence_summary(array $p): array
{
    return ['percent' => percent_cz($p['percent']), 'width' => round(min(100, $p['percent']), 1), 'quorate' => $p['quorate'], 'self' => $p['counts']['yes'], 'proxy' => $p['counts']['proxy'], 'online' => $p['counts']['online'] ?? 0,
        'absent' => $p['counts']['no'], 'units' => $p['units'], 'missingDocs' => $p['missingDocs'],
        'verdict' => $p['quorate'] ? 'Shromáždění je usnášeníschopné.' : 'Shromáždění zatím není usnášeníschopné – chybí ' . percent_cz(max(0, $p['threshold'] - $p['percent'])) . ' a alespoň jeden další hlas.'];
}
/** Uloží nahranou plnou moc k jednotce (nahradí dřívější). Vrací text chyby, nebo null. */
function proxy_file_save(int $eventId, int $unitId, int $userId): ?string
{
    $f = $_FILES['file'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return 'Vyberte soubor s podepsanou plnou mocí (PDF nebo fotografie).';
    }
    if (!in_array(strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        return 'Plnou moc nahrajte jako PDF nebo fotografii (JPG, PNG).';
    }
    $up = store_upload($f);
    if (is_string($up)) {
        return $up;
    }
    proxy_file_delete($eventId, $unitId);
    q('INSERT INTO event_proxy_files (event_id, unit_id, filename, original_name, size, uploaded_by, uploaded_at) VALUES (?,?,?,?,?,?,?)',
        [$eventId, $unitId, $up[0], mb_substr($up[1], 0, 250), $up[2], $userId, date('Y-m-d H:i:s')]);
    return null;
}
function proxy_file_delete(int $eventId, int $unitId): void
{
    foreach (all('SELECT id, filename FROM event_proxy_files WHERE event_id = ? AND unit_id = ?', [$eventId, $unitId]) as $old) {
        if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $old['filename'])) {
            @unlink(UPLOAD_DIR . '/' . $old['filename']);
        }
        q('DELETE FROM event_proxy_files WHERE id = ?', [$old['id']]);
    }
}

// ---------- Správce: prezence na místě ----------

$route('GET', '/admin/terminy/(\d+)/prezence-na-miste', function (int $id) {
    require_admin();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    $p = presence($id);
    render('admin/presence', ['title' => 'Prezence: ' . $ev['title'], 'ev' => $ev, 'p' => $p, 'sharesBlock' => presence_blocked($id), 'motions' => meeting_motions($id, $p), 'errors' => array_filter([$_SESSION['presence_error'] ?? null])]);
    unset($_SESSION['presence_error']);
});
$route('POST', '/admin/terminy/(\d+)/prezence-na-miste', function (int $id) {
    $admin = require_admin();
    one('SELECT id FROM events WHERE id = ?', [$id]) ?? not_found();
    $do = post('do');
    $unitId = (int) post('unit_id');
    if (presence_blocked($id)) {
        $_SESSION['presence_error'] = 'Nejdřív doplňte spoluvlastnické podíly u všech jednotek.';
        redirect('/admin/terminy/' . $id . '/prezence-na-miste');
    }
    if ($do === 'reset') {
        $keep = implode(',', array_keys(grant_remote_units($id))) ?: '0';   // zmocněnci připojení online zůstávají stejně jako vlastníci
        q("DELETE FROM event_presence WHERE event_id = ? AND mode <> 'online' AND unit_id NOT IN ($keep)", [$id]);
        if (function_exists('assembly_ready')) {
            assembly_ready();
            q("DELETE FROM meeting_inroom WHERE event_id = ? AND unit_id NOT IN ($keep)", [$id]);   // kdo hlasuje mobilem se zapíše znovu s prezencí
        }
        audit('presence', 'Prezence vynulována');
        flash('Prezence na místě byla vynulována (online připojení zůstali). Plné moci zůstaly nahrané.');
        redirect('/admin/terminy/' . $id . '/prezence-na-miste');
    }
    // ---- Návrhy a hlasování na shromáždění ----
    if ($do === 'motion-add') {
        $title = trim(mb_substr(post('title'), 0, 300));
        if ($title === '') {
            $_SESSION['presence_error'] = 'Napište znění návrhu.';
        } else {
            q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,?,?,?,'open','')",
                [$id, $title, isset(MAJORITY[post('majority')]) ? post('majority') : 'half', (int) val('SELECT COALESCE(MAX(sort), 0) + 1 FROM meeting_motions WHERE event_id = ?', [$id])]);
            audit('presence', 'Návrh k hlasování: ' . $title);
        }
        redirect('/admin/terminy/' . $id . '/prezence-na-miste#navrhy');
    }
    if ($do === 'motion-program') {
        $points = meeting_program_candidates(one('SELECT * FROM events WHERE id = ?', [$id]) ?? ['id' => $id, 'program' => '']);
        $have = array_flip(array_column(all('SELECT title FROM meeting_motions WHERE event_id = ?', [$id]), 'title'));
        $sort = (int) val('SELECT COALESCE(MAX(sort), 0) FROM meeting_motions WHERE event_id = ?', [$id]);
        $added = 0;
        foreach ((array) ($_POST['points'] ?? []) as $i) {
            $t = $points[(int) $i][0] ?? null;
            if ($t !== null && !isset($have[$t])) {
                q("INSERT INTO meeting_motions (event_id, title, majority, sort, status, closed_at) VALUES (?,?,?,?,'open','')", [$id, $t, $points[(int) $i][2] ?? 'half', ++$sort]);
                $have[$t] = true;
                $added++;
            }
        }
        audit('presence', 'Návrhy z programu: ' . $added);
        flash($added ? "Z programu vzniklo $added návrhů k hlasování. U každého můžete upravit znění a potřebnou většinu." : 'Nevybrali jste žádný nový bod programu.', $added ? 'ok' : 'info');
        redirect('/admin/terminy/' . $id . '/prezence-na-miste#navrhy');
    }
    if (str_starts_with($do, 'motion-') || $do === 'vote' || $do === 'vote-rest') {
        $m = one('SELECT * FROM meeting_motions WHERE id = ? AND event_id = ?', [(int) post('motion_id'), $id]) ?? not_found();
        if ($do === 'motion-edit') {
            $title = trim(mb_substr(post('title'), 0, 300));
            if ($title !== '') {
                q('UPDATE meeting_motions SET title = ?, majority = ? WHERE id = ?', [$title, isset(MAJORITY[post('majority')]) ? post('majority') : $m['majority'], $m['id']]);
            }
        } elseif ($do === 'motion-delete') {
            q('DELETE FROM meeting_votes WHERE motion_id = ?', [$m['id']]);
            function_exists('card_mode_set') && card_mode_set((int) $m['id'], false);
            q('DELETE FROM meeting_motions WHERE id = ?', [$m['id']]);
        } elseif ($do === 'motion-close') {
            $r = motion_result($m, presence($id));
            unset($r['closed']);
            if (!empty($r['cardsOver'])) {
                flash(motion_verdict($r) . ' Návrh zůstal otevřený.', 'error');
                redirect('/admin/terminy/' . $id . '/prezence-na-miste#m' . $m['id']);
            }
            q("UPDATE meeting_motions SET status = 'closed', result = ?, closed_at = ? WHERE id = ?", [json_encode($r, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s'), $m['id']]);
            if (function_exists('hybrid_live_set')) {
                hybrid_live_end($id, (int) $m['id'], (int) $admin['id'], false);   // uzavřením končí i hlasování online
            }
            audit('presence', 'Hlasování uzavřeno: ' . $m['title'] . ' · ' . ($r['passed'] ? 'přijato' : 'nepřijato'));
            votelog(['event_id' => $id, 'motion_id' => $m['id'], 'user_id' => $admin['id'], 'action' => 'close', 'detail' => motion_verdict($r)]);
        } elseif ($do === 'motion-reopen') {
            q("UPDATE meeting_motions SET status = 'open', result = NULL, closed_at = '' WHERE id = ?", [$m['id']]);
            votelog(['event_id' => $id, 'motion_id' => $m['id'], 'user_id' => $admin['id'], 'action' => 'reopen']);
        } elseif ($do === 'vote-rest' && $m['status'] !== 'closed' && isset(MOTION_CHOICES[post('choice')])) {
            // Aktivní hlasování v sále: po sečtení rukou zapíše zvolený hlas všem přítomným v sále, kteří ještě hlas zapsaný nemají.
            $n = 0;
            $phone = function_exists('inroom_phone_units') ? inroom_phone_units($id) : [];
            foreach (presence($id)['rows'] as $r) {
                if (in_array($r['mode'], ['self', 'proxy'], true) && !isset($phone[(int) $r['id']]) && !val('SELECT 1 FROM meeting_votes WHERE motion_id = ? AND unit_id = ?', [$m['id'], $r['id']])) {
                    q('INSERT INTO meeting_votes (motion_id, unit_id, choice) VALUES (?,?,?)', [$m['id'], $r['id'], post('choice')]);
                    votelog(['event_id' => $id, 'motion_id' => $m['id'], 'unit_id' => $r['id'], 'user_id' => $admin['id'], 'action' => 'vote', 'choice' => post('choice'), 'method' => 'site', 'detail' => 'hromadně – ostatní v sále']);
                    $n++;
                }
            }
            audit('presence', 'Hlasy v sále hromadně: ' . MOTION_CHOICES[post('choice')] . ' · ' . $n . ' jednotek · ' . $m['title']);
            flash('Zapsáno ' . $n . ' jednotkám v sále: ' . mb_strtolower(MOTION_CHOICES[post('choice')]) . '.');
        } elseif ($do === 'vote' && $m['status'] !== 'closed') {
            $choice = post('choice');
            $unit = (int) post('unit_id');
            // Online přítomný (a v sále hlasující mobilem) hlasuje sám na webu (ověřený přihlášením); výbor jeho hlas nezapisuje ani nepřepisuje.
            $isPhone = function_exists('inroom_phone_units') && isset(inroom_phone_units($id)[$unit]);
            if ($isPhone || val("SELECT 1 FROM event_presence WHERE event_id = ? AND unit_id = ? AND mode = 'online'", [$id, $unit])) {
                $msg = $isPhone ? 'Jednotka v sále hlasuje mobilem – hlasuje sama na webu. Když jí mobil nefunguje, přepněte ji v prezenci na hlasování kartou.' : 'Jednotka je přítomná online – hlasuje sama na webu.';
                if (post('ajax') === '1') {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                flash($msg, 'error');
                redirect('/admin/terminy/' . $id . '/prezence-na-miste#m' . $m['id']);
            }
            // Negativní hlasování: „pro“ je výchozí, zapisuje se jen proti / zdržel se. Aktivní hlasování: každý hlas výslovně.
            if (isset(MOTION_CHOICES[$choice]) && ($choice !== 'yes' || !meeting_negative())) {
                q('INSERT INTO meeting_votes (motion_id, unit_id, choice) VALUES (?,?,?) ON CONFLICT(motion_id, unit_id) DO UPDATE SET choice = excluded.choice', [$m['id'], $unit, $choice]);
            } else {
                q('DELETE FROM meeting_votes WHERE motion_id = ? AND unit_id = ?', [$m['id'], $unit]);
            }
            if (isset(MOTION_CHOICES[$choice])) {
                votelog(['event_id' => $id, 'motion_id' => $m['id'], 'unit_id' => $unit, 'user_id' => $admin['id'], 'action' => 'vote', 'choice' => $choice, 'method' => 'site']);
            }
            if (post('ajax') === '1') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true] + motion_summary(motion_result($m, presence($id))), JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        redirect('/admin/terminy/' . $id . '/prezence-na-miste#m' . $m['id']);
    }
    if (!val('SELECT 1 FROM units WHERE id = ?', [$unitId])) {
        not_found();
    }
    $mode = post('mode');
    $remoteGrant = isset(grant_remote_units($id)[$unitId]);
    if ($remoteGrant && $mode !== 'proxy') {
        grant_close_remote($id, $unitId);   // přišel vlastník, nebo výbor zmocněnce odhlásil
    }
    if ($remoteGrant && $mode === 'proxy') {
        // Zmocněnec je připojený online a hlasuje sám – uložení řádku v prezenci na tom nic nemění.
    } elseif (isset(PRESENCE[$mode])) {
        $proxy = $mode === 'proxy' ? mb_substr(post('proxy_name'), 0, 190) : '';
        if ($mode === 'proxy' && $proxy === '') {
            $proxy = (string) val("SELECT proxy_name FROM event_rsvp WHERE event_id = ? AND unit_id = ? AND status = 'proxy'", [$id, $unitId]);
        }
        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,?,?,?,?,?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET mode = excluded.mode, proxy_name = excluded.proxy_name, proxy_ok = excluded.proxy_ok, checked_by = excluded.checked_by, checked_at = excluded.checked_at",
            [$id, $unitId, $mode, $proxy, $mode === 'proxy' && post('proxy_ok') === '1' ? 1 : 0, $admin['id'], date('Y-m-d H:i:s')]);
        // Osobně přítomný hlasuje v sále mobilem, nebo kartou (app/ext/shromazdeni_lib.php); zmocněnec mobilem jen s plnou mocí potvrzenou výborem.
        function_exists('inroom_set') && inroom_set($id, $unitId, post('phone') === '1' && ($mode === 'self' || (grant_get('event', $id, $unitId)['status'] ?? '') === 'ok'));
    } else {
        // Online připojeného vlastníka neodhlásí výbor uložením prezence – odchází sám tlačítkem „Odcházím“.
        q("DELETE FROM event_presence WHERE event_id = ? AND unit_id = ? AND mode <> 'online'", [$id, $unitId]);
        function_exists('inroom_set') && inroom_set($id, $unitId, false);
    }
    if (post('ajax') === '1') {
        header('Content-Type: application/json; charset=utf-8');
        $p = presence($id);
        $motions = [];
        foreach (meeting_motions($id, $p) as $m) {
            if ($m['status'] !== 'closed') {
                $motions[$m['id']] = motion_summary($m['res']);
            }
        }
        echo json_encode(['ok' => true, 'motions' => $motions, 'phone' => function_exists('inroom_phone_units') ? count(inroom_phone_units($id)) : 0] + presence_summary($p), JSON_UNESCAPED_UNICODE);
        exit;
    }
    redirect('/admin/terminy/' . $id . '/prezence-na-miste#j' . $unitId);
});

// ---------- Plná moc: nahrání vlastníkem a zobrazení ----------

$route('POST', '/terminy/(\d+)/plna-moc/nahrat', function (int $id) {
    $u = require_login();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    if ($u['kind'] !== 'owner' || !in_array($unitId, user_unit_ids((int) $u['id']), true)) {
        flash('Plnou moc může nahrát jen vlastník za svou jednotku.', 'error');
    } elseif ($ev['event_date'] < date('Y-m-d')) {
        flash('Termín už proběhl. Plnou moc předejte výboru.', 'error');
    } elseif (post('do') === 'delete') {
        proxy_file_delete($id, $unitId);
        grant_revoke('event', $id, $unitId, 'plná moc odstraněna');
        flash('Nahraná plná moc byla odstraněna.');
    } elseif ($err = proxy_file_save($id, $unitId, (int) $u['id'])) {
        flash($err, 'error');
    } else {
        grant_revoke('event', $id, $unitId, 'nahrána jiná plná moc');   // novou musí výbor znovu zkontrolovat
        flash('Děkujeme, podepsaná plná moc je nahraná. Výbor ji uvidí u prezence; originál ať má zmocněnec s sebou, pokud ho stanovy vyžadují.');
    }
    redirect((function_exists('assembly_event_path') ? assembly_event_path($id) : '/terminy/' . $id) . '#j' . $unitId);
});
$route('GET', '/terminy/(\d+)/plna-moc/soubor', function (int $id) {
    require_login();
    $unitId = (int) ($_GET['jednotka'] ?? 0);
    if (!is_admin() && !in_array($unitId, my_unit_ids(), true)) {
        not_found();
    }
    $f = one('SELECT * FROM event_proxy_files WHERE event_id = ? AND unit_id = ?', [$id, $unitId]) ?? not_found();
    $path = UPLOAD_DIR . '/' . $f['filename'];
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $f['filename']) || !is_file($path)) {
        not_found();
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . (['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream'));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['original_name'] ?: 'plna-moc.' . $ext));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
});
