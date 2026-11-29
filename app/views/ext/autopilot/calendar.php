<?php /* Roční kalendář výboru. $year, $rows = ap_calendar_items(), $today. */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/autopilot') ?>">← Co je potřeba</a></p>
  <header class="page-head"><h1>Roční kalendář výboru <?= (int) $year ?></h1>
    <p class="lead">Zaškrtněte povinnosti, které chcete hlídat. Založí se jako úkoly s termínem (Úkoly a usnesení) a připomenou se předem. Termíny jsou obvyklé – upravte je podle stanov a dohody s účetní.</p></header>
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="do" value="create">
    <fieldset class="ap-cal"><legend>Povinnosti roku <?= (int) $year ?></legend>
      <?php foreach ($rows as $k => [$title, $due, $note]): $exists = (bool) val('SELECT 1 FROM tasks WHERE title = ? AND due_date = ?', [$title, $due]); ?>
      <label class="check"><input type="checkbox" name="keys[]" value="<?= e($k) ?>"<?= !$exists && $due >= $today ? ' checked' : '' ?><?= $exists ? ' disabled' : '' ?>>
        <span><strong><?= e($title) ?></strong> <span class="muted">do <?= cz_date($due) ?></span><?= $exists ? ' <span class="tag">už založeno</span>' : '' ?><?= $note !== '' ? '<small>' . e($note) . '</small>' : '' ?></span></label>
      <?php endforeach ?>
    </fieldset>
    <div class="actions"><button class="btn" type="submit">Založit vybrané úkoly</button>
      <button class="btn btn-ghost" type="submit" name="do" value="skip">Teď ne</button></div>
  </form>
</div>
