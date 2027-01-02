<?php /* Skutečný web oboru: jeden člen. $kind, $o, $id, $m, $errors, $accounts */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/clenove') ?>">← Seznam členů</a></p>
  <h1><?= e($title) ?></h1>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <form method="post" class="card form"><?= csrf_field() ?>
    <label>Jméno nebo název <input type="text" name="name" value="<?= e($m['name']) ?>" required maxlength="190"<?= $id ? '' : ' autofocus' ?>></label>
    <label>Adresa <input type="text" name="address" value="<?= e($m['address']) ?>" maxlength="300"></label>
    <div class="form-row">
      <?php if ($kind === 'honebni'): ?><label>Výměra honebních pozemků (ha) <input type="text" name="area" value="<?= e((string) $m['area']) ?>" inputmode="decimal" required placeholder="18,35"></label>
      <?php elseif ($kind === 'zahradky'): ?><label>Výměra parcely (m²) <input type="text" name="area" value="<?= e((string) $m['area']) ?>" inputmode="decimal" placeholder="320"></label><?php endif ?>
      <label><?= $kind === 'zahradky' ? 'Číslo parcely' : 'Číslo v seznamu' ?> <input type="text" name="number" value="<?= e($m['number']) ?>" maxlength="10"></label>
    </div>
    <?php if ($kind === 'honebni'): ?><p class="hint">Hlasy web spočítá sám: jeden za každý i započatý hektar (§ 22 odst. 3 zákona o myslivosti).</p><?php endif ?>
    <?php if ($accounts): foreach ($accounts as $a): ?><p>Účet na webu: <strong><?= e($a['email']) ?></strong> <span class="status <?= $a['waiting'] ? 'status-new' : 'status-done' ?>"><?= $a['waiting'] ? 'čeká na přijetí pozvánky' : ($a['active'] ? 'aktivní' : 'vypnutý') ?></span></p><?php endforeach; else: ?>
    <label>E-mail (nepovinné) <input type="email" name="email" value="<?= e($m['email']) ?>" autocomplete="off"></label>
    <p class="hint">Na e-mail hned odejde pozvánka. Člen si zvolí heslo a uvidí dokumenty, pozvánky i svůj záznam.</p><?php endif ?>
    <label>Poznámka pro vedení (nepovinné) <input type="text" name="note" value="<?= e($m['note']) ?>" maxlength="250"></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit člena</button><?php if (!$id): ?><button class="btn btn-ghost" type="submit" name="dalsi" value="1">Uložit a přidat dalšího</button><?php endif ?></div>
  </form>
  <?php foreach ($accounts as $a): if (!$a['active']) { continue; } ?>
  <section class="card form"><h2 class="h3">Přístup: <?= e($a['name']) ?></h2>
    <?php if ($a['waiting']): ?><form method="post" action="<?= url('/admin/clenove/' . $id . '/pozvanka') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $a['id'] ?>"><button class="btn btn-ghost btn-small" type="submit">Poslat pozvánku znovu</button></form><?php endif ?>
    <?php if ($a['id'] !== (int) user()['id']): ?><form method="post" action="<?= url('/admin/clenove/' . $id . '/vedeni') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $a['id'] ?>"><button class="btn btn-ghost btn-small" type="submit"><?= $a['role'] === 'admin' ? 'Odebrat správu webu' : 'Dát správu webu' ?></button></form>
    <p class="hint"><?= $a['role'] === 'admin' ? 'Teď může měnit obsah i seznam členů.' : 'Správce webu mění obsah i seznam členů, stejně jako Vy.' ?></p><?php else: ?><p class="hint">To jste Vy.</p><?php endif ?>
  </section>
  <?php endforeach ?>
  <?php if ($id): ?><form method="post" action="<?= url('/admin/clenove/' . $id . '/smazat') ?>" data-confirm="Odebrat člena <?= e($m['name']) ?> ze seznamu? Smaže se i jeho účast a hlasy."><?= csrf_field() ?><button class="btn btn-ghost btn-small btn-danger" type="submit">Odebrat ze seznamu</button></form><?php endif ?>
</div>
