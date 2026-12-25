<?php
/* Podklady k tisku na shromáždění. $ev, $p (presence()), $parts, $motions, $copies */
$rows = $p['rows'];
$n = count($rows);
$when = cz_date($ev['event_date'], true) . ($ev['event_time'] ? ' v ' . $ev['event_time'] : '') . ($ev['place'] ? ' · ' . $ev['place'] : '');
$weight = fn(array $r) => ($r['share'] !== '' && $r['share'] !== null ? $r['share'] . ' · ' : '') . percent_cz((float) $r['pct']) . ' hlasů';
$sheetMotions = $motions ?: array_fill(0, 3, ['', '']);   // bez návrhů prázdné archy k vyplnění rukou
$ballotMotions = $motions ?: array_fill(0, 5, ['', '']);
// Lístky po dvou na A4 (rozstřihnout); s mnoha návrhy se na půl stránky nevejdou – pak po jednom.
$ballotHalf = count($ballotMotions) <= MEETING_PACK_HALF_MAX;
$pages = ['listina' => (int) ceil($n / 18), 'karty' => (int) ceil($n / 2), 'archy' => count($sheetMotions) * max(1, (int) ceil($n / 22)),
    'listky' => $ballotHalf ? (int) ceil($n / 2) : $n, 'plne-moci' => $copies, 'program' => 1];
$total = array_sum(array_intersect_key($pages, array_flip($parts)));
$on = fn(string $k) => in_array($k, $parts, true);
// Skupiny karet podle podílů (app/ext/shromazdeni_lib.php): písmeno a barva na kartě, archy po skupinách.
$cardOf = function_exists('assembly_card_info') ? assembly_card_info() : [];
$cardGroups = function_exists('card_groups') ? card_groups() : [];
$pages['archy-skupiny'] = $cardGroups ? count($sheetMotions) : 0;
$total = array_sum(array_intersect_key($pages, array_flip($parts)));
?>
<div class="wrap page print-doc meeting-pack">
  <div class="no-print">
    <p class="crumbs"><a href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">← Shromáždění</a></p>
    <header class="page-head"><h1>Podklady k tisku na shromáždění</h1>
      <p class="lead"><?= e($ev['title']) ?> · <?= e($when) ?>. Vyberte, co chcete mít na místě na papíře, a vytiskněte vše najednou – každá část začíná na nové stránce.</p></header>
    <form method="get" action="<?= url('/admin/terminy/' . $ev['id'] . '/podklady') ?>" class="card form">
      <?php foreach (MEETING_PACK_PARTS as $k => [$label]): ?>
        <label class="check"><input type="checkbox" name="cast[]" value="<?= $k ?>"<?= $on($k) ? ' checked' : '' ?>> <span><?= e($label) ?> <small class="muted">– <?= $pages[$k] ?> <?= $pages[$k] === 1 ? 'list' : ($pages[$k] >= 2 && $pages[$k] <= 4 ? 'listy' : 'listů') ?></small></span></label>
      <?php endforeach ?>
      <label>Počet prázdných plných mocí <input type="number" name="moci" min="0" max="30" value="<?= (int) $copies ?>"></label>
      <div class="actions"><button class="btn btn-ghost" type="submit">Použít výběr</button><button class="btn" type="button" data-print>Vytisknout (<?= $total ?> <?= $total >= 2 && $total <= 4 ? 'listy' : 'listů' ?> A4)</button></div>
      <?php if (!$motions): ?><p class="hint">K termínu zatím nejsou návrhy k hlasování ani hlasované body programu – sčítací archy a lístky budou mít prázdné řádky pro znění návrhu. Návrhy založíte v <a href="<?= url('/admin/terminy/' . $ev['id'] . '/prezence-na-miste') ?>#navrhy">Prezenci na místě</a> (i z programu).</p><?php endif ?>
      <?php if (!$p['byShare']): ?><p class="hint">Některé jednotky nemají spoluvlastnický podíl – váha hlasu je proto u všech stejná (1 jednotka = 1 hlas). Podíly doplníte v <a href="<?= url('/admin/jednotky') ?>">Jednotkách</a>.</p><?php endif ?>
      <p class="hint">Tip: hlasovací karty tiskněte na tvrdší nebo barevný papír a rozstřihněte podél čárkované čáry. Kartu dostane u prezence vlastník nebo zmocněnec a při hlasování ji zvedá – skrutátor podle čísla jednotky zapíše hlas do sčítacího archu.</p>
    </form>
  </div>

  <?php $first = true; $part = function () use (&$first) { $c = $first ? 'pack-part' : 'pack-part page-break'; $first = false; return $c; }; ?>

  <?php if ($on('program')): ?>
  <section class="<?= $part() ?>">
    <h1>Program shromáždění</h1>
    <p><strong><?= e(site('full')) ?></strong><br><?= e($ev['title']) ?> · <?= e($when) ?></p>
    <?php $prog = trim(str_replace('**', '', (string) ($ev['program'] ?? ''))); ?>
    <?php if ($prog !== ''): ?><div class="pack-program"><?= nl2br(e($prog)) ?></div><?php else: ?><p>Program: .............................................................................................................</p><?php endif ?>
  </section>
  <?php endif ?>

  <?php if ($on('listina')): ?>
  <section class="<?= $part() ?>">
    <h1>Prezenční listina</h1>
    <p><strong><?= e($ev['title']) ?></strong> · <?= e($when) ?></p>
    <table class="table print-table">
      <thead><tr><th>Jednotka</th><th>Vlastník</th><th>Podíl / hlasy</th><th>Zmocněnec (plná moc)</th><th>Podpis</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td data-label="Jednotka"><strong><?= e(voter_name($r)) ?></strong></td><td data-label="Vlastník"><?= e((string) $r['owner_note']) ?></td><td data-label="Podíl / hlasy"><?= e($weight($r)) ?></td>
          <td data-label="Zmocněnec (plná moc)"><?= $r['mode'] === 'proxy' ? e((string) $r['p_proxy']) : ($r['rsvp'] === 'proxy' ? e((string) $r['rsvp_proxy']) : '') ?></td><td class="sign-cell"></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <p>Přítomno hlasů: .................... % · Shromáždění je / není usnášeníschopné (potřeba více než <?= (int) $p['threshold'] ?> % všech hlasů).</p>
    <p>Zapsal(a): ........................................ Ověřil(a): ........................................</p>
  </section>
  <?php endif ?>

  <?php if ($on('karty')): ?>
  <section class="<?= $part() ?> pack-cards">
    <?php foreach ($rows as $i => $r): ?>
      <?php $cg = $cardOf[(int) $r['id']] ?? null; ?>
      <div class="vote-card"<?= $cg ? ' data-group="' . e($cg['label']) . '"' : '' ?>>
        <?php if ($cg): ?><span class="vote-card-stripe <?= card_color_class($cg['color']) ?>" aria-hidden="true"></span><?php endif ?>
        <p class="vote-card-head"><?= e(site('name')) ?> · <?= e($ev['title']) ?> · <?= cz_date($ev['event_date']) ?></p>
        <?php if ($cg): ?><p class="vote-card-group"><span class="card-badge card-badge-big <?= card_color_class($cg['color']) ?>"><?= e($cg['label']) ?></span> <span>Skupina <?= e($cg['label']) ?> · <?= e(CARD_COLORS[$cg['color']] ?? '') ?></span></p><?php endif ?>
        <p class="vote-card-unit"><?= e(voter_name($r)) ?></p>
        <p class="vote-card-owner"><?= e((string) $r['owner_note']) ?></p>
        <p class="vote-card-weight">Váha hlasu: <strong><?= e($weight($r)) ?></strong></p>
        <p class="vote-card-foot">Hlasovací karta – při hlasování ji zvedněte. Po skončení shromáždění ji vraťte u prezence.</p>
      </div>
    <?php endforeach ?>
  </section>
  <?php endif ?>

  <?php if ($on('archy')): foreach ($sheetMotions as $mi => [$mt, $maj]): ?>
  <section class="<?= $part() ?>">
    <h1>Sčítací arch – návrh <?= $mi + 1 ?></h1>
    <p><strong>Návrh:</strong> <?= $mt !== '' ? e($mt) : '..........................................................................................................................................' ?></p>
    <p>Potřebná většina: <?= $maj !== '' ? e($maj) : '..............................................' ?> · Přítomno hlasů: ............ %</p>
    <table class="table print-table pack-tally">
      <thead><tr><th>Jednotka</th><th>Vlastník</th><th>Hlasy</th><th>Pro</th><th>Proti</th><th>Zdržel se</th><th>Nepřítomen</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td data-label="Jednotka"><strong><?= e(voter_name($r)) ?></strong></td><td data-label="Vlastník"><?= e((string) $r['owner_note']) ?></td><td data-label="Hlasy"><?= e(percent_cz((float) $r['pct'])) ?></td><td></td><td></td><td></td><td></td></tr>
      <?php endforeach ?>
        <tr><td colspan="3"><strong>Součet hlasů (%)</strong></td><td></td><td></td><td></td><td></td></tr></tbody>
    </table>
    <p>Návrh byl <strong>přijat / nepřijat</strong>. Sečetl(a): ........................................ Podpis: ....................</p>
  </section>
  <?php endforeach; endif ?>

  <?php if ($on('archy-skupiny') && $cardGroups): foreach ($sheetMotions as $mi => [$mt, $maj]): ?>
  <section class="<?= $part() ?>">
    <h1>Sčítací arch po skupinách – návrh <?= $mi + 1 ?></h1>
    <p><strong>Návrh:</strong> <?= $mt !== '' ? e($mt) : '..........................................................................................................................................' ?></p>
    <p>Potřebná většina: <?= $maj !== '' ? e($maj) : '..............................................' ?>. Spočítejte zvednuté karty každé barvy; kdo hlasuje mobilem, kartu nezvedá. Počty zapište i na web (Prezence a hlasování → Sčítat kartami po skupinách).</p>
    <table class="table print-table pack-tally pack-groups">
      <thead><tr><th>Skupina</th><th>Podíl jedné karty</th><th>Karet v sále</th><th>Pro</th><th>Proti</th><th>Zdržel se</th><th>Nehlasoval</th></tr></thead>
      <tbody><?php foreach ($cardGroups as $g): ?>
        <tr><td data-label="Skupina"><span class="card-badge <?= card_color_class($g['color']) ?>"><?= e($g['label']) ?></span> <?= e(CARD_COLORS[$g['color']] ?? '') ?></td><td data-label="Podíl jedné karty"><?= e($g['share']) ?> (<?= e(percent_cz($g['pct'])) ?>)</td><td></td><td></td><td></td><td></td><td></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <p>Návrh byl <strong>přijat / nepřijat</strong>. Sečetl(a): ........................................ Podpis: ....................</p>
  </section>
  <?php endforeach; endif ?>

  <?php if ($on('listky')): ?>
  <section class="<?= $part() ?> pack-ballots<?= $ballotHalf ? ' is-half' : '' ?>">
    <?php foreach ($rows as $r): ?>
    <div class="ballot">
      <h2>Hlasovací lístek – jednotka <?= e(voter_name($r)) ?></h2>
      <p><?= e($ev['title']) ?> · <?= e($when) ?><br><?= e((string) $r['owner_note']) ?> · váha hlasu <?= e($weight($r)) ?></p>
      <table class="table print-table pack-ballot">
        <thead><tr><th>Návrh</th><th>Pro</th><th>Proti</th><th>Zdržel se</th></tr></thead>
        <tbody><?php foreach ($ballotMotions as $mi => [$mt]): ?>
          <tr><td data-label="Návrh"><?= $mi + 1 ?>. <?= $mt !== '' ? e($mt) : '' ?></td><td data-label="Pro" class="box">☐</td><td data-label="Proti" class="box">☐</td><td data-label="Zdržel se" class="box">☐</td></tr>
        <?php endforeach ?></tbody>
      </table>
      <div class="sign-row"><div>.........................................<br>jméno hlasujícího (vlastník / zmocněnec)</div><div>.........................................<br>podpis</div></div>
    </div>
    <?php endforeach ?>
  </section>
  <?php endif ?>

  <?php if ($on('plne-moci')): for ($i = 0; $i < $copies; $i++): ?>
  <section class="<?= $part() ?>">
    <h1>Plná moc</h1>
    <p>Já, níže podepsaný(á) ............................................................, vlastník jednotky č. .................... v domě <?= e(setting('address')) ?>,</p>
    <p class="center"><strong>zmocňuji</strong></p>
    <p>pana / paní ............................................................, datum narození ......................, bytem ..............................................................................,</p>
    <p>aby mě zastupoval(a) na shromáždění <?= e(site('full')) ?>, které se koná dne <strong><?= cz_date($ev['event_date'], true) ?></strong><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= $ev['place'] ? ', ' . e($ev['place']) : '' ?>, a aby za mě hlasoval(a) o všech bodech programu.</p>
    <p>V ...................... dne ......................</p>
    <div class="sign-row"><div>...............................................<br>podpis zmocnitele (vlastníka)</div><div>...............................................<br>zmocnění přijímám – podpis zmocněnce</div></div>
  </section>
  <?php endfor; endif ?>
  <p class="hint no-print">Vzory jsou obecné; požadavky na plnou moc a způsob hlasování mohou upravovat stanovy. U jednotky ve spoluvlastnictví hlasuje společný zástupce.</p>
</div>
