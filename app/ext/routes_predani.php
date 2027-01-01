<?php
declare(strict_types=1);

// Předání agendy novému výboru (app/ext/predani_lib.php).

$route('GET', '/admin/predani', function () {
    require_admin();
    render('ext/predani/page', ['title' => 'Předání agendy výboru', 'done' => handover_done(), 'f' => handover_facts(), 'print' => isset($_GET['protokol'])]);
});
$route('GET', '/admin/predani/predavaci-protokol.docx', function () {
    require_admin();
    vzor_docx_send('predavaci-protokol.docx', 'Protokol o předání agendy výboru', vzor_predani_blocks(handover_facts(), handover_done()));
});
$route('POST', '/admin/predani', function () {
    require_admin();
    handover_set(array_map('strval', (array) ($_POST['done'] ?? [])));
    flash('Uloženo.');
    redirect('/admin/predani');
});
