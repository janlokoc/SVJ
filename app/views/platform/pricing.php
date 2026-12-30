<?php $cta = fn(string $class = 'btn btn-big') => $open ? '<a class="' . $class . '" href="' . url('/registrace') . '">Založit web zdarma</a>' : ''; ?>
<section class="wrap lp-section lp-page-head ds-pruh" id="cenik">
  <h1>Ceník</h1>
  <p class="lead">Web společenství je zdarma pro každého a bez časového omezení. Platíte až ve chvíli, kdy Vám přestanou stačit limity nebo chcete funkce navíc – a každou placenou funkci si předtím na <?= PLAN_TRIAL_DAYS ?> dní zdarma vyzkoušíte.</p>
</section>
<section class="wrap lp-section price-body">
  <?php $edView = 'landing'; require __DIR__ . '/_editions.php'; ?>
  <p class="vat-note"><?= e(vat_note()) ?></p>
  <?php if (function_exists('price_size_note')) { require __DIR__ . '/../ext/pricing/pricing_notes.php'; } /* modul G */ ?>
  <p class="hint">Po dosažení limitu web běží dál a nic se nemaže – jen nejde přidat další účet nebo odeslat další hromadný e-mail. Platí se ročně převodem na zálohovou fakturu s QR kódem; po úhradě dostanete fakturu.</p>

  <h3 class="lp-sub">Doplňky a služby<?= bez_dph(' <small class="vat-tag">ceny bez DPH</small>') ?></h3>
  <table class="table price-table"><tbody>
    <?php if (pset_int('price_storage', 0, 1000000)): ?><tr><td><strong>Úložiště navíc</strong><br><small class="muted">Když dokumentům přestane stačit místo edice. V kterékoli edici, objednává se v administraci.</small></td><td class="t-actions"><strong><?= pset_int('storage_pack_mb', 1, 100000) ?> MB za <?= money_czk(pset_int('price_storage', 0, 1000000)) ?> / rok</strong></td></tr><?php endif ?>
    <tr><td><strong>AI podle spotřeby</strong><br><small class="muted">AI pomocník, asistent, čtení dokumentů a papírů domu a zápis se ve všech edicích platí z kreditu služeb podle toho, kolik ho dům opravdu použije. Výbor si zvolí model podle kvality a ceny – orientačně za běžné použití (krátký text): <?= e(ai_price_examples()) ?>. Delší texty stojí úměrně víc. Prvních <?= PAP_FREE_PAGES ?> stránek papírů domu přečteme zdarma.</small></td><td class="t-actions"><strong>1 kredit = 1 Kč</strong><br><small class="muted">z kreditu služeb</small></td></tr>
    <tr><td><strong>Převod obsahu ze starého webu nebo ze zálohy</strong><br><small class="muted">Doporučujeme převést sami: AI asistent to přes MCP nebo API zvládne za pár minut a zdarma (návod se snímky je v nápovědě). V zaplacených edicích Standard a Premium aktuality, dokumenty, kontakty a texty přeneseme za Vás – stačí požádat v administraci (Předplatné). Hotovo do 5 pracovních dnů.</small></td><td class="t-actions"><strong>v ceně Standardu a Premium</strong><br><small class="muted">sami s AI v kterékoli edici</small></td></tr>
    <?php foreach (preg_split('/\R/', pset('pricelist')) as $line): if (trim($line) === '' || str_contains($line, 'v ceně') || str_contains(mb_strtolower($line), 'převod obsahu') || str_contains(mb_strtolower($line), 'vlastní doména') || str_contains($line, 'AI Plus')) { continue; } [$item, $price] = array_map('trim', explode('|', $line . '|')); ?>
      <tr><td><?= e($item) ?><?= str_contains($price, 'Kč') ? '<br><small class="muted">objednáte e-mailem, platí se zálohovou fakturou předem</small>' : '' ?></td><td class="t-actions"><strong><?= e($price) ?></strong></td></tr>
    <?php endforeach ?>
  </tbody></table>
  <?php if (function_exists('credit_price_list')) { require __DIR__ . '/../ext/credit/pricing_rows.php'; } /* kredit služeb a doplňky */ ?>

  <?php if ($refRwd = pset_int('referral_reward', 0, 100000)): $refWel = welcome_text(pset_int('referral_welcome', 0, 100000), pset_int('referral_welcome_premium', 0, 100000)); ?>
  <div class="ref-promo" id="doporuceni">
    <div><h3>Doporučte nás a ušetřete <?= money_czk($refRwd) ?> za každé společenství</h3>
      <p>Pošlete svůj odkaz z administrace jinému SVJ. Když si zaplatí edici, dostanete <?= money_czk($refRwd) ?> do kreditu služeb<?= ($rw = pset_int('referral_welcome', 0, 100000)) ? ' a nové společenství také ' . money_czk($rw) : '' ?> – na <?= e(implode(', ', credit_services_live(true))) ?> a další služby. Počet doporučení není omezený.</p></div>
    <a class="btn" href="<?= url('/doporuceni') ?>">Jak doporučení funguje</a>
  </div>
  <?php endif ?>

  <h3 class="lp-sub" id="pripravujeme">Zvažujeme</h3>
  <p class="muted">Tyto funkce zvažujeme nebo připravujeme; na webu zatím nejsou a termín neslibujeme. Klikněte na tu, která Vás zajímá – dozvíte se, co přesně by dělala a jaký problém řeší. Pokud by právě některá z nich rozhodla o tom, že si web založíte, ozvěte se nám<?= filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? ' na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>' : '' ?>. Podle zájmu rozhodujeme, čemu se věnovat.</p>
  <ul class="planned">
    <?php foreach (planned_features(true) as $key => [$name, $desc, $price]): ?>
    <li><a href="<?= url('/pripravujeme/' . $key) ?>"><span class="planned-head"><strong><?= e($name) ?></strong> <span class="tag"><?= e(PLANNED_DETAILS[$key]['state'][0] ?? 'zvažujeme') ?></span></span>
      <span class="planned-desc"><?= e($desc) ?></span>
      <span class="planned-foot"><small class="muted"><?= e($price) ?></small><span class="planned-more">Více o funkci</span></span></a></li>
    <?php endforeach ?>
  </ul>
</section>

<section class="wrap lp-section narrow" id="otazky">
  <h2>Časté otázky k ceně</h2>
  <details class="lp-faq"><summary>Je web opravdu zdarma?</summary><p>Ano. Edice Zdarma nemá časové omezení a nechceme po Vás platební kartu. Má limity (počet účtů, správců a hromadných e-mailů) a v patičce odkaz na službu. Když limit vyčerpáte, web běží dál.</p></details>
  <details class="lp-faq"><summary>Jak funguje zkoušení placených funkcí?</summary><p>Každou funkci z vyšší edice si v administraci jedním kliknutím zapnete na <?= PLAN_TRIAL_DAYS ?> dní. Po skončení zkoušky zůstane vše, co jste zapsali, uložené a viditelné; měnit to půjde, až přejdete na edici, která funkci obsahuje.</p></details>
  <details class="lp-faq"><summary>Chybí nám na webu funkce. Přidáte ji?</summary><p>Napište nám ji přes „Podpora webu“. Domům v edici <?= e(EDITIONS['premium']) ?> stavíme nové funkce přednostně, a když se funkce hodí i dalším SVJ, neplatí za ni nic navíc. Úpravu jen pro jeden dům účtujeme podle ceníku a cenu řekneme předem. O zařazení a termínu rozhodujeme my.</p></details>
  <details class="lp-faq"><summary>Prodlužuje se předplatné samo?</summary><p>Ano. Před koncem období Vám připravíme zálohovou fakturu na další období a pošleme upozornění. Nic se ale nestrhává automaticky – když nechcete pokračovat, vypnete prodlužování v administraci, nebo fakturu prostě nezaplatíte. Web pak po <?= pset_int('grace_days', 0, 365) ?> dnech přejde zpět na edici Zdarma; nic se nemaže a nevzniká Vám dluh.</p></details>
  <details class="lp-faq"><summary>Jak se platí?</summary><p>Bankovním převodem. V administraci najdete zálohovou fakturu s QR kódem; po připsání platby vystavíme fakturu. Platba kartou zatím není k dispozici.</p></details>
  <details class="lp-faq"><summary>Kdo uvidí data našeho společenství?</summary><p>Každé společenství má vlastní oddělenou databázi, soubory i přihlašování. Co je veřejné a co jen pro přihlášené obyvatele, určuje Váš výbor.</p></details>
  <?php if (pset('hosting_note') !== ''): ?><details class="lp-faq"><summary>Kde jsou data uložena?</summary><p><?= e(pset('hosting_note')) ?></p></details><?php endif ?>
  <details class="lp-faq"><summary>Můžeme web přestat používat a data si odnést?</summary><p>Ano. V každé edici, i ve Zdarma, si správce webu kdykoli stáhne úplnou zálohu webu včetně dokumentů. Každý uživatel si své vlastní údaje stáhne kdykoli a web lze v administraci zrušit.</p></details>
  <div class="actions lp-final"><?= $cta() ?></div>
</section>
