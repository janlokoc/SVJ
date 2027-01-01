<?php
declare(strict_types=1);

// Správa skutečného webu jiného oboru než SVJ (app/ext/oborweb_lib.php). Stránky ke čtení jsou v routes_obory.php; CSRF hlídá index.php.
if (!function_exists('obor') || !obor_live()) {
    return;
}
$owKind = obor();
$owView = fn(string $view, array $x) => render('ext/obory/' . $view, $x + ['kind' => $owKind, 'o' => OBORY[$owKind], 'errors' => []]);

// ---------- Členové ----------

$owInvite = function (int $unitId, array $m): string {   // pozvánka členovi; vrací větu pro správce
    if ($m['email'] === '') {
        return '';
    }
    [, $how, $link] = unit_owner_invite($unitId, $m['name'], $m['email']);
    return match ($how) {
        'invite' => ' Pozvánka na web odešla na ' . $m['email'] . '.',
        'link' => ' E-mail se nepodařilo odeslat. Předejte členovi tento odkaz: ' . $link,
        default => ' Účet ' . $m['email'] . ' už na webu je, propojili jsme ho s členem.',
    };
};
$owMember = function (int $id = 0) use ($owKind, $owView, $owInvite) {
    require_admin();
    $row = $id ? (one('SELECT * FROM units WHERE id = ?', [$id]) ?? not_found()) : null;
    $m = ['number' => $row['number'] ?? ($owKind === 'zahradky' ? '' : obor_next_number()), 'name' => $row['owner_note'] ?? '', 'address' => $row['owner_contact'] ?? '', 'note' => $row['note'] ?? '', 'email' => '',
        'area' => isset($row['area']) ? str_replace('.', ',', (string) (float) $row['area']) : ''];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $in = array_map(fn($k) => post($k), array_combine(array_keys($m), array_keys($m)));
        [$clean, $errors] = obor_member_check($owKind, $in, $id);
        if (!$errors && $clean['email'] !== '' && ($err = unit_owner_invite_error($clean['name'], $clean['email']))) {
            $errors[] = $err;
        }
        if (!$errors) {
            $saved = obor_member_save($owKind, $clean, $id);
            flash(($id ? 'Údaje člena jsou uložené.' : 'Člen je v seznamu.') . $owInvite($saved, $clean));
            redirect(!$id && post('dalsi') !== '' ? '/admin/clenove/novy' : '/admin/clenove');
        }
        $m = $in;
        http_response_code(422);
    }
    $owView('clen', ['title' => $id ? 'Člen ' . $m['name'] : 'Nový člen', 'id' => $id, 'm' => $m, 'errors' => $errors, 'accounts' => $id ? obor_member_accounts()[$id] ?? [] : []]);
};
$route('GET', '/admin/clenove/novy', fn() => $owMember());
$route('POST', '/admin/clenove/novy', fn() => $owMember());
$route('GET', '/admin/clenove/(\d+)', $owMember);
$route('POST', '/admin/clenove/(\d+)', $owMember);
$route('POST', '/admin/clenove/(\d+)/smazat', function (int $id) use ($owKind) {
    require_admin();
    $row = one('SELECT * FROM units WHERE id = ?', [$id]) ?? not_found();
    if ((int) val('SELECT COUNT(*) FROM poll_votes v JOIN poll_items i ON i.id = v.item_id JOIN polls p ON p.id = i.poll_id WHERE v.unit_id = ? AND p.closes_at >= ?', [$id, date('Y-m-d')])) {
        flash('Člen hlasoval v rozhodnutí, které ještě běží. Odebrat ho půjde po konci lhůty.', 'error');
        redirect('/admin/clenove/' . $id);
    }
    obor_member_delete($owKind, $id);
    flash('Člen ' . $row['owner_note'] . ' už v seznamu není.');
    redirect('/admin/clenove');
});
// Vedení webu: další člen výboru dostane správu, nebo o ni přijde. Poslední správce ji vzít sám sobě nemůže.
$route('POST', '/admin/clenove/(\d+)/vedeni', function (int $id) {
    $me = require_admin();
    $uid = (int) post('user_id');
    $u = one('SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.id = ? AND uu.unit_id = ?', [$uid, $id]) ?? not_found();
    if ($uid === (int) $me['id']) {
        flash('Svou vlastní správu si odebrat nemůžete.', 'error');
    } elseif ($u['role'] === 'admin') {
        q("UPDATE users SET role = 'resident' WHERE id = ?", [$uid]);
        flash($u['name'] . ' už web nespravuje.');
    } elseif ($limit = plan_limit_error('admins')) {
        flash($limit, 'error');
    } else {
        q("UPDATE users SET role = 'admin' WHERE id = ? AND active = 1", [$uid]);
        flash($u['name'] . ' teď může web spravovat.');
    }
    redirect('/admin/clenove/' . $id);
});
$route('POST', '/admin/clenove/(\d+)/pozvanka', function (int $id) {
    require_admin();
    $u = one('SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.id = ? AND uu.unit_id = ? AND u.active = 1', [(int) post('user_id'), $id]) ?? not_found();
    if ($u['password_hash'] !== NO_PASSWORD) {
        flash('Účet už je aktivní, pozvánku nepotřebuje.', 'info');
        redirect('/admin/clenove/' . $id);
    }
    [$sent, $link] = send_account_invite($u);
    flash($sent ? 'Pozvánka odešla na ' . $u['email'] . '.' : 'E-mail se nepodařilo odeslat. Předejte členovi tento odkaz: ' . $link, $sent ? 'ok' : 'error');
    redirect('/admin/clenove/' . $id);
});
$owImport = function () use ($owKind, $owView) {
    require_admin();
    $text = $GLOBALS['METHOD'] === 'POST' ? mb_substr((string) ($_POST['text'] ?? ''), 0, 60000) : '';
    $rows = $text !== '' ? obor_import_parse($owKind, $text) : [];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $bad = array_filter($rows, fn($r) => $r[2] !== []);
        $mails = array_values(array_filter(array_map(fn($r) => $r[1]['email'], $rows)));
        $new = count(array_filter($mails, fn($e) => !val('SELECT 1 FROM users WHERE email = ?', [$e])));
        if (!$rows) {
            $errors[] = 'Vložte aspoň jeden řádek se jménem.';
        } elseif (count($rows) > OBOR_IMPORT_MAX) {
            $errors[] = 'Najednou jde vložit nejvýš ' . OBOR_IMPORT_MAX . ' členů. Rozdělte prosím seznam.';
        } elseif ($bad) {
            $errors[] = 'Opravte prosím označené řádky. Zatím jsme nic neuložili.';
        } elseif ($new && ($limit = plan_limit_error('users', $new))) {
            $errors[] = $limit;
        } elseif (post('ulozit') !== '') {
            foreach ($rows as [, $m]) {
                $id = obor_member_save($owKind, $m);
                if ($m['email'] !== '' && unit_owner_invite_error($m['name'], $m['email']) === null) {
                    unit_owner_invite($id, $m['name'], $m['email']);
                }
            }
            flash('Do seznamu přibylo: ' . cz_plural(count($rows), 'člen', 'členové', 'členů') . '.' . ($mails ? ' Pozvánek e-mailem: ' . count($mails) . '.' : ''));
            redirect('/admin/clenove');
        }
        $errors && http_response_code(422);
    }
    $owView('clenove_import', ['title' => 'Vložit seznam členů', 'text' => $text, 'rows' => $rows, 'errors' => $errors]);
};
$route('GET', '/admin/clenove/vlozit', $owImport);
$route('POST', '/admin/clenove/vlozit', $owImport);

/** Nahrané soubory z formuláře: [[název, data], …], nebo věta s chybou. */
$owFiles = function (): array|string {
    $files = [];
    foreach (uploaded_list('soubor') as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return 'Soubor „' . $f['name'] . '“ se nepodařilo nahrát, nejspíš je moc velký (limit serveru je ' . ini_get('upload_max_filesize') . ').';
        }
        $files[] = [basename(str_replace('\\', '/', (string) $f['name'])), (string) file_get_contents($f['tmp_name'])];
    }
    return $files;
};
/** Čtení po jednom souboru si stránka říká sama a chce JSON; bez skriptů přijde celá stránka. */
$owJson = function (array $r): void {
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(isset($r['error']) ? ['error' => shop_text($r['error'])] : $r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
        exit;
    }
};
$route('POST', '/admin/clenove/precist', function () use ($owKind, $owView, $owFiles, $owJson) {
    require_admin();
    @set_time_limit(120);
    $files = $owFiles();
    $r = is_string($files) ? ['error' => $files] : obor_ai_members($owKind, $files);
    $owJson($r);
    if (isset($r['error'])) {
        flash(shop_text($r['error']), 'error');
        redirect('/admin/clenove/vlozit');
    }
    $GLOBALS['OBOR_AI_READ'] = $r['count'];
    $owView('clenove_import', ['title' => 'Vložit seznam členů', 'text' => $r['text'], 'rows' => obor_import_parse($owKind, $r['text'])]);
});

// ---------- Schůze a akce ----------

$owEvent = function (int $id = 0) use ($owKind, $owView) {
    $me = require_admin();
    $meeting = $id || ($_GET['druh'] ?? '') !== 'akce';
    $ev = $id ? (one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found())
        : ['id' => 0, 'title' => $meeting ? OBORY[$owKind]['meeting'] : '', 'event_date' => '', 'event_time' => '', 'place' => '', 'note' => '', 'rsvp' => $meeting ? 1 : 0, 'program' => $meeting ? obor_program($owKind) : ''];
    $docs = $id ? array_map('intval', array_column(all('SELECT document_id FROM event_documents WHERE event_id = ?', [$id]), 'document_id')) : [];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $ev = array_merge($ev, ['title' => mb_substr(post('title'), 0, 200), 'event_date' => post('event_date'), 'event_time' => post('event_time'), 'place' => mb_substr(post('place'), 0, 200), 'note' => mb_substr(post('note'), 0, 450), 'program' => mb_substr(post('program'), 0, 4000)]);
        $docs = array_map('intval', (array) ($_POST['documents'] ?? []));
        if ($ev['title'] === '') {
            $errors[] = 'Vyplňte název.';
        }
        if (!valid_date($ev['event_date'])) {
            $errors[] = 'Vyplňte datum.';
        }
        if ($ev['event_time'] !== '' && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $ev['event_time'])) {
            $errors[] = 'Čas napište ve tvaru 18:00.';
        }
        if ($ev['rsvp'] && ($ev['event_time'] === '' || $ev['place'] === '')) {
            $errors[] = 'Pozvánka na schůzi musí obsahovat i čas a místo.';
        }
        if (!$errors) {
            $args = [$ev['title'], $ev['event_date'], $ev['event_time'], $ev['place'], $ev['note'], $ev['program']];
            if ($id) {
                q('UPDATE events SET title = ?, event_date = ?, event_time = ?, place = ?, note = ?, program = ? WHERE id = ?', [...$args, $id]);
            } else {
                q('INSERT INTO events (title, event_date, event_time, place, note, program, rsvp) VALUES (?,?,?,?,?,?,?)', [...$args, $ev['rsvp']]);
                $ev['id'] = (int) db()->lastInsertId();
            }
            q('DELETE FROM event_documents WHERE event_id = ?', [$ev['id']]);
            foreach (array_unique($docs) as $docId) {
                if (val('SELECT 1 FROM documents WHERE id = ? AND unit_id IS NULL', [$docId])) {
                    q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [$ev['id'], $docId]);
                }
            }
            $note = isset($_POST['mail']) ? obor_mail_members(...[...obor_event_mail($owKind, $ev), (int) $me['id']]) : ['', true];
            flash(trim('Uloženo. ' . $note[0]), $note[1] ? 'ok' : 'error');
            redirect('/admin/schuze' . ($ev['rsvp'] ? '/' . $ev['id'] : ''));
        }
        http_response_code(422);
    }
    $owView('schuze_form', ['title' => $id ? 'Upravit: ' . $ev['title'] : ($meeting ? ($owKind === 'honebni' ? 'Svolat valnou hromadu' : 'Svolat členskou schůzi') : 'Nová akce'), 'ev' => $ev, 'docs' => $docs, 'errors' => $errors,
        'documents' => all('SELECT id, title, doc_date FROM documents WHERE unit_id IS NULL ORDER BY created_at DESC, id DESC LIMIT 40')]);
};
$route('GET', '/admin/schuze/nova', fn() => $owEvent());
$route('POST', '/admin/schuze/nova', fn() => $owEvent());
$route('GET', '/admin/schuze/(\d+)/upravit', $owEvent);
$route('POST', '/admin/schuze/(\d+)/upravit', $owEvent);
$route('GET', '/admin/schuze/(\d+)', function (int $id) use ($owView) {
    require_admin();
    $meeting = obor_meeting($id) ?? not_found();
    $owView('schuze', ['title' => $meeting['event']['title'], 'meeting' => $meeting, 'live' => true, 'detail' => true]);
});
$route('POST', '/admin/schuze/(\d+)/ucast', function (int $id) {
    $me = require_admin();
    one('SELECT id FROM events WHERE id = ? AND rsvp = 1', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    val('SELECT 1 FROM units WHERE id = ?', [$unitId]) ?: not_found();
    q('DELETE FROM event_rsvp WHERE event_id = ? AND unit_id = ?', [$id, $unitId]);
    if (isset(RSVP[post('status')])) {
        q('INSERT INTO event_rsvp (event_id, unit_id, user_id, status, proxy_name) VALUES (?,?,?,?,?)', [$id, $unitId, $me['id'], post('status'), post('status') === 'proxy' ? mb_substr(post('proxy_name'), 0, 190) : '']);
    }
    redirect('/admin/schuze/' . $id . '#c' . $unitId);
});
$route('POST', '/admin/schuze/(\d+)/pozvat', function (int $id) use ($owKind) {
    $me = require_admin();
    $ev = one('SELECT * FROM events WHERE id = ? AND event_date >= ?', [$id, date('Y-m-d')]) ?? not_found();
    [$note, $ok] = obor_mail_members(...[...obor_event_mail($owKind, $ev), (int) $me['id']]);
    flash($note, $ok ? 'ok' : 'error');
    redirect('/admin/schuze/' . $id);
});
$route('POST', '/admin/schuze/(\d+)/smazat', function (int $id) {
    require_admin();
    q('DELETE FROM events WHERE id = ?', [$id]);
    flash('Smazáno. Členům, kteří už pozvánku dostali, dejte prosím vědět.');
    redirect('/admin/schuze');
});

// Zápis: údaje z pozvánky a prezence doplní web, průběh jednání napíše vedení (AI umí z poznámek). Uloží se jako PDF do Dokumentů.
$owMinutes = function (int $id) use ($owKind, $owView) {
    $me = require_admin();
    $meeting = obor_meeting($id) ?? not_found();
    $ev = $meeting['event'];
    if ($ev['event_date'] > date('Y-m-d')) {
        flash('Zápis půjde napsat v den schůze.', 'info');
        redirect('/admin/schuze/' . $id);
    }
    $keys = ['convened', 'opened', 'chaired', 'written', 'present', 'body'];
    $in = ['convened' => OBORY[$owKind]['board'] . ', pozvánkou na webu a e-mailem', 'opened' => '', 'chaired' => '', 'written' => (string) $me['name'], 'present' => (string) $meeting['present'], 'body' => ''];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        foreach ($keys as $k) {
            $in[$k] = $k === 'body' ? mb_substr(trim((string) ($_POST['body'] ?? '')), 0, 60000) : mb_substr(post($k), 0, 190);
        }
        if (mb_strlen($in['body']) < 10) {
            $errors[] = 'Napište průběh jednání a přijatá usnesení.';
        }
        if (preg_match('/\[(?:doplnit|ověřit):/u', $in['body'])) {
            $errors[] = 'V textu zůstalo místo označené [doplnit: …] nebo [ověřit: …]. Opravte ho, než zápis uložíte.';
        }
        if ($in['present'] !== '' && (!ctype_digit($in['present']) || (int) $in['present'] > $meeting['total'])) {
            $errors[] = 'Přítomné hlasy napište jako číslo, nejvýš ' . $meeting['total'] . '.';
        }
        if (!$errors) {
            $title = 'Zápis: ' . $ev['title'] . ' ' . cz_date($ev['event_date']);
            $f = store_file_data($title . '.pdf', dopis_letter_pdf($title, obor_minutes_text($owKind, $meeting, $in), null, 'Podpis: ______________________')->output());
            if (is_string($f)) {
                $errors[] = $f;
            } else {
                q("INSERT INTO documents (title, category, visibility, doc_date, filename, original_name, size) VALUES (?,'zapisy','residents',?,?,?,?)", [mb_substr($title, 0, 190), $ev['event_date'], $f[0], $f[1], $f[2]]);
                flash('Zápis je v Dokumentech, vidí ho přihlášení členové.');
                redirect('/admin/dokumenty');
            }
        }
        http_response_code(422);
    }
    $owView('zapis', ['title' => 'Zápis: ' . $ev['title'], 'ev' => $ev, 'in' => $in, 'total' => $meeting['total'], 'errors' => $errors]);
};
$route('GET', '/admin/schuze/(\d+)/zapis', $owMinutes);
$route('POST', '/admin/schuze/(\d+)/zapis', $owMinutes);

// ---------- Rozhodnutí mimo schůzi ----------

$owPoll = function () use ($owKind, $owView) {
    $me = require_admin();
    $p = ['title' => post('title'), 'body' => post('body'), 'question' => post('question'), 'closes_at' => post('closes_at') ?: date('Y-m-d', strtotime('+15 days'))];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        if ($p['title'] === '' || $p['question'] === '') {
            $errors[] = 'Vyplňte název a otázku, o které se rozhoduje.';
        }
        if (!valid_date($p['closes_at']) || $p['closes_at'] <= date('Y-m-d')) {
            $errors[] = 'Lhůta musí končit nejdřív zítra.';
        }
        if ($owKind !== 'honebni' && !isset($_POST['stanovy'])) {
            $errors[] = 'Potvrďte, že stanovy rozhodnutí mimo schůzi připouštějí. Bez toho by neplatilo.';
        }
        if (!(int) val('SELECT COUNT(*) FROM units')) {
            $errors[] = 'Nejdřív doplňte seznam členů. Z něj web počítá hlasy.';
        }
        if (!$errors) {
            q('INSERT INTO polls (title, body, opens_at, closes_at, threshold, online, published, created_by) VALUES (?,?,?,?,50,1,1,?)', [mb_substr($p['title'], 0, 200), $p['body'], date('Y-m-d'), $p['closes_at'], $me['id']]);
            $id = (int) db()->lastInsertId();
            q('INSERT INTO poll_items (poll_id, question, sort) VALUES (?,?,1)', [$id, mb_substr($p['question'], 0, 1000)]);
            [$note, $ok] = obor_mail_members(...[...obor_poll_mail($owKind, ['id' => $id] + $p), (int) $me['id']]);
            flash('Rozhodování běží. ' . $note, $ok ? 'ok' : 'error');
            redirect('/admin/rozhodovani');
        }
        http_response_code(422);
    }
    $owView('rozhodovani_form', ['title' => 'Nové rozhodnutí mimo schůzi', 'p' => $p, 'errors' => $errors]);
};
$route('GET', '/admin/rozhodovani/nove', $owPoll);
$route('POST', '/admin/rozhodovani/nove', $owPoll);
// Hlas, který člen dal písemně: vedení ho zapíše do konce lhůty. Hlas odevzdaný členem na webu se tudy změnit nedá.
$route('POST', '/admin/rozhodovani/(\d+)/hlas', function (int $id) {
    $me = require_admin();
    $poll = one('SELECT * FROM polls WHERE id = ? AND event_id IS NULL', [$id]) ?? not_found();
    $item = one('SELECT * FROM poll_items WHERE poll_id = ? AND id = ?', [$id, (int) post('item_id')]) ?? not_found();
    $unit = one('SELECT * FROM units WHERE id = ?', [(int) post('unit_id')]) ?? not_found();
    $old = one('SELECT v.user_id, u.role FROM poll_votes v LEFT JOIN users u ON u.id = v.user_id WHERE v.item_id = ? AND v.unit_id = ?', [$item['id'], $unit['id']]);
    if (poll_state($poll) !== 'open') {
        flash('Lhůta už skončila, hlasy nejde měnit.', 'error');
    } elseif ($old && in_array((int) $unit['id'], user_unit_ids((int) $old['user_id']), true)) {
        flash($unit['owner_note'] . ': člen už hlasoval sám na webu, jeho hlas změnit nejde.', 'error');
    } else {
        q('DELETE FROM poll_votes WHERE item_id = ? AND unit_id = ?', [$item['id'], $unit['id']]);
        if (isset(CHOICES[post('choice')])) {
            q('INSERT INTO poll_votes (item_id, unit_id, user_id, choice) VALUES (?,?,?,?)', [$item['id'], $unit['id'], $me['id'], post('choice')]);
        }
        audit('Zápis hlasu správcem', $poll['title'] . ' · ' . $unit['owner_note'] . ' · ' . (CHOICES[post('choice')] ?? 'smazán'));
        flash('Hlas je zapsaný: ' . $unit['owner_note'] . '.');
    }
    redirect('/admin/rozhodovani#p' . $id);
});

// ---------- Roční platby ----------

if ($owKind !== 'honebni') {
    $owMoney = $owKind === 'zahradky' ? '/admin/parcely' : '/admin/prispevky';
    $route('POST', $owMoney . '/sazby', function () use ($owKind, $owMoney) {
        require_admin();
        foreach ($owKind === 'zahradky' ? ['obor_rate_m2', 'obor_rate_sv', 'obor_rate_el'] : ['obor_fee'] as $k) {
            $v = post($k) === '' ? 0.0 : obor_number(post($k), 100000);
            if ($v === null) {
                flash('Cenu napište jako číslo, například 68 nebo 6,50.', 'error');
                redirect($owMoney);
            }
            moda_setting($k, (string) $v);
        }
        flash('Uloženo. Členům se částka ukáže, až ji předepíšete.');
        redirect($owMoney);
    });
    $route('POST', $owMoney . '/predepsat', function () use ($owKind, $owMoney) {
        require_admin();
        $n = obor_charge($owKind, (int) date('Y'));
        flash('Platba je předepsaná: ' . cz_plural($n, 'člen', 'členové', 'členů') . '. Každý ji vidí po přihlášení v části Moje členství.');
        redirect($owMoney);
    });
    $route('POST', $owMoney . '/(\d+)/zaplaceno', function (int $id) use ($owMoney) {
        require_admin();
        obor_paid($id, post('stav') === '1');
        redirect($owMoney . '#c' . $id);
    });
}
if ($owKind === 'zahradky') {
    $route('POST', '/admin/parcely/fotky', function () use ($owFiles, $owJson) {
        require_admin();
        @set_time_limit(120);
        $files = $owFiles();
        $r = is_string($files) ? ['error' => $files] : obor_ai_meters($files, obor_members());
        $owJson($r);
        if (isset($r['error'])) {
            flash(shop_text($r['error']), 'error');
            redirect('/admin/parcely#fotky');
        }
        $n = count($r['sv']) + count($r['el']);
        $_SESSION['obor_odecet'] = ['date' => date('Y-m-d'), 'sv' => $r['sv'], 'el' => $r['el']];
        flash('Do tabulky jsme doplnili ' . cz_plural($n, 'stav', 'stavy', 'stavů') . '. Porovnejte je s fotkami a uložte.' . ($r['unknown'] ? ' Doplňte ručně: ' . implode('; ', array_slice($r['unknown'], 0, 8)) . '.' : ''), $r['unknown'] ? 'info' : 'ok');
        redirect('/admin/parcely#odecet');
    });
    $route('POST', '/admin/parcely/odecet', function () {
        $me = require_admin();
        $date = post('read_date');
        $rows = [];
        if (!valid_date($date) || $date > date('Y-m-d')) {
            flash('Vyplňte den odečtu, nejpozději dnešní.', 'error');
            redirect('/admin/parcely#odecet');
        }
        foreach (obor_members() as $m) {
            foreach (['sv', 'el'] as $k) {
                $raw = trim((string) ($_POST[$k][$m['id']] ?? ''));
                if ($raw === '') {
                    continue;
                }
                $v = obor_number($raw, 9999999);
                $last = val('SELECT amount FROM readings WHERE unit_id = ? AND kind = ? AND read_date < ? ORDER BY read_date DESC, id DESC LIMIT 1', [$m['id'], $k, $date]);
                if ($v === null || ($last !== false && $v < (float) $last)) {
                    $_SESSION['obor_odecet'] = ['date' => $date, 'sv' => (array) ($_POST['sv'] ?? []), 'el' => (array) ($_POST['el'] ?? [])];
                    flash('Parcela ' . $m['number'] . ': ' . ($v === null ? 'stav měřidla napište jako číslo.' : 'stav je nižší než minule (' . str_replace('.', ',', (string) (float) $last) . '). Nic jsme neuložili.'), 'error');
                    redirect('/admin/parcely#odecet');
                }
                $rows[] = [$m['id'], $k, $v];
            }
        }
        foreach ($rows as [$unitId, $k, $v]) {
            q('DELETE FROM readings WHERE unit_id = ? AND kind = ? AND read_date = ?', [$unitId, $k, $date]);
            q('INSERT INTO readings (unit_id, kind, amount, read_date, user_id) VALUES (?,?,?,?,?)', [$unitId, $k, $v, $date, $me['id']]);
        }
        unset($_SESSION['obor_odecet']);
        flash($rows ? 'Odečet je uložený.' : 'Nic nebylo vyplněné.', $rows ? 'ok' : 'info');
        redirect('/admin/parcely');
    });
}

// ---------- Nastavení ----------

$owSettings = function () use ($owKind, $owView) {
    require_admin();
    $s = ['name' => site('name'), 'address' => setting('address'), 'ico' => setting('ico'), 'account' => setting('account'), 'intro' => setting('intro')];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $s = ['name' => mb_substr(post('name'), 0, 120), 'address' => mb_substr(post('address'), 0, 200), 'ico' => preg_replace('/\s+/', '', post('ico')), 'account' => mb_substr(preg_replace('/\s+/', '', post('account')), 0, 40), 'intro' => mb_substr(post('intro'), 0, 600)];
        if (mb_strlen($s['name']) < 3) {
            $errors[] = 'Vyplňte název.';
        }
        if ($s['ico'] !== '' && ($s['ico'] !== setting('ico'))) {
            $ico = ares_ico($s['ico']);
            if ($ico === null) {
                $errors[] = 'IČO není platné.';
            } elseif (tenant_with_ico($ico, TENANT) !== '') {
                $errors[] = 'Pro toto IČO už jiný web existuje.';
            }
        }
        if ($s['account'] !== '' && cz_iban($s['account']) === null) {
            $errors[] = 'Číslo účtu není platné. Napište ho i s kódem banky, například 19-2000145399/0800.';
        }
        if (!$errors) {
            foreach (['address', 'ico', 'account', 'intro'] as $k) {
                moda_setting($k, $s[$k]);
            }
            moda_setting('site_name', $s['name']);
            moda_setting('site_title', $s['name']);
            moda_setting('site_full', $s['name']);
            pq('UPDATE tenants SET name = ?, title = ?, "full" = ?, address = ? WHERE slug = ?', [$s['name'], $s['name'], $s['name'], $s['address'], TENANT]);
            flash('Nastavení je uložené.');
            redirect('/admin/nastaveni');
        }
        http_response_code(422);
    }
    $owView('nastaveni', ['title' => 'Nastavení webu', 's' => $s, 'errors' => $errors, 't' => tenant_row(TENANT)]);
};
$route('POST', '/admin/nastaveni/ai', function () {
    require_admin();
    moda_setting('obor_ai', post('on') === '1' ? '1' : '0');
    flash(post('on') === '1' ? 'AI je na tomto webu zapnutá.' : 'AI je na tomto webu vypnutá.');
    redirect('/admin/nastaveni#ai');
});
array_unshift($routes, ['GET', '/admin/nastaveni', $owSettings], ['POST', '/admin/nastaveni', $owSettings]);   // před nastavením domu (app/routes_admin.php)
