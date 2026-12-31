<?php /* Hledání vlastního domu s náhledem v záhlaví stránek, na které vedou reklamy a články (/funkce/…, /mesicni-informace-o-spotrebe).
   Stejné chování jako na úvodní stránce (data-try v assets/app.js); bez skriptu vede formulář do registrace. $demo = ukázkový web (nepovinné). */ ?>
<div class="hero-hledani">
  <form class="uv-try" method="get" action="<?= url('/registrace') ?>" data-try="<?= url('/registrace/nahled') ?>" data-try-search="<?= url('/registrace/ares') ?>" data-hero-form>
    <label for="try-q">Váš dům: IČO, nebo ulice a obec</label>
    <div class="uv-try-row">
      <input type="search" id="try-q" name="ico" maxlength="120" placeholder="např. Zahradní Brno" autocomplete="off" enterkeyhint="search" data-try-q>
      <button class="uv-btn" type="submit" data-try-go>Založit web zdarma</button>
    </div>
    <p class="uv-tiny" data-try-status role="status" aria-live="polite">Nejdřív uvidíte náhled, nic se tím nezakládá.</p>
    <ul class="ares-results" data-try-results hidden></ul>
  </form>
  <?php require __DIR__ . '/_house_preview.php'; ?>
</div>
