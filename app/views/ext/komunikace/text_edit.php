<?php
/** @var string $key @var string $intro @var string $outro @var bool $custom @var array $errors @var ?string $notice */
$t = MAIL_TEMPLATES[$key];
$full = mail_tpl_preview($key, $intro, $outro);
$core = mail_tpl_fill($t[6], $t[5]);
$pos = mb_strpos($full, $core);
?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/texty-emailu') ?>">← Texty automatických e-mailů</a></p>
  <header class="page-head"><h1><?= e($title) ?></h1>
    <p class="lead"><?= e($t[1]) ?></p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($notice): ?><div class="flash" role="status"><?= e($notice) ?></div><?php endif ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <label>Úvod zprávy <textarea name="intro" rows="4" maxlength="<?= MAIL_TPL_MAX ?>" required><?= e($intro) ?></textarea></label>
    <p class="mail-tpl-fixed"><span class="tag">Povinná část – doplní web</span> údaje<?= $key === 'spotreba' ? ', odkaz a zákonné upozornění' : ' a odkaz na web' ?> (v náhledu níže zvýrazněné)</p>
    <label>Závěr zprávy <textarea name="outro" rows="4" maxlength="<?= MAIL_TPL_MAX ?>"><?= e($outro) ?></textarea></label>
    <p class="hint">Do textu můžete vložit: <?= implode(', ', array_map(fn($v, $label) => '<code>{' . e($v) . '}</code> ' . e($label), array_keys($t[4]), $t[4])) ?>. Odkazy do úvodu a závěru nepište – odkaz je v povinné části.</p>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="save">Uložit text</button>
      <button class="btn btn-ghost" type="submit" name="action" value="preview">Náhled</button>
    </div>
  </form>
  <?php if ($custom): ?>
  <form method="post" data-confirm="Vrátit výchozí text? Vaše úprava se smaže."><?= csrf_field() ?>
    <button class="btn btn-ghost" type="submit" name="action" value="reset">Vrátit výchozí text</button></form>
  <?php endif ?>

  <section class="card">
    <h2>Náhled</h2>
    <p class="hint">S ukázkovými údaji. Skutečná zpráva má údaje příjemce a Vašeho domu.</p>
    <pre class="mail-tpl-preview"><?php if ($pos === false): ?><?= e($full) ?><?php else: ?><?= e(mb_substr($full, 0, $pos)) ?><mark title="Povinná část – doplní web"><?= e($core) ?></mark><?= e(mb_substr($full, $pos + mb_strlen($core))) ?><?php endif ?></pre>
  </section>
</div>
