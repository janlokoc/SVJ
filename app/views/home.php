<?php /* Úvod webu domu (12/2026 nový vzhled): barevné záhlaví s názvem domu a pod ním dlaždice – co čeká na přihlášeného,
   nejbližší termín, aktuality, havárie a rychlé odkazy. Na telefonu jdou dlaždice pod sebou v tomto pořadí. */
$me = user();
$doors = array_slice(array_values(array_filter(entrances())), 0, 6) ?: ['']; $hw = count($doors) * 100 + 20;
// Krátké označení vchodu (A, B) je na dveřích; popisná čísla (3019, 3020…) jsou pod domy.
$numbered = (bool) array_filter($doors, fn($l) => mb_strlen($l) > 2);
// Přihlášenému se zvýrazní vchod jeho jednotky.
$myDoors = $me ? array_values(array_intersect($doors, array_map(fn($x) => mb_strtoupper(trim((string) $x)), array_column(all('SELECT un.entrance FROM units un JOIN user_units uu ON uu.unit_id = un.id WHERE uu.user_id = ?', [$me['id']]), 'entrance')))) : [];
?>
<section class="dum-hero">
  <div class="wrap dum-hero-in">
    <div class="dum-hero-text">
      <p class="eyebrow"><?= e(site('tagline')) ?></p>
      <h1><?= e(site('title')) ?><?php if (site('accent') !== ''): ?> <span class="h1-sub"><?= e(site('accent')) ?></span><?php endif ?></h1>
      <?php if (!$me): ?>
      <p class="lead"><?= e(aif_tr_intro()) ?></p>
      <div class="actions">
        <a class="btn btn-big" href="<?= url('/aktuality') ?>">Aktuální oznámení</a>
        <a class="btn btn-big btn-ghost" href="<?= url('/dokumenty') ?>">Dokumenty</a>
      </div>
      <?php elseif (letter_unclaimed()): /* web z dopisu: jméno ještě neznáme */ ?>
      <?php elseif (empty($GLOBALS['DEMO'])): ?>
      <p class="for-me-hi">Dobrý den, <?= e(greeting_name((string) $me['name'])) ?>.</p>
      <?php endif ?>
    </div>
    <div class="dum-hero-art">
      <?php if (function_exists('obor') && obor() !== ''): require __DIR__ . '/ext/obory/_obrazek.php'; else: ?>
      <svg class="house<?= $myDoors ? ' has-mine' : '' ?>" viewBox="0 0 <?= $hw ?> <?= $numbered ? 230 : 210 ?>" role="img" aria-label="<?= e(($numbered ? 'Ilustrace domu, vchody č. p. ' . implode(', ', $doors) : 'Ilustrace domu') . ($myDoors ? '; Váš vchod: ' . implode(', ', $myDoors) : '')) ?>">
        <g class="house-body">
          <?php foreach ($doors as $i => $l): $x = 10 + $i * 100; $top = $i % 2 ? 22 : 40; ?>
            <rect x="<?= $x ?>" y="<?= $top ?>" width="96" height="<?= 190 - $top ?>" rx="4"<?= in_array($l, $myDoors, true) ? ' class="is-mine"' : '' ?>><?php if (in_array($l, $myDoors, true)): ?><title>Váš vchod</title><?php endif ?></rect>
          <?php endforeach ?>
        </g>
        <g class="house-win">
          <?php foreach (array_keys($doors) as $i): $x = 10 + $i * 100; $top = $i % 2 ? 22 : 40; for ($y = $top + 14; $y < 140; $y += 26): ?>
            <rect x="<?= $x + 12 ?>" y="<?= $y ?>" width="20" height="14" rx="2"/><rect x="<?= $x + 38 ?>" y="<?= $y ?>" width="20" height="14" rx="2"/><rect x="<?= $x + 64 ?>" y="<?= $y ?>" width="20" height="14" rx="2"/>
          <?php endfor; endforeach ?>
        </g>
        <g class="house-door">
          <?php foreach ($doors as $i => $l): $x = 10 + $i * 100; ?>
            <rect x="<?= $x + 36 ?>" y="152" width="24" height="38" rx="3"/><text x="<?= $x + 48 ?>" y="178" text-anchor="middle"><?= mb_strlen($l) <= 2 ? e(mb_strtolower($l)) : '' ?></text>
          <?php endforeach ?>
        </g>
        <rect class="house-ground" x="0" y="190" width="<?= $hw ?>" height="4" rx="2"/>
        <?php if ($numbered): ?><g class="house-num"><?php foreach ($doors as $i => $l): ?><text x="<?= 10 + $i * 100 + 48 ?>" y="219" text-anchor="middle"<?= in_array($l, $myDoors, true) ? ' class="is-mine"' : '' ?>><?= e($l) ?></text><?php endforeach ?></g><?php endif ?>
      </svg>
      <?php endif ?>
    </div>
  </div>
</section>

<section class="wrap dum-tiles<?= $me ? ' is-resident' : '' ?><?= $event ? ' has-event' : '' ?>">
  <?php if ($me): ?>
  <div class="dum-tile dum-tile-me for-me">
    <h2>Co na Vás čeká</h2>
    <?php if ($mine): ?>
    <ul class="for-me-list">
      <?php foreach ($mine as [$what, $detail, $href, $urgent]): ?><li<?= $urgent ? ' class="is-urgent"' : '' ?>><a href="<?= url($href) ?>"><strong><?= e($what) ?></strong><span><?= e($detail) ?></span></a></li><?php endforeach ?>
    </ul>
    <?php else: ?><p class="for-me-ok">Nic na Vás nečeká – žádné hlasování, nezodpovězená pozvánka ani nedoplatek.</p><?php endif ?>
  </div>
  <?php endif ?>
  <?php if ($event): $t = strtotime($event['event_date']); ?>
  <div class="dum-tile dum-tile-event">
    <h2 class="eyebrow">Nejbližší termín</h2>
    <p class="dum-date"><span class="event-day"><?= date('j', $t) ?>.</span> <span class="event-month"><?= month_name((int) date('n', $t), true) ?> <?= date('Y', $t) ?></span></p>
    <strong class="event-title"><?= e($event['title']) ?></strong>
    <p class="event-meta"><?= e(implode(' · ', array_filter([weekday_name((int) date('w', $t)), $event['event_time'], $event['place']]))) ?></p>
    <?php if ($event['note']): ?><p class="event-note"><?= e($event['note']) ?></p><?php endif ?>
    <p class="dum-tile-links"><a class="more" href="<?= url('/terminy/' . $event['id'] . '.ics') ?>">Přidat do kalendáře</a>
      <?php if ($event['rsvp']): ?><a class="more" href="<?= url('/terminy/' . $event['id']) ?>">Dát vědět, zda přijdu</a><?php endif ?></p>
  </div>
  <?php endif ?>
  <div class="dum-tile dum-tile-news">
    <div class="section-head"><h2>Aktuality</h2><a class="more" href="<?= url('/aktuality') ?>">Všechny aktuality</a></div>
    <?php if (!$posts): ?><p class="empty">Zatím tu nejsou žádné aktuality.</p><?php endif ?>
    <div class="post-list">
      <?php foreach ($posts as $p): require __DIR__ . '/_postcard.php'; endforeach ?>
    </div>
  </div>
  <?php if ($emergency || !(function_exists('obor') && obor() !== '' && obor_live())): /* web spolku bez důležitých čísel prázdný rámeček nemá */ ?>
  <div class="dum-tile dum-tile-alert">
    <h2><?= icon('alert') ?> Havárie</h2>
    <ul class="phone-list">
      <?php foreach ($emergency as $c): ?>
        <li><span><?= e($c['role']) ?><small><?= e($c['name']) ?></small></span><a href="<?= e(tel_href($c['phone'])) ?>"><?= e($c['phone']) ?></a></li>
      <?php endforeach ?>
    </ul>
    <a class="more" href="<?= url('/kontakty') ?>#havarie">Pravidla pro objednání servisu</a>
  </div>
  <?php endif ?>
  <div class="dum-tile dum-tile-quick">
    <h2>Rychlé odkazy</h2>
    <ul class="quick">
      <?php if (!array_filter($counts)): ?><li class="muted">Výbor sem zatím nic nenahrál.</li><?php endif ?>
      <?php foreach (['formulare' => 'Formuláře a plné moci', 'zapisy' => 'Zápisy ze shromáždění', 'uzaverky' => 'Účetní závěrky', 'zakladni' => 'Stanovy a smlouvy'] as $k => $label): ?>
        <?php if (empty($counts[$k])) { continue; } ?><li><a href="<?= url('/dokumenty?kategorie=' . $k) ?>"><?= icon('doc') ?><span><?= $label ?></span><em><?= (int) $counts[$k] ?></em></a></li>
      <?php endforeach ?>
    </ul>
  </div>
  <?php if (!$me): ?>
  <div class="dum-tile dum-tile-login">
    <h2>Pro obyvatele domu</h2>
    <p>Po přihlášení uvidíte neveřejné dokumenty, můžete diskutovat se sousedy a poslat výboru závadu nebo požadavek.</p>
    <a class="btn" href="<?= url('/prihlaseni') ?>"><?= icon('lock') ?> Přihlásit se</a>
  </div>
  <?php endif ?>
</section>
