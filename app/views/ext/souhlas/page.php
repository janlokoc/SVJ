<?php /* Změny smlouvy, které dům může odsouhlasit hned. $me, $offers = souhlas_offers(), $done = souhlas_done(), $registry = způsob jednání z rejstříku */ ?>
<div class="wrap page narrow">
  <header class="page-head"><p class="crumbs"><a href="<?= url('/admin/data-domu') ?>">← Data a smlouva</a></p><h1>Změny smlouvy</h1>
    <?php if ($offers): ?><p class="lead">Nová funkce potřebuje doplnit smlouvu o zpracování osobních údajů. Když s tím výbor souhlasí, začne fungovat hned.</p><?php endif ?></header>
  <?php foreach ($offers as $key => $c): $wait = souhlas_pending($key); $from = dpaz_house_from(TENANT, $key === 'posta' ? 'zneni' : $key); ?>
  <section class="card form" id="<?= e($key) ?>" aria-labelledby="<?= e($key) ?>-h">
    <h2 id="<?= e($key) ?>-h"><?= e($c['title']) ?></h2>
    <p><?= e($c['what']) ?></p>
    <p><strong>Kdo údaje dostane:</strong> <?= e($c['who']) ?></p>
    <p><?= e($c['off']) ?></p>
    <details><summary>Co se doplní do smlouvy</summary><p><?= e($c['text']) ?></p><p><a href="<?= url('/admin/data-domu/smlouva') ?>">Zobrazit dnešní smlouvu</a></p></details>
    <?php if ($from !== ''): ?><p class="hint">Bez souhlasu začne změna platit <?= e(cz_date($from)) ?>.</p><?php endif ?>
    <?php if ($wait): ?><p class="callout"><strong><?= e($wait['name']) ?></strong> souhlasí od <?= e(cz_date($wait['day'])) ?>. <?= $wait['id'] === (int) $me['id'] ? (souhlas_others($me) ? 'Teď to musí potvrdit ještě jiný člen výboru.' : 'Druhý člen výboru zatím nemá účet, kterým by to potvrdil. <a href="' . url('/admin/uzivatele/novy') . '">Přidejte ho</a> jako člena výboru.') : 'Chybí souhlas ještě jednoho člena výboru.' ?></p><?php endif ?>
    <?php if (is_audit()): ?>
    <p class="hint">Potvrdit změnu může jen předseda nebo člen výboru, protože za společenství jedná výbor (§ 164 a § 1205 občanského zákoníku). Kontrolní komise ji tu vidí, aby mohla výbor upozornit.</p>
    <?php elseif (!souhlas_may($me)): ?>
    <p class="hint">Potvrdit změnu může jen předseda nebo člen výboru. Pokud jím jste, <a href="<?= url('/admin/uzivatele/' . (int) $me['id']) ?>">nastavte si funkci u svého účtu</a>.</p>
    <?php else: ?>
    <form method="post" action="<?= url('/admin/data-domu/souhlas') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="zmena" value="<?= e($key) ?>">
      <?php if ($wait && $wait['id'] === (int) $me['id']): ?>
      <button class="btn btn-ghost" name="do" value="zpet">Vzít souhlas zpět</button>
      <?php else: ?>
      <?php if (!$wait): $two = souhlas_two($registry); ?>
      <fieldset><legend>Jak smíte za společenství jednat?</legend>
        <?php if ($registry !== ''): ?><p class="hint">Veřejný rejstřík uvádí: „<?= e($registry) ?>“</p><?php endif ?>
        <?php foreach (SOUHLAS_HOW as $k => $label): ?><label class="check"><input type="radio" name="jednani" value="<?= $k ?>" required<?= $two && $k === 'spolu' ? ' checked' : '' ?>> <span><?= e($label) ?></span></label><?php endforeach ?>
        <?php if ($registry === ''): ?><p class="hint">Najdete to ve stanovách. Když nic neurčují, může jednat každý člen výboru sám.</p><?php endif ?></fieldset>
      <?php endif ?>
      <button class="btn" name="do" value="souhlas">Souhlasím, chci hned</button>
      <?php endif ?></form>
    <?php endif ?>
  </section>
  <?php endforeach ?>
  <?php if (!$offers): ?><p class="empty">Teď není co odsouhlasit.</p><?php endif ?>
  <?php if ($done): ?><section class="card"><h2>Už odsouhlasené</h2><ul><?php foreach ($done as $d): ?><li><?= e($d['title']) ?>, <?= e(cz_date($d['day'])) ?><?= $d['by'] !== '' ? ' (' . e($d['by']) . ')' : '' ?></li><?php endforeach ?></ul></section><?php endif ?>
</div>
