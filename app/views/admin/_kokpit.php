<?php /* Kokpit výboru: horní část úvodu administrace. $kokpit = kokpit() (app/ext/kokpit_lib.php) */
$k = $kokpit; $c = $k['counts'];
$light = ['late' => 'must', 'week' => 'wait', 'soon' => 'wait', 'ok' => 'done']; ?>
<section class="kok" aria-label="Kokpit výboru">
  <div class="card kok-wait">
    <div class="dsh-card-head"><h2>Čeká na Vás</h2><a href="<?= url('/admin/autopilot') ?>">Vše, co je potřeba (<?= (int) $c['all'] ?>)</a></div>
    <?php if (!$k['waiting']): ?>
    <p class="kok-ok"><span class="light light-done" aria-hidden="true"></span> Tento týden nic nehoří.<?= $c['soon'] ? ' V příštích 30 dnech se blíží: ' . (int) $c['soon'] . '.' : '' ?></p>
    <?php else: ?>
    <ul class="kok-list">
      <?php foreach ($k['waiting'] as $it): ?>
      <li><span class="light light-<?= $light[$it['level']] ?>" aria-hidden="true"></span>
        <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><p><?= e($it['why']) ?></p></div>
        <span class="kok-due"><?= e(KOKPIT_LEVEL_LABEL[$it['level']]) ?><?= $it['due'] !== '' ? ' · ' . cz_date($it['due']) : '' ?></span></li>
      <?php endforeach ?>
    </ul>
    <?php if ($k['waitingMore']): ?><p class="hint">A dalších <?= (int) $k['waitingMore'] ?> na stránce <a href="<?= url('/admin/autopilot') ?>">Co je potřeba</a>.</p><?php endif ?>
    <?php endif ?>
  </div>

  <div class="kok-areas">
    <?php foreach ($k['areas'] as $a): ?>
    <a class="card kok-area" href="<?= url($a['top'] ? $a['top']['href'] : $a['href']) ?>">
      <span class="kok-area-head"><span class="light light-<?= $light[$a['level']] ?>" aria-hidden="true"></span> <strong><?= e($a['label']) ?></strong></span>
      <span class="kok-area-state"><?= e(KOKPIT_LEVEL_LABEL[$a['level']]) ?></span>
      <span class="kok-area-text"><?= $a['top'] ? e($a['top']['title']) . ($a['count'] > 1 ? ' a další ' . ($a['count'] - 1) : '') : 'Nic k řešení.' ?></span>
    </a>
    <?php endforeach ?>
  </div>

  <details class="card kok-watch">
    <summary>Co web hlídá za Vás</summary>
    <ul class="kok-watch-list">
      <?php foreach ($k['watch'] as [$wLabel, $wState, $wWhat]): ?>
      <li><span class="light light-<?= $wState === 'on' ? 'done' : 'skip' ?>" aria-hidden="true"></span>
        <div><strong><?= e($wLabel) ?></strong> <small class="muted"><?= $wState === 'on' ? e($wWhat) : ($wState === 'plan' ? 'není ve Vaší edici' : ($wState === 'na' ? 'netýká se Vašeho domu' : 'vypnuto')) ?></small></div></li>
      <?php endforeach ?>
    </ul>
    <?php if (function_exists('profil_filled')): ?><p><a href="<?= url('/admin/revize/profil-domu') ?>"><?= profil_filled() ? 'Profil domu: co v domě je' : 'Vyplňte profil domu (výtah, plyn, kotelna…), ať web ví, co se Vás týká' ?></a></p><?php endif ?>
    <p class="hint"><?= $k['weekly'] ? 'Jednou týdně pošle web správcům e-mail s tím, co je potřeba – jen když je co hlásit.' : 'Týdenní e-mail správcům je vypnutý.' ?>
      Web sám nic neodesílá vlastníkům ani dodavatelům, neplatí a nerozhoduje; vše potvrzuje výbor. <a href="<?= url('/admin/autopilot') ?>">Nastavení a roční kalendář povinností</a></p>
  </details>
  <p class="kok-rok"><a class="btn btn-ghost btn-sm" href="<?= url('/admin/autopilot/rok') ?>">Rok výboru na časové ose</a> <?= function_exists('help_link') ? help_link('kokpit-vyboru', 'Jak kokpit číst?') : '' ?></p>
</section>
