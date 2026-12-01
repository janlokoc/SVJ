<?php /* Brigáda u termínu (pro obyvatele). $ev, $b, $u, $mine, $count */ ?>
<section class="card brigade-box" id="brigada">
  <h2>Brigáda</h2>
  <p>Přihlášeno: <strong><?= $count ?></strong>. Přijďte pomoci – vyberte si, co budete dělat.</p>
  <?php if ($b['tasks']): ?><ul><?php foreach ($b['tasks'] as $t): ?><li><?= e($t) ?></li><?php endforeach ?></ul><?php endif ?>
  <details<?= $mine ? '' : ' open' ?>><summary>Poučení o bezpečnosti</summary><p><?= nl2br(e($b['safety'] !== '' ? $b['safety'] : BRIGADE_SAFETY_DEFAULT)) ?></p></details>
  <?php if (!$u): ?><p><a href="<?= url('/prihlaseni') ?>">Přihlaste se</a> a můžete se na brigádu zapsat.</p>
  <?php elseif ($mine): ?>
    <p>Jste přihlášen(a)<?= $mine['task'] !== '' ? ': <strong>' . e($mine['task']) . '</strong>' : '' ?>. Poučení potvrzeno <?= e(cz_datetime(substr($mine['safety_at'], 0, 16))) ?>.</p>
    <form method="post" action="<?= url('/terminy/' . (int) $ev['id'] . '/brigada') ?>"><?= csrf_field() ?><input type="hidden" name="cancel" value="1"><button class="btn btn-small btn-ghost" type="submit">Zrušit přihlášku</button></form>
  <?php else: ?>
    <form method="post" action="<?= url('/terminy/' . (int) $ev['id'] . '/brigada') ?>" class="form"><?= csrf_field() ?>
      <?php if ($b['tasks']): ?><label>Co budu dělat <select name="task"><option value="">Cokoli bude potřeba</option><?php foreach ($b['tasks'] as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach ?></select></label><?php endif ?>
      <label class="check"><input type="checkbox" name="safety" value="1" required> <span>Přečetl(a) jsem poučení o bezpečnosti a budu se jím řídit.</span></label>
      <button class="btn btn-small" type="submit">Přihlásit se na brigádu</button>
    </form>
  <?php endif ?>
</section>
