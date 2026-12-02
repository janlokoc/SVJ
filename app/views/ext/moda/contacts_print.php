<?php /* Kontakty k tisku (A4). $groups = moda_contacts_print(), $p = moda_poster(false) */ ?>
<div class="wrap page poster-page">
<div class="card board-print-tools no-print">
  <p class="actions"><a class="btn btn-small btn-ghost" href="<?= url('/admin/tisk') ?>">← Tiskové sestavy</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button> <a class="btn btn-small btn-ghost" href="<?= url('/admin/kontakty') ?>">Upravit kontakty</a></p>
  <p class="hint">Tiskne se, co je v části Kontakty. Tiskněte na A4 na výšku, záhlaví a zápatí prohlížeče vypněte.</p>
</div>
<article class="board-print">
  <header class="bp-head"><p class="poster-eyebrow">Důležité kontakty</p><h1><?= e($p['name']) ?></h1><p class="bp-date">Stav k <?= cz_date(date('Y-m-d')) ?></p></header>
  <?php if (!$groups): ?><p class="empty">V části Kontakty zatím nic není.</p><?php endif ?>
  <?php foreach ($groups as $g => $grp): ?>
  <section class="bp-contacts<?= $g === 'havarie' ? ' is-emergency' : '' ?>"><h2><?= e($grp['label']) ?></h2>
    <table class="bp-table"><tbody>
      <?php foreach ($grp['rows'] as $c): ?><tr><td><strong><?= e($c['name']) ?></strong><?= $c['role'] !== '' ? '<br><span>' . e($c['role']) . '</span>' : '' ?><?= $c['note'] !== '' ? '<br><small>' . e($c['note']) . '</small>' : '' ?></td>
        <td class="bp-phone"><?= e($c['phone']) ?></td><td><?= e($c['email']) ?></td></tr><?php endforeach ?>
    </tbody></table>
  </section>
  <?php endforeach ?>
  <p class="bp-foot">Web domu: <strong><?= e($p['web']) ?></strong></p>
</article>
</div>
