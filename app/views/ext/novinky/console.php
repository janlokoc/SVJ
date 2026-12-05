<?php /* Konzole: servisní okno a novinky. $w (uložené okno), $active (zobrazuje se teď?), $rows (change log vč. zkušebních), $live (probíhá online shromáždění). */
$dt = fn(string $v) => $v !== '' ? str_replace(' ', 'T', $v) : ''; ?>
<div class="wrap page">
  <header class="page-head"><h1>Provoz a novinky</h1>
    <p class="lead">Verze služby <strong><?= e(app_version()) ?></strong>. Cílová dostupnost 99,5 % měsíčně. Běžné úpravy se nasazují bez výpadku; větší změny jen v servisním okně (úterý nebo čtvrtek 21–23 h), ohlášeném nejméně 24 hodin předem.</p></header>
  <section class="card">
    <h2>Probíhající online shromáždění</h2>
    <p><?= $live ? '<strong>Ano</strong> – v některém domě je teď někdo připojený k online shromáždění. Nasazení do produkce počká, až skončí.' : 'Ne – nasazení do produkce může proběhnout.' ?></p>
  </section>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <h2>Servisní okno</h2>
    <?php if ($active): ?><p class="callout">Pruh se servisním oknem se teď ukazuje na všech webech.</p><?php endif ?>
    <div class="form-row">
      <label>Začátek <input type="datetime-local" name="maint_from" value="<?= e($dt($w['from'])) ?>"></label>
      <label>Konec <input type="datetime-local" name="maint_to" value="<?= e($dt($w['to'])) ?>"></label>
    </div>
    <label>Poznámka pro uživatele <small class="muted">(nepovinné)</small> <input type="text" name="maint_note" maxlength="200" value="<?= e($w['note']) ?>" placeholder="Např. nasazujeme novou verzi vyúčtování."></label>
    <div class="actions"><button class="btn" type="submit" name="action" value="save">Ohlásit servisní okno</button><?php if ($w['from'] !== ''): ?><button class="btn btn-ghost" type="submit" name="action" value="clear">Zrušit</button><?php endif ?></div>
    <p class="hint">Pruh „Servisní okno …“ se ukáže na webu služby, ve všech webech domů a v partnerském portálu 24 hodin před začátkem a zmizí po konci. Záznam o změnách patří do Novinek (soubor app/changelog_data.php, zapisuje se s každým nasazením do produkce).</p>
  </form>
  <section class="card">
    <h2>Novinky</h2>
    <ul><?php foreach (array_slice($rows, 0, 8) as $r): ?><li><strong><?= e($r['version']) ?></strong> <?= e($r['title']) ?><?= !empty($r['pending']) ? ' <span class="tag">čeká na produkci</span>' : '' ?></li><?php endforeach ?></ul>
    <p><a href="<?= e(platform_url('/novinky')) ?>">Veřejná stránka Novinky</a></p>
  </section>
  <section class="card" id="pomale">
    <h2>Pomalé požadavky</h2>
    <p class="hint">Požadavky delší než <?= (int) SLOW_LOG_SECONDS ?> s, nejnovější první. „po:“ je práce po vyřízení stránky (fronta e-mailů, překlad, naplánované odeslání, denní úlohy) – na tomto hostingu na ni návštěvník čeká. Bez osobních údajů.</p>
    <?php if ($slow = slow_log_tail(30)): ?><div class="table-wrap"><table class="table">
      <thead><tr><th>Kdy</th><th>Trvalo</th><th>Web</th><th>Co</th><th>Kde se čekalo</th></tr></thead>
      <tbody><?php foreach ($slow as $r): ?><tr><td><?= e($r[0]) ?></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td><td><?= e($r[3] . ' ' . $r[4]) ?></td><td><?= e($r[5]) ?></td></tr><?php endforeach ?></tbody>
    </table></div>
    <?php else: ?><p class="muted">Zatím žádný pomalý požadavek.</p><?php endif ?>
  </section>
</div>
