<?php /** Kontrola zálohy hostingu. @var ?array $r @var bool $auto @var ?array $copy @var bool $copyOn @var string $copyFrom @var bool $copySet @var string $copyProblem */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Kontrola záloh</h1></header>
  <p class="lead">Hosting každou noc zálohuje web i data domů. Tady ověříte, že se ze zálohy dá obnovit všechno. Živá data se nemění.</p>
  <?php if ($r && !$r['found'] && !empty($r['blocked'])): ?><p class="flash flash-error">Web nesmí číst složku, kam hosting zálohu připojuje. Povolte mu ji podle kroku 3 níže a klikněte na Zkontrolovat znovu.</p>
  <?php elseif ($r && !$r['found']): ?><p class="flash flash-error">Připojenou zálohu web nenašel. Připojte ji podle postupu níže a zkuste to znovu.</p>
  <?php elseif ($r): ?>
  <?php if (!empty($r['todo'])): ?><form method="post" action="<?= url('/zalohy') ?>" class="callout"<?= $auto ? ' data-autoread="Kontrola databází, zbývá: ' . count($r['todo']) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="co" value="dal">
    <p><strong>Ověřeno <?= (int) $r['db'] - count($r['todo']) ?> z <?= (int) $r['db'] ?> databází.</strong> Kontrola jde po částech a stránka pokračuje sama.</p>
    <button class="btn" type="submit">Pokračovat v kontrole</button></form>
  <?php elseif (zalohy_files_ok($r) && $r['mysql']): ?><p class="flash flash-info">Soubory jsou v záloze všechny. Databáze domů hosting zálohuje zvlášť a ty ověřené nejsou.</p>
  <?php else: ?><p class="flash <?= zalohy_ok($r) ? 'flash-ok' : 'flash-error' ?>"><?= zalohy_ok($r) ? 'Záloha je v pořádku, web v ní našel a otevřel všechno.' : 'Záloha není úplná, nebo ji web neověřil celou.' ?></p><?php endif ?>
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
      <li>Ve Webserver → Nastavení PHP u domény webu posuňte omezení open_basedir o úroveň výš. Web jinak složku se zálohou nevidí.</li>
      <li>Vraťte se sem a klikněte na Zkontrolovat.</li>
      <li>Až uvidíte konečný výsledek, vraťte nastavení open_basedir zpět, ať web čte zase jen svou složku.</li>
    </ol>
    <form method="post" action="<?= url('/zalohy') ?>"><?= csrf_field() ?><button class="btn" type="submit">Zkontrolovat</button></form>
  </section>
  <section class="card" id="kopie">
    <h2>Druhá kopie mimo hosting</h2>
    <?php if (!$copySet): ?><p>Úložiště ještě není nastavené. <a href="<?= url('/zarizeni') ?>#zalohy-r2">Postup</a></p>
    <?php elseif ($copyProblem !== ''): ?><p class="st-problem"><?= e($copyProblem) ?></p>
    <?php elseif (!$copyOn): ?><p><?= $copyFrom === '' ? 'Úložiště je nastavené. Kopie se začnou ukládat 30 dní po oznámení domům, nebo hned, když dům souhlasí předem. <a href="' . e(url('/nastaveni/smlouva-ai')) . '">Změna smlouvy</a>' : 'Úložiště je nastavené. Kopie se začnou ukládat ' . e(cz_date($copyFrom)) . ', do té doby běží lhůta z oznámení domům.' ?></p>
    <?php elseif (!$copy): ?><p>První kopie vznikne nejbližší noc.</p><?php endif ?>
    <?php if ($copy): ?><p>Poslední kopie <?= cz_datetime(date('Y-m-d H:i:s', (int) $copy['at'])) ?>, <?= misto_size((int) $copy['bytes']) ?>. V úložišti jich je <?= (int) $copy['count'] ?>, celkem <?= misto_size((int) $copy['total']) ?> z 10 GB zdarma.<?= $copy['excluded'] ? ' Bez domů, kterým změna smlouvy ještě neplatí: ' . (int) $copy['excluded'] . '.' : '' ?></p><?php endif ?>
    <?php if ($copySet): ?><form method="post" action="<?= url('/zalohy') ?>"><?= csrf_field() ?><input type="hidden" name="co" value="uloziste"><button class="btn btn-ghost" type="submit">Vyzkoušet úložiště</button></form><?php endif ?>
  </section>
</div>
