<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url($back) ?>">← Zpět</a></p>
  <header class="page-head"><h1><?= $post ? 'Nahlásit příspěvek' : 'Nahlásit nebo zablokovat' ?></h1>
    <p class="lead"><?= $post ? 'Autor' : 'Píše Vám' ?>: <strong><?= e($other['name']) ?></strong>. Hlášení dostanou správci webu Vašeho domu a uvidí u něj Vaše jméno. Nahlášenému ho web neukáže.</p></header>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <?php if (moder_is_committee($other)): ?><p class="callout">Jde o člena výboru, kontrolní komise nebo správce webu, hlášení tedy může číst i on. Nechcete-li to řešit s nimi, <a href="<?= url('/hlaseni') ?>">napište provozovateli služby</a>.</p><?php endif ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <?php if ($post): ?>
      <blockquote class="moder-quote"><?= nl2br(e(mb_strimwidth((string) $post['body'], 0, 600, '…'))) ?></blockquote>
    <?php else: ?>
      <p class="h-small">S hlášením uvidí správci webu <?= count($messages) === 1 ? 'tuto zprávu' : 'tyto poslední zprávy' ?>:</p>
      <blockquote class="moder-quote"><?php foreach ($messages as $m): ?><p><small><?= cz_datetime($m['created_at']) ?></small><br><?= nl2br(e($m['body'])) ?></p><?php endforeach ?></blockquote>
      <p class="hint">Zbytek Vašeho rozhovoru zůstane soukromý.</p>
    <?php endif ?>
    <label>Co je špatně <select name="reason" required><option value="">Vyberte…</option><?php foreach (MODER_REASONS as $k => $label): ?><option value="<?= $k ?>"<?= post('reason') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <label>Poznámka pro výbor (nepovinné) <textarea name="note" rows="3" maxlength="1000"><?= e(post('note')) ?></textarea></label>
    <?php if ($canBlock): ?><label class="check"><input type="checkbox" name="block" value="1"<?= isset($_POST['block']) ? ' checked' : '' ?>> <span>Zároveň tohoto člověka zablokovat <small>Nebudete si moci psát a jeho příspěvky v diskuzi uvidíte sbalené. Nedozví se to.</small></span></label><?php endif ?>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="report">Odeslat hlášení</button>
      <?php if ($canBlock): ?><button class="btn btn-ghost" type="submit" name="action" value="block" formnovalidate>Jen zablokovat</button><?php endif ?>
    </div>
  </form>
</div>
