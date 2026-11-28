<?php
declare(strict_types=1);

// Schůze výboru (app/ext/vybor_lib.php): přehled, příprava a průběh schůze, zápis k tisku. Kontrolní komise jen čte.

$route('GET', '/admin/schuze-vyboru', function () {
    require_admin();
    cm_ready();
    $today = date('Y-m-d');
    render('ext/vybor/list', ['title' => 'Schůze výboru', 'ro' => is_audit(),
        'upcoming' => all('SELECT m.*, (SELECT COUNT(*) FROM cm_items i WHERE i.meeting_id = m.id) items FROM cm_meetings m WHERE m.meet_date >= ? ORDER BY m.meet_date, m.meet_time', [$today]),
        'past' => all('SELECT m.*, (SELECT COUNT(*) FROM cm_items i WHERE i.meeting_id = m.id) items FROM cm_meetings m WHERE m.meet_date < ? ORDER BY m.meet_date DESC, m.meet_time DESC LIMIT 100', [$today]),
        'proposals' => function_exists('task_proposals') ? task_proposals() : [], 'members' => cm_members(), 'errors' => [], 'form' => []]);
});

$route('POST', '/admin/schuze-vyboru/nova', function () {
    $me = require_admin();
    [$d, $errors] = cm_validate($_POST);
    if ($errors) {
        http_response_code(422);
        render('ext/vybor/list', ['title' => 'Schůze výboru', 'ro' => false, 'upcoming' => [], 'past' => [], 'proposals' => function_exists('task_proposals') ? task_proposals() : [],
            'members' => cm_members(), 'errors' => $errors, 'form' => $d]);
        return;
    }
    $id = cm_create($d, (int) $me['id']);
    // Navržené body z úkolů, které správce ponechal zaškrtnuté, se rovnou zařadí do programu.
    foreach ((array) ($_POST['tasks'] ?? []) as $taskId) {
        $t = function_exists('task_get') ? task_get((int) $taskId) : null;
        if ($t && (int) $t['proposed'] && !(int) $t['cm_scheduled']) {
            cm_item_add($id, $t['title'], (string) $t['note'], '', (int) $t['id']);
        }
    }
    flash('Schůze je založená. Doplňte program a pošlete pozvánku.');
    redirect('/admin/schuze-vyboru/' . $id);
});

$route('GET', '/admin/schuze-vyboru/(\d+)', function (int $id) {
    require_admin();
    $m = cm_get($id) ?? not_found();
    if (!is_audit()) {
        cm_sync_members($id);
    }
    $att = cm_attendance($id);
    $items = cm_items($id);
    $results = [];
    foreach ($items as $it) {
        $results[(int) $it['id']] = cm_result((int) $it['id'], $att);
    }
    $tasks = [];
    if (function_exists('task_ready') && $items) {
        task_ready();
        foreach (all('SELECT t.id, t.title, t.done, m.cm_item_id FROM tasks t JOIN task_meta m ON m.task_id = t.id WHERE m.cm_item_id IN (' . implode(',', array_map(fn($i) => (int) $i['id'], $items)) . ')') as $t) {
            $tasks[(int) $t['cm_item_id']][] = $t;
        }
    }
    render('ext/vybor/detail', ['title' => $m['title'] . ' ' . cz_date($m['meet_date']), 'm' => $m, 'att' => $att, 'items' => $items, 'results' => $results, 'tasks' => $tasks,
        'proposals' => function_exists('task_proposals') ? task_proposals() : [], 'invitees' => cm_invitees(), 'ro' => is_audit(),
        'doc' => (int) $m['doc_id'] ? one('SELECT * FROM documents WHERE id = ?', [$m['doc_id']]) : null,
        'users' => all('SELECT id, name FROM users WHERE active = 1 ORDER BY name')]);
});

$route('POST', '/admin/schuze-vyboru/(\d+)', function (int $id) {
    require_admin();
    $m = cm_get($id) ?? not_found();
    $back = '/admin/schuze-vyboru/' . $id;
    $do = post('do');
    switch ($do) {
        case 'edit':
            [$d, $errors] = cm_validate($_POST);
            if ($errors) {
                flash(implode(' ', $errors), 'error');
                redirect($back . '#udaje');
            }
            q('UPDATE cm_meetings SET title = ?, meet_date = ?, meet_time = ?, place = ?, online_url = ?, chair = ?, recorder = ? WHERE id = ?',
                [$d['title'], $d['meet_date'], $d['meet_time'], $d['place'], $d['online_url'], $d['chair'], $d['recorder'], $id]);
            flash('Údaje schůze jsou uložené.');
            redirect($back . '#udaje');
        case 'item-add':
            cm_item_add($id, post('title'), post('body'), post('resolution')) ?: flash('Napište název bodu.', 'error');
            redirect($back . '#program');
        case 'proposal-add':
            $t = function_exists('task_get') ? task_get((int) post('task_id')) : null;
            if ($t && (int) $t['proposed'] && !(int) $t['cm_scheduled']) {
                cm_item_add($id, $t['title'], (string) $t['note'], '', (int) $t['id']);
                flash('Návrh je zařazený do programu.');
            }
            redirect($back . '#program');
        case 'item-edit':
            $title = mb_substr(post('title'), 0, 300);
            if ($title === '') {
                flash('Název bodu nesmí být prázdný.', 'error');
            } else {
                q('UPDATE cm_items SET title = ?, body = ?, resolution = ? WHERE id = ? AND meeting_id = ?',
                    [$title, mb_substr(str_replace("\r\n", "\n", post('body')), 0, 10000), mb_substr(str_replace("\r\n", "\n", post('resolution')), 0, 5000), (int) post('item_id'), $id]);
                flash('Bod je uložený.');
            }
            redirect($back . '#bod' . (int) post('item_id'));
        case 'item-delete':
            $itemId = (int) post('item_id');
            if (val('SELECT 1 FROM cm_items WHERE id = ? AND meeting_id = ?', [$itemId, $id])) {
                q('DELETE FROM cm_votes WHERE item_id = ?', [$itemId]);
                q('DELETE FROM cm_items WHERE id = ?', [$itemId]);
                if (function_exists('task_unschedule')) {
                    task_unschedule($itemId);
                }
            }
            redirect($back . '#program');
        case 'item-move':
            $items = array_map(fn($i) => (int) $i['id'], cm_items($id));
            $pos = array_search((int) post('item_id'), $items, true);
            $to = $pos === false ? false : $pos + (post('dir') === 'up' ? -1 : 1);
            if ($pos !== false && isset($items[$to])) {
                [$items[$pos], $items[$to]] = [$items[$to], $items[$pos]];
                foreach ($items as $i => $itemId) {
                    q('UPDATE cm_items SET sort = ? WHERE id = ?', [$i + 1, $itemId]);
                }
            }
            redirect($back . '#program');
        case 'attendance':
            foreach ((array) ($_POST['status'] ?? []) as $attId => $status) {
                cm_set_status($id, (int) $attId, is_string($status) ? $status : '');
            }
            flash('Účast je uložená.');
            redirect($back . '#ucast');
        case 'guest-add':
            $uid = (int) post('user_id');
            $name = $uid ? (string) val('SELECT name FROM users WHERE id = ?', [$uid]) : post('name');
            cm_add_guest($id, $name, post('label')) ?: flash('Vyberte nebo napište jméno hosta.', 'error');
            redirect($back . '#ucast');
        case 'guest-delete':
            q('DELETE FROM cm_attendance WHERE id = ? AND meeting_id = ? AND member = 0', [(int) post('attendance_id'), $id]);
            redirect($back . '#ucast');
        case 'vote':
            $itemId = (int) post('item_id');
            if (!val('SELECT 1 FROM cm_items WHERE id = ? AND meeting_id = ?', [$itemId, $id])) {
                not_found();
            }
            foreach ((array) ($_POST['vote'] ?? []) as $attId => $vote) {
                cm_vote($itemId, (int) $attId, is_string($vote) ? $vote : '');
            }
            $r = cm_result($itemId);
            flash('Hlasování je uložené: ' . $r['verdict'] . '.');
            redirect($back . '#bod' . $itemId);
        case 'notes':
            q('UPDATE cm_meetings SET notes = ? WHERE id = ?', [mb_substr(str_replace("\r\n", "\n", post('notes')), 0, 20000), $id]);
            flash('Průběh jednání je uložený.');
            redirect($back . '#prubeh');
        case 'invite':
            $n = cm_invite($id);
            audit('Schůze výboru: pozvánka', cz_date($m['meet_date']) . ", odesláno $n");
            flash($n ? "Pozvánka odešla ($n " . ($n === 1 ? 'adresát' : ($n < 5 ? 'adresáti' : 'adresátů')) . ').' : 'Pozvánku nebylo komu poslat – nikdo ze správců ani členů s funkcí nemá e-mail.', $n ? 'ok' : 'error');
            redirect($back);
        case 'publish':
            $stored = store_upload($_FILES['file'] ?? []);
            if (is_string($stored)) {
                flash($stored, 'error');
                redirect($back . '#zverejneni');
            }
            cm_publish($id, $stored, post('visibility') === 'public' ? 'public' : 'residents');
            flash('Zápis je zveřejněný v Dokumentech (Zápisy).');
            redirect($back . '#zverejneni');
        case 'unpublish':
            if ((int) $m['doc_id']) {
                delete_document((int) $m['doc_id']);
                q('UPDATE cm_meetings SET doc_id = 0 WHERE id = ?', [$id]);
                flash('Zápis už není zveřejněný.');
            }
            redirect($back . '#zverejneni');
        case 'delete':
            cm_delete($id);
            flash('Schůze byla smazána.');
            redirect('/admin/schuze-vyboru');
    }
    not_found();
});

$route('GET', '/admin/schuze-vyboru/(\d+)/zapis', function (int $id) {
    require_admin();
    $m = cm_get($id) ?? not_found();
    $att = cm_attendance($id);
    $items = cm_items($id);
    $results = [];
    foreach ($items as $it) {
        $results[(int) $it['id']] = cm_result((int) $it['id'], $att);
    }
    $tasks = [];
    if (function_exists('task_ready') && $items) {
        task_ready();
        foreach (all('SELECT t.id, t.title, t.assignee, t.due_date, m.cm_item_id FROM tasks t JOIN task_meta m ON m.task_id = t.id WHERE m.cm_item_id IN (' . implode(',', array_map(fn($i) => (int) $i['id'], $items)) . ')') as $t) {
            $tasks[(int) $t['cm_item_id']][] = $t;
        }
    }
    render('ext/vybor/minutes', ['title' => 'Zápis – ' . $m['title'] . ' ' . cz_date($m['meet_date']), 'm' => $m, 'att' => $att, 'items' => $items, 'results' => $results, 'tasks' => $tasks]);
});
