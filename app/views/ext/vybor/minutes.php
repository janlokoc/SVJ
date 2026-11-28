<?php
$present = array_values(array_filter($att['members'], fn($a) => $a['status'] === 'present'));
$excused = array_values(array_filter($att['members'], fn($a) => $a['status'] === 'excused'));
$absent = array_values(array_filter($att['members'], fn($a) => in_array($a['status'], ['', 'absent'], true)));
$names = fn(array $rows) => implode(', ', array_map(fn($a) => $a['name'] . ($a['label'] !== '' ? ' (' . mb_strtolower($a['label']) . ')' : ''), $rows));
$n = 1;
?>
<div class="wrap page narrow print-doc minutes cm-minutes">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/schuze-vyboru/' . $m['id']) ?>">← Schůze výboru</a> <button class="btn btn-small" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <p class="hint no-print">Zápis je sestavený z údajů schůze, účasti, programu a hlasování. Text v rámečcích můžete před tiskem doplnit přímo na stránce; tyto úpravy se neukládají. Hotový zápis můžete u schůze zveřejnit vlastníkům.</p>
  <h1>Zápis ze schůze výboru</h1>
  <p><strong><?= e(site('full')) ?></strong><?= setting('ico') !== '' ? ', IČO ' . e(setting('ico')) : '' ?><br><?= e(setting('address')) ?></p>
  <dl class="pay-data">
    <dt>Jednání</dt><dd><?= e($m['title']) ?></dd>
    <dt>Datum a čas</dt><dd><?= e(cm_when($m)) ?></dd>
    <?php if ($m['place'] !== ''): ?><dt>Místo</dt><dd><?= e($m['place']) ?></dd><?php endif ?>
    <?php if ($m['online_url'] !== ''): ?><dt>Online</dt><dd>jednání bylo možné sledovat a účastnit se ho i na dálku</dd><?php endif ?>
    <dt>Předsedající</dt><dd<?= $m['chair'] === '' ? ' contenteditable="true" class="fill"' : '' ?>><?= $m['chair'] !== '' ? e($m['chair']) : '&nbsp;' ?></dd>
    <dt>Zapisovatel</dt><dd<?= $m['recorder'] === '' ? ' contenteditable="true" class="fill"' : '' ?>><?= $m['recorder'] !== '' ? e($m['recorder']) : '&nbsp;' ?></dd>
  </dl>

  <h2><?= $n++ ?>. Účast a usnášeníschopnost</h2>
  <p>Přítomni členové výboru: <?= $present ? e($names($present)) : '—' ?>.<br>
    <?php if ($excused): ?>Omluveni: <?= e($names($excused)) ?>.<br><?php endif ?>
    <?php if ($absent): ?>Nepřítomni: <?= e($names($absent)) ?>.<br><?php endif ?>
    <?php if ($att['guests']): ?>Hosté: <?= e($names($att['guests'])) ?>.<br><?php endif ?>
    Přítomno je <?= (int) $att['present'] ?> z <?= (int) $att['total'] ?> členů výboru, výbor <strong><?= $att['quorate'] ? 'je usnášeníschopný' : 'není usnášeníschopný' ?></strong>.</p>

  <?php if ($items): ?>
  <h2><?= $n++ ?>. Program</h2>
  <ol><?php foreach ($items as $it): ?><li><?= e($it['title']) ?></li><?php endforeach ?></ol>

  <h2><?= $n++ ?>. Projednání bodů a usnesení</h2>
  <?php foreach ($items as $i => $it): $r = $results[(int) $it['id']]; ?>
    <h3><?= $i + 1 ?>) <?= e($it['title']) ?></h3>
    <?php if ($it['body'] !== ''): ?><div class="prose"><?= format_text($it['body']) ?></div><?php endif ?>
    <?php if ($it['resolution'] !== ''): ?>
      <p><strong>Návrh usnesení k bodu <?= $i + 1 ?>:</strong> <?= e($it['resolution']) ?><br>
        Hlasování: pro <?= (int) $r['count']['yes'] ?>, proti <?= (int) $r['count']['no'] ?>, zdržel se <?= (int) $r['count']['abstain'] ?> (přítomno <?= (int) $r['present'] ?> členů).
        <?php if ($r['names']['no']): ?>Proti: <?= e(implode(', ', $r['names']['no'])) ?>.<?php endif ?>
        <?php if ($r['names']['abstain']): ?>Zdržel se: <?= e(implode(', ', $r['names']['abstain'])) ?>.<?php endif ?><br>
        Usnesení <strong><?= !$r['voted'] ? 'nebylo hlasováno' : ($r['passed'] ? 'bylo přijato' : 'nebylo přijato') ?></strong><?= $r['voted'] && !$r['quorate'] ? ' (výbor nebyl usnášeníschopný)' : '' ?>.</p>
    <?php endif ?>
    <?php if (!empty($tasks[(int) $it['id']])): ?>
      <p>Úkoly: <?php foreach ($tasks[(int) $it['id']] as $k => $t): ?><?= $k ? '; ' : '' ?><?= e($t['title']) ?><?= $t['assignee'] !== '' ? ' – ' . e($t['assignee']) : '' ?><?= $t['due_date'] ? ', termín ' . e(cz_date((string) $t['due_date'])) : '' ?><?php endforeach ?>.</p>
    <?php endif ?>
  <?php endforeach ?>
  <?php endif ?>

  <h2><?= $n++ ?>. Průběh jednání a různé</h2>
  <?php if ($m['notes'] !== ''): ?><div class="prose"><?= format_text($m['notes']) ?></div><?php else: ?><div contenteditable="true" class="fill fill-block">Sem doplňte průběh jednání, zprávy členů a diskusi.</div><?php endif ?>

  <h2><?= $n ?>. Závěr</h2>
  <div contenteditable="true" class="fill fill-block">Předsedající ukončil schůzi v …… hodin.</div>
  <p>V <?= e(trim(explode(',', setting('address'))[1] ?? '…………')) ?> dne <?= cz_date(date('Y-m-d'), true) ?></p>
  <div class="sign-row"><div>...............................................<br>předsedající</div><div>...............................................<br>zapisovatel</div></div>
</div>
