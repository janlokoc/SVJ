<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/hlasovani') ?>">← Hlasování</a></p>
  <header class="page-head"><h1><?= e($poll['title']) ?></h1>
    <p class="lead"><span class="status status-poll-<?= $state ?>"><?= POLL_STATES[$state] ?></span> <?= cz_date($poll['opens_at']) ?> – <?= cz_date($poll['closes_at']) ?></p></header>
  <?php if (!empty($started)): $noMail = function_exists('rcpt_units_without_email') ? rcpt_units_without_email('owners') : []; ?>
  <section class="card" id="spusteno">
    <h2><?= ['open' => 'Hlasování je uložené a právě probíhá', 'planned' => 'Hlasování je uložené, spustí se ' . cz_date($poll['opens_at'], true), 'closed' => 'Hlasování je uložené jako ukončené'][$state] ?></h2>
    <p><?= ['open' => 'Vlastníci ho po přihlášení na webu už vidí' . ($poll['online'] ? ' a mohou hlasovat.' : '; hlasy zapisuje jen výbor.'),
        'planned' => 'Do té doby ho vlastníci na webu nevidí.', 'closed' => 'Lhůta už uplynula – hlasy můžete zapsat níže.'][$state] ?>
      <?php if (!empty($announced)): ?><strong>Oznámení e-mailem odešlo vlastníkům.</strong> Dál můžete:<?php else: ?><strong>Vlastníkům zatím nic neodešlo</strong> – web hlasování sám neoznamuje. Dejte jim o něm vědět:<?php endif ?></p>
    <p class="actions"><?php foreach (poll_next_steps($poll, !empty($announced)) as $i => [$label, $href]): ?><a class="btn<?= $i ? ' btn-ghost' : '' ?>" href="<?= e(url($href)) ?>"><?= e($label) ?></a> <?php endforeach ?></p>
    <?php if ($noMail): ?><p class="hint"><?= e(rcpt_no_email_text($noMail)) ?> – těmto vlastníkům oznámení e-mailem nedojde, doručte jim ho na papíře.</p><?php endif ?>
  </section>
  <?php endif ?>
  <?php if (!$results['units']): ?><p class="empty">Nejdřív založte jednotky – hlasuje se po jednotkách.</p><?php else: ?>
  <?php if (!$results['byShare']): ?><div class="flash flash-info">Některé jednotky nemají vyplněný podíl, proto má zatím každá jednotka jeden hlas.</div><?php endif ?>
  <?php require __DIR__ . '/../_poll_results.php'; ?>
  <?php require __DIR__ . '/../ext/moda/_poll_help.php'; ?>
  <?php if (function_exists('rollam_method')) { require __DIR__ . '/../ext/rollam/_results_box.php'; } ?>
  <?php if (grant_poll_ok($poll)) { grant_board_panel('poll', $poll); } ?>
  <h2 id="hlasy">Hlasy po jednotkách</h2>
  <p class="hint">Zde zapíšete hlas vlastníka, který hlasoval na papíře nebo na shromáždění, případně hlas opravíte. Každý zápis se ukládá do záznamů.</p>
  <table class="table">
    <thead><tr><th>Jednotka</th><th>Vlastník dle evidence</th><th>Podíl</th><th>Hlasy (podle pořadí bodů)</th><th>Zapsal(a)</th></tr></thead>
    <tbody>
    <?php foreach ($results['units'] as $un): $who = ''; ?>
      <tr id="j<?= $un['id'] ?>">
        <td data-label="Jednotka"><strong><?= e(unit_name($un)) ?></strong></td><td data-label="Vlastník dle evidence"><?= e($un['owner_note']) ?></td><td data-label="Podíl"><?= e($un['share']) ?></td>
        <td data-label="Hlasy"><form method="post" action="<?= url('/admin/hlasovani/' . $poll['id'] . '/vysledky') ?>" class="inline-form vote-form">
          <?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
          <?php foreach ($results['items'] as $n => $it): $v = $results['votes'][$it['id']][$un['id']] ?? null; if ($v) { $who = ($v['voter'] ?? '') . ' ' . cz_datetime($v['voted_at']); } ?>
            <label class="sr-only" for="v<?= $un['id'] ?>-<?= $it['id'] ?>">Bod <?= $n + 1 ?></label>
            <select name="choice[<?= $it['id'] ?>]" id="v<?= $un['id'] ?>-<?= $it['id'] ?>" title="<?= e($it['question']) ?>"><option value=""><?= $n + 1 ?>. —</option><?php foreach (CHOICES as $k => $label): ?><option value="<?= $k ?>"<?= ($v['choice'] ?? '') === $k ? ' selected' : '' ?>><?= $n + 1 ?>. <?= $label ?></option><?php endforeach ?></select>
          <?php endforeach ?>
          <button class="btn btn-small btn-ghost" type="submit">Zapsat hlas</button></form></td>
        <td data-label="Zapsal(a)"><small><?= e(trim($who)) ?></small></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
