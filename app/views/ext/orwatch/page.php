<?php /* Zápis v rejstříku. $rec, $cmp, $ico */ $orgName = ['vybor' => 'Výbor (statutární orgán)', 'kk' => 'Kontrolní komise']; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Zápis v rejstříku</h1>
    <p class="lead">Co je o společenství zapsáno ve veřejném rejstříku a zda to odpovídá výboru na webu. Při změně zápisu web pošle správcům webu e-mail.</p></header>
  <?php if ($ico === ''): ?>
    <div class="card"><p>Nejdřív vyplňte IČO společenství v <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a>.</p></div>
  <?php elseif (!$rec): ?>
    <div class="card"><p>Zápis pro IČO <?= e($ico) ?> zatím nemáme. Web prochází otevřená data justice.cz postupně po krajských soudech – údaje se objeví nejpozději do týdne.</p></div>
  <?php else: $d = $rec['data']; ?>
    <section class="card">
      <h2><?= e($d['name'] ?? '') ?></h2>
      <p class="muted">IČO <?= e($ico) ?><?= ($d['seat'] ?? '') !== '' ? ' · sídlo ' . e($d['seat']) : '' ?> · <?= e(ORW_COURTS[$rec['court']] ?? $rec['court']) ?></p>
      <p class="muted">Zkontrolováno <?= cz_date($rec['checked_at']) ?><?= $rec['changed_at'] !== '' ? ' · poslední zjištěná změna ' . cz_date($rec['changed_at']) : '' ?></p>
      <?php foreach ($orgName as $o => $label): $ms = array_filter($d['members'] ?? [], fn($m) => $m['organ'] === $o); if (!$ms && $o === 'kk') continue; ?>
        <h3><?= e($label) ?></h3>
        <ul><?php foreach ($ms as $m): ?><li><?= e($m['name']) ?> – <?= e($m['role']) ?><?= $m['since'] !== '' ? ' <small class="muted">od ' . cz_date($m['since']) . '</small>' : '' ?></li><?php endforeach ?></ul>
      <?php endforeach ?>
    </section>
    <?php $diff = array_filter($cmp, fn($c) => $c['only_register'] || $c['only_web']); ?>
    <section class="card">
      <h2>Srovnání s webem</h2>
      <?php if (!$diff): ?><p><span class="status status-done">odpovídá</span> Členové výboru<?= isset($cmp['kk']) ? ' a kontrolní komise' : '' ?> na webu odpovídají zápisu.</p>
      <?php else: foreach ($diff as $o => $c): ?>
        <h3><?= e($orgName[$o]) ?></h3>
        <?php if ($c['only_register']): ?><p><span class="status status-in_progress">jen v rejstříku</span> <?= e(implode(', ', $c['only_register'])) ?> – na webu nemá funkci. Pokud už ve funkci není, je potřeba podat návrh na výmaz.</p><?php endif ?>
        <?php if ($c['only_web']): ?><p><span class="status status-in_progress">jen na webu</span> <?= e(implode(', ', $c['only_web'])) ?> – v rejstříku není zapsán(a). Novou volbu je potřeba zapsat do rejstříku.</p><?php endif ?>
      <?php endforeach ?>
        <p class="hint">Funkce na webu nastavíte v <a href="<?= url('/admin/uzivatele') ?>">Uživatelé</a>. Postup po volbě výboru: <a href="<?= url('/admin/predani') ?>">Předání agendy výboru</a>.</p>
      <?php endif ?>
    </section>
  <?php endif ?>
  <?php if ($ico !== ''): ?>
  <section class="card">
    <h2>Sbírka listin</h2>
    <p>Do sbírky listin se zakládá mimo jiné účetní závěrka a po změně stanov jejich úplné znění. Otevřená data justice.cz sbírku listin neobsahují, proto ji web hlídat neumí – zkontrolujte ji prosím sami.</p>
    <p><a class="btn btn-ghost" href="https://or.justice.cz/ias/ui/rejstrik-$firma?ico=<?= e($ico) ?>" rel="noopener" target="_blank">Otevřít zápis na justice.cz</a></p>
  </section>
  <?php endif ?>
  <p class="hint">Zdroj: otevřená data veřejného rejstříku (dataor.justice.cz). Web ukládá jen jména, funkce a data zápisu – bez dat narození a adres. Jak často justice.cz otevřená data obnovuje, neověřujeme; rozhodující je výpis na justice.cz.</p>
</div>
