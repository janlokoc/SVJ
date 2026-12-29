<?php
declare(strict_types=1);

// Shromáždění vlastníků – samostatná část webu (app/ext/shromazdeni_lib.php). Stávající adresy /admin/terminy/{id}/... zůstávají.

/** Shromáždění podle ID; jiný termín vede na stránku termínu. */
function assembly_or_redirect(int $id, bool $admin): array
{
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    if (!assembly_is($ev)) {
        redirect($admin ? '/admin/terminy/' . $id : '/terminy/' . $id);
    }
    return $ev;
}

// ---------- Správce ----------

$route('GET', '/admin/shromazdeni', function () {
    require_admin();
    $l = assembly_list();
    foreach ($l['upcoming'] as &$ev) {
        $ev['notice'] = assembly_notice($ev);
    }
    unset($ev);
    foreach ($l['past'] as &$ev) {
        $ev['results'] = assembly_results((int) $ev['id']);
        $ev['minutes'] = assembly_minutes_docs((int) $ev['id'], false);
    }
    unset($ev);
    render('ext/shromazdeni/admin_list', ['title' => 'Shromáždění'] + $l);
});
$route('GET', '/admin/shromazdeni/nove', function () {
    require_admin();
    redirect('/admin/shromazdeni/svolat');   // průvodce svoláním (app/ext/routes_svolani.php); samotný termín: /admin/terminy/novy?druh=shromazdeni
});
$assemblyGroups = function () {
    require_admin();
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $err = post('do') === 'reset' ? card_groups_reset() : card_groups_save((array) ($_POST['label'] ?? []), (array) ($_POST['color'] ?? []));
        if ($err === null) {
            audit('Skupiny hlasovacích karet', post('do') === 'reset' ? 'navrženy znovu podle podílů' : 'názvy a barvy uloženy');
            flash(post('do') === 'reset' ? 'Skupiny jsou navržené znovu podle podílů.' : 'Skupiny karet jsou uložené.');
            redirect('/admin/shromazdeni/skupiny');
        }
        $errors[] = $err;
        http_response_code(422);
    }
    render('ext/shromazdeni/groups', ['title' => 'Hlasovací karty po skupinách', 'groups' => card_groups(), 'errors' => $errors,
        'back' => ($b = (int) ($_GET['z'] ?? 0)) ? '/admin/shromazdeni/' . $b : '/admin/shromazdeni']);
};
$route('GET', '/admin/shromazdeni/skupiny', $assemblyGroups);
$route('POST', '/admin/shromazdeni/skupiny', $assemblyGroups);
// Sloučení jednotek pro hlasování: byt a garáž téhož vlastníka = jeden řádek prezence, jeden hlas a jeden lístek.
$assemblyMerge = function () {
    require_admin();
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $do = post('do');
        if ($do === 'remove') {
            $err = unit_merge_remove((int) post('unit_id'));
            $ok = 'Sloučení je zrušené, jednotka hlasuje zase sama.';
        } elseif ($do === 'suggest') {
            $err = null;
            $n = 0;
            foreach (unit_merge_suggest() as $sg) {
                if (in_array((string) $sg['primary']['id'], (array) ($_POST['pick'] ?? []), true)) {
                    foreach ($sg['units'] as $u) {
                        $err ??= unit_merge_add((int) $u['id'], (int) $sg['primary']['id']);
                        $n += $err === null ? 1 : 0;
                    }
                }
            }
            $ok = $n ? 'Sloučeno ' . $n . ' ' . cz_plural($n, 'jednotka', 'jednotky', 'jednotek') . '.' : 'Nevybrali jste žádný návrh.';
        } else {
            $err = unit_merge_add((int) post('unit_id'), (int) post('primary_id'));
            $ok = 'Jednotky jsou sloučené – na shromáždění mají jeden hlas a jeden lístek.';
        }
        if ($err === null) {
            audit('Sloučení jednotek pro hlasování', $do === 'remove' ? 'zrušeno u jednotky #' . (int) post('unit_id') : ($do === 'suggest' ? 'podle návrhu' : '#' . (int) post('unit_id') . ' → #' . (int) post('primary_id')));
            flash($ok);
            redirect('/admin/shromazdeni/slouceni');
        }
        $errors[] = $err;
        http_response_code(422);
    }
    render('ext/shromazdeni/merge', ['title' => 'Sloučení jednotek pro hlasování', 'voters' => array_values(array_filter(voting_units(), fn($u) => !empty($u['merged']))),
        'units' => all_units(), 'map' => unit_merge_map(), 'suggest' => unit_merge_suggest(), 'locked' => unit_merge_locked(), 'errors' => $errors]);
};
$route('GET', '/admin/shromazdeni/slouceni', $assemblyMerge);
$route('POST', '/admin/shromazdeni/slouceni', $assemblyMerge);

$route('GET', '/admin/shromazdeni/(\d+)', function (int $id) {
    require_admin();
    $ev = assembly_or_redirect($id, true);
    render('ext/shromazdeni/admin_detail', ['title' => $ev['title'], 'ev' => $ev, 'o' => assembly_overview($ev),
        'qr' => qr_svg(absolute_url('/shromazdeni/' . $id), 'QR kód stránky shromáždění'), 'errors' => array_filter([$_SESSION['assembly_error'] ?? null])]);
    unset($_SESSION['assembly_error']);
});
$route('POST', '/admin/shromazdeni/(\d+)', function (int $id) {
    $admin = require_admin();
    $ev = assembly_or_redirect($id, true);
    if (post('do') === 'notice') {
        if ($err = assembly_meta_save($id, post('notice_date'), post('notice_how'))) {
            $_SESSION['assembly_error'] = $err;
        } else {
            audit('Svolání shromáždění', $ev['title'] . ': pozvánka ' . (post('notice_date') !== '' ? cz_date(post('notice_date')) . ' ' . post('notice_how') : 'údaj smazán'));
            flash('Údaj o pozvánce je uložený.');
        }
        redirect('/admin/shromazdeni/' . $id . '#svolani');
    }
    if (post('do') === 'substitute') {
        $new = assembly_substitute_create($ev, post('date'), post('time'), isset($_POST['statutes']));
        if (is_string($new)) {
            $_SESSION['assembly_error'] = $new;
            redirect('/admin/shromazdeni/' . $id . '#co-dal');
        }
        audit('Náhradní shromáždění', $ev['title'] . ' → ' . cz_date(post('date')) . ' · termín #' . $new, (int) $admin['id']);
        flash('Náhradní shromáždění je založené se stejným programem. Rozešlete pozvánku podle stanov.');
        redirect('/admin/shromazdeni/' . $new);
    }
    if (post('do') === 'minutes') {
        $f = $_FILES['file'] ?? null;
        $up = $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? store_upload($f) : 'Vyberte soubor se zápisem.';
        if (is_string($up)) {
            $_SESSION['assembly_error'] = $up;
            redirect('/admin/shromazdeni/' . $id . '#po');
        }
        $docId = assembly_publish_minutes($ev, $up, post('visibility') === 'public' ? 'public' : 'residents');
        audit('Zveřejnění zápisu', $ev['title'] . ' · dokument #' . $docId, (int) $admin['id']);
        flash('Zápis je zveřejněný v Dokumentech a vlastníci ho vidí u shromáždění.');
        redirect('/admin/shromazdeni/' . $id . '#po');
    }
    redirect('/admin/shromazdeni/' . $id);
});
$assemblyProgram = function (int $id) {
    require_admin();
    $ev = assembly_or_redirect($id, true);
    $errors = [];
    $points = assembly_points($id);
    if ($GLOBALS['METHOD'] === 'POST') {
        [$errors, $n] = assembly_points_save($id, $_POST);
        if (!$errors) {
            audit('Program shromáždění', $ev['title'] . ' · bodů ' . $n);
            flash('Program je uložený (' . $n . ' bodů). Pozvánka, podklady k tisku a návrhy k hlasování z něj vycházejí.');
            redirect('/admin/shromazdeni/' . $id . '#program');
        }
        http_response_code(422);
        $points = [];
        foreach ((array) ($_POST['title'] ?? []) as $i => $t) {
            if (trim((string) $t) !== '' || trim((string) ($_POST['body'][$i] ?? '')) !== '') {
                $points[] = ['title' => (string) $t, 'vote' => !empty($_POST['vote'][$i]), 'body' => (string) ($_POST['body'][$i] ?? ''), 'motion' => (string) ($_POST['motion'][$i] ?? ''), 'majority' => (string) ($_POST['majority'][$i] ?? 'half')];
            }
        }
    }
    render('ext/shromazdeni/program', ['title' => 'Program: ' . $ev['title'], 'ev' => $ev, 'points' => $points, 'errors' => $errors]);
};
$route('GET', '/admin/shromazdeni/(\d+)/program', $assemblyProgram);
$route('POST', '/admin/shromazdeni/(\d+)/program', $assemblyProgram);
// Akce u návrhu z obrazovky Prezence na místě: karty po skupinách, hlasování mobilem v sále.
$route('POST', '/admin/shromazdeni/(\d+)/hlasovani', function (int $id) {
    $admin = require_admin();
    assembly_or_redirect($id, true);
    $motionId = (int) post('motion_id');
    [$type, $msg] = assembly_voting_action($id, $motionId, post('do'), $_POST, (int) $admin['id']);
    audit('presence', $msg . ' (návrh #' . $motionId . ')');
    flash($msg, $type);
    redirect('/admin/terminy/' . $id . '/prezence-na-miste#m' . $motionId);
});

// ---------- Obyvatelé ----------

$route('GET', '/shromazdeni', function () {
    require_login();
    $l = assembly_list();
    foreach ($l['past'] as &$ev) {
        $ev['results'] = assembly_results((int) $ev['id']);
        $ev['minutes'] = assembly_minutes_docs((int) $ev['id']);
    }
    unset($ev);
    render('ext/shromazdeni/resident_list', ['title' => 'Shromáždění', 'upcoming' => aif_tr_apply('event', $l['upcoming']), 'past' => aif_tr_apply('event', $l['past'])]);
});
$route('GET', '/shromazdeni/(\d+)', function (int $id) {
    require_login();
    assembly_or_redirect($id, false);
    member_event_page($id);
});
$route('GET', '/shromazdeni/(\d+)/hlasovat', function (int $id) {
    $u = require_login();
    $ev = assembly_or_redirect($id, false);
    hybrid_ready();
    $mine = $ev['event_date'] === date('Y-m-d') ? inroom_my_units($id, $u) : [];
    $grants = $ev['event_date'] === date('Y-m-d') ? grant_present_units($id, (int) $u['id']) : [];   // zastoupené jednotky (zmocněnec)
    render('ext/shromazdeni/phone_vote', ['title' => 'Hlasování v sále', 'ev' => $ev,
        'units' => $mine ? all('SELECT * FROM units WHERE id IN (' . implode(',', array_map('intval', $mine)) . ') ORDER BY entrance, number') : [],
        'grantUnits' => grant_units_rows($grants), 'grantVotes' => grant_my_votes($id, (int) $u['id']),
        'motions' => $mine || $grants ? hybrid_live_motions($id) : [], 'myVotes' => inroom_my_votes($id, $u), 'sig' => $mine || $grants ? inroom_signature($id, $u) : '']);
});
$route('POST', '/shromazdeni/(\d+)/hlasovat', function (int $id) {
    $u = require_login();
    $ev = assembly_or_redirect($id, false);
    $err = $ev['event_date'] !== date('Y-m-d') ? 'Hlasovat v sále jde jen v den shromáždění.'
        : (post('do') === 'grant-vote' ? grant_vote($id, (int) post('motion_id'), $u, (int) post('grant_unit'), post('choice')) : inroom_vote($id, (int) post('motion_id'), $u, post('choice')));
    $err ? flash($err, 'error') : flash('Hlas je zaznamenaný: ' . mb_strtolower(MOTION_CHOICES[post('choice')]) . '.');
    redirect('/shromazdeni/' . $id . '/hlasovat#m' . (int) post('motion_id'));
});
$route('GET', '/shromazdeni/(\d+)/hlasovat/stav', function (int $id) {
    $u = require_login();
    assembly_or_redirect($id, false);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['sig' => inroom_signature($id, $u)]);
    exit;
});
