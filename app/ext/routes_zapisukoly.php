<?php
declare(strict_types=1);

// Úkoly ze zápisu (app/ext/zapisukoly_lib.php): z přijatých usnesení bez AI, nebo návrh AI na klepnutí.
// Adresa je pod /admin/ukoly, takže ji hlídá edice funkce 'ukoly'. Kontrolní komise jen čte (POST odmítne require_admin).

$zuPage = function (string $kind, int $id) {
    require_admin();
    // Ukázkový web odmítá každý POST (index.php) – ukázkový návrh bez AI se proto sestaví i z GET (nic neukládá ani neplatí).
    $demoAsk = !empty($GLOBALS['DEMO']) && $GLOBALS['METHOD'] === 'GET' && isset($_GET['navrh']);
    $raw = $demoAsk ? ($_GET['text'] ?? '') : ($_POST['text'] ?? '');
    $text = is_string($raw) ? mb_substr($raw, 0, $demoAsk ? 4000 : 120000) : '';
    $src = zu_source($kind, $id, $text) ?? not_found();
    $people = task_people();
    $proposal = null;
    $error = null;
    if ($demoAsk) {
        $r = zu_propose($src, $people);
        isset($r['error']) ? $error = $r['error'] : $proposal = $r;
    }
    if ($GLOBALS['METHOD'] === 'POST') {
        switch (post('do')) {
            case 'ai':
                @set_time_limit(180);
                $r = zu_propose($src, $people);
                isset($r['error']) ? $error = $r['error'] : $proposal = $r;
                break;
            case 'create':
                [$n, $errors] = zu_create($src, (array) ($_POST['rows'] ?? []));
                flash($n ? 'Založeno úkolů: ' . $n . '.' . ($errors ? ' Nezaloženo: ' . implode(' ', $errors) : '') : ($errors ? implode(' ', $errors) : 'Nevybrali jste žádný úkol.'), $n ? 'ok' : 'error');
                redirect($n ? '/admin/ukoly' : '/admin/ukoly/ze-zapisu/' . $kind . '/' . $id);
            case 'resolutions':
                $n = zu_create_resolutions($src, (array) ($_POST['pick'] ?? []));
                flash($n ? 'Založeno úkolů z usnesení: ' . $n . '.' : 'Nevybrali jste žádné usnesení.', $n ? 'ok' : 'error');
                redirect($n ? '/admin/ukoly' : '/admin/ukoly/ze-zapisu/' . $kind . '/' . $id);
            default:
                not_found();
        }
    }
    render('ext/ukoly/ze_zapisu', ['title' => 'Úkoly ze zápisu', 'src' => $src, 'people' => $people, 'proposal' => $proposal, 'error' => $error, 'text' => $text,
        'aiOn' => zu_ai_on(), 'ro' => is_audit()]);
};
$route('GET', '/admin/ukoly/ze-zapisu/(schuze|shromazdeni)/(\d+)', $zuPage);
$route('POST', '/admin/ukoly/ze-zapisu/(schuze|shromazdeni)/(\d+)', $zuPage);
