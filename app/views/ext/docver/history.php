<?php /** Historie verzí dokumentu pro obyvatele. @var array $doc @var array $info @var array $versions */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/dokumenty') ?>">← Dokumenty</a></p>
  <h1><?= e($doc['title']) ?></h1>
  <section class="card">
    <h2>Aktuální verze</h2>
    <p><a class="btn" href="<?= url('/soubor/' . $doc['id']) ?>">Otevřít aktuální verzi</a></p>
    <p class="hint">Platí od <?= e(cz_datetime($info['uploaded_at'])) ?><?= $info['note'] !== '' ? ' · ' . e($info['note']) : '' ?></p>
  </section>
  <h2>Starší verze</h2>
  <p class="hint">Starší verze jsou jen pro srovnání – platí vždy aktuální verze.</p>
  <?php if (!$versions): ?><p class="empty">Starší verze nejsou.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Verze</th><th>Platila</th><th>Co se změnilo</th></tr></thead>
    <tbody><?php foreach ($versions as $v): ?>
      <tr><td data-label="Verze"><a href="<?= url('/soubor/' . $doc['id'] . '/verze/' . $v['id']) ?>"><?= e($v['original_name'] ?: 'soubor') ?></a> <small class="muted"><?= e(file_size((int) $v['size'])) ?></small></td>
        <td data-label="Platila"><?= e(cz_date($v['uploaded_at'])) ?> – <?= e(cz_date($v['archived_at'])) ?></td>
        <td data-label="Co se změnilo"><?= e($v['note']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</div>
