<?php /* Náhled webu nalezeného domu (název, adresa a výbor z veřejného rejstříku): úvodní stránka a krok 1 registrace.
   Plní ho assets/app.js (data-try); nic se nezakládá. $demo = ukázkový web (nepovinné), $previewCta = text hlavního tlačítka. */ ?>
<div class="uv-try-preview" data-try-preview hidden aria-live="polite">
  <div class="uv-win">
    <div class="uv-win-bar" aria-hidden="true"><i></i><i></i><i></i><span data-try-web></span></div>
    <div class="uv-try-site">
      <p class="uv-try-name" data-try-name></p>
      <p class="uv-try-address" data-try-address></p>
      <p class="uv-try-nav" aria-hidden="true" data-try-nav><span>Aktuality</span><span>Dokumenty</span><span>Odečty</span><span>Shromáždění</span><span>Kontakty</span></p>
      <div data-try-officers-box hidden><p class="uv-try-label" data-try-officers-label>Výbor podle veřejného rejstříku</p><ul class="uv-try-officers" data-try-officers></ul></div>
    </div>
  </div>
  <?php /* Hlavní akce je založení webu pro nalezený dům (odkaz nastaví skript z odpovědi náhledu), ukázka s názvem domu je vedle (12/2026). */ ?>
  <p class="uv-try-next"><a class="uv-btn" data-try-signup href="<?= url('/registrace') ?>"><?= e($previewCta ?? 'Založit web pro tento dům zdarma') ?></a>
    <?php if (!empty($demo)): ?><a class="uv-link" data-try-demo data-href="<?= e(tenant_url($demo, '/vstup')) ?>" href="<?= e(tenant_url($demo, '/vstup')) ?>">Ukázka s názvem Vašeho domu</a><?php endif ?></p>
</div>
