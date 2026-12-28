<?php
declare(strict_types=1);

// ---------- Můj účet ----------

$accountData = function (array $u, array $errors = []): array {
    $units = all('SELECT un.* FROM units un JOIN user_units uu ON uu.unit_id = un.id WHERE uu.user_id = ? ORDER BY un.entrance, un.number', [$u['id']]);
    foreach ($units as &$un) {
        $un['people'] = all('SELECT u.id, u.name, u.kind, u.invited_by, u.password_hash = ? pending FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 ORDER BY u.name', [NO_PASSWORD, $un['id']]);
    }
    $link = $_SESSION['invite_link'] ?? null;
    unset($_SESSION['invite_link']);
    return ['title' => 'Můj účet', 'u' => $u, 'errors' => $errors, 'units' => $units, 'inviteLink' => $link,
        'totpSetup' => $u['totp_enabled'] ? null : ($_SESSION['totp_setup'] ?? null),
        'canInvite' => setting_on('invite_enabled') && ($u['kind'] === 'owner' || setting_on('invite_by_tenants', false)),
        'inviteDays' => setting_int('invite_days', 14, 1, 90)];
};

$route('GET', '/muj-ucet', function () use ($accountData) {
    render('account', $accountData(require_login()));
});

$route('POST', '/muj-ucet', function () use ($accountData) {
    $u = require_login();
    $errors = [];
    if (post('action') === 'password') {
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $u['password_hash'])) {
            $errors[] = 'Současné heslo není správně.';
        }
        if ($problem = password_problem($new, $u['email'], $u['name'])) {
            $errors[] = $problem;
        }
        if (!$errors && password_verify($new, $u['password_hash'])) {
            $errors[] = 'Nové heslo musí být jiné než dosavadní.';
        }
        if ($new !== (string) ($_POST['new_password2'] ?? '')) {
            $errors[] = 'Nová hesla se neshodují.';
        }
        if (!$errors) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            q('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [$hash, $u['id']]);
            session_regenerate_id(true);
            $_SESSION['pv'] = pw_fingerprint($hash); // toto přihlášení zůstává, ostatní zařízení se odhlásí
            audit('password_changed');
            send_mail($u['email'], 'Heslo na webu ' . site('name') . ' bylo změněno', "Dobrý den,\n\nheslo k Vašemu účtu na webu " . site('name') . " bylo právě změněno.\n\nPokud jste to nebyli Vy, obraťte se hned na výbor SVJ.\n");
            flash('Heslo bylo změněno. Na ostatních zařízeních jsme Vás odhlásili.');
            redirect('/muj-ucet');
        }
    } else {
        $name = post('name');
        if ($name === '') {
            $errors[] = 'Vyplňte jméno.';
        }
        if (($phone = phone_clean(post('phone'))) === null) {
            $errors[] = PHONE_ERROR;
        }
        if (!$errors) {
            q('UPDATE users SET name = ?, phone = ?, email_notify = ?, chat_off = ?, push_notify = ? WHERE id = ?', [$name, $phone, isset($_POST['email_notify']) ? 1 : 0, isset($_POST['chat_off']) ? 1 : 0, plan_has('push') ? (isset($_POST['push_notify']) ? 1 : 0) : (int) ($u['push_notify'] ?? 1), $u['id']]);
            flash('Údaje byly uloženy.');
            redirect('/muj-ucet');
        }
    }
    http_response_code(422);
    render('account', $accountData($u, $errors));
});

// ---------- Pozvání člena domácnosti ----------

$route('POST', '/muj-ucet/pozvat', function () use ($accountData) {
    $u = require_login();
    $mine = user_unit_ids((int) $u['id']);
    $name = post('name');
    $email = post('email');
    $chosen = array_values(array_intersect($mine, array_map('intval', (array) ($_POST['units'] ?? []))));
    $errors = [];
    $days = setting_int('invite_days', 14, 1, 90);
    $max = setting_int('invite_max', 6, 1, 20);
    if (!setting_on('invite_enabled') || !$mine || ($u['kind'] !== 'owner' && !setting_on('invite_by_tenants', false))) {
        $errors[] = 'Pozvat dalšího člena domácnosti teď nemůžete. Obraťte se prosím na výbor.';
    } else {
        if ($name === '') {
            $errors[] = 'Vyplňte jméno pozvané osoby.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Zadejte platný e-mail pozvané osoby.';
        } elseif (val('SELECT 1 FROM users WHERE email = ?', [$email])) {
            $errors[] = 'Účet s tímto e-mailem už existuje. O přiřazení k jednotce požádejte výbor.';
        }
        if (!$chosen) {
            $errors[] = 'Vyberte alespoň jednu jednotku.';
        }
        if ((int) val('SELECT COUNT(*) FROM users WHERE invited_by = ? AND password_hash = ?', [$u['id'], NO_PASSWORD]) >= 3) {
            $errors[] = 'Máte už tři nepřijaté pozvánky. Počkejte na jejich přijetí, nebo některou zrušte.';
        }
        foreach ($chosen as $unitId) {
            if ((int) val('SELECT COUNT(*) FROM user_units WHERE unit_id = ?', [$unitId]) >= $max) {
                $errors[] = 'K jedné jednotce lze pozvánkou přiřadit nejvýše ' . $max . ' účtů. Další účet může přidat výbor.';
                break;
            }
        }
    }
    if ($errors) {
        http_response_code(422);
        render('account', $accountData($u, $errors));
        return;
    }
    // Vlastník může pozvat i nájemníka (12/2026); nájemník zve vždy jen nájemníka; jinak podle nastavení webu.
    $newKind = $u['kind'] === 'tenant' || post('kind') === 'tenant' ? 'tenant' : (setting('invite_kind', 'owner') === 'tenant' ? 'tenant' : 'owner');
    $token = bin2hex(random_bytes(32));
    q("INSERT INTO users (name, email, role, kind, password_hash, invited_by, invite_hash, invite_expires) VALUES (?,?,'resident',?,?,?,?,?)",
        [$name, $email, $newKind, NO_PASSWORD, $u['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + $days * 86400)]);
    $newId = (int) db()->lastInsertId();
    foreach ($chosen as $unitId) {
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$newId, $unitId]);
    }
    audit('invite_sent', $email);
    $link = absolute_url('/pozvanka/' . $token);
    $text = "Dobrý den,\n\n" . $u['name'] . " Vás zve na web " . site('name') . ($newKind === 'tenant' && $u['kind'] === 'owner' ? ' jako nájemníka bytu.' : ' jako dalšího člena domácnosti.') . "\n\nÚčet si aktivujete nastavením hesla na této adrese (platí $days dní):\n$link\n\nPokud pozvánku nečekáte, zprávu prosím ignorujte.\n";
    if (send_mail($email, 'Pozvánka na web ' . site('name'), $text)) {
        flash('Pozvánka byla odeslána na ' . $email . '. Platí ' . $days . ' dní.');
    } else {
        $_SESSION['invite_link'] = ['name' => $name, 'link' => $link];
    }
    redirect('/muj-ucet');
});

$route('POST', '/muj-ucet/pozvanka/(\d+)/zrusit', function (int $id) {
    $u = require_login();
    q('DELETE FROM users WHERE id = ? AND invited_by = ? AND password_hash = ?', [$id, $u['id'], NO_PASSWORD]);
    flash('Pozvánka byla zrušena.');
    redirect('/muj-ucet');
});

// ---------- Dvoufázové ověření ----------

$route('POST', '/muj-ucet/overeni', function () use ($accountData) {
    $u = require_login();
    $action = post('action');
    $errors = [];
    if ($action === 'start' && !$u['totp_enabled']) {
        $_SESSION['totp_setup'] = totp_new_secret();
    } elseif ($action === 'cancel') {
        unset($_SESSION['totp_setup']);
    } elseif ($action === 'confirm' && !$u['totp_enabled'] && !empty($_SESSION['totp_setup'])) {
        $step = totp_verify($_SESSION['totp_setup'], post('code'));
        if ($step === null) {
            $errors[] = 'Kód nesouhlasí. Zkontrolujte, že jste klíč opsali správně a že má telefon správný čas, a zadejte aktuální kód.';
        } else {
            q('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last = ? WHERE id = ?', [$_SESSION['totp_setup'], $step, $u['id']]);
            unset($_SESSION['totp_setup']);
            audit('2fa_enabled');
            flash('Dvoufázové ověření je zapnuté. Při příštím přihlášení zadáte i kód z aplikace.');
        }
    } elseif ($action === 'disable' && $u['totp_enabled']) {
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $u['password_hash'])) {
            $errors[] = 'Pro vypnutí dvoufázového ověření zadejte správné současné heslo.';
        } else {
            q('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last = 0 WHERE id = ?', [$u['id']]);
            audit('2fa_disabled');
            flash('Dvoufázové ověření bylo vypnuto.', 'info');
        }
    }
    if ($errors) {
        http_response_code(422);
        render('account', $accountData($u, $errors));
        return;
    }
    redirect('/muj-ucet#overeni');
});

// ---------- Diskuze ----------

$route('GET', '/diskuze', function () {
    $u = require_login();
    $threads = all('SELECT f.*, u.name author_name, ' . units_sql('u') . ' author_units,
            (SELECT COUNT(*) FROM forum_posts r WHERE r.parent_id = f.id) replies
        FROM forum_posts f LEFT JOIN users u ON u.id = f.author_id
        WHERE f.parent_id IS NULL ORDER BY f.last_activity_at DESC');
    render('forum', ['title' => 'Diskuze', 'threads' => $threads, 'blocked' => moder_blocked_ids($u), 'reported' => moder_reported_posts((int) $u['id'])]);
});

$route('POST', '/diskuze', function () {
    $u = require_login();
    $title = post('title');
    $body = post('body');
    if ($title === '' || $body === '' || mb_strlen($title) > 150 || mb_strlen($body) > 5000) {
        flash('Vyplňte prosím název i text příspěvku (název max. 150 znaků, text max. 5000).', 'error');
        redirect('/diskuze');
    }
    if ($error = moder_check((int) $u['id'], $title . "\n" . $body, $_POST)) {
        flash($error, 'error');
        redirect('/diskuze');
    }
    // Dvojí odeslání (dvojklik, pomalé připojení): stejné téma od téhož autora v posledních 2 minutách se nepřidá znovu.
    if ($dup = val('SELECT id FROM forum_posts WHERE parent_id IS NULL AND author_id = ? AND title = ? AND body = ? AND created_at >= ?', [$u['id'], $title, $body, date('Y-m-d H:i:s', time() - 120)])) {
        redirect('/diskuze/' . $dup);
    }
    q('INSERT INTO forum_posts (title, body, author_id) VALUES (?,?,?)', [$title, $body, $u['id']]);
    redirect('/diskuze/' . db()->lastInsertId());
});

$route('GET', '/diskuze/(\d+)', function (int $id) {
    $u = require_login();
    $sql = 'SELECT f.*, u.name author_name, ' . units_sql('u') . ' author_units, u.role author_role FROM forum_posts f LEFT JOIN users u ON u.id = f.author_id ';
    $thread = one($sql . 'WHERE f.id = ? AND f.parent_id IS NULL', [$id]) ?? not_found();
    render('thread', ['title' => $thread['title'], 'thread' => $thread, 'replies' => all($sql . 'WHERE f.parent_id = ? ORDER BY f.id', [$id]),
        'blocked' => moder_blocked_ids($u), 'reported' => moder_reported_posts((int) $u['id'])]);
});

$route('POST', '/diskuze/(\d+)', function (int $id) {
    $u = require_login();
    one('SELECT id FROM forum_posts WHERE id = ? AND parent_id IS NULL', [$id]) ?? not_found();
    $body = post('body');
    if ($body === '' || mb_strlen($body) > 5000) {
        flash('Napište prosím text odpovědi (max. 5000 znaků).', 'error');
    } elseif ($error = moder_check((int) $u['id'], $body, $_POST)) {
        flash($error, 'error');
    } elseif ($dup = val('SELECT id FROM forum_posts WHERE parent_id = ? AND author_id = ? AND body = ? AND created_at >= ?', [$id, $u['id'], $body, date('Y-m-d H:i:s', time() - 120)])) {
        redirect('/diskuze/' . $id . '#p' . $dup);   // stejná odpověď odeslaná podruhé
    } else {
        q('INSERT INTO forum_posts (parent_id, body, author_id) VALUES (?,?,?)', [$id, $body, $u['id']]);
        $replyId = (int) db()->lastInsertId();
        q("UPDATE forum_posts SET last_activity_at = datetime('now','localtime') WHERE id = ?", [$id]);
        flash('Odpověď je přidána.');
        redirect('/diskuze/' . $id . '#p' . $replyId);   // rovnou k nové odpovědi – dřív stránka skočila nahoru bez potvrzení
    }
    redirect('/diskuze/' . $id);
});

$route('POST', '/diskuze/(\d+)/smazat', function (int $id) {
    $u = require_login();
    $p = one('SELECT * FROM forum_posts WHERE id = ?', [$id]) ?? not_found();
    if ($u['role'] !== 'admin' && (int) $p['author_id'] !== (int) $u['id']) {
        not_found();
    }
    if ((int) $p['author_id'] !== (int) $u['id']) {
        audit('Smazání příspěvku v diskuzi', ($p['title'] !== '' ? $p['title'] : 'odpověď č. ' . $id) . ' · autor: ' . ((string) val('SELECT name FROM users WHERE id = ?', [$p['author_id']]) ?: 'neznámý'));
    }
    q('DELETE FROM forum_posts WHERE id = ?', [$id]);
    flash('Příspěvek byl smazán.');
    redirect($p['parent_id'] ? '/diskuze/' . $p['parent_id'] : '/diskuze');
});

// ---------- Hlášení závad ----------

$route('GET', '/zavady', function () {
    $u = require_login();
    ticket_ready();
    $tickets = all('SELECT t.*, s.name AS supplier_name FROM tickets t LEFT JOIN suppliers s ON s.id = t.supplier_id WHERE t.user_id = ? ORDER BY t.id DESC', [$u['id']]);
    // Jedna „Závada“ (12/2026): i hlášení uvnitř bytu (Závady v bytě) – jen byty, ke kterým je účet přiřazený.
    $unitcase = function_exists('unitcase_enabled') && unitcase_enabled();
    $forAdmin = ($_GET['zpet'] ?? '') === 'admin' && is_admin();
    render('tickets', ['title' => 'Závady', 'tickets' => $tickets, 'files' => ticket_files(array_column($tickets, 'id')), 'log' => ticket_log(array_column($tickets, 'id'), true),
        'reports' => fault_reports($tickets, $unitcase ? unitcase_list($u) : []), 'dest' => fault_destinations($u, $forAdmin), 'forAdmin' => $forAdmin,
        'side' => $unitcase ? unitcase_side($u) : 'owner', 'noTarget' => $unitcase && !$forAdmin ? array_filter(unitcase_my_units($u), fn($x) => $x['other'] === 0) : []]);
});
// Odpověď obyvatele ve vlákně hlášení (doplnění, upřesnění na dotaz správce).
$route('POST', '/zavady/(\d+)/odpoved', function (int $id) {
    $u = require_login();
    ticket_ready();
    $t = one('SELECT * FROM tickets WHERE id = ? AND user_id = ?', [$id, $u['id']]) ?? not_found();
    $text = trim(post('message'));
    if ($text === '' || mb_strlen($text) > 5000) {
        flash('Napište prosím zprávu (nejvýše 5000 znaků).', 'error');
        redirect('/zavady#z' . $id);
    }
    ticket_author_reply($t, $u, $text);
    flash('Odpověď jsme předali.');
    redirect('/zavady#z' . $id);
});

$route('POST', '/zavady', function () {
    $u = require_login();
    // Správce zapisuje závadu nahlášenou telefonem (tlačítko „+ Zapsat závadu“ v administraci): po uložení se vrátí do administrace.
    $forAdmin = post('zpet') === 'admin' && is_admin();
    $back = $forAdmin ? '/zavady?zpet=admin' : '/zavady';
    // Jedno pole popisu (12/2026): název hlášení se vezme z první věty; starší formuláře posílají název zvlášť.
    $body = post('body');
    $subject = post('subject') !== '' ? post('subject') : fault_subject($body);
    if ($subject === '' || $body === '' || mb_strlen($subject) > 150 || mb_strlen($body) > 5000) {
        flash('Popište prosím závadu (nejvýše 5000 znaků).', 'error');
        redirect($back);
    }
    // Kde je závada: společné prostory → výbor (níže), uvnitř bytu → vlastník nebo nájemník (Závady v bytě, výbor nevidí).
    $kde = $forAdmin ? 'dum' : (post('kde') ?: 'dum');
    if ($kde !== 'dum') {
        $r = fault_send_in_flat($u, $kde, $subject, $body, $_FILES['files'] ?? []);
        if (!is_int($r)) {
            flash($r, 'error');
            redirect('/zavady?kde=byt#nova');   // volba „V mém bytě“ zůstane vybraná, text se vrátí do formuláře
        }
        flash(unitcase_side($u) === 'tenant' ? 'Odesláno vlastníkovi bytu. Dostal e-mail a upozornění; jeho odpověď uvidíte v seznamu Moje hlášení.' : 'Odesláno nájemníkovi. Dostal e-mail a upozornění; odpověď uvidíte v seznamu Moje hlášení.');
        redirect('/zavady#c' . $r);
    }
    // Přílohy (nejvýše 4): fotografie nebo dokument. Nejdřív se ověří všechny, aby se závada neuložila napůl.
    $uploads = [];
    $names = (array) ($_FILES['files']['name'] ?? []);
    foreach ($names as $i => $name) {
        if ($name === '' || ($_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $uploads[] = ['name' => $name, 'tmp_name' => $_FILES['files']['tmp_name'][$i], 'error' => $_FILES['files']['error'][$i], 'size' => $_FILES['files']['size'][$i]];
    }
    if (count($uploads) > 4) {
        flash('K hlášení lze přiložit nejvýše 4 soubory.', 'error');
        redirect($back);
    }
    // Dvojí odeslání: stejné hlášení od téhož obyvatele v posledních 2 minutách už máme – druhé se nezakládá.
    if (val('SELECT id FROM tickets WHERE user_id = ? AND subject = ? AND body = ? AND created_at >= ?', [$u['id'], $subject, $body, date('Y-m-d H:i:s', time() - 120)])) {
        flash('Toto hlášení už máme – odešlo napoprvé, podruhé jsme ho nezakládali.');
        redirect($forAdmin ? '/admin/zavady' : '/zavady');
    }
    $stored = [];
    foreach ($uploads as $f) {
        $r = store_upload($f);
        if (is_string($r)) {
            foreach ($stored as $done) {
                @unlink(UPLOAD_DIR . '/' . $done[0]);
            }
            flash('Přílohu „' . basename((string) $f['name']) . '“ se nepodařilo nahrát: ' . $r . ' Hlášení nebylo odesláno – text zůstal ve formuláři, stačí vybrat jinou přílohu nebo ji vynechat.', 'error');
            redirect($back);
        }
        $stored[] = $r;
    }
    q('INSERT INTO tickets (user_id, subject, location, body) VALUES (?,?,?,?)', [$u['id'], $subject, mb_substr(post('location'), 0, 150), $body]);
    $ticketId = (int) db()->lastInsertId();
    foreach ($stored as [$file, $orig, $size]) {
        q('INSERT INTO ticket_files (ticket_id, filename, original_name, size) VALUES (?,?,?,?)', [$ticketId, $file, mb_substr($orig, 0, 250), $size]);
    }
    ticket_log_add($ticketId, 'created', '');
    // Havárie (app/ext/havarie_lib.php): priorita „naléhavé“ a e-mail správcům s předmětem HAVÁRIE.
    $hav = function_exists('havarie_on_new_ticket') ? havarie_on_new_ticket($ticketId, $subject . ".\n" . $body) : [];
    ticket_notify_admins(one('SELECT * FROM tickets WHERE id = ?', [$ticketId]), $hav ? 'HAVÁRIE' : 'Nové hlášení', ($hav ? havarie_mail_text($hav) . "\n\n" : '') . $u['name'] . ":\n" . $body . ($stored ? "\n\nPřílohy: " . count($stored) : ''));
    if ($hav) {
        $_SESSION['havarie_kinds'] = $hav;
    }
    if ($forAdmin) {
        unset($_SESSION['havarie_kinds']);
        flash('Závada je zapsaná' . ($stored ? ' i s přílohami (' . count($stored) . ')' : '') . '. Najdete ji mezi otevřenými hlášeními.');
        redirect('/admin/zavady#z' . $ticketId);
    }
    flash('Děkujeme, výbor Vaši závadu nebo požadavek dostal' . ($stored ? ' i s přílohami (' . count($stored) . ')' : '') . '. Stav řešení uvidíte na této stránce.');
    redirect('/zavady#z' . $ticketId);
});

// Příloha závady: vidí ji jen ten, kdo závadu nahlásil, a správci.
$route('GET', '/zavady/priloha/(\d+)', function (int $id) {
    $u = require_login();
    $f = one('SELECT f.*, t.user_id FROM ticket_files f JOIN tickets t ON t.id = f.ticket_id WHERE f.id = ?', [$id]) ?? not_found();
    $path = UPLOAD_DIR . '/' . basename($f['filename']);
    if (($u['role'] !== 'admin' && (int) $f['user_id'] !== (int) $u['id']) || !is_file($path)) {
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

// ---------- Účast na shromáždění ----------

$route('GET', '/terminy', function () {
    require_login();
    render('events', ['title' => 'Termíny',
        'upcoming' => aif_tr_apply('event', all("SELECT * FROM events WHERE event_date >= date('now','localtime') ORDER BY event_date, event_time")),
        'past' => aif_tr_apply('event', all("SELECT * FROM events WHERE event_date < date('now','localtime') ORDER BY event_date DESC LIMIT 20")),
        'feed' => absolute_url('/kalendar/' . calendar_token() . '.ics')]);
});
// Jeden termín jako soubor do kalendáře. Nejbližší termín je vidět i na úvodní stránce, proto ho smí stáhnout kdokoli; ostatní jen přihlášení.
$route('GET', '/terminy/(\d+)\.ics', function (int $id) {
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    $next = one("SELECT id FROM events WHERE event_date >= date('now','localtime') ORDER BY event_date LIMIT 1");
    if (!$next || (int) $next['id'] !== $id) {
        require_login();
    }
    send_ics(ics_calendar([$ev]), 'termin-' . $id . '.ics');
});
// Odběr všech termínů: kalendářová aplikace si adresu s tajným kódem stahuje sama a nové termíny se v ní objeví bez dalšího klikání.
$route('GET', '/kalendar/([a-f0-9]{32})\.ics', function (string $token) {
    if (!hash_equals(calendar_token(), $token)) {
        not_found();
    }
    send_ics(ics_calendar(all("SELECT * FROM events WHERE event_date >= ? ORDER BY event_date", [date('Y-m-d', time() - 60 * 86400)])), 'terminy.ics');
});
/** Stránka termínu pro obyvatele (/terminy/{id}); shromáždění má stejnou stránku na /shromazdeni/{id} (app/ext/routes_shromazdeni.php). */
function member_event_page(int $id): void
{
    $u = require_login();
    $ev = aif_tr_one('event', one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found());   // AI blok F: uložený překlad
    $mine = $ev['rsvp'] && $u['kind'] === 'owner'
        ? all('SELECT un.*, r.status, r.proxy_name, ru.name responder, f.original_name AS file_name, f.uploaded_at AS file_at FROM units un JOIN user_units uu ON uu.unit_id = un.id
            LEFT JOIN event_rsvp r ON r.unit_id = un.id AND r.event_id = ? LEFT JOIN users ru ON ru.id = r.user_id
            LEFT JOIN event_proxy_files f ON f.unit_id = un.id AND f.event_id = ?
            WHERE uu.user_id = ? ORDER BY un.entrance, un.number', [$id, $id, $u['id']])
        : [];
    render('event', ['title' => $ev['title'], 'ev' => $ev, 'mine' => $mine, 'att' => $ev['rsvp'] ? attendance($id) : null,
        // Zápis ze shromáždění je u shromáždění ve Výsledcích (app/views/ext/shromazdeni/_resident_box.php), ne mezi podklady.
        'evDocs' => array_values(array_filter(all('SELECT d.* FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? AND ' . doc_scope_sql('d') . ' ORDER BY d.title', [$id]),
            fn($d) => $d['category'] !== 'zapisy' || !function_exists('assembly_is') || !assembly_is($ev))),
        'evPolls' => all('SELECT * FROM polls WHERE event_id = ? ORDER BY id', [$id]),
        'open' => $ev['event_date'] >= date('Y-m-d')]);
}
$route('GET', '/terminy/(\d+)', function (int $id) {
    // Shromáždění má vlastní část webu; dosavadní odkazy (pozvánky v e-mailech) vedou dál na jeho stránku.
    if (function_exists('assembly_is') && assembly_is($id)) {
        require_login();
        redirect('/shromazdeni/' . $id);
    }
    member_event_page($id);
});

$route('POST', '/terminy/(\d+)/ucast', function (int $id) {
    $u = require_login();
    $ev = one('SELECT * FROM events WHERE id = ? AND rsvp = 1', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    $status = post('status');
    if ($ev['event_date'] < date('Y-m-d')) {
        flash('Termín už proběhl, účast nelze měnit.', 'error');
    } elseif ($u['kind'] !== 'owner' || !in_array($unitId, user_unit_ids((int) $u['id']), true) || !isset(RSVP[$status])) {
        flash('Účast může potvrdit jen vlastník za svou jednotku.', 'error');
    } else {
        $proxy = $status === 'proxy' ? mb_substr(post('proxy_name'), 0, 190) : '';
        q("INSERT INTO event_rsvp (event_id, unit_id, user_id, status, proxy_name) VALUES (?,?,?,?,?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET user_id = excluded.user_id, status = excluded.status, proxy_name = excluded.proxy_name, updated_at = datetime('now','localtime')", [$id, $unitId, $u['id'], $status, $proxy]);
        grant_event_sync($id, $unitId);   // jiný zmocněnec nebo vlastní účast: potvrzení výboru přestává platit
        flash('Děkujeme, účast je zaznamenaná. Do dne konání ji můžete změnit.');
    }
    redirect(function_exists('assembly_event_path') ? assembly_event_path($id) : '/terminy/' . $id);
});
