<?php
declare(strict_types=1);

// Kompas – trénink na přijímačky (app/ext/kompas_lib.php). Skrytá část webu služby: bez kódu z odkazu se nejde
// zaregistrovat, nikde na ni nevede odkaz a vyhledávačům je zakázaná. Dokud provozovatel v konzoli nevytvoří odkaz, vše je 404.

if (($PATH === '/kompas' || str_starts_with($PATH, '/kompas/')) && kompas_enabled()) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $GLOBALS['LAYOUT'] = 'ext/kompas/layout';
    $go = function (string $path): never {
        header('Location: ' . $path, true, 303);
        exit;
    };
    // Přihlášení v relaci platí, jen když sedí otisk účtu (nové heslo nebo převzaté číslo smazaného účtu ho zneplatní)
    // a od přihlášení neuběhlo víc než 30 dní (limit nečinnosti webu domů se na web služby nevztahuje).
    $acc = !empty($_SESSION['kompas_uid']) && kompas_session_valid() ? kompas_account((int) $_SESSION['kompas_uid']) : null;
    if (!$acc) {
        kompas_session_logout();
        // Zůstat přihlášen: zařízení se zapamatovaným kódem (rodič po přihlášení, dítě po otevření svého odkazu).
        $rem = kompas_remember_check((string) ($_COOKIE[KOMPAS_REMEMBER_COOKIE] ?? ''));
        if ($rem && ($acc = kompas_account($rem['account'])) && ($rem['child'] === null || kompas_child($rem['account'], $rem['child']))) {
            session_regenerate_id(true);
            kompas_session_login($rem['account']);
            if ($rem['child'] !== null) {
                $_SESSION['kompas_kid'] = $_SESSION['kompas_child'] = $rem['child'];
                $_SESSION['kompas_kid_mark'] = kompas_child_link_mark($rem['child']);
            }
        } else {
            $acc = null;
        }
    }
    $json = function (array $data): never {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    };
    // Pozvánka pro druhého rodiče: založí si vlastní přihlášení (nebo připojí existující účet) ke stejným profilům dětí.
    if (preg_match('~^/kompas/rodic/([0-9a-f]{64})$~', $PATH, $m)) {
        $inv = kompas_parent_invite_find($m[1]);
        if (!$inv && $acc) {
            $go('/kompas');   // pozvánku už přijal (odkaz z e-mailu otevřel znovu)
        }
        if (!$inv) {
            http_response_code(404);
            render('ext/kompas/message', ['title' => 'Pozvánka neplatí', 'message' => 'Tato pozvánka už neplatí (platí 7 dní, nebo ji rodič zrušil). Požádejte o novou – vytvoří ji v Kompasu v části Profily a účet.']);
            exit;
        }
        if ($acc && empty($_SESSION['kompas_kid'])) {
            if (kompas_family_id((int) $acc['id']) === $inv['family']) {
                $go('/kompas');
            }
            render('ext/kompas/message', ['title' => 'Nejdřív se odhlaste', 'message' => 'Jste přihlášeni jako ' . $acc['email'] . '. Pozvánka je pro ' . $inv['email'] . ' – odhlaste se a otevřete odkaz znovu.']);
            exit;
        }
        $errors = [];
        if ($METHOD === 'POST') {
            if ($inv['existing']) {
                if (platform_login_blocked($inv['email'])) {
                    $errors[] = 'Příliš mnoho pokusů. Zkuste to prosím za čtvrt hodiny.';
                } else {
                    [$id, $err] = kompas_parent_join_existing($m[1], post('heslo'));
                    $err === '' || platform_login_failed($inv['email']);
                    $errors = $err === '' ? [] : [$err];
                }
            } elseif (post('souhlas') !== '1') {
                $errors[] = 'Potvrďte prosím, že jste rodič nebo zákonný zástupce a souhlasíte s uložením výsledků.';
            } else {
                [$id, $errors] = kompas_parent_join_new($m[1], post('heslo'), post('heslo2'));
            }
            if (!$errors && !empty($id)) {
                session_regenerate_id(true);
                kompas_session_logout();
                kompas_session_login($id);
                flash('Hotovo – máte přístup ke stejným profilům dětí jako druhý rodič. Vidíte i jejich dosavadní výsledky.');
                $go('/kompas');
            }
            http_response_code(422);
        }
        $GLOBALS['KOMPAS'] = null;
        render('ext/kompas/parent_join', ['title' => 'Pozvánka do Kompasu', 'invite' => $inv, 'errors' => $errors, 'action' => '/kompas/rodic/' . $m[1]]);
        exit;
    }
    // Odkaz pro dítě: přihlásí zařízení jen do profilu dítěte (i když je na něm zrovna přihlášený někdo jiný).
    // Otevření odkazu (GET – i náhled odkazu v chatu nebo poště) jen ukáže tlačítko; přihlásí až jeho odeslání (POST s CSRF).
    if (preg_match('~^/kompas/dite/([0-9a-f]{40})$~', $PATH, $m)) {
        $kidLink = kompas_child_link_find($m[1]);
        $kidChild = $kidLink ? kompas_child($kidLink['account'], $kidLink['child']) : null;
        $GLOBALS['KOMPAS'] = null;
        if (!$kidLink || !$kidChild) {
            http_response_code(404);
            render('ext/kompas/message', ['title' => 'Odkaz neplatí', 'message' => 'Tento odkaz už neplatí. Popros rodiče o nový – vytvoří ho v Kompasu v části Profily a účet.']);
            exit;
        }
        if ($METHOD !== 'POST') {
            render('ext/kompas/kid_login', ['title' => 'Přihlášení', 'name' => (string) $kidChild['name'], 'action' => '/kompas/dite/' . $m[1]]);
            exit;
        }
        session_regenerate_id(true);
        kompas_session_logout();
        kompas_session_login($kidLink['account']);
        $_SESSION['kompas_kid'] = $_SESSION['kompas_child'] = $kidLink['child'];
        $_SESSION['kompas_kid_mark'] = kompas_child_link_mark($kidLink['child']);
        kompas_remember_cookie(kompas_remember_issue($kidLink['account'], $kidLink['child']));
        $go('/kompas');
    }

    // ----- Bez přihlášení -----
    if ($METHOD === 'GET' && preg_match('~^/kompas/pozvanka/([A-Za-z0-9_-]{10,60})$~', $PATH, $m)) {
        if (!kompas_code_ok($m[1])) {
            http_response_code(404);
            render('ext/kompas/message', ['title' => 'Odkaz neplatí', 'message' => 'Tento odkaz už neplatí. Požádejte o nový toho, kdo Vám ho poslal.']);
            exit;
        }
        $_SESSION['kompas_invite'] = true;
        $go($acc ? '/kompas' : '/kompas/registrace');
    }
    if ($PATH === '/kompas/registrace' && !$acc) {
        if (empty($_SESSION['kompas_invite'])) {
            http_response_code(404);
            render('ext/kompas/message', ['title' => 'Registrace jen přes odkaz', 'message' => 'Zaregistrovat se lze jen přes odkaz s pozvánkou. Otevřete prosím odkaz, který jste dostali.']);
            exit;
        }
        $errors = [];
        if ($METHOD === 'POST') {
            if (post('souhlas') !== '1') {
                $errors[] = 'Potvrďte prosím, že jste rodič nebo zákonný zástupce a souhlasíte s uložením výsledků.';
            } else {
                [$id, $errors] = kompas_register(post('email'), post('heslo'), post('heslo2'));
                if ($id) {
                    session_regenerate_id(true);
                    kompas_session_login($id);
                    unset($_SESSION['kompas_invite']);
                    flash('Účet je založený. Teď přidejte profil dítěte.');
                    $go('/kompas/profily');
                }
            }
            http_response_code(422);
        }
        render('ext/kompas/register', ['title' => 'Registrace', 'errors' => $errors, 'email' => post('email')]);
        exit;
    }
    if ($PATH === '/kompas/prihlaseni' && $METHOD === 'POST' && !$acc) {
        $email = post('email');
        if (platform_login_blocked($email)) {
            flash('Příliš mnoho pokusů. Zkuste to prosím za čtvrt hodiny.', 'error');
        } elseif ($id = kompas_login($email, post('heslo'))) {
            session_regenerate_id(true);
            kompas_session_login($id);
            if (post('zustat') === '1') {
                kompas_remember_cookie(kompas_remember_issue($id));
            }
            $go('/kompas');
        } else {
            platform_login_failed($email);
            flash('E-mail nebo heslo nesouhlasí.', 'error');
        }
        $go('/kompas');
    }
    if ($PATH === '/kompas/otisk/volby' && $METHOD === 'POST' && !$acc) {
        $json(kompas_pk_login_options());
    }
    if ($PATH === '/kompas/otisk' && $METHOD === 'POST' && !$acc) {
        $pk = kompas_pk_verify(post('id'), post('client'), post('authdata'), post('signature'));
        if (is_int($pk)) {
            session_regenerate_id(true);
            kompas_session_login($pk);
        } else {
            flash($pk, 'error');
        }
        $go('/kompas');
    }
    if ($PATH === '/kompas/heslo' && !$acc) {
        if ($METHOD === 'POST') {
            if (!platform_login_blocked() && ($token = kompas_reset_request(post('email')))) {
                platform_mail(mb_strtolower(trim(post('email'))), 'Kompas – nové heslo',
                    "Dobrý den,\n\nnové heslo ke Kompasu si nastavíte na této adrese (platí hodinu):\n" . platform_url('/kompas/heslo/' . $token) . "\n\nPokud jste o nové heslo nežádali, tento e-mail smažte.\n");
            }
            platform_login_failed();   // brzdí hromadné zkoušení adres
            flash('Pokud u nás účet s tímto e-mailem je, poslali jsme na něj odkaz pro nastavení nového hesla.');
            $go('/kompas');
        }
        render('ext/kompas/forgot', ['title' => 'Zapomenuté heslo']);
        exit;
    }
    if (preg_match('~^/kompas/heslo/([0-9a-f]{48})$~', $PATH, $m) && !$acc) {
        if (!kompas_reset_account($m[1])) {
            http_response_code(404);
            render('ext/kompas/message', ['title' => 'Odkaz neplatí', 'message' => 'Odkaz pro nové heslo už neplatí. Nechte si poslat nový.']);
            exit;
        }
        $error = null;
        if ($METHOD === 'POST' && !($error = kompas_reset_apply($m[1], post('heslo'), post('heslo2')))) {
            flash('Heslo je změněné, můžete se přihlásit. Všechna ostatní zařízení jsme odhlásili; přihlášení otiskem prstu nebo obličejem je potřeba po přihlášení znovu přidat v části Profily a účet.');
            $go('/kompas');
        }
        render('ext/kompas/reset', ['title' => 'Nové heslo', 'error' => $error]);
        exit;
    }
    if (!$acc) {
        if ($PATH !== '/kompas') {
            $go('/kompas');
        }
        render('ext/kompas/login', ['title' => 'Přihlášení']);
        exit;
    }

    // ----- Přihlášený rodič -----
    $me = (int) $acc['id'];              // přihlášený rodič (heslo, otisk, odebrání účtu)
    $uid = kompas_family_id($me);        // rodina: profily dětí sdílí všichni její rodiče
    $children = kompas_children($uid);
    $child = null;
    foreach ($children as $c) {
        if ((int) $c['id'] === (int) ($_SESSION['kompas_child'] ?? 0)) {
            $child = $c;
        }
    }
    // Dítě přihlášené svým odkazem: jen jeho profil, bez účtu, profilů sourozenců, stažení a mazání dat.
    $kid = (int) ($_SESSION['kompas_kid'] ?? 0);
    if ($kid) {
        $children = array_values(array_filter($children, fn($c) => (int) $c['id'] === $kid));
        $child = $children[0] ?? null;
        $mark = kompas_child_link_mark($kid);
        if (!$child || $mark === '' || !hash_equals($mark, (string) ($_SESSION['kompas_kid_mark'] ?? ''))) {   // rodič profil smazal, odkaz zrušil nebo vyměnil
            kompas_session_logout();
            kompas_remember_cookie('');
            $go('/kompas');
        }
        if (kompas_kid_forbidden($PATH, $METHOD, post('akce'))) {   // účet, profily, stažení dat a mazání (testy, školy, oficiální výsledky)
            http_response_code(403);
            $GLOBALS['KOMPAS'] = ['account' => $acc, 'children' => $children, 'child' => $child, 'kid' => true];
            render('ext/kompas/message', ['title' => 'Jen pro rodiče', 'message' => 'Profily a účet spravuje rodič ze svého přihlášení. Ty tu máš svůj trénink, testy a přehled.']);
            exit;
        }
    }
    $child ??= $children[0] ?? null;
    $_SESSION['kompas_child'] = $child ? (int) $child['id'] : null;
    $cid = $child ? (int) $child['id'] : 0;
    $GLOBALS['KOMPAS'] = ['account' => $acc, 'children' => $children, 'child' => $child, 'kid' => (bool) $kid];

    if ($PATH === '/kompas/odhlaseni' && $METHOD === 'POST') {
        kompas_session_logout();
        kompas_remember_forget((string) ($_COOKIE[KOMPAS_REMEMBER_COOKIE] ?? ''));
        kompas_remember_cookie('');
        session_regenerate_id(true);
        $go('/kompas');
    }
    if ($PATH === '/kompas/profil' && $METHOD === 'POST') {
        if (kompas_child($uid, (int) post('id'))) {
            $_SESSION['kompas_child'] = (int) post('id');
        }
        $go('/kompas');
    }
    if ($PATH === '/kompas/otisk/novy-volby' && $METHOD === 'POST') {
        $json(kompas_pk_register_options($acc));
    }
    if ($PATH === '/kompas/profily' && $METHOD === 'POST' && in_array(post('akce'), ['rodic-pozvat', 'rodic-zrusit', 'rodic-odebrat'], true)) {
        if (post('akce') === 'rodic-pozvat') {
            [$tok, $err] = kompas_parent_invite($uid, $me, post('email'));
            if ($tok) {
                $url = platform_url('/kompas/rodic/' . $tok);
                platform_mail(mb_strtolower(trim(post('email'))), 'Kompas – pozvánka k profilům dětí',
                    "Dobrý den,

" . $acc['email'] . " Vás zve do Kompasu, kde trénuje Vaše dítě na přijímací zkoušky. Po přijetí pozvánky uvidíte jeho výsledky a můžete s ním trénovat.

Pozvánku přijmete na této adrese (platí 7 dní):
" . $url . "

Pokud pozvánku nečekáte, tento e-mail smažte.
");
                $_SESSION['kompas_parent_link'] = [mb_strtolower(trim(post('email'))), $url];
            } else {
                flash($err, 'error');
            }
        } elseif (post('akce') === 'rodic-zrusit') {
            kompas_parent_invite_cancel($uid, post('email'));
            flash('Pozvánka je zrušená, odkaz z ní už nefunguje.');
        } elseif (kompas_parent_remove($uid, $me, (int) post('id'))) {
            flash('Rodič už k profilům přístup nemá. Výsledky dětí zůstaly.');
        }
        $go('/kompas/profily#rodice');
    }
    if ($PATH === '/kompas/profily' && $METHOD === 'POST' && in_array(post('akce'), ['otisk-pridat', 'otisk-smazat', 'odkaz-novy', 'odkaz-zrusit'], true)) {
        if (post('akce') === 'otisk-pridat') {
            $err = kompas_pk_register($acc, post('client'), post('attestation'), post('nazev'));
            $err === '' ? flash('Hotovo. Příště se na tomto zařízení přihlásíte otiskem prstu nebo obličejem – tlačítkem na přihlašovací stránce.') : flash($err, 'error');
            $go('/kompas/profily#prihlaseni');
        }
        if (post('akce') === 'otisk-smazat') {
            kompas_pk_delete($me, post('id'));
            flash('Zařízení je odebrané.');
            $go('/kompas/profily#prihlaseni');
        }
        if (post('akce') === 'odkaz-novy' && ($tok = kompas_child_link_new($uid, (int) post('id')))) {
            $_SESSION['kompas_link_show'] = [(int) post('id'), $tok];   // odkaz se ukáže jednou, v databázi je jen jeho otisk
        } elseif (post('akce') === 'odkaz-zrusit') {
            kompas_child_link_revoke($uid, (int) post('id'));
            flash('Odkaz je zrušený a zařízení, která se jím přihlásila, jsou odhlášená.');
        }
        $go('/kompas/profily#odkazy');
    }
    if ($PATH === '/kompas/profily') {
        if ($METHOD === 'POST') {
            $do = post('akce');
            if ($do === 'pridat') {
                [$nid, $err] = kompas_child_add($uid, post('jmeno'), (int) post('cil', '70'));
                if ($nid) {   // zůstává se v profilech – rodič často zakládá víc dětí nebo pokračuje odkazem pro dítě
                    $_SESSION['kompas_child'] = $child ? (int) $child['id'] : $nid;
                    flash('Profil ' . trim(post('jmeno')) . ' je založený. Trénink spustíte v menu Trénink' . ($child ? ' (nahoře přepnete, kdo trénuje).' : '.'));
                    $go('/kompas/profily#profil-' . $nid);
                }
                flash($err, 'error');
            } elseif ($do === 'upravit') {
                ($err = kompas_child_update($uid, (int) post('id'), post('jmeno'), (int) post('cil', '70'))) ? flash($err, 'error') : flash('Profil je uložený.');
            } elseif ($do === 'smazat' && post('potvrdit') === '1') {
                kompas_child_delete($uid, (int) post('id'));
                flash('Profil i s výsledky je smazaný.');
            } elseif ($do === 'smazat-ucet') {
                if (kompas_login((string) $acc['email'], post('heslo')) === $me) {
                    $how = kompas_account_remove($me);
                    kompas_session_logout();
                    kompas_remember_cookie('');
                    session_regenerate_id(true);
                    flash(match ($how) {
                        'smazano' => 'Účet a všechna data jsou smazané.',
                        'predano' => 'Váš účet je smazaný. Profily dětí a jejich výsledky zůstaly druhému rodiči.',
                        default => 'Váš účet je smazaný. Profily dětí a výsledky zůstaly rodině.',
                    });
                    $go('/kompas');
                }
                flash('Heslo nesouhlasí, účet zůstal.', 'error');
            }
            $go('/kompas/profily');
        }
        $linkShow = $_SESSION['kompas_link_show'] ?? null;
        unset($_SESSION['kompas_link_show']);
        $parentLink = $_SESSION['kompas_parent_link'] ?? null;
        unset($_SESSION['kompas_parent_link']);
        render('ext/kompas/profiles', ['title' => 'Profily a účet', 'passkeys' => kompas_pk_list($me), 'links' => kompas_child_links($uid),
            'me' => $me, 'family' => $uid, 'parents' => kompas_parents($uid), 'invites' => kompas_parent_invites($uid), 'parentLink' => $parentLink,
            'linkShow' => $linkShow ? ['child' => $linkShow[0], 'url' => platform_url('/kompas/dite/' . $linkShow[1])] : null]);
        exit;
    }
    if ($PATH === '/kompas/export' && $METHOD === 'GET') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="kompas-' . date('Y-m-d') . '.json"');
        echo json_encode(kompas_export($uid, $me), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    if (!$child) {
        $go('/kompas/profily');
    }
    if ($PATH === '/kompas' && $METHOD === 'GET') {
        render('ext/kompas/home', ['title' => 'Trénink', 'stats' => kompas_stats($cid), 'wrong' => count(kompas_wrong_ids($cid)), 'trend' => kompas_tests_trend(kompas_tests($cid), (int) $child['target'])]);
        exit;
    }
    if ($PATH === '/kompas/start' && $METHOD === 'POST') {
        $run = kompas_run_start($cid, post('rezim'));
        if (!$run) {
            flash(kompas_runs_exhausted($cid) ? 'Na dnešek je trénování dost – další kolo půjde spustit zítra.' : (post('rezim') === 'chyby' ? 'Žádné chyby k opravě – všechno, co se nepovedlo, už je opravené.' : 'Tento trénink se nepodařilo spustit.'), 'info');
            $go('/kompas');
        }
        $go('/kompas/kolo/' . $run);
    }
    if (preg_match('~^/kompas/kolo/(\d+)$~', $PATH, $m) && ($run = kompas_run($cid, (int) $m[1]))) {
        $rid = (int) $run['id'];
        if ($METHOD === 'POST') {
            $hinted = ($_SESSION['kompas_hint'] ?? '') === $rid . ':' . $run['pos'];
            $res = kompas_answer($run, post('a'), $hinted);
            unset($_SESSION['kompas_hint']);
            $go('/kompas/kolo/' . $rid . ($res && $run['mode'] !== 'test' ? '?odpoved=' . $res['id'] : ''));
        }
        // Zpětná vazba k právě zodpovězené úloze (ne v mini testu – tam až na konci).
        if (isset($_GET['odpoved']) && $run['mode'] !== 'test') {
            foreach (kompas_run_answers($run) as $a) {
                if ((int) $a['id'] === (int) $_GET['odpoved']) {
                    render('ext/kompas/feedback', ['title' => KOMPAS_MODES[$run['mode']][0], 'run' => $run, 'a' => $a]);
                    exit;
                }
            }
        }
        $q = $run['finished_at'] === null ? kompas_run_question($run) : null;
        if (!$q) {
            render('ext/kompas/done', ['title' => 'Hotovo', 'run' => $run, 'answers' => kompas_run_answers($run)]);
            exit;
        }
        $hint = false;
        if ($run['mode'] !== 'test' && (isset($_GET['napoveda']) || ($_SESSION['kompas_hint'] ?? '') === $rid . ':' . $run['pos'])) {
            $_SESSION['kompas_hint'] = $rid . ':' . $run['pos'];
            $hint = true;
        }
        render('ext/kompas/question', ['title' => KOMPAS_MODES[$run['mode']][0], 'run' => $run, 'q' => $q, 'order' => kompas_choice_order($rid, $run['pos']), 'hint' => $hint]);
        exit;
    }
    if ($PATH === '/kompas/duvod' && $METHOD === 'POST') {
        kompas_reason($cid, (int) post('odpoved'), post('duvod'));
        $go('/kompas/kolo/' . (int) post('kolo'));
    }
    if ($PATH === '/kompas/prehled') {
        if ($METHOD === 'POST') {
            $err = match (post('akce')) {
                'test' => kompas_test_add($cid, post('datum'), post('m'), post('cj'), post('poznamka')),
                'test-smazat' => kompas_test_delete($cid, (int) post('id')),
                'skola' => kompas_school_add($cid, post('nazev'), trim(post('hranice')), trim(post('rok'))),
                'skola-smazat' => kompas_school_delete($cid, (int) post('id')),
                default => null,
            };
            $err ? flash($err, 'error') : flash('Uloženo.');
            $go('/kompas/prehled#' . (str_starts_with(post('akce'), 'skola') ? 'skoly' : 'testy'));
        }
        $tests = kompas_tests($cid);
        $results = kompas_exam_results($cid);
        render('ext/kompas/overview', ['title' => 'Přehled a trend', 'stats' => kompas_stats($cid), 'tests' => $tests, 'trend' => kompas_tests_trend($tests, (int) $child['target']),
            'schools' => kompas_schools($cid), 'results' => $results, 'examTrend' => kompas_exam_trend($results), 'examTopics' => kompas_exam_topics($cid)]);
        exit;
    }
    // ---------- Testy naostro: cvičné testy na čas a oficiální testy (app/ext/kompaszk_lib.php) ----------
    if ($PATH === '/kompas/testy') {
        if ($METHOD === 'POST') {
            if (post('akce') === 'start') {
                if ($aid = kompas_attempt_start($cid, post('test'))) {
                    $go('/kompas/test/' . $aid);
                }
                kompas_exam(post('test')) && flash('Testů na nečisto bylo za posledních 24 hodin už ' . KOMPAS_LIMITS['attempts_day'] . '. Další půjde spustit zítra.', 'info');
            }
            if (post('akce') === 'oficialni-smazat') {
                kompas_official_delete($cid, (int) post('id'));
                flash('Výsledek je smazaný.');
            }
            $go('/kompas/testy');
        }
        render('ext/kompas/exams', ['title' => 'Testy naostro', 'exams' => kompas_exams(), 'attempts' => kompas_attempts($cid), 'official' => kompas_official_list(),
            'officialResults' => kompas_official_results($cid)]);
        exit;
    }
    if (preg_match('~^/kompas/test/(\d+)$~', $PATH, $m) && ($att = kompas_attempt($cid, (int) $m[1])) && ($exam = kompas_exam($att['exam_id']))) {
        $aid = (int) $att['id'];
        if ($att['submitted_at'] === null && time() > (int) $att['deadline'] + KOMPAS_GRACE) {
            kompas_attempt_close($att, null, true);   // čas vypršel bez odevzdání: platí, co bylo průběžně uloženo
            $go('/kompas/test/' . $aid);
        }
        if ($METHOD === 'POST') {
            $raw = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
            if ($att['submitted_at'] === null) {
                kompas_attempt_save($att, $raw);
                if (post('akce') === 'ulozit') {
                    http_response_code(204);   // průběžné ukládání ze stránky testu
                    exit;
                }
                kompas_attempt_close(kompas_attempt($cid, $aid));
            } elseif (post('akce') === 'obodovat') {
                kompas_attempt_self($att, is_array($_POST['s'] ?? null) ? $_POST['s'] : []);
                flash('Body jsou započítané.');
            }
            $go('/kompas/test/' . $aid);
        }
        if ($att['submitted_at'] === null) {
            render('ext/kompas/exam', ['title' => $exam['title'], 'exam' => $exam, 'att' => $att, 'left' => max(0, (int) $att['deadline'] - time())]);
        } else {
            render('ext/kompas/exam_result', ['title' => 'Vyhodnocení', 'exam' => $exam, 'att' => $att, 'result' => kompas_score_exam($exam, $att['answers'], $att['self'])]);
        }
        exit;
    }
    if (preg_match('~^/kompas/oficialni/([a-z0-9-]+)$~', $PATH, $m) && ($off = kompas_official_list()[$m[1]] ?? null)) {
        $error = null;
        if ($METHOD === 'POST') {
            $error = kompas_official_add($cid, $m[1], post('datum'), is_array($_POST['b'] ?? null) ? $_POST['b'] : [], post('celkem'));
            if ($error === null) {
                flash('Výsledek je zapsaný.');
                $go('/kompas/testy#oficialni');
            }
        }
        render('ext/kompas/official', ['title' => 'Oficiální test', 'ref' => $m[1], 'off' => $off, 'error' => $error]);
        exit;
    }
    http_response_code(404);
    render('ext/kompas/message', ['title' => 'Stránka nenalezena', 'message' => 'Tato stránka v Kompasu není.']);
    exit;
}
