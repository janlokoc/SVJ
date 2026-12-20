<?php
declare(strict_types=1);

$route('GET', '/admin', function () {
    require_admin();
    // Dokud web není spuštěný (oznámený sousedům), přehled je cesta Spuštění webu – ne prázdné grafy (11/2026).
    if (!start_launched() && empty($_SESSION['partner'])) {
        redirect('/admin/start');
    }
    render('admin/dashboard', [
        'title' => 'Přehled',
        'dash' => admin_dash(),
        'stats' => [
            'posts' => (int) val('SELECT COUNT(*) FROM posts'),
            'documents' => (int) val('SELECT COUNT(*) FROM documents'),
            'users' => (int) val('SELECT COUNT(*) FROM users WHERE active = 1'),
            'tickets' => (int) val("SELECT COUNT(*) FROM tickets WHERE status <> 'done'"),
        ],
        'tickets' => all("SELECT t.*, u.name author_name, " . units_sql('u') . " author_units FROM tickets t LEFT JOIN users u ON u.id = t.user_id WHERE t.status <> 'done' ORDER BY t.id DESC LIMIT 5"),
        'external' => external_doc_count(db()),
        'maintenanceDue' => all('SELECT * FROM maintenance WHERE next_date IS NOT NULL AND next_date <= ? ORDER BY next_date', [date('Y-m-d', time() + 30 * 86400)]),
        'adminsWithout2fa' => (int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND totp_enabled = 0"),
        'failed24' => (int) val("SELECT COUNT(*) FROM audit_log WHERE action IN ('login_failed','login_2fa_failed') AND at >= datetime('now','localtime','-1 day')"),
    ]);
});

// Přehled správy domu: čísla za období, graf hlášení a časová osa práce správců (výboru i správcovské firmy).
$route('GET', '/admin/prehled-spravy', function () {
    require_admin();
    $days = dash_period();
    $t = function_exists('tenant_row') && TENANT !== '' ? tenant_row(TENANT) : null;
    $partner = $t && (int) ($t['partner_id'] ?? 0) && $t['partner_status'] === 'active' ? partner_row((int) $t['partner_id']) : null;
    render('admin/house_dashboard', ['title' => 'Statistiky správy', 'd' => house_dashboard(db(), $days, true, $partner ? partner_tenant_user_ids() : []), 'partner' => $partner]);
});

$route('POST', '/admin/import', function () {
    require_admin();
    @set_time_limit(120);
    [$done, $failed, $left] = import_external_files(15);
    if (!$done && !$left) {
        [$done, $failed, $left] = import_external_files_into(db(), UPLOAD_DIR, 15, 0, true);   // už jen neúspěšné: zkusit je znovu
    }
    flash("Staženo souborů: $done" . ($failed ? ", nepodařilo se: $failed" : '') . ($left ? ". Zbývá $left – pokračujte dalším kliknutím." : '. Všechny soubory jsou nyní uložené na novém webu.'), $failed && !$done ? 'error' : 'ok');
    redirect('/admin');
});

// ---------- Aktuality ----------

$route('GET', '/admin/aktuality', function () {
    require_admin();
    render('admin/posts', ['title' => 'Aktuality', 'posts' => all('SELECT p.*, (SELECT COUNT(*) FROM post_documents pd WHERE pd.post_id = p.id) docs FROM posts p ORDER BY published_at DESC, id DESC')]);
});

$postForm = function (int $id = 0) {
    $admin = require_admin();
    $post = $id ? (one('SELECT * FROM posts WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'title' => '', 'body' => '', 'visibility' => 'public', 'pinned' => 0, 'published_at' => date('Y-m-d')];
    $post['visibility'] = vis_key($post);   // klíč volby (public / residents / owners), ukládá se přes vis_store()
    owners_only_ready();
    $selected = $id ? array_map('intval', array_column(all('SELECT document_id FROM post_documents WHERE post_id = ?', [$id]), 'document_id')) : [];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $post = array_merge($post, [
            'title' => post('title'),
            'body' => post('body'),
            'visibility' => isset(VISIBILITY[post('visibility')]) ? post('visibility') : 'public',
            'pinned' => isset($_POST['pinned']) ? 1 : 0,
            'published_at' => post('published_at'),
            'mail' => !$id && isset($_POST['mail']) ? 1 : 0,   // „Rozeslat e-mailem obyvatelům“ – jen u nové aktuality
        ]);
        $selected = array_map('intval', (array) ($_POST['documents'] ?? []));
        if ($post['title'] === '') {
            $errors[] = 'Vyplňte nadpis.';
        }
        if (!valid_date($post['published_at'])) {
            $errors[] = 'Zadejte platné datum zveřejnění.';
        }
        $new = [];
        if (!$errors) {
            foreach (uploaded_list('files') as $f) {
                $r = store_upload($f);
                if (is_string($r)) {
                    $errors[] = $f['name'] . ': ' . $r;
                } else {
                    $new[] = $r;
                }
            }
        }
        // Zveřejnit později (app/ext/planovani_lib.php): nová aktualita se zapíše až ve zvolený čas.
        if (!$errors && !$id && post('action') === 'schedule') {
            $at = sched_parse_time(post('run_at'));
            if (!sched_on()) {
                $errors[] = 'Naplánované zveřejnění je v edici Standard.';
            } elseif ($err = sched_time_error($at)) {
                $errors[] = $err;
            } else {
                $sid = sched_add('post', $at, ['title' => $post['title'], 'body' => $post['body'], 'visibility' => $post['visibility'], 'pinned' => $post['pinned'],
                    'documents' => array_values(array_unique($selected)), 'uploads' => $new, 'mail' => $post['mail']], $post['title'], (int) $admin['id']);
                audit('Naplánovaná aktualita', $post['title'] . ' · ' . cz_datetime($at));
                flash('Aktualita se zveřejní ' . cz_datetime($at) . ($post['mail'] ? ' a zároveň se rozešle e-mailem' : '') . '. Do té doby ji můžete upravit nebo zrušit.');
                redirect('/admin/naplanovano#p' . $sid);
            }
        }
        if (!$errors) {
            [$vis, $own] = vis_store($post['visibility']);
            $args = [$post['title'], $post['body'], $vis, $post['pinned'], $post['published_at'], $own];
            if ($id) {
                post_mark_edited(one('SELECT * FROM posts WHERE id = ?', [$id]), $post['title'], $post['body']);
                q('UPDATE posts SET title = ?, body = ?, visibility = ?, pinned = ?, published_at = ?, owners_only = ? WHERE id = ?', [...$args, $id]);
            } else {
                q('INSERT INTO posts (title, body, visibility, pinned, published_at, owners_only, author_id) VALUES (?,?,?,?,?,?,?)', [...$args, $admin['id']]);
                $id = (int) db()->lastInsertId();
                if ($post['published_at'] <= date('Y-m-d')) {
                    push_notify(vis_recipient_ids(array_diff(push_all_user_ids(), [(int) $admin['id']]), $post['visibility']), site('name'), 'Nová aktualita: ' . $post['title'], '/aktuality/' . $id);
                }
            }
            foreach ($new as [$filename, $orig, $size]) {
                q('INSERT INTO documents (title, category, visibility, owners_only, filename, original_name, size, doc_date) VALUES (?,?,?,?,?,?,?,?)',
                    [pathinfo($orig, PATHINFO_FILENAME), 'oznameni', $vis, $own, $filename, $orig, $size, $post['published_at']]);
                $selected[] = (int) db()->lastInsertId();
            }
            q('DELETE FROM post_documents WHERE post_id = ?', [$id]);
            foreach (array_unique($selected) as $docId) {
                if (val('SELECT 1 FROM documents WHERE id = ?', [$docId])) {
                    q('INSERT INTO post_documents (post_id, document_id) VALUES (?,?)', [$id, $docId]);
                }
            }
            aif_tr_queue('post', $id);   // AI blok F: strojový překlad po odeslání odpovědi, jen při změně textu
            if (!empty($post['mail']) && $post['published_at'] > date('Y-m-d')) {
                flash('Aktualita byla uložena. E-mail se nerozeslal, protože se aktualita zveřejní až ' . cz_date($post['published_at'])
                    . ' – v ten den ji rozešlete odkazem „Poslat e-mailem“ v seznamu aktualit.', 'info');
            } elseif (!empty($post['mail'])) {
                $out = post_mail_out($id, (int) $admin['id']);
                $out['error'] ? flash('Aktualita byla uložena. ' . $out['error'], 'error') : flash('Aktualita byla uložena. ' . $out['note']);
            } else {
                flash('Aktualita byla uložena.');
            }
            redirect('/admin/aktuality');
        }
        foreach ($new as [$filename]) {
            @unlink(UPLOAD_DIR . '/' . $filename);
        }
        http_response_code(422);
    }
    render('admin/post_form', [
        'title' => $post['id'] ? 'Upravit aktualitu' : 'Nová aktualita',
        'post' => $post, 'selected' => $selected, 'errors' => $errors,
        'documents' => all('SELECT id, title, category, doc_date FROM documents ORDER BY created_at DESC, id DESC'),
    ]);
};
$route('GET', '/admin/aktuality/nova', $postForm);
$route('POST', '/admin/aktuality/nova', $postForm);
$route('GET', '/admin/aktuality/(\d+)', $postForm);
$route('POST', '/admin/aktuality/(\d+)', $postForm);
$route('POST', '/admin/aktuality/(\d+)/smazat', function (int $id) {
    require_admin();
    q('DELETE FROM posts WHERE id = ?', [$id]);
    post_edits_ready();
    q('DELETE FROM post_edits WHERE post_id = ?', [$id]);
    flash('Aktualita byla smazána. Přiložené dokumenty zůstaly v sekci Dokumenty.');
    redirect('/admin/aktuality');
});

// ---------- Dokumenty ----------

$route('GET', '/admin/dokumenty', function () {
    require_admin();
    $cat = (string) ($_GET['kategorie'] ?? '');
    $cat = isset(CATEGORIES[$cat]) ? $cat : '';
    $docs = $cat ? all('SELECT * FROM documents WHERE category = ? ORDER BY doc_date IS NULL, doc_date DESC, title', [$cat])
        : all('SELECT * FROM documents ORDER BY created_at DESC, id DESC');
    render('admin/documents', ['title' => 'Dokumenty', 'docs' => $docs, 'cat' => $cat]);
});

$docForm = function (int $id = 0) {
    require_admin();
    $doc = $id ? (one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'title' => '', 'category' => 'oznameni', 'visibility' => 'public', 'doc_date' => date('Y-m-d'), 'filename' => null, 'original_name' => '', 'external_url' => null, 'unit_id' => null];
    $doc['visibility'] = vis_key($doc);
    owners_only_ready();
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $doc = array_merge($doc, [
            'title' => post('title'),
            'category' => isset(CATEGORIES[post('category')]) ? post('category') : 'oznameni',
            'visibility' => isset(VISIBILITY[post('visibility')]) ? post('visibility') : 'public',
            'doc_date' => post('doc_date') ?: null,
            'unit_id' => val('SELECT id FROM units WHERE id = ?', [(int) post('unit_id')]) ?: null,
        ]);
        if ($doc['unit_id']) {
            $doc['visibility'] = $doc['visibility'] === 'owners' ? 'owners' : 'residents';   // dokument jednotky není nikdy veřejný
        }
        if ($doc['doc_date'] !== null && !valid_date($doc['doc_date'])) {
            $errors[] = 'Zadejte platné datum, nebo pole nechte prázdné.';
        }
        $hasFile = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$id && !$hasFile) {
            $errors[] = 'Vyberte soubor k nahrání.';
        }
        $up = null;
        if (!$errors && $hasFile) {
            $up = store_upload($_FILES['file']);
            if (is_string($up)) {
                $errors[] = $up;
            }
        }
        if (!$errors) {
            if ($doc['title'] === '') {
                $doc['title'] = ($up ? doc_title_from_filename((string) $up[1]) : '') ?: ($doc['original_name'] ?: 'Dokument');
            }
            [$vis, $own] = vis_store($doc['visibility']);
            if ($id) {
                q('UPDATE documents SET title = ?, category = ?, visibility = ?, owners_only = ?, doc_date = ?, unit_id = ? WHERE id = ?', [$doc['title'], $doc['category'], $vis, $own, $doc['doc_date'], $doc['unit_id'], $id]);
                if ($up) {
                    docver_add($id, $up);   // předchozí soubor zůstane v historii verzí (app/ext/docver_lib.php)
                }
            } else {
                q('INSERT INTO documents (title, category, visibility, owners_only, doc_date, filename, original_name, size, unit_id) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$doc['title'], $doc['category'], $vis, $own, $doc['doc_date'], $up[0], $up[1], $up[2], $doc['unit_id']]);
                flash('Dokument byl uložen.');
                redirect(aidoc_after_upload((int) db()->lastInsertId()));   // AI blok F: nabídne údaje z dokumentu
            }
            flash('Dokument byl uložen.');
            redirect('/admin/dokumenty');
        }
        http_response_code(422);
    }
    render('admin/document_form', ['title' => $doc['id'] ? 'Upravit dokument' : 'Nahrát dokument', 'doc' => $doc, 'errors' => $errors]);
};
$route('GET', '/admin/dokumenty/novy', $docForm);
$route('POST', '/admin/dokumenty/novy', $docForm);
$route('GET', '/admin/dokumenty/(\d+)', $docForm);
$route('POST', '/admin/dokumenty/(\d+)', $docForm);
// Přepnutí viditelnosti jedním kliknutím v seznamu dokumentů (dokument jednotky zůstává jen pro ni).
$route('POST', '/admin/dokumenty/(\d+)/viditelnost', function (int $id) {
    require_admin();
    $d = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    $vis = post('visibility') === 'residents' ? 'residents' : 'public';
    if (!$d['unit_id']) {
        owners_only_ready();
        q('UPDATE documents SET visibility = ?, owners_only = 0 WHERE id = ?', [$vis, $id]);
        flash('„' . $d['title'] . '“ je teď ' . ($vis === 'public' ? 'veřejný – uvidí ho každý návštěvník webu.' : 'jen pro přihlášené obyvatele.'));
    }
    redirect('/admin/dokumenty' . (isset($_GET['kategorie']) ? '?kategorie=' . rawurlencode((string) $_GET['kategorie']) : ''));
});
// Hromadná změna viditelnosti vybraných dokumentů (dokumenty jednotek se nemění – patří jen své jednotce).
$route('POST', '/admin/dokumenty/viditelnost-hromadne', function () {
    require_admin();
    $vis = post('visibility') === 'residents' ? 'residents' : 'public';
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $n = 0;
    owners_only_ready();
    foreach (array_slice($ids, 0, 1000) as $id) {
        $n += q('UPDATE documents SET visibility = ?, owners_only = 0 WHERE id = ? AND unit_id IS NULL', [$vis, $id])->rowCount();
    }
    if ($n) {
        audit('Dokumenty: hromadná změna viditelnosti', $n . ' × ' . VISIBILITY[$vis]);
    }
    flash($n ? 'Viditelnost změněna u ' . $n . ' ' . ($n === 1 ? 'dokumentu' : 'dokumentů') . ': ' . mb_strtolower(VISIBILITY[$vis]) . '.' : 'Nevybrali jste žádný dokument.', $n ? 'ok' : 'error');
    redirect('/admin/dokumenty' . (isset($_GET['kategorie']) ? '?kategorie=' . rawurlencode((string) $_GET['kategorie']) : ''));
});
$route('POST', '/admin/dokumenty/(\d+)/smazat', function (int $id) {
    require_admin();
    delete_document($id);
    flash('Dokument byl smazán.');
    redirect('/admin/dokumenty');
});

// ---------- Kontakty ----------

$route('GET', '/admin/kontakty', function () {
    require_admin();
    // Výbor a kontrolní komise z účtů s funkcí (board_people zároveň převede párující se ruční kontakty výboru).
    render('admin/contacts', ['title' => 'Kontakty', 'people' => board_people(),
        'contacts' => all('SELECT * FROM contacts ORDER BY CASE grp WHEN \'vybor\' THEN 1 WHEN \'sprava\' THEN 2 ELSE 3 END, sort, id')]);
});
// Zveřejnění telefonu a e-mailu členů výboru na stránce Kontakty.
$route('POST', '/admin/kontakty/vybor', function () {
    require_admin();
    $n = board_contacts_save((array) ($_POST['b'] ?? []));
    audit('contacts_board', 'zveřejnění kontaktů výboru · ' . $n . ' lidí');
    flash('Kontakty výboru jsou uložené.');
    redirect('/admin/kontakty#vybor');
});
// Poznámka k ověření (např. jiná funkce v dřívějším ručním kontaktu) – správce potvrdí, že funkce v účtu platí.
$route('POST', '/admin/kontakty/overeno/(\d+)', function (int $uid) {
    require_admin();
    board_contacts_ready();
    q("UPDATE board_contacts SET review = '' WHERE user_id = ?", [$uid]);
    flash('Poznámka k ověření je odložená. Funkci můžete kdykoli změnit v Uživatelích.');
    redirect('/admin/kontakty#vybor');
});
// Pravidla havarijního servisu se upravují u havarijních kontaktů (dřív v Nastavení – 12/2026).
$route('POST', '/admin/kontakty/havarie', function () {
    require_admin();
    q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['emergency_note', mb_substr(post('emergency_note'), 0, 5000)]);
    audit('settings_saved', 'Pravidla havarijního servisu (Kontakty)');
    flash('Pravidla havarijního servisu jsou uložená.');
    redirect('/admin/kontakty#havarie');
});
$contactForm = function (int $id = 0) {
    require_admin();
    $c = $id ? (one('SELECT * FROM contacts WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'grp' => 'sprava', 'role' => '', 'name' => '', 'phone' => '', 'email' => '', 'note' => '', 'sort' => 100];
    $wasVybor = $id && $c['grp'] === 'vybor';
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        // Výbor se sestavuje z účtů s funkcí – ruční kontakt výboru jde jen ponechat (dřívější nepárovaný), ne nově založit.
        $grp = isset(CONTACT_GROUPS[post('grp')]) && (post('grp') !== 'vybor' || $wasVybor) ? post('grp') : 'sprava';
        $c = array_merge($c, [
            'grp' => $grp,
            'role' => post('role'), 'name' => post('name'), 'phone' => post('phone'),
            'email' => post('email'), 'note' => post('note'), 'sort' => (int) post('sort', '100'),
        ]);
        if ($c['name'] === '') {
            $errors[] = 'Vyplňte jméno nebo název.';
        }
        if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'E-mail nemá správný tvar.';
        }
        if (!$errors) {
            $args = [$c['grp'], $c['role'], $c['name'], $c['phone'], $c['email'], $c['note'], $c['sort']];
            $id ? q('UPDATE contacts SET grp = ?, role = ?, name = ?, phone = ?, email = ?, note = ?, sort = ? WHERE id = ?', [...$args, $id])
                : q('INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES (?,?,?,?,?,?,?)', $args);
            flash('Kontakt byl uložen.');
            redirect('/admin/kontakty');
        }
        http_response_code(422);
    }
    render('admin/contact_form', ['title' => $c['id'] ? 'Upravit kontakt' : 'Nový kontakt', 'c' => $c, 'errors' => $errors, 'wasVybor' => $wasVybor]);
};
$route('GET', '/admin/kontakty/novy', $contactForm);
$route('POST', '/admin/kontakty/novy', $contactForm);
$route('GET', '/admin/kontakty/(\d+)', $contactForm);
$route('POST', '/admin/kontakty/(\d+)', $contactForm);
$route('POST', '/admin/kontakty/(\d+)/smazat', function (int $id) {
    require_admin();
    q('DELETE FROM contacts WHERE id = ?', [$id]);
    flash('Kontakt byl smazán.');
    redirect('/admin/kontakty');
});

// ---------- Termíny ----------

$route('GET', '/admin/terminy', function () {
    require_admin();
    // Shromáždění mají vlastní sekci (app/ext/shromazdeni_lib.php); tady jsou běžné termíny.
    $assemblies = function_exists('assembly_count') ? assembly_count() : 0;
    render('admin/events', ['title' => 'Termíny', 'assemblies' => $assemblies,
        'events' => all('SELECT * FROM events' . (function_exists('assembly_count') ? " WHERE kind <> 'shromazdeni'" : '') . ' ORDER BY event_date DESC')]);
});
// Nová adresa odběru kalendáře domu: dosavadní přestane fungovat (bezpečnost 11/2026 – bývalí obyvatelé ji jinak mají napořád).
$route('POST', '/admin/terminy/novy-odkaz-kalendare', function () {
    require_admin();
    calendar_token(true);
    audit('calendar_token', 'nová adresa odběru kalendáře domu');
    flash('Adresa pro odběr kalendáře je nová. Dosavadní odběry přestaly fungovat – obyvatelé si kalendář přidají znovu na stránce Termíny.');
    redirect('/admin/terminy');
});
$eventForm = function (int $id = 0) {
    require_admin();
    function_exists('assembly_ready') && assembly_ready();   // sloupec events.kind (shromáždění / běžný termín)
    // Nové shromáždění přichází ze sekce Shromáždění (?druh=shromazdeni) nebo z autopilota; v Termínech vzniká běžný termín.
    $newAssembly = ($_GET['druh'] ?? '') === 'shromazdeni' || isset($_GET['autopilot']);
    $ev = $id ? (one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'title' => $newAssembly ? 'Shromáždění vlastníků SVJ' : '', 'event_date' => '', 'event_time' => '', 'place' => '', 'note' => '', 'rsvp' => $newAssembly ? 1 : 0, 'program' => '', 'kind' => $newAssembly ? 'shromazdeni' : ''];
    if (!$id && isset($_GET['autopilot'])) {   // „Svolat shromáždění“ z autopilota (app/ext/autopilot_lib.php): datum a program jen jako návrh
        $ev['event_date'] = valid_date((string) ($_GET['datum'] ?? '')) ? (string) $_GET['datum'] : '';
        $ev['program'] = mb_substr(trim((string) ($_GET['program'] ?? '')), 0, 4000);
    }
    $evDocs = $id ? array_map('intval', array_column(all('SELECT document_id FROM event_documents WHERE event_id = ?', [$id]), 'document_id')) : [];
    $errors = [];
    $wasKind = (string) ($ev['kind'] ?? '');
    if ($GLOBALS['METHOD'] === 'POST') {
        // Program shromáždění se upravuje po bodech (/admin/shromazdeni/{id}/program) – bez pole ve formuláři zůstává.
        $ev = array_merge($ev, ['title' => post('title'), 'event_date' => post('event_date'), 'event_time' => post('event_time'), 'place' => post('place'), 'note' => post('note'), 'rsvp' => isset($_POST['rsvp']) ? 1 : 0,
            'program' => isset($_POST['program']) ? mb_substr(post('program'), 0, 4000) : (string) $ev['program'], 'kind' => isset($_POST['assembly']) ? 'shromazdeni' : '']);
        $evDocs = array_map('intval', (array) ($_POST['documents'] ?? []));
        if ($ev['title'] === '') {
            $errors[] = 'Vyplňte název.';
        }
        if (!valid_date($ev['event_date'])) {
            $errors[] = 'Zadejte platné datum.';
        }
        if ($ev['event_time'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ev['event_time'])) {
            $errors[] = 'Čas zadejte ve tvaru HH:MM, nebo pole nechte prázdné.';
        }
        // Limit edice „Shromáždění a hlasování ročně“ (app/plan_lib.php, plan_used_meetings): hlídá se u nového shromáždění.
        if ($ev['kind'] === 'shromazdeni' && (!$id || ($wasKind ?? '') !== 'shromazdeni') && ($limitError = plan_limit_error('polls'))) {
            $errors[] = $limitError;
        }
        $errors = [...$errors, ...(function_exists('hybrid_event_check') ? hybrid_event_check($_POST, (int) $id) : [])];   // modul H: forma shromáždění (a kredit na ni)
        if (!$errors) {
            $args = [$ev['title'], $ev['event_date'], $ev['event_time'], $ev['place'], $ev['note'], $ev['rsvp'], $ev['program']];
            if ($id) {
                q('UPDATE events SET title = ?, event_date = ?, event_time = ?, place = ?, note = ?, rsvp = ?, program = ? WHERE id = ?', [...$args, $id]);
            } else {
                q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program) VALUES (?,?,?,?,?,?,?)', $args);
                $id = (int) db()->lastInsertId();
            }
            q('DELETE FROM event_documents WHERE event_id = ?', [$id]);
            foreach (array_unique($evDocs) as $docId) {
                if (val('SELECT 1 FROM documents WHERE id = ? AND unit_id IS NULL', [$docId])) {
                    q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [$id, $docId]);
                }
            }
            function_exists('hybrid_event_store') && hybrid_event_store($id, $_POST, (int) user()['id']);
            aif_tr_queue('event', $id);   // AI blok F: strojový překlad
            if (function_exists('assembly_set_kind')) {
                assembly_set_kind($id, $ev['kind'] === 'shromazdeni');
                if ($ev['kind'] === 'shromazdeni') {
                    flash('Shromáždění je uložené. Pokračujte podle kroků níže.');
                    redirect('/admin/shromazdeni/' . $id);
                }
            }
            flash('Termín byl uložen.');
            redirect('/admin/terminy');
        }
        http_response_code(422);
    }
    $isAssembly = ($ev['kind'] ?? '') === 'shromazdeni';
    render('admin/event_form', ['title' => $isAssembly ? ($ev['id'] ? 'Upravit shromáždění' : 'Svolat shromáždění') : ($ev['id'] ? 'Upravit termín' : 'Nový termín'), 'ev' => $ev, 'isAssembly' => $isAssembly, 'errors' => $errors, 'evDocs' => $evDocs,
        'documents' => all('SELECT id, title, category, doc_date FROM documents WHERE unit_id IS NULL ORDER BY created_at DESC, id DESC')]);
};
$route('GET', '/admin/terminy/novy', $eventForm);
$route('POST', '/admin/terminy/novy', $eventForm);
$route('GET', '/admin/terminy/(\d+)', $eventForm);
$route('POST', '/admin/terminy/(\d+)', $eventForm);
$route('POST', '/admin/terminy/(\d+)/smazat', function (int $id) {
    require_admin();
    q('DELETE FROM events WHERE id = ?', [$id]);
    flash('Termín byl smazán.');
    redirect('/admin/terminy');
});

// ---------- Uživatelé ----------

$route('GET', '/admin/uzivatele', function () {
    require_admin();
    render('admin/users', ['title' => 'Uživatelé', 'users' => all('SELECT u.*, ' . units_sql('u') . " unit_names, i.name inviter_name FROM users u LEFT JOIN users i ON i.id = u.invited_by ORDER BY u.active DESC, u.role = 'admin' DESC, unit_names IS NULL, unit_names, u.name")]);
});
$userForm = function (int $id = 0) {
    $me = require_admin();
    $u = $id ? (one('SELECT * FROM users WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'name' => '', 'email' => '', 'role' => 'resident', 'kind' => 'owner', 'email_notify' => 1, 'phone' => '', 'active' => 1, 'position' => ''];
    $unitIds = $id ? user_unit_ids($id) : [];
    // „Kdo to je“ (12/2026): jedna volba místo role, vztahu k domu a funkce. Přístup do administrace se u stávajícího
    // účtu předvyplní tak, jak je – změnou volby se tedy oprávnění samo nerozšíří; u nového účtu se dopočítá z volby.
    $who = user_who($u, (bool) $unitIds);
    $access = $id ? (string) $u['role'] : '';
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $who = isset(WHO[post('who')]) ? post('who') : 'owner';
        $access = isset(ACCESS[post('access')]) ? post('access') : '';
        $fields = user_who_fields($who, $access, post('position'), $id ? $u : []);
        $u = array_merge($u, $fields, [
            'name' => post('name'), 'email' => post('email'),
            'phone' => post('phone'), 'active' => isset($_POST['active']) ? 1 : 0,
            'email_notify' => isset($_POST['email_notify']) ? 1 : 0,
        ]);
        // Správce webu bez bytu nemá jednotku; ostatní volby jednotky z formuláře (výbor a komise zaškrtávátkem „Vlastní byt v domě“).
        $unitIds = $who === 'admin' ? [] : array_map('intval', (array) ($_POST['units'] ?? []));
        if ($u['name'] === '') {
            $errors[] = 'Vyplňte jméno.';
        }
        if (($ph = phone_clean((string) $u['phone'])) === null) {
            $errors[] = PHONE_ERROR;
        } else {
            $u['phone'] = $ph;
        }
        if (!filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Zadejte platný e-mail – slouží jako přihlašovací jméno.';
        } elseif (val('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$u['email'], $id])) {
            $errors[] = 'Účet s tímto e-mailem už existuje.';
        }
        if (!$id && ($limitError = plan_limit_error('users'))) {
            $errors[] = $limitError;
        }
        if ($u['role'] === 'admin' && $u['active'] && !($id && val("SELECT 1 FROM users WHERE id = ? AND role = 'admin' AND active = 1", [$id])) && ($limitError = plan_limit_error('admins'))) {
            $errors[] = $limitError . ($who !== 'admin' ? ' Člena výboru můžete uložit i bez správy webu: Další možnosti → Přístup do administrace.' : '');
        }
        if ($id === (int) $me['id'] && ($u['role'] !== 'admin' || !$u['active'])) {
            $errors[] = 'Sami sobě nemůžete odebrat práva správce ani účet vypnout.';
        }
        if ($u['kind'] === 'tenant' && $u['active'] && ($tenantError = tenant_units_error(array_values(array_unique($unitIds)), $id))) {
            $errors[] = $tenantError;
        }
        if ($ownerError = owner_change_error($id, $u['kind'] === 'owner' && $u['active'] ? $unitIds : [])) {
            $errors[] = $ownerError;
        }
        if (!$errors) {
            $args = [$u['name'], $u['email'], $u['role'], $u['phone'], $u['active'], $u['kind'], $u['email_notify'], $u['position']];
            if ($id) {
                q('UPDATE users SET name = ?, email = ?, role = ?, phone = ?, active = ?, kind = ?, email_notify = ?, position = ? WHERE id = ?', [...$args, $id]);
                $userId = $id;
                flash('Uživatel byl uložen.');
            } else {
                // Web hesla negeneruje: uživatel dostane e-mail a heslo si zvolí sám (tím potvrdí i svůj e-mail).
                [$userId, $how, $data] = user_create_new($args);
                if ($how === 'invite') {
                    flash('Uživatel je uložený. Na ' . $u['email'] . ' jsme mu poslali e-mail s odkazem, kde si zvolí heslo (platí ' . setting_int('invite_days', 14, 1, 90) . ' dní). Nic dalšího mu předávat nemusíte.');
                } else {
                    $_SESSION['admin_invite_link'] = ['name' => $u['name'], 'link' => $data];
                }
            }
            q('DELETE FROM user_units WHERE user_id = ?', [$userId]);
            foreach (array_unique($unitIds) as $unitId) {
                if (val('SELECT 1 FROM units WHERE id = ?', [$unitId])) {
                    q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$userId, $unitId]);
                }
            }
            redirect('/admin/uzivatele');
        }
        http_response_code(422);
    }
    render('admin/user_form', ['title' => $u['id'] ? 'Upravit uživatele' : 'Nový uživatel', 'u' => $u, 'errors' => $errors, 'units' => all_units(), 'unitIds' => $unitIds,
        'who' => $who, 'access' => $access]);
};
$route('GET', '/admin/uzivatele/novy', $userForm);
$route('POST', '/admin/uzivatele/novy', $userForm);
$route('GET', '/admin/uzivatele/(\d+)', $userForm);
$route('POST', '/admin/uzivatele/(\d+)', $userForm);
$route('POST', '/admin/uzivatele/(\d+)/heslo', function (int $id) {
    require_admin();
    $u = one('SELECT * FROM users WHERE id = ?', [$id]) ?? not_found();
    // Web hesla negeneruje: uživatel dostane odkaz a nové heslo si zvolí sám; dosavadní heslo platí, dokud ho nezmění.
    audit('password_reset', $u['email']);
    send_password_reset($u)
        ? flash('Na ' . $u['email'] . ' jsme poslali odkaz na nastavení nového hesla. Dosavadní heslo platí, dokud si nové nezvolí.')
        : flash('E-mail s odkazem se nepodařilo odeslat. Zkontrolujte adresu odesílatele v Nastavení.', 'error');
    redirect('/admin/uzivatele');
});
$route('POST', '/admin/uzivatele/(\d+)/smazat', function (int $id) {
    $me = require_admin();
    if ($id === (int) $me['id']) {
        flash('Vlastní účet smazat nelze.', 'error');
    } elseif ($ownerError = owner_change_error($id, [])) {
        flash($ownerError, 'error');
    } else {
        q('DELETE FROM users WHERE id = ?', [$id]);
        flash('Uživatel byl smazán.');
    }
    redirect('/admin/uzivatele');
});

// ---------- Závady ----------

$route('GET', '/admin/zavady', function () {
    $me = require_admin();
    ticket_ready();
    $filter = in_array($_GET['f'] ?? '', ['moje', 'po-terminu', 'vse'], true) ? $_GET['f'] : 'otevrene';
    $where = match ($filter) {
        'moje' => "t.status <> 'done' AND t.assignee_id = " . (int) $me['id'],
        'po-terminu' => "t.status <> 'done' AND t.due_date <> '' AND t.due_date < " . db()->quote(date('Y-m-d')),
        'vse' => '1 = 1',
        default => "t.status <> 'done'",
    };
    $tickets = all("SELECT t.*, u.name author_name, " . units_sql('u') . " author_units, u.phone author_phone, u.email author_email, a.name assignee_name
        FROM tickets t LEFT JOIN users u ON u.id = t.user_id LEFT JOIN users a ON a.id = t.assignee_id WHERE $where
        ORDER BY t.status = 'done', CASE WHEN t.due_date = '' THEN 1 ELSE 0 END, t.due_date, t.id DESC");
    if (function_exists('havarie_sort')) {
        $tickets = havarie_sort($tickets);   // naléhavá (havárie) nahoru – app/ext/havarie_lib.php
    }
    $counts = [
        'otevrene' => (int) val("SELECT COUNT(*) FROM tickets WHERE status <> 'done'"),
        'moje' => (int) val("SELECT COUNT(*) FROM tickets WHERE status <> 'done' AND assignee_id = ?", [$me['id']]),
        'po-terminu' => (int) val("SELECT COUNT(*) FROM tickets WHERE status <> 'done' AND due_date <> '' AND due_date < ?", [date('Y-m-d')]),
        'vse' => (int) val('SELECT COUNT(*) FROM tickets'),
    ];
    render('admin/tickets', ['title' => 'Závady a požadavky', 'suppliers' => all('SELECT * FROM suppliers ORDER BY field, name'), 'files' => ticket_files(array_column($tickets, 'id')),
        'tickets' => $tickets, 'log' => ticket_log(array_column($tickets, 'id')), 'admins' => ticket_admins(), 'filter' => $filter, 'counts' => $counts]);
});
$route('POST', '/admin/zavady/(\d+)', function (int $id) {
    require_admin();
    ticket_ready();
    $t = one('SELECT * FROM tickets WHERE id = ?', [$id]) ?? not_found();
    $status = isset(TICKET_STATUS[post('status')]) ? post('status') : 'new';
    // Správce může opravit i text hlášení; prázdná pole nechávají původní znění.
    $subject = post('subject') !== '' ? mb_substr(post('subject'), 0, 150) : $t['subject'];
    $body = post('body') !== '' ? mb_substr(post('body'), 0, 5000) : $t['body'];
    $location = isset($_POST['location']) ? mb_substr(post('location'), 0, 150) : $t['location'];
    $supplier = ctype_digit(post('supplier_id')) && val('SELECT 1 FROM suppliers WHERE id = ?', [post('supplier_id')]) ? (int) post('supplier_id') : null;
    $assignee = ctype_digit(post('assignee_id')) && val("SELECT 1 FROM users WHERE id = ? AND role = 'admin'", [post('assignee_id')]) ? (int) post('assignee_id') : 0;
    $due = valid_date(post('due_date')) ? post('due_date') : '';
    $message = trim(post('message'));
    q("UPDATE tickets SET status = ?, subject = ?, location = ?, body = ?, supplier_id = ?, assignee_id = ?, due_date = ?, updated_at = datetime('now','localtime') WHERE id = ?",
        [$status, $subject, $location, $body, $supplier, $assignee, $due, $id]);
    if ($subject !== $t['subject'] || $body !== $t['body'] || $location !== $t['location']) {
        ticket_log_add($id, 'edit', 'Upraven text hlášení.');
    }
    if ((int) $t['assignee_id'] !== $assignee) {
        $name = $assignee ? (string) val('SELECT name FROM users WHERE id = ?', [$assignee]) : '';
        ticket_log_add($id, 'assign', $assignee ? $name : 'bez řešitele');
        $me = user();
        if ($assignee && $assignee !== (int) $me['id'] && ($a = one('SELECT * FROM users WHERE id = ?', [$assignee])) && filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            send_mail($a['email'], 'Přiděleno Vám: ' . $subject . ' – ' . site('name'), "Dobrý den,\n\n" . $me['name'] . ' Vám přidělil(a) hlášení „' . $subject . '“' . ($due !== '' ? ' s termínem ' . cz_date($due) : '') . ".\n\nVyřídit: " . absolute_url('/admin/zavady#z' . $id));
        }
    }
    if ((string) $t['due_date'] !== $due) {
        ticket_log_add($id, 'due', $due !== '' ? cz_date($due) : 'bez termínu');
    }
    if ((int) $t['supplier_id'] !== (int) $supplier) {
        ticket_log_add($id, 'supplier', $supplier ? (string) val('SELECT name FROM suppliers WHERE id = ?', [$supplier]) : 'bez dodavatele');
    }
    $old = $t['status'];
    $t = one('SELECT * FROM tickets WHERE id = ?', [$id]);
    ticket_status_changed($t, $old, $message === '');   // se zprávou obyvatele upozorní zpráva
    if ($message !== '') {
        ticket_admin_reply($t, null, $message);
    }
    redirect(ticket_saved_redirect($status, post('f'), $id));
});
// Tlačítko „Vyřešeno“ na kartě závady: jedním klikem, bez vyplňování formuláře.
$route('POST', '/admin/zavady/(\d+)/vyreseno', function (int $id) {
    require_admin();
    ticket_ready();
    one('SELECT id FROM tickets WHERE id = ?', [$id]) ?? not_found();
    ticket_resolve($id);
    redirect(ticket_saved_redirect('done', post('f'), $id));
});
$route('POST', '/admin/zavady/(\d+)/smazat', function (int $id) {
    require_admin();
    foreach (all('SELECT filename FROM ticket_files WHERE ticket_id = ?', [$id]) as $tf) {
        @unlink(UPLOAD_DIR . '/' . basename($tf['filename']));
    }
    q('DELETE FROM tickets WHERE id = ?', [$id]);
    flash('Hlášení bylo smazáno.');
    redirect('/admin/zavady');
});

// ---------- Nastavení ----------

const SETTING_KEYS = ['site_name', 'site_title', 'site_accent', 'site_tagline', 'site_full', 'site_unit_prefix', 'site_entrances', 'site_look', 'site_style', 'site_lang', 'site_url', 'intro', 'address', 'ico', 'account', 'forum_note', 'webmaster_email', 'powered_hide', 'mail_from', 'mail_from_name', 'mail_reply_to',
    'mail_tracking', 'invite_enabled', 'invite_by_tenants', 'invite_kind', 'invite_max', 'invite_days', 'quorum_percent', 'privacy_text', 'site_glass', 'site_festive', 'meeting_negative', 'meeting_negative_ref'];
const BOOL_SETTINGS = ['powered_hide', 'mail_tracking', 'invite_enabled', 'invite_by_tenants', 'site_glass', 'site_festive', 'meeting_negative'];
// ---------- Uvolnění místa: promazání starých příloh závad, zpráv a rozeslaných e-mailů ----------

/** Co jde promazat a kolik toho je: druh => [název, popis, počet, bajtů]. Starší než $months měsíců. */
function cleanup_candidates(int $months): array
{
    $before = date('Y-m-d H:i:s', strtotime('-' . $months . ' months'));
    $size = function (array $files): int {
        $sum = 0;
        foreach ($files as $f) {
            $sum += is_file(UPLOAD_DIR . '/' . $f) ? (int) filesize(UPLOAD_DIR . '/' . $f) : 0;
        }
        return $sum;
    };
    $ticketFiles = array_column(all("SELECT f.filename FROM ticket_files f JOIN tickets t ON t.id = f.ticket_id WHERE t.status = 'done' AND t.created_at < ?", [$before]), 'filename');
    return [
        'prilohy' => ['Přílohy vyřešených závad', 'Fotografie a soubory u závad a požadavků, které jsou vyřešené. Samotné hlášení i odpověď výboru zůstanou.', count($ticketFiles), $size($ticketFiles)],
        'zpravy' => ['Zprávy mezi sousedy', 'Soukromé zprávy mezi účty na webu. Smažou se oběma stranám.', (int) val('SELECT COUNT(*) FROM messages WHERE created_at < ?', [$before]), 0],
        'emaily' => ['Záznamy rozeslaných e-mailů', 'Texty hromadných e-mailů a přehled, kdo je otevřel. Do schránek vlastníků se nezasahuje.', (int) val('SELECT COUNT(*) FROM mailings WHERE sent_at < ?', [$before]), 0],
    ];
}
$route('GET', '/admin/uvolnit-misto', function () {
    require_admin();
    $months = (int) ($_GET['mesice'] ?? 24);
    $months = in_array($months, [6, 12, 24, 36], true) ? $months : 24;
    $big = all('SELECT id, title, original_name, size, doc_date FROM documents WHERE filename IS NOT NULL ORDER BY size DESC LIMIT 10');
    render('admin/cleanup', ['title' => 'Uvolnit místo', 'months' => $months, 'items' => cleanup_candidates($months), 'big' => $big,
        'used' => plan_managed() ? plan_used('storage') : null, 'limit' => plan_managed() ? plan_limit('storage') : 0]);
});
$route('POST', '/admin/uvolnit-misto', function () {
    require_admin();
    $months = in_array((int) post('mesice'), [6, 12, 24, 36], true) ? (int) post('mesice') : 24;
    $kind = post('co');
    $before = date('Y-m-d H:i:s', strtotime('-' . $months . ' months'));
    if (!isset($_POST['potvrdit'])) {
        flash('Potvrďte prosím, že chcete vybrané záznamy nenávratně smazat.', 'error');
        redirect('/admin/uvolnit-misto?mesice=' . $months);
    }
    $n = 0;
    $freed = 0;
    if ($kind === 'prilohy') {
        foreach (all("SELECT f.id, f.filename FROM ticket_files f JOIN tickets t ON t.id = f.ticket_id WHERE t.status = 'done' AND t.created_at < ?", [$before]) as $f) {
            $path = UPLOAD_DIR . '/' . basename((string) $f['filename']);
            if (is_file($path)) {
                $freed += (int) filesize($path);
                @unlink($path);
            }
            q('DELETE FROM ticket_files WHERE id = ?', [$f['id']]);
            $n++;
        }
    } elseif ($kind === 'zpravy') {
        $n = (int) val('SELECT COUNT(*) FROM messages WHERE created_at < ?', [$before]);
        q('DELETE FROM messages WHERE created_at < ?', [$before]);
    } elseif ($kind === 'emaily') {
        $ids = array_map('intval', array_column(all('SELECT id FROM mailings WHERE sent_at < ?', [$before]), 'id'));
        if ($ids) {
            q('DELETE FROM mailing_recipients WHERE mailing_id IN (' . implode(',', $ids) . ')');
            q('DELETE FROM mailings WHERE id IN (' . implode(',', $ids) . ')');
        }
        $n = count($ids);
    } else {
        redirect('/admin/uvolnit-misto');
    }
    audit('cleanup', ['prilohy' => 'přílohy vyřešených závad', 'zpravy' => 'zprávy mezi sousedy', 'emaily' => 'záznamy rozeslaných e-mailů'][$kind] . ' starší než ' . $months . ' měsíců · smazáno ' . $n . ($freed ? ' · uvolněno ' . round($freed / 1048576, 1) . ' MB' : ''));
    flash('Smazáno: ' . $n . ($freed ? '. Uvolněno ' . str_replace('.', ',', (string) round($freed / 1048576, 1)) . ' MB.' : '.'));
    redirect('/admin/uvolnit-misto?mesice=' . $months);
});

$route('GET', '/admin/nastaveni', function () {
    require_admin();
    render('admin/settings', ['title' => 'Nastavení webu']);
});
$route('POST', '/admin/nastaveni', function () {
    require_admin();
    $back = settings_return_path(post('sekce'));   // zpět k části, jejíž tlačítko Uložit správce stiskl (i po chybě)
    if (post('site_url') !== '' && !preg_match('~^https?://[A-Za-z0-9.\-]+(:\d+)?(/[^\s]*)?$~', post('site_url'))) {
        flash('Adresa webu musí začínat https:// (např. https://www.vase-svj.cz). Nastavení nebylo uloženo.', 'error');
        redirect($back);
    }
    if (post('mail_from') !== '' && !filter_var(post('mail_from'), FILTER_VALIDATE_EMAIL)) {
        flash('Adresa odesílatele e-mailů nemá správný tvar. Nastavení nebylo uloženo.', 'error');
        redirect($back);
    }
    if (post('mail_reply_to') !== '' && !filter_var(post('mail_reply_to'), FILTER_VALIDATE_EMAIL)) {
        flash('Adresa pro odpovědi na e-maily nemá správný tvar. Nastavení nebylo uloženo.', 'error');
        redirect($back);
    }
    if (post('site_name') === '' || post('site_title') === '') {
        flash('Název společenství a krátký název na web nesmí být prázdné. Nastavení nebylo uloženo.', 'error');
        redirect($back);
    }
    $save = fn(string $k, string $v) => q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $v]);
    // Logo: obrázek PNG nebo JPG; staré se při výměně smaže.
    if (plan_managed() && !plan_has('sablony')) {
        // Edice Zdarma: bez vlastního loga (případné dřívější logo zůstává uložené a vrátí se s edicí Standard).
    } elseif (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $ext = strtolower(pathinfo((string) $_FILES['logo']['name'], PATHINFO_EXTENSION));
        $up = in_array($ext, ['png', 'jpg', 'jpeg'], true) && (int) $_FILES['logo']['size'] <= 1048576 ? store_upload($_FILES['logo']) : 'Logo musí být obrázek PNG nebo JPG do 1 MB.';
        if (is_string($up)) {
            flash($up . ' Nastavení nebylo uloženo.', 'error');
            redirect($back);
        }
        if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', setting('logo'))) {
            @unlink(UPLOAD_DIR . '/' . setting('logo'));
        }
        $save('logo', $up[0]);
    } elseif (isset($_POST['logo_remove']) && preg_match('/^[a-f0-9]{32}\.[a-z]+$/', setting('logo'))) {
        @unlink(UPLOAD_DIR . '/' . setting('logo'));
        $save('logo', '');
    }
    foreach (SETTING_KEYS as $k) {
        $v = in_array($k, BOOL_SETTINGS, true) ? (isset($_POST[$k]) ? '1' : '0') : post($k);
        if ($k === 'site_style' && !isset(STYLES[$v])) {
            $v = 'klasik';
        }
        if ($k === 'site_look' && !isset(LOOKS[$v])) {
            $v = 'les';
        }
        // Prémiovou šablonu a barvu jde uložit jen v Premium nebo při běžící zkoušce – dřív šla „vybrat do zásoby“
        // a správce nevěděl, že web vypadá jinak, než zvolil (11/2026).
        if (plan_managed() && !plan_has('vzhledy-plus') && (($k === 'site_style' && in_array($v, PREMIUM_STYLES, true)) || ($k === 'site_look' && in_array($v, PREMIUM_LOOKS, true)))) {
            $v = $k === 'site_style' ? site_style_used() : site_look_used();
        }
        if ($k === 'quorum_percent') {
            $v = (string) max(50, min(99, (int) $v));   // stanovy hranici smí zvýšit, ne snížit (§ 1206 odst. 2 OZ)
        }
        if ($k === 'meeting_negative_ref') {
            $v = mb_substr(trim($v), 0, 200);
        }
        if ($k === 'meeting_negative' && $v === '1' && trim(post('meeting_negative_ref')) === '') {
            $v = '0';   // negativní hlasování jen s odkazem na článek stanov
            flash('Negativní hlasování („kdo se nepřihlásí, je pro“) jsme nezapnuli – doplňte článek stanov, který ho připouští.', 'error');
        }
        if ($k === 'site_lang' && !isset(LANGS[$v])) {
            $v = 'cs';
        }
        $save($k, $v);
    }
    if (ai_configured()) {   // volba se ukládá jen tam, kde je pomocník na serveru k dispozici – jinak by se omylem vypnul
        foreach (['ai_enabled', 'ai_residents', 'ai_house_context', 'ai_assistant_data', 'ai_docread'] as $aiKey) {
            $save($aiKey, isset($_POST[$aiKey]) ? '1' : '0');
        }
        if (plan_has('jazyky')) {
            $save('ai_translate', isset($_POST['ai_translate']) ? '1' : '0');
        }
        if (platform_enabled() && ctype_digit(post('ai_resident_cap'))) {
            $save('ai_resident_cap', (string) min(100000, (int) post('ai_resident_cap')));
        }
        if (platform_enabled() && isset(AI_MODELS[post('ai_model')]) && post('ai_model') !== setting('ai_model')) {
            $save('ai_model', post('ai_model'));   // model AI pro tento dům – podle něj se účtuje kredit
            audit('settings_saved', 'Model AI: ' . AI_MODELS[post('ai_model')][0]);
        }
    }
    // Menu: zaškrtnuté části se zobrazují, ostatní se schovají.
    $shown = (array) ($_POST['features'] ?? []);
    $save('hidden_features', implode(',', array_values(array_diff(array_keys(FEATURES), $shown))));
    ext_menu_save(array_map('strval', (array) ($_POST['ext_menu'] ?? [])));   // části z modulů (např. Inzeráty)
    setting('__reset');
    aif_tr_queue('intro', 0);   // AI blok F: úvodní text se přeloží, jen když se změnil
    flash('Nastavení bylo uloženo.');
    // Tlačítko Uložit u sekce: stránka se po uložení vrátí k ní (viz settings.php).
    if (preg_match('/^[a-z]{2,20}$/', post('sekce'))) {
        $_SESSION['settings_saved'] = post('sekce');
    }
    redirect($back);
});

// ---------- Zprávy e-mailem ----------

$route('GET', '/admin/zpravy', function () {
    require_admin();
    render('admin/mailings', ['title' => 'E-maily', 'mailings' => all('SELECT m.*, u.name author_name FROM mailings m LEFT JOIN users u ON u.id = m.sent_by ORDER BY m.id DESC')]);
});

$mailForm = function () {
    $admin = require_admin();
    $m = ['subject' => '', 'body' => '', 'audience' => 'owners', 'scope' => '', 'run_at' => ''];
    $errors = [];
    $notice = null;
    // Pozvánka otevřená ze shromáždění (?termin=…): jednotky bez e-mailu a návrat na svolání po odeslání (app/ext/shromazdeni_lib.php).
    $invite = function_exists('assembly_mail_context') ? assembly_mail_context((int) ($_GET['termin'] ?? post('termin'))) : null;
    if ($GLOBALS['METHOD'] === 'POST') {
        // Komu a které části domu (skupiny příjemců: app/ext/komunikace_lib.php).
        [$who, $where] = rcpt_normalize(post('audience'), post('scope'));
        $m = ['subject' => post('subject'), 'body' => post('body'), 'audience' => $who, 'scope' => $where, 'run_at' => post('run_at')];
        if ($m['subject'] === '' || mb_strlen($m['subject']) > 150) {
            $errors[] = 'Vyplňte předmět (nejvýše 150 znaků).';
        }
        if ($m['body'] === '') {
            $errors[] = 'Vyplňte text zprávy.';
        }
        if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Nejdřív v Nastavení vyplňte adresu odesílatele e-mailů.';
        }
        [$text, $html] = build_mail($m['body'], null);
        if (!$errors && post('action') !== 'test' && ($limitError = plan_limit_error('mails', count(rcpt_users($who, $where))))) {
            $errors[] = $limitError;
        }
        // Naplánované odeslání (app/ext/planovani_lib.php): zpráva čeká a odejde ve zvolený čas.
        if (!$errors && post('action') === 'schedule') {
            $at = sched_parse_time(post('run_at'));
            if (!sched_on()) {
                $errors[] = 'Naplánované odeslání je v edici Standard.';
            } elseif ($err = sched_time_error($at)) {
                $errors[] = $err;
            } elseif (!hash_equals((string) ($_SESSION['mail_nonce'] ?? ''), post('nonce')) || post('nonce') === '') {
                $errors[] = 'Formulář už byl jednou odeslán. Zkontrolujte naplánované zprávy, než ho odešlete znovu.';
            } else {
                unset($_SESSION['mail_nonce']);
                $sid = sched_add('mailing', $at, ['subject' => $m['subject'], 'body' => $m['body'], 'audience' => $who, 'scope' => $where], $m['subject'], (int) $admin['id']);
                audit('Naplánovaná zpráva e-mailem', $m['subject'] . ' · ' . cz_datetime($at) . ' · ' . rcpt_label($who, $where));
                flash('Zpráva je naplánovaná na ' . cz_datetime($at) . ' (' . rcpt_label($who, $where) . '). Do té doby ji můžete upravit nebo zrušit.');
                redirect('/admin/naplanovano#p' . $sid);
            }
        }
        $testTo = filter_var(post('test_to'), FILTER_VALIDATE_EMAIL) ? post('test_to') : $admin['email'];
        if (!$errors && post('action') === 'test') {
            $route = mail_route();
            if (in_array($route, ['staging-off', 'local'], true)) {
                send_mail($testTo, '[Zkouška] ' . $m['subject'], $text, $html);
                $errors[] = 'Zkušební zpráva se skutečně neodeslala. ' . mail_route_note();
            } elseif (send_mail($testTo, '[Zkouška] ' . $m['subject'], $text, $html)) {
                $notice = ($route === 'smtp' ? 'SMTP server převzal zkušební zprávu pro ' : 'Zkušební zpráva byla předána k odeslání na ') . $testTo . '. Zkontrolujte, že dorazila a nespadla do spamu.' . (mail_route_note() !== '' ? ' ' . mail_route_note() : '');
            } else {
                $errors[] = 'Zkušební zprávu se nepodařilo odeslat. ' . ($GLOBALS['MAIL_ERROR'] ?? 'Server nejspíš nemá povolené odesílání e-mailů – ověřte to u poskytovatele hostingu.');
            }
        } elseif (!$errors) {
            // Jednorázový klíč brání dvojímu odeslání při opakovaném kliknutí nebo obnovení stránky.
            if (!hash_equals((string) ($_SESSION['mail_nonce'] ?? ''), post('nonce')) || post('nonce') === '') {
                $errors[] = 'Formulář už byl jednou odeslán. Zkontrolujte historii zpráv, než ho odešlete znovu.';
            } else {
                unset($_SESSION['mail_nonce']);
                @set_time_limit(600);
                // Odeslání a zápis do historie (app/ext/komunikace_lib.php – stejně odchází i naplánovaná zpráva).
                ['id' => $mailingId, 'sent' => $sent, 'failed' => $failed] = mailing_deliver($m, (int) $admin['id']);
                $fake = in_array(mail_route(), ['staging-off', 'local'], true);
                flash(($fake ? "Zpráva se skutečně nikomu nedoručila ($sent příjemců). " . mail_route_note() : "Zpráva byla předána k odeslání $sent příjemcům." . mailq_note()) . ($failed ? ' Nepodařilo se: ' . count($failed) . ' – viz historie.' : ''), $failed || $fake ? 'info' : 'ok');
                redirect(mailing_after_send_path($mailingId, $invite));
            }
        }
        if ($errors) {
            http_response_code(422);
        }
    } elseif (isset($_GET['spusteni'])) {
        // Spuštění webu: oznámení sousedům s adresou webu – text si výbor upraví.
        $m['audience'] = 'all';
        $m['subject'] = 'Náš dům má nový web: ' . preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/'));
        $m['body'] = "Dobrý den,\n\nnáš dům má nový web " . rtrim(absolute_url('/'), '/') . ". Najdete na něm aktuality, dokumenty (stanovy, domovní řád, zápisy), kontakty a havarijní čísla"
            . " a můžete na něm nahlásit závadu.\n\nKdo dostal pozvánku e-mailem, přihlásí se e-mailem a heslem, které si v pozvánce zvolil."
            . (join_link() !== '' ? "\n\nKdo účet ještě nemá, zaregistruje se sám na této adrese – vybere svůj byt a my jen ověříme, že k domu patří:\n" . join_link()
                : ' Kdo pozvánku nemá, napište nám.') . "\n\nVýbor " . site('name');
    } elseif (($eid = (int) ($_GET['termin'] ?? 0)) && ($evp = one('SELECT * FROM events WHERE id = ?', [$eid]))) {
        $m['subject'] = $evp['title'] . ' ' . cz_date($evp['event_date']);
        $evUrl = absolute_url(function_exists('assembly_event_path') ? assembly_event_path($eid) : '/terminy/' . $eid);   // shromáždění má vlastní stránku
        // Úvod a závěr si výbor může upravit (app/ext/textyemailu_lib.php); údaje termínu a odkaz jsou povinné.
        $m['body'] = mail_tpl_text('pozvanka-shromazdeni', ['nazev' => $evp['title'], 'datum' => cz_date($evp['event_date'])], $evp['title'] . ' se koná **' . cz_date($evp['event_date'], true) . ($evp['event_time'] ? ' v ' . $evp['event_time'] : '') . '**'
            . ($evp['place'] ? ', ' . $evp['place'] : '') . '.' . ($evp['note'] ? ' ' . $evp['note'] : '')
            // Shromáždění: pozvánka obsahuje program po bodech včetně návrhů usnesení (app/ext/shromazdeni_lib.php).
            . (function_exists('assembly_is') && assembly_is($evp) && ($pts = assembly_points($eid)) ? "\n\nProgram:\n" . assembly_points_text($pts) : '')
            . ($evp['rsvp'] ? "\n\nDejte nám prosím vědět, zda přijdete – stačí jedno kliknutí po přihlášení:\n" . $evUrl . "\n\nPotřebujeme vědět předem, zda bude shromáždění usnášeníschopné." : "\n\nPodrobnosti: " . $evUrl));
        // Podklady pro AI pomocníka („Napsat pozvánku“): údaje termínu, program a podklady.
        $evDocTitles = array_column(all('SELECT d.title FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ?', [$eid]), 'title');
        $aiInvite = implode("\n", array_filter(['Název: ' . $evp['title'], 'Datum: ' . cz_date($evp['event_date'], true), $evp['event_time'] ? 'Čas: ' . $evp['event_time'] : '',
            $evp['place'] ? 'Místo: ' . $evp['place'] : '', $evp['note'] ? 'Poznámka: ' . $evp['note'] : '', $evp['program'] !== '' ? "Program:\n" . str_replace('**', '', $evp['program']) : '',
            $evDocTitles ? 'Podklady (na stránce termínu): ' . implode('; ', $evDocTitles) : '',
            'Stránka termínu' . ($evp['rsvp'] ? ' (podrobnosti, podklady a potvrzení účasti po přihlášení)' : ' (podrobnosti)') . ': ' . $evUrl]));
    } elseif (($vid = (int) ($_GET['hlasovani'] ?? 0)) && ($vp = one('SELECT * FROM polls WHERE id = ?', [$vid]))) {
        // Oznámení hlasování vlastníkům (odkaz z výsledků po založení hlasování) – text si výbor upraví.
        [$m['subject'], $m['body']] = poll_announce_mail($vp);
        $pollMissing = ['id' => $vid, 'missing' => rcpt_units_without_email('owners', '')];
    } elseif (($pid = (int) ($_GET['aktualita'] ?? 0)) && ($p = one('SELECT * FROM posts WHERE id = ?', [$pid]))) {
        [$m['subject'], $m['body']] = post_mail_text($p);   // stejný text jako zaškrtávátko ve formuláři aktuality
    }
    render('admin/mailing_form', [
        'title' => 'Nová zpráva e-mailem', 'm' => $m, 'errors' => $errors, 'notice' => $notice, 'aiInvite' => $aiInvite ?? '', 'invite' => $invite, 'pollMissing' => $pollMissing ?? null,
        'nonce' => $_SESSION['mail_nonce'] = bin2hex(random_bytes(16)),
        'counts' => ['owners' => count(mail_recipients('owners')), 'all' => count(mail_recipients('all'))], 'rcptCounts' => rcpt_counts(),
        'optedOut' => (int) val('SELECT COUNT(*) FROM users WHERE active = 1 AND email_notify = 0'),
    ]);
};
$route('GET', '/admin/zpravy/nova', $mailForm);
$route('POST', '/admin/zpravy/nova', $mailForm);

// ---------- Jednotky ----------

$route('POST', '/admin/jednotky/k-overeni', function () {
    require_admin();
    $list = cadastre_todo();
    if (post('all') === '1') {
        $list = [];
    } else {
        unset($list[(int) post('i')]);
    }
    cadastre_todo_save($list);
    redirect('/admin/jednotky' . ($list ? '#k-overeni' : ''));
});
$route('GET', '/admin/jednotky', function () {
    require_admin();
    $people = [];
    foreach (all('SELECT uu.unit_id, u.id, u.name, u.kind, u.active, u.password_hash = ? pending FROM user_units uu JOIN users u ON u.id = uu.user_id ORDER BY u.kind, u.name', [NO_PASSWORD]) as $p) {
        $people[$p['unit_id']][] = $p;
    }
    render('admin/units', ['title' => 'Jednotky', 'units' => all_units(), 'people' => $people]);
});

$route('POST', '/admin/jednotky/hromadne', function () {
    require_admin();
    $entrance = in_array(post('entrance'), entrances(), true) ? post('entrance') : '';
    $from = (int) post('from');
    $to = (int) post('to');
    if ($from < 1 || $to < $from || $to - $from >= 200) {
        flash('Zadejte rozsah čísel jednotek od–do (nejvýše 200 najednou).', 'error');
        redirect('/admin/jednotky');
    }
    $added = 0;
    for ($n = $from; $n <= $to; $n++) {
        $added += q('INSERT OR IGNORE INTO units (entrance, number) VALUES (?,?)', [$entrance, (string) $n])->rowCount();
    }
    flash("Přidáno jednotek: $added." . ($added < $to - $from + 1 ? ' Už existující byly přeskočeny.' : ''));
    redirect('/admin/jednotky');
});

$unitForm = function (int $id = 0) {
    require_admin();
    $unit = $id ? (one('SELECT * FROM units WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'entrance' => 'A', 'number' => '', 'floor' => '', 'share' => '', 'owner_note' => '', 'note' => '', 'owner_contact' => '', 'area' => null, 'kind' => ''];
    $userIds = $id ? array_map('intval', array_column(all('SELECT user_id FROM user_units WHERE unit_id = ?', [$id]), 'user_id')) : [];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $unit = array_merge($unit, [
            'entrance' => in_array(post('entrance'), entrances(), true) ? post('entrance') : '',
            'number' => post('number'), 'floor' => post('floor'), 'share' => post('share'), 'owner_note' => post('owner_note'), 'note' => post('note'), 'owner_contact' => mb_substr(post('owner_contact'), 0, 2000),
            'kind' => isset(UNIT_KINDS[post('kind')]) ? post('kind') : '',
        ]);
        $area = unit_area_parse(post('area'));
        $unit['area'] = $area === false ? post('area') : $area;
        $userIds = array_map('intval', (array) ($_POST['users'] ?? []));
        // Vlastník rovnou s účtem (12/2026): e-mail u jednotky založí účet, přiřadí ho a pošle pozvánku.
        $invite = ['name' => mb_substr(post('invite_name'), 0, 191), 'email' => post('invite_email')];
        if ($inviteError = unit_owner_invite_error($invite['name'], $invite['email'])) {
            $errors[] = $inviteError;
        }
        if ($unit['number'] === '' || mb_strlen($unit['number']) > 10) {
            $errors[] = 'Vyplňte číslo jednotky (nejvýše 10 znaků).';
        } elseif (val('SELECT 1 FROM units WHERE entrance = ? AND number = ? AND id <> ?', [$unit['entrance'], $unit['number'], $id])) {
            $errors[] = 'Jednotka s tímto vchodem a číslem už existuje.';
        }
        if ($area === false) {
            $errors[] = 'Plochu zadejte v m² jako číslo, např. 54,3 (nebo pole nechte prázdné).';
        }
        // Nájemník bez vlastníka nevznikne: když jsou mezi účty jednotky aktivní nájemníci, musí tam být i aktivní vlastník.
        $picked = $userIds ? all('SELECT kind FROM users WHERE active = 1 AND id IN (' . implode(',', array_map('intval', array_unique($userIds))) . ')') : [];
        $kinds = array_column($picked, 'kind');
        if (in_array('tenant', $kinds, true) && !in_array('owner', $kinds, true) && $invite['email'] === '') {
            $errors[] = 'K jednotce je přiřazený nájemník, ale žádný vlastník s účtem. Nájemník bez vlastníka být nemůže – přiřaďte i účet vlastníka.';
        }
        if (!$errors) {
            $args = [$unit['entrance'], $unit['number'], $unit['floor'], $unit['share'], $unit['owner_note'], $unit['note'], $unit['owner_contact'], $area, $unit['kind']];
            if ($id) {
                $was = one('SELECT kind FROM units WHERE id = ?', [$id]);
                q('UPDATE units SET entrance = ?, number = ?, floor = ?, share = ?, owner_note = ?, note = ?, owner_contact = ?, area = ?, kind = ? WHERE id = ?', [...$args, $id]);
                if ($was && (string) $was['kind'] !== $unit['kind']) {
                    q('UPDATE units SET kind_manual = 1 WHERE id = ?', [$id]);   // výbor druh změnil – import ho už nepřepíše
                }
            } else {
                q('INSERT INTO units (entrance, number, floor, share, owner_note, note, owner_contact, area, kind) VALUES (?,?,?,?,?,?,?,?,?)', $args);
                $id = (int) db()->lastInsertId();
            }
            q('DELETE FROM user_units WHERE unit_id = ?', [$id]);
            foreach (array_unique($userIds) as $userId) {
                if (val('SELECT 1 FROM users WHERE id = ?', [$userId])) {
                    q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$userId, $id]);
                }
            }
            if ($invite['email'] !== '') {
                if (trim((string) $unit['owner_note']) === '' && $invite['name'] !== '') {
                    q('UPDATE units SET owner_note = ? WHERE id = ?', [$invite['name'], $id]);   // vlastník dle evidence = jméno z pozvánky
                }
                [, $how, $link] = unit_owner_invite($id, $invite['name'], $invite['email']);
                if ($how === 'link') {
                    $_SESSION['admin_invite_link'] = ['name' => $invite['name'], 'link' => $link];
                    flash('Jednotka i účet vlastníka jsou uložené. Pozvánku se nepodařilo odeslat e-mailem – odkaz pro vlastníka je níže.', 'info');
                    redirect('/admin/uzivatele');
                }
                flash($how === 'invite' ? 'Jednotka je uložená. Vlastníkovi jsme založili účet a na ' . $invite['email'] . ' poslali pozvánku s odkazem, kde si zvolí heslo.'
                    : 'Jednotka je uložená. Účet s e-mailem ' . $invite['email'] . ' už na webu byl – přiřadili jsme ho k jednotce.');
                redirect('/admin/jednotky');
            }
            flash('Jednotka byla uložena.');
            redirect('/admin/jednotky');
        }
        http_response_code(422);
    }
    render('admin/unit_form', ['title' => $unit['id'] ? 'Upravit jednotku ' . unit_name($unit) : 'Nová jednotka', 'unit' => $unit, 'errors' => $errors,
        'userIds' => $userIds, 'users' => all('SELECT id, name, email, kind, active FROM users ORDER BY name'), 'invite' => $invite ?? ['name' => '', 'email' => '']]);
};
$route('GET', '/admin/jednotky/nova', $unitForm);
$route('POST', '/admin/jednotky/nova', $unitForm);
$route('GET', '/admin/jednotky/(\d+)', $unitForm);
$route('POST', '/admin/jednotky/(\d+)', $unitForm);
$route('POST', '/admin/jednotky/(\d+)/smazat', function (int $id) {
    require_admin();
    if (val('SELECT 1 FROM documents WHERE unit_id = ?', [$id])) {
        flash('Jednotka má přiřazené dokumenty. Nejdřív je smažte nebo přiřaďte jinam – jinak by je mohli vidět i ostatní.', 'error');
        redirect('/admin/jednotky');
    }
    q('DELETE FROM units WHERE id = ?', [$id]);
    flash('Jednotka byla smazána. Účty jejích obyvatel zůstaly zachované.');
    redirect('/admin/jednotky');
});

// ---------- Účast na shromáždění (správce) ----------

$route('GET', '/admin/terminy/(\d+)/ucast', function (int $id) {
    require_admin();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    render('admin/attendance', ['title' => 'Účast: ' . $ev['title'], 'ev' => $ev, 'att' => attendance($id)]);
});
$route('POST', '/admin/terminy/(\d+)/ucast', function (int $id) {
    $admin = require_admin();
    one('SELECT id FROM events WHERE id = ?', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    $status = post('status');
    if (!val('SELECT 1 FROM units WHERE id = ?', [$unitId])) {
        not_found();
    }
    if (isset(RSVP[$status])) {
        q("INSERT INTO event_rsvp (event_id, unit_id, user_id, status, proxy_name) VALUES (?,?,?,?,?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET user_id = excluded.user_id, status = excluded.status, proxy_name = excluded.proxy_name, updated_at = datetime('now','localtime')",
            [$id, $unitId, $admin['id'], $status, $status === 'proxy' ? mb_substr(post('proxy_name'), 0, 190) : '']);
    } else {
        q('DELETE FROM event_rsvp WHERE event_id = ? AND unit_id = ?', [$id, $unitId]);
    }
    redirect('/admin/terminy/' . $id . '/ucast#j' . $unitId);
});

// ---------- Detail odeslané zprávy ----------

$route('GET', '/admin/zpravy/(\d+)', function (int $id) {
    require_admin();
    $m = one('SELECT m.*, u.name author_name FROM mailings m LEFT JOIN users u ON u.id = m.sent_by WHERE m.id = ?', [$id]) ?? not_found();
    render('admin/mailing', ['title' => $m['subject'], 'm' => $m,
        'recipients' => all('SELECT r.*, ' . units_sql('u') . ' unit_names FROM mailing_recipients r LEFT JOIN users u ON u.id = r.user_id WHERE r.mailing_id = ? ORDER BY r.name', [$id])]);
});

// ---------- Zabezpečení: vypnutí dvoufázového ověření a záznamy ----------

$route('POST', '/admin/uzivatele/(\d+)/overeni', function (int $id) {
    require_admin();
    $u = one('SELECT * FROM users WHERE id = ?', [$id]) ?? not_found();
    q('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last = 0 WHERE id = ?', [$id]);
    audit('2fa_reset', $u['email']);
    flash('Dvoufázové ověření uživatele „' . $u['name'] . '“ bylo vypnuto. Zapnout si ho může znovu ve svém účtu.');
    redirect('/admin/uzivatele');
});

// Názvy událostí v záznamech (AUDIT_LABELS, audit_label) jsou v app/dashboard_lib.php – používá je i Statistiky správy.
$route('GET', '/admin/zaznamy', function () {
    require_admin();
    $only = isset($_GET['jen-problemy']);
    $who = trim((string) ($_GET['kdo'] ?? ''));
    $where = [];
    $params = [];
    if ($only) {
        $where[] = "a.action IN ('login_failed','login_2fa_failed','setup_code_failed','2fa_disabled','2fa_reset','password_reset') OR a.action LIKE 'Smazání%'";
    }
    if ($who !== '') {
        $where[] = 'a.user_name = ?';
        $params[] = $who;
    }
    render('admin/audit', ['title' => 'Záznamy', 'only' => $only, 'who' => $who,
        'rows' => all('SELECT a.* FROM audit_log a' . ($where ? ' WHERE (' . implode(') AND (', $where) . ')' : '') . ' ORDER BY a.id DESC LIMIT 500', $params),
        'people' => array_column(all("SELECT DISTINCT user_name FROM audit_log WHERE user_name <> '' ORDER BY user_name"), 'user_name'),
        'chain' => audit_chain_check(),
        'failed24' => (int) val("SELECT COUNT(*) FROM audit_log WHERE action IN ('login_failed','login_2fa_failed') AND at >= datetime('now','localtime','-1 day')")]);
});

// ---------- Import jednotek a vlastníků z katastru ----------

$cadastreImport = function () {
    require_admin();
    $text = (string) ($_POST['text'] ?? '');
    $parsed = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        if (strlen($text) > 500000) {
            flash('Vložený text je příliš dlouhý.', 'error');
            redirect('/admin/jednotky/import');
        }
        $parsed = parse_cadastre($text);
        if ($parsed['units'] && post('action') === 'save') {
            $new = $updated = $removed = 0;
            if ($parsed['by_cp']) {
                // Vchody se označí čísly popisnými a jednotky se jmenují jako v katastru (bez společné předpony).
                foreach (['site_entrances' => implode(',', $parsed['by_cp']), 'site_unit_prefix' => ''] as $k => $v) {
                    q('DELETE FROM settings WHERE `key` = ?', [$k]);
                    q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
                }
            }
            if (isset($_POST['remove_others'])) {
                // Úklid po dřívějším chybném importu: jednotky, které ve výpisu nejsou a nikdo k nim není přiřazen.
                $keep = array_map(fn($u) => $u['entrance'] . '/' . $u['number'], $parsed['units']);
                foreach (all('SELECT u.id, u.entrance, u.number FROM units u WHERE NOT EXISTS (SELECT 1 FROM user_units uu WHERE uu.unit_id = u.id)') as $old) {
                    if (!in_array($old['entrance'] . '/' . $old['number'], $keep, true)) {
                        q('DELETE FROM units WHERE id = ?', [$old['id']]);
                        $removed++;
                    }
                }
            }
            foreach ($parsed['units'] as $u) {
                $id = val('SELECT id FROM units WHERE entrance = ? AND number = ?', [$u['entrance'], $u['number']]);
                if ($id) {
                    q('UPDATE units SET share = ?, owner_note = ?, owner_contact = ? WHERE id = ?', [$u['share'], $u['owner_note'], $u['owner_contact'], $id]);
                    q('UPDATE units SET kind = ? WHERE id = ? AND kind_manual = 0', [$u['kind'], $id]);   // druh zadaný výborem ručně se nepřepíše
                    $updated++;
                } else {
                    q('INSERT INTO units (entrance, number, share, owner_note, owner_contact, kind) VALUES (?,?,?,?,?,?)', [$u['entrance'], $u['number'], $u['share'], $u['owner_note'], $u['owner_contact'], $u['kind']]);
                    $new++;
                }
            }
            cadastre_todo_save($parsed['warnings']);   // nový import nahradí upozornění z předchozího
            cadastre_snapshot_save($parsed);
            audit('units_imported', "nových $new, aktualizovaných $updated" . ($removed ? ", smazaných $removed" : ''));
            setting('__reset');
            flash("Import hotov: nových jednotek $new, aktualizovaných $updated" . ($removed ? ", smazaných $removed" : '') . '. Účty přiřazené k jednotkám zůstaly beze změny.' . ($parsed['warnings'] ? ' Zbývá ověřit ' . count($parsed['warnings']) . ' věcí – najdete je nahoře.' : ''));
            redirect('/admin/jednotky' . ($parsed['warnings'] ? '#k-overeni' : ''));
        }
    }
    $existing = [];
    foreach (all_units() as $un) {
        $existing[$un['entrance'] . '/' . $un['number']] = $un;
    }
    render('admin/units_import', ['title' => 'Import z katastru', 'text' => $text, 'parsed' => $parsed, 'existing' => $existing]);
};
$route('GET', '/admin/jednotky/import', $cadastreImport);
$route('POST', '/admin/jednotky/import', $cadastreImport);

// ---------- Import uživatelů ----------

$userImport = function () {
    require_admin();
    $text = (string) ($_POST['text'] ?? '');
    $rows = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        if ($limitError = plan_limit_error('users')) {
            flash($limitError, 'error');
            redirect('/admin/uzivatele');
        }
        if (strlen($text) > 200000) {
            flash('Vložený text je příliš dlouhý.', 'error');
            redirect('/admin/uzivatele/import');
        }
        $rows = parse_user_import($text);
        if (count($rows) > 500) {
            flash('Najednou lze importovat nejvýše 500 uživatelů.', 'error');
            redirect('/admin/uzivatele/import');
        }
        $ok = array_filter($rows, fn($r) => $r['status'] === 'ok');
        if ($ok && post('action') === 'save') {
            @set_time_limit(600);
            $invite = isset($_POST['invite']);
            $sent = $notSent = 0;
            foreach ($ok as $r) {
                q("INSERT INTO users (name, email, phone, kind, role, password_hash) VALUES (?,?,?,?,'resident',?)", [$r['name'], $r['email'], $r['phone'], $r['kind'], NO_PASSWORD]);
                $id = (int) db()->lastInsertId();
                foreach ($r['units'] as $un) {
                    q('INSERT OR IGNORE INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $un['id']]);
                }
                if ($invite) {
                    send_account_invite(['id' => $id, 'email' => $r['email']])[0] ? $sent++ : $notSent++;
                }
            }
            audit('users_imported', count($ok) . ' účtů' . ($invite ? ", pozvánek odesláno $sent" : ''));
            flash('Založeno účtů: ' . count($ok) . '.' . ($invite ? " Pozvánek odesláno: $sent" . ($notSent ? ", nepodařilo se: $notSent (pošlete je znovu u jednotlivých účtů)." : '.') : ' Pozvánky jste neposílali – pošlete je u jednotlivých účtů odkazem „Poslat pozvánku“.'), $notSent ? 'info' : 'ok');
            redirect('/admin/uzivatele');
        }
    }
    render('admin/users_import', ['title' => 'Import uživatelů', 'text' => $text, 'rows' => $rows,
        'mailReady' => (bool) filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)]);
};
// Výbor podle veřejného rejstříku (ARES): správce u každého člena doplní e-mail a pošle pozvánku, nebo jen nastaví funkci existujícímu účtu.
$committee = function () {
    require_admin();
    $key = 'ares_name_key';
    $users = all('SELECT id, name, email, position, active, password_hash FROM users ORDER BY name');
    $byName = [];
    foreach ($users as $u) {
        $byName[preg_replace('/\s+/', ' ', trim($key($u['name'])))] = $u;
    }
    $res = ares_officers(setting('ico'));
    $errors = [];
    if ($res['ok'] && $GLOBALS['METHOD'] === 'POST') {
        $done = [];
        foreach ($res['members'] as $i => $m) {
            if (!isset($_POST['use'][$i])) {
                continue;
            }
            $pos = isset(POSITIONS[$_POST['position'][$i] ?? '']) ? (string) $_POST['position'][$i] : '';
            $existing = $byName[preg_replace('/\s+/', ' ', trim($key($m['name'])))] ?? null;
            if ($existing) {
                // Rejstřík je jen návrh (12/2026): funkce v účtu se mění jen výslovným výběrem a správce se o změně dozví.
                if ($pos !== (string) $existing['position']) {
                    q('UPDATE users SET position = ? WHERE id = ?', [$pos, $existing['id']]);
                    $done[] = $existing['name'] . ' – funkce ' . ($existing['position'] !== '' ? 'změněna z „' . (POSITIONS[$existing['position']] ?? '') . '“ na „' . (POSITIONS[$pos] ?? '') . '“' : 'nastavena');
                } else {
                    $done[] = $existing['name'] . ' – funkce beze změny';
                }
                continue;
            }
            $email = trim((string) ($_POST['email'][$i] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'U člena ' . $m['name'] . ' chybí platný e-mail – bez něj účet založit nejde.';
                continue;
            }
            if (val('SELECT 1 FROM users WHERE email = ?', [$email])) {
                $errors[] = 'E-mail ' . $email . ' už má jiný účet. U člena ' . $m['name'] . ' ho opravte, nebo funkci nastavte v jeho účtu.';
                continue;
            }
            if ($limitError = plan_limit_error('users')) {
                $errors[] = $limitError;
                break;
            }
            q("INSERT INTO users (name, email, role, kind, position, password_hash, invited_by) VALUES (?,?,'resident','owner',?,?,?)", [$m['name'], $email, $pos, NO_PASSWORD, user()['id']]);
            $new = one('SELECT * FROM users WHERE id = ?', [(int) db()->lastInsertId()]);
            audit('user_created', $email . ' · výbor z rejstříku');
            [$sent] = isset($_POST['invite'][$i]) ? send_account_invite($new) : [false];
            $done[] = $m['name'] . ($sent ? ' – pozvánka odeslána na ' . $email : ' – účet založen' . (isset($_POST['invite'][$i]) ? ', pozvánku se ale nepodařilo odeslat (pošlete ji ze seznamu uživatelů)' : ', pozvánku pošlete ze seznamu uživatelů'));
        }
        if ($done) {
            flash('Výbor podle rejstříku: ' . implode('; ', $done) . '.');
        }
        if (!$errors) {
            redirect('/admin/uzivatele');
        }
        http_response_code(422);
    }
    $rows = [];
    foreach ($res['members'] ?? [] as $i => $m) {
        $rows[$i] = $m + ['user' => $byName[preg_replace('/\s+/', ' ', trim($key($m['name'])))] ?? null];
    }
    render('admin/committee', ['title' => 'Výbor podle rejstříku', 'res' => $res, 'rows' => $rows, 'errors' => $errors]);
};
$route('GET', '/admin/uzivatele/vybor', $committee);
$route('POST', '/admin/uzivatele/vybor', $committee);
$route('GET', '/admin/uzivatele/import', $userImport);
$route('POST', '/admin/uzivatele/import', $userImport);

$route('POST', '/admin/uzivatele/(\d+)/pozvanka', function (int $id) {
    require_admin();
    $u = one('SELECT * FROM users WHERE id = ? AND password_hash = ?', [$id, NO_PASSWORD]) ?? not_found();
    [$sent, $link] = send_account_invite($u);
    audit('invite_sent', $u['email']);
    if ($sent) {
        flash('Pozvánka byla odeslána na ' . $u['email'] . '.');
    } else {
        $_SESSION['admin_invite_link'] = ['name' => $u['name'], 'link' => $link];
    }
    redirect('/admin/uzivatele');
});

// ---------- Úprava příspěvku v diskuzi správcem ----------

$forumEdit = function (int $id) {
    $admin = require_admin();
    $p = one('SELECT f.*, u.name author_name FROM forum_posts f LEFT JOIN users u ON u.id = f.author_id WHERE f.id = ?', [$id]) ?? not_found();
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $title = $p['parent_id'] ? '' : post('title');
        $body = post('body');
        if ($body === '' || mb_strlen($body) > 5000 || (!$p['parent_id'] && ($title === '' || mb_strlen($title) > 150))) {
            $errors[] = 'Vyplňte text (nejvýše 5000 znaků)' . ($p['parent_id'] ? '.' : ' a název tématu (nejvýše 150 znaků).');
        } else {
            q('UPDATE forum_posts SET title = ?, body = ?, edited_note = ? WHERE id = ?', [$title, $body, 'Upravil správce ' . $admin['name'] . ' ' . date('j. n. Y'), $id]);
            flash('Příspěvek byl upraven. U příspěvku je vidět, že ho upravil správce.');
            redirect('/diskuze/' . ($p['parent_id'] ?: $id));
        }
        $p = array_merge($p, ['title' => $title, 'body' => $body]);
        http_response_code(422);
    }
    render('admin/forum_form', ['title' => 'Upravit příspěvek', 'p' => $p, 'errors' => $errors]);
};
$route('GET', '/admin/diskuze/(\d+)', $forumEdit);
$route('POST', '/admin/diskuze/(\d+)', $forumEdit);
