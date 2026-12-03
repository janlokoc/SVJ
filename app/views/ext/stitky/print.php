<?php /** Tisk štítků: archy A4, pozice a rozměry v mm posílá …/styl.css. @var array $t @var array $sheets @var int $count @var int $marks @var array $ents @var ?string $vchod */ ?>
<div class="stitky-bar no-print">
  <a class="btn btn-small btn-ghost" href="<?= url('/admin/jednotky/stitky/' . $t['id']) ?>">← Zpět k úpravám</a>
  <button class="btn btn-small" type="button" data-print>Vytisknout</button>
  <?php if ($ents): ?><nav class="stitky-ents" aria-label="Vchody">Tisknout: <a href="<?= url('/admin/jednotky/stitky/' . $t['id'] . '/tisk') ?>"<?= $vchod === null ? ' aria-current="true"' : '' ?>>všechny vchody</a><?php foreach ($ents as $en): ?> · <a href="<?= url('/admin/jednotky/stitky/' . $t['id'] . '/tisk?vchod=' . rawurlencode($en)) ?>"<?= $vchod === $en ? ' aria-current="true"' : '' ?>><?= $en === '' ? 'bez vchodu' : e(trim(unit_prefix() . ' ' . $en)) ?></a><?php endforeach ?></nav><?php endif ?>
  <span><?= e($t['name']) ?><?= $vchod !== null ? ' – ' . e($vchod === '' ? 'bez vchodu' : trim(unit_prefix() . ' ' . $vchod)) : '' ?> · <?= $count ?> <?= $count === 1 ? 'štítek' : ($count >= 2 && $count <= 4 ? 'štítky' : 'štítků') ?> na <?= count($sheets) ?> <?= count($sheets) === 1 ? 'archu' : 'arších' ?> A4. V okně tisku zvolte měřítko 100 % (skutečná velikost) a bez okrajů / záhlaví.</span>
</div>
<?php if (!$sheets): ?><p class="stitky-empty no-print">Není co tisknout – všechny jednotky jsou vynechané nebo nemají jméno.</p><?php endif ?>
<div class="stitky-pages" data-pdf-margin0>
<?php foreach ($sheets as $cells): ?>
  <div class="stitky-sheet">
    <?php foreach ($cells as $i => $l): if ($l === null) { continue; } ?>
    <div class="stitky-l p<?= $i ?>"><?php if ($t['number'] || $t['names'] === 'zadne' || !empty($l['number_only'])): ?><span class="n"><?= e($l['number']) ?></span><?php endif ?><?php if ($l['text'] !== ''): ?><span class="t"><?= e($l['text']) ?></span><?php endif ?></div>
    <?php endforeach ?>
    <?php for ($k = 0; $k < $marks; $k++): ?><i class="stitky-m m<?= $k ?>"></i><?php endfor ?>
  </div>
<?php endforeach ?>
</div>
