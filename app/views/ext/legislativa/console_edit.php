<?php
/** Konzole: úprava legislativní novinky. @var ?array $n @var array $f (formulář) @var array $errors @var ?array $stats @var ?array $candidate */
$published = ($n['status'] ?? 'draft') === 'published';
?>
<div class="wrap page law-console">
  <p class="crumbs"><a href="<?= url('/legislativa') ?>">← Legislativní novinky</a></p>
  <header class="page-head"><h1><?= $n ? e($n['title'] !== '' ? $n['title'] : 'Koncept') : 'Nová legislativní novinka' ?></h1>
    <p class="lead"><?php if ($published): ?><span class="status status-done">Zveřejněno <?= e(cz_date(substr((string) $n['published_at'], 0, 10))) ?></span>
      <?php if ($stats): ?> Týká se <?= $stats['houses'] ?> domů · vyřízeno <?= $stats['done'] ?> · netýká se <?= $stats['na'] ?> · čeká <?= max(0, $stats['houses'] - $stats['done'] - $stats['na']) ?>.<?php endif ?>
      <?php else: ?><span class="status status-in_progress">Koncept</span> Domy ho nevidí, dokud ho nezveřejníte.<?php endif ?></p></header>
  <?php if ($errors): ?><div class="flash flash-error" role="alert"><?= e(implode(' ', $errors)) ?></div><?php endif ?>
  <?php if ($candidate): ?><div class="card card-soft law-cand-src"><p><strong>Podklad z hlídaného zdroje</strong> (<?= e($candidate['source']) ?>) – obsah cizího webu, ověřte ho:</p>
    <p><?= e($candidate['title']) ?><?php if ($candidate['link'] !== ''): ?> · <a href="<?= e($candidate['link']) ?>" rel="noopener noreferrer nofollow">otevřít zdroj</a><?php endif ?></p></div><?php endif ?>

  <form method="post" class="card form law-form"><?= csrf_field() ?>
    <label>Nadpis <input type="text" name="title" maxlength="200" value="<?= e($f['title']) ?>" required></label>
    <label>Co se mění a proč <small class="muted">(srozumitelně pro výbor, bez paragrafů navíc)</small>
      <textarea name="body" rows="7" maxlength="6000" required><?= e($f['body']) ?></textarea></label>
    <label>Co má výbor udělat <small class="muted">(krok na řádek; nepovinné)</small>
      <textarea name="steps" rows="4" maxlength="3000"><?= e($f['steps']) ?></textarea></label>
    <div class="two-col">
      <label>Datum účinnosti <input type="date" name="effective" value="<?= e($f['effective']) ?>"></label>
      <label>Pro koho platí <select name="audience"><?php foreach (law_audiences() as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === $f['audience'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    </div>
    <div class="two-col">
      <label>Závažnost <select name="severity"><?php foreach (LAW_SEVERITY as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === $f['severity'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Termín pro výbor <small class="muted">(jen u povinnosti)</small> <input type="date" name="due" value="<?= e($f['due']) ?>"></label>
    </div>
    <div class="two-col">
      <label>Zdroj – název <small class="muted">(např. zákon č. 67/2013 Sb., vyhláška)</small> <input type="text" name="source_label" maxlength="200" value="<?= e($f['source_label']) ?>"></label>
      <label>Zdroj – odkaz <input type="url" name="source_url" maxlength="500" placeholder="https://" value="<?= e($f['source_url']) ?>"></label>
    </div>
    <p class="hint">„Domy, které používají“ funkci = dům ji má v evidenci (stejně jako v přehledu Využití funkcí). Novinka se domu ukazuje ještě rok po datu účinnosti.</p>
    <div class="actions">
      <?php if ($published): ?>
        <button class="btn" type="submit" name="action" value="save">Uložit opravu</button>
      <?php else: ?>
        <button class="btn btn-ghost" type="submit" name="action" value="save">Uložit koncept</button>
        <button class="btn" type="submit" name="action" value="publish">Uložit a zveřejnit</button>
      <?php endif ?>
    </div>
  </form>
  <?php if ($n): ?>
  <div class="actions law-danger">
    <?php if ($published): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unpublish"><button class="btn btn-ghost" type="submit">Zrušit zveřejnění</button></form>
    <?php else: ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-ghost" type="submit">Smazat koncept</button></form>
    <?php endif ?>
  </div>
  <?php endif ?>
</div>
