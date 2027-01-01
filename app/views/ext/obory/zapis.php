<?php /* Skutečný web oboru: zápis ze schůze. $kind, $o, $ev, $in, $total, $errors */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/schuze/' . $ev['id']) ?>">← <?= e($ev['title']) ?></a></p>
  <header class="page-head"><h1>Zápis ze schůze</h1><p class="lead"><?= e(cz_date($ev['event_date'], true) . ($ev['place'] !== '' ? ', ' . $ev['place'] : '')) ?>. Datum, místo a pořad jednání doplní web.</p></header>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <form method="post" class="card form"><?= csrf_field() ?>
    <label>Průběh jednání a usnesení <textarea name="body" rows="14" required placeholder="Stačí poznámky: kdo co řekl, na čem jste se dohodli, kolik bylo pro a proti."><?= e($in['body']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=body]'; $aiTasks = ['minutes', 'polish']; $aiFields = []; $aiContext = 'Schůze: ' . $ev['title'] . ' ' . cz_date($ev['event_date']) . "\nPořad jednání:\n" . $ev['program']; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <label>Kdo schůzi svolal a jak <input type="text" name="convened" value="<?= e($in['convened']) ?>" maxlength="190"></label>
    <div class="form-row"><label>Zahájil(a) <input type="text" name="opened" value="<?= e($in['opened']) ?>" maxlength="190"></label><label>Předsedal(a) <input type="text" name="chaired" value="<?= e($in['chaired']) ?>" maxlength="190"></label></div>
    <div class="form-row"><label>Zapsal(a) <input type="text" name="written" value="<?= e($in['written']) ?>" maxlength="190"></label><label>Přítomné hlasy (z <?= (int) $total ?>) <input type="text" name="present" value="<?= e($in['present']) ?>" inputmode="numeric"></label></div>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit zápis do Dokumentů</button></div>
    <p class="hint">Uloží se jako PDF k podpisu. Uvidí ho přihlášení členové.</p>
  </form>
</div>
