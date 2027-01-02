<?php /* Opravy v domě pro obyvatele: $list = opr_public_list(). Bez cen, nabídek, vad a popisu. */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Opravy v domě</h1><?php if ($list): ?><p class="lead">Co se v domě opravuje a v jakém kroku to je.</p><?php endif ?></header>
  <?php if (!$list): ?><?= empty_state(['icon' => 'wrench', 'title' => 'Tady uvidíte, co se v domě opravuje', 'text' => 'U každé opravy najdete, v jakém je kroku a co bude dál. Opravy sem přidává výbor.', 'rows' => ['Vybíráme firmu', 'Objednáno', 'Hotovo']]) ?><?php endif ?>
  <?php foreach ($list as $x): ?>
  <section class="card opr-postup" aria-labelledby="o<?= (int) $x['r']['id'] ?>">
    <h2 id="o<?= (int) $x['r']['id'] ?>" translate="no"><?= e($x['r']['title']) ?></h2>
    <?php if ($x['poll'] || $x['survey']): ?><p class="actions">
      <?php if ($x['poll']): ?><a class="btn btn-small" href="<?= url('/hlasovani/' . (int) $x['poll']['id']) ?>">Hlasovat do <?= cz_date($x['poll']['closes_at']) ?></a><?php endif ?>
      <?php if ($x['survey']): ?><a class="btn btn-small btn-ghost" href="<?= url('/ankety') ?>#a<?= (int) $x['survey']['id'] ?>">Odpovědět v anketě</a><?php endif ?></p><?php endif ?>
    <ol class="opr-kroky">
    <?php foreach ($x['steps'] as $s): ?>
      <li class="is-<?= $s['state'] ?>"<?= $s['state'] === 'ted' ? ' aria-current="step"' : '' ?>><p><strong><?= e($s['title']) ?></strong><span class="sr-only"> (<?= ['hotovo' => 'hotovo', 'ted' => 'na řadě', 'ceka' => 'čeká'][$s['state']] ?>)</span><br><?= e($s['text']) ?></p></li>
    <?php endforeach ?>
    </ol>
  </section>
  <?php endforeach ?>
  <?php if ($list): ?><p class="hint">S dotazem se obraťte na výbor.</p><?php endif ?>
</div>
