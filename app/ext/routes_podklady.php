<?php
declare(strict_types=1);

// Podklady k tisku na shromáždění (app/ext/podklady_lib.php).

$route('GET', '/admin/terminy/(\d+)/podklady', function (int $id) {
    require_admin();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    $p = presence($id);
    $copies = max(0, min(30, (int) ($_GET['moci'] ?? 3)));
    render('ext/podklady/pack', ['title' => 'Podklady k tisku – ' . $ev['title'], 'ev' => $ev, 'p' => $p, 'parts' => meeting_pack_parts($_GET),
        'motions' => meeting_pack_motions($ev), 'copies' => $copies, 'blankRows' => max(0, min(20, (int) ($_GET['radky'] ?? 0)))]);
});
