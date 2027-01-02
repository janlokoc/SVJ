<?php $id = (int) $m['id']; $act = url('/admin/schuze-vyboru/' . $id); $presentMembers = array_values(array_filter($att['members'], fn($a) => $a['status'] === 'present')); ?>
<div class="wrap page narrow cm-detail">
  <p class="crumbs"><a href="<?= url('/admin/schuze-vyboru') ?>">← Schůze výboru</a></p>
  <header class="page-head row"><h1><?= e($m['title']) ?> <small><?= e(cz_date($m['meet_date'])) ?></small></h1>
    <span class="actions"><a class="btn" href="<?= url('/admin/schuze-vyboru/' . $id . '/zapis') ?>">Zápis k tisku</a></span></header>
  <?php if ($ro): ?><p class="callout">Kontrolní komise vidí schůzi jen pro čtení.</p><?php endif ?>

  <section class="card" id="udaje">
    <dl class="pay-data">
      <dt>Kdy</dt><dd><?= e(cm_when($m)) ?></dd>
      <?php if ($m['place'] !== ''): ?><dt>Místo</dt><dd><?= e($m['place']) ?></dd><?php endif ?>
      <?php if ($m['online_url'] !== ''): ?><dt>Online</dt><dd><a href="<?= e($m['online_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($m['online_url']) ?></a></dd><?php endif ?>
      <?php if ($m['chair'] !== ''): ?><dt>Předsedající</dt><dd><?= e($m['chair']) ?></dd><?php endif ?>
      <?php if ($m['recorder'] !== ''): ?><dt>Zapisovatel</dt><dd><?= e($m['recorder']) ?></dd><?php endif ?>
      <dt>Pozvánka</dt><dd><?= $m['invited_at'] !== '' ? 'odeslána ' . e(cz_datetime($m['invited_at'])) : 'zatím neodešla' ?></dd>
    </dl>
    <?php if (!$ro): ?>
    <details class="details-action"><summary>Upravit údaje</summary>
      <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="edit">
        <label>Název <input type="text" name="title" value="<?= e($m['title']) ?>" maxlength="200"></label>
        <div class="form-row"><label>Datum <input type="date" name="meet_date" value="<?= e($m['meet_date']) ?>" required></label><label>Čas <input type="time" name="meet_time" value="<?= e($m['meet_time']) ?>"></label></div>
        <label>Místo <input type="text" name="place" value="<?= e($m['place']) ?>" maxlength="200"></label>
        <label>Odkaz na online jednání <input type="url" name="online_url" value="<?= e($m['online_url']) ?>" maxlength="500" placeholder="https://"></label>
        <div class="form-row"><label>Předsedající <input type="text" name="chair" value="<?= e($m['chair']) ?>" maxlength="150"></label><label>Zapisovatel <input type="text" name="recorder" value="<?= e($m['recorder']) ?>" maxlength="150"></label></div>
        <div class="actions"><button class="btn" type="submit">Uložit údaje</button></div>
      </form>
    </details>
    <form method="post" action="<?= $act ?>" class="cm-invite"<?= $m['invited_at'] !== '' ? ' data-confirm="Pozvánka už jednou odešla. Poslat ji znovu?"' : '' ?>><?= csrf_field() ?><input type="hidden" name="do" value="invite">
      <button class="btn<?= $m['invited_at'] !== '' ? ' btn-ghost' : '' ?>" type="submit"<?= $invitees ? '' : ' disabled' ?>><?= $m['invited_at'] !== '' ? 'Poslat pozvánku znovu' : 'Poslat pozvánku e-mailem' ?></button>
      <span class="hint"><?= $invitees ? 'Dostanou ji: ' . e(implode(', ', array_column($invitees, 'name'))) . '. Obsahuje datum, místo, odkaz na online jednání a program.' : 'Nikdo ze správců ani lidí s funkcí nemá e-mail.' ?></span></form>
    <?php endif ?>
  </section>

  <section class="card" id="ucast">
    <h2>Účast</h2>
    <p>Přítomno <strong><?= (int) $att['present'] ?> z <?= (int) $att['total'] ?></strong> členů výboru – výbor <strong><?= $att['quorate'] ? 'je usnášeníschopný' : 'není usnášeníschopný' ?></strong> <small class="muted">(potřeba je víc než polovina členů)</small>.</p>
    <?php if (!$att['members']): ?><p class="callout">Nikdo nemá funkci člena výboru – nastavte ji u účtů v části <a href="<?= url('/admin/uzivatele') ?>">Uživatelé</a>.</p><?php else: ?>
    <?php if (!$ro): ?><form method="post" action="<?= $act ?>"><?= csrf_field() ?><input type="hidden" name="do" value="attendance"><?php endif ?>
      <table class="table cm-att">
        <thead><tr><th>Člen výboru</th><th>Účast</th></tr></thead>
        <tbody>
        <?php foreach ($att['members'] as $a): ?>
          <tr><td data-label="Člen"><?= e($a['name']) ?> <small class="muted"><?= e(mb_strtolower($a['label'])) ?></small></td>
            <td data-label="Účast"><?php if ($ro): ?><?= e(CM_ATTENDANCE[$a['status']] ?? '') ?><?php else: ?>
              <label class="sr-only" for="st<?= (int) $a['id'] ?>">Účast – <?= e($a['name']) ?></label>
              <select id="st<?= (int) $a['id'] ?>" name="status[<?= (int) $a['id'] ?>]"><?php foreach (CM_ATTENDANCE as $k => $label): ?><option value="<?= $k ?>"<?= $a['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?php endif ?></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
      <?php if (!$ro): ?><div class="actions"><button class="btn btn-small" type="submit">Uložit účast</button></div>
    </form><?php endif ?>
    <?php endif ?>
    <h3>Hosté</h3>
    <?php if ($att['guests']): ?><ul class="plain-list"><?php foreach ($att['guests'] as $g): ?><li><?= e($g['name']) ?><?= $g['label'] !== '' ? ' <small class="muted">(' . e($g['label']) . ')</small>' : '' ?>
      <?php if (!$ro): ?><form method="post" action="<?= $act ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="guest-delete"><input type="hidden" name="attendance_id" value="<?= (int) $g['id'] ?>"><button class="link-danger" type="submit">odebrat</button></form><?php endif ?></li><?php endforeach ?></ul>
    <?php else: ?><p class="muted">Bez hostů.</p><?php endif ?>
    <?php if (!$ro): ?>
    <form method="post" action="<?= $act ?>" class="form-row cm-guest"><?= csrf_field() ?><input type="hidden" name="do" value="guest-add">
      <label>Host z uživatelů <select name="user_id"><option value="0">—</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach ?></select></label>
      <label>nebo jméno <input type="text" name="name" maxlength="150"></label>
      <label>Za koho / proč <input type="text" name="label" maxlength="80" placeholder="např. správce domu"></label>
      <div class="actions"><button class="btn btn-small" type="submit">Přidat hosta</button></div></form>
    <?php endif ?>
  </section>

  <section id="program">
    <h2>Program a usnesení</h2>
    <?php if (!$items): ?><p class="empty">Program zatím nemá žádný bod.</p><?php endif ?>
    <?php foreach ($items as $i => $it): $r = $results[(int) $it['id']]; ?>
    <article class="card cm-item<?= $it['resolution'] !== '' && $r['voted'] ? ($r['passed'] ? ' is-passed' : ' is-failed') : '' ?>" id="bod<?= (int) $it['id'] ?>">
      <h3><?= $i + 1 ?>. <?= e($it['title']) ?></h3>
      <?php if ($it['body'] !== ''): ?><div class="prose"><?= format_text($it['body']) ?></div><?php endif ?>
      <?php if ($it['resolution'] !== ''): ?>
        <p class="cm-resolution"><strong>Návrh usnesení:</strong> <?= e($it['resolution']) ?></p>
        <p class="cm-verdict">Pro <?= (int) $r['count']['yes'] ?> · proti <?= (int) $r['count']['no'] ?> · zdržel se <?= (int) $r['count']['abstain'] ?> (přítomno <?= (int) $r['present'] ?>) – <strong><?= e($r['verdict']) ?></strong></p>
        <?php if (!$ro && $presentMembers): ?>
        <details class="cm-vote"<?= !$r['voted'] ? ' open' : '' ?>><summary>Zapsat hlasování</summary>
          <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="vote"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
            <?php foreach ($presentMembers as $a): $v = $r['by'][(int) $a['id']] ?? ''; ?>
              <fieldset class="cm-vote-row"><legend><?= e($a['name']) ?></legend>
                <?php foreach (['' => '—'] + CM_VOTES as $k => $label): ?><label class="check"><input type="radio" name="vote[<?= (int) $a['id'] ?>]" value="<?= $k ?>"<?= $v === $k ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach ?>
              </fieldset>
            <?php endforeach ?>
            <div class="actions"><button class="btn btn-small" type="submit">Uložit hlasování</button></div>
          </form></details>
        <?php elseif (!$ro): ?><p class="hint">Hlasovat mohou jen přítomní členové výboru – nejdřív zapište účast.</p><?php endif ?>
      <?php endif ?>
      <?php if (!empty($tasks[(int) $it['id']])): ?><p class="cm-tasks">Úkoly: <?php foreach ($tasks[(int) $it['id']] as $k => $t): ?><?= $k ? ', ' : '' ?><a href="<?= url('/admin/ukoly/' . $t['id']) ?>"><?= e($t['title']) ?></a><?= (int) $t['done'] ? ' (hotovo)' : '' ?><?php endforeach ?></p><?php endif ?>
      <?php if (!$ro): ?>
      <div class="cm-item-actions">
        <?php if (function_exists('task_ready')): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/ukoly/novy?bod=' . (int) $it['id']) ?>">Založit úkol z bodu</a><?php endif ?>
        <form method="post" action="<?= $act ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="item-move"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
          <?php if ($i > 0): ?><button class="link" name="dir" value="up" type="submit" aria-label="Posunout bod výš">↑ výš</button><?php endif ?>
          <?php if ($i < count($items) - 1): ?><button class="link" name="dir" value="down" type="submit" aria-label="Posunout bod níž">↓ níž</button><?php endif ?></form>
        <details class="cm-item-edit"><summary>upravit</summary>
          <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="item-edit"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
            <label>Bod programu <input type="text" name="title" value="<?= e($it['title']) ?>" maxlength="300" required></label>
            <label>Podklady a průběh projednání <textarea name="body" rows="3"><?= e($it['body']) ?></textarea></label>
            <label>Návrh usnesení <small class="muted">(prázdné = bod bez hlasování)</small> <textarea name="resolution" rows="2"><?= e($it['resolution']) ?></textarea></label>
            <div class="actions"><button class="btn btn-small" type="submit">Uložit bod</button></div></form>
          <form method="post" action="<?= $act ?>" data-confirm="Smazat bod včetně hlasování?"><?= csrf_field() ?><input type="hidden" name="do" value="item-delete"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>"><button class="link-danger" type="submit">smazat bod</button></form>
        </details>
      </div>
      <?php endif ?>
    </article>
    <?php endforeach ?>

    <?php if (!$ro && $proposals): ?>
    <div class="card cm-proposals"><h3>Návrhy do programu z úkolů</h3>
      <ul class="plain-list"><?php foreach ($proposals as $p): ?><li><form method="post" action="<?= $act ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="proposal-add"><input type="hidden" name="task_id" value="<?= (int) $p['id'] ?>">
        <?= e($p['title']) ?> <button class="btn btn-small" type="submit">Zařadit do programu</button></form></li><?php endforeach ?></ul></div>
    <?php endif ?>

    <?php if (!$ro): ?>
    <form method="post" action="<?= $act ?>" class="card form cm-item-new"><?= csrf_field() ?><input type="hidden" name="do" value="item-add">
      <h3>Přidat bod programu</h3>
      <label>Bod programu <input type="text" name="title" maxlength="300" required placeholder="např. Výběr dodavatele opravy střechy"></label>
      <label>Podklady <small class="muted">(nepovinné)</small> <textarea name="body" rows="2"></textarea></label>
      <label>Návrh usnesení <small class="muted">(nepovinné – o něm výbor hlasuje)</small> <textarea name="resolution" rows="2" placeholder="Výbor schvaluje …"></textarea></label>
      <div class="actions"><button class="btn" type="submit">Přidat bod</button></div>
    </form>
    <?php endif ?>
  </section>

  <section class="card" id="prubeh">
    <h2>Průběh jednání a další ujednání</h2>
    <?php if ($ro): ?><div class="prose"><?= $m['notes'] !== '' ? format_text($m['notes']) : '<p class="muted">Nevyplněno.</p>' ?></div><?php else: ?>
    <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="notes">
      <label class="sr-only" for="cm-notes">Průběh jednání</label>
      <textarea id="cm-notes" name="notes" rows="5" placeholder="Zahájení, zprávy členů, diskuse, různé…"><?= e($m['notes']) ?></textarea>
      <?php $aiTarget = 'textarea[name=notes]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
      <div class="actions"><button class="btn btn-small" type="submit">Uložit průběh</button></div></form>
    <?php endif ?>
  </section>

  <section class="card" id="zverejneni">
    <h2>Zápis</h2>
    <p><a class="btn btn-small" href="<?= url('/admin/schuze-vyboru/' . $id . '/zapis') ?>">Otevřít zápis k tisku</a> <span class="hint">Zápis se sestaví z účasti, programu a hlasování. Vytiskněte ho nebo uložte jako PDF.</span></p>
    <?php if (!$ro && function_exists('zu_buttons')) { echo zu_buttons('schuze', $id); } /* AI blok H: úkoly ze zápisu */ ?>
    <?php if ($doc): ?>
      <p>Zveřejněno v Dokumentech: <a href="<?= url('/soubor/' . $doc['id']) ?>"><?= e($doc['title']) ?></a> <small class="muted">(<?= e(VISIBILITY[$doc['visibility']] ?? '') ?>)</small></p>
      <?php if (!$ro): ?><form method="post" action="<?= $act ?>" data-confirm="Zápis z Dokumentů odebrat?"><?= csrf_field() ?><input type="hidden" name="do" value="unpublish"><button class="link-danger" type="submit">Zrušit zveřejnění</button></form><?php endif ?>
    <?php elseif (!$ro): ?>
      <form method="post" action="<?= $act ?>" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="publish">
        <p class="hint">Zveřejnění je nepovinné. Nahrajte podepsaný zápis (PDF) – objeví se v Dokumentech v kategorii Zápisy.</p>
        <label>Soubor se zápisem <input type="file" name="file" accept=".pdf,.doc,.docx,.odt,.jpg,.jpeg,.png" required></label>
        <label>Kdo ho uvidí <select name="visibility"><option value="residents">Jen přihlášení obyvatelé</option><option value="public">Všichni (veřejné)</option></select></label>
        <div class="actions"><button class="btn btn-small" type="submit">Zveřejnit zápis</button></div></form>
    <?php else: ?><p class="muted">Zápis zatím není zveřejněný.</p><?php endif ?>
  </section>

  <?php if (!$ro): ?>
  <form method="post" action="<?= $act ?>" data-confirm="Smazat schůzi včetně programu, účasti a hlasování?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link-danger" type="submit">Smazat schůzi</button></form>
  <?php endif ?>
</div>
