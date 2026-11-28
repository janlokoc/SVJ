<?php /* Historie oprav jednotky (stránka jednotky v administraci). $rows = opr_for_unit(), $unitId. */ ?>
<section class="card" id="opravy" aria-labelledby="opr-unit-h">
  <h2 id="opr-unit-h">Historie oprav</h2>
  <?php if (!$rows): ?><p class="muted">Žádná evidovaná oprava se této jednotky netýkala.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Rok</th><th>Oprava</th><th>Stav</th><th>Cena</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td data-label="Rok"><?= (int) $r['year'] ?></td>
        <td data-label="Oprava"><a href="<?= url('/admin/opravy/' . (int) $r['id']) ?>"><?= e($r['title']) ?></a><?= (int) $r['is_claim'] ? ' <span class="tag">pojistná událost</span>' : '' ?></td>
        <td data-label="Stav"><span class="<?= opr_status_class($r['status']) ?>"><?= e(OPR_STATUS[$r['status']] ?? '') ?></span></td>
        <td data-label="Cena"><?= (float) $r['cost'] ? modf_money((float) $r['cost']) : ((float) $r['estimate'] ? 'odhad ' . modf_money((float) $r['estimate']) : '–') ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
  <p><a class="btn btn-small btn-ghost" href="<?= url('/admin/opravy/nova') ?>">+ Nová oprava</a></p>
</section>
