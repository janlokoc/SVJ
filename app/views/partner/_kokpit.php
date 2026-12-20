<?php /* Kokpit správce: horní část Přehledu správy. $kokpit = partner_kokpit() (app/ext/kokpit_partner_lib.php)
   Čeká na Vás je jediný seznam úkolů; počet v nadpisu = počet všech položek. */
$k = $kokpit; $light = ['late' => 'must', 'week' => 'wait', 'wait' => 'wait'];
$row = function (array $it) use ($light): void { ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(PARTNER_KOKPIT_LEVEL[$it['level']]) ?><?= $it['due'] !== '' ? ' · ' . cz_date($it['due']) : '' ?></span></li>
<?php }; ?>
<section class="kok" aria-label="Kokpit správce">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2>Čeká na Vás<?php if ($k['all']): ?> <span class="admin-count is-due" title="Počet položek v seznamu"><?= (int) $k['all'] ?></span><?php endif ?></h2></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> <?= $k['houses'] ? 'Vše v pořádku, nic nečeká.' : 'Zatím nespravujete žádný dům.' ?></p>
    <?php else: ?>
    <ul class="kok-list"><?php foreach ($k['waiting'] as $it) { $row($it); } ?></ul>
    <?php if ($k['rest']): ?>
    <details class="kok-more"><summary>Další položky (<?= (int) $k['more'] ?>)</summary>
      <ul class="kok-list"><?php foreach ($k['rest'] as $it) { $row($it); } ?></ul>
    </details>
    <?php endif ?>
    <?php endif ?>
  </div>
</section>
