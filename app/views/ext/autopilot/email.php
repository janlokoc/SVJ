<?php /* E-mail dodavateli k položce autopilota. $item, $mail ['to', 'supplier', 'subject', 'body'], $errors, $note, $aiOk. */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/autopilot') ?>">← Co je potřeba</a></p>
  <header class="page-head"><h1>E-mail dodavateli</h1>
    <p class="lead">K položce „<?= e($item['title']) ?>“. Text je návrh – upravte ho podle potřeby. Odejde, až klepnete na Odeslat; odpověď dodavatele přijde Vám.</p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($note !== ''): ?><div class="flash flash-info"><?= e($note) ?></div><?php endif ?>
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="key" value="<?= e($item['key']) ?>">
    <label>Komu (e-mail dodavatele)<?= $mail['supplier'] !== '' ? ' – ' . e($mail['supplier']) : '' ?> <input type="email" name="to" value="<?= e($mail['to']) ?>" autocomplete="off"></label>
    <?php if ($mail['to'] === ''): ?><p class="hint">Dodavatele jsme v evidenci nenašli, nebo nemá e-mail. Doplňte ho ručně, případně v <a href="<?= url('/admin/dodavatele') ?>">Dodavatelích</a>.</p><?php endif ?>
    <label>Předmět <input type="text" name="subject" value="<?= e($mail['subject']) ?>" maxlength="200" required></label>
    <label>Text <textarea name="body" rows="14" required><?= e($mail['body']) ?></textarea></label>
    <?= ai_budget_note('E-mail dodavateli Vám AI připraví z údajů o položce.') ?>
    <div class="actions">
      <button class="btn" type="submit" name="do" value="send">Odeslat e-mail</button>
      <?php if ($aiOk): ?><button class="btn btn-ghost" type="submit" name="do" value="ai">Připravit text pomocí AI</button><?php endif ?>
      <a class="btn btn-ghost" href="<?= url('/admin/autopilot') ?>">Zpět bez odeslání</a>
    </div>
    <?php if ($aiOk): ?><p class="hint">Připravit text pomocí AI: text z pole se odešle ke zpracování službě Claude (Anthropic) a výsledek ho přepíše (jedno použití AI). Nic se tím neodesílá dodavateli.</p><?php endif ?>
  </form>
</div>
