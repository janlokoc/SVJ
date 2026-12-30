<?php /* Dopis dodavateli k nálezu hlídače přeplatků. $f = nález, $text = hlp_letter(), $email = adresa dodavatele z evidence. */
$subject = $f['kind'] === 'dvakrat' ? 'Dotaz k vyúčtování' : 'Dotaz k ceně služby'; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/preplatky') ?>">← Hlídač přeplatků</a></p>
  <header class="page-head"><h1>Dopis dodavateli</h1>
    <p class="lead"><?= e(rtrim($f['supplier'], '.')) ?>. Text upravte podle potřeby, web sám nic neodesílá.</p></header>
  <form class="card form">
    <label>Text <textarea id="hlp-text" data-select-all rows="16" maxlength="5000"><?= e($text) ?></textarea></label>
    <?php if (!is_audit()) { $aiTarget = '#hlp-text'; $aiTasks = ['polish', 'shorten']; require dirname(__DIR__, 2) . '/admin/_ai.php'; } ?>
    <div class="actions"><button class="btn" type="button" data-copy-from="#hlp-text">Zkopírovat text</button>
      <a class="btn btn-ghost" data-mail-body="#hlp-text" href="mailto:<?= e($email) ?>?subject=<?= rawurlencode($subject) ?>&amp;body=<?= e(rawurlencode($text)) ?>">Otevřít v e-mailu</a></div>
    <?php if ($email === ''): ?><p class="hint">E-mail této firmy web nezná, doplňte ho v poštovním programu.</p><?php endif ?>
  </form>
</div>
