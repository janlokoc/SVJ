<?php /** Oznámení změny smlouvy o zpracování. @var string $from @var int $sent @var array $waiting @var array $agreed */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Změna smlouvy kvůli AI</h1></header>
  <p class="lead">AI v účetním deníku navrhne druh platby podle příjemce a textu. Smlouva to musí uvádět a domy o tom musí vědět <?= DPAZ_DAYS ?> dní předem.</p>
  <?php if ($from !== ''): ?><p class="callout"><strong><?= $from <= date('Y-m-d') ? 'Změna platí od ' : 'Změna začne platit ' ?><?= e(cz_date($from)) ?>.</strong> Oznámení dostalo domů: <?= $sent ?>.</p><?php endif ?>
  <?php if ($agreed): ?><p>Souhlas dal dům sám předem: <strong><?= count($agreed) ?></strong> (<?= e(implode(', ', $agreed)) ?>).</p><?php endif ?>
  <section class="card">
    <h2>Co se do smlouvy doplní</h2>
    <p>Mezi údaje předávané AI: <?= e(DPAZ_TEXT) ?>.</p>
    <details><summary>Zobrazit e-mail pro domy</summary><p class="pre-line"><?= nl2br(e(dpaz_mail_text(date('Y-m-d', strtotime('+' . DPAZ_DAYS . ' days'))))) ?></p></details>
  </section>
  <?php if ($waiting || $from === ''): ?>
  <form method="post" class="card form" data-confirm="Odeslat oznámení e-mailem správcům domů (<?= count($waiting) ?>)?"><?= csrf_field() ?>
    <h2><?= $from === '' ? 'Oznámit domům' : 'Oznámení ještě nemají' ?></h2>
    <p>Čeká domů: <strong><?= count($waiting) ?></strong>. Dům, kterému oznámení neodejde, AI v deníku nedostane.</p>
    <?php if ($from !== '' && $waiting): ?><p class="hint"><?= e(implode(', ', $waiting)) ?>. Lhůta <?= DPAZ_DAYS ?> dní jim začne běžet dnem odeslání.</p><?php endif ?>
    <button class="btn" type="submit"><?= $from === '' ? 'Odeslat oznámení' : 'Poslat zbývajícím' ?></button>
  </form>
  <?php endif ?>
</div>
