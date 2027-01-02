<?php /* Skutečný web oboru: svolání schůze nebo akce. $kind, $o, $ev, $docs, $documents, $errors */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/schuze') ?>">← <?= e($o['meeting']) ?> a akce</a></p>
  <h1><?= e($title) ?></h1>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <form method="post" class="card form"><?= csrf_field() ?>
    <label>Název <input type="text" name="title" value="<?= e($ev['title']) ?>" required maxlength="200"></label>
    <div class="form-row"><label>Datum <input type="date" name="event_date" value="<?= e($ev['event_date']) ?>" required></label>
      <label>Čas <input type="time" name="event_time" value="<?= e($ev['event_time']) ?>"<?= $ev['rsvp'] ? ' required' : '' ?>></label></div>
    <?php if ($ev['rsvp']): ?><p class="hint"><?= $kind === 'honebni' ? 'Místo, datum, hodinu a pořad musí dostat všichni členové předem. Návrh nájemní smlouvy a hospodaření mají být k nahlédnutí nejpozději 15 dní před valnou hromadou (§ 22 odst. 2 zákona o myslivosti).'
      : 'Pozvánka má být u členů nejméně 30 dnů předem, pokud stanovy neurčí jinak (§ 249 odst. 1 občanského zákoníku).' ?></p><?php endif ?>
    <label>Místo <input type="text" name="place" value="<?= e($ev['place']) ?>" maxlength="200"<?= $ev['rsvp'] ? ' required' : '' ?>></label>
    <label>Poznámka (nepovinné) <input type="text" name="note" value="<?= e($ev['note']) ?>" maxlength="450"<?= $ev['rsvp'] ? ' placeholder="Prezence od 17:30."' : '' ?>></label>
    <?php if ($ev['rsvp']): ?><label>Pořad jednání <textarea name="program" rows="8" maxlength="4000"><?= e($ev['program']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=program]'; $aiTasks = ['program', 'polish']; $aiContext = ''; $aiFields = []; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <?php if ($documents): ?><details<?= $docs ? ' open' : '' ?>><summary>Přiložit podklady z Dokumentů</summary><?php foreach ($documents as $d): ?><label class="check"><input type="checkbox" name="documents[]" value="<?= (int) $d['id'] ?>"<?= in_array((int) $d['id'], $docs, true) ? ' checked' : '' ?>> <span><?= e($d['title']) ?></span></label><?php endforeach ?></details><?php endif ?>
    <?php endif ?>
    <?php if ($ev['rsvp'] || !$ev['id']): ?><label class="check"><input type="checkbox" name="mail" value="1"<?= !$ev['id'] && $ev['rsvp'] ? ' checked' : '' ?>> <span>Poslat členům e-mailem</span></label><?php endif ?>
    <div class="actions"><button class="btn btn-big" type="submit"><?= $ev['id'] ? ($ev['rsvp'] ? 'Uložit schůzi' : 'Uložit akci') : ($ev['rsvp'] ? 'Svolat schůzi' : 'Přidat akci') ?></button></div>
  </form>
  <?php if ($ev['id']): ?><form method="post" action="<?= url('/admin/schuze/' . $ev['id'] . '/smazat') ?>" data-confirm="Smazat „<?= e($ev['title']) ?>“ i s potvrzenou účastí?"><?= csrf_field() ?><button class="btn btn-ghost btn-small btn-danger" type="submit"><?= $ev['rsvp'] ? 'Smazat schůzi' : 'Smazat akci' ?></button></form><?php endif ?>
</div>
