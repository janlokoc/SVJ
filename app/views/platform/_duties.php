<?php /* Úvod webu služby: lhůty, čísla z ukázkového domu a případ od závady po fakturu (návrh 40). $demo, $open */
$facts = landing_demo_facts($demo ?? null); ?>
<section class="lpx-section lpx-duties" id="lhuty">
  <div class="wrap">
    <h2>Lhůty, které výbor hlídá</h2>
    <p class="lpx-intro">Sedm povinností, které se nejčastěji přehlédnou. U každé je předpis a to, co za Vás udělá web.</p>
    <div class="lpx-duty-grid">
      <?php foreach (landing_free_duties() as [$dWhat, $dWhen, $dLaw, $dWeb, $dLink]): ?>
      <article class="lpx-duty">
        <h3><?= e($dWhat) ?></h3>
        <p class="lpx-duty-when"><?= e($dWhen) ?></p>
        <p class="lpx-duty-law"><?= e($dLaw) ?></p>
        <p><?= e($dWeb) ?></p>
        <p><a href="<?= url($dLink) ?>">Co říká zákon</a></p>
      </article>
      <?php endforeach ?>
    </div>
    <p class="lpx-duty-note">Web povinnosti hlídá a připravuje, odpovědnost zůstává na výboru. Připraví účetní deník z plateb a faktur, závěrku a daně udělá Vaše účetní. Znění předpisů jsme ověřili k <?= cz_date(LANDING_DUTIES_VERIFIED) ?>. Přehled není právní rada, platí i stanovy Vašeho společenství.</p>
  </div>
</section>

<section class="lpx-section lpx-case" id="pripad">
  <div class="wrap">
    <h2>Od závady po zaplacenou fakturu</h2>
    <p class="lpx-intro">Jeden běžný případ a kde všude se o něm na webu domu dozvíte.</p>
    <ol class="lpx-case-steps">
      <?php foreach (LANDING_CASE as [$cTitle, $cText]): ?>
      <li><h3><?= e($cTitle) ?></h3><p><?= e($cText) ?></p></li>
      <?php endforeach ?>
    </ol>
    <p class="lpx-duty-note">Závady jsou ve všech edicích. Faktury se schvalováním a párování plateb s bankou jsou v edici Premium.</p>
    <?php if ($facts): ?>
    <div class="lpx-facts">
      <h3>Ukázkový dům <?= e($facts['name']) ?> právě teď</h3>
      <dl>
        <div><dt>jednotek s podíly</dt><dd><?= (int) $facts['units'] ?></dd></div>
        <div><dt>dokumentů</dt><dd><?= (int) $facts['documents'] ?></dd></div>
        <div><dt>závad, z toho vyřešených</dt><dd><?= (int) $facts['tickets'] ?> / <?= (int) $facts['ticketsDone'] ?></dd></div>
        <div><dt>hlídaných revizí</dt><dd><?= (int) $facts['revisions'] ?></dd></div>
      </dl>
      <?php if ($facts['next']): ?><p>Nejbližší revize: <?= e($facts['next']['title']) ?>, <?= cz_date($facts['next']['next_date']) ?>.</p><?php endif ?>
      <p class="lpx-duty-note">Dům je smyšlený a čísla jsou z jeho ukázkových dat. <a href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a></p>
    </div>
    <?php endif ?>
  </div>
</section>
