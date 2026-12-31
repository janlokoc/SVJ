<?php /** Oznámení změny smlouvy o zpracování. @var string $from @var int $sent @var array $waiting @var array $agreed @var string $aiFrom @var array $preview @var bool $lawyer */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Změna smlouvy</h1></header>
  <p class="lead">Domy dostanou o všech změnách jeden e-mail. Musí o nich vědět <?= DPAZ_DAYS ?> dní předem.</p>
  <?php if ($from === '' && !$lawyer): ?><p class="callout"><strong>Zatím neposílejte.</strong> Znění má nejdřív potvrdit právník. Kdyby ho pak změnil, musely by domy dostat další oznámení. <a href="<?= url('/zarizeni') ?>#podklad-pravnik">Podklad pro právníka</a></p><?php endif ?>
  <?php if ($from === '' && $aiFrom !== ''): ?><p class="callout">AI v deníku už jste domům oznámili, platí od <?= e(cz_date($aiFrom)) ?>. Teď dostanou jen zbytek.</p><?php endif ?>
  <?php if ($from !== ''): ?><p class="callout"><strong><?= $from <= date('Y-m-d') ? 'Změna platí od ' : 'Změna začne platit ' ?><?= e(cz_date($from)) ?>.</strong> Oznámení dostalo domů: <?= $sent ?>.</p><?php endif ?>
  <?php if ($agreed): ?><p>S AI v deníku souhlasil dům sám předem: <strong><?= count($agreed) ?></strong> (<?= e(implode(', ', $agreed)) ?>).</p><?php endif ?>
  <section class="card">
    <h2>Co se do smlouvy doplní</h2>
    <p><strong>Zálohy:</strong> <?= e(DPAZ_R2_TEXT) ?></p>
    <p><strong>AI:</strong> mezi údaje předávané AI přibude <?= e(DPAZ_TEXT) ?>.</p>
    <?php if (in_array('zneni', $preview, true)): ?><p><strong>Úplnější výčet:</strong> <?= e(DPAZ_ZNENI_TEXT) ?></p>
    <details><summary>Zobrazit nové znění článků 2 a 4</summary><div class="prose"><?= format_text(implode("\n", dpaz_new_articles())) ?></div></details><?php endif ?>
    <details><summary>Zobrazit e-mail pro domy</summary><p class="pre-line"><?= nl2br(e(dpaz_mail_text(date('Y-m-d', strtotime('+' . DPAZ_DAYS . ' days')), $preview))) ?></p></details>
  </section>
  <?php if ($waiting || $from === ''): ?>
  <form method="post" class="card form" data-confirm="Odeslat oznámení e-mailem správcům domů (<?= count($waiting) ?>)?<?= $lawyer ? '' : ' Právník znění ještě nepotvrdil.' ?>"><?= csrf_field() ?>
    <h2><?= $from === '' ? 'Oznámit domům' : 'Oznámení ještě nemají' ?></h2>
    <p>Čeká domů: <strong><?= count($waiting) ?></strong>. Dům, kterému oznámení neodejde, nebude mít AI v deníku ani druhou kopii záloh.</p>
    <?php if ($from !== '' && $waiting): ?><p class="hint"><?= e(implode(', ', $waiting)) ?>. Lhůta <?= DPAZ_DAYS ?> dní jim začne běžet dnem odeslání.</p><?php endif ?>
    <button class="btn" type="submit"><?= $from === '' ? 'Odeslat oznámení' : 'Poslat zbývajícím' ?></button>
  </form>
  <?php endif ?>
</div>
