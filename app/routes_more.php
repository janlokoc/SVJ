<?php
declare(strict_types=1);

// Ankety, zápis ze shromáždění, veřejná vývěska a přehled plateb na jednotku.

// ---------- Ankety (nezávazné zjištění názoru; hlasuje každý přihlášený jednou) ----------

/** Anketa s možnostmi a počty odpovědí. */
function survey_load(int $id): ?array
{
    $s = one('SELECT * FROM surveys WHERE id = ?', [$id]);
    if (!$s) {
        return null;
    }
    $s['options'] = all('SELECT o.*, (SELECT COUNT(*) FROM survey_answers a WHERE a.option_id = o.id) AS votes FROM survey_options o WHERE o.survey_id = ? ORDER BY o.sort, o.id', [$id]);
    $s['total'] = array_sum(array_map(fn($o) => (int) $o['votes'], $s['options']));
    $s['open'] = $s['closes_at'] === '' || $s['closes_at'] >= date('Y-m-d');
    return $s;
}
$route('GET', '/ankety', function () {
    $u = require_login();
    $list = [];
    foreach (all('SELECT id FROM surveys WHERE published = 1 ORDER BY id DESC LIMIT 50') as $row) {
        $s = survey_load((int) $row['id']);
        $s['mine'] = (int) val('SELECT option_id FROM survey_answers WHERE survey_id = ? AND user_id = ?', [$s['id'], $u['id']]);
        $list[] = $s;
    }
    render('surveys', ['title' => 'Ankety', 'surveys' => $list]);
});
$route('POST', '/ankety/(\d+)', function (int $id) {
    $u = require_login();
    $s = survey_load($id);
    if (!$s || !$s['published']) {
        not_found();
    }
    $option = (int) post('option');
    if (!$s['open']) {
        flash('Tato anketa už skončila.', 'error');
    } elseif (!in_array($option, array_map(fn($o) => (int) $o['id'], $s['options']), true)) {
        flash('Vyberte jednu z možností.', 'error');
    } else {
        q('DELETE FROM survey_answers WHERE survey_id = ? AND user_id = ?', [$id, $u['id']]);
        q('INSERT INTO survey_answers (survey_id, user_id, option_id, answered_at) VALUES (?,?,?,?)', [$id, $u['id'], $option, date('Y-m-d H:i:s')]);
        flash('Děkujeme, Vaše odpověď je zaznamenaná. Do konce ankety ji můžete změnit.');
    }
    redirect('/ankety#a' . $id);
});
$route('GET', '/admin/ankety', function () {
    require_admin();
    render('admin/surveys', ['title' => 'Ankety', 'surveys' => array_map(fn($r) => survey_load((int) $r['id']), all('SELECT id FROM surveys ORDER BY id DESC'))]);
});
$surveyForm = function (int $id = 0) {
    require_admin();
    $s = $id ? (survey_load($id) ?? not_found()) : ['id' => 0, 'title' => '', 'body' => '', 'closes_at' => date('Y-m-d', time() + 14 * 86400), 'anonymous' => 1, 'published' => 1, 'options' => [], 'total' => 0];
    $errors = [];
    $optionsText = implode("\n", array_map(fn($o) => $o['label'], $s['options']));
    if ($GLOBALS['METHOD'] === 'POST') {
        $s = array_merge($s, ['title' => mb_substr(post('title'), 0, 250), 'body' => mb_substr(post('body'), 0, 5000), 'closes_at' => valid_date(post('closes_at')) ? post('closes_at') : '',
            'anonymous' => isset($_POST['anonymous']) ? 1 : 0, 'published' => isset($_POST['published']) ? 1 : 0]);
        $optionsText = (string) ($_POST['options'] ?? '');
        $labels = array_values(array_unique(array_filter(array_map(fn($l) => mb_substr(trim($l), 0, 250), preg_split('/\R/u', $optionsText)), fn($l) => $l !== '')));
        if ($s['title'] === '') {
            $errors[] = 'Vyplňte otázku.';
        }
        if (!$s['total'] && (count($labels) < 2 || count($labels) > 12)) {
            $errors[] = 'Zadejte 2 až 12 možností, každou na samostatný řádek.';
        }
        if (!$errors) {
            if ($id) {
                q('UPDATE surveys SET title = ?, body = ?, closes_at = ?, anonymous = ?, published = ? WHERE id = ?', [$s['title'], $s['body'], $s['closes_at'], $s['anonymous'], $s['published'], $id]);
            } else {
                q('INSERT INTO surveys (title, body, closes_at, anonymous, published, created_at) VALUES (?,?,?,?,?,?)', [$s['title'], $s['body'], $s['closes_at'], $s['anonymous'], $s['published'], date('Y-m-d H:i:s')]);
                $id = (int) db()->lastInsertId();
            }
            if (!$s['total']) {   // možnosti jdou měnit jen dokud nikdo neodpověděl
                q('DELETE FROM survey_options WHERE survey_id = ?', [$id]);
                foreach ($labels as $i => $label) {
                    q('INSERT INTO survey_options (survey_id, label, sort) VALUES (?,?,?)', [$id, $label, $i + 1]);
                }
            }
            flash('Anketa je uložená.');
            redirect('/admin/ankety');
        }
        http_response_code(422);
    }
    $names = $id && !$s['anonymous'] ? all('SELECT a.option_id, u.name FROM survey_answers a JOIN users u ON u.id = a.user_id WHERE a.survey_id = ? ORDER BY u.name', [$id]) : [];
    render('admin/survey_form', ['title' => $id ? 'Úprava ankety' : 'Nová anketa', 's' => $s, 'errors' => $errors, 'optionsText' => $optionsText, 'names' => $names]);
};
$route('GET', '/admin/ankety/nova', $surveyForm);
$route('POST', '/admin/ankety/nova', $surveyForm);
$route('GET', '/admin/ankety/(\d+)', $surveyForm);
$route('POST', '/admin/ankety/(\d+)', $surveyForm);
$route('POST', '/admin/ankety/(\d+)/smazat', function (int $id) {
    require_admin();
    q('DELETE FROM surveys WHERE id = ?', [$id]);
    flash('Anketa byla smazána.');
    redirect('/admin/ankety');
});

// ---------- Zápis ze shromáždění: sestaví se z účasti, programu a hlasování přiřazených k termínu ----------

/** Otisk všech odevzdaných hlasů: kdokoli si může ověřit, že se výsledek po vytištění protokolu nezměnil. */
function poll_fingerprint(int $pollId): string
{
    $rows = all('SELECT v.item_id, v.unit_id, v.choice, v.voted_at FROM poll_votes v JOIN poll_items i ON i.id = v.item_id WHERE i.poll_id = ? ORDER BY v.item_id, v.unit_id', [$pollId]);
    return hash('sha256', json_encode($rows));
}
$route('GET', '/admin/terminy/(\d+)/zapis', function (int $id) {
    require_admin();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    $polls = [];
    foreach (all('SELECT * FROM polls WHERE event_id = ? ORDER BY id', [$id]) as $p) {
        $polls[] = ['poll' => $p, 'res' => poll_results((int) $p['id']), 'hash' => poll_fingerprint((int) $p['id'])];
    }
    render('admin/minutes', ['title' => 'Zápis – ' . $ev['title'], 'ev' => $ev, 'att' => ($pres = val('SELECT 1 FROM event_presence WHERE event_id = ?', [$id]) ? presence($id) : null) ?? attendance($id), 'polls' => $polls,
        'motions' => $pres ? meeting_motions($id, $pres) : [],
        'docs' => all('SELECT d.title FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? ORDER BY d.title', [$id])]);
});

// ---------- Veřejná vývěska: jedna přehledná stránka bez přihlášení (QR kód u vchodu, obrazovka v hale) ----------

$route('GET', '/vyveska', function () {
    $GLOBALS['LAYOUT'] = 'layout_bare';
    $GLOBALS['HEAD_EXTRA'] = '<meta http-equiv="refresh" content="900">';
    render('board', ['title' => 'Vývěska',
        'posts' => all("SELECT * FROM posts WHERE visibility = 'public' ORDER BY pinned DESC, published_at DESC, id DESC LIMIT 5"),
        'events' => all("SELECT * FROM events WHERE event_date >= date('now','localtime') ORDER BY event_date LIMIT 4"),
        'phones' => all("SELECT * FROM contacts WHERE grp = 'havarie' AND phone <> '' ORDER BY sort, id LIMIT 4")]);
});
$route('GET', '/admin/vyveska', function () {
    require_admin();
    render('admin/board', ['title' => 'Vývěska', 'address' => absolute_url('/vyveska'), 'qr' => qr_svg(absolute_url('/vyveska'), 'QR kód vývěsky')]);
});

// ---------- Platby na jednotku: předpis záloh a stav účtu, který výbor nahraje z účetnictví ----------

function account_money(float $v): string
{
    return number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, ',', "\u{a0}") . "\u{a0}Kč";
}
/** QR platba na účet společenství (číslo účtu z Nastavení); bez platného účtu nebo částky vrací prázdný text. */
function account_qr(float $amount, string $vs, string $message): string
{
    $iban = cz_iban(setting('account'));
    return $iban && $amount > 0 ? qr_svg(spayd($iban, $amount, mb_substr(preg_replace('/\D/', '', $vs), 0, 10), $message), 'QR platba') : '';
}
$route('GET', '/platby', function () {
    $u = require_login();
    $rows = my_unit_ids() ? all('SELECT un.*, a.prescribed, a.balance, a.vs, a.as_of, a.note AS account_note FROM units un JOIN unit_accounts a ON a.unit_id = un.id WHERE un.id IN (' . implode(',', array_map('intval', my_unit_ids())) . ') ORDER BY un.entrance, un.number') : [];
    $bank = $rows ? bank_paid_since() : [];
    foreach ($rows as &$r) {
        $r['bank'] = $bank[(int) $r['id']] ?? 0.0;
        $r['balance'] = (float) $r['balance'] + $r['bank'];   // platby z banky po dni stavu z účetnictví
        $debt = -(float) $r['balance'];
        $r['qr_debt'] = $debt > 0 ? account_qr($debt, (string) $r['vs'], 'Doplatek ' . unit_name($r)) : '';
        $r['qr_month'] = (float) $r['prescribed'] > 0 ? account_qr((float) $r['prescribed'], (string) $r['vs'], 'Zaloha ' . unit_name($r)) : '';
    }
    unset($r);
    render('payments', ['title' => 'Platby a zálohy', 'rows' => $rows, 'hasUnits' => (bool) my_unit_ids()]);
});
$adminAccounts = function () {
    require_admin();
    $errors = [];
    $report = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'import') {
            $byName = [];
            foreach (all_units() as $un) {
                $byName[mb_strtolower(unit_name($un))] = (int) $un['id'];
                $byName[mb_strtolower($un['entrance'] . '/' . $un['number'])] = (int) $un['id'];
            }
            $num = fn(string $v) => (float) str_replace([' ', "\u{a0}", 'Kč', ','], ['', '', '', '.'], $v);
            $ok = 0;
            $unknown = [];
            foreach (preg_split('/\R/u', (string) ($_POST['text'] ?? '')) as $line) {
                $cells = array_map('trim', preg_split('/[;\t]/', $line));
                if (count($cells) < 3 || $cells[0] === '' || !preg_match('/\d/', $cells[1] . $cells[2])) {
                    continue;   // prázdný řádek nebo záhlaví
                }
                $unitId = $byName[mb_strtolower(str_replace(' ', '', $cells[0]))] ?? null;
                if (!$unitId) {
                    $unknown[] = $cells[0];
                    continue;
                }
                q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unitId]);
                q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?,?,?,?,?,?)', [$unitId, $num($cells[1]), $num($cells[2]), mb_substr(preg_replace('/\D/', '', $cells[3] ?? ''), 0, 10),
                    valid_date(post('as_of')) ? post('as_of') : date('Y-m-d'), mb_substr($cells[4] ?? '', 0, 250)]);
                $ok++;
            }
            audit('Platby na jednotku: import', "jednotek $ok" . ($unknown ? ', nerozpoznáno ' . count($unknown) : ''));
            flash("Nahráno jednotek: $ok." . ($unknown ? ' Nerozpoznané jednotky: ' . implode(', ', array_slice($unknown, 0, 10)) . '.' : ''), $ok ? 'ok' : 'error');
            redirect('/admin/platby');
        }
        if ($action === 'bank_upload') {
            $f = $_FILES['statement'] ?? null;
            $data = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] < 5_000_000 ? (string) file_get_contents($f['tmp_name']) : '';
            $txs = $data !== '' ? bank_parse($data) : [];
            if (!$txs) {
                flash('Ve výpisu jsme nenašli žádnou příchozí platbu. Nahrajte výpis ve formátu GPC/ABO nebo CSV (se sloupci Datum, Částka/Objem a VS).', 'error');
            } else {
                [$new, $matched, $unmatched] = bank_store($txs, 'soubor');
                audit('Platby na jednotku: výpis z banky', "plateb $new, spárováno $matched");
                flash("Výpis načten: nových plateb $new, spárováno s jednotkou $matched" . ($unmatched ? ", nespárováno $unmatched – přiřaďte je níže" : '') . '. Už dříve načtené platby se přeskočily.');
            }
            redirect('/admin/platby#banka');
        }
        if ($action === 'bank_token') {
            $token = preg_replace('/\s+/', '', post('token'));
            if ($token !== '' && !preg_match('/^[A-Za-z0-9]{20,100}$/', $token)) {
                flash('Token nemá správný tvar – zkopírujte ho celý z internetového bankovnictví Fio.', 'error');
            } else {
                q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['fio_token', $token]);
                audit('Platby na jednotku: Fio API', $token === '' ? 'vypnuto' : 'token uložen');
                if ($token !== '') {
                    $r = bank_fio_fetch($token);
                    if (is_string($r)) {
                        flash('Token je uložený, ale stažení se nepovedlo: ' . $r, 'error');
                    } else {
                        [$new, $matched] = bank_store($r, 'fio');
                        q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['bank_last', date('Y-m-d H:i') . "|ok|nových $new, spárováno $matched"]);
                        flash("Propojení s Fio funguje: nových plateb $new, spárováno $matched. Dál se platby stahují samy jednou denně.");
                    }
                } else {
                    flash('Automatické stahování z Fio je vypnuté.', 'info');
                }
            }
            redirect('/admin/platby#banka');
        }
        if ($action === 'bank_assign') {
            bank_ready();
            $unit = (int) post('unit_id');
            if ($unit === 0 || one('SELECT 1 AS x FROM units WHERE id = ?', [$unit])) {
                q('UPDATE bank_tx SET unit_id = ? WHERE id = ?', [$unit, (int) post('tx')]);
                audit('Platby na jednotku: ruční přiřazení platby', 'platba ' . (int) post('tx') . ' → jednotka ' . $unit);
                flash($unit ? 'Platba je přiřazená k jednotce.' : 'Přiřazení platby je zrušené.');
            }
            redirect('/admin/platby#banka');
        }
        if ($action === 'clear') {
            q('DELETE FROM unit_accounts');
            audit('Platby na jednotku: smazání přehledu');
            flash('Přehled plateb byl smazán.', 'info');
            redirect('/admin/platby');
        }
        if ($action === 'remind') {
            $sent = $failed = 0;
            $GLOBALS['MAIL_BULK'] = true;   // upomínky jsou hromadné: nad limit hostingu čekají ve frontě
            $bank = bank_paid_since();
            foreach (all('SELECT un.*, a.balance, a.vs, a.as_of FROM unit_accounts a JOIN units un ON un.id = a.unit_id WHERE a.balance < 0') as $r) {
                $r['balance'] = (float) $r['balance'] + ($bank[(int) $r['id']] ?? 0);
                if ($r['balance'] >= 0) {
                    continue;   // mezitím doplaceno (platba z banky)
                }
                // Úvod a závěr si výbor může upravit (app/ext/textyemailu_lib.php); částka, účet a odkaz jsou povinné.
                $core = "u jednotky " . unit_name($r) . " evidujeme k " . cz_date($r['as_of']) . " nedoplatek " . account_money(-(float) $r['balance']) . ".\n"
                    . 'Prosíme o úhradu na účet společenství ' . setting('account') . ($r['vs'] !== '' ? ', variabilní symbol ' . $r['vs'] : '') . ".\nPlatební údaje včetně QR kódu najdete po přihlášení: " . absolute_url('/platby');
                foreach (all("SELECT u.email, u.name FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'owner'", [$r['id']]) as $owner) {
                    $text = mail_tpl_text('upominka', ['jmeno' => $owner['name'], 'jednotka' => unit_name($r), 'castka' => account_money(-(float) $r['balance'])], $core);
                    send_mail($owner['email'], 'Nedoplatek – ' . unit_name($r) . ' – ' . site('name'), $text) ? $sent++ : $failed++;
                }
                q('UPDATE unit_accounts SET reminded_at = ? WHERE unit_id = ?', [date('Y-m-d H:i:s'), $r['id']]);
            }
            $GLOBALS['MAIL_BULK'] = false;
            audit('Platby na jednotku: upomínky', "odesláno $sent" . ($failed ? ", neodesláno $failed" : ''));
            flash("Upomínky: odesláno $sent" . ($failed ? ", neodesláno $failed (zkontrolujte odesílatele e-mailů v Nastavení)" : '') . '.' . mailq_note() . ' Jednotky bez přiřazeného účtu vlastníka upomínku nedostaly.', $sent || !$failed ? 'ok' : 'error');
            redirect('/admin/platby');
        }
    }
    bank_ready();
    render('admin/accounts', ['title' => 'Platby na jednotku', 'errors' => $errors, 'bank' => bank_paid_since(),
        'bankTx' => all('SELECT * FROM bank_tx ORDER BY tx_date DESC, id DESC LIMIT 60'), 'fioToken' => setting('fio_token') !== '', 'bankLast' => explode('|', setting('bank_last'), 3),
        'rows' => all('SELECT un.*, a.prescribed, a.balance, a.vs, a.as_of, a.reminded_at, (SELECT COUNT(*) FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE uu.unit_id = un.id AND u.active = 1) AS accounts
            FROM units un LEFT JOIN unit_accounts a ON a.unit_id = un.id ORDER BY un.entrance, un.number + 0, un.number'), 'iban' => cz_iban(setting('account'))]);
};
$route('GET', '/admin/platby', $adminAccounts);
$route('POST', '/admin/platby', $adminAccounts);

// ---------- AI pomocník (volitelný) ----------

$route('POST', '/admin/prepis', function () {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $f = $_FILES['file'] ?? null;
    $result = (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']))
        ? ['error' => 'Soubor se nepodařilo nahrát. Zkuste to znovu, nebo text vložte ručně.']
        : transcript_text($f['tmp_name'], (string) $f['name']);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
});

// Spotřeba AI: kdo, kdy a na co AI použil a kolik kreditů to stálo (app/ai_lib.php, ai_log).
$route('GET', '/admin/ai-spotreba', function () {
    require_admin();
    $ym = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['m'] ?? '')) ? (string) $_GET['m'] : date('Y-m');
    $months = [];
    for ($i = 0; $i < 12; $i++) {
        $months[] = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
    }
    render('admin/ai_log', ['title' => 'Spotřeba AI', 'ym' => $ym, 'months' => $months, 'rows' => ai_log_month($ym), 'credits' => ai_credits(), 'limit' => ai_settings()['limit']]);
});
$route('POST', '/admin/ai', function () {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(180);
    $result = ai_run(post('task'), (string) ($_POST['text'] ?? ''), mb_substr((string) ($_POST['context'] ?? ''), 0, 8000));
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
});

// AI pomocník pro obyvatele: uhlazení a zkrácení vlastního textu (hlášení, diskuse, zprávy).
$route('POST', '/ai-text', function () {
    $u = require_login();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(120);
    echo json_encode(ai_run_resident($u, post('task'), mb_substr((string) ($_POST['text'] ?? ''), 0, 20001), mb_substr((string) ($_POST['context'] ?? ''), 0, 4000)), JSON_UNESCAPED_UNICODE);
    exit;
});

// ---------- Hlídání insolvencí vlastníků-firem ----------
$route('GET', '/admin/insolvence', function () {
    require_admin();
    if (!beta_visible('insolvence')) {
        not_found();
    }
    $premium = !plan_managed() || EDITION_RANK[plan_edition()] >= EDITION_RANK['standard'];   // hlídání insolvencí: Standard i Premium
    render('admin/insolvency', ['title' => 'Insolvence vlastníků', 'premium' => $premium, 'units' => $premium ? isir_company_units() : [],
        'results' => (array) json_decode(setting('isir_results'), true), 'last' => explode('|', setting('isir_last'), 3)]);
});
$route('POST', '/admin/insolvence', function () {
    require_admin();
    if (!beta_visible('insolvence') || (plan_managed() && EDITION_RANK[plan_edition()] < EDITION_RANK['standard'])) {
        redirect('/admin/insolvence');
    }
    if (post('action') === 'save') {
        $manual = (array) json_decode(setting('isir_ico'), true);
        foreach ((array) ($_POST['ico'] ?? []) as $uid => $ico) {
            $ico = preg_replace('/\D/', '', (string) $ico);
            if ($ico === '') {
                unset($manual[(int) $uid]);
            } elseif (ares_ico($ico) !== null) {
                $manual[(int) $uid] = $ico;
            }
        }
        q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['isir_ico', json_encode($manual)]);
        audit('Insolvence: IČO vlastníků', count($manual) . ' doplněno ručně');
        flash('IČO jsou uložená. Neplatná IČO se neuložila.');
    } elseif (post('action') === 'run') {
        [$checked, $hits, $error] = isir_run();
        audit('Insolvence: kontrola', "ověřeno $checked, řízení $hits" . ($error !== '' ? ' · ' . $error : ''));
        flash($error !== '' ? 'Kontrola se nepovedla: ' . $error : "Zkontrolováno IČO: $checked. Nalezená řízení: $hits.", $error !== '' ? 'error' : ($hits ? 'info' : 'ok'));
    }
    redirect('/admin/insolvence');
});
