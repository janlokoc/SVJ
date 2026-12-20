<?php /* Prohlášení o přístupnosti (/pristupnost). Data testu podle posledního automatického auditu (axe-core). */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Přístupnost</h1>
    <p class="lead">Chceme, aby web služby i weby domů mohl používat každý – i se čtečkou obrazovky, jen z klávesnice nebo se zvětšeným písmem.</p></header>
  <div class="prose">
    <h2>Jak to ověřujeme</h2>
    <p>Stránky testujeme automatickým nástrojem axe-core podle WCAG 2.1 na úrovni AA, ve světlém i tmavém vzhledu. Poslední test (<?= e(cz_date(ACCESSIBILITY_TESTED)) ?>): úvodní stránka a ceník služby, ukázkový web domu pro obyvatele (aktuality, dokumenty, termíny, závady, žádosti, můj účet) a administrace (přehled, jednotky, termíny, revize, nastavení, odečty, žádosti) – bez nalezených chyb po opravě jedné (odkaz na účet bez textu pro čtečky).</p>
    <p>Automatický test neodhalí všechno. Ruční test se čtečkou obrazovky jsme zatím neprovedli.</p>
    <h2>Co víme, že může být nepřístupné</h2>
    <ul>
      <li>Dokumenty, které domy nahrávají (PDF, skeny), připravují domy samy a nemusí být přístupné.</li>
      <li>Grafy (spotřeba, fond oprav) čtečka obrazovky jako obrázek nepřečte; u fondu oprav jsou čísla i v tabulce pod grafem.</li>
    </ul>
    <h2>Narazili jste na problém?</h2>
    <p>Napište nám přes odkaz <a href="<?= url('/hlaseni') ?>">Chyba nebo nápad k webu</a><?= pset('contact_email') !== '' ? ' nebo na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>' : '' ?> – opravíme to, nebo Vám obsah pošleme v jiné podobě.</p>
  </div>
</div>
