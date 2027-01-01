<?php /* Skutečný web oboru: nové rozhodnutí mimo schůzi. $kind, $p, $errors */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/rozhodovani') ?>">← <?= e(obor_admin_nav($kind)['/admin/rozhodovani']) ?></a></p>
  <h1><?= e($title) ?></h1>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <form method="post" class="card form"><?= csrf_field() ?>
    <label>O co jde <input type="text" name="title" value="<?= e($p['title']) ?>" required maxlength="200" placeholder="Oprava lesní cesty"></label>
    <label>Vysvětlení a podklady <textarea name="body" rows="5" maxlength="4000"><?= e($p['body']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=body]'; $aiTasks = ['rationale', 'polish', 'shorten']; $aiContext = ''; $aiFields = ['title' => 'O co jde', 'question' => 'Otázka', 'closes_at' => 'Poslední den lhůty']; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <label>Otázka, na kterou se odpovídá pro, nebo proti <input type="text" name="question" value="<?= e($p['question']) ?>" required maxlength="500" placeholder="Souhlasíte s opravou do 40 000 Kč?"></label>
    <label>Poslední den lhůty <input type="date" name="closes_at" value="<?= e($p['closes_at']) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></label>
    <?php if ($kind === 'honebni'): ?><p class="hint">Kdo se ve lhůtě nevyjádří, souhlasí, a většina se počítá ze všech hlasů (§ 22 odst. 7 zákona o myslivosti). Členům to e-mail napíše.</p>
    <?php else: ?><label class="check"><input type="checkbox" name="stanovy" value="1" required> <span>Naše stanovy rozhodování mimo schůzi připouštějí <small>§ 158 odst. 2 občanského zákoníku. Většinu web počítá ze všech členů; když stanovy určují jinou, vyhodnoťte výsledek podle nich.</small></span></label><?php endif ?>
    <div class="actions"><button class="btn btn-big" type="submit">Spustit a poslat členům</button></div>
    <p class="hint">Po spuštění už znění změnit nejde.</p>
  </form>
</div>
