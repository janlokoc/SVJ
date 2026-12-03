<?php /* Stránka shromáždění pro obyvatele: hlasování mobilem v sále, výsledky usnesení a zápis. $ev, $phoneUnits, $results, $minutes */ ?>
<?php if ($phoneUnits): ?>
  <div class="callout assembly-vote-call">
    <p><strong>Hlasujete v sále mobilem</strong> za <?= count($phoneUnits) === 1 ? 'jednotku' : 'jednotky' ?> <?= e(implode(', ', array_map(fn($id) => unit_name(one('SELECT * FROM units WHERE id = ?', [$id]) ?? ['entrance' => '', 'number' => '?']), $phoneUnits))) ?>. Kartu tentokrát nezvedejte.</p>
    <p class="actions"><a class="btn btn-big" href="<?= url('/shromazdeni/' . $ev['id'] . '/hlasovat') ?>">Otevřít hlasování</a></p>
  </div>
<?php endif ?>
<?php if ($results['motions'] || $minutes): ?>
  <section class="assembly-results">
    <h2>Výsledky</h2>
    <?php if ($results['motions']): ?>
    <ul class="result-list">
      <?php foreach ($results['motions'] as $r): ?>
        <li class="<?= $r['passed'] ? 'is-passed' : 'is-failed' ?>"><strong><?= $r['passed'] ? 'Přijato' : 'Nepřijato' ?>:</strong> <?= e($r['title']) ?>
          <small class="muted">– pro <?= percent_cz($r['basis'] === 'all' ? $r['yesOfAll'] : $r['yes']) ?> <?= $r['basis'] === 'all' ? 'všech hlasů' : 'přítomných' ?>, potřeba <?= e($r['label']) ?></small></li>
      <?php endforeach ?>
    </ul>
    <p class="hint">Výsledky jsou z hlasování na shromáždění. Závazné znění usnesení je v zápisu<?= $minutes ? '' : ', který výbor zveřejní v Dokumentech' ?>.</p>
    <?php endif ?>
    <?php if ($minutes): ?><?php $docs = $minutes; require __DIR__ . '/../../_doclist.php'; ?><?php endif ?>
  </section>
<?php endif ?>
