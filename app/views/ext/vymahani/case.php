<?php /* Vymáhání dluhu jednotky (návrh #50). $c (vym_case), $error, $today */
$ro = is_audit(); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/platby/kniha') ?>">← Kniha pohledávek</a></p>
  <header class="page-head"><h1>Vymáhání dluhu – <?= e(unit_name($c['unit'])) ?></h1>
    <p class="lead">Postup krok za krokem: upomínka, písemná výzva před podáním návrhu soudu a záznam o dalších krocích. Web připraví podklady a hlídá promlčení; právní zastoupení nenahrazuje.</p></header>

  <section class="card">
    <h2>Stav</h2>
    <div class="dash-tiles">
      <div class="dash-tile"><span class="dash-num"><?= $c['debt'] > 0 ? e(account_money($c['debt'])) : '–' ?></span><span class="dash-label">nedoplatek podle Plateb na jednotku</span></div>
      <div class="dash-tile"><span class="dash-num"><?= $c['oldest_due'] !== '' ? e(cz_date($c['oldest_due'])) : '–' ?></span><span class="dash-label">nejstarší neuhrazená splatnost (účetnictví)</span></div>
      <div class="dash-tile"><span class="dash-num<?= !$c['stopped'] && $c['prescribes'] !== '' && $c['prescribes'] < $today ? ' is-debt' : '' ?>"><?= $c['stopped'] ? 'neběží' : ($c['prescribes'] !== '' ? e(cz_date($c['prescribes'])) : '–') ?></span><span class="dash-label">promlčení nejstarší platby</span></div>
    </div>
    <?php if ($c['next'] !== ''): ?><p class="callout"><strong>Další krok:</strong> <?= e($c['next']) ?></p><?php endif ?>
    <p class="actions">
      <a class="btn" href="<?= url('/admin/platby/vymahani/' . (int) $c['unit']['id'] . '/vyzva') ?>">Připravit výzvu před podáním návrhu</a>
      <a class="btn btn-ghost" href="<?= url('/admin/platby/vymahani/' . (int) $c['unit']['id'] . '/podklady') ?>">Podklady pro platební rozkaz</a>
      <a class="btn btn-ghost" href="<?= url('/platby/kniha/' . (int) $c['unit']['id']) ?>">Pohledávky a platby jednotky</a>
      <a class="btn btn-ghost" href="<?= url('/admin/platby#upominky') ?>">Upomínky</a>
    </p>
  </section>

  <section class="card">
    <h2>Průběh</h2>
    <ul class="vym-timeline">
      <?php foreach ($c['events'] as $ev): ?>
        <li><strong><?= e(cz_date($ev['at'])) ?></strong> – <?= e(VYM_KINDS[$ev['kind']] ?? $ev['kind']) ?><?= $ev['note'] !== '' ? '<br><span class="muted">' . nl2br(e($ev['note'])) . '</span>' : '' ?>
          <?php if (!$ro): ?><form method="post" class="inline-form" data-confirm="Smazat tento záznam?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-small btn-ghost" type="submit">Smazat záznam</button></form><?php endif ?></li>
      <?php endforeach ?>
      <?php if ($c['reminded_at'] !== ''): ?><li><strong><?= e(cz_date($c['reminded_at'])) ?></strong> – Poslední upomínka e-mailem (z Plateb na jednotku)</li><?php endif ?>
      <?php if (!$c['events'] && $c['reminded_at'] === ''): ?><li class="muted">Zatím žádný krok.</li><?php endif ?>
    </ul>
    <?php if (!$ro): ?>
    <form method="post" class="form" id="krok"><?= csrf_field() ?>
      <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
      <h3>Zapsat krok</h3>
      <div class="form-row">
        <label>Co se stalo <select name="kind"><?php foreach (VYM_KINDS as $k => $t): ?><option value="<?= $k ?>"><?= e($t) ?></option><?php endforeach ?></select></label>
        <label>Dne <input type="date" name="at" required value="<?= e($today) ?>"></label>
      </div>
      <label>Poznámka <textarea name="note" rows="3" maxlength="2000" placeholder="Např. č. j. soudu, advokát, výše splátek"></textarea></label>
      <div class="actions"><button class="btn" type="submit">Zapsat krok</button></div>
    </form>
    <?php endif ?>
  </section>

  <section class="card">
    <h2>Co platí</h2>
    <ul>
      <li>Promlčecí lhůta je tři roky (§ 629 odst. 1 občanského zákoníku). U pravidelných plateb běží u každé zvlášť ode dne její splatnosti (§ 623) – jako první se tedy promlčuje nejstarší neuhrazená záloha.</li>
      <li>Když společenství uplatní dluh u soudu a v řízení řádně pokračuje, promlčecí lhůta neběží (§ 648).</li>
      <li>Výzvu k plnění je třeba poslat nejméně 7 dnů před podáním návrhu na adresu pro doručování, případně na poslední známou adresu; jinak soud zpravidla nepřizná náhradu nákladů řízení (§ 142a odst. 1 občanského soudního řádu). Pošlete ji doporučeně a doklad o odeslání si uschovejte.</li>
      <li>U dluhu v penězích může soud vydat platební rozkaz bez jednání (§ 172 občanského soudního řádu).</li>
      <li>Soud žalobu neodmítne jako předčasnou jen proto, že o ní nerozhodlo shromáždění. Podá-li ji ten, kdo smí za společenství jednat, je chybějící rozhodnutí vnitřní věcí domu (Nejvyšší soud, 26 Cdo 2139/2026; šlo o kamery, odůvodnění je obecné). Stanovy přesto zkontrolujte: kdo je poruší, může se zodpovídat uvnitř společenství. Pro návrh na <strong>nucený prodej jednotky</strong> to neplatí, tam musí souhlasit většina všech vlastníků (§ 1184 odst. 3 občanského zákoníku).</li>
    </ul>
    <p class="hint">Nejde o právní radu. Promlčení dílčích částek, úroky z prodlení a postup u soudu proberte s advokátem. Znění zákonů ověřeno 18. 12. 2026, rozhodnutí soudu 28. 12. 2026. Web promlčení počítá z nejstarší neuhrazené splatnosti v nahraném účetnictví a upozorní na něj v Co je potřeba půl roku předem.</p>
  </section>
</div>
