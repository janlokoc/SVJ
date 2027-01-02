<?php $none = !$rows && empty($mine); ?>
<div class="wrap page">
  <header class="page-head row"><h1>Inzeráty</h1><?php if ($canCreate && !$none): ?><span class="actions"><a class="btn" href="<?= url('/inzeraty/moje') ?>">Moje inzeráty</a></span><?php endif ?></header>
  <?php if (!$none): ?><p class="lead">Byty v domě, které jejich vlastníci prodávají nebo pronajímají. Třeba se ozve někdo ze známých.</p><?php endif ?>
  <?php if (!empty($mine)): ?>
  <section class="card lst-mine-box">
    <h2 class="h-small">Vaše inzeráty</h2>
    <ul class="plain-list">
      <?php foreach ($mine as $m): ?>
        <li><strong><?= e(listing_title($m)) ?></strong> · <span class="muted"><?= e(listing_owner_state($m)) ?></span>
          · <a href="<?= url('/inzeraty/' . (int) $m['id'] . '/upravit') ?>">Upravit</a><?php if (listing_visibility($m) !== 'none'): ?> · <a href="<?= url(listing_path($m)) ?>">Zobrazit</a><?php endif ?></li>
      <?php endforeach ?>
    </ul>
    <?php if (array_filter($mine, fn($m) => $m['status'] === 'draft')): ?><p class="hint">Koncept vidíte jen Vy. Ostatním se ukáže, až ho zveřejníte tlačítkem „Uložit a zveřejnit“.</p><?php endif ?>
  </section>
  <?php endif ?>
  <?php if ($none): ?><?= empty_state(['icon' => 'pin', 'title' => 'Tady najdete byty na prodej a k pronájmu', 'text' => 'Inzeráty podávají vlastníci z domu. Třeba se ozve někdo ze známých.', 'rows' => ['Prodej', 'Pronájem', 'Pronájem'], 'href' => '/inzeraty/moje', 'label' => 'Podat první inzerát', 'plus' => false, 'can' => $canCreate]) ?>
  <?php elseif (!$rows): ?>
    <p class="empty">Teď v domě žádný byt na prodej ani k pronájmu není.</p>
  <?php else: ?>
  <ul class="lst-cards">
    <?php foreach ($rows as $l): $cover = $covers[$l['id']] ?? null; $rent = $l['type'] === 'pronajem'; ?>
      <li class="card lst-card">
        <a href="<?= url(listing_path($l)) ?>" class="lst-card-link">
          <?php if ($cover): ?><img src="<?= url(listing_photo_url($cover, true)) ?>" alt="" width="480" height="360" loading="lazy"><?php endif ?>
          <span class="lst-card-body">
            <strong><?= e(listing_title($l)) ?></strong>
            <span class="lst-card-price"><?= e(listing_money((int) $l['price'])) ?><?php if ($rent): ?> <span>/ měsíc</span><?php endif ?></span>
            <span class="muted"><?= e(implode(' · ', array_filter([unit_area_label($l['area']), $l['floor'] !== '' ? $l['floor'] . '. p.' : '']))) ?></span>
            <?php if ($l['status'] === 'sold'): ?><span class="status status-done"><?php if ($rent): ?><span>Pronajato</span><?php else: ?><span>Prodáno</span><?php endif ?></span>
            <?php elseif (listing_visibility($l) === 'residents'): ?><span class="tag tag-lock">zatím jen pro sousedy</span><?php endif ?>
          </span>
        </a>
      </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</div>
