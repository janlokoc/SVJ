<?php /* Obyvatel, který není ve výboru (12/2026): připravený e-mail výboru a leták do vchodu s odkazem na ukázku jeho domu. */
$copyId = 'vyboru-text'; ?>
<div class="wrap page<?= $leaflet ? '' : ' narrow' ?>"<?= $leaflet ? ' id="letak"' : '' ?>>
  <?php if (!$leaflet): ?>
  <h1>Nejste ve výboru? Pošlete mu odkaz</h1>
  <p class="lead">Web domu zakládá výbor. Pošlete mu tuhle zprávu, nebo vytiskněte leták do vchodu. <?= $house !== '' ? 'Odkaz otevře ukázku s názvem <strong>' . e($house) . '</strong>.' : 'Odkaz otevře ukázku webu.' ?></p>
  <?php if ($house === ''): ?><p class="hint">Chcete, aby ukázka nesla název Vašeho domu? <a href="<?= url('/') ?>">Najděte své SVJ na úvodní stránce</a> a vraťte se sem.</p><?php endif ?>
  <section class="card form">
    <h2 class="h-small">Zpráva pro výbor</h2>
    <label for="<?= $copyId ?>">Text zprávy</label>
    <textarea id="<?= $copyId ?>" rows="11" readonly><?= e($text) ?></textarea>
    <p class="actions"><button class="btn" type="button" data-copy="<?= e($text) ?>">Zkopírovat text</button>
      <a class="btn btn-ghost" href="mailto:?subject=<?= rawurlencode($subject) ?>&amp;body=<?= rawurlencode($text) ?>">Otevřít v e-mailu</a></p>
    <p class="hint">Výboru můžete text poslat e-mailem, do skupiny domu nebo ho vhodit do schránky.</p>
  </section>
  <section class="card">
    <h2 class="h-small">Leták do vchodu</h2>
    <p class="muted">Jedna stránka A4 s QR kódem na ukázku. Výbor ho uvidí na nástěnce.</p>
    <p class="actions"><a class="btn btn-ghost" href="<?= url('/registrace/pro-vybor?letak=1' . ($ico !== '' ? '&ico=' . $ico : '')) ?>" target="_blank" rel="noopener">Otevřít leták k tisku</a></p>
  </section>
  <p><a href="<?= url('/registrace') ?>">← Jsem ve výboru, chci web založit</a></p>
  <?php else: ?>
  <p class="actions no-print"><button class="btn" type="button" data-print>Vytisknout leták</button> <a class="btn btn-ghost" href="<?= url('/registrace/pro-vybor' . ($ico !== '' ? '?ico=' . $ico : '')) ?>">Zpět</a></p>
  <div class="leaflet-stage">
  <article class="leaflet">
    <div class="lf-band">
      <p class="lf-kicker">Pro výbor společenství</p>
      <h3><?= e($house !== '' ? $house : 'Náš dům') ?> může mít vlastní web</h3>
      <p class="lf-lead">Oznámení, dokumenty, hlášení závad, hlasování a revize na jednom místě. Výboru web hlídá zákonné povinnosti. Základ je zdarma bez časového omezení.</p>
    </div>
    <ul class="lf-benefits">
      <li><span class="lf-num">1</span><strong>Oznámení a dokumenty</strong><span>Na jednom místě, i v telefonu. Nic se neztratí na nástěnce.</span></li>
      <li><span class="lf-num">2</span><strong>Hlášení závad</strong><span>Obyvatelé nahlásí závadu z telefonu, výbor vidí, co je vyřízené.</span></li>
      <li><span class="lf-num">3</span><strong>Hlasování a shromáždění</strong><span>Pozvánky, hlasování podle podílů a zápis bez papírování.</span></li>
      <li><span class="lf-num">4</span><strong>Hlídání povinností</strong><span>Revize, lhůty a roční povinnosti výboru web připomene sám.</span></li>
    </ul>
    <div class="lf-bottom">
      <div class="lf-committee"><h4>Prohlédněte si ukázku<?= $house !== '' ? ' s názvem našeho domu' : '' ?></h4><p>Bez registrace, nic se neukládá. Naskenujte kód telefonem, nebo otevřete adresu:<br><strong><?= e($demoUrl) ?></strong></p></div>
      <div class="lf-qr"><?= qr_svg($demoUrl, 'QR kód s odkazem na ukázku') ?><span>Ukázka webu</span></div>
    </div>
    <div class="lf-foot"><span><?= e(pset('service_name')) ?></span><span>Web zakládá výbor na <?= e(preg_replace('~^https?://~', '', rtrim(platform_url('/'), '/'))) ?></span></div>
  </article>
  </div>
  <?php endif ?>
</div>
