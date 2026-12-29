<?php /* Co čeká: horní část úvodu administrace – nejnaléhavější položky ze stránky Co je potřeba. $kokpit = kokpit() (app/ext/kokpit_lib.php) */
$k = $kokpit; $c = $k['counts'];
if (!empty($demoSimple) && count($k['waiting']) > 3) {   // stručná ukázka: tři nejnaléhavější
    $k['waitingMore'] = (int) $k['waitingMore'] + count($k['waiting']) - 3;
    $k['waiting'] = array_slice($k['waiting'], 0, 3);
}
$light = ['late' => 'must', 'week' => 'wait', 'soon' => 'wait', 'ok' => 'done']; ?>
<section class="kok" aria-labelledby="kok-h">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2 id="kok-h">Co čeká</h2><?= function_exists('help_link') ? help_link('kokpit-vyboru', 'Jak přehled číst?') : '' ?></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> Nic nečeká – výbor má hotovo.</p>
    <?php else: ?>
    <ul class="kok-list">
      <?php foreach ($k['waiting'] as $it): ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(KOKPIT_LEVEL_LABEL[$it['level']]) ?><?= $it['due'] !== '' ? ' · ' . cz_date($it['due']) : '' ?></span></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
    <p class="kok-all"><a class="btn btn-small btn-ghost" href="<?= url('/admin/autopilot') ?>">Vše v Co je potřeba (<?= (int) $c['all'] ?>)</a><?= $k['waitingMore'] ? ' <small class="muted">a dalších ' . (int) $k['waitingMore'] . '</small>' : '' ?></p>
  </div>
</section>
