<?php
declare(strict_types=1);

// Úkoly a usnesení (app/ext/ukoly_lib.php): přehled s filtrem, detail s podúkoly, poznámkami a přílohami.
// Obecná evidence z crud_defs() pro 'ukoly' adresy nezakládá (app/routes_extra.php), všechny jsou tady.

$route('GET', '/admin/ukoly', function () {
    $me = require_admin();
    $filter = isset(TASK_FILTERS[$_GET['f'] ?? '']) ? (string) $_GET['f'] : 'otevrene';
    [$tasks, $counts] = task_list($filter, (int) $me['id']);
    render('ext/ukoly/list', ['title' => 'Úkoly a usnesení', 'tasks' => $tasks, 'counts' => $counts, 'filter' => $filter, 'ro' => is_audit(),
        'proposals' => count(task_proposals())]);
});

$taskForm = function (int $id = 0) {
    $me = require_admin();
    $task = $id ? (task_get($id) ?? not_found()) : null;
    $links = [];
    if (!$id) {
        $task = ['id' => 0, 'title' => '', 'note' => '', 'due_date' => '', 'source' => '', 'assignee_id' => 0, 'remind_days' => TASK_REMIND_DEFAULT, 'done' => 0];
        foreach (['zavada', 'bod', 'usneseni'] as $kind) {
            $from = (int) ($_GET[$kind] ?? $_POST['from_' . $kind] ?? 0);
            if ($from && ($pre = task_prefill($kind, $from))) {
                [$fill, $links] = $pre;
                $task = array_merge($task, $fill);
                break;
            }
        }
    }
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        [$d, $errors] = task_validate($_POST);
        if (!$errors) {
            $newId = task_save($d, $id, $links);
            flash($id ? 'Úkol byl uložen.' : 'Úkol byl založen. Můžete doplnit podúkoly, přílohy a poznámky.');
            redirect('/admin/ukoly/' . $newId);
        }
        $task = array_merge($task, $d);
        http_response_code(422);
    }
    render('ext/ukoly/detail', ['title' => $id ? $task['title'] : 'Nový úkol', 'task' => $task, 'errors' => $errors, 'people' => task_people(), 'ro' => is_audit(),
        'links' => $id ? task_links($task) : [], 'from' => $links,
        'items' => $id ? task_items($id) : [], 'notes' => $id ? task_notes($id) : [], 'files' => $id ? task_files($id) : [], 'next' => function_exists('cm_next') ? cm_next() : null]);
};
$route('GET', '/admin/ukoly/novy', $taskForm);
$route('POST', '/admin/ukoly/novy', $taskForm);
$route('GET', '/admin/ukoly/(\d+)', $taskForm);
$route('POST', '/admin/ukoly/(\d+)', $taskForm);

// Podúkoly, poznámky, přílohy, návrh do programu, hotovo – jednotlivé akce v detailu úkolu.
$route('POST', '/admin/ukoly/(\d+)/akce', function (int $id) {
    $me = require_admin();
    $task = task_get($id) ?? not_found();
    $anchor = '';
    switch (post('do')) {
        case 'item-add':
            task_item_add($id, post('text')) ?: flash('Napište text podúkolu.', 'error');
            $anchor = '#podukoly';
            break;
        case 'item-toggle':
            task_item_toggle($id, (int) post('item_id'), post('done') === '1');
            $anchor = '#podukoly';
            break;
        case 'item-delete':
            task_item_delete($id, (int) post('item_id'));
            $anchor = '#podukoly';
            break;
        case 'note-add':
            task_note_add($id, post('text'), $me) ?: flash('Napište text poznámky.', 'error');
            $anchor = '#poznamky';
            break;
        case 'file-add':
            $files = uploaded_list('files');
            $n = 0;
            foreach ($files as $f) {
                $stored = store_upload($f);
                if (is_string($stored)) {
                    flash($stored, 'error');
                    redirect('/admin/ukoly/' . $id . '#prilohy');
                }
                task_file_add($id, $stored, (int) $me['id']);
                $n++;
            }
            if (!$n) {
                flash('Vyberte soubor.', 'error');
            }
            $anchor = '#prilohy';
            break;
        case 'file-delete':
            task_file_delete($id, (int) post('file_id'));
            $anchor = '#prilohy';
            break;
        case 'propose':
            task_propose($id, true);
            flash('Úkol je navržený do programu příští schůze výboru. Nabídne se při její přípravě.');
            break;
        case 'unpropose':
            task_propose($id, false);
            flash('Návrh do programu byl zrušen.');
            break;
        case 'done':
            q('UPDATE tasks SET done = ? WHERE id = ?', [post('done') === '1' ? 1 : 0, $id]);
            flash(post('done') === '1' ? 'Úkol je hotový.' : 'Úkol je znovu otevřený.');
            break;
        default:
            not_found();
    }
    redirect('/admin/ukoly/' . $id . $anchor);
});

$route('POST', '/admin/ukoly/(\d+)/smazat', function (int $id) {
    require_admin();
    task_get($id) ?? not_found();
    task_delete($id);
    flash('Úkol byl smazán.');
    redirect('/admin/ukoly');
});

// Příloha úkolu: jen pro administraci (správci a kontrolní komise ke čtení).
$route('GET', '/admin/ukoly/priloha/(\d+)', function (int $id) {
    require_admin();
    task_ready();
    $f = one('SELECT * FROM task_files WHERE id = ?', [$id]) ?? not_found();
    $path = UPLOAD_DIR . '/' . basename($f['filename']);
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $f['filename']) || !is_file($path)) {
        not_found();
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . (isset($inline[$ext]) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($f['original_name'] ?: 'priloha.' . $ext));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    readfile($path);
});
