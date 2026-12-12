<?php /* Společná hlavička Statistik v konzoli: nadpis stránky, popis a volba období.
 * Vstup: $statsLead (popis), $statsDays (zvolené období nebo null = bez volby), $statsPath (adresa záložky). */
$statsTabs = ['/navstevnost' => 'Návštěvnost webu', '/zajem' => 'Zájem o funkce', '/vyuziti' => 'Využití funkcí', '/zaznamy' => 'Záznamy', '/pomale' => 'Pomalé požadavky'];
$statsPath = $statsPath ?? $GLOBALS['PATH']; ?>
<?php /* Stránky Statistik a Provozu jsou přímo v levém menu konzole (app/console_nav_lib.php) – bez druhé řady záložek. */ ?>
<header class="page-head"><h1><?= e($statsTabs[$statsPath] ?? 'Statistiky') ?></h1></header>
<p class="lead stats-lead"><?= $statsLead ?></p>
<?php if (($statsDays ?? null) !== null): ?>
<p class="chips"><?php foreach (STATS_PERIODS as $d => $label): ?><a href="<?= url($statsPath . '?dni=' . $d) ?>"<?= $statsDays === $d ? ' aria-current="page"' : '' ?>><?= e($label) ?></a> <?php endforeach ?></p>
<?php endif ?>
