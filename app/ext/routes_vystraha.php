<?php
declare(strict_types=1);

// Dodržování pravidel domu u jednotky (app/ext/vystraha_lib.php): přiřazení hlášení, písemná výstraha, doručení.

$warnUnit = function (int $unitId): array {
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    if (!$unit) {
        not_found();
    }
    return $unit;
};
$route('POST', '/admin/zadosti/(\d+)/jednotka', function (int $id) {
    $u = require_admin();
    $err = breach_link($id, (int) ($_POST['unit_id'] ?? 0), (string) ($u['name'] ?? ''));
    if ($err === null) {
        audit('Porušení domovního řádu: přiřazení k jednotce', 'hlášení #' . $id);
    }
    flash($err ?? 'Uloženo.', $err ? 'error' : 'ok');
    redirect('/admin/zadosti/' . $id);
});
$route('GET', '/admin/jednotky/(\d+)/vystraha', function (int $unitId) use ($warnUnit) {
    require_admin();
    $unit = $warnUnit($unitId);
    $reports = breach_reports($unitId);
    $reason = implode("\n", array_map(fn($r) => '- ' . cz_date(substr($r['created_at'], 0, 10)) . ': ' . $r['subject'] . ($r['where'] !== '' ? ' (' . $r['where'] . ')' : ''), $reports));
    render('ext/vystraha/form', ['title' => 'Písemná výstraha – ' . unit_name($unit), 'unit' => $unit, 'reason' => $reason, 'days' => WARN_MIN_DAYS, 'error' => '']);
});
$route('POST', '/admin/jednotky/(\d+)/vystraha', function (int $unitId) use ($warnUnit) {
    $u = require_admin();
    $unit = $warnUnit($unitId);
    $reason = str_replace(["\r\n", "\r"], "\n", (string) ($_POST['reason'] ?? ''));
    $r = warn_create($unitId, $reason, (int) ($_POST['days'] ?? 0), (string) ($u['name'] ?? ''));
    if (is_string($r)) {
        render('ext/vystraha/form', ['title' => 'Písemná výstraha – ' . unit_name($unit), 'unit' => $unit, 'reason' => $reason, 'days' => (int) ($_POST['days'] ?? WARN_MIN_DAYS), 'error' => $r]);
        return;
    }
    audit('Písemná výstraha vystavena', unit_name($unit));
    redirect('/admin/jednotky/' . $unitId . '/vystraha/' . $r);
});
$route('GET', '/admin/jednotky/(\d+)/vystraha/(\d+)', function (int $unitId, int $id) use ($warnUnit) {
    require_admin();
    $unit = $warnUnit($unitId);
    $w = warn_get($id);
    if (!$w || (int) $w['unit_id'] !== $unitId) {
        not_found();
    }
    render('ext/vystraha/print', ['title' => 'Písemná výstraha', 'unit' => $unit, 'w' => $w]);
});
$route('POST', '/admin/jednotky/(\d+)/vystraha/(\d+)', function (int $unitId, int $id) use ($warnUnit) {
    require_admin();
    $unit = $warnUnit($unitId);
    $w = warn_get($id);
    if (!$w || (int) $w['unit_id'] !== $unitId) {
        not_found();
    }
    $err = warn_delivered($id, (string) ($_POST['delivered_on'] ?? ''));
    if ($err === null) {
        audit('Písemná výstraha doručena', unit_name($unit));
    }
    flash($err ?? 'Doručení zapsáno. Web připomene konec lhůty v Co je potřeba.', $err ? 'error' : 'ok');
    redirect('/admin/jednotky/' . $unitId . '#dodrzovani');
});
