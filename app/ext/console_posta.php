<?php
declare(strict_types=1);

// Konzole provozovatele: Dopisy výborům (app/ext/posta_lib.php).
if ($PATH === '/posta') {
    $errors = [];
    if ($METHOD === 'POST') {
        $read = function (string $k): string {
            $f = $_FILES[$k] ?? null;
            return $f && !is_array($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 10000000 && is_uploaded_file($f['tmp_name']) ? (string) file_get_contents($f['tmp_name']) : '';
        };
        [$err, $id] = posta_draft(post('title'), post('type'), $read('pdf'), $read('csv'));
        if ($err === '') {
            redirect('/posta/' . $id);
        }
        $errors[] = $err;
        http_response_code(422);
    }
    render('ext/dopisy/console', ['title' => 'Dopisy výborům', 'batches' => posta_batches(), 'errors' => $errors, 'in' => ['title' => post('title'), 'type' => post('type') ?: 'obyc'], 'ready' => dopis_service_ready()]);
    exit;
}
if (preg_match('~^/posta/(\d+)(/dopis)?$~', $PATH, $pm)) {
    $batch = posta_batch((int) $pm[1]);
    if ($batch && isset($pm[2]) && $METHOD === 'GET') {
        $path = UPLOAD_DIR . '/' . basename((string) $batch['file']);
        // ?komu=číslo dopisu: přesně to, co dostane tento dům, i s jeho QR kódem.
        $to = array_values(array_filter($batch['letters'], fn($l) => (string) $l['id'] === (string) ($_GET['komu'] ?? '')))[0] ?? null;
        if (is_file($path) && $to) {
            $pdf = letter_pdf($to, (string) file_get_contents($path));
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="dopis.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: no-store');
            echo $pdf;
            exit;
        }
        if (is_file($path)) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="dopis.pdf"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        $batch = null;
    }
    if ($batch && !isset($pm[2])) {
        if ($METHOD === 'POST') {
            $do = post('do');
            if ($do === 'delete' && posta_delete((int) $batch['id'])) {
                flash('Návrh zásilky je smazaný.');
                redirect('/posta');
            }
            if ($do === 'send' || $do === 'run') {
                $err = $do === 'send' ? posta_confirm((int) $batch['id']) : '';
                if ($err !== '') {
                    flash($err, 'error');
                    redirect('/posta/' . $batch['id']);
                }
                if ($do === 'send') {
                    platform_log('Dopisy výborům: odeslání', $batch['title']);
                }
                $r = posta_run();
                flash('Předáno poště: ' . $r['sent'] . '.' . ($r['failed'] ? ' Neodesláno: ' . $r['failed'] . '.' : '') . ($r['left'] ? ' Zbývá: ' . $r['left'] . '.' : '') . ($r['error'] !== '' ? ' ' . $r['error'] : ''), $r['error'] !== '' ? 'error' : 'ok');
            }
            redirect('/posta/' . $batch['id']);
        }
        render('ext/dopisy/console_batch', ['title' => $batch['title'], 'batch' => $batch, 'sender' => posta_sender(), 'ready' => dopis_service_ready()]);
        exit;
    }
}
