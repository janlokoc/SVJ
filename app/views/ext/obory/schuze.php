<?php /* Ukázka oboru: příprava schůze, usnášeníschopnost a lhůty. $kind, $o, $meeting */
$ev = $meeting['event'] ?? null; $labels = ['yes' => 'přijde', 'proxy' => 'v zastoupení:', 'no' => 'nepřijde', 'none' => 'neodpověděl']; ?>
<div class="wrap page">
<?php if (!$ev): ?>
  <header class="page-head"><h1><?= e($o['meeting']) ?></h1></header><p class="empty">Žádná schůze není svolaná.</p>
<?php else: $quorate = obor_quorate($kind, $meeting['total'], $meeting['present']); $present = $meeting['present']; $pct = $meeting['total'] ? $present / $meeting['total'] * 100 : 0; ?>
  <header class="page-head"><h1><?= e($ev['title']) ?></h1><p class="lead"><?= e(cz_date($ev['event_date']) . ' v ' . $ev['event_time'] . ', ' . $ev['place']) ?></p></header>
  <div class="quorum<?= $quorate ? ' is-ok' : '' ?>">
    <p class="eyebrow">Přislíbené hlasy</p>
    <p class="quorum-num"><?= $present ?> <small>z <?= $meeting['total'] ?></small></p>
    <div class="meter" role="img" aria-label="Přislíbeno <?= percent_cz($pct) ?> hlasů"><span class="meter-fill" data-width="<?= round($pct, 1) ?>"></span><span class="meter-mark" data-left="50"></span></div>
    <p><strong><?= $quorate ? 'Schůze se bude moci usnášet.' : 'Do potřebného počtu chybí ' . cz_plural(obor_quorum_votes($kind, $meeting['total']) - $present, 'hlas', 'hlasy', 'hlasů') . '.' ?></strong>
      <?= $kind === 'honebni' ? 'Potřeba je alespoň polovina všech hlasů. Když se nesejde, může se valná hromada po hodině usnášet s kýmkoli, kdo přišel (§ 22 odst. 4 zákona o myslivosti).' : 'Potřeba je většina členů, pokud stanovy neurčí jinak (§ 252 odst. 1 občanského zákoníku).' ?></p>
  </div>
  <?php if ($present > 0): ?>
  <h2>Kolik hlasů bude stačit</h2>
  <table class="table"><thead><tr><th>Rozhodnutí</th><th>Potřeba PRO</th></tr></thead><tbody>
    <tr><td data-label="Rozhodnutí">Běžné rozhodnutí: většina přítomných hlasů</td><td data-label="Potřeba PRO"><strong><?= obor_votes_needed($present) ?></strong></td></tr>
    <?php if ($kind === 'honebni'): ?><tr><td data-label="Rozhodnutí">Finance a čistý výtěžek, smlouva o nájmu honitby, změna stanov: tři čtvrtiny přítomných hlasů (§ 22 odst. 5)</td><td data-label="Potřeba PRO"><strong><?= obor_votes_needed($present, true) ?></strong></td></tr><?php endif ?>
  </tbody></table>
  <p class="hint">Počítáno z přislíbených hlasů. Stanovy mohou chtít víc.</p>
  <?php endif ?>
  <h2>Co kdy udělat</h2>
  <table class="table"><thead><tr><th>Den</th><th>Co</th><th>Předpis</th></tr></thead><tbody>
    <?php foreach (obor_meeting_deadlines($kind, (string) $ev['event_date']) as [$d, $what, $law]): ?><tr><td data-label="Den"><strong><?= cz_date($d) ?></strong></td><td data-label="Co"><?= e($what) ?></td><td data-label="Předpis"><?= e($law) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <h2>Kdo přijde</h2>
  <table class="table"><thead><tr><th>Člen</th><?php if ($kind === 'honebni'): ?><th>Hlasy</th><?php endif ?><th>Účast</th></tr></thead><tbody>
    <?php foreach ($meeting['rows'] as $r): ?><tr><td data-label="Člen"><?= e($r['name']) ?></td><?php if ($kind === 'honebni'): ?><td data-label="Hlasy"><?= $r['votes'] ?></td><?php endif ?>
      <td data-label="Účast"><?= $labels[$r['status']] ?><?= $r['status'] === 'proxy' ? ' ' . e($r['proxy']) : '' ?></td></tr><?php endforeach ?>
  </tbody></table>
<?php endif ?>
</div>
