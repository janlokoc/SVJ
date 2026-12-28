<?php
declare(strict_types=1);

// Web služby: krátká stránka z papírového dopisu výborům (app/ext/nazor_lib.php). Není v menu ani v mapě webu a vyhledávače ji nemají ukazovat.
if ($PATH === '/nazor') {
    header('X-Robots-Tag: noindex');
    $error = '';
    if ($METHOD === 'POST') {   // CSRF hlídá index.php
        $error = post('website') !== '' ? '' : opinion_save(['time' => post('time'), 'inform' => post('inform'), 'blocker' => post('blocker'),
            'house' => post('house'), 'contact' => post('contact'), 'news' => post('news')]);   // skryté pole vyplnil robot: nic neukládat
        if ($error === '') {
            $_SESSION['opinion_done'] = ['house' => mb_substr(post('house'), 0, 120), 'contact' => post('contact') !== ''];
            redirect('/nazor');
        }
        http_response_code(422);
    }
    $done = $_SESSION['opinion_done'] ?? null;
    unset($_SESSION['opinion_done']);
    render('ext/nazor/stranka', ['title' => 'Váš názor', 'done' => $METHOD === 'GET' ? $done : null, 'error' => $error]);
    exit;
}
