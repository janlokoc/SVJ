<?php /* Kokpit správce: horní část Přehledu správy. $kokpit = partner_kokpit() (app/ext/partner_kokpit_lib.php) */
$k = $kokpit; $light = ['late' => 'must', 'week' => 'wait', 'wait' => 'wait', 'ok' => 'done']; ?>
<section class="kok" aria-label="Kokpit správce">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2>Čeká na Vás</h2><?php if ($k['all']): ?><span class="muted">celkem <?= (int) $k['all'] ?> · <?= (int) $k['houses'] ?> <?= $k['houses'] === 1 ? 'dům' : ($k['houses'] >= 2 && $k['houses'] <= 4 ? 'domy' : 'domů') ?></span><?php endif ?></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> <?= $k['houses'] ? 'Ve Vašich domech tento týden nic nehoří.' : 'Zatím nespravujete žádný dům.' ?></p>
    <?php else: ?>
    <ul class="kok-list">
      <?php foreach ($k['waiting'] as $it): ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(PARTNER_KOKPIT_LEVEL[$it['level']]) ?><?= $it['due'] !== '' ? ' · ' . cz_date($it['due']) : '' ?></span></li>
      <?php endforeach ?>
    </ul>
    <?php if ($k['more']): ?><p class="hint">A dalších <?= (int) $k['more'] ?> – najdete je v oblastech níže a v <a href="<?= url('/kalendar') ?>">Kalendáři domů</a>.</p><?php endif ?>
    <?php endif ?>
  </div>

  <div class="kok-areas">
    <?php foreach ($k['areas'] as $a): ?>
    <a class="card kok-area" href="<?= url($a['href']) ?>">
      <span class="kok-area-head"><span class="light light-<?= $light[$a['level']] ?>" aria-hidden="true"></span> <strong><?= e($a['label']) ?></strong></span>
      <span class="kok-area-state"><?= e(PARTNER_KOKPIT_LEVEL[$a['level']]) ?></span>
      <span class="kok-area-text"><?= $a['top'] ? e($a['top']['title']) . ($a['count'] > 1 ? ' a další ' . ($a['count'] - 1) : '') : 'Nic k řešení.' ?></span>
    </a>
    <?php endforeach ?>
  </div>
</section>
