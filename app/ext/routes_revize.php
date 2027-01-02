<?php
declare(strict_types=1);

// Blok C: protokoly a nálezy z revizí (funkce app/ext/revize_lib.php). Adresy /admin/revize/… hlídá edice ('revize').

$route('GET', '/admin/revize/nalezy', function () {
    require_admin();
    $filter = ($_GET['f'] ?? '') === 'vse' ? 'all' : 'open';
    render('ext/revize/findings', ['title' => 'Nálezy z revizí', 'rows' => revf_findings($filter), 'filter' => $filter, 'counts' => revf_counts(), 'none' => !revf_findings('all')]);
});

$revfPage = function (int $id) {
    $me = require_admin();
    revf_ready();
    $m = one('SELECT * FROM maintenance WHERE id = ?', [$id]) ?? not_found();
    $errors = [];
    $edit = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $do = post('do');
        if ($do === 'protocol') {
            $done = post('done_date');
            if ($done !== '' && (!valid_date($done) || $done > date('Y-m-d'))) {
                $errors[] = 'Datum revize: zadejte platné datum (nejpozději dnes).';
            } else {
                $up = store_upload($_FILES['file'] ?? []);
                if (is_string($up)) {
                    $errors[] = $up;
                } else {
                    revf_protocol_add($m, $up, $done);
                    audit('Revize: nahrán protokol', $m['title']);
                    flash('Protokol je uložený v Dokumentech (Revize a technická dokumentace, jen pro přihlášené).');
                    redirect('/admin/revize/' . $id . '/nalezy');
                }
            }
        } elseif ($do === 'protocol_delete') {
            revf_protocol_delete($id, (int) post('protocol_id')) && flash('Protokol byl smazán.');
            redirect('/admin/revize/' . $id . '/nalezy');
        } elseif ($do === 'finding') {
            [$d, $errors] = revf_input($_POST);
            $fid = (int) post('finding_id');
            if ($fid && !val('SELECT 1 FROM revf_findings WHERE id = ? AND maintenance_id = ?', [$fid, $id])) {
                not_found();
            }
            if (!$errors) {
                revf_save($id, $d, $fid);
                flash($fid ? 'Nález je upravený.' : 'Nález je zapsaný.');
                redirect('/admin/revize/' . $id . '/nalezy');
            }
            $edit = $d + ['id' => $fid];
        } elseif ($do === 'close') {
            $ok = revf_close((int) post('finding_id'), post('done_date'));
            flash($ok ? 'Nález je označený jako odstraněný.' : 'Zadejte datum odstranění (nejpozději dnes).', $ok ? 'ok' : 'error');
            redirect(post('back') === 'list' ? '/admin/revize/nalezy' : '/admin/revize/' . $id . '/nalezy');
        } elseif ($do === 'delete') {
            q('DELETE FROM revf_findings WHERE id = ? AND maintenance_id = ?', [(int) post('finding_id'), $id]);
            flash('Nález byl smazán.');
            redirect('/admin/revize/' . $id . '/nalezy');
        }
        if ($errors) {
            http_response_code(422);
        }
    }
    if (!$edit && ctype_digit((string) ($_GET['upravit'] ?? ''))) {
        $edit = one('SELECT * FROM revf_findings WHERE id = ? AND maintenance_id = ?', [(int) $_GET['upravit'], $id]);
    }
    render('ext/revize/revision', ['title' => 'Protokoly a nálezy – ' . $m['title'], 'm' => $m, 'protocols' => revf_protocols($id), 'findings' => revf_findings('all', $id),
        'suppliers' => array_column(all('SELECT id, name FROM suppliers ORDER BY name'), 'name', 'id'), 'errors' => $errors, 'edit' => $edit]);
};
$route('GET', '/admin/revize/(\d+)/nalezy', $revfPage);
$route('POST', '/admin/revize/(\d+)/nalezy', $revfPage);
