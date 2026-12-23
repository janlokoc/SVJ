<?php /* Novinky / Co je nového: $rows (changelog), $admin (administrace domu), $unseen (kolik verzí bylo nových).
   Po měsících (12/2026): jeden blok na měsíc, v něm jeden blok na den (verze téhož dne jsou sloučené) – dny jsou vždy
   rozepsané, nic se v nich nerozklikává (rozhodnutí provozovatele 23. 12. 2026). Sbalené jsou jen celé starší měsíce. */
$months = changelog_months(changelog_days($rows, $admin ? (int) ($unseen ?? 0) : 0));
$counts = fn(array $x) => implode(' · ', array_filter([$x['new'] ? changelog_count_label($x['new'], 'new') : '', $x['fix'] ? changelog_count_label($x['fix'], 'fix') : ''])); ?>
<div class="wrap page narrow novinky">
  <?php if ($admin): ?><p class="crumbs"><a href="<?= url('/admin') ?>">← Přehled</a></p><?php endif ?>
  <header class="page-head"><h1><?= $admin ? 'Co je nového' : 'Novinky' ?></h1>
    <p class="lead">Nové funkce a opravy chyb. Aktuální verze <strong><?= e(app_version()) ?></strong>. Běžné úpravy nasazujeme bez výpadku; větší změny jen v ohlášeném servisním okně.</p></header>
  <p class="novinky-legend"><span><span class="novinky-kind novinky-new">Novinka</span> nová funkce</span> <span><span class="novinky-kind novinky-fix">Oprava</span> opravená chyba</span></p>
  <?php if (count($months) > 1): ?>
  <nav class="novinky-toc" aria-label="Na této stránce">
    <strong>Na této stránce</strong>
    <ul><?php foreach ($months as $m): ?><li><a href="#<?= e($m['id']) ?>"><?= e($m['label']) ?></a></li><?php endforeach ?></ul>
  </nav>
  <?php endif ?>
  <?php foreach ($months as $m): ?>
  <details class="card novinky-rel novinky-month<?= $m['unseen'] ? ' is-new' : '' ?>" id="<?= e($m['id']) ?>"<?= $m['open'] ? ' open' : '' ?>>
    <summary>
      <h2><?= e($m['label']) ?><?= $m['unseen'] ? ' <span class="tag">nové</span>' : '' ?></h2>
      <span class="muted novinky-count"><?= e($counts($m)) ?></span>
    </summary>
    <?php foreach ($m['days'] as $d): ?>
    <section class="novinky-day" id="<?= e($d['id']) ?>">
      <h3><?= e(cz_date($d['date'], true)) ?><?= $d['unseen'] ? ' <span class="tag">nové</span>' : '' ?></h3>
      <p class="muted novinky-count"><?= e($d['versions']) ?> · <?= e($counts($d)) ?></p>
      <?php foreach ($d['rows'] as $r): ?>
      <h4><?= e($r['title']) ?><?= !empty($r['pending']) ? ' <span class="tag">jen na zkušebním webu</span>' : '' ?></h4>
      <ul class="novinky-items">
        <?php foreach ($r['items'] as [$kind, $text]): ?><li><span class="novinky-kind novinky-<?= e($kind) ?>"><?= e(CHANGELOG_KINDS[$kind] ?? $kind) ?></span> <?= e($text) ?></li><?php endforeach ?>
      </ul>
      <?php if ($img = changelog_image($r)): /* snímek obrazovky, kterou vydání přináší; stahuje se až při dojetí na něj */ ?>
      <figure class="novinky-shot<?= $img['h'] > $img['w'] ? ' is-tall' : '' ?>"><a href="<?= e($img['src']) ?>" target="_blank" rel="noopener" title="Otevřít snímek v plné velikosti"><img src="<?= e($img['src']) ?>" alt="<?= e($img['alt']) ?>" width="<?= $img['w'] ?>" height="<?= $img['h'] ?>" loading="lazy" decoding="async"></a></figure>
      <?php endif ?>
      <?php endforeach ?>
    </section>
    <?php endforeach ?>
  </details>
  <?php endforeach ?>
</div>
