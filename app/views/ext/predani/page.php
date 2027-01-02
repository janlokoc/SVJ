<?php /* Předání agendy výboru. $done, $f, $print */ ?>
<div class="wrap page narrow<?= $print ? ' print-doc' : '' ?>">
  <?php if (!$print): ?>
  <header class="page-head"><h1>Předání agendy výboru</h1>
    <p class="lead">Po volbě nového výboru: co zařídit a co si předat. Protokol k tisku se vyplní z toho, co je na webu.</p></header>
  <form method="post" action="<?= url('/admin/predani') ?>" class="card form"><?= csrf_field() ?>
    <?php foreach (HANDOVER_STEPS as $k => [$t, $d]): ?>
      <label class="check"><input type="checkbox" name="done[]" value="<?= $k ?>"<?= in_array($k, $done, true) ? ' checked' : '' ?>> <span><strong><?= e($t) ?></strong> <small><?= e($d) ?></small></span></label>
    <?php endforeach ?>
    <div class="actions"><button class="btn" type="submit">Uložit postup</button><a class="btn btn-ghost" href="<?= url('/admin/predani') ?>?protokol">Předávací protokol k tisku</a><a class="btn btn-ghost" href="<?= url('/admin/predani/predavaci-protokol.docx') ?>" download>Protokol ve Wordu</a></div>
    <p class="hint">Lhůty a postupy u úřadů jsou obecné; konkrétní požadavky ověřte u rejstříkového soudu a v bance. Nejde o právní radu.</p>
  </form>
  <?php else: ?>
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/predani') ?>">← Zpět</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <h1>Předávací protokol</h1>
  <p><?= e(site('full')) ?><?= setting('ico') !== '' ? ', IČO ' . e(setting('ico')) : '' ?> · předání agendy výboru dne ......................</p>
  <h2>Správci webu domu</h2>
  <ul><?php foreach ($f['admins'] as $a): ?><li><?= e($a['name']) ?><?= ($a['position'] ?? '') !== '' ? ' – ' . e(POSITIONS[$a['position']] ?? $a['position']) : '' ?> <small class="muted"><?= e($a['email']) ?></small></li><?php endforeach ?></ul>
  <h2>Vydané klíče a čipy</h2>
  <?php if ($f['keys']): ?><ul><?php foreach ($f['keys'] as $k): ?><li><?= e((string) ($k['label'] ?? '')) ?> – <?= e((string) ($k['holder'] ?? $k['person'] ?? '')) ?></li><?php endforeach ?></ul><?php else: ?><p>Na webu nejsou zapsané žádné nevrácené klíče.</p><?php endif ?>
  <h2>Smlouvy</h2>
  <?php if ($f['contracts']): ?><ul><?php foreach ($f['contracts'] as $c): ?><li><?= e((string) $c['subject']) ?><?= (string) $c['party'] !== '' ? ' – ' . e($c['party']) : '' ?><?= (string) $c['end_date'] !== '' ? ' (do ' . e(cz_date($c['end_date'])) . ')' : '' ?></li><?php endforeach ?></ul><?php else: ?><p>Na webu nejsou zapsané smlouvy.</p><?php endif ?>
  <h2>Rozpracované</h2>
  <p>Otevřené úkoly: <?= (int) $f['tasks'] ?> · nevyřešené závady: <?= (int) $f['tickets'] ?> (podrobně na webu domu).</p>
  <h2>Kroky předání</h2>
  <table class="table print-table"><tbody><?php foreach (HANDOVER_STEPS as $k => [$t]): ?><tr><td><?= e($t) ?></td><td><?= in_array($k, $done, true) ? 'hotovo' : '................' ?></td></tr><?php endforeach ?></tbody></table>
  <p>Předávající: ..................................................... Přebírající: .....................................................</p>
  <?php endif ?>
</div>
