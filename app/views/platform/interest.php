<?php uasort($stats, fn($a, $b) => [$b['visitors'], $b['views']] <=> [$a['visitors'], $a['views']]); $max = max(1, max(array_column($stats, 'visitors'))); ?>
<div class="wrap page">
  <?php $statsLead = 'Kolik lidí si otevřelo detail připravované funkce z ceníku na úvodní stránce nebo z Předplatného, kdo chce zprávu, až bude hotovo, a které placené funkce si domy zkoušejí. Unikátní návštěvník se počítá jednou za den; roboti se nepočítají.'; $statsDays = $days; $statsPath = '/zajem'; require __DIR__ . '/_stats_head.php'; ?>
  <ul class="stats-kpi">
    <li><strong><?= array_sum(array_column($stats, 'visitors')) ?></strong> unikátních zájemců o připravované funkce</li>
    <li><strong><?= count($rows) ?></strong> chce zprávu, až bude hotovo</li>
    <li><strong><?= array_sum(array_map(fn($r) => (int) $r['running'], $trials)) ?></strong> právě běžících zkoušek placených funkcí</li>
  </ul>
  <h2>Připravované funkce</h2>
  <div class="table-scroll">  <table class="table"><thead><tr><th>Funkce</th><th>Unikátní návštěvníci</th><th>Prokliky celkem</th><th>Společenství</th><th>Chtějí zprávu</th><th>Poslední proklik</th></tr></thead><tbody>
    <?php foreach ($stats as $key => $c): ?><tr><td data-label="Funkce"><strong><?= e(PLANNED_FEATURES[$key][0] ?? (PLAN_FEATURES[$key][1] ?? $key)) ?></strong><br><small class="muted"><?= e((PLANNED_FEATURES[$key][2] ?? 'spuštěno')) ?></small><progress class="bar" value="<?= $c['visitors'] ?>" max="<?= $max ?>" aria-hidden="true"></progress></td>
      <td data-label="Unikátní návštěvníci"><strong><?= $c['visitors'] ?></strong></td><td data-label="Prokliky celkem"><?= $c['views'] ?></td>
      <td data-label="Společenství"><?= $c['tenants'] ?></td><td data-label="Chtějí zprávu"><?= $c['notify'] ?></td>
      <td data-label="Poslední proklik"><?= $c['last'] !== '' ? cz_datetime($c['last']) : '<span class="muted">–</span>' ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <p class="hint">„Společenství“ = kolik webů má správce, který si detail otevřel z administrace – to jsou platící nebo zkoušející zákazníci, jejich zájem má největší váhu.</p>
  <h2>Zkoušení placených funkcí</h2>
  <?php if (!$trials): ?><p class="muted">Zatím si žádné společenství nezapnulo zkoušku placené funkce.</p><?php else: ?>
  <table class="table"><thead><tr><th>Funkce</th><th>Edice</th><th>Zkoušelo společenství</th><th>Z toho právě zkouší</th></tr></thead><tbody>
    <?php foreach ($trials as $r): ?><tr><td data-label="Funkce"><strong><?= e(PLAN_FEATURES[$r['feature']][1] ?? $r['feature']) ?></strong></td><td data-label="Edice"><?= e(EDITIONS[PLAN_FEATURES[$r['feature']][0] ?? 'standard']) ?></td>
      <td data-label="Zkoušelo společenství"><strong><?= (int) $r['n'] ?></strong></td><td data-label="Z toho právě zkouší"><?= (int) $r['running'] ?></td></tr><?php endforeach ?>
  </tbody></table><?php endif ?>
  <?php if ($tenantViews): ?><h2>Která společenství se dívala</h2>
  <table class="table"><thead><tr><th>Společenství</th><th>Funkce</th><th>Počet zobrazení</th><th>Naposledy</th></tr></thead><tbody>
    <?php foreach ($tenantViews as $r): ?><tr><td data-label="Společenství"><?= e($r['tenant_name'] ?? $r['tenant']) ?></td><td data-label="Funkce"><?= e(PLANNED_FEATURES[$r['feature']][0] ?? $r['feature']) ?></td>
      <td data-label="Počet zobrazení"><?= (int) $r['n'] ?></td><td data-label="Naposledy"><?= cz_datetime($r['last']) ?></td></tr><?php endforeach ?>
  </tbody></table><?php endif ?>
  <?php if ($rows): ?><h2>Chtějí zprávu, až bude hotovo</h2>
  <table class="table"><thead><tr><th>Kdy</th><th>Funkce</th><th>Kdo</th><th>Kontakt</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td data-label="Kdy"><?= cz_datetime($r['at']) ?></td><td data-label="Funkce"><?= e(PLANNED_FEATURES[$r['feature']][0] ?? $r['feature']) ?></td>
      <td data-label="Kdo"><?= $r['tenant'] !== '' ? e($r['tenant_name'] ?? $r['tenant']) : '<span class="muted">návštěvník</span>' ?></td><td data-label="Kontakt"><?= e($r['contact']) ?></td></tr><?php endforeach ?>
  </tbody></table><?php endif ?>
  <section id="napojeni">
  <h2>Požadavky na napojení na programy</h2>
  <p class="hint">Z formuláře „Chybí Vám napojení na Váš program?“ na stránkách Pro správce domů a Funkce.</p>
  <?php if (!($integ ?? [])): ?><p class="empty">Zatím žádné.</p><?php else: ?>
  <p><?php foreach ($integCount as $c): ?><span class="tag"><?= e(str_starts_with($c['k'], 'other:') ? substr($c['k'], 6) : (INTEGRATION_ASK[$c['k']] ?? $c['k'])) ?>: <?= (int) $c['n'] ?></span> <?php endforeach ?></p>
  <table class="table"><thead><tr><th>Kdy</th><th>Program</th><th>Co potřebují</th><th>Kontakt</th></tr></thead><tbody>
    <?php foreach ($integ as $r): ?><tr><td data-label="Kdy"><?= cz_datetime($r['at']) ?></td><td data-label="Program"><?= e($r['program'] === 'other' ? $r['other'] : (INTEGRATION_ASK[$r['program']] ?? $r['program'])) ?></td><td data-label="Co potřebují"><?= e($r['what']) ?></td><td data-label="Kontakt"><?= e($r['contact']) ?></td></tr><?php endforeach ?>
  </tbody></table><?php endif ?>
  </section>
</div>
