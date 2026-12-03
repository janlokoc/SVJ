<?php /* Vývěska k vytištění na nástěnku (A4). $b = moda_board_print(), $parts (zapnuté části BOARD_PRINT_PARTS). */
$on = fn(string $k) => in_array($k, $parts, true);
$j = $b['join']; ?>
<div class="wrap page poster-page">
<form method="get" action="<?= url('/admin/vyveska/tisk') ?>" class="card form board-print-tools no-print"><input type="hidden" name="f" value="1">
  <p class="actions"><a class="btn btn-small btn-ghost" href="<?= url('/admin/tisk') ?>">← Tiskové sestavy</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <p class="lead">Vývěska na nástěnku v domě – pro sousedy bez internetu. Vyberte, co na ní má být, a klikněte na <strong>Zobrazit</strong>; náhled pod formulářem se pak vytiskne na A4.</p>
  <fieldset class="checks"><legend>Části</legend>
    <?php foreach (BOARD_PRINT_PARTS as $k => $label): ?><label class="check"><input type="checkbox" name="cast[]" value="<?= $k ?>"<?= $on($k) ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach ?></fieldset>
  <?php if ($b['candidates']): ?><fieldset class="checks"><legend>Oznámení (vytisknou se celým textem)</legend>
    <?php foreach ($b['candidates'] as $p): ?><label class="check"><input type="checkbox" name="p[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $b['selected'], true) ? ' checked' : '' ?>> <?= e($p['title']) ?> <small class="muted"><?= cz_date($p['published_at']) ?><?= (int) $p['pinned'] ? ' · připnuté' : '' ?><?= $p['visibility'] === 'residents' ? ' · jen pro obyvatele' : '' ?></small></label><?php endforeach ?></fieldset><?php endif ?>
  <div class="actions"><button class="btn" type="submit">Zobrazit</button></div>
  <p class="hint">Tiskněte na A4 na výšku a v dialogu tisku vypněte záhlaví a zápatí prohlížeče. Nevejde-li se vývěska na jednu stránku, vyberte méně oznámení nebo vypněte některou část. Oznámení „jen pro obyvatele“ uvidí na nástěnce každý, kdo projde chodbou – vybírejte s rozmyslem.</p>
</form>
<article class="board-print">
  <header class="bp-head"><p class="poster-eyebrow">Nástěnka</p><h1><?= e($j['name']) ?></h1><p class="bp-date">Stav k <?= cz_date($b['today']) ?></p></header>
  <?php if ($on('registrace')): ?>
  <section class="bp-join">
    <div class="bp-qr"><?= $j['qr'] ?></div>
    <div><h2>Náš dům má web</h2><p class="bp-web"><?= e($j['web']) ?></p>
      <ol><?php foreach ($j['steps'] as $st): ?><li><?= e($st) ?></li><?php endforeach ?></ol>
      <p>Nemáte internet? Nevadí – důležité informace budou dál tady na nástěnce.</p></div>
  </section>
  <?php endif ?>
  <?php if ($on('oznameni') && $b['posts']): ?>
  <section class="bp-posts"><h2>Oznámení</h2>
    <?php foreach ($b['posts'] as $p): ?><article class="bp-post"><h3><?= e($p['title']) ?> <small><?= cz_date($p['published_at']) ?></small></h3><div class="prose"><?= format_text((string) $p['body']) ?></div></article><?php endforeach ?>
  </section>
  <?php endif ?>
  <?php if ($on('shromazdeni') && $b['assembly']): $a = $b['assembly']; ?>
  <section class="bp-assembly"><h2>Shromáždění vlastníků</h2>
    <p class="bp-when"><strong><?= e(weekday_name((int) date('w', strtotime($a['event_date'])))) ?> <?= cz_date($a['event_date']) ?><?= $a['event_time'] !== '' ? ' v ' . e($a['event_time']) : '' ?></strong><?= $a['place'] !== '' ? ' · ' . e($a['place']) : '' ?></p>
    <?php if ($a['points']): ?><ol><?php foreach ($a['points'] as $pt): ?><li><?= e($pt['title']) ?></li><?php endforeach ?></ol><?php endif ?>
    <p>Nemůžete přijít? Plnou moc pro zástupce dostanete u výboru.</p>
  </section>
  <?php endif ?>
  <?php if ($on('terminy') && $b['events']): ?>
  <section><h2>Termíny</h2><ul class="bp-list"><?php foreach ($b['events'] as $ev): ?><li><strong><?= cz_date($ev['event_date']) ?><?= $ev['event_time'] !== '' ? ' ' . e($ev['event_time']) : '' ?></strong> – <?= e($ev['title']) ?><?= $ev['place'] !== '' ? ', ' . e($ev['place']) : '' ?></li><?php endforeach ?></ul></section>
  <?php endif ?>
  <?php if ($on('havarie') && $b['emergency']): ?>
  <section><h2>Havárie</h2><ul class="bp-list"><?php foreach ($b['emergency'] as $c): ?><li><?= e($c['role'] !== '' ? $c['role'] : $c['name']) ?>: <strong><?= e($c['phone']) ?></strong></li><?php endforeach ?></ul></section>
  <?php endif ?>
  <?php if ($on('vybor') && $b['committee']): ?>
  <section><h2>Výbor a správa domu</h2><ul class="bp-list"><?php foreach ($b['committee'] as $c): ?><li><?= e(trim(($c['role'] !== '' ? $c['role'] . ' – ' : '') . $c['name'])) ?><?= $c['phone'] !== '' ? ': <strong>' . e($c['phone']) . '</strong>' : '' ?><?= $c['email'] !== '' ? ' · ' . e($c['email']) : '' ?></li><?php endforeach ?></ul>
    <p>Závadu nebo dotaz můžete nahlásit i telefonem nebo lístkem do schránky výboru.</p></section>
  <?php endif ?>
  <?php if (!$on('registrace')): ?><p class="bp-foot">Víc na webu domu: <strong><?= e($b['web']) ?></strong></p><?php endif ?>
</article>
</div>
