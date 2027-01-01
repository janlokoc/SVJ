<?php /* Ukázka oboru: přehled pro vedení. $kind, $o, $members, $meeting */
$ev = $meeting['event'] ?? null;
$quorate = $meeting && obor_quorate($kind, $meeting['total'], $meeting['present']); ?>
<div class="wrap page">
  <header class="page-head"><h1>Přehled</h1><p class="lead"><?= e(site('full')) ?> · <?= cz_plural(count($members), 'člen', 'členové', 'členů') ?></p></header>
  <?php if (!empty($live) && ($steps = obor_first_steps($kind)) && ($todo = array_filter($steps, fn($s) => !$s[0]))): ?>
  <section class="card obor-steps"><h2 class="h3">Než web ukážete členům</h2>
    <ul class="for-me-list"><?php foreach ($steps as [$ok, $what, $href]): ?><li><?php if ($ok): ?><span class="status status-done">hotovo</span> <?= e($what) ?><?php else: ?><a href="<?= url($href) ?>"><strong><?= e($what) ?></strong></a><?php endif ?></li><?php endforeach ?></ul></section>
  <?php endif ?>
  <?php $due = !empty($live) ? array_filter(upo_list('open'), fn($m) => $m['deadline'] !== '' && $m['deadline'] <= date('Y-m-d', strtotime('+' . UPO_WATCH_DAYS . ' days'))) : []; if ($due): ?>
  <section class="card"><h2 class="h3">Blíží se termín</h2><ul class="for-me-list"><?php foreach ($due as $m): ?><li><a href="<?= url('/admin/uredni-posta/' . (int) $m['id']) ?>"><strong><?= e(cz_date($m['deadline'])) ?></strong> <?= e($m['subject']) ?></a></li><?php endforeach ?></ul></section>
  <?php endif ?>
  <div class="mgr-grid">
    <?php if ($ev): ?>
    <section class="card">
      <h2 class="h3"><?= e($ev['title']) ?> <?= cz_date($ev['event_date']) ?></h2>
      <p><span class="status <?= $quorate ? 'status-done' : 'status-new' ?>"><?= $quorate ? 'Sejde se dost hlasů' : 'Zatím málo hlasů' ?></span></p>
      <p>Přislíbeno <?= $meeting['present'] ?> z <?= $meeting['total'] ?> hlasů, potřeba je <?= obor_quorum_votes($kind, $meeting['total']) ?>.</p>
      <p><a class="more" href="<?= url('/admin/schuze') ?>">Kdo přijde a co je potřeba připravit</a></p>
    </section>
    <?php endif ?>
    <section class="card">
      <h2 class="h3">Členové</h2>
      <?php if ($kind === 'honebni'): ?><p>Honební pozemky <?= str_replace('.', ',', (string) round(array_sum(array_column($members, 'area')), 2)) ?> ha, celkem <?= array_sum(array_column($members, 'votes')) ?> hlasů.</p>
      <?php else: ?><p>Každý člen má jeden hlas.</p><?php endif ?>
      <p><a class="more" href="<?= url('/admin/clenove') ?>">Seznam členů</a></p>
    </section>
    <?php if ($kind !== 'honebni' && (empty($live) || (int) val('SELECT COUNT(*) FROM unit_accounts') > 0)): $debt = all('SELECT balance FROM unit_accounts WHERE balance < 0'); ?>
    <section class="card">
      <h2 class="h3"><?= $kind === 'zahradky' ? 'Platby za parcely' : 'Členské příspěvky' ?></h2>
      <p><?= $debt ? 'Nezaplaceno: ' . count($debt) . ' z ' . count($members) . ', celkem ' . money_czk((int) -array_sum(array_map('floatval', array_column($debt, 'balance')))) . '.' : 'Vše je zaplaceno.' ?></p>
      <p><a class="more" href="<?= url($kind === 'zahradky' ? '/admin/parcely' : '/admin/prispevky') ?>"><?= $kind === 'zahradky' ? 'Parcely a odečty' : 'Kdo zaplatil' ?></a></p>
    </section>
    <?php endif ?>
    <section class="card">
      <h2 class="h3"><?= $kind === 'honebni' ? 'Mimo valnou hromadu' : 'Rozhodnutí mimo schůzi' ?></h2>
      <p><?= $kind === 'honebni' ? 'Kdo se ve lhůtě nevyjádří, souhlasí. Web ho do výsledku započítá sám.' : 'Jen když ho připouštějí stanovy.' ?></p>
      <p><a class="more" href="<?= url('/admin/rozhodovani') ?>">Výsledky</a></p>
    </section>
  </div>
</div>
