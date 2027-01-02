<?php /* Konzole: servisní okno a novinky. $w (uložené okno), $active (zobrazuje se teď?), $rows (change log vč. zkušebních), $live (probíhá online shromáždění). */
$dt = fn(string $v) => $v !== '' ? str_replace(' ', 'T', $v) : ''; ?>
<div class="wrap page">
  <header class="page-head"><h1>Servisní okno a verze</h1>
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
    <div class="actions"><button class="btn" type="submit" name="action" value="save">Ohlásit servisní okno</button><?php if ($w['from'] !== ''): ?><button class="btn btn-ghost" type="submit" name="action" value="clear">Zrušit servisní okno</button><?php endif ?></div>
    <p class="hint">Pruh „Servisní okno …“ se ukáže na webu služby, ve všech webech domů a v partnerském portálu 24 hodin před začátkem a zmizí po konci. Záznam o změnách patří do Novinek (soubor app/changelog_data.php, zapisuje se s každým nasazením do produkce).</p>
  </form>
  <?php $host = function_exists('hosting_current') ? hosting_current() : null; $hostErr = function_exists('hosting_data') ? pset('hosting_error') : ''; ?>
  <section class="card" id="hosting">
    <h2>Odstávky a výpadky hostingu</h2>
    <p>Web si přibližně každou hodinu čte <a href="<?= e(hosting_config()['url']) ?>" rel="noopener noreferrer" target="_blank">stránku hostingu Odstávky a výpadky</a> a vybírá záznamy pro náš server <strong><?= e(hosting_config()['server']) ?></strong>. O každém novém Vám pošle e-mail na kontaktní adresu služby. Odstávku našeho serveru ukáže pruhem na všech webech a na stránce Stav služby hned vedle servisního okna.</p>
    <?php if ($hostPlan = hosting_planned()): ?><p class="callout"><strong>Ohlášená odstávka serveru <?= e($hostPlan['when']['label']) ?>.</strong> Na webech to návštěvníkům říká pruh, nic dělat nemusíte.</p><?php endif ?>
    <?php if ($hostErr !== ''): ?><p class="callout"><?= e($hostErr) ?></p><?php endif ?>
    <?php if ($host && $host['items']): ?>
    <ul><?php foreach (array_slice($host['items'], 0, 8) as $it): ?><li><strong><?= e(cz_date((string) $it['date'])) ?></strong> – <a href="<?= e(hosting_item_url($it)) ?>" rel="noopener noreferrer" target="_blank"><?= e((string) $it['title']) ?></a> <span class="tag"><?= e(hosting_label($it)) ?></span><br><small class="muted"><?= e((string) $it['text']) ?></small></li><?php endforeach ?></ul>
    <?php elseif ($host): ?><p>Za posledních <?= HOSTING_KEEP_DAYS ?> dní hosting neohlásil nic, co by se týkalo našeho serveru.</p>
    <?php else: ?><p class="muted">Stránka hostingu se zatím nečetla.</p><?php endif ?>
    <?php if ($host): ?><p class="hint">Načteno <?= e(cz_date(date('Y-m-d', $host['at']))) ?> v <?= date('G:i', $host['at']) ?>. Hosting ohlašuje odstávky obvykle až v den konání a bez přesného času, proto je nejde ohlásit 24 hodin předem. Nezávislé měření dostupnosti (UptimeRobot) umí plánovaná okna vynechat jen v placeném tarifu; v bezplatném se odstávka započítá jako výpadek.</p><?php endif ?>
  </section>
  <section class="card">
    <h2>Novinky</h2>
    <ul><?php foreach (array_slice($rows, 0, 8) as $r): ?><li><strong><?= e($r['version']) ?></strong> <?= e($r['title']) ?><?= !empty($r['pending']) ? ' <span class="tag">čeká na produkci</span>' : '' ?></li><?php endforeach ?></ul>
    <p><a href="<?= e(platform_url('/novinky')) ?>">Veřejná stránka Novinky</a></p>
  </section>
</div>
