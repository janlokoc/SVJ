<?php
declare(strict_types=1);

// Nahlášení nevhodného obsahu a zablokování člověka (logika v app/ext/moderace_lib.php).

/** Co a koho člověk nahlašuje: [nahlášený, příspěvek nebo null, kam zpět]. Cizí nebo vlastní obsah = 404. */
$moderTarget = function (array $me, string $kind, int $id): array {
    $post = null;
    if ($kind === 'prispevek') {
        $post = one('SELECT * FROM forum_posts WHERE id = ?', [$id]) ?? not_found();
        $id = (int) $post['author_id'];
    }
    $other = one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$other || $id === (int) $me['id'] || (!$post && !moder_messages((int) $me['id'], $id))) {
        not_found();   // i příspěvek člověka, který už účet nemá: smaže ho výbor
    }
    return [$other, $post, $post ? '/diskuze/' . ($post['parent_id'] ?: $post['id']) : '/zpravy/' . $id];
};
$moderPage = function (string $kind, int $id) use ($moderTarget) {
    $me = require_login();
    [$other, $post, $back] = $moderTarget($me, $kind, $id);
    $error = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $only = post('action') === 'block';
        $error = $only ? null : moder_report($me, $other, $post, post('reason'), post('note'));
        if ($error === null) {
            $blocked = ($only || isset($_POST['block'])) && moder_block($me, $other);
            if ($only && !$blocked) {
                flash('Tohoto člověka zablokovat nejde.', 'error');
                redirect($back);
            }
            flash(($only ? '' : 'Děkujeme, hlášení dostali správci webu. ')
                . ($blocked ? 'Člověk je zablokovaný a nedozví se to. Zrušíte to v části Můj účet.' : ''));
            redirect($blocked && !$post ? '/zpravy' : $back);
        }
        http_response_code(422);
    }
    render('ext/moderace/nahlasit', ['title' => $post ? 'Nahlásit příspěvek' : 'Nahlásit nebo zablokovat', 'other' => $other, 'post' => $post, 'back' => $back, 'error' => $error,
        'messages' => $post ? [] : moder_messages((int) $me['id'], (int) $other['id']), 'canBlock' => moder_can_block($me, $other)]);
};
$route('GET', '/nahlasit/(prispevek|clovek)/(\d+)', $moderPage);
$route('POST', '/nahlasit/(prispevek|clovek)/(\d+)', $moderPage);
$route('POST', '/odblokovat/(\d+)', function (int $id) {
    $u = require_login();
    moder_unblock((int) $u['id'], $id);
    flash('Zablokování je zrušené.');
    redirect('/muj-ucet');
});

$route('GET', '/admin/nahlaseni', function () {
    require_admin();
    if (is_audit()) {
        not_found();   // nahlášené soukromé zprávy patří jen správcům webu, jak web lidem slibuje; kontrolní komise je nečte
    }
    render('ext/moderace/admin', ['title' => 'Nahlášený obsah', 'open' => moder_list(true), 'done' => moder_list(false)]);
});
$route('POST', '/admin/nahlaseni/(\d+)/(ponechano|smazano)', function (int $id, string $resolution) {
    $admin = require_admin();
    $r = one('SELECT * FROM content_reports WHERE id = ?', [$id]) ?? not_found();
    if (moder_resolve($id, $resolution, (int) $admin['id'])) {
        audit('Vyřízení nahlášeného obsahu', MODER_KINDS[$r['kind']] . ' · autor: ' . ((string) val('SELECT name FROM users WHERE id = ?', [$r['reported_id']]) ?: 'neznámý')
            . ' · ' . ($resolution === 'smazano' ? 'smazáno' : 'ponecháno'));
        flash($resolution === 'smazano' ? 'Příspěvek je smazaný a hlášení vyřízené.' : 'Hlášení je vyřízené.');
    } else {
        flash('Tohle hlášení už někdo vyřídil.', 'error');
    }
    redirect('/admin/nahlaseni');
});
