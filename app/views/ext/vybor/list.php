<?php $f = $form + ['title' => 'Schůze výboru', 'meet_date' => '', 'meet_time' => '18:00', 'place' => '', 'online_url' => '', 'chair' => '', 'recorder' => '']; ?>
<?php $none = !$upcoming && !$past; ?>
<div class="wrap page">
  <header class="page-head"><h1>Schůze výboru</h1>
    <?php if (!$none): ?><p class="lead">Jednání výboru – samostatně od shromáždění vlastníků (to je v <a href="<?= url('/admin/terminy') ?>">Termínech</a>). Program, pozvánka členům výboru, účast, hlasování o usneseních a zápis k tisku.</p><?php endif ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($ro): ?><p class="callout">Kontrolní komise vidí schůze výboru jen pro čtení.</p><?php endif ?>
  <?php if (!$members): ?><p class="callout">Zatím nikdo nemá funkci člena výboru. Funkci nastavíte u účtu v části <a href="<?= url('/admin/uzivatele') ?>">Uživatelé</a> – podle ní se sestaví účast a hlasování.</p><?php endif ?>

  <?php if ($none): ?><?= empty_state(['icon' => 'user', 'title' => 'Tady budou schůze výboru', 'text' => 'Program, pozvánka, účast, usnesení a zápis k tisku. Domluvené úkoly pak web pohlídá.', 'rows' => ['Pozvánka odeslána', 'Zápis hotový', 'Zápis hotový'], 'href' => '/admin/schuze-vyboru#nova-schuze', 'label' => 'Založit první schůzi', 'wait' => 'Schůze zakládá výbor.']) ?><?php endif ?>
  <?php if ($upcoming): ?>
  <h2>Připravované</h2>
  <ul class="cm-list">
    <?php foreach ($upcoming as $m): ?>
    <li class="card"><a href="<?= url('/admin/schuze-vyboru/' . $m['id']) ?>"><strong><?= e($m['title']) ?></strong> – <?= e(cm_when($m)) ?></a>
      <br><small class="muted"><?= e($m['place'] !== '' ? $m['place'] : ($m['online_url'] !== '' ? 'online' : 'místo neuvedeno')) ?> · bodů programu: <?= (int) $m['items'] ?> · <?= $m['invited_at'] !== '' ? 'pozvánka odeslána ' . e(cz_datetime($m['invited_at'])) : 'pozvánka zatím neodešla' ?></small></li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>

  <?php if (!$ro): ?>
  <details class="card cm-new add-form" id="nova-schuze"<?= $errors || !$upcoming ? ' open' : '' ?>><summary><strong>+ Nová schůze výboru</strong></summary>
    <form method="post" action="<?= url('/admin/schuze-vyboru/nova') ?>" class="form">
      <?= csrf_field() ?>
      <label>Název <input type="text" name="title" value="<?= e($f['title']) ?>" maxlength="200"></label>
      <div class="form-row">
        <label>Datum <input type="date" name="meet_date" value="<?= e($f['meet_date']) ?>" required></label>
        <label>Čas <input type="time" name="meet_time" value="<?= e($f['meet_time']) ?>"></label>
      </div>
      <label>Místo <input type="text" name="place" value="<?= e($f['place']) ?>" maxlength="200" placeholder="např. společenská místnost v přízemí"></label>
      <label>Odkaz na online jednání <small class="muted">(nepovinné – Teams, Meet, Zoom…)</small> <input type="url" name="online_url" value="<?= e($f['online_url']) ?>" maxlength="500" placeholder="https://"></label>
      <div class="form-row">
        <label>Předsedající <input type="text" name="chair" value="<?= e($f['chair']) ?>" maxlength="150"></label>
        <label>Zapisovatel <input type="text" name="recorder" value="<?= e($f['recorder']) ?>" maxlength="150"></label>
      </div>
      <?php if ($proposals): ?>
      <fieldset><legend>Návrhy do programu z úkolů</legend>
        <?php foreach ($proposals as $p): ?><label class="check"><input type="checkbox" name="tasks[]" value="<?= (int) $p['id'] ?>" checked> <?= e($p['title']) ?><?= !empty($p['assignee_name']) ? ' <small class="muted">(' . e($p['assignee_name']) . ')</small>' : '' ?></label><?php endforeach ?>
      </fieldset>
      <?php endif ?>
      <div class="actions"><button class="btn btn-big" type="submit">Založit schůzi</button></div>
    </form>
  </details>
  <?php endif ?>

  <?php if ($proposals): ?>
  <section class="card"><h2>Návrhy do programu příští schůze</h2>
    <ul class="plain-list"><?php foreach ($proposals as $p): ?><li><a href="<?= url('/admin/ukoly/' . $p['id']) ?>"><?= e($p['title']) ?></a><?= !empty($p['assignee_name']) ? ' <small class="muted">· ' . e($p['assignee_name']) . '</small>' : '' ?></li><?php endforeach ?></ul>
    <p class="hint">Návrhy vznikají tlačítkem „Navrhnout do programu příští schůze výboru“ u úkolu. Při založení schůze nebo v jejím programu je zařadíte jedním kliknutím.</p>
  </section>
  <?php endif ?>

  <?php if ($past): ?>
  <h2>Proběhlé</h2>
  <table class="table">
    <thead><tr><th>Schůze</th><th>Body</th><th>Zápis</th></tr></thead>
    <tbody>
    <?php foreach ($past as $m): ?>
      <tr><td data-label="Schůze"><a href="<?= url('/admin/schuze-vyboru/' . $m['id']) ?>"><strong><?= e(cz_date($m['meet_date'])) ?></strong> <?= e($m['title']) ?></a></td>
        <td data-label="Body"><?= (int) $m['items'] ?></td>
        <td data-label="Zápis"><a href="<?= url('/admin/schuze-vyboru/' . $m['id'] . '/zapis') ?>">k tisku</a><?= (int) $m['doc_id'] ? ' · <span class="tag">zveřejněný</span>' : '' ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
