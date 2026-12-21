<?php /* Web služby: O nás. Příběh a fotka z konzole (Obchod → Kdo za tím stojí), provozovatel z nastavení. $s = moda_security_facts() */
$op = $s['operator']; ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>O nás</h1>
  <p class="lead"><?= e(pset('service_name')) ?> vznikl z práce ve společenství vlastníků: jako nástroj, který výboru ušetří večery a sousedům dá informace na jednom místě.</p>
</section>
<div class="uv uv-about"><?php require __DIR__ . '/../../platform/_about.php'; ?></div>
<section class="lpx-section">
  <div class="wrap">
    <div class="mgr-grid">
      <div class="card"><h2 class="h3">Kdo službu provozuje</h2>
        <p><?= $op['name'] !== '' ? e($op['name']) . ($op['ico'] !== '' ? ', IČO ' . e($op['ico']) : '') : 'Údaje o provozovateli jsou v <a href="' . url('/podminky') . '">obchodních podmínkách</a>.' ?></p>
        <?php if (pset('contact_email') !== ''): ?><p>Napište nám: <a href="mailto:<?= e(pset('contact_email')) ?>"><?= e(pset('contact_email')) ?></a><?= pset('about_phone') !== '' ? ' · <a href="' . e(tel_href(pset('about_phone'))) . '">' . e(pset('about_phone')) . '</a>' : '' ?></p><?php endif ?></div>
      <div class="card"><h2 class="h3">Na čem stavíme</h2>
        <p>Základ zdarma pro každé SVJ, ceny uvedené dopředu a bez poplatků z plateb vlastníků. Data každého domu odděleně a kdykoli ke stažení.</p>
        <p><a href="<?= url('/bezpecnost') ?>">Bezpečnost a ochrana dat</a> · <a href="<?= url('/stav') ?>">Stav služby</a> · <a href="<?= url('/novinky') ?>">Novinky</a></p></div>
      <div class="card"><h2 class="h3">Jak se služba vyvíjí</h2>
        <p>Každou novou funkci a opravu zapisujeme do <a href="<?= url('/novinky') ?>">Novinek</a> s datem nasazení. Co zvažujeme, najdete v ceníku v části <a href="<?= url('/cenik') ?>#pripravujeme">Zvažujeme</a> – podle zájmu výborů rozhodujeme, čemu se věnovat.</p></div>
    </div>
  </div>
</section>
