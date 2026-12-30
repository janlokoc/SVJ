<?php /** Kontrola zálohy hostingu. @var ?array $r */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Kontrola záloh</h1></header>
  <p class="lead">Hosting každou noc zálohuje web i data domů. Tady ověříte, že se ze zálohy dá obnovit všechno. Živá data se nemění.</p>
  <?php if ($r && !$r['found']): ?><p class="flash flash-error">Připojenou zálohu web nenašel. Připojte ji podle postupu níže a zkuste to znovu.</p>
  <?php elseif ($r): ?>
  <p class="flash <?= zalohy_ok($r) ? 'flash-ok' : 'flash-error' ?>"><?= zalohy_ok($r) ? 'Záloha je v pořádku, web v ní našel a otevřel všechno.' : 'Záloha není úplná, nebo ji web neověřil celou.' ?></p>
  <table class="table"><tbody>
    <tr><th>Nejnovější soubor v záloze</th><td><?= cz_datetime(date('Y-m-d H:i:s', (int) $r['from'])) ?></td></tr>
    <tr><th>Databáze v pořádku</th><td><?= (int) $r['db_ok'] ?> z <?= (int) $r['db'] ?><?= $r['db_left'] ? ', nestihlo se ' . (int) $r['db_left'] : '' ?></td></tr>
    <tr><th>Nalezené soubory</th><td><?= (int) $r['files'] ?></td></tr>
    <tr><th>Chybějící soubory</th><td><?= (int) $r['missing'] ?></td></tr>
    <tr><th>Soubory s jinou velikostí</th><td><?= (int) $r['differ'] ?></td></tr>
    <tr><th>Nastavení webu (config.php)</th><td><?= $r['config'] ? 'je v záloze' : 'chybí' ?></td></tr>
  </tbody></table>
  <?php if ($r['mysql']): ?><p class="hint">Databáze domů jsou v MySQL a v souborech webu nejsou. Tuto část záloh kontrola neověří.</p><?php endif ?>
  <?php endif ?>
  <?php if ($r): ?><p class="hint">Poslední kontrola <?= cz_datetime(date('Y-m-d H:i:s', (int) $r['at'])) ?>.</p><?php endif ?>
  <section class="card">
    <h2>Jak na to</h2>
    <ol>
      <li>V klientské sekci hostingu otevřete Domény a hosting, u domény záložku Zálohy.</li>
      <li>Vyberte typ WWW prezentace a poslední zálohu a připojte ji. Zůstane připojená hodinu.</li>
      <li>Vraťte se sem a klikněte na Zkontrolovat.</li>
    </ol>
    <form method="post" action="<?= url('/zalohy') ?>"><?= csrf_field() ?><button class="btn" type="submit">Zkontrolovat</button></form>
  </section>
</div>
