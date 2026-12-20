<?php
declare(strict_types=1);

// Průvodce „Svolat shromáždění“ (app/ext/svolani_lib.php): 1. kdy a kde, 2. program, 3. podklady, 4. pozvánka.
// /admin/shromazdeni/svolat = nové shromáždění (krok 1), /admin/shromazdeni/{id}/svolat/{krok} = další kroky a návrat zpět.

$svolani = function (int $id = 0, int $step = 1) {
    $admin = require_admin();
    assembly_ready();
    $step = isset(SVOLANI_STEPS[$step]) ? $step : 1;
    if ($id) {
        $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
        if (!assembly_is($ev)) {
            redirect('/admin/terminy/' . $id);
        }
    } else {
        $ev = svolani_new($_GET);
        $step = 1;
    }
    $base = '/admin/shromazdeni/' . $id . '/svolat/';
    $errors = [];
    $warning = '';
    $vars = [];
    if ($step === 1) {
        if ($GLOBALS['METHOD'] === 'POST') {
            [$newId, $errors, $warning, $ev] = svolani_save_when($_POST, $ev, (int) $admin['id']);
            if (!$errors && $warning === '') {
                flash($id ? 'Údaje shromáždění jsou uložené.' : 'Shromáždění je založené. Teď program.');
                redirect('/admin/shromazdeni/' . $newId . '/svolat/2');
            }
            http_response_code(422);
        }
        $d = valid_date((string) $ev['event_date']) ? svolani_deadline((string) $ev['event_date']) : null;
        $vars = ['deadline' => $d, 'noticeDays' => $GLOBALS['METHOD'] === 'POST' ? post('notice_days') : (string) svolani_notice_days()];
    } elseif ($step === 2) {
        $rows = svolani_program_rows(assembly_points($id), (string) $ev['event_date']);
        $programText = '';
        if ($GLOBALS['METHOD'] === 'POST' && post('do') === 'text') {
            // „Převést na body“: text programu (napsaný nebo upravený AI pomocníkem) → řádky formuláře; uloží se až tlačítkem dál.
            $programText = mb_substr(post('program_text'), 0, 4000);
            $pts = assembly_points_from_text($programText);
            if ($pts) {
                $rows = svolani_program_rows(array_map(fn($p) => $p + ['majority' => 'half'], $pts), (string) $ev['event_date']);
                flash('Text je rozdělený na ' . cz_plural(count($pts), 'bod', 'body', 'bodů') . '. Zkontrolujte je a uložte.', 'info');
            } else {
                $errors[] = 'V textu jsme nenašli žádný bod. Každý bod napište na samostatný řádek začínající pomlčkou.';
            }
        } elseif ($GLOBALS['METHOD'] === 'POST') {
            [$errors, $n] = svolani_save_program($id, $_POST);
            if (!$errors) {
                audit('Program shromáždění', $ev['title'] . ' · bodů ' . $n);
                redirect($base . (post('do') === 'back' ? 1 : 3));
            }
            http_response_code(422);
            $rows = [];
            foreach ((array) ($_POST['title'] ?? []) as $i => $t) {
                $rows[] = ['title' => (string) $t, 'vote' => !empty($_POST['vote'][$i]), 'body' => (string) ($_POST['body'][$i] ?? ''), 'motion' => (string) ($_POST['motion'][$i] ?? ''),
                    'majority' => (string) ($_POST['majority'][$i] ?? 'half'), 'on' => !empty($_POST['include'][$i]) || empty($_POST['typical'][$i]), 'typical' => !empty($_POST['typical'][$i])];
            }
        }
        $vars = ['rows' => $rows, 'programText' => $programText];
    } elseif ($step === 3) {
        $selected = array_column(svolani_docs($id), 'id');
        if ($GLOBALS['METHOD'] === 'POST') {
            $selected = array_map('intval', (array) ($_POST['documents'] ?? []));
            $uploads = [];
            foreach (uploaded_list('files') as $f) {
                $r = store_upload($f);
                is_string($r) ? $errors[] = $f['name'] . ': ' . $r : $uploads[] = $r;
            }
            if (!$errors) {
                $new = svolani_save_docs($id, $selected, $uploads, post('visibility'), (string) $ev['event_date']);
                audit('Podklady shromáždění', $ev['title'] . ' · připojeno ' . count(svolani_docs($id)) . ($new ? ', nově nahráno ' . count($new) : ''));
                redirect($base . (post('do') === 'back' ? 2 : 4));
            }
            foreach ($uploads as [$filename]) {
                @unlink(UPLOAD_DIR . '/' . $filename);   // při chybě jiného souboru se nic neuloží
            }
            http_response_code(422);
        }
        $vars = ['selected' => array_map('intval', $selected), 'documents' => all('SELECT id, title, category, doc_date FROM documents WHERE unit_id IS NULL ORDER BY created_at DESC, id DESC')];
    } else {
        $recipients = rcpt_users('owners', '');
        $body = svolani_invite_body($ev);
        $d = svolani_deadline((string) $ev['event_date']);
        if ($GLOBALS['METHOD'] === 'POST') {
            $body = mb_substr(post('body'), 0, 20000);
            $publish = isset($_POST['publish']);
            if ($err = svolani_send_error($ev, $body, count($recipients))) {
                $errors[] = $err;
            } elseif ($d['short'] && empty($_POST['short_ok'])) {
                $warning = svolani_deadline_warning($d);
            } elseif (post('nonce') === '' || !hash_equals((string) ($_SESSION['svolani_nonce'] ?? ''), post('nonce'))) {
                $errors[] = 'Formulář už byl jednou odeslán. Zkontrolujte historii e-mailů, než pozvánku pošlete znovu.';
            } else {
                unset($_SESSION['svolani_nonce']);
                @set_time_limit(600);
                $out = svolani_send($ev, $body, $publish, (int) $admin['id']);
                $fake = in_array(mail_route(), ['staging-off', 'local'], true);
                flash(($fake ? 'Pozvánka se skutečně nikomu nedoručila (' . $out['sent'] . ' vlastníků). ' . mail_route_note()
                    : 'Pozvánka byla předána k odeslání ' . $out['sent'] . ' vlastníkům.' . mailq_note())
                    . ($out['failed'] ? ' Nepodařilo se: ' . count($out['failed']) . ' – viz E-maily.' : '') . ($out['post'] ? ' Pozvánka je i v Aktualitách.' : ''), $fake || $out['failed'] ? 'info' : 'ok');
                redirect('/admin/shromazdeni/' . $id . '#svolani');
            }
            http_response_code(422);
        }
        $vars = ['body' => $body, 'recipients' => count($recipients), 'deadline' => $d, 'contains' => svolani_invite_contains($ev, $body),
            'missing' => rcpt_units_without_email('owners', ''), 'subject' => svolani_invite_subject($ev), 'sentBefore' => assembly_invite_mailings($ev),
            'publish' => $GLOBALS['METHOD'] === 'POST' ? isset($_POST['publish']) : false, 'nonce' => $_SESSION['svolani_nonce'] = bin2hex(random_bytes(16)),
            'aiContext' => implode("\n", ['Název: ' . $ev['title'], 'Datum: ' . cz_date((string) $ev['event_date'], true), 'Čas: ' . $ev['event_time'], 'Místo: ' . $ev['place'],
                'Program:' . "\n" . assembly_points_text(assembly_points($id)), 'Stránka shromáždění (podklady, přihláška, plná moc): ' . absolute_url('/shromazdeni/' . $id)])];
    }
    render('ext/svolani/wizard', ['title' => 'Svolat shromáždění', 'ev' => $ev, 'step' => $step, 'done' => svolani_done($ev), 'errors' => $errors, 'warning' => $warning] + $vars);
};
$route('GET', '/admin/shromazdeni/svolat', $svolani);
$route('POST', '/admin/shromazdeni/svolat', $svolani);
$route('GET', '/admin/shromazdeni/(\d+)/svolat/([1-4])', $svolani);
$route('POST', '/admin/shromazdeni/(\d+)/svolat/([1-4])', $svolani);
