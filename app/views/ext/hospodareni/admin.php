<?php /* Hospodaření za rok – správa. $y, $rec, $r, $years, $open (nevyřešené kontroly), $assemblies, $readonly. */
$draft = $rec['status'] === 'draft';
$checks = $r['checks']; ?>
<div class="wrap page hosp">
  <header class="page-head row"><h1>Hospodaření za rok <?= $y ?></h1> <span class="no-print"><?= help_link('hospodareni-za-rok') ?></span>
    <span class="actions no-print"><a class="btn btn-ghost" href="<?= url('/admin/hospodareni/rozpocet?rok=' . ($y + 1)) ?>">Rozpočet na rok <?= $y + 1 ?></a><button class="btn btn-ghost" type="button" data-print>Vytisknout / uložit jako PDF</button></span></header>
  <p class="lead no-print">Zpráva o hospodaření za rok z údajů webu: bankovní účty, příjmy, výdaje, fond oprav a nedoplatky k 31. 12. Před uzavřením web zkontroluje, že čísla sedí. Uzavřenou zprávu zveřejníte vlastníkům a dáte ke schválení shromáždění.</p>
  <form class="no-print hosp-years" method="get" action="<?= url('/admin/hospodareni') ?>"><label>Rok <select name="rok" data-autosubmit>
    <?php foreach ($years as $yy): ?><option value="<?= $yy ?>"<?= $yy === $y ? ' selected' : '' ?>><?= $yy ?></option><?php endforeach ?></select></label>
    <noscript><button class="btn btn-small">Zobrazit</button></noscript>
    <span class="tag hosp-status hosp-<?= e($rec['status']) ?>"><?= e(HOSP_STATUS[$rec['status']]) ?></span>
    <?php if ($rec['status'] === 'approved'): ?><span class="muted">schváleno <?= e(cz_date($rec['approved_on'])) ?></span><?php elseif (!$draft): ?><span class="muted">uzavřel(a) <?= e($rec['closed_by']) ?> <?= e(cz_date(substr((string) $rec['closed_at'], 0, 10))) ?></span><?php endif ?>
  </form>

  <?php if ($draft): ?>
  <form method="post" action="<?= url('/admin/hospodareni') ?>" class="card no-print hosp-check" aria-labelledby="hosp-check-h"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
    <h2 id="hosp-check-h">Kontrola, že to sedí</h2>
    <?php if (!$checks): ?><p class="is-ok">Vše sedí: platby jsou spárované, faktury zaplacené a zůstatky známé.</p>
    <?php else: ?><p>Každý bod vyřešte (odkaz vede na místo, kde se to dělá), nebo ho vysvětlete poznámkou – vysvětlení bude ve zprávě vidět jen správcům a kontrolní komisi.</p>
    <ul class="hosp-checks">
      <?php foreach ($checks as $k => $c): $done = !isset($open[$k]); ?><li class="<?= $done ? 'is-ok' : 'is-warn' ?>">
        <p><span class="mark" aria-hidden="true"><?= $done ? '✓' : '!' ?></span> <?= e($c['text']) ?><?php if ($c['link'] !== ''): ?> <a href="<?= url($c['link']) ?>">Vyřešit</a><?php endif ?></p>
        <label>Vysvětlení <input type="text" name="note[<?= e($k) ?>]" maxlength="<?= HOSP_NOTE_MAX ?>" value="<?= e($rec['notes'][$k] ?? '') ?>"<?= $readonly ? ' disabled' : '' ?>></label></li><?php endforeach ?>
    </ul><?php endif ?>
    <label>Komentář výboru ke zprávě <small class="muted">(uvidí ho vlastníci, např. co se v roce udělalo a proč se změnily zálohy)</small>
      <textarea name="comment" rows="4" maxlength="<?= HOSP_COMMENT_MAX ?>"<?= $readonly ? ' disabled' : '' ?>><?= e($rec['comment']) ?></textarea></label>
    <?php if (!$readonly): ?><p class="actions"><button class="btn btn-ghost" name="do" value="notes">Uložit poznámky</button>
      <button class="btn" name="do" value="close" data-confirm="Uzavřít rok <?= $y ?>? Zpráva se zmrazí a pozdější změny dat ji už nezmění (do schválení ji jde znovu otevřít).">Uzavřít rok <?= $y ?></button>
      <?php if ($open): ?><small class="muted">Uzavřít půjde, až bude každý bod vyřešený nebo vysvětlený (zbývá <?= count($open) ?>).</small><?php endif ?></p><?php endif ?>
  </form>
  <?php else: ?>
  <section class="card no-print" aria-labelledby="hosp-next-h">
    <h2 id="hosp-next-h">Co dál</h2>
    <?php if ($rec['notes']): ?><details class="hosp-notes"><summary>Vysvětlení ke kontrole (<?= count($rec['notes']) ?>)</summary><ul><?php foreach ($rec['notes'] as $k => $n): ?><li><?= e($checks[$k]['text'] ?? $k) ?> – <em><?= e($n) ?></em></li><?php endforeach ?></ul></details><?php endif ?>
    <?php if (!$readonly): ?>
    <form method="post" action="<?= url('/admin/hospodareni') ?>" class="hosp-step"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
      <p><strong>1. Zveřejnit vlastníkům.</strong> Přihlášení vlastníci uvidí zprávu v části Hospodaření – jen součty, ne stav účtů jednotlivých bytů.</p>
      <?php if ($rec['published']): ?><p><a href="<?= url('/hospodareni/' . $y) ?>">Zveřejněná zpráva</a> · <button class="link-btn" name="do" value="unpublish">Zrušit zveřejnění</button></p>
      <?php else: ?><p><button class="btn btn-small" name="do" value="publish">Zveřejnit vlastníkům</button></p><?php endif ?>
    </form>
    <form method="post" action="<?= url('/admin/hospodareni') ?>" class="hosp-step"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
      <p><strong>2. Dát ke schválení shromáždění.</strong> Do programu přibydou body Zpráva o hospodaření<?= hosp_budget_has($y + 1) ? ', Rozpočet na rok ' . ($y + 1) : '' ?><?= (float) $r['fund']['monthly'] > 0 ? ' a Příspěvek do fondu oprav' : '' ?> s návrhem usnesení.</p>
      <?php if ($assemblies): ?><p><label>Shromáždění <select name="event"><?php foreach ($assemblies as $ev): ?><option value="<?= (int) $ev['id'] ?>"<?= (int) $ev['id'] === $rec['event_id'] ? ' selected' : '' ?>><?= e($ev['title']) ?> – <?= e(cz_date($ev['event_date'])) ?></option><?php endforeach ?></select></label>
        <button class="btn btn-small" name="do" value="assembly">Přidat do programu</button></p>
      <?php else: ?><p class="muted">Žádné shromáždění není naplánované. <a href="<?= url('/admin/shromazdeni') ?>">Naplánovat shromáždění</a></p><?php endif ?>
    </form>
    <?php if ($rec['status'] === 'closed'): ?>
    <form method="post" action="<?= url('/admin/hospodareni') ?>" class="hosp-step"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>"><input type="hidden" name="event" value="<?= (int) $rec['event_id'] ?>">
      <p><strong>3. Po shromáždění.</strong> Až shromáždění zprávu schválí, zapište datum – rok se uzamkne.</p>
      <p><label>Schváleno dne <input type="date" name="date" required></label> <button class="btn btn-small" name="do" value="approve">Zapsat schválení</button>
        · <button class="link-btn" name="do" value="reopen" data-confirm="Znovu otevřít rok <?= $y ?>? Zpráva se přepočítá z aktuálních dat a zruší se její zveřejnění.">Znovu otevřít rok</button></p>
    </form>
    <?php endif ?>
    <?php endif ?>
  </section>
  <?php endif ?>

  <?php if (hosp_bank_ok() && hosp_accounts_ok()): $bankPublic = setting('hosp_bank_public') === '1'; ?>
  <section class="card no-print" id="ucty-vlastnikum" aria-labelledby="hosp-bankpub-h">
    <h2 id="hosp-bankpub-h">Pohyby na účtech pro vlastníky</h2>
    <p>Přihlášení vlastníci mohou vidět pohyby na účtech domu po měsících: datum, částku a druh pohybu. U příjmu jen „Platba vlastníka“ nebo „Ostatní příjem“ – bez plátce, protiúčtu, variabilního symbolu a zprávy. U výdaje dodavatele a kategorii z faktury, se kterou je platba spárovaná; jinak jen „Výdaj bez přiřazené faktury“.</p>
    <form method="post" action="<?= url('/admin/hospodareni') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
      <?php if ($bankPublic): ?><p><span class="status status-ok">Zapnuto</span> <a href="<?= url('/hospodareni/ucty') ?>">Jak to vidí vlastník</a> · <button class="link-btn" name="do" value="bank_private">Vypnout</button></p>
      <?php else: ?><p><span class="status">Vypnuto</span> <button class="btn btn-small" name="do" value="bank_public">Zapnout pro vlastníky</button></p><?php endif ?>
    </form>
  </section>
  <?php endif ?>

  <?php $showUnits = true; require __DIR__ . '/_report.php'; ?>
  <?php if ($cmp = hosp_compare($y, array_values(array_unique(array_merge(hosp_published_years(), [$y]))))): $compare = $cmp; require __DIR__ . '/_compare.php'; endif ?>
</div>
