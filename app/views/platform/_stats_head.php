<?php /* Společná hlavička Statistik v konzoli: nadpis, záložky, popis záložky a volba období.
 * Vstup: $statsLead (popis), $statsDays (zvolené období nebo null = bez volby), $statsPath (adresa záložky). */
$statsTabs = ['/navstevnost' => 'Návštěvnost webu', '/zajem' => 'Zájem o funkce', '/vyuziti' => 'Využití funkcí', '/zaznamy' => 'Záznamy', '/pomale' => 'Pomalé požadavky'];
$statsPath = $statsPath ?? $GLOBALS['PATH']; ?>
<header class="page-head"><h1>Statistiky</h1></header>
<nav class="admin-tabs stats-tabs" aria-label="Statistiky"><?php foreach ($statsTabs as $sh => $sl): ?><a href="<?= url($sh) ?>"<?= $statsPath === $sh ? ' aria-current="page"' : '' ?>><?= e($sl) ?></a><?php endforeach ?></nav>
<p class="lead stats-lead"><?= $statsLead ?></p>
<?php if (($statsDays ?? null) !== null): ?>
<p class="chips"><?php foreach (STATS_PERIODS as $d => $label): ?><a href="<?= url($statsPath . '?dni=' . $d) ?>"<?= $statsDays === $d ? ' aria-current="page"' : '' ?>><?= e($label) ?></a> <?php endforeach ?></p>
<?php endif ?>
