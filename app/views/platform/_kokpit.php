<?php /* Kokpit provozovatele: horní část Přehledu konzole. $kokpit = konzole_kokpit() (app/ext/konzole_kokpit_lib.php)
   Čeká na Vás je jediný seznam úkolů; počet v nadpisu = počet všech položek, čísla v položkách = odznaky v menu. */
$k = $kokpit; $light = ['must' => 'must', 'wait' => 'wait'];
$row = function (array $it) use ($light): void { ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(KONZOLE_KOKPIT_LEVEL[$it['level']]) ?></span></li>
<?php }; ?>
<section class="kok" aria-label="Kokpit provozovatele">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2>Čeká na Vás<?php if ($k['all']): ?> <span class="admin-count is-due" title="Počet položek v seznamu"><?= (int) $k['all'] ?></span><?php endif ?></h2></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> Vše v pořádku, nic nečeká.</p>
    <?php else: ?>
    <ul class="kok-list"><?php foreach ($k['waiting'] as $it) { $row($it); } ?></ul>
    <?php if ($k['rest']): ?>
    <details class="kok-more"><summary>Další položky (<?= (int) $k['more'] ?>)</summary>
      <ul class="kok-list"><?php foreach ($k['rest'] as $it) { $row($it); } ?></ul>
    </details>
    <?php endif ?>
    <?php endif ?>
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
    <p class="hint">Agenti pracují jen na stagingu. Do produkce jde vydání až po Vašem schválení. <a href="<?= url('/agenti') ?>">Agenti a jejich běhy</a><?php if (($k['version'] ?? '') !== ''): ?> · Verze služby <strong><?= e($k['version']) ?></strong> · <a href="<?= url('/provoz') ?>">Servisní okno a verze</a><?php endif ?></p>
  </details>
</section>
