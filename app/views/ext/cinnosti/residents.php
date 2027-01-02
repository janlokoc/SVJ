<?php /* Pro obyvatele: kdy dodavatelé naposledy potvrdili práci. $rows [['t', 'last' (potvrzení|null), 'next' ('Y-m-d'|'')]]. */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Práce v domě</h1>
    <?php if ($rows): ?><p class="lead">Kdy firma naposledy potvrdila hotovou práci a kdy přijde příště.</p><?php endif ?></header>
  <?php if (!$rows): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady uvidíte, kdy se naposledy uklízelo', 'text' => 'Úklid, zeleň nebo kontrola výtahu. Firma tu potvrdí hotovou práci a uvidíte, kdy přijde příště.', 'rows' => ['Hotovo', 'Hotovo', 'Příště'], 'href' => '/admin/cinnosti/nova', 'label' => 'Přidat první činnost']) ?><?php else: ?>
  <ul class="cin-list">
    <?php foreach ($rows as $r): ?>
      <li class="card"><h2><?= e($r['t']['title']) ?></h2>
        <?php if ($r['t']['place'] !== ''): ?><p class="muted"><?= e($r['t']['place']) ?></p><?php endif ?>
        <p>Naposledy: <strong><?= $r['last'] ? e(weekday_name((int) date('w', strtotime($r['last']['done_at']))) . ' ' . cz_date(substr($r['last']['done_at'], 0, 10))) : 'zatím nepotvrzeno' ?></strong></p>
        <p class="muted"><?= e(cin_schedule_label($r['t'])) ?><?= $r['next'] !== '' ? ' · příště ' . e(cz_date($r['next'])) : '' ?></p></li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</div>
