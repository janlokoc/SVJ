<?php
declare(strict_types=1);

// Konzole provozovatele: Sken zranitelností (app/ext/sken_lib.php). Jen čte, běh spouští GitHub Actions.

if ($PATH === '/sken') {
    render('ext/sken/console', ['title' => 'Sken zranitelností', 'runs' => sken_runs(), 'findings' => sken_findings(), 'problem' => sken_problem()]);
    exit;
}
