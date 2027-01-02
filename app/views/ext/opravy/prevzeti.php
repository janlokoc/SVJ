<?php /* Převzetí opravy, vady a záruka. $r, $s (opr_steps), $f (hodnoty formuláře), $errors, $defects. */
$ro = is_audit();
$base = '/admin/opravy/' . (int) $r['id'];
$rows = max(2, count($f['defect']) + 1); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url($base . '#postup') ?>">← <?= e($r['title']) ?></a></p>
  <header class="page-head"><h1>Převzetí opravy</h1>
    <p class="lead">Projděte dílo s firmou, zapište vady a kdy je odstraní. Web pak hlídá termíny i konec záruky.</p><?= help_link('velka-oprava') ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <p><a class="btn btn-small btn-ghost" href="<?= url($base . '/protokol') ?>">Protokol k tisku</a></p>

  <?php if ($defects): ?>
  <section class="card" id="vady" aria-labelledby="opr-vady-h">
    <h2 id="opr-vady-h">Vady</h2>
    <ul class="plain-list">
      <?php foreach ($defects as $d): ?><li><?= e($d['text']) ?> <small class="<?= $d['done_on'] === '' && $d['due_on'] !== '' && $d['due_on'] < date('Y-m-d') ? 'is-neg' : 'muted' ?>"><?= $d['done_on'] !== '' ? 'odstraněno ' . cz_date($d['done_on']) : ($d['due_on'] !== '' ? 'odstranit do ' . cz_date($d['due_on']) : 'bez termínu') ?></small>
        <?php if (!$ro): ?><br><form method="post" class="inline-form" action="<?= url($base . '/vada/' . (int) $d['id']) ?>"><?= csrf_field() ?><button class="link-btn" type="submit"><?= $d['done_on'] === '' ? 'odstraněno' : 'vrátit' ?></button></form>
        <form method="post" class="inline-form" action="<?= url($base . '/vada/' . (int) $d['id']) ?>" data-confirm="Smazat tuto vadu?"><?= csrf_field() ?><input type="hidden" name="do" value="smazat"><button class="link-danger" type="submit">smazat</button></form><?php endif ?></li><?php endforeach ?>
    </ul>
  </section>
  <?php endif ?>

  <?php if (!$ro): ?>
  <form method="post" class="card form" action="<?= url($base . '/prevzeti') ?>">
    <?= csrf_field() ?>
    <div class="form-row">
      <label>Převzato dne <input type="date" name="handover_on" required max="<?= date('Y-m-d') ?>" value="<?= e($f['handover_on']) ?>"></label>
      <label>Záruka (měsíce) <input type="text" name="warranty_months" inputmode="numeric" maxlength="3" value="<?= e($f['warranty_months']) ?>"></label>
      <label>Skutečná cena (Kč) <input type="text" name="cost" inputmode="decimal" value="<?= e($f['cost']) ?>"></label>
    </div>
    <p class="hint">Záruku opište ze smlouvy. Skryté vady stavby jde vytknout nejpozději do pěti let od převzetí (§ 2629 odst. 1 občanského zákoníku), vždy bez zbytečného odkladu.</p>
    <fieldset>
      <legend><?= $defects ? 'Další vady' : 'Vady a nedodělky' ?></legend>
      <?php for ($i = 0; $i < $rows; $i++): ?><div class="form-row">
        <label>Vada <input type="text" name="defect[<?= $i ?>]" maxlength="500" value="<?= e($f['defect'][$i] ?? '') ?>"></label>
        <label>Odstranit do <input type="date" name="due[<?= $i ?>]" value="<?= e($f['due'][$i] ?? '') ?>"></label>
      </div><?php endfor ?>
      <p class="hint">Bez vad nechte prázdné. Další řádky přibudou po uložení.</p>
    </fieldset>
    <div class="actions"><button class="btn btn-big" type="submit"><?= $s['handover_on'] !== '' ? 'Uložit převzetí' : 'Zapsat převzetí' ?></button><a class="btn btn-ghost" href="<?= url($base) ?>">Zpět na opravu</a></div>
  </form>
  <?php endif ?>
</div>
