<?php
declare(strict_types=1);

// REST API v1 webu domu (app/ext/api_lib.php). Veřejná dokumentace: https://<doména služby>/api .
// Odpovědi JSON; chyby {"ok": false, "error": "…", "code": "…"}; každé volání v api_log.
// 12/2026: X-Request-Id, strojový kód chyby, limit volání (RateLimit-*), ETag u čtení, stránkování (limit/offset), CORS.

$apiOut = function (int $code, array $body): never {
    if (($body['ok'] ?? null) === false && !isset($body['code'])) {
        $body['code'] = API_ERROR_CODES[$code] ?? 'error';
    }
    $json = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    api_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (isset($GLOBALS['API_RATE'])) {
        header('RateLimit-Limit: ' . $GLOBALS['API_RATE']['limit']);
        header('RateLimit-Remaining: ' . max(0, $GLOBALS['API_RATE']['remaining'] - 1));
        header('RateLimit-Reset: ' . $GLOBALS['API_RATE']['reset']);
    }
    if ($code === 429) {
        header('Retry-After: 60');
    }
    // Čtení: ETag z obsahu – klient s If-None-Match dostane 304 bez těla (data se nezměnila).
    if ($code === 200 && ($GLOBALS['METHOD'] ?? '') === 'GET' && ($body['ok'] ?? null) === true) {
        $etag = api_etag($json);
        header('ETag: ' . $etag);
        if (api_etag_match((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $etag)) {
            http_response_code(304);
            exit;
        }
    }
    http_response_code($code);
    echo $json;
    exit;
};
/** Ověří klíč a rozsah; vrací klíč, nebo odpoví chybou. */
$apiAuth = function (string $scope) use ($apiOut): array {
    $ip = client_ip();
    $k = api_authenticate(api_bearer(), $ip);
    if (isset($k[0]) && is_int($k[0])) {
        if ($k[0] === 401) {
            header('WWW-Authenticate: ' . api_www_authenticate());
        }
        $apiOut($k[0], ['ok' => false, 'error' => $k[1]]);
    }
    $GLOBALS['API_RATE'] = api_rate((int) $k['id']);
    if ($GLOBALS['API_RATE']['exceeded']) {
        $apiOut(429, ['ok' => false, 'error' => 'Příliš mnoho volání: nejvýš ' . API_RATE_LIMIT . ' za minutu na jeden klíč. Zkuste to za minutu (hlavička Retry-After).']);
    }
    // '' = jen ověření klíče (GET /api/v1): odpoví každý platný klíč, ať má jakákoli oprávnění.
    if ($scope !== '' && !api_can($k, $scope)) {
        api_log((int) $k['id'], $ip, $GLOBALS['METHOD'], $GLOBALS['PATH'], 403, false, 'chybí oprávnění ' . $scope);
        $apiOut(403, ['ok' => false, 'error' => 'Klíč nemá oprávnění „' . $scope . '“. Správce ho může přidat v Administrace → API a napojení.']);
    }
    $GLOBALS['API_KEY'] = $k;
    return $k;
};
$apiDone = function (int $code, array $body, string $note = '') use ($apiOut): never {
    $k = $GLOBALS['API_KEY'] ?? ['id' => 0];
    api_log((int) $k['id'], client_ip(), $GLOBALS['METHOD'], $GLOBALS['PATH'], $code, $code < 400, $note);
    $apiOut($code, $body);
};
$apiJson = function () use ($apiDone): array {
    $body = (string) file_get_contents('php://input', false, null, 0, API_MAX_BODY + 1);
    if (strlen($body) > API_MAX_BODY) {
        $apiDone(413, ['ok' => false, 'error' => 'Tělo požadavku je větší než 5 MB.']);
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        $apiDone(400, ['ok' => false, 'error' => 'Tělo požadavku musí být JSON (pole nebo objekt).']);
    }
    return $data;
};

$route('GET', '/api/v1', function () use ($apiAuth, $apiDone) {
    $k = $apiAuth('');   // ověření klíče a výpis oprávnění – bez požadavku na konkrétní oprávnění (dřív units:read)
    $apiDone(200, ['ok' => true, 'house' => site('name'), 'key' => $k['name'], 'scopes' => $k['scope_list'], 'docs' => function_exists('platform_url') ? platform_url('/api') : '']);
});
/** Seznam jako odpověď: ?limit a ?offset vyberou stránku; vždy total (celkový počet) a, je-li stránkováno, limit a offset. */
$apiList = function (string $prop, array $rows) use ($apiDone): never {
    [$page, $meta] = api_page($rows, $_GET);
    $apiDone(200, ['ok' => true, $prop => $page] + $meta);
};
$apiPlan = function (string $feature, string $msg) use ($apiDone): void {
    if (function_exists('plan_has') && !plan_has($feature)) {
        $apiDone(402, ['ok' => false, 'error' => $msg]);
    }
};
// Osobní přístup: jen připojení obyvatele přes OAuth (klíč rozsah me:read mít nemůže).
$route('GET', '/api/v1/me', function () use ($apiAuth, $apiDone) {
    $k = $apiAuth('me:read');
    if (empty($k['user_id']) || !api_personal_on()) {
        $apiDone(403, ['ok' => false, 'error' => 'Osobní přístup je v tomto domě vypnutý nebo připojení nepatří obyvateli.']);
    }
    $apiDone(200, ['ok' => true, 'house' => site('name'), 'units' => api_me((int) $k['user_id'])]);
});
$route('GET', '/api/v1/units', function () use ($apiAuth, $apiList) {
    $apiAuth('units:read');
    $apiList('units', api_units());
});
$route('GET', '/api/v1/ledger/balances', function () use ($apiAuth, $apiList) {
    $apiAuth('ledger:read');
    $apiList('balances', api_balances());
});
// Čtení obsahu (12/2026)
$route('GET', '/api/v1/posts', function () use ($apiAuth, $apiList) {
    $apiAuth('content:read');
    $apiList('posts', api_posts(500, (string) ($_GET['since'] ?? '')));
});
$route('GET', '/api/v1/events', function () use ($apiAuth, $apiList) {
    $apiAuth('content:read');
    $apiList('events', api_events((string) ($_GET['from'] ?? ''), 500));
});
$route('GET', '/api/v1/documents', function () use ($apiAuth, $apiList) {
    $apiAuth('content:read');
    $apiList('documents', api_documents((string) ($_GET['category'] ?? ''), (string) ($_GET['q'] ?? ''), 500));
});
$route('GET', '/api/v1/documents/(\d+)', function (int $id) use ($apiAuth, $apiDone) {
    $apiAuth('content:read');
    $d = api_document($id, (int) ($_GET['max_chars'] ?? 50000));
    $d ? $apiDone(200, ['ok' => true, 'document' => $d]) : $apiDone(404, ['ok' => false, 'error' => 'Dokument s tímto id mezi dokumenty domu není.']);
});
$route('GET', '/api/v1/contacts', function () use ($apiAuth, $apiList) {
    $apiAuth('content:read');
    $apiList('contacts', api_contacts());
});
$route('GET', '/api/v1/maintenance', function () use ($apiAuth, $apiList, $apiPlan) {
    $apiAuth('maintenance:read');
    $apiPlan('revize', 'Hlídání revizí je součástí edice Standard a Premium.');
    $apiList('items', api_maintenance());
});
$route('GET', '/api/v1/polls', function () use ($apiAuth, $apiList) {
    $apiAuth('polls:read');
    $apiList('polls', api_polls(100));
});
$route('GET', '/api/v1/tasks', function () use ($apiAuth, $apiList, $apiPlan) {
    $apiAuth('tasks:read');
    $apiPlan('ukoly', 'Úkoly a usnesení jsou součástí edice Standard a Premium.');
    $apiList('tasks', api_tasks(in_array($_GET['status'] ?? '', ['done', 'all'], true) ? (string) $_GET['status'] : 'open'));
});
$route('GET', '/api/v1/meter-consumption', function () use ($apiAuth, $apiList) {
    $apiAuth('meters:read');
    $apiList('consumption', api_consumption((int) ($_GET['months'] ?? 12)));
});
$apiLedger = function (bool $receivable) use ($apiAuth, $apiDone, $apiJson) {
    $k = $apiAuth('ledger:write');
    if (function_exists('plan_has') && !plan_has('platby')) {
        $apiDone(402, ['ok' => false, 'error' => 'Konto bytu (Platby na jednotku) je součástí edice Premium.']);
    }
    $data = $apiJson();
    [$rows, $errors] = api_ledger_rows(array_is_list($data) ? $data : (array) ($data[$receivable ? 'receivables' : 'payments'] ?? []), $receivable);
    $parsed = ['receivables' => $receivable ? $rows : [], 'payments' => $receivable ? [] : $rows, 'skipped' => 0];
    $unmatched = ledger_preview($parsed)['unmatched'];
    $r = $rows ? ledger_import($parsed, 'api', 'API: ' . $k['name'], 0) : ['saved' => 0, 'units' => 0, 'unmatched' => 0];
    $apiDone(200, ['ok' => true, 'saved' => $r['saved'], 'units' => $r['units'], 'unmatched_vs' => $unmatched, 'errors' => array_slice($errors, 0, 100)],
        'konto: uloženo ' . $r['saved'] . ($errors ? ', chyb ' . count($errors) : ''));
};
$route('PUT', '/api/v1/ledger/receivables', fn() => $apiLedger(true));
$route('PUT', '/api/v1/ledger/payments', fn() => $apiLedger(false));
$route('POST', '/api/v1/ledger/import/pohoda', function () use ($apiAuth, $apiDone) {
    $k = $apiAuth('ledger:write');
    if (function_exists('plan_has') && !plan_has('platby')) {
        $apiDone(402, ['ok' => false, 'error' => 'Konto bytu (Platby na jednotku) je součástí edice Premium.']);
    }
    $parsed = ledger_pohoda_parse((string) file_get_contents('php://input', false, null, 0, LEDGER_MAX_BYTES + 1));
    if (is_string($parsed)) {
        $apiDone(400, ['ok' => false, 'error' => $parsed]);
    }
    $unmatched = ledger_preview($parsed)['unmatched'];
    $r = ledger_import($parsed, 'pohoda', 'API: ' . $k['name'], 0);
    $apiDone(200, ['ok' => true, 'saved' => $r['saved'], 'units' => $r['units'], 'unmatched_vs' => $unmatched, 'skipped' => $parsed['skipped']], 'POHODA: uloženo ' . $r['saved']);
});
// Odečty: náš tvar (pole {unit, meter_no, kind, amount, date}), CSV jako v administraci, nebo tvar služby DOMUS AMR.
$route('POST', '/api/v1/meter-readings', function () use ($apiAuth, $apiDone) {
    $apiAuth('meters:write');
    if (function_exists('plan_has') && !plan_has('odecty')) {
        $apiDone(402, ['ok' => false, 'error' => 'Odečty měřidel nejsou součástí edice tohoto webu.']);
    }
    $body = (string) file_get_contents('php://input', false, null, 0, API_MAX_BODY);
    $json = json_decode($body, true);
    $format = 'csv';
    if (is_array($json)) {
        $amr = api_amr_rows($json);
        $format = $amr !== null ? 'domus-amr' : 'json';
        $rows = $amr ?? array_map(fn($r) => is_array($r) ? ['unit' => $r['unit'] ?? '', 'meter_no' => $r['meter_no'] ?? '', 'kind' => $r['kind'] ?? '', 'amount' => (string) ($r['amount'] ?? ''),
            'date' => $r['date'] ?? ''] : [], array_slice(isset($json['readings']) ? (array) $json['readings'] : $json, 0, API_MAX_ROWS));
    } else {
        $rows = meter_csv_rows($body);
        if (is_string($rows)) {
            $apiDone(400, ['ok' => false, 'error' => $rows]);
        }
    }
    $checked = meter_rows_check($rows);
    [$new, $upd, $held] = meter_rows_save($checked, 'api');
    $errors = array_map(fn($c) => ['row' => $c[0], 'error' => $c[2]], array_values(array_filter($checked, fn($c) => !$c[1])));
    $apiDone(200, ['ok' => true, 'format' => $format, 'saved' => $new, 'updated' => $upd, 'held' => $held, 'errors' => array_slice($errors, 0, 100)],
        "odečty ($format): nových $new, přepsaných $upd" . ($held ? ", ke schválení $held" : ''));
});
$route('GET', '/api/v1/tickets', function () use ($apiAuth, $apiList) {
    $apiAuth('tickets:read');
    // limit bez offset = „nejvýš tolik nejnovějších“ (původní chování); s offset stránkuje $apiList.
    $apiList('tickets', api_tickets((string) ($_GET['status'] ?? ''), isset($_GET['offset']) ? 500 : (int) ($_GET['limit'] ?? 200)));
});
$route('POST', '/api/v1/posts', function () use ($apiAuth, $apiDone, $apiJson) {
    $k = $apiAuth('posts:write');
    $d = $apiJson();
    $title = trim((string) ($d['title'] ?? ''));
    $body = trim((string) ($d['body'] ?? ''));
    if ($title === '' || mb_strlen($title) > 200 || $body === '' || mb_strlen($body) > 20000) {
        $apiDone(400, ['ok' => false, 'error' => 'Vyplňte title (nejvýše 200 znaků) a body (nejvýše 20 000 znaků).']);
    }
    $vis = in_array($d['visibility'] ?? 'public', ['public', 'residents'], true) ? (string) ($d['visibility'] ?? 'public') : 'public';
    // Idempotency-Key: opakované odeslání téhož požadavku (po výpadku spojení) nezveřejní aktualitu podruhé.
    $idem = api_idempotency_key((int) $k['id'], (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
    if ($idem !== '' && ($old = api_ref('idem-post', $idem, 'posts'))) {
        $apiDone(200, ['ok' => true, 'id' => $old, 'url' => absolute_url('/aktuality/' . $old), 'idempotent_replay' => true], 'aktualita ' . $old . ' (opakované odeslání)');
    }
    q('INSERT INTO posts (title, body, visibility, pinned, published_at, author_id) VALUES (?,?,?,?,?,?)', [$title, $body, $vis, 0, date('Y-m-d'), null]);   // autor NULL: klíč není uživatel
    $id = (int) db()->lastInsertId();
    if ($idem !== '') {
        api_ref_save('idem-post', $idem, $id);
    }
    audit('api_post', 'aktualita přes API (' . $k['name'] . '): ' . mb_substr($title, 0, 100));
    if (function_exists('push_notify') && function_exists('push_all_user_ids')) {
        push_notify(push_all_user_ids(), site('name'), 'Nová aktualita: ' . $title, '/aktuality/' . $id);
    }
    $apiDone(201, ['ok' => true, 'id' => $id, 'url' => absolute_url('/aktuality/' . $id)], 'aktualita ' . $id);
});

// ---------- Převod obsahu (např. ze starého webu): jednotky, dokumenty, termíny, kontakty, lidé, starší aktuality ----------
$apiRows = function (array $data, string $key) {
    return array_is_list($data) ? $data : (array) ($data[$key] ?? []);
};
$route('PUT', '/api/v1/units', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $apiAuth('units:write');
    [$new, $upd, $err] = api_units_save($apiRows($apiJson(), 'units'));
    $apiDone(200, ['ok' => true, 'created' => $new, 'updated' => $upd, 'errors' => array_slice($err, 0, 100)], "jednotky: nových $new, upravených $upd");
});
$route('PUT', '/api/v1/events', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $apiAuth('events:write');
    [$new, $upd, $err] = api_events_save($apiRows($apiJson(), 'events'));
    $apiDone(200, ['ok' => true, 'created' => $new, 'updated' => $upd, 'errors' => array_slice($err, 0, 100)], "termíny: nových $new, upravených $upd");
});
$route('PUT', '/api/v1/contacts', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $apiAuth('contacts:write');
    [$new, $upd, $err] = api_contacts_save($apiRows($apiJson(), 'contacts'));
    $apiDone(200, ['ok' => true, 'created' => $new, 'updated' => $upd, 'errors' => array_slice($err, 0, 100)], "kontakty: nových $new, upravených $upd");
});
$route('POST', '/api/v1/people', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $k = $apiAuth('people:write');
    [$new, $linked, $err] = api_people_save($apiRows($apiJson(), 'people'));
    if ($new || $linked) {
        audit('users_imported', "API ({$k['name']}): nových účtů $new, doplněno jednotek u $linked – pozvánky neodeslány");
    }
    $apiDone(200, ['ok' => true, 'created' => $new, 'linked' => $linked, 'invites_sent' => 0, 'errors' => array_slice($err, 0, 100)], "lidé: nových $new, doplněných $linked");
});
// Dokument: multipart/form-data (file + pole), nebo JSON {filename, content_base64, …}. Nejvýše 1 soubor na volání.
$route('POST', '/api/v1/documents', function () use ($apiAuth, $apiDone) {
    $k = $apiAuth('documents:write');
    $file = null;
    if (isset($_FILES['file'])) {
        $m = $_POST;
        $file = store_upload($_FILES['file']);
    } else {
        $body = (string) file_get_contents('php://input', false, null, 0, 3 * API_MAX_BODY);
        $m = json_decode($body, true);
        if (!is_array($m)) {
            $apiDone(400, ['ok' => false, 'error' => 'Pošlete soubor jako multipart/form-data (pole file), nebo JSON s filename a content_base64.']);
        }
        if (($m['content_base64'] ?? '') !== '') {
            $data = base64_decode((string) $m['content_base64'], true);
            if ($data === false || $data === '') {
                $apiDone(400, ['ok' => false, 'error' => 'content_base64 není platný base64.']);
            }
            $file = store_file_data((string) ($m['filename'] ?? 'dokument'), $data);
        }
    }
    if (is_string($file)) {
        $apiDone(400, ['ok' => false, 'error' => $file]);
    }
    $r = api_document_save($m, $file);
    if (is_string($r)) {
        if ($file) {
            @unlink(UPLOAD_DIR . '/' . $file[0]);
        }
        $apiDone(400, ['ok' => false, 'error' => $r]);
    }
    [$id, $created] = $r;
    $apiDone($created ? 201 : 200, ['ok' => true, 'id' => $id, 'created' => $created] + (($r[2] ?? '') !== '' ? ['core' => $r[2]] : []), ($created ? 'dokument nový ' : 'dokument upraven ') . $id);
});
$route('PUT', '/api/v1/maintenance', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $apiAuth('maintenance:write');
    if (function_exists('plan_has') && !plan_has('revize')) {
        $apiDone(402, ['ok' => false, 'error' => 'Hlídání revizí je součástí edice Standard a Premium.']);
    }
    [$new, $upd, $err] = api_maintenance_save($apiRows($apiJson(), 'items'));
    $apiDone(200, ['ok' => true, 'created' => $new, 'updated' => $upd, 'errors' => array_slice($err, 0, 100)], "revize: nových $new, upravených $upd");
});
// Opis faktur a smluv od AI asistenta výboru do Hlídače přeplatků; výbor ho na webu zkontroluje a uloží.
$route('POST', '/api/v1/cost-documents', function () use ($apiAuth, $apiDone, $apiJson, $apiRows, $apiPlan) {
    $apiAuth('costs:write');
    $apiPlan('preplatky', API_COSTS_PLAN);
    [$n, $err] = hlp_docs_from_assistant($apiRows($apiJson(), 'documents'));
    $apiDone(200, ['ok' => true, 'saved' => $n, 'errors' => $err, 'review_url' => absolute_url('/admin/preplatky/doklady')], "opis dokladů: $n");
});
// Starší aktuality ze starého webu: s datem v minulosti a bez upozornění obyvatelům; upsert podle ext_id.
$route('PUT', '/api/v1/posts', function () use ($apiAuth, $apiDone, $apiJson, $apiRows) {
    $apiAuth('posts:write');
    [$new, $upd, $err] = api_posts_import($apiRows($apiJson(), 'posts'));
    $apiDone(200, ['ok' => true, 'created' => $new, 'updated' => $upd, 'notified' => 0, 'errors' => array_slice($err, 0, 100)], "aktuality (převod): nových $new, upravených $upd");
});

// ---------- Administrace: klíče API a MCP ----------

$adminApi = function () {
    $me = require_admin();
    api_ready();
    if (function_exists('oauth_ready')) {
        oauth_ready();
    }
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('do') === 'create') {
            $ips = function_exists('meter_ip_list_clean') ? meter_ip_list_clean(post('ips')) : '';
            $scopes = array_map('strval', (array) ($_POST['scopes'] ?? []));
            if (is_array($ips)) {
                flash($ips['error'], 'error');
            } elseif (!array_intersect($scopes, array_keys(API_SCOPES))) {
                flash('Vyberte aspoň jedno oprávnění.', 'error');
            } else {
                [, $plain] = api_key_create(post('name'), $scopes, $ips, (int) $me['id'], ctype_digit(post('ttl')) && array_key_exists((int) post('ttl'), API_KEY_TTL) ? (int) post('ttl') : API_KEY_TTL_DEFAULT);
                $_SESSION['api_new_key'] = $plain;
                flash('Klíč je vytvořený. Zkopírujte si ho hned – znovu ho už neuvidíte.');
            }
        } elseif (post('do') === 'update') {
            $ips = function_exists('meter_ip_list_clean') ? meter_ip_list_clean(post('ips')) : '';
            if (is_array($ips)) {
                flash($ips['error'], 'error');
            } else {
                flash(api_key_update((int) post('id'), array_map('strval', (array) ($_POST['scopes'] ?? [])), $ips, post('ttl') === 'keep' || !array_key_exists((int) post('ttl'), API_KEY_TTL) ? null : (int) post('ttl')) ? 'Oprávnění klíče jsou upravená – platí hned, klíč zůstává stejný.' : 'Vyberte aspoň jedno oprávnění.', 'info');
            }
        } elseif (post('do') === 'revoke') {
            flash(api_key_revoke((int) post('id')) ? 'Klíč je zrušený, přestal platit okamžitě.' : 'Klíč už zrušený je.', 'info');
        }
        // Webhooky (app/ext/webhook_lib.php)
        if (str_starts_with(post('do'), 'hook_') && function_exists('hook_create')) {
            if (!api_available()) {
                flash('Webhooky jsou součástí edice Premium.', 'error');
            } elseif (post('do') === 'hook_create') {
                $r = hook_create(post('name'), post('url'), (array) ($_POST['events'] ?? []), (int) $me['id']);
                if (is_string($r)) {
                    flash($r, 'error');
                } else {
                    $_SESSION['api_new_hook'] = $r[1];
                    flash('Webhook je založený. Zkopírujte si tajemství pro ověření podpisu – znovu ho už neuvidíte.');
                }
            } elseif (post('do') === 'hook_delete') {
                flash(hook_delete((int) post('id')) ? 'Webhook je smazaný.' : 'Webhook už neexistuje.', 'info');
            } elseif (post('do') === 'hook_toggle') {
                $on = post('on') === '1';
                flash(hook_toggle((int) post('id'), $on) ? ($on ? 'Webhook je zapnutý. Dostane jen to, co vznikne od teď.' : 'Webhook je vypnutý, nic se na něj neposílá.') : 'Webhook už neexistuje.', 'info');
            } elseif (post('do') === 'hook_test') {
                $n = hook_emit('ping', 'ping:' . bin2hex(random_bytes(6)), ['message' => 'Zkušební zpráva z webu ' . site('name')], (int) post('id'));
                if (!$n) {
                    flash('Zkušební zprávu nejde poslat – webhook je vypnutý nebo neexistuje.', 'error');
                } else {
                    hook_run(8.0);
                    $h = one('SELECT * FROM api_hooks WHERE id = ?', [(int) post('id')]);
                    $ok = $h && (int) $h['last_status'] >= 200 && (int) $h['last_status'] < 300;
                    flash($ok ? 'Zkušební zpráva doručena, příjemce odpověděl ' . (int) $h['last_status'] . '.' : 'Zkušební zprávu se nepodařilo doručit: ' . ($h['last_error'] ?? 'neznámá chyba') . '. Web to zkusí znovu.', $ok ? 'success' : 'error');
                }
            }
            redirect('/admin/api#webhooky');
        }
        if (post('do') === 'personal') {
            q('DELETE FROM settings WHERE `key` = ?', ['api_personal']);
            if (post('on') !== '1') {
                q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['api_personal', '0']);
            }
            setting('__reset');
            audit('api_personal', 'Osobní přístup obyvatel z AI asistenta ' . (post('on') === '1' ? 'zapnut' : 'vypnut'));
            flash(post('on') === '1' ? 'Obyvatelé si mohou připojit vlastního AI asistenta ke svým údajům.' : 'Osobní přístup je vypnutý. Dosavadní připojení obyvatel přestala platit.', 'info');
            redirect('/admin/api#osobni');
        }
        if (post('do') === 'disconnect' && function_exists('oauth_grant_revoke')) {
            flash(oauth_grant_revoke((int) post('id'), 'zrušil správce v administraci') ? 'Aplikace je odpojená – k datům domu se už nedostane.' : 'Aplikace už odpojená je.', 'info');
        }
        redirect('/admin/api');
    }
    $new = $_SESSION['api_new_key'] ?? '';
    $newHook = $_SESSION['api_new_hook'] ?? '';
    unset($_SESSION['api_new_key'], $_SESSION['api_new_hook']);
    render('ext/api/admin', ['hooks' => function_exists('hook_list') ? hook_list() : [], 'hookLog' => function_exists('hook_recent') ? hook_recent(15) : [], 'newHook' => $newHook,'title' => 'API a napojení', 'keys' => all('SELECT * FROM api_keys ORDER BY revoked_at <> \'\', id DESC'), 'new' => $new,
        'grants' => function_exists('oauth_grants') ? oauth_grants() : [],
        // key_id > 0 = klíč, < 0 = připojená aplikace (číslo připojení se záporným znaménkem)
        'log' => all('SELECT l.*, COALESCE(k.name, g.client_name) AS key_name FROM api_log l LEFT JOIN api_keys k ON k.id = l.key_id LEFT JOIN api_oauth_grants g ON g.id = -l.key_id ORDER BY l.id DESC LIMIT 30'),
        'fails' => (int) val('SELECT COUNT(*) FROM api_log WHERE ok = 0 AND at >= ?', [date('Y-m-d H:i:s', strtotime('-7 days'))])]);
};
// Převod ze starého webu: klíč s oprávněními pro převod jedním tlačítkem (starý klíč pro převod se zruší), zadání, zrušení.
$adminMigration = function () {
    $me = require_admin();
    api_ready();
    if ($GLOBALS['METHOD'] === 'POST') {
        $old = api_migration_key();
        if (post('do') === 'key') {
            if ($old) {
                api_key_revoke((int) $old['id']);
            }
            [, $plain] = api_key_create(API_MIGRATION_KEY, API_MIGRATION_SCOPES, '', (int) $me['id']);
            $_SESSION['api_migration_key'] = $plain;
        } elseif (post('do') === 'revoke' && $old) {
            api_key_revoke((int) $old['id']);
            if (function_exists('start_setting')) {
                start_setting('start_prevod_done', '1');   // Spuštění webu: krok Převod je hotový
            }
            flash('Klíč pro převod je zrušený. Asistent už do webu nic nezapíše.');
        }
        redirect('/admin/prevod');
    }
    $new = $_SESSION['api_migration_key'] ?? '';
    unset($_SESSION['api_migration_key']);
    render('ext/api/migration', ['title' => 'Převod ze starého webu', 'key' => api_migration_key(), 'new' => $new]);
};
$route('GET', '/admin/prevod', $adminMigration);
$route('POST', '/admin/prevod', $adminMigration);
$route('GET', '/admin/api', $adminApi);
$route('POST', '/admin/api', $adminApi);

// ---------- MCP (AI asistenti): POST /mcp ----------
// Přihlášení: aplikace se přihlásí sama přes OAuth (app/ext/routes_oauth.php, token swa_…), nebo klíč swk_… v hlavičce
// Authorization, případně jako poslední část adresy /mcp/<klíč> pro klienty bez hlaviček.
$mcpHouse = function (string $urlKey = '') use ($apiOut) {
    $ip = client_ip();
    $k = api_authenticate(api_bearer($urlKey), $ip);
    if (isset($k[0]) && is_int($k[0])) {
        if ($k[0] === 401) {
            header('WWW-Authenticate: ' . api_www_authenticate());   // odtud aplikace zjistí, kde se přihlásit
        }
        $apiOut($k[0], ['error' => $k[1]]);
    }
    $req = json_decode((string) file_get_contents('php://input', false, null, 0, 8 * 1048576), true);
    if (!is_array($req)) {
        $apiOut(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
    }
    $batch = array_is_list($req);
    $tools = array_filter(array_map(fn($m) => is_array($m) && ($m['method'] ?? '') === 'tools/call' ? (string) ($m['params']['name'] ?? '') : '', $batch ? $req : [$req]));
    if ($tools && api_rate((int) $k['id'])['exceeded']) {
        $apiOut(429, ['error' => 'Příliš mnoho volání: nejvýš ' . API_RATE_LIMIT . ' za minutu. Zkuste to za minutu.']);
    }
    $responses = array_values(array_filter(array_map(fn($m) => api_mcp_handle($k, $m), $batch ? $req : [$req])));
    if ($tools) {
        api_log((int) $k['id'], $ip, 'MCP', 'mcp: ' . implode(', ', $tools), 200, true);
    }
    if (!$responses) {
        api_headers();
        http_response_code(202);
        exit;
    }
    $apiOut(200, $batch ? $responses : $responses[0]);
};
$route('POST', '/mcp', fn() => $mcpHouse(''));
$route('POST', '/mcp/(swk_[a-f0-9]{40})', fn(string $key) => $mcpHouse($key));
// GET = proud událostí ze serveru (nenabízíme), DELETE = ukončení relace (relace nevedeme): 405 podle specifikace.
// Kdo adresu otevře jako stránku (prohlížeč, asistent, kterému ji někdo vložil do chatu), dostane vysvětlení a seznam nástrojů.
$route('GET', '/mcp', function () {
    api_headers();
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    if (str_contains($accept, 'text/event-stream')) {
        header('Allow: POST');
        http_response_code(405);
        exit;
    }
    $info = api_mcp_info(absolute_url('/mcp'), function_exists('platform_url') ? platform_url('/api') : '');
    header('Cache-Control: public, max-age=300');
    header('X-Robots-Tag: noindex');
    if (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo api_mcp_info_html($info);
    exit;
});
