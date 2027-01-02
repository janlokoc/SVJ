<?php /* Protokoly a nálezy jedné revize. $m (maintenance), $protocols, $findings, $suppliers [id => název], $errors, $edit (nález ve formuláři nebo null). */
$f = $edit ?? ['id' => 0, 'description' => '', 'severity' => '', 'due_date' => '', 'supplier_id' => 0, 'status' => 'open', 'done_date' => '', 'note' => '', 'protocol_id' => $protocols[0]['id'] ?? 0];
$base = url('/admin/revize/' . (int) $m['id'] . '/nalezy'); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/revize') ?>">← Revize a údržba</a> · <a href="<?= url('/admin/revize/nalezy') ?>">Všechny otevřené nálezy</a></p>
  <header class="page-head"><h1><?= e($m['title']) ?></h1>
    <p class="lead"><?= $m['contractor'] !== '' ? 'Provádí ' . e($m['contractor']) . ' · ' : '' ?>Naposledy provedeno: <?= $m['last_date'] ? cz_date($m['last_date']) : '–' ?> · příští termín: <?= $m['next_date'] ? cz_date($m['next_date']) : '–' ?>.</p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <section class="card" aria-labelledby="revf-prot-h">
    <h2 id="revf-prot-h">Protokoly (revizní zprávy)</h2>
    <?php if (!$protocols): ?><p class="empty">Zatím žádný protokol.</p><?php else: ?>
    <ul class="revf-protocols">
      <?php foreach ($protocols as $p): ?><li><a href="<?= url('/soubor/' . (int) $p['document_id'] . '?nahled') ?>"><?= e($p['title']) ?></a> <small class="muted"><?= e($p['original_name']) ?></small>
        <form method="post" action="<?= $base ?>" class="inline-form" data-confirm="Smazat protokol i z Dokumentů? Zapsané nálezy zůstanou."><?= csrf_field() ?><input type="hidden" name="do" value="protocol_delete"><input type="hidden" name="protocol_id" value="<?= (int) $p['id'] ?>"><button class="link-danger" type="submit">Smazat protokol</button></form></li><?php endforeach ?>
    </ul>
    <?php endif ?>
    <form method="post" action="<?= $base ?>" enctype="multipart/form-data" class="form revf-upload">
      <?= csrf_field() ?><input type="hidden" name="do" value="protocol">
      <div class="form-row">
        <label>Soubor protokolu (PDF nebo sken) <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required></label>
        <label>Kdy revize proběhla <input type="date" name="done_date" value="<?= e((string) ($m['last_date'] ?: '')) ?>" max="<?= date('Y-m-d') ?>"></label>
      </div>
      <p class="hint">Protokol se uloží do Dokumentů v kategorii Revize a technická dokumentace a uvidí ho jen přihlášení obyvatelé a správci webu (veřejnost ne).</p>
      <button class="btn" type="submit">Nahrát protokol</button>
    </form>
  </section>

  <section class="revf-findings" aria-labelledby="revf-find-h">
    <h2 id="revf-find-h">Nálezy</h2>
    <?php if (!$findings): ?><p class="empty">K této revizi není zapsaný žádný nález.</p><?php else: ?>
    <table class="table revf-table">
      <thead><tr><th>Nález</th><th>Závažnost</th><th>Termín odstranění</th><th>Kdo řeší</th><th>Stav</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($findings as $x): $st = revf_state($x); ?>
        <tr<?= $st === 'overdue' ? ' class="revf-overdue"' : '' ?>>
          <td data-label="Nález"><?= nl2br(e($x['description'])) ?><?= $x['note'] !== '' ? '<br><small class="muted">' . e($x['note']) . '</small>' : '' ?></td>
          <td data-label="Závažnost"><span class="revf-sev revf-sev-<?= e($x['severity']) ?>"><?= e(explode(' – ', REVF_SEVERITY[$x['severity']] ?? '')[0]) ?></span></td>
          <td data-label="Termín odstranění"><?= $x['due_date'] !== '' ? cz_date($x['due_date']) : '–' ?><?php if ($st): ?> <span class="status status-<?= $st === 'overdue' ? 'new' : 'in_progress' ?>"><?= $st === 'overdue' ? 'po termínu' : 'blíží se' ?></span><?php endif ?></td>
          <td data-label="Kdo řeší"><?= $x['supplier'] ? e($x['supplier']) : '–' ?></td>
          <td data-label="Stav"><?= $x['status'] === 'done' ? '<span class="status status-done">odstraněno ' . cz_date($x['done_date']) . '</span>' : '<span class="status status-in_progress">otevřený</span>' ?></td>
          <td class="t-actions"><a href="<?= $base ?>?upravit=<?= (int) $x['id'] ?>#nalez-form">Upravit</a>
            <?php if ($x['status'] === 'open'): ?><form method="post" action="<?= $base ?>" class="done-form"><?= csrf_field() ?><input type="hidden" name="do" value="close"><input type="hidden" name="finding_id" value="<?= (int) $x['id'] ?>"><label class="sr-only" for="fd-<?= (int) $x['id'] ?>">Kdy odstraněno</label><input type="date" id="fd-<?= (int) $x['id'] ?>" name="done_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required><button class="link" type="submit">Odstraněno</button></form><?php endif ?>
            <form method="post" action="<?= $base ?>" data-confirm="Opravdu smazat nález?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="finding_id" value="<?= (int) $x['id'] ?>"><button class="link-danger" type="submit">Smazat nález</button></form></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>

    <form method="post" action="<?= $base ?>" class="card form" id="nalez-form">
      <h3><?= (int) $f['id'] ? 'Upravit nález' : 'Zapsat nový nález' ?></h3>
      <?= csrf_field() ?><input type="hidden" name="do" value="finding"><input type="hidden" name="finding_id" value="<?= (int) $f['id'] ?>">
      <label>Popis nálezu <textarea name="description" rows="3" required maxlength="2000"><?= e($f['description']) ?></textarea></label>
      <div class="form-row">
        <label>Závažnost <select name="severity" required><option value="">— vyberte —</option><?php foreach (REVF_SEVERITY as $k => $label): ?><option value="<?= $k ?>"<?= $f['severity'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
        <label>Termín odstranění <input type="date" name="due_date" value="<?= e($f['due_date']) ?>"></label>
      </div>
      <div class="form-row">
        <label>Kdo řeší <select name="supplier_id"><option value="0">— zatím nikdo —</option><?php foreach ($suppliers as $sid => $sname): ?><option value="<?= (int) $sid ?>"<?= (int) $f['supplier_id'] === (int) $sid ? ' selected' : '' ?>><?= e($sname) ?></option><?php endforeach ?></select></label>
        <?php if ($protocols): ?><label>Z protokolu <select name="protocol_id"><option value="0">—</option><?php foreach ($protocols as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $f['protocol_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['done_date'] !== '' ? cz_date($p['done_date']) : $p['original_name']) ?></option><?php endforeach ?></select></label><?php endif ?>
      </div>
      <?php if (!$suppliers): ?><p class="hint">Dodavatele, který nález odstraní, nejdřív přidejte v <a href="<?= url('/admin/dodavatele') ?>">evidenci dodavatelů</a>.</p><?php endif ?>
      <div class="form-row">
        <label>Stav <select name="status"><?php foreach (REVF_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
        <label>Datum odstranění <input type="date" name="done_date" value="<?= e($f['done_date']) ?>" max="<?= date('Y-m-d') ?>"></label>
      </div>
      <label>Poznámka <input type="text" name="note" value="<?= e($f['note']) ?>" maxlength="1000"></label>
      <div class="actions"><button class="btn" type="submit"><?= (int) $f['id'] ? 'Uložit změny' : 'Zapsat nález' ?></button><?php if ((int) $f['id']): ?><a class="btn btn-ghost" href="<?= $base ?>">Zrušit úpravu</a><?php endif ?></div>
    </form>
  </section>
</div>
