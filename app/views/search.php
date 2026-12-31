<?php /* Výsledky hledání: $q, $groups, $terms; $mark = slova ke zvýraznění, $goto = části webu podle názvu, $sections = části webu (když se nic nenašlo) */ $mark ??= $terms; $goto ??= []; $sections ??= []; $total = array_sum(array_map(fn($g) => $g[2], $groups)); ?>
<div class="wrap page narrow search-page">
  <header class="page-head"><h1>Hledání</h1></header>
  <form method="get" action="<?= url('/hledat') ?>" class="search-form" role="search">
    <label class="sr-only" for="search-q">Co hledáte</label>
    <input type="search" id="search-q" name="q" value="<?= e($q) ?>" placeholder="Např. stanovy, odečet vody, výtah…" autocomplete="off"<?= $q === '' ? ' autofocus' : '' ?>>
    <button class="btn" type="submit"><?= icon('search') ?> Hledat</button>
  </form>
  <?php if ($q !== '' && !$terms): ?>
    <p class="muted">Napište alespoň dvě písmena.</p>
  <?php elseif ($q !== ''): ?>
    <?php if ($goto): ?><p class="search-goto"><span>Přejít na:</span> <?php foreach ($goto as [$secLabel, $secHref]): ?><a class="btn btn-small" href="<?= url($secHref) ?>"><?= e($secLabel) ?></a> <?php endforeach ?></p><?php endif ?>
    <p class="search-count"><?= $total ? 'Nalezeno: <strong>' . $total . '</strong>' : 'Nic jsme nenašli.' ?><?= !user() ? ' Přihlášení obyvatelé najdou víc – i v termínech, diskuzi a dokumentech pro obyvatele.' : '' ?></p>
    <?php if (!$total): ?>
    <div class="search-empty">
      <p>Zkuste kratší slovo nebo jen jeho začátek – třeba „dveř“ místo „dveřmi“ – nebo jiné slovo pro totéž.</p>
      <?php if ($sections): ?><p>Nebo se podívejte přímo do části webu:</p>
      <ul class="search-sections"><?php foreach ($sections as [$secLabel, $secHref]): ?><li><a href="<?= url($secHref) ?>"><?= e($secLabel) ?></a></li><?php endforeach ?></ul><?php endif ?>
    </div>
    <?php endif ?>
    <?php if ($groups): ?><nav class="search-jump" aria-label="Skupiny výsledků"><?php foreach ($groups as $k => [$label, , $n]): ?><a href="#v-<?= $k ?>"><?= e($label) ?> <span class="count"><?= $n ?></span></a><?php endforeach ?></nav><?php endif ?>
    <?php foreach ($groups as $k => [$label, $rows, $n]): ?>
      <section class="search-group" id="v-<?= $k ?>">
        <h2><?= e($label) ?> <small class="muted"><?= $n ?></small></h2>
        <ul class="search-results">
          <?php foreach ($rows as [$title, $href, $snippet, $meta]): ?>
            <li><a href="<?= url($href) ?>"><strong><?= search_snippet($title, $mark, 200) ?></strong></a><?php if ($meta !== ''): ?> <small class="muted"><?= e(search_meta_i18n($meta)) ?></small><?php endif ?>
              <?php if ($snippet !== ''): ?><p><?= $snippet ?></p><?php endif ?></li>
          <?php endforeach ?>
        </ul>
        <?php if ($n > count($rows)): ?><p class="hint">Zobrazeno prvních <?= count($rows) ?> z <?= $n ?> – zkuste dotaz upřesnit.</p><?php endif ?>
      </section>
    <?php endforeach ?>
  <?php endif ?>
  <p class="hint">Hledá se v nadpisech i textu, u dokumentů i uvnitř souborů (PDF, Word, Excel, OpenOffice a přečtené skeny). Háčky a čárky psát nemusíte.</p>
</div>
