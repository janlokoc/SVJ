<?php /* Oddíl na /bezpecnost: datum a výsledek posledního denního skenu (sken_public()). Bez čerstvého výsledku se neukáže. */
if ($sken = platform_enabled() ? sken_public() : null): $p = $sken['parts'];
$num = fn(int $n) => number_format($n, 0, ',', "\u{a0}"); ?>
<section class="lpx-section" id="sken">
  <div class="wrap">
    <h2>Denní sken zranitelností</h2>
    <p>Každou noc automaticky hledáme známé zranitelnosti a chyby v zabezpečení.</p>
    <p><strong>Poslední sken <?= cz_date(date('Y-m-d', $sken['at'])) ?> v <?= date('G:i', $sken['at']) ?>: <?= $sken['clean'] ? 'bez otevřeného nálezu.' : 'našel něco, co prověřujeme.' ?></strong><?= $sken['clean'] ? '' : ' Podrobnosti do opravy nezveřejňujeme.' ?></p>
    <ul class="mgr-flow">
      <li><strong>Program webu:</strong> <?= $num($p['kod']) ?> souborů kódu.</li>
      <li><strong>Knihovny:</strong> <?= $num($p['knihovny']) ?> knihoven porovnaných s databázemi známých zranitelností.</li>
      <li><strong>Nastavení webu:</strong> <?= $num($p['web']) ?> kontrol šifrování, ochranných hlaviček a nedostupnosti vnitřních souborů.</li>
    </ul>
    <p class="muted">Sken je automatický. Není to penetrační test ani nezávislý audit.</p>
  </div>
</section>
<?php endif ?>
