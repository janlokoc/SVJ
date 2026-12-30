<?php
declare(strict_types=1);

// Web služby: veřejná kalkulačka ceny servisu výtahu (app/ext/kalkulacka_vytah_lib.php).
if ($METHOD === 'GET' && $PATH === '/cena-servisu-vytahu') {
    $kvyIn = kvy_input($_GET);
    render('ext/kalkulacka/vytah', ['title' => 'Kolik stojí servis výtahu: porovnejte svou cenu', 'in' => $kvyIn, 'r' => kvy_result($kvyIn), 'open' => $open]);
    exit;
}
