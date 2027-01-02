<?php /* Skutečný web oboru: nastavení, data a zrušení webu. $kind, $o, $s, $t, $errors */ ?>
<div class="wrap page narrow">
  <h1>Nastavení webu</h1>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <form method="post" class="card form"><?= csrf_field() ?>
    <label>Název <input type="text" name="name" value="<?= e($s['name']) ?>" required minlength="3" maxlength="120"></label>
    <label>Sídlo <input type="text" name="address" value="<?= e($s['address']) ?>" maxlength="200"></label>
    <div class="form-row"><label>IČO <input type="text" name="ico" value="<?= e($s['ico']) ?>" inputmode="numeric" maxlength="10"></label>
      <label>Číslo účtu <input type="text" name="account" value="<?= e($s['account']) ?>" maxlength="40" placeholder="19-2000145399/0800"></label></div>
    <label>Úvodní věta na webu <textarea name="intro" rows="3" maxlength="600"><?= e($s['intro']) ?></textarea></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit nastavení</button></div>
  </form>
  <section class="card"><h2 class="h3">Kolik to stojí</h2><p>Web je zdarma a nic se samo neobjedná. Jediné, za co se platí, je umělá inteligence, a to jen když ji sami použijete.<?php if (credit_shown()): ?> Platí se z kreditu, který si předem dobijete. <?= ai_configured() ? 'Orientační cena jednoho použití' . bez_dph() . ': ' . e(ai_price_examples()) . '. ' : '' ?><a href="<?= url('/admin/kredit') ?>">Kredit služeb</a><?php endif ?></p><?php if (obor_gift()): ?><p>Dobrovolný příspěvek na provoz v jakékoli výši je vítaný. <a href="<?= e(platform_url($o['path'])) ?>#prispevek">Jak přispět</a></p><?php endif ?></section>
  <?php if (ai_configured()): ?><section class="card" id="ai"><h2 class="h3">Umělá inteligence</h2>
    <p>Přepíše seznam členů z papíru, <?= $kind === 'zahradky' ? 'stavy měřidel z fotek, ' : '' ?>připraví zápis ze schůze a shrne dopis nebo smlouvu. Vždy jen navrhne, uložíte to Vy. Podklady zpracuje Claude od firmy Anthropic.</p>
    <form method="post" action="<?= url('/admin/nastaveni/ai') ?>"><?= csrf_field() ?><input type="hidden" name="on" value="<?= setting_on('obor_ai', true) ? '0' : '1' ?>"><button class="btn btn-ghost" type="submit"><?= setting_on('obor_ai', true) ? 'Vypnout AI na tomto webu' : 'Zapnout AI na tomto webu' ?></button></form></section><?php endif ?>
  <section class="card form"><h2 class="h3">Stáhnout všechna data</h2><p>Seznam členů, dokumenty, aktuality i výsledky rozhodnutí v jednom souboru ZIP.</p>
    <form method="post" action="<?= url('/admin/data-domu/export') ?>"><?= csrf_field() ?><label>Vaše heslo <input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn btn-ghost" type="submit">Stáhnout</button></form></section>
  <section class="card form" id="zrusit"><h2 class="h3">Zrušit web</h2>
    <?php if (($t['delete_at'] ?? '') !== ''): ?><p>Web bude smazán <strong><?= cz_date($t['delete_at']) ?></strong>.</p>
    <form method="post" action="<?= url('/admin/predplatne/zrusit-web') ?>"><?= csrf_field() ?><button class="btn" type="submit" name="action" value="cancel">Nechat web běžet</button></form>
    <?php else: ?><details><summary>Chci web i s daty smazat</summary>
    <form method="post" action="<?= url('/admin/predplatne/zrusit-web') ?>"><?= csrf_field() ?>
      <p>Smaže se po týdnu, do té doby si to můžete rozmyslet.</p>
      <label>Opište adresu webu: <?= e(TENANT) ?> <input type="text" name="confirm" required autocomplete="off"></label>
      <label>Vaše heslo <input type="password" name="password" required autocomplete="current-password"></label>
      <label class="check"><input type="checkbox" name="understand" required> <span>Rozumím, že se smažou všechna data</span></label>
      <button class="btn btn-ghost btn-danger" type="submit">Smazat web</button></form></details><?php endif ?></section>
</div>
