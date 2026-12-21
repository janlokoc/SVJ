<?php /* Žádost správcovské firmy o partnerský účet (/pro-spravce/ucet). Schvaluje provozovatel v konzoli → Partneři. */ ?>
<div class="wrap page narrow">
  <header class="page-head ds-pruh"><p class="lpx-eyebrow"><a href="<?= url('/pro-spravce') ?>">Pro správcovské firmy</a></p>
  <h1>Žádost o partnerský účet</h1></header>
  <?php if (!empty($done)): ?>
    <div class="card">
      <h2 class="h-small">Děkujeme, žádost máme</h2>
      <p>Údaje firmy zkontrolujeme a do jednoho pracovního dne pošleme na <strong><?= e($done) ?></strong> odkaz, kterým si nastavíte heslo do partnerského portálu. Portál je pro správcovské firmy zdarma.</p>
      <p class="actions"><?php if ($demo): ?><a class="btn" href="<?= e(platform_url('/partner/ukazka')) ?>">Mezitím si prohlédnout ukázku portálu</a><?php endif ?> <a class="btn btn-ghost" href="<?= url('/pro-spravce') ?>">Zpět na stránku Pro správcovské firmy</a></p>
    </div>
  <?php else: ?>
  <p class="muted">Partnerský portál je pro správcovské firmy a bytová družstva zdarma. Účet zakládáme ručně, abychom ověřili, že firma opravdu domy spravuje. Ozveme se do jednoho pracovního dne.</p>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <?php $aresUrl = url('/registrace/ares'); $aresFirm = true; require __DIR__ . '/_ares.php'; ?>
    <label>Název firmy <input type="text" name="company" data-ares-field="name" value="<?= e($in['company']) ?>" required maxlength="160" autocomplete="organization"></label>
    <label>IČO <small class="muted">(nepovinné, ověříme ho v rejstříku)</small> <input type="text" name="ico" data-ares-field="ico" value="<?= e($in['ico']) ?>" inputmode="numeric" pattern="\d{8}" maxlength="8"></label>
    <label>Kontaktní osoba <input type="text" name="contact" value="<?= e($in['contact']) ?>" required maxlength="120" autocomplete="name"></label>
    <label>E-mail <small class="muted">(na něj pošleme přístup do portálu)</small> <input type="email" name="email" value="<?= e($in['email']) ?>" required maxlength="190" autocomplete="email"></label>
    <label>Telefon <small class="muted">(nepovinné)</small> <input type="tel" name="phone" value="<?= e($in['phone']) ?>" maxlength="40" autocomplete="tel"></label>
    <label>Kolik domů spravujete? <small class="muted">(přibližně)</small> <input type="number" name="houses" value="<?= e((string) ($in['houses'] ?: '')) ?>" min="0" max="10000" inputmode="numeric"></label>
    <label>Poznámka <small class="muted">(nepovinné)</small> <textarea name="note" rows="3" maxlength="1000"><?= e($in['note']) ?></textarea></label>
    <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
    <p class="actions"><button class="btn btn-big" type="submit">Odeslat žádost</button></p>
    <p class="hint">Údaje použijeme jen k založení účtu a k tomu, abychom se Vám ozvali. <a href="<?= url('/ochrana-udaju') ?>">Ochrana osobních údajů</a></p>
  </form>
  <?php endif ?>
</div>
