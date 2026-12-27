<?php
declare(strict_types=1);

// Konzole provozovatele: Agenti (app/ext/agenti_lib.php) – přehled běhů a vydání ke schválení tlačítkem.

if ($PATH === '/agenti' && $METHOD === 'GET') {
    render('ext/agenti/console', ['title' => 'Agenti', 'agents' => agents_overview(),
        'pending' => release_pending(), 'releases' => release_list(8), 'cfg' => release_config(), 'live' => function_exists('meeting_live_anywhere') && meeting_live_anywhere()]);
    exit;
}
if ($PATH === '/agenti/videno' && $METHOD === 'POST') {
    $id = (int) post('id');
    if (agent_run_seen($id)) {
        platform_log('Agenti', 'běh #' . $id . ' vzat na vědomí');
    }
    flash('Vzato na vědomí, upozornění je pryč.', 'ok');
    redirect('/agenti');
}
if ($PATH === '/agenti/spojeni' && $METHOD === 'POST') {
    [$ok, $msg] = release_check();
    flash($msg, $ok ? 'ok' : 'error');
    platform_log('Vydání', 'kontrola spojení s GitHubem – ' . ($ok ? 'v pořádku' : 'chyba'));
    redirect('/agenti');
}
if ($PATH === '/agenti/vydani' && $METHOD === 'POST') {
    $id = (int) post('id');
    if (post('akce') === 'nasadit') {
        $err = release_approve($id);
        flash($err ?? 'Nasazení je spuštěné. Probíhá kontrola a testy, výsledek uvidíte tady za několik minut.', $err ? 'error' : 'ok');
        platform_log('Vydání', '#' . $id . ($err ? ' – ' . $err : ' – schváleno tlačítkem'));
    } else {
        release_reject($id, post('note'));
        flash('Vydání zůstává na stagingu.', 'ok');
        platform_log('Vydání', '#' . $id . ' – zatím ne');
    }
    redirect('/agenti');
}
