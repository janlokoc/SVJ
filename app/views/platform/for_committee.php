<?php /* Obyvatel, který není ve výboru (12/2026): připravená zpráva výboru s odkazem na ukázku jeho domu. */
$copyId = 'vyboru-text'; ?>
<div class="wrap page narrow">
  <h1>Nejste ve výboru? Pošlete mu odkaz</h1>
  <p class="lead">Web domu zakládá výbor. Pošlete mu tuhle zprávu s odkazem na ukázku. <?= $house !== '' ? 'Odkaz otevře ukázku s názvem <strong>' . e($house) . '</strong>.' : 'Odkaz otevře ukázku webu.' ?></p>
  <?php if ($house === ''): ?><p class="hint">Chcete, aby ukázka nesla název Vašeho domu? <a href="<?= url('/') ?>">Najděte své SVJ na úvodní stránce</a> a vraťte se sem.</p><?php endif ?>
  <section class="card form">
    <h2 class="h-small">Zpráva pro výbor</h2>
    <label for="<?= $copyId ?>">Text zprávy</label>
    <textarea id="<?= $copyId ?>" rows="11" readonly><?= e($text) ?></textarea>
    <p class="actions"><button class="btn" type="button" data-copy="<?= e($text) ?>">Zkopírovat text</button>
      <a class="btn btn-ghost" href="mailto:?subject=<?= rawurlencode($subject) ?>&amp;body=<?= rawurlencode($text) ?>">Otevřít v e-mailu</a></p>
    <p class="hint">Text pošlete výboru e-mailem, nebo ho vložte do společné skupiny domu.</p>
  </section>
  <p><a href="<?= url('/registrace') ?>">← Jsem ve výboru, chci web založit</a></p>
</div>
