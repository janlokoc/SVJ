<?php /* Hospodaření za rok – pro přihlášené vlastníky (jen zveřejněné, bez stavu jednotlivých bytů). $y, $rec, $r, $years. */ ?>
<div class="wrap page hosp">
  <header class="page-head row"><h1>Hospodaření za rok <?= $y ?></h1><span class="actions no-print"><button class="btn btn-ghost" type="button" data-print>Vytisknout / uložit jako PDF</button></span></header>
  <p class="lead"><span><?= $rec['status'] === 'approved' ? 'Zprávu schválilo shromáždění ' . e(cz_date($rec['approved_on'])) . '.' : 'Zprávu připravil výbor ke schválení shromážděním.' ?></span>
    Svůj vlastní stav plateb najdete v části <a href="<?= url('/platby') ?>">Platby a zálohy</a>.</p>
  <?php if (count($years) > 1): ?><p class="no-print">Další roky: <?php foreach ($years as $yy): if ($yy === $y) { continue; } ?><a href="<?= url('/hospodareni/' . $yy) ?>"><?= $yy ?></a> <?php endforeach ?></p><?php endif ?>
  <?php if (!empty($bankPublic)): ?><p class="no-print"><a href="<?= url('/hospodareni/ucty') ?>">Pohyby na účtech domu po měsících</a></p><?php endif ?>
  <?php $showUnits = false; require __DIR__ . '/_report.php'; ?>
  <?php if (!empty($compare)): require __DIR__ . '/_compare.php'; endif ?>
</div>
