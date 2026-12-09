<?php /* Kalkulačka úspory (app/ext/uspora_lib.php): počítá server i prohlížeč (data-savings v app.js) ze stejného modelu. */
if (function_exists('savings_totals')):
    $sv = savings_totals(24); $model = ['m' => array_map(fn($m) => [$m[2], $m[3], $m[4]], array_values(SAVINGS_MODEL)), 'print' => SAVINGS_PRINT_PER_UNIT];
    $cols = ['paper' => 'Papír a e-maily', 'web' => 'S webem', 'ai' => 'S webem a AI asistentem']; ?>
<section class="lpx-section" id="uspora">
  <div class="wrap">
    <h2>Kolik času a peněz ušetříte</h2>
    <p class="lpx-sub">Odhad pro běžnou agendu domu za rok: hodiny práce výboru a kolik stojí – podle ceny hodiny, kterou zadáte (u papíru včetně tisku a obálek).</p>
    <div class="card savings" data-savings="<?= e(json_encode($model)) ?>">
      <div class="form-row">
        <label>Počet bytů <input type="number" value="24" min="2" max="500" inputmode="numeric" data-savings-units></label>
        <label>Hodina práce výboru (Kč) <input type="number" value="<?= SAVINGS_RATE ?>" min="0" max="5000" step="50" inputmode="numeric" data-savings-rate></label>
      </div>
      <div class="savings-cols" aria-live="polite">
        <?php foreach ($cols as $k => $label): ?>
        <div class="savings-col savings-<?= $k ?>"><h3><?= e($label) ?></h3>
          <p class="savings-h"><strong data-savings-h="<?= $k ?>"><?= $sv[$k][0] ?></strong> h ročně</p>
          <p class="savings-kc">≈ <span data-savings-kc="<?= $k ?>"><?= money_czk($sv[$k][1]) ?></span><?= $k === 'paper' ? ' včetně tisku' : '' ?></p></div>
        <?php endforeach ?>
      </div>
      <p class="savings-diff">S webem a AI asistentem ušetříte oproti papíru asi <strong data-savings-diff><?= $sv['paper'][0] - $sv['ai'][0] ?></strong> hodin a <strong data-savings-diff-kc><?= money_czk($sv['paper'][1] - $sv['ai'][1]) ?></strong> ročně.</p>
      <details><summary>Z čeho odhad vychází</summary>
        <ul><?php foreach (SAVINGS_MODEL as $m): ?><li><strong><?= e($m[0]) ?></strong> – <?= e($m[1]) ?>. Papír <?= e(savings_fmt($m[2])) ?>, web <?= e(savings_fmt($m[3])) ?>, s AI <?= e(savings_fmt($m[4])) ?>.</li><?php endforeach ?>
          <li>Tisk a obálky na papírové cestě <?= SAVINGS_PRINT_PER_UNIT ?> Kč za byt a rok. Cena webu podle edice není započtená (<a href="#cenik">ceník</a>).</li>
          <li>AI asistent odpovídá sousedům z dokumentů webu a pomáhá výboru s texty (pozvánka, zápis, oznámení); výbor vše před zveřejněním kontroluje.</li></ul>
        <p class="hint">Jde o náš odhad, ne měření. Skutečná úspora záleží na tom, kolik toho výbor dnes dělá ručně.</p>
      </details>
    </div>
  </div>
</section>
<?php endif ?>
