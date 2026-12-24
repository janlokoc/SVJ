<?php /* Brigády: nadcházející a proběhlé. $upcoming, $past, $others = nadcházející termíny, které brigáda nejsou */
$row = fn(array $ev) => '<li><a href="' . url('/admin/brigady/' . (int) $ev['id']) . '"><span class="thread-title">' . e($ev['title']) . '</span><span class="thread-meta">'
    . cz_date($ev['event_date'], true) . ($ev['place'] !== '' ? ' · ' . e($ev['place']) : '') . ' · přihlášeno ' . (int) $ev['n'] . '</span></a></li>'; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Brigády</h1>
    <p class="lead">Napíšete, kdy a co se bude dělat. Obyvatelé se sami přihlásí na úkol a potvrdí poučení o bezpečnosti. Vy vidíte, kdo přijde, a vytisknete listinu k podpisu.</p>
    <p class="actions"><a class="btn" href="<?= url('/admin/brigady/nova') ?>">+ Nová brigáda</a></p></header>
  <?php if ($upcoming): ?><ul class="thread-list"><?= implode('', array_map($row, $upcoming)) ?></ul>
  <?php else: ?><p class="empty">Žádná brigáda není naplánovaná.</p><?php endif ?>
  <?php if ($others): ?><details class="card brigade-from"><summary>Brigáda už je v kalendáři jako termín</summary>
    <p class="hint">Vyberte termín a doplňte k němu úkoly, ať ho nemáte v kalendáři dvakrát.</p>
    <ul class="thread-list"><?php foreach ($others as $ev): ?><li><a href="<?= url('/admin/brigady/' . (int) $ev['id']) ?>"><span class="thread-title"><?= e($ev['title']) ?></span><span class="thread-meta"><?= cz_date($ev['event_date'], true) ?></span></a></li><?php endforeach ?></ul></details><?php endif ?>
  <?php if ($past): ?><h2>Proběhlé</h2><ul class="thread-list"><?= implode('', array_map($row, $past)) ?></ul><?php endif ?>
</div>
