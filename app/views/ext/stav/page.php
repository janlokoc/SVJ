<?php /* Stav služby (/stav): ohlášená servisní okna, cíl dostupnosti, verze a poslední změny, nezávislé hlídání dostupnosti. */
$from = pset('maint_from');
$to = pset('maint_to');
$planned = $from !== '' && $to !== '' && strtotime($to) > time() ? ['from' => strtotime($from), 'to' => strtotime($to), 'note' => pset('maint_note')] : null;
$monitor = preg_match('~^https://[^\s"<>]+$~', pset('status_monitor_url')) ? pset('status_monitor_url') : '';
$uptime = function_exists('uptime_current') ? uptime_current() : null;
$upLabel = ['up' => 'běží', 'down' => 'výpadek', 'unknown' => 'zatím neměřeno'];
$host = function_exists('hosting_data') ? hosting_data() : null;
$hostItems = $host ? array_slice(array_values(array_filter($host['items'], fn($it) => ($it['rel'] ?? '') === 'ours' && $it['date'] >= date('Y-m-d', time() - 60 * 86400))), 0, 10) : [];
$hostPlan = function_exists('hosting_planned') ? hosting_planned() : null;
$recent = function_exists('changelog') ? array_slice(changelog(), 0, 5) : []; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Stav služby</h1>
    <p class="lead">Když se tato stránka načetla, služba právě běží. Cílová dostupnost je 99,5 % v kalendářním měsíci; větší změny děláme jen v ohlášeném servisním okně (úterý nebo čtvrtek 21–23 h), nikdy během probíhajícího online shromáždění.</p></header>
  <section class="card">
    <h2>Servisní okno</h2>
    <?php if ($planned): ?><p><strong><?= e(cz_date(date('Y-m-d', $planned['from']))) ?> <?= date('G:i', $planned['from']) ?>–<?= date('G:i', $planned['to']) ?></strong> – web může být krátce nedostupný.<?= $planned['note'] !== '' ? ' ' . e($planned['note']) : '' ?></p>
    <?php endif ?>
    <?php if ($hostPlan): ?><p><strong>Odstávka serveru u hostingu <?= e($hostPlan['when']['label']) ?></strong> – web může být několik minut nedostupný. Termín určuje hosting, ne my. <a href="<?= e(hosting_item_url($hostPlan)) ?>" rel="noopener noreferrer" target="_blank">Oznámení hostingu</a></p><?php endif ?>
    <?php if (!$planned && !$hostPlan): ?><p>Žádné servisní okno ani odstávka hostingu nejsou ohlášené. Naše servisní okno ohlašujeme nejméně 24 hodin předem pruhem na všech stránkách.</p><?php endif ?>
  </section>
  <section class="card">
    <h2>Nezávislé hlídání dostupnosti</h2>
    <?php if ($uptime): ?>
    <p>Dostupnost měří nezávislá služba mimo náš server – každých pár minut zkouší web otevřít. Čísla níže jsou z jejího měření, ne z našeho.</p>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Co se měří</th><th>Teď</th><th>Tento měsíc</th><th>Minulý měsíc</th><th>90 dní</th></tr></thead>
      <tbody><?php foreach ($uptime['monitors'] as $m): ?><tr>
        <td data-label="Co se měří"><?= e((string) $m['name']) ?><?php if (!empty($m['since'])): ?><br><small class="muted">měří se od <?= e(date('j. n. Y', (int) $m['since'])) ?></small><?php endif ?></td>
        <td data-label="Teď"><?= $m['state'] === 'down' ? '<strong>' . e($upLabel['down']) . '</strong>' : e($upLabel[$m['state']] ?? $upLabel['unknown']) ?></td>
        <td data-label="Tento měsíc"><?= e(uptime_fmt($m['month'])) ?><?= $m['month'] !== null && $m['month'] < UPTIME_TARGET ? ' <small class="muted">(pod cílem)</small>' : '' ?></td>
        <td data-label="Minulý měsíc"><?= e(uptime_fmt($m['prev'])) ?><?= $m['prev'] !== null && $m['prev'] < UPTIME_TARGET ? ' <small class="muted">(pod cílem)</small>' : '' ?></td>
        <td data-label="90 dní"><?= e(uptime_fmt($m['d90'])) ?></td>
      </tr><?php endforeach ?></tbody>
    </table></div>
    <p class="muted"><small>Cíl je 99,5 % v kalendářním měsíci. Načteno <?= e(cz_date(date('Y-m-d', $uptime['at']))) ?> v <?= date('G:i', $uptime['at']) ?>; čísla se obnovují přibližně po čtvrthodině.<?= uptime_has_gap($uptime['monitors']) ? ' Pomlčka znamená, že měření ještě neběží tak dlouho.' : '' ?><?= array_filter($uptime['monitors'], fn($m) => !empty($m['since'])) ? ' Měsíc, ve kterém měření začalo, se počítá až od jeho začátku.' : '' ?><?php if ($monitor !== ''): ?> Historii výpadků najdete na <a href="<?= e($monitor) ?>" rel="noopener noreferrer" target="_blank">stránce měření</a>.<?php endif ?></small></p>
    <?php elseif ($monitor !== ''): ?><p>Dostupnost hlídá nezávislá služba mimo náš server a historii výpadků zveřejňuje: <a href="<?= e($monitor) ?>" rel="noopener noreferrer" target="_blank">stránka s měřením dostupnosti</a>.</p>
    <?php else: ?><p class="muted">Veřejné měření dostupnosti připravujeme. Do té doby nám výpadek nahlaste na <?= pset('contact_email') !== '' ? '<a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>' : 'kontaktní e-mail' ?>.</p><?php endif ?>
  </section>
  <?php if ($host): ?>
  <section class="card" id="hosting">
    <h2>Odstávky a výpadky serveru</h2>
    <?php if ($hostItems): ?>
    <p>Web běží na serveru hostingové společnosti. Co k němu za posledních 60 dní sama ohlásila:</p>
    <ul><?php foreach ($hostItems as $it): ?><li><strong><?= e(cz_date((string) $it['date'])) ?></strong> – <?= e($it['kind'] === 'vypadek' ? 'výpadek' : 'odstávka') ?>: <?= e((string) $it['text']) ?> <a href="<?= e(hosting_item_url($it)) ?>" rel="noopener noreferrer" target="_blank">Zdroj</a></li><?php endforeach ?></ul>
    <?php else: ?><p>Web běží na serveru hostingové společnosti. Za posledních 60 dní k němu neohlásila žádnou odstávku ani výpadek.</p><?php endif ?>
    <p class="muted"><small>Odstávky serveru hosting ohlašuje obvykle až v den konání; ukazujeme je pruhem na všech stránkách, jakmile se o nich dozvíme, a výše v části Servisní okno. V měření dostupnosti výše se počítají jako výpadek.</small></p>
  </section>
  <?php endif ?>
  <?php if ($recent): ?>
  <section class="card">
    <h2>Verze <?= e((string) $recent[0]['version']) ?></h2>
    <ul><?php foreach ($recent as $r): ?><li><?= e(cz_date((string) $r['date'])) ?> – <?= e((string) $r['title']) ?></li><?php endforeach ?></ul>
    <p><a href="<?= url('/novinky') ?>">Všechny novinky a opravy</a></p>
  </section>
  <?php endif ?>
  <p><a href="<?= url('/bezpecnost') ?>">Bezpečnost a ochrana dat</a> · <a href="<?= url('/bezpecnost') ?>#nahlasit">Jak nahlásit bezpečnostní problém</a></p>
</div>
