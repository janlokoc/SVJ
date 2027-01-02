<?php /* Revize domu pro obyvatele: $rows = revdom_rows() */
$light = ['ok' => 'done', 'soon' => 'wait', 'late' => 'must', 'none' => 'skip']; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Revize domu</h1><?php if ($rows): ?><p class="lead">Které revize a kontroly výbor hlídá, kdy proběhly naposledy a kdy je další termín.</p><?php endif ?></header>
  <?php if (!$rows): ?><?= empty_state(['icon' => 'wrench', 'title' => 'Tady uvidíte, zda jsou revize v pořádku', 'text' => 'Výtah, plyn, elektřina i hasicí přístroje: kdy proběhla kontrola a kdy bude další.', 'rows' => ['V pořádku', 'V pořádku', 'Blíží se'], 'href' => '/admin/revize/katalog', 'label' => 'Vybrat revize pro Váš dům', 'plus' => false]) ?><?php else: ?>
  <ul class="card revdom">
    <?php foreach ($rows as $r): ?>
    <li><span class="light light-<?= $light[$r['state']] ?>" aria-hidden="true"></span>
      <div><strong><?= e($r['title']) ?></strong>
        <small class="muted"><?php if ($r['last'] !== ''): ?><span>Naposledy</span> <?= cz_date($r['last']) ?><?php endif ?><?php if ($r['last'] !== '' && $r['next'] !== ''): ?> · <?php endif ?><?php if ($r['next'] !== ''): ?><span>Další termín</span> <?= cz_date($r['next']) ?><?php endif ?></small></div>
      <?php if ($r['state'] === 'late'): ?><span class="tag">Po termínu</span><?php elseif ($r['state'] === 'soon'): ?><span class="tag">Blíží se</span><?php elseif ($r['state'] === 'ok'): ?><span class="tag">V pořádku</span><?php else: ?><span class="tag">Bez termínu</span><?php endif ?></li>
    <?php endforeach ?>
  </ul>
  <p class="hint">Protokoly a podrobnosti má výbor. S dotazem se obraťte na výbor.</p>
  <?php endif ?>
</div>
