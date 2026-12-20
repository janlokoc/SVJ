<?php /* Obyvatel, který není ve výboru (12/2026): najde své SVJ přímo tady (stejné hledání jako v registraci) a pošle výboru
   připravenou zprávu s odkazem na ukázku jeho domu. Po výběru SVJ se stránka načte s ?ico= a zpráva nese název domu. */
$copyId = 'vyboru-text'; ?>
<div class="wrap page narrow">
  <h1>Nejste ve výboru? Pošlete mu odkaz</h1>
  <p class="lead">Web domu zakládá výbor. Najděte své SVJ a pošlete výboru zprávu s odkazem na ukázku webu s názvem Vašeho domu.</p>
  <form method="get" action="<?= url('/registrace/pro-vybor') ?>" class="card form">
    <h2 class="h-small">1. Najděte své SVJ</h2>
    <?php if ($house !== ''): ?><p>Zpráva i ukázka nesou název <strong><?= e($house) ?></strong>.</p><?php endif ?>
    <?php $aresUrl = url('/registrace/ares'); $aresMain = true; $aresSubmit = true;
    $aresLabel = $house !== '' ? 'Jiné SVJ? IČO, nebo ulice a obec' : 'IČO, nebo ulice a obec Vašeho SVJ';
    $aresHint = 'Klepněte na své SVJ a zpráva níže se doplní o ukázku s jeho názvem. Údaje bereme z veřejného rejstříku ARES.';
    require __DIR__ . '/_ares.php'; ?>
    <input type="hidden" name="ico" data-ares-field="ico" value="<?= e($ico) ?>">
  </form>
  <section class="card form" id="zprava">
    <h2 class="h-small">2. Pošlete výboru zprávu</h2>
    <label for="<?= $copyId ?>">Text zprávy</label>
    <textarea id="<?= $copyId ?>" rows="11" readonly><?= e($text) ?></textarea>
    <p class="actions"><button class="btn" type="button" data-copy="<?= e($text) ?>">Zkopírovat text</button>
      <a class="btn btn-ghost" href="mailto:?subject=<?= rawurlencode($subject) ?>&amp;body=<?= rawurlencode($text) ?>">Otevřít v e-mailu</a></p>
    <p class="hint">Text pošlete výboru e-mailem, nebo ho vložte do společné skupiny domu.</p>
  </section>
  <p><a href="<?= url('/registrace') ?>">← Jsem ve výboru, chci web založit</a></p>
</div>
