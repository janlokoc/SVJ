<?php /* Přehled účetní domu (app/ext/ucetni_lib.php): $todo = accountant_todo(). */
$wait = array_values(array_filter($todo, fn($t) => $t[2] > 0));
$done = array_values(array_filter($todo, fn($t) => $t[2] === 0)); ?>
<div class="wrap page">
  <header class="page-head"><h1>Přehled</h1><p class="lead">Co v účetnictví domu <?= e(site('title')) ?> čeká na zpracování.</p>
    <?php if (plan_has('vydaje')): ?><span class="actions"><a class="btn" href="<?= url('/admin/vydaje/nova') ?>">+ Nahrát fakturu</a><a class="btn btn-ghost" href="<?= url('/admin/vydaje/denik') ?>">Účetní deník</a></span><?php endif ?></header>
  <section class="card">
    <h2>Čeká na zpracování</h2>
    <?php if (!$wait): ?><p><span class="light light-done" aria-hidden="true"></span> Všechno je zpracované.</p>
    <?php else: ?><ul class="ucp-list"><?php foreach ($wait as [$name, $hint, $n, $href, $urgent]): ?>
      <li><a href="<?= url($href) ?>"><b class="ucp-n<?= $urgent ? ' is-late' : '' ?>"><?= (int) $n ?></b><span><strong><?= e($name) ?></strong><small><?= e($hint) ?></small></span><?= icon('chevron') ?></a></li>
    <?php endforeach ?></ul><?php endif ?>
    <?php if ($wait && $done): ?><p class="hint">Nic nečeká: <?= e(implode(', ', array_map(fn($t) => mb_strtolower(mb_substr($t[0], 0, 1)) . mb_substr($t[0], 1), $done))) ?>.</p><?php endif ?>
  </section>
  <section class="card">
    <h2>Co smíte a co dělá výbor</h2>
    <p>Pracujete s platbami, fakturami, účetním deníkem, vyúčtováním a hospodařením domu. Příkazy do banky připravíte, podepisuje je výbor. Faktury schvaluje výbor, vlastníkům zveřejňuje hospodaření také výbor.</p>
    <p class="hint">Zprávy, hlasování ani účty obyvatel nevidíte. Každá Vaše změna se zapisuje do záznamů webu.</p>
  </section>
</div>
