<?php /* Měsíční shrnutí pro vlastníky. $month (RRRR-MM), $s (řádek ap_summaries nebo null), $errors, $aiOk, $demo. */
$label = $s ? AP_MONTHS[(int) substr($month, 5, 2) - 1] . ' ' . substr($month, 0, 4) : ''; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/autopilot') ?>">← Co je potřeba</a></p>
  <header class="page-head"><h1>Shrnutí měsíce pro vlastníky</h1>
    <p class="lead">Návrh aktuality „Co se v domě za měsíc udělalo“, sestavený z dat webu (vyřízené závady, revize, opravy, schválená usnesení). Zveřejní se, až klepnete na Zveřejnit – jen pro přihlášené obyvatele.</p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if (!$s): ?><p class="empty">Za minulý měsíc web nemá co shrnout (žádná vyřízená závada, revize ani usnesení).</p>
  <?php elseif ((int) $s['post_id'] !== 0): ?><p class="empty">Shrnutí za <?= e($label) ?> je <?= (int) $s['post_id'] > 0 ? '<a href="' . url('/aktuality/' . (int) $s['post_id']) . '">zveřejněné</a>' : 'vynechané' ?>. Další návrh se připraví 1. den příštího měsíce.</p>
  <?php else: ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <label>Nadpis <input type="text" name="title" value="<?= e($s['title']) ?>" maxlength="250" required></label>
    <label>Text <textarea name="body" rows="16" required><?= e($s['body']) ?></textarea></label>
    <?= ai_budget_note('Měsíční shrnutí pro vlastníky Vám AI uhladí do čtivého textu.') ?>
    <div class="actions">
      <button class="btn" type="submit" name="do" value="publish">Zveřejnit</button>
      <button class="btn btn-ghost" type="submit" name="do" value="save">Uložit návrh</button>
      <?php if ($aiOk && !(int) $s['ai_used']): ?><button class="btn btn-ghost" type="submit" name="do" value="ai">Uhladit pomocí AI</button><?php endif ?>
      <button class="btn btn-ghost" type="submit" name="do" value="skip" data-confirm="Shrnutí za tento měsíc nezveřejnit?">Nezveřejňovat</button>
    </div>
    <?php if ($aiOk && !(int) $s['ai_used']): ?><p class="hint">Uhladit pomocí AI: text se jednou odešle ke zpracování službě Claude (Anthropic)<?= $demo ? ' – na ukázce se AI nevolá' : '' ?>. Fakta, čísla a data zůstanou; výsledek si před zveřejněním přečtěte.</p>
    <?php elseif ((int) $s['ai_used']): ?><p class="hint">Text už jednou uhladila AI (jedno použití za měsíc).</p><?php endif ?>
  </form>
  <?php endif ?>
</div>
