<?php /* Brigády: termíny a u kterých je brigáda. $events */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Brigády</h1>
    <p class="lead">U termínu zapnete brigádu: napíšete úkoly a poučení o bezpečnosti. Obyvatelé se na stránce termínu přihlásí na úkol a potvrdí poučení; vy vidíte, kdo přijde, a vytisknete listinu s potvrzením poučení.</p></header>
  <?php if (!$events): ?><p class="empty">Žádný nadcházející termín. Nejdřív <a href="<?= url('/admin/terminy/novy') ?>">přidejte termín</a> brigády.</p><?php endif ?>
  <ul class="thread-list"><?php foreach ($events as $ev): ?>
    <li><a href="<?= url('/admin/brigady/' . (int) $ev['id']) ?>"><span class="thread-title"><?= e($ev['title']) ?></span>
      <span class="thread-meta"><?= cz_date($ev['event_date'], true) ?> · <?= $ev['is_brigade'] ? 'brigáda, přihlášeno ' . (int) $ev['n'] : 'zapnout brigádu' ?></span></a></li>
  <?php endforeach ?></ul>
</div>
