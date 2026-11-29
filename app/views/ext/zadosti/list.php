<?php /* Žádosti obyvatele: $types (zadost_types_for), $rows (zadost_mine), $units. */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Žádosti</h1>
    <p class="lead">Oznamte výboru změnu nebo o něco požádejte. Žádost vyřídí výbor nebo správce domu; o výsledku Vám přijde e-mail a stav uvidíte tady.</p></header>
  <?php foreach (ZADOST_GROUPS as $g => $gname): $in = array_filter($types, fn($t) => $t[1] === $g); if (!$in) { continue; } ?>
  <section class="zad-group">
    <h2><?= e($gname) ?></h2>
    <ul class="zad-grid">
      <?php foreach ($in as $k => $t): ?>
      <li><a class="zad-tile" href="<?= url('/zadosti/nova/' . $k) ?>"><?= icon('doc') ?> <span><strong><?= e($t[0]) ?></strong><small><?= e($t[4]) ?></small></span></a></li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
  <section class="card">
    <h2>Odeslané žádosti</h2>
    <?php if (!$rows): ?><p class="empty">Zatím jste žádnou žádost neposlali.</p><?php else: ?>
    <table class="table" data-no-tools>
      <thead><tr><th>Žádost</th><th>Jednotka</th><th>Odesláno</th><th>Stav</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td data-label="Žádost"><a href="<?= url('/zadosti/' . $r['id']) ?>"><?= e(zadost_title($r)) ?></a></td>
          <td data-label="Jednotka" translate="no"><?= (int) $r['unit_id'] ? e($units[(int) $r['unit_id']] ?? '') : '—' ?></td>
          <td data-label="Odesláno"><?= e(cz_datetime($r['created_at'])) ?></td>
          <td data-label="Stav"><span class="status status-zad-<?= e($r['status']) ?>"><?= e(zadost_status_label($r)) ?></span></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <?php endif ?>
  </section>
</div>
