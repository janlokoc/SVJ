<?php
declare(strict_types=1);

// Papírové dopisy vlastníkům (app/ext/dopisy_lib.php): výběr adresátů → kontrola a cena → odeslání, přehled odeslaných.

$dopisyAdmin = function (): array {
    $me = require_admin();
    if (!beta_visible('dopisy')) {
        souhlas_posta_offer() && redirect('/admin/data-domu/souhlas#posta');
        not_found();
    }
    dopisy_ready();
    assembly_ready();   // sloupec events.kind
    return $me;
};
$dopisyPdf = function (string $data, string $name): never {
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($name));
    header('Cache-Control: private, no-store');
    echo $data;
    exit;
};
$dopisyFlash = function (array $r): void {
    $msg = $r['sent'] ? 'Poště jsme předali ' . cz_plural($r['sent'], 'dopis', 'dopisy', 'dopisů') . '.' : '';
    if ($r['sent'] && dopis_provider() === 'log') {
        $msg = 'Zkušební režim: ' . cz_plural($r['sent'], 'dopis se jen zapsal', 'dopisy se jen zapsaly', 'dopisů se jen zapsalo') . ', nic neodešlo.';
    }
    $msg .= $r['failed'] ? ' Neodesláno: ' . $r['failed'] . ', kredit jsme vrátili. ' . $r['error'] : '';
    $msg .= $r['left'] ? ' Zbývá odeslat ' . $r['left'] . '. ' . ($r['failed'] ? '' : $r['error']) . ' Dokončíte to tlačítkem níže, jinak to web udělá sám do druhého dne.' : '';
    flash(trim($msg) !== '' ? trim($msg) : 'Žádný dopis na odeslání nečeká.', $r['failed'] || $r['error'] !== '' ? 'error' : 'ok');
};

$route('GET', '/admin/dopisy', function () use ($dopisyAdmin) {
    $dopisyAdmin();
    render('ext/dopisy/list', ['title' => 'Dopisy poštou', 'letters' => all('SELECT * FROM letters ORDER BY id DESC LIMIT 300'), 'waiting' => dopisy_waiting(), 'units' => array_column(all_units(), null, 'id'),
        'next' => all("SELECT * FROM events WHERE kind = ? AND event_date > ? ORDER BY event_date LIMIT 3", [ASSEMBLY_KIND, date('Y-m-d')]),
        'templates' => DOPIS_TEMPLATES,
        'settlements' => array_slice(array_values(array_filter(modf_settlements(), fn($s) => $s['published_at'] !== '')), 0, 2)]);
});
$route('POST', '/admin/dopisy', function () use ($dopisyAdmin, $dopisyFlash) {
    $dopisyAdmin();
    if (post('do') === 'cancel') {
        $id = (int) post('id');
        $ok = dopis_cancel($id);
        if ($ok) {
            audit('Dopis zrušen', '#' . $id);
        }
        flash($ok ? 'Dopis jsme zrušili a kredit vrátili.' : 'Dopis už zrušit nejde, předává se poště.', $ok ? 'ok' : 'error');
    } elseif (post('do') === 'track') {
        $r = dopisy_track(3600);
        flash(!$r['ok'] ? 'Pošta teď neodpovídá. Stav zjistíme znovu zítra.' : ($r['checked'] ? 'Stav dopisů je aktuální.' : 'Stav jsme zjišťovali před chvílí, zkuste to později.'), $r['ok'] ? 'ok' : 'error');
    } elseif (post('do') === 'run') {
        @set_time_limit(120);
        $dopisyFlash(dopisy_run());
    }
    redirect('/admin/dopisy');
});
$route('GET', '/admin/dopisy/(\d+)/podaci-listek', function (int $id) use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $l = one('SELECT * FROM letters WHERE id = ?', [$id]) ?? not_found();
    $pdf = dopis_receipt($l);
    if ($pdf === null) {
        flash('Podací lístek teď pošta nevydala. Zkuste to prosím později.', 'error');
        redirect('/admin/dopisy');
    }
    $dopisyPdf($pdf, 'podaci-listek-' . $l['tracking'] . '.pdf');
});
$route('GET', '/admin/dopisy/(\d+)/dopis/(\d+)', function (int $id, int $n) use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $l = one('SELECT * FROM letters WHERE id = ?', [$id]) ?? not_found();
    $f = (json_decode((string) $l['files'], true) ?: [])[$n] ?? not_found();
    $path = UPLOAD_DIR . '/' . basename((string) $f);
    is_file($path) || not_found();
    $dopisyPdf((string) file_get_contents($path), 'dopis-' . $id . '.pdf');
});
// Vlastní PDF nahrané v rozepsaném dopise (jen v téže relaci) a plná moc ke shromáždění.
$route('GET', '/admin/dopisy/priloha/(dopis-[0-9a-f]{32}\.pdf)', function (string $file) use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $a = $_SESSION['dopisy_files'][$file] ?? not_found();
    is_file(UPLOAD_DIR . '/' . $file) || not_found();
    $dopisyPdf((string) file_get_contents(UPLOAD_DIR . '/' . $file), $a['name']);
});
$route('GET', '/admin/dopisy/plna-moc/(\d+)', function (int $id) use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $dopisyPdf(dopis_proxy_pdf(one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found())->output(), 'plna-moc.pdf');
});
$route('GET', '/admin/dopisy/dotaz-na-adresu', function () use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $dopisyPdf(dopis_question_pdf()->output(), 'dotaz-na-adresu.pdf');
});
// Náhled dopisu z rozepsaného formuláře (nová karta) – nic neukládá.
$route('POST', '/admin/dopisy/nahled', function () use ($dopisyAdmin, $dopisyPdf) {
    $dopisyAdmin();
    $dopisyPdf(dopis_letter_pdf(mb_substr(post('subject'), 0, 200), mb_substr(post('body'), 0, 12000))->output(), 'nahled-dopisu.pdf');
});

$dopisyForm = function (string $kind, int $refId) use ($dopisyAdmin, $dopisyFlash) {
    $me = $dopisyAdmin();
    $all = ($_GET['komu'] ?? '') === 'vsem';
    $src = dopisy_source($kind, $refId, $all) ?? not_found();
    $path = '/admin/dopisy/' . $kind . '/' . $refId;
    $errors = [];
    $draft = null;
    $nonce = '';
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('do') === 'send') {
            // Posílá se přesně to, co výbor viděl v souhrnu: návrh je v relaci a použije se jen jednou.
            $saved = $_SESSION['dopisy_draft'] ?? null;
            if (!is_array($saved) || !hash_equals((string) $saved['nonce'], post('nonce')) || $saved['draft']['kind'] !== $kind || (int) $saved['draft']['ref'] !== $refId) {
                flash('Tento souhrn už neplatí nebo byl odeslán. Zkontrolujte seznam dopisů, než je pošlete znovu.', 'error');
                redirect('/admin/dopisy');
            }
            unset($_SESSION['dopisy_draft']);
            if ($src['closed'] !== '' || ($err = dopisy_queue($saved['draft'], (int) $me['id'])) !== null) {
                flash($src['closed'] !== '' ? $src['closed'] : $err, 'error');
                redirect($path);
            }
            if (setting('dopisy_used') !== '1') {
                q('DELETE FROM settings WHERE `key` = ?', ['dopisy_used']);
                q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['dopisy_used', '1']);
                setting('__reset');
            }
            audit('Dopisy poštou', $saved['draft']['subject'] . ' · ' . dopis_types_text($saved['draft']['letters']));
            @set_time_limit(120);
            $dopisyFlash(dopisy_run());
            redirect('/admin/dopisy');
        }
        $upErrors = [];
        $up = $_FILES['pdf'] ?? null;
        foreach (is_array($up['name'] ?? null) ? array_slice(array_keys($up['name']), 0, DOPIS_MAX_FILES) : [] as $i) {
            if ($up['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $r = $up['error'][$i] === UPLOAD_ERR_OK ? dopis_attachment_store((string) $up['tmp_name'][$i], (string) $up['name'][$i]) : 'Soubor se nepodařilo nahrát. Je příliš velký, nebo vypadlo spojení.';
            if (is_string($r)) {
                $upErrors[] = $r;
                continue;
            }
            $_SESSION['dopisy_files'][$r['file']] = ['name' => $r['name'], 'sheets' => $r['sheets']];
            $_POST['att'] = [...(array) ($_POST['att'] ?? []), $r['file']];
        }
        if ($up) {
            dopisy_files_cleanup();
        }
        [$errors, $draft] = dopisy_draft($src, $_POST, (array) ($_SESSION['dopisy_files'] ?? []));
        $errors = [...$upErrors, ...$errors];
        if (post('do') === 'edit') {
            $errors = [];
        } elseif (!$errors) {
            $nonce = bin2hex(random_bytes(16));
            $_SESSION['dopisy_draft'] = ['nonce' => $nonce, 'draft' => $draft];
        } else {
            http_response_code(422);
        }
    }
    $managed = function_exists('credit_managed') && credit_managed();
    $tpl = DOPIS_TEMPLATES[is_string($_GET['predloha'] ?? null) ? $_GET['predloha'] : ''] ?? null;
    if ($kind === 'vlastni' && $tpl) {
        [, $src['subject'], $src['body']] = $tpl;
    }
    render('ext/dopisy/form', ['uploads' => array_intersect_key((array) ($_SESSION['dopisy_files'] ?? []), array_flip(array_filter((array) ($_POST['att'] ?? []), 'is_string'))),
        'settlements' => $kind === 'pozvanka' ? dopis_settlement_choices() : [], 'title' => 'Poslat dopisem', 'src' => $src, 'all' => $all, 'path' => $path, 'errors' => $errors, 'draft' => $draft, 'nonce' => $nonce, 'in' => $GLOBALS['METHOD'] === 'POST' ? $_POST : [],
        'managed' => $managed, 'balance' => $managed ? credit_balance_h(TENANT) : 0, 'log' => dopis_provider() === 'log']);
};
foreach (['GET', 'POST'] as $m) {
    $route($m, '/admin/dopisy/(pozvanka|vyuctovani|vlastni)/(\d+)', $dopisyForm);
}
