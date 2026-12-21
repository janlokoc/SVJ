<?php /* Po žádosti „Připravte nám web“ (app/ext/priprava_lib.php). $done = name, site, email, due, old_web */ ?>
<div class="wrap page narrow">
  <header class="page-head ds-pruh"><h1>Připravujeme Váš web</h1>
  <p class="lead">Web <strong><?= e($done['name']) ?></strong> vznikne na adrese <?= e(preg_replace('~^https?://~', '', $done['site'])) ?>. Nejpozději <strong><?= e(cz_date($done['due'])) ?></strong> Vám na <?= e($done['email']) ?> pošleme odkaz, kterým si nastavíte heslo a web převezmete.</p></header>
  <div class="card">
    <h2 class="h-small">Co pro Vás připravíme</h2>
    <ul>
      <li>Název, adresu a výbor podle veřejného rejstříku (stránka Kontakty).</li>
      <li>Jednotky s vlastníky a podíly z katastru nemovitostí – podklad pro hlasování podle podílů.</li>
      <li>Stanovy ze Sbírky listin, pokud jsou zveřejněné.</li>
      <?php if ($done['old_web'] !== ''): ?><li>Dokumenty z Vašeho dosavadního webu <?= e($done['old_web']) ?> – uložíme je jako „jen pro přihlášené“, abyste je mohli zkontrolovat.</li><?php endif ?>
      <li>Havarijní čísla a úvodní aktualitu pro sousedy.</li>
    </ul>
    <p class="hint">Do té doby web návštěvníci neuvidí. E-mail s potvrzením žádosti už je na cestě; když nepřijde, podívejte se do nevyžádané pošty.</p>
  </div>
  <?php if ($demoT = demo_tenant()): ?><p>Mezitím si můžete <a href="<?= e(tenant_url($demoT, '/vstup')) ?>">prohlédnout ukázkový dům jako výbor</a>.</p><?php endif ?>
</div>
