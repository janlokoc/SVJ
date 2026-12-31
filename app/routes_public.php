<?php
declare(strict_types=1);

/**
 * Osobní přehled pro přihlášeného obyvatele na úvodní stránce: jen to, co se ho týká a na co má reagovat.
 * Každá položka: [text, podrobnost, odkaz, naléhavé]. Prázdné položky se nevrací.
 */
function home_for_me(): array
{
    $u = user();
    if (!$u) {
        return [];
    }
    $out = [];
    if ($u['role'] === 'admin' && empty($GLOBALS['DEMO']) && !letter_unclaimed() && !start_launched() && !(function_exists('obor') && obor() !== '')) {
        $st = start_summary();
        $out[] = ['Dokončete spuštění webu', $st['from'] === '' ? 'Zatím o něm sousedé nevědí' : 'Krok ' . $st['index'] . ' z ' . $st['total'] . ': ' . START_PHASES[$st['current']], '/admin/start', false];
    }
    $units = my_unit_ids();
    $in = $units ? implode(',', array_map('intval', $units)) : '0';
    if (feature_on('hlasovani') && $units && (user()['kind'] ?? 'owner') !== 'tenant') {   // nájemník hlasovat nemůže (hlasují vlastníci za své jednotky)
        foreach (all("SELECT p.id, p.title, p.closes_at FROM polls p WHERE p.published = 1 AND p.online = 1 AND p.opens_at <= ? AND p.closes_at >= ?
            AND (SELECT COUNT(DISTINCT v.unit_id) FROM poll_items i JOIN poll_votes v ON v.item_id = i.id WHERE i.poll_id = p.id AND v.unit_id IN ($in)) < ? ORDER BY p.closes_at LIMIT 3", [date('Y-m-d'), date('Y-m-d'), count($units)]) as $p) {
            $out[] = ['Hlasování čeká na Váš hlas', $p['title'] . ' · do ' . cz_date($p['closes_at']), '/hlasovani/' . $p['id'] . '#hlasovat', true];   // rovnou na formulář
        }
    }
    foreach (feature_on('hlasovani') ? array_slice(grant_polls_waiting((int) $u['id']), 0, 3) : [] as $p) {   // hlas v zastoupení (app/ext/zmocneni_lib.php)
        $out[] = ['Hlasování čeká na Váš hlas v zastoupení', $p['title'] . ' · do ' . cz_date($p['closes_at']), '/hlasovani/' . $p['id'] . '#hlasovat', true];
    }
    // Účast potvrzuje jen vlastník; kdo má víc jednotek, odpovídá za každou zvlášť (12/2026).
    if ($units && ($u['kind'] ?? 'owner') !== 'tenant' && ($ev = one("SELECT * FROM events WHERE rsvp = 1 AND event_date >= date('now','localtime') ORDER BY event_date LIMIT 1"))
        && (int) val("SELECT COUNT(*) FROM event_rsvp WHERE event_id = ? AND unit_id IN ($in)", [$ev['id']]) < count($units)) {
        $out[] = ['Dejte vědět, zda přijdete', $ev['title'] . ' · ' . cz_date($ev['event_date']), '/terminy/' . $ev['id'], true];
    }
    if ($units && function_exists('obor') && obor_live() && ($due = (float) val("SELECT SUM(-balance) FROM unit_accounts WHERE balance < 0 AND unit_id IN ($in)")) > 0) {   // web spolku: roční platba v Moje členství
        $out[] = [obor() === 'zahradky' ? 'Zaplaťte za parcelu' : 'Zaplaťte členský příspěvek', number_format($due, 0, ',', "\u{a0}") . "\u{a0}Kč", '/clenstvi', true];
    }
    if (feature_on('platby') && plan_has('platby') && $units && pay_debt_visible($u)) {   // nájemník výzvu k doplacení nedostává
        // Stav z účetnictví + platby z banky po dni stavu (jako na stránce Platby a zálohy).
        $bank = bank_paid_since();
        $debt = 0.0;
        foreach (all("SELECT unit_id, balance FROM unit_accounts WHERE unit_id IN ($in)") as $a) {
            $debt += max(0.0, -((float) $a['balance'] + ($bank[(int) $a['unit_id']] ?? 0)));
        }
        if ($debt > 0) {
            $out[] = ['Nedoplatek na zálohách', number_format($debt, 0, ',', "\u{a0}") . "\u{a0}Kč – uhradíte načtením QR kódu", '/platby', true];
        }
    }
    if (feature_on('ankety') && plan_state('ankety') !== 'available') {
        foreach (all("SELECT s.id, s.title, s.closes_at FROM surveys s WHERE s.published = 1 AND (s.closes_at = '' OR s.closes_at >= ?)
            AND NOT EXISTS (SELECT 1 FROM survey_answers a WHERE a.survey_id = s.id AND a.user_id = ?) ORDER BY s.id DESC LIMIT 3", [date('Y-m-d'), $u['id']]) as $s) {
            $out[] = ['Anketa čeká na Vaši odpověď', $s['title'] . ($s['closes_at'] !== '' ? ' · do ' . cz_date($s['closes_at']) : ''), '/ankety', false];
        }
    }
    if ($units && plan_has('vyuctovani') && function_exists('modf_items_for_user')
        && ($n = count(array_filter(modf_items_for_user($u), fn($i) => $i['confirmed_at'] === '')))) {
        $out[] = ['Potvrďte převzetí vyúčtování', $n === 1 ? 'Výbor Vám doručil vyúčtování služeb' : 'Nepotvrzená vyúčtování: ' . $n, '/vyuctovani', false];
    }
    if (function_exists('listing_enabled') && listing_enabled()
        && ($n = array_sum(array_map(fn($l) => listing_inquiry_counts((int) $l['id'])['new'], listing_mine($u))))) {
        $out[] = ['Zájemce o Váš inzerát', $n === 1 ? '1 nová zpráva' : 'Nové zprávy: ' . $n, '/inzeraty', false];
    }
    if (feature_on('zpravy') && ($n = (int) val('SELECT COUNT(*) FROM messages WHERE to_id = ? AND read_at IS NULL', [$u['id']]))) {
        $out[] = ['Nové zprávy od sousedů', $n . ($n === 1 ? ' nepřečtená zpráva' : ($n < 5 ? ' nepřečtené zprávy' : ' nepřečtených zpráv')), '/zpravy', false];
    }
    if (feature_on('zavady')) {
        array_push($out, ...ticket_home_items((int) $u['id']));   // skutečné stavy („1 nové, 1 se řeší“) a co výbor naposledy udělal
    }
    if ($units && function_exists('stitky_in_use') && stitky_in_use() && stitky_pref_missing($units)) {
        $out[] = ['Co má být na Vašem zvonku?', 'Jméno, vlastní text, nebo jen číslo bytu – rozhodněte sami', '/muj-ucet#zvonek', false];
    }
    return $out;
}

$route('GET', '/', function () {
    $v = vis_sql();
    render('home', [
        'title' => null,
        'posts' => aif_tr_apply('post', all("SELECT * FROM posts WHERE $v AND published_at <= date('now','localtime') ORDER BY pinned DESC, published_at DESC, id DESC LIMIT 4")),
        'event' => aif_tr_one('event', one("SELECT * FROM events WHERE event_date >= date('now','localtime') ORDER BY event_date LIMIT 1")),
        'emergency' => all("SELECT * FROM contacts WHERE grp = 'havarie' ORDER BY sort, id"),
        'counts' => array_column(all('SELECT category, COUNT(*) c FROM documents WHERE ' . doc_scope_sql() . ' GROUP BY category'), 'c', 'category'),
        'mine' => home_for_me(),
    ]);
});

$route('GET', '/aktuality', function () {
    $v = vis_sql();
    $posts = aif_tr_apply('post', all("SELECT * FROM posts WHERE $v AND published_at <= date('now','localtime') ORDER BY pinned DESC, published_at DESC, id DESC"));
    render('posts', ['title' => 'Aktuality', 'posts' => $posts]);
});

$route('GET', '/aktuality/(\d+)', function (int $id) {
    $post = one('SELECT * FROM posts WHERE id = ?', [$id]) ?? not_found();
    if (!is_admin() && $post['published_at'] > date('Y-m-d')) {
        not_found();
    }
    if ($post['visibility'] === 'residents') {
        require_login();
        if (!empty($post['owners_only']) && viewer_is_tenant()) {
            not_found();   // „Jen vlastníci“: nájemník aktualitu nevidí
        }
    }
    $post = aif_tr_one('post', $post);   // AI blok F: strojový překlad do jazyka stránky (uložený, bez volání AI)
    render('post', ['title' => $post['title'], 'post' => $post, 'docs' => post_documents($id)]);
});

$route('GET', '/dokumenty', function () {
    $cat = (string) ($_GET['kategorie'] ?? '');
    if (!isset(CATEGORIES[$cat])) {
        $cat = '';
    }
    $search = trim((string) ($_GET['q'] ?? ''));
    $where = [doc_scope_sql()];
    $params = [];
    if ($cat) {
        $where[] = 'category = ?';
        $params[] = $cat;
    }
    if ($search !== '') {
        $where[] = "(title LIKE ? ESCAPE '!' OR original_name LIKE ? ESCAPE '!')";
        $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        array_push($params, $like, $like);
    }
    $sql = 'SELECT * FROM documents WHERE ' . implode(' AND ', $where) . ' ORDER BY doc_date IS NULL, doc_date DESC, title';
    $groups = [];
    foreach (all($sql, $params) as $d) {
        $groups[$d['category']][] = $d;
    }
    $hidden = user() ? 0 : (int) val("SELECT COUNT(*) FROM documents WHERE visibility = 'residents' AND unit_id IS NULL");
    render('documents', ['title' => 'Dokumenty', 'groups' => $groups, 'cat' => $cat, 'search' => $search, 'hidden' => $hidden]);
});

$route('GET', '/soubor/(\d+)', function (int $id) {
    $d = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    if ($d['visibility'] === 'residents' || $d['unit_id']) {
        require_login();
    }
    if (!can_open_document($d)) {
        not_found();   // dokument jiné jednotky
    }
    if (!$d['filename']) {
        // Dokument převzatý ze starého webu, jehož soubor se zatím nepodařilo stáhnout: odkaz na originál (bez interní značky).
        $d['external_url'] = preg_replace(['~^failed:~', '~^https-failed://~'], ['', 'https://'], (string) $d['external_url']);
        if ($d['external_url'] && preg_match('~^https?://~i', $d['external_url'])) {
            if (isset($_GET['nahled'])) {
                // Soubor uložený jinde: v aplikaci z plochy by přesměrování nemělo cestu zpět, proto se otevírá v novém okně.
                render('file_view', ['title' => $d['title'], 'd' => $d, 'ext' => '', 'name' => '', 'external' => $d['external_url']]);
                return;
            }
            header('Location: ' . $d['external_url'], true, 302);
            exit;
        }
        not_found();
    }
    $file = UPLOAD_DIR . '/' . basename($d['filename']);
    if (!is_file($file)) {
        not_found();
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $name = $d['original_name'] ?: $d['title'] . '.' . $ext;
    // Náhled uvnitř webu: když je web otevřený z plochy tabletu nebo telefonu jako aplikace, prohlížeč u samotného souboru
    // nenabídne cestu zpět. Stránka s náhledem má menu webu i tlačítko Zpět.
    if (isset($_GET['nahled']) && isset($inline[$ext])) {
        render('file_view', ['title' => $d['title'], 'd' => $d, 'ext' => $ext, 'name' => $name]);
        return;
    }
    header_remove('Content-Security-Policy');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('X-Frame-Options: SAMEORIGIN');
    header('Content-Disposition: ' . (isset($inline[$ext]) && !isset($_GET['stahnout']) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . filesize($file));
    file_cache($d['visibility'] === 'public' && !$d['unit_id']);
    readfile($file);
});

$route('GET', '/kontakty', function () {
    // Výbor z účtů s funkcí (board_people převede i ruční kontakty výboru); telefon a e-mail jen ty, které výbor zveřejnil.
    $people = board_people();
    $groups = [];
    foreach (all('SELECT * FROM contacts ORDER BY sort, id') as $c) {
        $groups[$c['grp']][] = $c;
    }
    render('contacts', ['title' => 'Kontakty', 'groups' => $groups, 'board' => contacts_board($people, $groups['vybor'] ?? [])]);
});

$route('GET', '/prihlaseni', function () {
    if (user()) {
        redirect('/');
    }
    render('login', ['title' => 'Přihlášení', 'email' => '']);
});

$route('POST', '/prihlaseni', function () {
    $email = post('email');
    if (login_blocked($email)) {
        flash('Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.', 'error');
        redirect('/prihlaseni');
    }
    $u = one('SELECT * FROM users WHERE email = ? AND active = 1', [$email]);
    // Hash se ověřuje i pro neexistující účet, aby odezva neprozradila, které e-maily jsou registrované.
    $hash = $u['password_hash'] ?? '$2y$10$5iGzRBULwQkdHVH7LcQeruy9PLnpzCeVdDqlNNyrbTAr6ZReT.NXy';
    if (!password_verify((string) ($_POST['password'] ?? ''), $hash) || !$u) {
        login_failed($email);
        http_response_code(422);
        render('login', ['title' => 'Přihlášení', 'email' => $email, 'error' => 'Nesprávný e-mail nebo heslo.']);
        return;
    }
    $after = $_SESSION['after_login'] ?? null;
    if ($u['totp_enabled']) {
        session_regenerate_id(true);
        $old = $_SESSION['old_input'] ?? null;
        $_SESSION = ['t' => TENANT, 'pending' => ['uid' => (int) $u['id'], 'at' => time(), 'after' => $after]];
        if ($old && (int) $old['owner'] === (int) $u['id']) {
            $_SESSION['old_input'] = $old;   // rozepsaný text počká i přes ověření kódem z aplikace
        }
        redirect('/prihlaseni/overeni');
    }
    finish_login($u, $after);
});

// Přihlášení z webu služby (spolecnyweb.cz/prihlaseni): heslo už ověřil web služby, sem přijde jednorázový odkaz (2 minuty).
// Dvoufázové ověření platí dál – kdo ho má zapnuté, zadá tu ještě kód z aplikace (stejně jako po zadání hesla tady).
$route('GET', '/prihlaseni/predani/([a-f0-9]{64})', function (string $token) {
    $uid = function_exists('site_login_take') ? site_login_take($token, TENANT) : null;
    $u = $uid ? one('SELECT * FROM users WHERE id = ? AND active = 1', [$uid]) : null;
    if (!$u) {
        flash('Odkaz pro přihlášení už neplatí. Přihlaste se prosím e-mailem a heslem.', 'info');
        redirect('/prihlaseni');
    }
    if ($u['totp_enabled']) {
        session_regenerate_id(true);
        $_SESSION = ['t' => TENANT, 'pending' => ['uid' => (int) $u['id'], 'at' => time(), 'after' => null]];
        redirect('/prihlaseni/overeni');
    }
    finish_login($u, null);
});
$verify = function () {
    $pending = $_SESSION['pending'] ?? null;
    $u = $pending && time() - $pending['at'] < 300 ? one('SELECT * FROM users WHERE id = ? AND active = 1 AND totp_enabled = 1', [$pending['uid']]) : null;
    if (!$u) {
        unset($_SESSION['pending']);
        redirect('/prihlaseni');
    }
    $error = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        if (login_blocked($u['email'])) {
            unset($_SESSION['pending']);
            flash('Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.', 'error');
            redirect('/prihlaseni');
        }
        $step = totp_verify((string) $u['totp_secret'], post('code'), (int) $u['totp_last']);
        if ($step !== null) {
            q('UPDATE users SET totp_last = ? WHERE id = ?', [$step, $u['id']]);
            finish_login($u, $pending['after']);
        }
        login_failed($u['email'], 'login_2fa_failed');
        $error = 'Kód není správný nebo už vypršel. Zadejte aktuální kód z aplikace.';
        http_response_code(422);
    }
    render('verify', ['title' => 'Ověření přihlášení', 'error' => $error]);
};
$route('GET', '/prihlaseni/overeni', $verify);
$route('POST', '/prihlaseni/overeni', $verify);

$route('POST', '/odhlaseni', function () {
    audit(support_mode() ? 'support_logout' : 'logout');
    apns_logout();   // aplikace v iPhonu: po odhlášení už na toto zařízení nic nechodí
    $_SESSION = [];
    session_regenerate_id(true);
    flash('Byli jste odhlášeni.');
    redirect('/');
});

$setup = function () {
    if ((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) {
        not_found();
    }
    $code = setup_code();
    $data = ['title' => 'První spuštění', 'name' => post('name'), 'email' => post('email'), 'errors' => []];
    if ($GLOBALS['METHOD'] === 'POST') {
        $pass = (string) ($_POST['password'] ?? '');
        if (login_blocked('')) {
            $data['errors'][] = 'Příliš mnoho pokusů. Zkuste to znovu za 15 minut.';
        } elseif (!hash_equals($code, strtoupper(preg_replace('/[^A-Za-z0-9]/', '', post('code'))))) {
            login_failed('', 'setup_code_failed');
            $data['errors'][] = 'Instalační kód není správný.';
        }
        if ($data['name'] === '') {
            $data['errors'][] = 'Vyplňte jméno.';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $data['errors'][] = 'Zadejte platný e-mail.';
        }
        if ($problem = password_problem($pass, $data['email'], $data['name'])) {
            $data['errors'][] = $problem;
        }
        if (!$data['errors']) {
            q("INSERT INTO users (email, name, password_hash, role) VALUES (?,?,?,'admin')", [$data['email'], $data['name'], password_hash($pass, PASSWORD_DEFAULT)]);
            $new = one('SELECT * FROM users WHERE id = ?', [(int) db()->lastInsertId()]);
            q("INSERT INTO settings (`key`, value) VALUES ('site_url', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [rtrim(absolute_url('/'), '/')]);
            array_map('unlink', glob(STORAGE_DIR . '/instalacni-kod-*.txt'));
            login_user($new);
            audit('setup', $new['email']);
            flash('Účet správce je vytvořen. Vítejte v administraci.');
            redirect('/admin');
        }
        http_response_code(422);
    }
    render('setup', $data);
};
$route('GET', '/instalace', $setup);
$route('POST', '/instalace', $setup);

// ---------- Přijetí pozvánky ----------

$acceptInvite = function (string $token) {
    $inv = one("SELECT * FROM users WHERE invite_hash = ? AND password_hash = ? AND active = 1 AND invite_expires >= datetime('now','localtime')", [hash('sha256', $token), NO_PASSWORD]);
    if (!$inv) {
        http_response_code(404);
        render('error', ['title' => 'Pozvánka neplatí', 'message' => 'Odkaz už byl použit, nebo vypršel. Pokud jste si heslo už nastavili, stačí se přihlásit. Jinak si nechte poslat nový odkaz.',
            'action' => ['/prihlaseni', 'Přihlásit se'], 'action2' => ['/zapomenute-heslo', 'Poslat nový odkaz']]);
        return;
    }
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $pass = (string) ($_POST['password'] ?? '');
        if ($problem = password_problem($pass, $inv['email'], $inv['name'])) {
            $errors[] = $problem;
        }
        if ($pass !== (string) ($_POST['password2'] ?? '')) {
            $errors[] = 'Hesla se neshodují.';
        }
        if (!$errors) {
            q("UPDATE users SET password_hash = ?, invite_hash = NULL, invite_expires = NULL, last_login_at = datetime('now','localtime') WHERE id = ?", [password_hash($pass, PASSWORD_DEFAULT), $inv['id']]);
            login_user(one('SELECT * FROM users WHERE id = ?', [$inv['id']]));
            audit('invite_accepted', $inv['email']);
            // Web připravený za výbor (app/ext/priprava_lib.php): pozvánka přišla na e-mail zakladatele, tím je e-mail ověřený a web veřejný.
            $vp = explode('|', setting('verify_pending') . '|');
            if ($vp[0] !== '' && strcasecmp($vp[1], (string) $inv['email']) === 0) {
                q("DELETE FROM settings WHERE `key` = 'verify_pending'");
                setting('__reset');
                audit('signup_verified', $inv['email'] . ' (pozvánka po přípravě webu)');
                if ($inv['role'] === 'admin' && !start_launched()) {   // zakladatel pokračuje tam, kde web připravuje; uvítání je pro sousedy
                    flash(start_verified_message());
                    redirect('/admin/start');
                }
            }
            redirect('/vitejte');
        }
        http_response_code(422);
    }
    render('invite', ['title' => 'Pozvánka', 'inv' => $inv, 'errors' => $errors, 'token' => $token, 'founder' => founder_pending($inv) !== null,
        'unitNames' => array_map('unit_name', all('SELECT un.* FROM units un JOIN user_units uu ON uu.unit_id = un.id WHERE uu.user_id = ?', [$inv['id']]))]);
};
$route('GET', '/pozvanka/([a-f0-9]{64})', $acceptInvite);
$route('POST', '/pozvanka/([a-f0-9]{64})', $acceptInvite);

// ---------- Sledování e-mailů ----------

$route('GET', '/e/([a-f0-9]{32})\.gif', function ($token) {
    q("UPDATE mailing_recipients SET opened_at = COALESCE(opened_at, datetime('now','localtime')) WHERE token = ?", [(string) $token]);
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, private');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
});

$route('GET', '/e/([a-f0-9]{32})', function ($token) {
    q("UPDATE mailing_recipients SET clicked_at = COALESCE(clicked_at, datetime('now','localtime')), opened_at = COALESCE(opened_at, datetime('now','localtime')) WHERE token = ?", [(string) $token]);
    // Přesměrování jen na stránky tohoto webu, nikdy na cizí adresu.
    $to = $_GET['u'] ?? '/';
    redirect(is_string($to) && preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $to) ? $to : '/');
});

// ---------- Zapomenuté heslo ----------

$forgot = function () {
    if (user()) {
        redirect('/muj-ucet');
    }
    $mailReady = (bool) filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL);
    $done = false;
    if ($GLOBALS['METHOD'] === 'POST' && $mailReady) {
        // Nejvýše 5 žádostí za 15 minut z jedné adresy; odpověď je vždy stejná, aby nešlo zjišťovat, kdo má na webu účet.
        q('DELETE FROM login_attempts WHERE at < ?', [time() - 900]);
        if ((int) val("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email = '#reset'", [client_ip()]) >= 5) {
            flash('Příliš mnoho žádostí. Zkuste to prosím znovu za 15 minut.', 'error');
            redirect('/zapomenute-heslo');
        }
        q("INSERT INTO login_attempts (ip, at, email) VALUES (?,?,'#reset')", [client_ip(), time()]);
        $u = one('SELECT * FROM users WHERE email = ? AND active = 1', [post('email')]);
        if ($u) {
            send_password_reset($u);
            audit('password_reset_requested', $u['email'], (int) $u['id']);
        }
        $done = true;
    }
    render('forgot', ['title' => 'Zapomenuté heslo', 'mailReady' => $mailReady, 'done' => $done]);
};
$route('GET', '/zapomenute-heslo', $forgot);
$route('POST', '/zapomenute-heslo', $forgot);

$resetPassword = function (string $token) {
    $u = one("SELECT * FROM users WHERE invite_hash = ? AND password_hash <> ? AND active = 1 AND invite_expires >= datetime('now','localtime')", [hash('sha256', $token), NO_PASSWORD]);
    if (!$u) {
        http_response_code(404);
        render('error', ['title' => 'Odkaz neplatí', 'message' => 'Odkaz na nové heslo už byl použit nebo vypršel (platí jednu hodinu).',
            'action' => ['/zapomenute-heslo', 'Poslat nový odkaz'], 'action2' => ['/prihlaseni', 'Přihlásit se']]);
        return;
    }
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $pass = (string) ($_POST['password'] ?? '');
        if ($problem = password_problem($pass, $u['email'], $u['name'])) {
            $errors[] = $problem;
        }
        if ($pass !== (string) ($_POST['password2'] ?? '')) {
            $errors[] = 'Hesla se neshodují.';
        }
        if (!$errors) {
            // Nové heslo zruší všechna dosavadní přihlášení. Dvoufázové ověření zůstává zapnuté.
            q('UPDATE users SET password_hash = ?, must_change_password = 0, invite_hash = NULL, invite_expires = NULL WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            q('DELETE FROM login_attempts WHERE email = ?', [mb_strtolower($u['email'])]);
            audit('password_reset_done', $u['email'], (int) $u['id']);
            send_mail($u['email'], 'Heslo na webu ' . site('name') . ' bylo změněno', "Dobrý den,\n\nheslo k Vašemu účtu na webu " . site('name') . " bylo právě změněno přes odkaz ze zapomenutého hesla.\n\nPokud jste to nebyli Vy, obraťte se hned na výbor SVJ.\n");
            // Rovnou přihlásit jako po pozvánce; se zapnutým dvoufázovým ověřením až po kódu z aplikace.
            redirect(password_reset_login(one('SELECT * FROM users WHERE id = ?', [$u['id']])));
        }
        http_response_code(422);
    }
    render('reset', ['title' => 'Nové heslo', 'u' => $u, 'errors' => $errors, 'token' => $token]);
};
$route('GET', '/obnova-hesla/([a-f0-9]{64})', $resetPassword);
$route('POST', '/obnova-hesla/([a-f0-9]{64})', $resetPassword);

// ---------- Logo společenství ----------

// Popis webu pro telefon: díky němu jde web „přidat na plochu“ a otevírat jako aplikaci.
$route('GET', '/manifest.webmanifest', function () {
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    $color = LOOK_COLORS[site_look_used()] ?? LOOK_COLORS['les'];   // barva, kterou web opravdu používá (Zdarma = Les)
    echo json_encode(['name' => site('name'), 'short_name' => mb_substr(site('title'), 0, 12), 'start_url' => url('/'), 'scope' => url('/'), 'display' => 'standalone', 'lang' => 'cs',
        'background_color' => '#ffffff', 'theme_color' => $color,
        'icons' => [['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']]],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});
$route('GET', '/logo', function () {
    $file = site_logo_used();
    if (!preg_match('/^[a-f0-9]{32}\.(png|jpe?g)$/', $file) || !is_file(UPLOAD_DIR . '/' . $file)) {
        not_found();
    }
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('Content-Type: ' . (str_ends_with($file, 'png') ? 'image/png' : 'image/jpeg'));
    header('Cache-Control: public, max-age=86400');
    readfile(UPLOAD_DIR . '/' . $file);
});

// ---------- Přepnutí jazyka ----------

$route('GET', '/jazyk/([a-z]{2})', function ($lang) {
    if (isset(LANGS[(string) $lang])) {
        setcookie('svj_lang', (string) $lang, ['expires' => time() + 365 * 86400, 'path' => ($GLOBALS['BASE'] ?? '') . '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
    }
    // Zpět na stránku, odkud návštěvník přišel (jen v rámci tohoto webu).
    $back = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    $base = (string) ($GLOBALS['BASE'] ?? '');
    $back = $base !== '' && str_starts_with($back, $base) ? substr($back, strlen($base)) : $back;
    redirect(preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $back) && !str_starts_with($back, '/jazyk') ? $back : '/');
});
