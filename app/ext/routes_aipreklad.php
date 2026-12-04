<?php
declare(strict_types=1);

// AI blok F: přehled a ruční oprava strojových překladů obsahu (app/ext/aipreklad_lib.php).
// Kontrolní komise stránky vidí (require_admin pustí jen GET), měnit je mohou správci.

$aifTrGuard = function (): array {
    $me = require_admin();
    if (!aif_tr_on()) {
        flash(aif_tr_off_reason(), 'error');   // proč stránka není dostupná – jinak by správce skončil na Přehledu bez vysvětlení
        redirect('/admin');
    }
    return $me;
};

$route('GET', '/admin/preklady', function () use ($aifTrGuard) {
    $aifTrGuard();
    $items = [];
    if (trim(setting('intro')) !== '') {
        $items[] = ['kind' => 'intro', 'id' => 0, 'title' => 'Úvodní text na hlavní stránce', 'date' => ''];
    }
    foreach (all('SELECT id, title, published_at FROM posts ORDER BY published_at DESC, id DESC LIMIT 40') as $p) {
        $items[] = ['kind' => 'post', 'id' => (int) $p['id'], 'title' => $p['title'], 'date' => $p['published_at']];
    }
    foreach (all("SELECT id, title, event_date FROM events WHERE event_date >= date('now','localtime','-30 day') ORDER BY event_date LIMIT 40") as $ev) {
        $items[] = ['kind' => 'event', 'id' => (int) $ev['id'], 'title' => $ev['title'], 'date' => $ev['event_date']];
    }
    foreach ($items as &$it) {
        $it['state'] = aif_tr_state($it['kind'], $it['id']);
        $t = aif_tr_get($it['kind'], $it['id']);
        $it['error'] = $t['error'] ?? '';
        $it['manual'] = (int) ($t['manual'] ?? 0);
    }
    unset($it);
    render('ext/aipreklad/list', ['title' => 'Překlady obsahu', 'items' => $items]);
});

$aifTrItem = function (string $kind, int|string $id) use ($aifTrGuard) {
    $aifTrGuard();
    $id = (int) $id;
    if (!isset(AIF_TR_FIELDS[$kind]) || ($kind === 'intro') !== ($id === 0)) {
        not_found();
    }
    $src = aif_tr_source($kind, $id) ?? not_found();
    $back = '/admin/preklady/' . $kind . '/' . $id;
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('do') === 'translate') {
            $r = aif_translate($kind, $id, true);
            isset($r['error']) ? flash($r['error'], 'error') : flash('Text je znovu přeložený do všech jazyků webu.');
            audit('Strojový překlad', AIF_TR_KINDS[$kind] . ': ' . mb_substr((string) ($src['title'] ?? $src['text'] ?? ''), 0, 80));
            redirect($back);
        }
        $lang = post('lang');
        $err = aif_tr_save_manual($kind, $id, $lang, (array) ($_POST['tr'] ?? []));
        $err ? flash($err, 'error') : flash('Opravený překlad (' . strtoupper($lang) . ') je uložený.');
        redirect($back . '?jazyk=' . rawurlencode($lang));
    }
    $lang = in_array($_GET['jazyk'] ?? '', aif_tr_langs(), true) ? (string) $_GET['jazyk'] : aif_tr_langs()[0];
    $t = aif_tr_get($kind, $id);
    render('ext/aipreklad/item', ['title' => 'Překlad: ' . AIF_TR_KINDS[$kind], 'kind' => $kind, 'id' => $id, 'src' => $src, 'lang' => $lang, 't' => $t,
        'state' => aif_tr_state($kind, $id, $src)]);
};
$route('GET', '/admin/preklady/(post|event|intro)/(\d+)', $aifTrItem);
$route('POST', '/admin/preklady/(post|event|intro)/(\d+)', $aifTrItem);
