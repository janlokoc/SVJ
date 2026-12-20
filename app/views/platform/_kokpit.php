<?php /* Kokpit provozovatele: horní část Přehledu konzole. $kokpit = konzole_kokpit() (app/ext/konzole_kokpit_lib.php) */
$k = $kokpit; $light = ['must' => 'must', 'wait' => 'wait', 'ok' => 'done']; ?>
<section class="kok" aria-label="Kokpit provozovatele">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2>Čeká na Vás</h2></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> Nic nečeká – hlášení, platby, příprava webů i návrhy jsou vyřízené.</p>
    <?php else: ?>
    <ul class="kok-list">
      <?php foreach ($k['waiting'] as $it): ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(KONZOLE_KOKPIT_LEVEL[$it['level']]) ?></span></li>
      <?php endforeach ?>
    </ul>
    <?php if ($k['more']): ?><p class="hint">A dalších <?= (int) $k['more'] ?> – najdete je v oblastech níže.</p><?php endif ?>
    <?php endif ?>
  </div>

  <div class="kok-areas">
    <?php foreach ($k['areas'] as $a): ?>
    <a class="card kok-area" href="<?= url($a['top'] ? $a['top']['href'] : $a['href']) ?>">
      <span class="kok-area-head"><span class="light light-<?= $light[$a['level']] ?>" aria-hidden="true"></span> <strong><?= e($a['label']) ?></strong><?php if ($a['due']): ?> <span class="admin-count is-due" title="Počet věcí k vyřízení – stejný jako v menu"><?= (int) $a['due'] ?></span><?php endif ?></span>
      <span class="kok-area-state"><?= e(KONZOLE_KOKPIT_LEVEL[$a['level']]) ?></span>
      <span class="kok-area-text"><?= $a['top'] ? e($a['top']['title']) . ($a['count'] > 1 ? ' a další ' . ($a['count'] - 1) : '') : 'Nic k řešení.' ?></span>
      <?php if ($a['queue']): ?><small class="admin-queue kok-area-queue"><?= (int) $a['queue'] ?> ve frontě</small><?php endif ?>
    </a>
    <?php endforeach ?>
  </div>

  <div class="card kok-path">
    <div class="dsh-card-head"><h2>Cesta k platícímu zákazníkovi</h2><a href="<?= url('/navstevnost') ?>">Návštěvnost a kde lidé odpadají</a></div>
    <ol class="kok-path-steps">
      <?php foreach ($k['path'] as $s): ?>
      <li><strong><?= (int) $s['n'] ?></strong><span><?= e($s['label']) ?></span><small class="muted"><?= e($s['hint']) ?></small></li>
      <?php endforeach ?>
    </ol>
    <p class="hint">První kroky jsou zobrazení stránek, ne jednotliví lidé. „Zkoušejí“ a „Platí“ je dnešní stav.</p>
  </div>

  <details class="card kok-watch">
    <summary>Co běží samo</summary>
    <ul class="kok-watch-list">
      <?php foreach ($k['auto'] as [$aLabel, $aState, $aWhat]): ?>
      <li><span class="light light-<?= ['on' => 'done', 'bad' => 'must', 'off' => 'skip'][$aState] ?>" aria-hidden="true"></span>
        <div><strong><?= e($aLabel) ?></strong> <small class="muted"><?= e($aWhat) ?></small></div></li>
      <?php endforeach ?>
    </ul>
    <p class="hint">Agenti pracují jen na stagingu. Do produkce jde vydání až po Vašem schválení. <a href="<?= url('/agenti') ?>">Agenti a jejich běhy</a></p>
  </details>
</section>
