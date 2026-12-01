<?php
declare(strict_types=1);

// Doporučení dodavatelů mezi domy (app/ext/doporuceni_lib.php).

$route('GET', '/admin/dodavatele/doporuceni', function () {
    require_admin();
    $field = trim((string) ($_GET['obor'] ?? ''));
    render('ext/doporuceni/page', ['title' => 'Doporučení dodavatelů', 'rows' => suprate_rows(), 'recs' => suprate_recommendations($field), 'field' => $field]);
});
$route('POST', '/admin/dodavatele/doporuceni', function () {
    require_admin();
    $err = suprate_save((int) post('supplier_id'), $_POST);
    flash($err ? implode(' ', $err) : 'Hodnocení je uložené.' . (post('shared') ? ' Ostatní domy ho uvidí bez údaje, který dům hodnotil.' : ''), $err ? 'error' : 'ok');
    redirect('/admin/dodavatele/doporuceni#vase');
});
