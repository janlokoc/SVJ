<?php /* Konzole → Obchod a peníze → Ceník a edice (12/2026: dřív část dlouhé stránky Nastavení služby). Každá část má vlastní
 * formulář a tlačítko Uložit (app/console_settings_lib.php); klíče v platform_settings jsou stejné jako dřív. Ceny bez DPH. */
$num = fn(string $s) => str_replace('.', ',', $s); ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Ceník a edice</h1>
  <p class="lead">Ceny edic, limity, doplňky, služby z kreditu a doporučení. <strong><?= bez_dph('Všechny ceny zadávejte bez DPH') ?: 'Zadávejte konečné ceny' ?></strong> – tak je ukazuje i <a href="<?= e(platform_url('/cenik')) ?>">veřejný ceník</a><?= vat_payer() ? '; DPH ' . pset_int('vat_rate', 0, 100) . ' % se připočte až na faktuře' : '' ?>. Změna platí pro další výzvy k platbě a další čerpání; zaplacené faktury se nemění.</p></header>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <?= console_set_tabs('cenik', $openPart ?? '') ?>

  <?= console_set_form_open('cena-edice') ?>
    <input type="hidden" name="period" value="year">
    <div class="form-row">
      <label>Standard (Kč za rok<?= bez_dph(', bez DPH') ?>) <input type="number" name="price_standard" value="<?= e($v['price_standard']) ?>" min="0" required></label>
      <label>Premium (Kč za rok<?= bez_dph(', bez DPH') ?>) <input type="number" name="price_premium" value="<?= e($v['price_premium']) ?>" min="0" required></label>
    </div>
    <p class="hint">Edice Zdarma nic nestojí. Které funkce patří do které edice, je dané v kódu (<code>app/plan_lib.php</code>); každou placenou funkci si web v edici Zdarma může jednou na <?= PLAN_TRIAL_DAYS ?> dní vyzkoušet.</p>
  <?= console_set_form_close('cena-edice') ?>

  <?= console_set_form_open('cena-velikost') ?>
    <div class="form-row">
      <label>Paušál platí do (jednotek) <input type="number" name="price_flat_units" value="<?= e($v['price_flat_units']) ?>" min="0" max="100000" required></label>
      <label>Přirážka Standard (Kč za jednotku a rok) <input type="number" name="price_unit_standard" value="<?= e($v['price_unit_standard']) ?>" min="0" max="100000" required></label>
      <label>Přirážka Premium (Kč za jednotku a rok) <input type="number" name="price_unit_premium" value="<?= e($v['price_unit_premium']) ?>" min="0" max="100000" required></label>
    </div>
    <p class="hint">Dům s více jednotkami zaplatí cenu edice a k ní přirážku za každou jednotku nad paušál (0 = bez přirážky). Počítá se z jednotek zapsaných na webu domu v den vystavení výzvy k platbě. Například dům s 80 jednotkami: Standard <?= money_czk(edition_price('standard', 80)) ?>, Premium <?= money_czk(edition_price('premium', 80)) ?> za rok (podle uložených hodnot).</p>
    <label>Edice Zdarma jen pro domy do (jednotek; 0 = pro všechny) <input type="number" name="free_max_units" value="<?= e($v['free_max_units']) ?>" min="0" max="100000" required></label>
    <p class="hint">Větší dům, který ještě nic neplatil, dostane jednou <?= PLAN_TRIAL_DAYS ?> dní edice Standard na zkoušku. Potom si edici zaplatí, nebo web běží dál v omezeném režimu s limity edice Zdarma. Ceník to uvádí.</p>
  <?= console_set_form_close('cena-velikost') ?>

  <?= console_set_form_open('limity') ?>
    <div class="table-wrap"><table class="table limits-table" data-no-tools><thead><tr><th>Limit (0 = bez omezení)</th><?php foreach (EDITIONS as $ek => $en): ?><th><?= $en ?></th><?php endforeach ?></tr></thead><tbody>
      <?php foreach (PLAN_LIMITS as $lk => [$ln, $unit]): ?><tr><td data-label="Limit"><?= e($ln) ?><?= $unit !== '' ? ' (' . $unit . ')' : '' ?></td>
        <?php foreach (EDITIONS as $ek => $en): ?><td data-label="<?= $en ?>"><input type="number" name="lim_<?= $ek ?>_<?= $lk ?>" value="<?= e($v['lim_' . $ek . '_' . $lk]) ?>" min="0" required aria-label="<?= e($ln . ' – ' . $en) ?>"></td><?php endforeach ?></tr><?php endforeach ?>
    </tbody></table></div>
    <p class="hint">Po dosažení limitu web běží dál a nic se nemaže – jen nejde přidat další účet, správce nebo odeslat další hromadný e-mail.</p>
  <?= console_set_form_close('limity') ?>

  <?= console_set_form_open('doplnky') ?>
    <div class="form-row">
      <label>Balíček úložiště navíc (MB) <input type="number" name="storage_pack_mb" value="<?= e($v['storage_pack_mb']) ?>" min="1" required></label>
      <label>Cena balíčku (Kč za rok<?= bez_dph(', bez DPH') ?>; 0 = nenabízet) <input type="number" name="price_storage" value="<?= e($v['price_storage']) ?>" min="0" required></label>
    </div>
    <label>Jednorázové hlasování (Kč<?= bez_dph() ?>; 0 = nenabízet) <input type="number" name="price_vote" value="<?= e($v['price_vote']) ?>" min="0" max="100000" required></label>
    <p class="hint">Web v edici Zdarma, který vyčerpal limit hlasování, si u formuláře nového hlasování koupí jedno hlasování navíc z kreditu služeb. Platí <?= VOTE_PASS_DAYS ?> dní.</p>
    <label>Ceník podpory a úprav (jedna položka na řádek: název | cena) <textarea name="pricelist" rows="6"><?= e($v['pricelist']) ?></textarea></label>
    <p class="hint">Položky s „v ceně“ veřejný ceník nevypisuje; ostatní ukáže v tabulce Doplňky a služby s poznámkou, že se platí zálohovou fakturou předem.</p>
  <?= console_set_form_close('doplnky') ?>

  <?= console_set_form_open('kredit') ?>
    <p class="hint">Služby, které dům platí podle spotřeby z kreditu služeb (dobití <?= implode(' / ', CREDIT_TOPUPS) ?> Kč). <?= bez_dph('Ceny bez DPH; desetinná') ?: 'Desetinná' ?> místa pište s čárkou.</p>
    <?php if (function_exists('credit_console_fields')): foreach (credit_console_fields() as $ck => [$cl, $cu, $cg]): $cv = $cg();
      $shown = isset($post[$ck]) && is_string($post[$ck]) ? $post[$ck] : ($cu === 'h' ? $num(rtrim(rtrim(number_format($cv / 100, 2, '.', ''), '0'), '.')) : (string) $cv); ?>
      <label><?= e($cl) ?> <input type="text" name="<?= e($ck) ?>" inputmode="decimal" maxlength="9" value="<?= e($shown) ?>" required></label>
    <?php endforeach; endif ?>
    <p class="hint">Náklady provozovatele (cena dotazu do katastru a evidence exekucí) jsou v <a href="<?= url('/rejstriky') ?>">Katastr a rejstříky</a>, SMS brána v <a href="<?= url('/sms') ?>">SMS brána</a>, zůstatky domů v <a href="<?= url('/kredit') ?>">Kredit služeb</a>.</p>
  <?= console_set_form_close('kredit') ?>

  <?= console_set_form_open('ai-ceny') ?>
    <div class="form-row">
      <label>Přirážka k ceně AI (násobek) <input type="text" inputmode="decimal" name="ai_markup" value="<?= e($num($v['ai_markup'])) ?>" required></label>
      <label>Nejnižší cena za jedno použití AI (Kč<?= bez_dph() ?>; 0 = bez minima) <input type="text" inputmode="decimal" name="ai_min_charge" value="<?= e($num($v['ai_min_charge'] ?? '0.2')) ?>" required></label>
    </div>
    <p class="h-small">Ceny modelů (Kč za 1 milion tokenů<?= bez_dph(', bez DPH') ?>) – výbor domu si model vybírá sám</p>
    <div class="table-wrap"><table class="table" data-no-tools><thead><tr><th>Model</th><th>Vstup</th><th>Výstup</th><th>Dům zaplatí za běžné použití</th></tr></thead><tbody>
      <?php foreach (AI_MODELS as $mid => [$mname, $mshort]): $sfx = $mshort === 'opus' ? '' : '_' . $mshort; ?>
        <tr><td data-label="Model"><strong><?= e($mname) ?></strong><br><small class="muted"><?= e($mid) ?></small></td>
          <td data-label="Vstup"><input type="text" inputmode="decimal" name="ai_price_in<?= $sfx ?>" value="<?= e($num((string) ($v['ai_price_in' . $sfx] ?? PLATFORM_DEFAULTS['ai_price_in' . $sfx]))) ?>" pattern="\d{1,6}([,.]\d{1,4})?" required aria-label="<?= e($mname) ?> – cena vstupu"></td>
          <td data-label="Výstup"><input type="text" inputmode="decimal" name="ai_price_out<?= $sfx ?>" value="<?= e($num((string) ($v['ai_price_out' . $sfx] ?? PLATFORM_DEFAULTS['ai_price_out' . $sfx]))) ?>" pattern="\d{1,6}([,.]\d{1,4})?" required aria-label="<?= e($mname) ?> – cena výstupu"></td>
          <td data-label="Za běžné použití">asi <?= e($num((string) round(ai_model_use_czk($mid), 2))) ?> Kč <small class="muted">(náklad asi <?= e($num((string) round(ai_model_use_czk($mid) / max(1.0, (float) str_replace(',', '.', $v['ai_markup'] ?: '3')), 2))) ?> Kč)</small></td></tr>
      <?php endforeach ?>
    </tbody></table></div>
    <p class="hint">AI není v ceně žádné edice: z kreditu domu se strhne skutečná cena volání podle modelu, který si dům vybral (ceny tokenů výše), × přirážka, zaokrouhleno nahoru na haléře, nejméně nejnižší cena. 1 kredit = 1 Kč<?= bez_dph() ?>. Výchozí ceny podle ceníku Anthropic 11/2026 (Opus 5.5 $4 / $20, Sonnet 5.5 $2 / $10, Haiku 5.5 $0,10 / $0,50 za milion tokenů; u Haiku se zadání nad 100 000 tokenů počítá 5×, jak ho účtuje výrobce) při kurzu 23 Kč za dolar. Zápis do mezipaměti (cache) se počítá 1,25× vstupu, čtení z ní 0,1× vstupu.</p>
    <p class="hint">Náklady na AI za tento měsíc, výchozí model a zkoušku spojení najdete v <a href="<?= url('/nastaveni#ai') ?>">Nastavení služby → AI</a>.</p>
  <?= console_set_form_close('ai-ceny') ?>

  <?= console_set_form_open('doporuceni') ?>
    <div class="form-row">
      <label>Odměna za doporučení (Kč; 0 = vypnuto) <input type="number" name="referral_reward" value="<?= e($v['referral_reward']) ?>" min="0" required></label>
      <label>Uvítací kredit pro doporučené společenství (Kč) <input type="number" name="referral_welcome" value="<?= e($v['referral_welcome']) ?>" min="0" required></label>
    </div>
    <p class="hint">Obě společenství dostanou částku do kreditu služeb (AI, katastr, SMS…), až doporučené poprvé zaplatí roční edici – faktury za edice zůstávají celé. Slevu z faktury dávají jen odkazy doporučitelů z <a href="<?= url('/obchod#doporucitele') ?>">Prodej a kontakty</a>.</p>
  <?= console_set_form_close('doporuceni') ?>

  <?= console_set_form_open('partneri') ?>
    <label>Sleva podle počtu domů ve správě partnera <textarea name="partner_discounts" rows="4"><?= e($v['partner_discounts']) ?></textarea></label>
    <p class="hint">Na každý řádek „od kolika domů : sleva v %“, např. <code>5:10</code> znamená 10 % od 5 domů. Platí pro společnou fakturu partnera ze součtu cen všech domů na ní.</p>
  <?= console_set_form_close('partneri') ?>
</div>
