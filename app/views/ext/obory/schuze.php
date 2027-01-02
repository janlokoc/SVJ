<?php /* Příprava schůze, usnášeníschopnost a lhůty. $kind, $o, $meeting, $live, $detail (otevřená konkrétní schůze) */
$ev = $meeting['event'] ?? null; $labels = ['yes' => 'přijde', 'proxy' => 'v zastoupení:', 'no' => 'nepřijde', 'none' => 'bez odpovědi']; ?>
<div class="wrap page">
<?php if ($live && empty($detail)): $list = all('SELECT * FROM events ORDER BY event_date DESC, id DESC LIMIT 60'); ?>
  <header class="page-head"><h1><?= e($o['meeting']) ?> a akce</h1></header>
  <?php if ($list): ?><div class="actions"><a class="btn" href="<?= url('/admin/schuze/nova') ?>"><?= $kind === 'honebni' ? 'Svolat valnou hromadu' : 'Svolat členskou schůzi' ?></a><a class="btn btn-ghost" href="<?= url('/admin/schuze/nova') ?>?druh=akce">Přidat akci</a></div><?php endif ?>
  <?php if (!$list): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady budou schůze a akce', 'text' => 'Web rozešle pozvánku, spočítá účast a pohlídá lhůty. Členové odpovědí, zda přijdou.', 'rows' => ['Za měsíc', 'Proběhlo', 'Proběhlo'], 'href' => '/admin/schuze/nova', 'label' => $kind === 'honebni' ? 'Svolat první valnou hromadu' : 'Svolat první schůzi', 'wait' => 'Schůze svolává vedení.', 'more' => empty_can_add('/admin/schuze/nova') ? '<a class="btn btn-ghost empty-new" href="' . url('/admin/schuze/nova?druh=akce') . '">Přidat akci</a>' : '']) ?><?php else: ?>
  <table class="table"><thead><tr><th>Den</th><th>Co</th><th>Místo</th><th></th></tr></thead><tbody><?php foreach ($list as $x): ?>
    <tr><td data-label="Den"><?= cz_date($x['event_date']) ?><?= $x['event_time'] !== '' ? ' ' . e($x['event_time']) : '' ?></td><td data-label="Co"><strong><a href="<?= url('/admin/schuze/' . $x['id'] . ($x['rsvp'] ? '' : '/upravit')) ?>"><?= e($x['title']) ?></a></strong></td><td data-label="Místo"><?= e($x['place']) ?></td>
      <td data-label="Stav"><?= $x['event_date'] < date('Y-m-d') ? 'proběhlo' : ($x['rsvp'] ? 'členové potvrzují účast' : '') ?></td></tr><?php endforeach ?></tbody></table><?php endif ?>
<?php elseif (!$ev): ?>
  <header class="page-head"><h1><?= e($o['meeting']) ?></h1></header><p class="empty">Žádná schůze není svolaná.</p>
<?php else: $past = $ev['event_date'] < date('Y-m-d'); $quorate = obor_quorate($kind, $meeting['total'], $meeting['present']); $present = $meeting['present']; $pct = $meeting['total'] ? $present / $meeting['total'] * 100 : 0; ?>
  <header class="page-head"><h1><?= e($ev['title']) ?></h1><p class="lead"><?= e(cz_date($ev['event_date']) . ' v ' . $ev['event_time'] . ', ' . $ev['place']) ?></p></header>
  <?php if ($live): ?><div class="actions"><?php if ($past): ?><a class="btn" href="<?= url('/admin/schuze/' . $ev['id'] . '/zapis') ?>">Napsat zápis</a><a class="btn btn-ghost" href="<?= url('/admin/dokumenty/novy') ?>">Nahrát hotový zápis</a><?php else: ?><form method="post" action="<?= url('/admin/schuze/' . $ev['id'] . '/pozvat') ?>" class="inline-form" data-confirm="Poslat pozvánku všem členům, kteří mají na webu účet?"><?= csrf_field() ?><button class="btn" type="submit">Poslat pozvánku e-mailem</button></form><?php endif ?>
    <a class="btn btn-ghost" href="<?= url('/admin/schuze/' . $ev['id'] . '/upravit') ?>">Upravit</a><a class="btn btn-ghost" href="<?= url('/terminy/' . $ev['id']) ?>">Jak to vidí člen</a></div>
  <?php if (!$meeting['rows']): ?><p class="note">Seznam členů je prázdný, proto web nemá z čeho počítat hlasy. <a href="<?= url('/admin/clenove') ?>">Doplnit členy</a></p><?php endif ?><?php endif ?>
  <div class="quorum<?= $quorate ? ' is-ok' : '' ?>">
    <p class="eyebrow"><?= $past ? 'Přítomné hlasy' : 'Přislíbené hlasy' ?></p>
    <p class="quorum-num"><?= $present ?> <small>z <?= $meeting['total'] ?></small></p>
    <div class="meter" role="img" aria-label="Přislíbeno <?= percent_cz($pct) ?> hlasů"><span class="meter-fill" data-width="<?= round($pct, 1) ?>"></span><span class="meter-mark" data-left="50"></span></div>
    <p><strong><?= $quorate ? ($past ? 'Schůze se mohla usnášet.' : 'Schůze se bude moci usnášet.') : 'Do potřebného počtu chybí ' . cz_plural(obor_quorum_votes($kind, $meeting['total']) - $present, 'hlas', 'hlasy', 'hlasů') . '.' ?></strong>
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
      <td data-label="Účast" id="c<?= $r['id'] ?>"><?php if ($live): ?><form method="post" action="<?= url('/admin/schuze/' . $ev['id'] . '/ucast') ?>" class="inline-form obor-ucast"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $r['id'] ?>">
        <select name="status" aria-label="Účast: <?= e($r['name']) ?>"><?php foreach (['none' => 'bez odpovědi', 'yes' => 'přijde', 'proxy' => 'v zastoupení', 'no' => 'nepřijde'] as $k => $l): ?><option value="<?= $k ?>"<?= $r['status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select>
        <input type="text" name="proxy_name" value="<?= e($r['proxy']) ?>" maxlength="190" placeholder="kdo zastupuje" aria-label="Zástupce: <?= e($r['name']) ?>"><button class="btn btn-small btn-ghost" type="submit">Zapsat účast</button></form>
        <?php else: ?><?= $labels[$r['status']] ?><?= $r['status'] === 'proxy' ? ' ' . e($r['proxy']) : '' ?><?php endif ?></td></tr><?php endforeach ?>
  </tbody></table>
<?php endif ?>
</div>
