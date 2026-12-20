<?php
declare(strict_types=1);

// Komunikace: skupiny příjemců (app/ext/komunikace_lib.php), naplánované odeslání (app/ext/planovani_lib.php)
// a texty automatických e-mailů (app/ext/textyemailu_lib.php). Přístup podle edice hlídá index.php (PLAN_FEATURES).

// Naplánované položky, kterým nastal čas, odejdou po vyřízení tohoto požadavku (návštěvník na to nečeká).
if (!support_mode() && empty($GLOBALS['DEMO']) && sched_is_due()) {
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            function_exists('slow_log_bg') ? slow_log_bg('naplanovane', fn() => sched_run()) : sched_run();
        } catch (Throwable $e) {
            error_log('SVJ web, naplánované odeslání: ' . $e->getMessage());
        }
    });
}

// ---------- Skupiny příjemců ----------

$rcptGroupForm = function (int $id = 0) {
    require_admin();
    $group = $id ? (rcpt_group($id) ?? not_found()) : ['id' => 0, 'name' => '', 'units' => []];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('action') === 'delete' && $id) {
            rcpt_group_delete($id);
            audit('Skupina příjemců smazána', $group['name']);
            flash('Skupina „' . $group['name'] . '“ je smazaná. Už odeslané zprávy zůstávají v historii.');
            redirect('/admin/skupiny-prijemcu');
        }
        $group['name'] = post('name');
        $group['units'] = array_map('intval', (array) ($_POST['units'] ?? []));
        [$newId, $errors] = rcpt_group_save($id, $group['name'], $group['units']);
        if (!$errors) {
            audit($id ? 'Skupina příjemců upravena' : 'Skupina příjemců založena', $group['name'] . ' · jednotek: ' . count(array_unique($group['units'])));
            flash('Skupina „' . trim($group['name']) . '“ je uložená. Při psaní zprávy ji najdete v nabídce „Část domu“.');
            redirect('/admin/skupiny-prijemcu');
        }
        http_response_code(422);
    }
    $groups = rcpt_groups();
    foreach ($groups as &$g) {
        $g['count'] = count(rcpt_users('all', 'skupina:' . $g['id']));
    }
    unset($g);
    $owners = [];
    foreach (all("SELECT uu.unit_id, u.name FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.active = 1 AND u.kind = 'owner' ORDER BY u.name") as $r) {
        $owners[(int) $r['unit_id']][] = $r['name'];
    }
    render('ext/komunikace/groups', ['title' => 'Skupiny příjemců', 'groups' => $groups, 'group' => $group, 'errors' => $errors, 'owners' => $owners,
        'units' => all('SELECT * FROM units ORDER BY entrance, number + 0, number')]);
};
$route('GET', '/admin/skupiny-prijemcu', $rcptGroupForm);
$route('POST', '/admin/skupiny-prijemcu', $rcptGroupForm);
$route('GET', '/admin/skupiny-prijemcu/(\d+)', $rcptGroupForm);
$route('POST', '/admin/skupiny-prijemcu/(\d+)', $rcptGroupForm);

// ---------- Naplánované odeslání ----------

$route('GET', '/admin/naplanovano', function () {
    require_admin();
    [$waiting, $done] = sched_list();
    render('ext/komunikace/scheduled', ['title' => 'Naplánované odeslání', 'waiting' => $waiting, 'done' => $done]);
});
$route('POST', '/admin/naplanovano/(\d+)/zrusit', function (int $id) {
    require_admin();
    $item = sched_get($id) ?? not_found();
    if (sched_cancel($id)) {
        audit('Naplánované odeslání zrušeno', $item['title'] . ' · ' . cz_datetime($item['run_at']));
        flash(($item['kind'] === 'post' ? 'Zveřejnění aktuality' : 'Odeslání zprávy') . ' „' . $item['title'] . '“ je zrušené.');
    } else {
        flash('Položka už odešla nebo byla zrušena – zrušit ji nejde.', 'error');
    }
    redirect('/admin/naplanovano');
});
$schedEdit = function (int $id) {
    $admin = require_admin();
    $item = sched_get($id) ?? not_found();
    if (!in_array($item['status'], ['waiting'], true)) {
        flash('Položka už odešla nebo byla zrušena – upravit ji nejde.', 'error');
        redirect('/admin/naplanovano');
    }
    $d = $item['data'];
    $runAt = $item['run_at'];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $at = sched_parse_time(post('run_at'));
        $runAt = $at ?? post('run_at');
        if ($err = sched_time_error($at)) {
            $errors[] = $err;
        }
        if ($item['kind'] === 'mailing') {
            [$who, $where] = rcpt_normalize(post('audience'), post('scope'));
            $d = array_merge($d, ['subject' => post('subject'), 'body' => post('body'), 'audience' => $who, 'scope' => $where]);
            if ($d['subject'] === '' || mb_strlen($d['subject']) > 150) {
                $errors[] = 'Vyplňte předmět (nejvýše 150 znaků).';
            }
            if ($d['body'] === '') {
                $errors[] = 'Vyplňte text zprávy.';
            }
            $title = $d['subject'];
        } else {
            $d = array_merge($d, ['title' => post('title'), 'body' => post('body'), 'visibility' => isset(VISIBILITY[post('visibility')]) ? post('visibility') : 'public', 'pinned' => isset($_POST['pinned']) ? 1 : 0, 'mail' => isset($_POST['mail']) ? 1 : 0]);
            if ($d['title'] === '') {
                $errors[] = 'Vyplňte nadpis.';
            }
            $title = $d['title'];
        }
        if (!$errors) {
            if (sched_update($id, $at, $d, $title)) {
                audit('Naplánované odeslání upraveno', $title . ' · ' . cz_datetime($at));
                flash('Změny jsou uložené – ' . ($item['kind'] === 'post' ? 'aktualita se zveřejní ' : 'zpráva odejde ') . cz_datetime($at) . '.');
            } else {
                flash('Položka mezitím odešla – změny se neuložily.', 'error');
            }
            redirect('/admin/naplanovano#p' . $id);
        }
        http_response_code(422);
    }
    $docs = [];
    if ($item['kind'] === 'post') {
        $ids = array_map('intval', (array) ($d['documents'] ?? []));
        $docs = array_merge($ids ? array_column(all('SELECT title FROM documents WHERE id IN (' . implode(',', $ids) . ')'), 'title') : [],
            array_map(fn($u) => (string) ($u[1] ?? ''), (array) ($d['uploads'] ?? [])));
    }
    render('ext/komunikace/sched_edit', ['title' => $item['kind'] === 'post' ? 'Upravit naplánovanou aktualitu' : 'Upravit naplánovanou zprávu',
        'item' => $item, 'd' => $d, 'runAt' => $runAt, 'errors' => $errors, 'docs' => $docs, 'rcptCounts' => $item['kind'] === 'mailing' ? rcpt_counts() : []]);
};
$route('GET', '/admin/naplanovano/(\d+)', $schedEdit);
$route('POST', '/admin/naplanovano/(\d+)', $schedEdit);

// ---------- Texty automatických e-mailů ----------

$route('GET', '/admin/texty-emailu', function () {
    require_admin();
    render('ext/komunikace/texts', ['title' => 'Texty automatických e-mailů']);
});
$mailTplEdit = function (string $key) {
    require_admin();
    if (!isset(MAIL_TEMPLATES[$key])) {
        not_found();
    }
    $cur = mail_tpl_get($key);
    $intro = $cur['intro'];
    $outro = $cur['outro'];
    $errors = [];
    $notice = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('action') === 'reset') {
            mail_tpl_reset($key);
            audit('Text automatického e-mailu vrácen na výchozí', MAIL_TEMPLATES[$key][0]);
            flash('U zprávy „' . MAIL_TEMPLATES[$key][0] . '“ platí znovu výchozí text.');
            redirect('/admin/texty-emailu/' . $key);
        }
        $intro = trim(str_replace("\r\n", "\n", (string) ($_POST['intro'] ?? '')));
        $outro = trim(str_replace("\r\n", "\n", (string) ($_POST['outro'] ?? '')));
        if (post('action') === 'save') {
            $errors = mail_tpl_save($key, $intro, $outro);
            if (!$errors) {
                audit('Text automatického e-mailu upraven', MAIL_TEMPLATES[$key][0]);
                flash('Text zprávy „' . MAIL_TEMPLATES[$key][0] . '“ je uložený. Platí pro všechny další zprávy tohoto druhu.');
                redirect('/admin/texty-emailu/' . $key);
            }
        } else {
            $errors = mail_tpl_errors($key, $intro, $outro);
            $notice = $errors ? null : 'Náhled níže ukazuje neuložený text. Pokud se Vám líbí, uložte ho.';
        }
        if ($errors) {
            http_response_code(422);
        }
    }
    render('ext/komunikace/text_edit', ['title' => MAIL_TEMPLATES[$key][0], 'key' => $key, 'intro' => $intro, 'outro' => $outro, 'custom' => $cur['custom'],
        'errors' => $errors, 'notice' => $notice]);
};
$route('GET', '/admin/texty-emailu/([a-z\-]+)', $mailTplEdit);
$route('POST', '/admin/texty-emailu/([a-z\-]+)', $mailTplEdit);
