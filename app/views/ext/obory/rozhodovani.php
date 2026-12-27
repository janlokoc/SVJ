<?php /* Ukázka oboru: rozhodnutí mimo schůzi po členech. $kind */ $polls = all('SELECT * FROM polls WHERE event_id IS NULL ORDER BY closes_at DESC'); ?>
<div class="wrap page">
  <header class="page-head"><h1><?= e(obor_admin_nav($kind)['/admin/rozhodovani']) ?></h1>
    <p class="lead"><?= $kind === 'honebni' ? 'Členové dostanou návrh a lhůtu. Kdo se ve lhůtě nevyjádří, souhlasí. Většina se počítá ze všech hlasů (§ 22 odst. 7 zákona o myslivosti).'
      : 'Spolek může rozhodnout i mimo schůzi, když to připouštějí stanovy (§ 158 odst. 2 občanského zákoníku).' ?></p></header>
  <?php foreach ($polls as $p): $res = poll_results((int) $p['id']); $closed = poll_state($p) === 'closed'; ?>
  <section class="card">
    <h2 class="h3"><?= e($p['title']) ?></h2>
    <p><span class="status status-poll-<?= poll_state($p) ?>"><?= $closed ? 'Ukončeno' : 'Probíhá' ?></span> lhůta do <?= cz_date($p['closes_at']) ?></p>
    <?php foreach ($res['items'] as $it): ?>
    <p><strong><?= e($it['question']) ?></strong></p>
    <p>Pro <?= percent_cz($it['percent']['yes']) ?>, proti <?= percent_cz($it['percent']['no']) ?>, zdrželo se <?= percent_cz($it['percent']['abstain']) ?><?= $closed ? '. <strong>' . ($it['passed'] ? 'Přijato' : 'Nepřijato') . '</strong>' : '' ?>.</p>
    <?php if ($closed && !empty($it['silent'])): ?><p class="note">Ve lhůtě se nevyjádřilo: <?= cz_plural((int) $it['silent'], 'člen', 'členové', 'členů') ?>. Jejich hlasy jsou započtené jako souhlas.</p><?php endif ?>
    <details><summary>Hlasy po členech</summary>
    <table class="table"><thead><tr><th>Člen</th><?php if ($kind === 'honebni'): ?><th>Hlasy</th><?php endif ?><th>Vyjádření</th></tr></thead><tbody>
      <?php foreach ($res['units'] as $un): $v = $res['votes'][$it['id']][$un['id']]['choice'] ?? ''; ?><tr><td data-label="Člen"><?= e($un['owner_note']) ?></td><?php if ($kind === 'honebni'): ?><td data-label="Hlasy"><?= obor_votes((string) $un['share']) ?></td><?php endif ?>
        <td data-label="Vyjádření"><?= $v !== '' ? e(CHOICES[$v]) : ($closed && $kind === 'honebni' ? 'nevyjádřil se, souhlasí' : ($closed ? 'nehlasoval' : 'zatím nic')) ?></td></tr><?php endforeach ?>
    </tbody></table></details>
    <?php endforeach ?>
  </section>
  <?php endforeach ?>
</div>
