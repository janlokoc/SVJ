<?php
declare(strict_types=1);

// Úřední pošta (app/ext/uredniposta_lib.php). Edici hlídá PLAN_FEATURES['uredni-posta']; kontrolní komise jen čte (POST odmítne require_admin).

/** Přečte zprávu pomocí AI a řekne, jak to dopadlo. */
$upoRead = function (int $id): void {
    if ($e = upo_ai_read($id)) {
        flash('Zpráva je uložená. ' . $e, 'error');
        return;
    }
    audit('Úřední pošta: přečteno pomocí AI', '#' . $id);
    flash(upo_get($id)['ai']['deadlines'] ? 'Zpráva je přečtená. Zkontrolujte lhůtu a potvrďte, že ji má web hlídat.' : 'Zpráva je přečtená, AI v ní žádnou lhůtu nenašla. Zkontrolujte to v příloze.');
};

$route('GET', '/admin/uredni-posta', function () {
    require_admin();
    render('ext/uredniposta/list', ['title' => obor_live() ? 'Dopisy a smlouvy' : 'Úřední pošta', 'open' => upo_list('open'), 'done' => upo_list('done'), 'today' => date('Y-m-d')]);
});
$route('POST', '/admin/uredni-posta', function () {
    $u = require_admin();
    $files = [];
    foreach (uploaded_list('soubor') as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            flash('Soubor „' . $f['name'] . '“ se nepodařilo nahrát, nejspíš je moc velký (limit serveru je ' . ini_get('upload_max_filesize') . ').', 'error');
            redirect('/admin/uredni-posta');
        }
        $files[] = [basename(str_replace('\\', '/', (string) $f['name'])), (string) file_get_contents($f['tmp_name'])];
    }
    $r = upo_create($files, $_POST, (string) ($u['name'] ?? ''));
    if (is_string($r)) {
        flash($r, 'error');
        redirect('/admin/uredni-posta');
    }
    $to = '/admin/uredni-posta/' . $r['id'];
    if ($r['dup']) {
        flash('Tuto zprávu už tu máte.');
        redirect($to);
    }
    audit('Úřední pošta: nahrána zpráva', '#' . $r['id']);
    $warn = implode(' ', $r['warn']);
    // Čtení jde až z další stránky samostatným požadavkem: hosting dlouhý požadavek utne a zpráva musí zůstat uložená.
    if (post('ai') === '1' && rzd_on() && !aif_demo() && ai_has_budget()) {
        $warn === '' || flash($warn, 'error');
        redirect($to . '?cteni=1');
    } else {
        flash(trim('Zpráva je uložená. Zapište, do kdy na ni odpovědět. ' . $warn));
    }
    redirect($to);
});
$route('GET', '/admin/uredni-posta/(\d+)', function (int $id) {
    require_admin();
    $m = upo_get($id) ?? not_found();
    render('ext/uredniposta/detail', ['title' => $m['subject'], 'm' => $m, 'files' => upo_files($id), 'proposals' => upo_proposals($m), 'today' => date('Y-m-d')]);
});
$route('POST', '/admin/uredni-posta/(\d+)', function (int $id) use ($upoRead) {
    $u = require_admin();
    $m = upo_get($id) ?? not_found();
    $back = '/admin/uredni-posta/' . $id;
    switch (post('action')) {
        case 'read':
            if (aif_demo()) {
                flash('Na ukázkovém webu se AI nevolá. Přečtenou zprávu najdete v seznamu.');
                redirect($back);
            }
            $upoRead($id);
            redirect($back);
        case 'watch':
            $e = post('deadline') === '' ? 'Zadejte datum, do kdy je potřeba odpovědět.' : upo_watch($id, post('deadline'), post('what'));
            if ($e === null) {
                audit('Úřední pošta: termín', '#' . $id . ' → ' . post('deadline'));
            }
            flash($e ?? 'Web hlídá termín ' . cz_date(post('deadline')) . '. Připomene ho ' . (obor_live() ? 'na Přehledu' : 'v Co je potřeba') . ' a e-mailem správcům tři dny a den předem.', $e ? 'error' : 'ok');
            redirect($back);
        case 'unwatch':
            upo_watch($id, '', '');
            audit('Úřední pošta: termín zrušen', '#' . $id);
            flash('Termín se už nehlídá.');
            redirect($back);
        case 'status':
            if (upo_set_status($id, post('status'), (string) ($u['name'] ?? ''))) {
                audit('Úřední pošta: ' . UPO_STATUS[post('status')], '#' . $id);
                flash(post('status') === 'done' ? 'Zpráva je vyřízená, termín se už nehlídá.' : 'Zpráva je zpět mezi nevyřízenými.');
            }
            redirect(post('status') === 'done' ? '/admin/uredni-posta' : $back);
        case 'save':
            $e = upo_update($id, $_POST);
            flash($e ?? 'Uloženo.', $e ? 'error' : 'ok');
            redirect($back);
        case 'delete':
            upo_delete($id);
            audit('Úřední pošta: smazána zpráva', '#' . $id . ' ' . $m['subject']);
            flash('Zpráva je smazaná i se soubory.');
            redirect('/admin/uredni-posta');
    }
    not_found();
});
$route('GET', '/admin/uredni-posta/soubor/(\d+)', function (int $id) use ($modfSendFile) {
    require_admin();
    upo_ready();
    $f = one('SELECT * FROM upo_files WHERE id = ?', [$id]) ?? not_found();
    $modfSendFile((string) $f['filename'], (string) $f['original_name']);
});
