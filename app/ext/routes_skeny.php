<?php
declare(strict_types=1);

// Hledání v naskenovaných dokumentech (app/ext/skeny_lib.php): fronta ke čtení a uložení textu, který přečetl prohlížeč.
// Kontrolní komise a účetní sem nemohou – čtení mění dokumenty.

$scanJson = function (array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

$route('GET', '/admin/dokumenty/skeny', function () use ($scanJson) {
    require_admin();
    if (!is_admin()) {
        $scanJson(['ok' => false], 403);
    }
    $scanJson(['ok' => true, 'docs' => scan_queue((int) ($_GET['dokument'] ?? 0))]);
});

$route('POST', '/admin/dokumenty/(\d+)/text-skenu', function (int $id) use ($scanJson) {
    require_admin();
    $n = scan_save($id, post('file'), (string) ($_POST['text'] ?? ''));
    $n === null ? $scanJson(['ok' => false], 409) : $scanJson(['ok' => true, 'chars' => $n]);
});
