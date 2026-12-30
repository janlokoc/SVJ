<?php
declare(strict_types=1);

// Dům z krabice papírů: nahrání, čtení pomocí AI a potvrzení návrhů. Logika: app/ext/papiry_lib.php.
// Skript na stránce posílá soubory po jednom a čtení po skupinách (Accept: application/json); bez skriptu totéž dělají formuláře.

$papJson = fn(): bool => str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
$papSend = function (array $data): never {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
/** Číst papíry smí jen správce, kde je AI zapnutá a je z čeho ji zaplatit. Vrací větu, proč to teď nejde, nebo null. */
$papBlocked = fn(): ?string => !rzd_on() ? 'Čtení dokumentů pomocí AI není na tomto webu zapnuté.' : (aif_demo() ? 'Na ukázkovém webu se vlastní papíry nenahrávají.' : ai_quota_error());

$papPage = function (array $errors = [], int $open = 0, ?array $in = null) {
    $docs = [];
    foreach (pap_docs('navrh') as $d) {
        $f = pap_form($d['data']);
        $docs[] = $d + ['form' => $f, 'notes' => pap_notes($d['data'], $f)];
    }
    // Co je potřeba zkontrolovat, je první; zbytek jde potvrdit najednou.
    $ready = count(array_filter($docs, fn($d) => !array_filter($d['notes'], fn($n) => $n[1])));
    render('ext/papiry/page', ['title' => 'Papíry domu', 'docs' => $docs, 'ready' => $ready, 'kept' => array_reverse(pap_docs('vybor')), 'done' => array_reverse(pap_docs('hotovo')),
        'left' => pap_left(), 'bad' => all("SELECT * FROM pap_files WHERE state = 'chyba' ORDER BY id"), 'errors' => $errors, 'open' => $open, 'in' => $in,
        'maintenance' => array_column(all('SELECT id, title FROM maintenance ORDER BY title'), 'title', 'id')]);
};
$route('GET', '/admin/papiry', function () use ($papPage) {
    require_admin();
    if (!pap_visible()) {
        flash('Čtení dokumentů pomocí AI není na tomto webu zapnuté.', 'error');
        redirect('/admin/dokumenty');
    }
    $papPage();
});

$route('POST', '/admin/papiry/nahrat', function () use ($papBlocked, $papJson, $papSend) {
    require_admin();
    $errors = [];
    $n = 0;
    if ($why = $papBlocked()) {
        $errors[] = $why;
    } else {
        foreach (uploaded_list('papir') as $f) {
            $e = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) ? pap_add((string) $f['name'], (string) file_get_contents($f['tmp_name']))
                : 'Soubor „' . $f['name'] . '“ se nepodařilo nahrát, nejspíš je moc velký.';
            $e === null ? $n++ : $errors[] = $e;
        }
        if (!$n && !$errors) {
            $errors[] = 'Vyberte nebo vyfoťte aspoň jeden papír.';
        }
    }
    if ($papJson()) {
        $papSend(['added' => $n, 'errors' => array_map('shop_text', $errors), 'left' => pap_left()]);
    }
    if ($errors) {
        flash(implode(' ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? ' A další (' . (count($errors) - 5) . ').' : ''), 'error');
    }
    if ($n) {
        flash('Nahráno souborů: ' . $n . '. Teď je nechte přečíst.');
    }
    redirect('/admin/papiry');
});

$route('POST', '/admin/papiry/cist', function () use ($papBlocked, $papJson, $papSend) {
    require_admin();
    @set_time_limit(180);
    @ignore_user_abort(true);   // zavřená stránka: přečtené (a zaplacené) se uloží
    $why = $papBlocked();
    $r = $why ? ['files' => 0, 'docs' => 0, 'left' => pap_left(), 'error' => $why, 'stop' => true] : pap_read_next();
    if ($r['docs']) {
        audit('Čtení papírů domu (AI)', 'souborů: ' . $r['files'] . ', nalezeno papírů: ' . $r['docs']);
    }
    if ($papJson()) {
        $r['error'] = $r['error'] === null ? null : shop_text($r['error']);
        $papSend($r);
    }
    if ($r['error']) {
        flash($r['error'], 'error');
    }
    if ($r['docs']) {
        flash('Nalezeno papírů: ' . $r['docs'] . '.' . ($r['left'] ? ' Zbývá přečíst souborů: ' . $r['left'] . '.' : ''));
    }
    redirect('/admin/papiry');
});

$route('POST', '/admin/papiry/ukazka', function () {
    require_admin();
    if (!aif_demo()) {
        not_found();
    }
    pap_demo_fill();
    redirect('/admin/papiry');
});

$route('POST', '/admin/papiry/vse', function () {
    require_admin();
    [$n, $err] = pap_apply_all();
    $left = count(pap_docs('navrh'));
    if ($err) {
        flash(implode(' ', array_slice($err, 0, 5)), 'error');
    }
    flash('Hotovo, uložených papírů: ' . $n . '.' . ($left ? ' Zbývá zkontrolovat: ' . $left . '.' : ''));
    redirect('/admin/papiry');
});

$route('POST', '/admin/papiry/(\d+)', function (int $id) use ($papPage, $papBlocked) {
    require_admin();
    $d = pap_doc($id) ?? not_found();
    $name = ($d['data']['title'] ?? '') !== '' ? $d['data']['title'] : 'Papír bez názvu';
    switch (post('do')) {
        case 'apply':
            $errors = pap_apply($d, $_POST);
            if ($errors) {
                http_response_code(422);
                $papPage($errors, $id, $_POST);
                return;
            }
            $made = array_slice(pap_doc($id)['result'], count($d['result']));
            if (!$made && post('target') !== 'vybor') {   // ukázkový web: papír bez souboru
                flash('Ukázkový papír nemá soubor, mezi Dokumenty se proto neuložil. Na Vašem webu by tam byl.');
                break;
            }
            flash($made ? 'Uloženo: ' . implode(', ', array_map(fn($m) => mb_strtolower($m[0]) . ' „' . $m[1] . '“', $made)) . '.' : 'Papír „' . $name . '“ je uložený jen pro výbor.');
            break;
        case 'join':
            $prev = pap_join($d);
            if (!$prev) {
                flash('Před tímto papírem žádný jiný není.', 'error');
                break;
            }
            $d = $prev;
            // spojený papír se rovnou přečte jako jeden dokument
        case 'again':
            @set_time_limit(180);
            $e = $papBlocked() ?? pap_reread($d);
            flash($e ?? 'Papír je přečtený znovu. Zkontrolujte návrh.', $e === null ? 'ok' : 'error');
            break;
        case 'remove':
            pap_remove($d);
            flash('Papír „' . $name . '“ je smazaný.');
            break;
        default:
            not_found();
    }
    redirect('/admin/papiry');
});

$route('POST', '/admin/papiry/soubor/(\d+)', function (int $id) {
    require_admin();
    if (post('do') === 'again') {
        q("UPDATE pap_files SET state = 'ceka', note = '' WHERE id = ? AND state = 'chyba'", [$id]);
    } else {
        pap_file_remove($id);
        flash('Soubor je smazaný.');
    }
    redirect('/admin/papiry');
});

$route('GET', '/admin/papiry/(\d+)/soubor', function (int $id) {
    require_admin();
    $d = pap_doc($id) ?? not_found();
    [$data, $name] = pap_doc_data($d) ?? not_found();
    $type = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg'][strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? '';
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($type ?: 'application/octet-stream'));
    header('Content-Disposition: ' . ($type !== '' ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . strlen($data));
    header('Cache-Control: private, no-store');
    echo $data;
    exit;
});
