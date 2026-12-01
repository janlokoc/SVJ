<?php /* Stav služby (/stav): ohlášená servisní okna, cíl dostupnosti, verze a poslední změny, nezávislé hlídání dostupnosti. */
$from = pset('maint_from');
$to = pset('maint_to');
$planned = $from !== '' && $to !== '' && strtotime($to) > time() ? ['from' => strtotime($from), 'to' => strtotime($to), 'note' => pset('maint_note')] : null;
$monitor = preg_match('~^https://[^\s"<>]+$~', pset('status_monitor_url')) ? pset('status_monitor_url') : '';
$recent = function_exists('changelog') ? array_slice(changelog(), 0, 5) : []; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Stav služby</h1>
    <p class="lead">Když se tato stránka načetla, služba právě běží. Cílová dostupnost je 99,5 % v kalendářním měsíci; větší změny děláme jen v ohlášeném servisním okně (úterý nebo čtvrtek 21–23 h), nikdy během probíhajícího online shromáždění.</p></header>
  <section class="card">
    <h2>Servisní okno</h2>
    <?php if ($planned): ?><p><strong><?= e(cz_date(date('Y-m-d', $planned['from']))) ?> <?= date('G:i', $planned['from']) ?>–<?= date('G:i', $planned['to']) ?></strong> – web může být krátce nedostupný.<?= $planned['note'] !== '' ? ' ' . e($planned['note']) : '' ?></p>
    <?php else: ?><p>Žádné servisní okno není ohlášené. Ohlašujeme ho nejméně 24 hodin předem pruhem na všech stránkách.</p><?php endif ?>
  </section>
  <section class="card">
    <h2>Nezávislé hlídání dostupnosti</h2>
    <?php if ($monitor !== ''): ?><p>Dostupnost hlídá nezávislá služba mimo náš server a historii výpadků zveřejňuje: <a href="<?= e($monitor) ?>" rel="noopener noreferrer" target="_blank">stránka s měřením dostupnosti</a>.</p>
    <?php else: ?><p class="muted">Veřejné měření dostupnosti připravujeme. Do té doby nám výpadek nahlaste na <?= pset('contact_email') !== '' ? '<a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>' : 'kontaktní e-mail' ?>.</p><?php endif ?>
  </section>
  <?php if ($recent): ?>
  <section class="card">
    <h2>Verze <?= e((string) $recent[0]['version']) ?></h2>
    <ul><?php foreach ($recent as $r): ?><li><?= e(cz_date((string) $r['date'])) ?> – <?= e((string) $r['title']) ?></li><?php endforeach ?></ul>
    <p><a href="<?= url('/novinky') ?>">Všechny novinky a opravy</a></p>
  </section>
  <?php endif ?>
  <p><a href="<?= url('/bezpecnost') ?>">Bezpečnost a ochrana dat</a> · Bezpečnostní problém nám nahlaste podle <a href="<?= url('/.well-known/security.txt') ?>">security.txt</a>.</p>
</div>
