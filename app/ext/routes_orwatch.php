<?php
declare(strict_types=1);

// Zápis v rejstříku (app/ext/orwatch_lib.php): jen čtení – data přináší cron platformy.

$route('GET', '/admin/zapis-v-rejstriku', function () {
    require_admin();
    $rec = orw_record();
    $cmp = $rec ? orw_compare($rec['data']['members'] ?? [], all("SELECT name, position FROM users WHERE active = 1 AND position <> ''")) : null;
    render('ext/orwatch/page', ['title' => 'Zápis v rejstříku', 'rec' => $rec, 'cmp' => $cmp, 'ico' => orw_ico(setting('ico'))]);
});
