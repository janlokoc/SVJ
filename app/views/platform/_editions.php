<?php /** Tři edice vedle sebe. $edView = 'admin' (objednávka) nebo 'landing' (registrace). V administraci je $edition aktuální edice. */
$edNow = $edView === 'admin' ? ($edition ?? 'free') : '';
// Běží zkouška edice (a ne zaplacená stejná edice)? Pak „Objednat“, ne „Prodloužit“.
$edOnTrial = $edView === 'admin' && !empty($t) && ($t['trial_ends'] ?? '') >= date('Y-m-d') && ($t['trial_plan'] ?? '') === $edNow
    && !(($t['paid_until'] ?? '') >= date('Y-m-d') && ($t['plan'] ?? '') === $edNow);
$lim = fn(string $ed, string $k) => pset_int("lim_{$ed}_{$k}", 0, 10000000);
// U AI je 0 „nic v ceně, jen kredity“ (ne „bez omezení“).
$limTxt = fn(string $k, int $v, string $unit) => $k === 'ai' ? ($v ? number_format($v, 0, ',', "\u{a0}") . ' + kredity' : 'jen za kredity')
    : ($v ? number_format($v, 0, ',', "\u{a0}") . ($unit !== '' ? ' ' . $unit : '') : 'bez omezení');
$edNotes = ['free' => 'Web domu a hlídání zákonných povinností výboru. Bez časového omezení.', 'standard' => 'Pro výbor, který chce mít správu domu pohodlnou a web používá každý den.', 'premium' => 'Napojení na banku, účetnictví a jiné systémy, platby a faktury. Bez limitů.'];
// Funkce v ceně, které může provozovatel vypnout: na kartě edice jsou, jen když opravdu běží.
$edOn = fn(string $key) => beta_stage($key) === 'on' && beta_ready($key);
$edExtra = [
    'free' => ['Veřejný web: aktuality, dokumenty, kontakty, termíny', 'Přihlášení obyvatel' . ($edOn('sso') ? ' (i účtem Google' . (isset(sso_configured()['facebook']) ? ' nebo Facebook' : '') . ')' : '') . ', hlášení závad, vývěska, ankety, žádosti', 'Kokpit výboru a rok výboru na časové ose', 'Revize a kontroly s připomínkou termínu, úkoly a usnesení, dodavatelé', 'Papíry domu: AI z vyfocených papírů navrhne smlouvy, revize a termíny. Prvních ' . PAP_FREE_PAGES . ' stránek zdarma, další z kreditu', 'Měsíční informace o spotřebě z dálkových odečtů (soubor od odečtové firmy) s dokladem o doručení', 'Shromáždění a hlasování mimo zasedání: ' . $lim('free', 'polls') . ' ročně dohromady, prezenčně, online i hybridně, se zápisem', 'Vyúčtování služeb s potvrzením převzetí, námitkami a hlídáním zákonných lhůt', 'Úplná záloha dat ke stažení kdykoli, převod starého webu přes AI', 'Jedna barva webu (Les), v patičce odkaz na službu', 'Všechny služby z kreditu (1 kredit = 1 Kč): ' . implode(', ', credit_services_live())],
    'standard' => ['Vše z edice Zdarma', 'Upozornění do telefonu', 'Autopilot výboru: akce na klepnutí a týdenní e-mail', 'Skupiny příjemců a naplánované odeslání zpráv', $lim('standard', 'polls') . ' shromáždění a hlasování ročně, schůze výboru s pozvánkou a zápisem', 'Automatický příjem odečtů a upozornění na neobvyklou spotřebu, samoodečty', 'Sdílení elektřiny ze střechy: kolik dostal který byt', 'Úřední pošta: zprávy z datové schránky a dopisy od úřadů s hlídáním lhůty, shrnutí od AI z kreditu služeb', 'Smlouvy a pojištění, opravy, plán oprav a fond oprav', ...($edOn('insolvence') ? ['Hlídání insolvencí vlastníků'] : []), 'Rezervace prostor, klíče a čipy', 'Jazykové verze webu s automatickým překladem aktualit', '10 barev webu, vlastní logo, bez odkazu v patičce'],
    'premium' => ['Vše z edice Standard', 'Účetnictví: účetní deník z plateb a faktur, export a import pro POHODA, Money S3, ABRA Flexi a CSV. Závěrku připraví Vaše účetní', 'Účet pro účetní: vidí jen platby, faktury, banku a vyúčtování', 'Shromáždění a hlasování bez omezení počtu', 'Výpočet ročního vyúčtování služeb s PDF pro každou jednotku', 'Platby na jednotku s upomínkami, konto bytu a kniha pohledávek', 'Napojení na Fio banku: platby se stahují a párují s byty samy, zůstatek fondu oprav se propisuje', 'Hlídač přeplatků: zdražení, dvojí účtování a cena servisu výtahu proti jiným budovám. Prvních ' . HLP_FREE_DOCS . ' dokladů přečte AI zdarma, další z kreditu', 'Faktury a výdaje pro domy bez účetní, platební příkazy rovnou do Fio', 'API, MCP a webhooky: napojení odečtové firmy, správce, účetního programu a AI asistentů', 'Přednostní podpora: odpověď na hlášení do 4 hodin (8–20 h)', 'Nové funkce na Vaše přání stavíme přednostně, a když se hodí i dalším domům, neplatíte za ně nic navíc', 'Přístup k novým funkcím ještě před spuštěním (beta program)'],
];
// Tři hlavní body na telefonu (veřejný ceník); celý výčet je pod „Zobrazit vše“.
$edTop = [
    'free' => ['Web domu pro sousedy', 'Hlídání revizí a povinností výboru', 'Shromáždění a hlasování se zápisem'],
    'standard' => ['Upozornění do telefonu', 'Automatické odečty a hlídání spotřeby', 'Smlouvy, opravy a úřední pošta'],
    'premium' => ['Platby bytů a napojení na Fio banku', 'Účetní deník pro Vaši účetní', 'Výpočet ročního vyúčtování služeb'],
];
$edCompact = !empty($edCompact);
if ($edCompact) {
    // Krátký výčet toho, co edice přidává oproti nižší; počty (účty, e-maily…) jsou v limitech výše, tady se neopakují.
    $edExtra = [
        'free' => ['Veřejný web a část pro obyvatele', 'Kokpit výboru, revize, úkoly a dodavatelé', 'Papíry domu: AI z fotek navrhne smlouvy a termíny', 'Měsíční informace o spotřebě z odečtů', 'Zápis ze shromáždění, vyúčtování služeb, záloha dat', 'Služby z kreditu: ' . implode(', ', credit_services_live(true))],
        'standard' => ['Upozornění do telefonu, autopilot výboru', 'Skupiny příjemců a naplánované zprávy', 'Schůze výboru, smlouvy, opravy a plán oprav', 'Úřední pošta s hlídáním lhůt', 'Automatické odečty s hlídáním úniku vody', 'Rezervace, klíče a čipy', 'Jazykové verze webu', '10 barev webu a logo, bez odkazu v patičce'],
        'premium' => ['Účetnictví: účetní deník, export a vlastní účet pro Vaši účetní', 'Neomezená hlasování', 'Platby na jednotku, napojení na Fio banku, faktury a výdaje', 'Hlídač přeplatků', 'API, MCP a webhooky', 'Nové funkce na přání přednostně, užitečné i jiným domům zdarma', 'Přednostní podpora (odpověď do 4 hodin) a beta program'],
    ];
} ?>
<div class="editions<?= $edCompact ? ' editions-compact' : '' ?>">
  <?php foreach (EDITIONS as $ek => $en): $price = edition_price($ek, $edView === 'admin' && !empty($t) ? $t : null); ?>
  <section class="edition<?= $ek === 'standard' ? ' is-main' : '' ?><?= $edNow === $ek ? ' is-current' : '' ?>">
    <h3><?= e($en) ?><?= $edNow === $ek ? ' <span class="tag">Vaše edice</span>' : '' ?></h3>
    <p class="edition-price"><?= $price ? '<strong>' . money_czk($price) . '</strong> <small>/ rok' . bez_dph(' <b class="vat-tag">bez DPH</b>') . '</small>' : '<strong>0 Kč</strong> <small>bez časového omezení</small>' ?></p>
    <?php if (function_exists('price_size_note')) { require __DIR__ . '/../ext/pricing/edition_note.php'; } /* modul G: přirážka za velikost */ ?>
    <?php // Sleva na první rok z doporučení: v administraci podle webu (jen dokud nezaplatil), jinde podle odkazu v této návštěvě.
    [$wAmt, $wWho] = $edView === 'admin' && !empty($t) ? [welcome_for($t, $ek), (string) ($t['welcome_from'] ?? '')] : session_welcome($ek);
    echo welcome_price_html((int) $price, $wAmt, $wWho); ?>
    <?php if ($edCompact): ?><div class="edition-more" id="edice-<?= $ek ?>"><div><ul class="edition-limits">
      <?php foreach (PLAN_LIMITS as $lk => [$ln, $unit]): if ($lk === 'ai' && !ai_configured()) { continue; } $v = $lim($ek, $lk); ?>
      <li><span><?= e($ln) ?></span><strong><?= $limTxt($lk, $v, $unit) ?></strong></li>
      <?php endforeach ?>
    </ul></div></div>
    <button class="edition-toggle" type="button" aria-expanded="false" aria-controls="edice-<?= $ek ?>" data-collapse-toggle><span data-more>Zobrazit limity</span><span data-less hidden>Skrýt limity</span> <?= icon('chevron') ?></button><?php endif ?>
    <?php $edFold = $edView === 'landing'; if (!$edCompact): ?><p class="muted"><?= e($edNotes[$ek]) ?></p>
    <?php if ($edFold): ?><div class="edition-full" id="edice-vse-<?= $ek ?>"><?php endif ?>
    <ul class="edition-limits">
      <?php foreach (PLAN_LIMITS as $lk => [$ln, $unit]): if ($lk === 'ai' && !ai_configured()) { continue; } $v = $lim($ek, $lk); ?>
      <li><span><?= e($ln) ?></span><strong><?= $limTxt($lk, $v, $unit) ?></strong></li>
      <?php endforeach ?>
    </ul><?php endif ?>
    <ul class="lp-check"><?php foreach ($edExtra[$ek] as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul>
    <?php if ($edFold && !$edCompact): ?></div>
    <ul class="lp-check edition-top"><?php foreach ($edTop[$ek] as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul>
    <button class="edition-toggle edition-toggle-all" type="button" aria-expanded="false" aria-controls="edice-vse-<?= $ek ?>" data-collapse-toggle><span data-more>Zobrazit vše v edici <?= e($en) ?></span><span data-less hidden>Zobrazit jen hlavní</span> <?= icon('chevron') ?></button><?php endif ?>
    <?php if ($edView === 'landing'): ?>
      <a class="btn<?= $ek === 'free' ? '' : ' btn-ghost' ?>" href="<?= url('/registrace') ?>"><?= 'Založit web zdarma' ?></a><?php if ($ek !== 'free'): ?><p class="hint">Web začne v edici Zdarma; edici <?= e($en) ?> si pak v administraci <?= PLAN_TRIAL_DAYS ?> dní vyzkoušíte bez platby.</p><?php endif ?>
    <?php elseif ($ek !== 'free' && !empty($t['billing']) && billing_order_problem($t, $ek)): ?>
      <p class="hint">Přechod možný po <?= cz_date($t['paid_until']) ?>, kdy skončí zaplacená edice <?= e(EDITIONS[$edNow]) ?>.</p>
    <?php elseif ($ek !== 'free' && !empty($t['billing'])): $edCredit = billing_credit($t, $ek); ?>
      <?php if (!edition_trial_problem($t, $ek)): ?><form method="post" action="<?= url('/admin/predplatne/zkouska-edice') ?>" class="edition-order"><?= csrf_field() ?><input type="hidden" name="edition" value="<?= $ek ?>">
        <button class="btn" type="submit">Vyzkoušet <?= PLAN_TRIAL_DAYS ?> dní zdarma</button></form>
      <p class="hint">Bez platby a bez závazku. Po <?= PLAN_TRIAL_DAYS ?> dnech se web sám vrátí do edice <?= e(EDITIONS[$edNow]) ?>, nic se samo neobjedná. Zkoušku edice lze využít jednou.</p><?php endif ?>
      <form method="post" action="<?= url('/admin/predplatne/edice') ?>" class="edition-order" data-confirm="<?= e(billing_order_confirm($t, $ek, $edNow === $ek && !$edOnTrial)) ?>"><?= csrf_field() ?><input type="hidden" name="edition" value="<?= $ek ?>">
        <button class="btn<?= $ek === 'standard' ? '' : ' btn-ghost' ?>" type="submit"><?= $edNow === $ek && !$edOnTrial ? 'Prodloužit o rok' : 'Objednat ' . e($en) ?></button></form>
      <?php if ($edNow === $ek && $edOnTrial): ?><p class="hint">Zkouška běží do <?= cz_date($t['trial_ends']) ?>. Objednáte-li dřív, o zbývající dny nepřijdete: zaplacený rok začne až po zkoušce. Bez objednávky se web sám vrátí do edice Zdarma.</p><?php endif ?>
      <?php if ($edCredit): ?><p class="hint">Zaplatíte <?= money_czk(max(0, $price - $edCredit)) ?> – odečteme <?= money_czk($edCredit) ?> za nevyčerpanou část edice <?= e(EDITIONS[$edNow]) ?>.</p><?php endif ?>
    <?php endif ?>
  </section>
  <?php endforeach ?>
</div>
