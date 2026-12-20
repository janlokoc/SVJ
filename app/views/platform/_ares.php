<?php /* Vyhledání v ARES; nalezené údaje vyplní pole formuláře označená data-ares-field. $aresUrl = adresa dotazu, $aresFirm = hledat firmy (ne SVJ).
   $aresMain = hlavní hledání (popisek nad polem říká, co zadat, zástupný text je jen krátký příklad, aby se na telefonu neořízl – 12/2026);
   $aresSubmit = po výběru SVJ formulář rovnou odeslat (registrace, zpráva pro výbor – 12/2026); $aresLabel, $aresHint = vlastní popisek a nápověda. */
$aresFirm ??= false; $aresMain ??= false; $aresSubmit ??= false;
$aresLabel ??= $aresFirm ? 'Najít firmu v ARES' : ($aresMain ? 'IČO, nebo ulice a obec Vašeho SVJ' : 'Najít společenství v ARES');
$aresHint ??= $aresSubmit ? 'Klepněte na své SVJ a rovnou pokračujete. Název, sídlo a IČO načteme z veřejného rejstříku ARES.'
    : 'Název, sídlo' . ($aresFirm ? ', IČO a DIČ' : ' a IČO') . ' doplníme z veřejného rejstříku ARES. Pak je jen zkontrolujte.'; ?>
<div class="ares" data-ares="<?= e($aresUrl . ($aresFirm ? '?firma=1' : '')) ?>"<?= $aresFirm ? ' data-ares-firm' : '' ?><?= $aresSubmit ? ' data-ares-submit' : '' ?>>
  <label for="ares-q"><?= e($aresLabel) ?><?php if (!$aresMain): ?> <small class="muted">(nepovinné)</small><?php endif ?></label>
  <div class="ares-row">
    <input type="search" id="ares-q"<?= $aresMain ? ' autofocus' : '' ?> data-ares-q maxlength="120" placeholder="<?= $aresFirm ? 'IČO, nebo část názvu firmy' : ($aresMain ? 'např. Zahradní Brno' : 'IČO, nebo ulice a obec, např. Zahradní Brno') ?>" autocomplete="off" enterkeyhint="search">
    <button class="btn btn-small" type="button" data-ares-go>Najít v rejstříku</button>
  </div>
  <p class="hint" data-ares-status role="status" aria-live="polite"><?= e($aresHint) ?></p>
  <ul class="ares-results" data-ares-results hidden></ul>
</div>
