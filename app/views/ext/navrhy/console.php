<?php /* Konzole → Návrhy zlepšení. $items, $filter, $all */
$counts = array_count_values(array_column($all, 'status')); ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Návrhy zlepšení</h1>
    <p class="lead">Co by službu udělalo nejlepší volbou pro každé SVJ: nové povinnosti z legislativy, agenda výborů, co umí konkurence, bezpečnost a trendy. Návrhy přidává týdenní průzkum; o každém rozhodujete Vy. Schválené udělám na zkušebním webu a nasazení potvrdíte jako vždy.</p></header>
  <p class="navrhy-flow"><strong><?= (int) ($counts['new'] ?? 0) ?></strong> čeká na Vaše rozhodnutí · <strong><?= (int) ($counts['accepted'] ?? 0) ?></strong> schválených čeká na zpracování · <strong><?= (int) ($counts['in_progress'] ?? 0) ?></strong> rozpracováno · <strong><?= (int) ($counts['done'] ?? 0) ?></strong> hotovo</p>
  <p class="hint">Schváleno = rozhodl(a) jste, že se to udělá, ale práce ještě nezačala. Rozpracováno = je to na zkušebním webu. Hotovo = nasazeno.</p>
  <p class="set-tabs"><a href="<?= url('/navrhy') ?>"<?= $filter === '' ? ' aria-current="true"' : '' ?>>Vše (<?= count($all) ?>)</a>
    <?php foreach (PROPOSAL_STATUS as $k => $l): if (empty($counts[$k])) continue; ?> · <a href="<?= url('/navrhy') ?>?stav=<?= $k ?>"<?= $filter === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?> (<?= (int) $counts[$k] ?>)</a><?php endforeach ?></p>
  <?php if (!$items): ?><p class="empty">Zatím žádné návrhy. Přibudou po prvním běhu průzkumu.</p><?php endif ?>
  <?php foreach ($items as $p): ?>
  <details class="card zar-item" id="n<?= (int) $p['id'] ?>"<?= $p['status'] === 'new' ? ' open' : '' ?>>
    <summary><strong><?= e($p['title']) ?></strong>
      <span class="status <?= $p['status'] === 'done' ? 'status-done' : ($p['status'] === 'new' ? 'status-new' : 'status-wait') ?>"><?= e(PROPOSAL_STATUS[$p['status']] ?? $p['status']) ?></span>
      <span class="tag"><?= e(PROPOSAL_AREAS[$p['area']] ?? $p['area']) ?></span> <small class="muted">pracnost <?= e(PROPOSAL_EFFORT[$p['effort']] ?? $p['effort']) ?> · jistota <?= e($p['confidence']) ?></small></summary>
    <?php if ($p['benefit'] !== ''): ?><p><strong>Co dům získá:</strong> <?= e($p['benefit']) ?></p><?php endif ?>
    <?php if ($p['detail'] !== ''): ?><p><?= nl2br(e($p['detail'])) ?></p><?php endif ?>
    <?php if ($p['source'] !== ''): ?><p class="hint">Zdroj: <?= preg_match('~^https://[^\s"<>]+$~', $p['source']) ? '<a href="' . e($p['source']) . '" rel="noopener noreferrer" target="_blank">' . e($p['source']) . '</a>' : e($p['source']) ?></p><?php endif ?>
    <?php if ($p['note'] !== ''): ?><p class="hint"><?= nl2br(e($p['note'])) ?></p><?php endif ?>
    <form method="post" action="<?= url('/navrhy/' . (int) $p['id']) ?>" class="actions"><?= csrf_field() ?>
      <input type="text" name="note" placeholder="Poznámka (nepovinné)" aria-label="Poznámka k rozhodnutí" maxlength="500">
      <?php foreach (['accepted' => 'Schválit', 'postponed' => 'Odložit', 'rejected' => 'Zamítnout'] as $s => $l): if ($p['status'] === $s) continue; ?>
        <button class="btn btn-small<?= $s === 'accepted' ? '' : ' btn-ghost' ?>" name="status" value="<?= $s ?>" type="submit"><?= $l ?></button>
      <?php endforeach ?>
      <?php if ($p['status'] !== 'new'): ?><button class="btn btn-small btn-ghost" name="status" value="new" type="submit">Vrátit k rozhodnutí</button><?php endif ?>
    </form>
    <p class="hint">Přidáno <?= e(substr($p['created_at'], 0, 10)) ?><?= $p['decided_at'] ? ' · změněno ' . e(substr($p['decided_at'], 0, 10)) : '' ?> · #<?= (int) $p['id'] ?></p>
  </details>
  <?php endforeach ?>
</div>
