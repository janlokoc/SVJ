<?php /* Novinky / Co je nového: $rows (changelog), $admin (administrace domu), $unseen (kolik verzí bylo nových).
   Po dnech (12/2026): vydání téhož dne je jeden blok, nahoře obsah po měsících, starší dny jsou sbalené na datum a názvy. */
$days = changelog_days($rows, $admin ? (int) ($unseen ?? 0) : 0); ?>
<div class="wrap page narrow novinky">
  <?php if ($admin): ?><p class="crumbs"><a href="<?= url('/admin') ?>">← Přehled</a></p><?php endif ?>
  <header class="page-head"><h1><?= $admin ? 'Co je nového' : 'Novinky' ?></h1>
    <p class="lead">Nové funkce a opravy chyb. Aktuální verze <strong><?= e(app_version()) ?></strong>. Běžné úpravy nasazujeme bez výpadku; větší změny jen v ohlášeném servisním okně.</p></header>
  <p class="novinky-legend"><span><span class="novinky-kind novinky-new">Novinka</span> nová funkce</span> <span><span class="novinky-kind novinky-fix">Oprava</span> opravená chyba</span></p>
  <?php if (count($days) > 1): ?>
  <nav class="novinky-toc" aria-label="Na této stránce">
    <h2 class="h-small">Na této stránce</h2>
    <?php foreach (changelog_months($days) as $m): ?>
    <div class="novinky-toc-month"><strong><?= e($m['label']) ?></strong>
      <ul><?php foreach ($m['days'] as $d): ?><li><a href="#<?= e($d['id']) ?>"><?= (int) substr($d['date'], 8, 2) ?>. <?= (int) substr($d['date'], 5, 2) ?>.</a></li><?php endforeach ?></ul></div>
    <?php endforeach ?>
  </nav>
  <?php endif ?>
  <?php foreach ($days as $d): $titles = array_map(fn($r) => (string) $r['title'], $d['rows']); ?>
  <details class="card novinky-rel novinky-day<?= $d['unseen'] ? ' is-new' : '' ?>" id="<?= e($d['id']) ?>"<?= $d['open'] ? ' open' : '' ?>>
    <summary>
      <h2><?= e(cz_date($d['date'], true)) ?><?= $d['unseen'] ? ' <span class="tag">nové</span>' : '' ?></h2>
      <span class="muted novinky-day-count"><?= e(implode(' · ', array_filter([$d['new'] ? changelog_count_label($d['new'], 'new') : '', $d['fix'] ? changelog_count_label($d['fix'], 'fix') : '']))) ?></span>
      <span class="novinky-day-titles"><?= e(implode(' · ', $titles)) ?></span>
    </summary>
    <?php foreach ($d['rows'] as $r): ?>
    <section class="novinky-ver">
      <h3><?= e($r['title']) ?><?= !empty($r['pending']) ? ' <span class="tag">jen na zkušebním webu</span>' : '' ?><?= !empty($r['is_new']) ? ' <span class="tag">nové</span>' : '' ?></h3>
      <p class="muted">Verze <?= e($r['version']) ?></p>
      <ul class="novinky-items">
        <?php foreach ($r['items'] as [$kind, $text]): ?><li><span class="novinky-kind novinky-<?= e($kind) ?>"><?= e(CHANGELOG_KINDS[$kind] ?? $kind) ?></span> <?= e($text) ?></li><?php endforeach ?>
      </ul>
    </section>
    <?php endforeach ?>
  </details>
  <?php endforeach ?>
</div>
