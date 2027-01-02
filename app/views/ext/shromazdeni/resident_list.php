<?php /* Shromáždění pro obyvatele: nejbližší (pozvánka, přihláška, plná moc) a archiv s výsledky a zápisy. $upcoming, $past (s 'results' a 'minutes') */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Shromáždění</h1>
    <?php if ($upcoming || $past): ?><p class="lead">Shromáždění vlastníků: pozvánka a program, potvrzení účasti nebo plná moc, na místě hlasování mobilem a po shromáždění výsledky a zápis.</p><?php endif ?></header>
  <?php if (!$upcoming && !$past): ?><?= empty_state(['icon' => 'user', 'title' => 'Tady najdete shromáždění vlastníků', 'text' => 'Pozvánku a program, potvrzení účasti, plnou moc a potom i výsledky a zápis.', 'rows' => ['Svolané', 'Zápis', 'Zápis'], 'href' => '/admin/shromazdeni/svolat', 'label' => 'Svolat první shromáždění']) ?><?php elseif (!$upcoming): ?><p class="empty">Žádné shromáždění teď není svolané.</p><?php endif ?>
  <div class="ticket-list">
    <?php foreach ($upcoming as $ev): $t = strtotime($ev['event_date']); ?>
    <article class="ticket event-row">
      <div class="event-date"><span class="event-day"><?= date('j', $t) ?></span><span class="event-month"><?= month_name((int) date('n', $t), true) ?> <?= date('Y', $t) ?></span></div>
      <div>
        <h2 class="event-title"><a href="<?= url('/shromazdeni/' . $ev['id']) ?>"><?= e($ev['title']) ?></a></h2>
        <p class="event-meta"><?= e(implode(' · ', array_filter([weekday_name((int) date('w', $t)), $ev['event_time'], $ev['place']]))) ?></p>
        <p class="actions"><a class="btn btn-small" href="<?= url('/shromazdeni/' . $ev['id']) ?>"><?= $ev['event_date'] === date('Y-m-d') ? 'Otevřít – hlasování a program' : ($ev['rsvp'] ? 'Program, podklady a účast' : 'Program a podklady') ?></a>
          <a class="btn btn-small btn-ghost" href="<?= url('/terminy/' . $ev['id'] . '.ics') ?>">Přidat do kalendáře</a></p>
      </div>
    </article>
    <?php endforeach ?>
  </div>
  <?php if ($past): ?>
  <h2>Proběhlá shromáždění</h2>
  <ul class="thread-list assembly-archive">
    <?php foreach ($past as $ev): $r = $ev['results']; ?>
    <li><a href="<?= url('/shromazdeni/' . $ev['id']) ?>"><span class="thread-title"><?= e($ev['title']) ?></span>
      <span class="thread-meta"><?= cz_date($ev['event_date'], true) ?><?= $r['passed'] + $r['failed'] ? ' · přijato ' . $r['passed'] . ' z ' . ($r['passed'] + $r['failed']) . ' usnesení' : '' ?><?= $ev['minutes'] ? ' · zápis zveřejněn' : '' ?></span></a></li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</div>
