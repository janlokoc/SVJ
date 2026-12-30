<div class="wrap page narrow">
  <header class="page-head"><h1>Předplatné</h1></header>
  <?php if (empty($t['welcome_used']) && ((int) ($t['welcome_std'] ?? 0) || (int) ($t['welcome_prem'] ?? 0))): ?><div class="flash flash-ok">Máte slevu na první rok <?= e(welcome_text((int) $t['welcome_std'], (int) $t['welcome_prem'])) ?><?= bez_dph(' (bez DPH)') ?><?= trim((string) ($t['welcome_from'] ?? '')) !== '' ? ' – doporučení: ' . e($t['welcome_from']) : '' ?>. Odečte se sama od první roční platby za edici.</div><?php endif ?>
  <?php if (!empty($t['partner_billing']) && $t['partner_status'] === 'active' && ($bp = partner_row((int) $t['partner_id']))): ?>
  <div class="callout">Web Vám zajišťuje <strong>správcovská firma <?= e($bp['name']) ?></strong> – edici objednává a prodlužuje ona a za web Vám fakturuje podle Vaší dohody (například jako součást správy). Doplňky níže si můžete objednat sami. <a href="<?= url('/admin/spravce-domu') ?>">Správce domu (firma)</a></div>
  <?php $svjInv = pq("SELECT * FROM partner_svj_invoices WHERE tenant = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 20", [TENANT])->fetchAll(); if ($svjInv): ?>
  <div class="card" id="spravce-faktury"><h2>Faktury od správcovské firmy</h2>
    <table class="table"><thead><tr><th>Číslo</th><th>Období</th><th>Částka</th><th>Splatnost</th><th>Stav</th></tr></thead><tbody>
      <?php foreach ($svjInv as $si): ?><tr><td data-label="Číslo"><a href="<?= url('/admin/predplatne/spravce/' . (int) $si['id']) ?>"><?= e($si['number']) ?></a></td><td data-label="Období"><?= cz_date($si['period_from']) ?> – <?= cz_date($si['period_to']) ?></td>
        <td data-label="Částka"><?= money_czk((int) $si['amount'] + (int) round($si['amount'] * $si['vat_rate'] / 100)) ?></td><td data-label="Splatnost"><?= cz_date($si['due']) ?></td><td data-label="Stav"><?= e(PARTNER_SVJ_STATUS[$si['status']]) ?></td></tr><?php endforeach ?>
    </tbody></table></div>
  <?php endif ?>
  <?php endif ?>
  <?php if ($state['mode'] === 'free'): ?>
    <p class="lead">Tento web běží bez placení – provoz je domluven přímo s provozovatelem služby.</p>
  <?php else: ?>
  <div class="card bill-state bill-<?= e($state['mode']) ?>">
    <h2>Edice <?= e(EDITIONS[$edition]) ?></h2>
    <?php if ($state['mode'] === 'basic'): ?>
      <p>Web běží zdarma a bez časového omezení. Platí pro něj limity níže; funkce vyšších edic si můžete každou na <?= PLAN_TRIAL_DAYS ?> dní vyzkoušet.<?= $state['until'] !== '' ? ' Placená edice skončila ' . cz_date($state['until']) . ' – nic jsme nesmazali.' : '' ?></p>
    <?php elseif ($state['mode'] === 'trial'): ?>
      <p>Váš web má edici <?= e(EDITIONS[$edition]) ?> na zkoušku do <strong><?= cz_date($state['until']) ?></strong> (ještě <?= $state['days'] ?> dní). Potom přejde na edici Zdarma – poběží dál, jen s jejími limity.</p>
    <?php elseif ($state['mode'] === 'paid'): ?>
      <p>Zaplaceno do <strong><?= cz_date($state['until']) ?></strong> (ještě <?= $state['days'] ?> dní).</p>
      <?php if (!empty($t['auto_renew'])): ?>
      <div class="renew-box"><p><strong>Předplatné se prodlužuje automaticky.</strong> Před koncem období Vám připravíme zálohovou fakturu na další rok a pošleme upozornění e-mailem. Nic se nestrhává bez Vás – platíte převodem.</p>
        <form method="post" action="<?= url('/admin/predplatne/prodluzovani') ?>" data-confirm="Vypnout automatické prodlužování? Edice doběhne do <?= cz_date($state['until']) ?> a potom web přejde na edici Zdarma."><?= csrf_field() ?><input type="hidden" name="action" value="off"><button class="btn btn-small btn-ghost" type="submit">Zrušit prodlužování</button></form></div>
      <?php else: ?>
      <div class="renew-box is-off"><p><strong>Automatické prodlužování je vypnuté.</strong> Edice doběhne do <?= cz_date($state['until']) ?> a potom web přejde na edici Zdarma. Nic se nemaže.<?= ($t['period'] ?? 'year') === 'month' ? ' Nezapomeňte zrušit trvalý příkaz ve své bance.' : '' ?></p>
        <form method="post" action="<?= url('/admin/predplatne/prodluzovani') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="on"><button class="btn btn-small" type="submit">Znovu zapnout prodlužování</button></form></div>
      <?php endif ?>
    <?php else: ?>
      <p>Předplatné skončilo <strong><?= cz_date($state['until']) ?></strong>. Web zatím běží beze změny; bez úhrady přejde za <?= max(0, pset_int('grace_days', 0, 365) + $state['days']) ?> dní na edici Zdarma. Nic se nemaže.</p>
    <?php endif ?>
    <ul class="usage">
      <?php foreach ($usage as $k => $u): [$label, $unit] = PLAN_LIMITS[$k]; if ($k === 'ai' && !ai_configured()) { continue; } $pct = $u['limit'] ? min(100, (int) round(100 * $u['used'] / $u['limit'])) : 0; ?>
      <li<?= $u['limit'] && $pct >= 100 ? ' class="is-full"' : ($u['limit'] && $pct >= 80 ? ' class="is-near"' : '') ?>><span><?= e($label) ?></span>
        <strong><?= number_format($u['used'], 0, ',', "\u{a0}") ?><?= $u['limit'] ? ' z ' . number_format($u['limit'], 0, ',', "\u{a0}") : '' ?><?= $unit !== '' ? ' ' . $unit : '' ?><?= $u['limit'] ? '' : ($k === 'ai' ? ' <small class="muted">· jen za <a href="#ai-kredity">AI kredity</a></small>' : ' <small class="muted">· bez omezení</small>') ?></strong>
        <?php if ($u['limit']): ?><progress class="bar" value="<?= min($u['used'], $u['limit']) ?>" max="<?= $u['limit'] ?>"></progress><?php endif ?></li>
      <?php endforeach ?>
    </ul>
    <p class="hint">Po dosažení limitu web běží dál a nic se nemaže – jen nejde přidat další účet, odeslat další hromadný e-mail nebo nahrát další soubor.</p>
  </div>

  <?php if ($deleteOn && $deleteOn <= date('Y-m-d', strtotime('+30 day'))): ?><div class="flash flash-info">Na web se dlouho nikdo nepřihlásil. Nepoužívané weby v edici Zdarma mažeme – tento by byl smazán <strong><?= cz_date($deleteOn) ?></strong>. Vaše přihlášení lhůtu právě vynulovalo.</div><?php endif ?>

  <?php if ($payment): ?>
  <div class="card" id="platba">
    <h2>Platba za edici <?= e(EDITIONS[$payment['item']] ?? 'Standard') ?> na 1 rok</h2>
    <?php if ($payment['status'] === 'claimed'): ?><div class="flash flash-info">Platbu jste nahlásili jako odeslanou <?= cz_datetime($payment['claimed_at']) ?>. Čeká na potvrzení provozovatelem – obvykle do dvou pracovních dnů.</div><?php endif ?>
    <?php if ($missing = invoice_missing($t)): ?><div class="callout">Na faktuře zatím chybí <strong><?= e(implode(' a ', $missing)) ?></strong> společenství. Doplňte údaje před zaplacením, ať Vám fakturu přijme účetní. <a href="<?= url('/admin/nastaveni') ?>">Doplnit údaje domu</a></div><?php endif ?>
    <?php if ($iban): $payAcc = str_starts_with(strtoupper(trim(pset('account'))), 'CZ') ? $iban : pset('account'); ?>
    <div class="pay-how">
    <div class="pay pay-how-body">
      <div class="pay-qr"><?= $qr ?><small>Načtěte v bankovní aplikaci</small></div>
      <dl class="pay-data">
        <dt>Částka</dt><dd><strong><?= pay_money($payment) ?></strong><?= pay_vat_hint($payment) ?></dd>
        <dt>Číslo účtu</dt><dd><?= e($payAcc) ?></dd>
        <dt>IBAN</dt><dd><?= e(trim(chunk_split($iban, 4, ' '))) ?></dd>
        <dt>Variabilní symbol</dt><dd><code><?= e($payment['vs']) ?></code></dd>
        <?php if (pset('recipient') !== ''): ?><dt>Příjemce</dt><dd><?= e(pset('recipient')) ?></dd><?php endif ?>
      </dl>
    </div>
    <?php /* Na telefonu nejde QR kód načíst z téhož displeje: uloží se jako obrázek, nebo se údaje zkopírují (stejně jako u plateb vlastníků) */ ?>
    <div class="pay-phone">
      <button class="btn<?= $payment['status'] === 'claimed' ? ' btn-ghost' : '' ?>" type="button" data-pay-qr-save="qr-platba-<?= e($payment['vs']) ?>.png">Uložit QR kód do telefonu</button>
      <button class="btn btn-ghost" type="button" data-copy="<?= e(pay_copy_all_text($payAcc, (float) pay_total($payment), $payment['vs'])) ?>">Zkopírovat vše</button>
      <p class="hint">V aplikaci banky zvolte QR platbu a uložený obrázek načtěte z galerie.</p>
    </div>
    </div>
    <?php if ((int) ($payment['discount'] ?? 0) > 0): ?><p class="flash flash-ok">Od ceny je odečten kredit <?= money_czk((int) $payment['discount']) ?>.</p><?php endif ?>
    <p class="hint">Platba se páruje podle variabilního symbolu. <?= (int) $payment['amount'] < edition_price((string) ($payment['item'] ?? 'standard'), $t) ? 'Částka je snížená o nevyčerpanou část dosavadní edice. ' : '' ?><?= ($payment['item'] ?? '') === $edition && $state['mode'] === 'paid' ? 'Po připsání platby edici prodloužíme o rok od ' . cz_date(date('Y-m-d', strtotime($state['until'] . ' +1 day'))) . '.'
      : (billing_trial_until($t, (string) $payment['item']) !== '' ? e(billing_start_text($t, (string) $payment['item'])) : 'Edici zapneme po připsání platby na účet, na rok ode dne připsání.') ?></p>
    <?php else: ?>
      <p>Částka: <strong><?= pay_money($payment) ?></strong><?= pay_vat_hint($payment) ?>, variabilní symbol <code><?= e($payment['vs']) ?></code>.</p>
      <p>Platební údaje Vám provozovatel pošle e-mailem<?= pset('contact_email') !== '' ? ' – případně napište na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>' : '' ?>.</p>
    <?php endif ?>
    <div class="actions"><?php if ($payment['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/zaplaceno') ?>"><?= csrf_field() ?><button class="btn" type="submit">Platbu jsem odeslal(a)</button></form><?php endif ?>
      <a class="btn btn-ghost" href="<?= url('/admin/predplatne/doklad/' . $payment['id']) ?>">Zálohová faktura k tisku</a>
      <?php if ($payment['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/edice') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit objednávku</button></form><?php endif ?></div>
    <?php if ($payAddons = payment_addons($payment)): ?><p class="hint">Faktura obsahuje i doplňky k předplatnému: <?= e(implode(', ', array_map(fn($a) => $a['name'] . ' ' . money_czk((int) $a['price']), $payAddons))) ?><?= (int) ($payment['vat_rate'] ?? 0) > 0 ? ' (ceny bez DPH)' : '' ?>.</p><?php endif ?>
  </div>
  <?php endif ?>
  <?php require __DIR__ . '/../ext/credit/addons_card.php'; /* doplňky k předplatnému (sledování katastru…) */ ?>

  <div class="card" id="edice">
    <h2>Edice</h2>
    <?php $edView = 'admin'; require __DIR__ . '/../platform/_editions.php'; ?>
    <p class="vat-note"><?= e(vat_note()) ?></p>
  </div>

  <details class="card" id="funkce">
    <summary><h2>Funkce vyšších edic</h2></summary>
    <p class="muted">Každou funkci si můžete jednou na <?= PLAN_TRIAL_DAYS ?> dní zdarma vyzkoušet. Po skončení zkoušky zůstane vše, co jste do ní zapsali, uložené a viditelné – jen už nepůjde nic přidávat ani měnit, dokud nepřejdete na edici, která funkci obsahuje. Tlačítko „Vyzkoušet <?= PLAN_TRIAL_DAYS ?> dní“ tady zapne na zkoušku jen tu jednu funkci; „Vyzkoušet <?= PLAN_TRIAL_DAYS ?> dní zdarma“ u edice výše zapne na zkoušku celou edici se všemi jejími funkcemi.</p>
    <ul class="plan-features">
      <?php foreach (PLAN_FEATURES as $fk => [$min, $fname, $fdesc]): $st = plan_state($fk); $tr = plan_trials()[$fk] ?? null; ?>
      <li><div><strong><?= e($fname) ?></strong> <span class="tag"><?= e(EDITIONS[$min]) ?></span><p><?= e($fdesc) ?></p></div>
        <?php if ($st === 'on'): ?><span class="status status-done">v edici</span>
        <?php elseif ($st === 'trial'): ?><span class="status status-in_progress">zkouška do <?= cz_date($tr['ends']) ?></span>
        <?php elseif ($st === 'expired'): ?><span class="status status-new">zkouška skončila <?= cz_date($tr['ends']) ?></span>
        <?php else: ?><form method="post" action="<?= url('/admin/predplatne/zkusit') ?>"><?= csrf_field() ?><input type="hidden" name="feature" value="<?= e($fk) ?>"><button class="btn btn-small btn-ghost" type="submit">Vyzkoušet <?= PLAN_TRIAL_DAYS ?> dní</button></form><?php endif ?></li>
      <?php endforeach ?>
    </ul>
  </details>

  <?php $rwd = pset_int('referral_reward', 0, 100000); if ($rwd && empty($t['demo'])): $rwdWelcome = pset_int('referral_welcome', 0, 100000); ?>
  <div class="card" id="doporuceni">
    <h2>Doporučení a kredity</h2>
    <p>Pošlete svůj odkaz jinému společenství. Když si potom zaplatí edici, <strong>dostanete <?= money_czk($rwd) ?> do kreditu služeb</strong><?= $rwdWelcome ? ' a oni také ' . money_czk($rwdWelcome) : '' ?> – na AI, kontroly katastru, SMS a další služby (<a href="<?= url('/admin/kredit') ?>">Kredit služeb</a>). Odměny se sčítají, počet doporučení není omezený.</p>
    <ul class="ref-stats">
      <li><strong><?= $ref['clicks'] ?></strong><span>otevření odkazu</span></li>
      <li><strong><?= $ref['registered'] ?></strong><span>registrací</span></li>
      <li><strong><?= $ref['converted'] ?></strong><span>platících</span></li>
      <li class="is-credit"><strong><?= money_czk($ref['earned']) ?></strong><span>získáno celkem</span></li>
    </ul>
    <?php if ($ref['credit'] > 0): ?><p class="flash flash-ok">Dřívější odměna <?= money_czk($ref['credit']) ?> se odečte od příští roční platby za edici<?= $state['mode'] === 'paid' ? ' – tedy při prodloužení po ' . cz_date($state['until']) : '' ?>.</p><?php endif ?>
    <label>Váš odkaz pro doporučení <input type="text" value="<?= e($refLink) ?>" readonly data-select-all></label>
    <p class="actions"><button class="btn btn-small" type="button" data-copy="<?= e($refLink) ?>">Zkopírovat odkaz</button>
      <a class="btn btn-small btn-ghost" href="mailto:?subject=<?= rawurlencode('Web pro naše společenství – doporučení') ?>&amp;body=<?= rawurlencode("Dobrý den,\n\npro web našeho společenství používáme tuto službu a jsme s ní spokojení. Základní web je zdarma:\n" . $refLink . "\n\nS pozdravem") ?>">Poslat e-mailem</a></p>
    <h3>Vaše doporučení</h3>
    <?php if (!$ref['rows']): ?><p class="empty">Zatím se přes Váš odkaz nikdo nezaregistroval.</p><?php else: ?>
    <table class="table"><thead><tr><th>Společenství</th><th>Registrace</th><th>Stav</th><th>Kredit</th></tr></thead><tbody>
      <?php foreach ($ref['rows'] as $r): [$stLabel, $stClass] = REFERRAL_STATES[$r['state']]; ?>
      <tr><td data-label="Společenství"><?= e($r['referred_name'] !== '' ? $r['referred_name'] : $r['referred']) ?></td><td data-label="Registrace"><?= cz_date($r['created_at']) ?></td>
        <td data-label="Stav"><span class="status status-<?= $stClass ?>"><?= e($stLabel) ?></span><?= $r['note'] !== '' ? '<br><small class="muted">' . e($r['note']) . '</small>' : '' ?></td>
        <td data-label="Kredit"><?= $r['state'] === 'converted' ? '<strong>+ ' . money_czk((int) $r['amount']) . '</strong><br><small class="muted">' . cz_date($r['rewarded_at']) . '</small>' : ($r['state'] === 'gone' ? '<span class="muted">–</span>' : '<span class="muted">' . money_czk($rwd) . ' po zaplacení</span>') ?></td></tr>
      <?php endforeach ?>
    </tbody></table>
    <?php endif ?>
    <p class="hint"><a href="<?= e(platform_url('/doporuceni')) ?>">Jak doporučení funguje a podmínky</a>. Kredit získáte, jakmile doporučené společenství poprvé zaplatí roční edici, za každé jednou. Celkem jste získali <?= money_czk($ref['earned']) ?>, z toho uplatnili <?= money_czk($ref['used']) ?>. Kredit se nevyplácí v penězích.</p>
  </div>
  <?php endif ?>

  <div class="card" id="uloziste">
    <h2>Úložiště dokumentů</h2>
    <?php $stUsed = $usage['storage']['used']; $stLimit = $usage['storage']['limit']; $stExtra = storage_extra_mb($t); $packMb = pset_int('storage_pack_mb', 1, 100000); $packPrice = pset_int('price_storage', 0, 1000000); ?>
    <p>Využito <strong><?= number_format($stUsed, 0, ',', "\u{a0}") ?> MB<?= $stLimit ? ' z ' . number_format($stLimit, 0, ',', "\u{a0}") . ' MB' : '' ?></strong><?= $stLimit ? '' : ' – bez omezení' ?><?= $stExtra ? ' (edice ' . ($stLimit - $stExtra) . ' MB + ' . $stExtra . ' MB navíc do ' . cz_date($t['storage_until']) . ')' : '' ?>.</p>
    <?php if ($stLimit): ?><progress class="bar bar-wide" value="<?= min($stUsed, $stLimit) ?>" max="<?= $stLimit ?>"></progress><?php endif ?>
    <?php if ($storagePayment): $sp = $storagePayment; ?>
      <h3>Platba za <?= (int) $sp['item'] ?> MB navíc na 1 rok</h3>
      <?php if ($sp['status'] === 'claimed'): ?><div class="flash flash-info">Platbu jste nahlásili jako odeslanou <?= cz_datetime($sp['claimed_at']) ?>. Čeká na potvrzení provozovatelem.</div><?php endif ?>
      <div class="pay"><?php if ($storageQr): ?><div class="pay-qr"><?= $storageQr ?><small>Načtěte v bankovní aplikaci</small></div><?php endif ?>
        <dl class="pay-data"><dt>Částka</dt><dd><strong><?= pay_money($sp) ?></strong><?= pay_vat_hint($sp) ?></dd><?php if ($iban): ?><dt>Číslo účtu</dt><dd><?= e(pset('account')) ?></dd><?php endif ?><dt>Variabilní symbol</dt><dd><code><?= e($sp['vs']) ?></code></dd></dl></div>
      <div class="actions">
        <?php if ($sp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/uloziste') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><button class="btn" type="submit">Platbu za úložiště jsem odeslal(a)</button></form><?php endif ?>
        <a class="btn btn-ghost" href="<?= url('/admin/predplatne/doklad/' . $sp['id']) ?>">Zálohová faktura k tisku</a>
        <?php if ($sp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/uloziste') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit objednávku</button></form><?php endif ?>
      </div>
    <?php elseif ($stLimit && $packPrice): ?>
      <p><strong>Potřebujete víc místa?</strong> Přikupte si úložiště navíc: <?= $packMb ?> MB za <?= money_czk($packPrice) ?> ročně, v kterékoli edici.<?= $edition !== 'premium' ? ' Vyšší edice má úložiště větší (' . implode(', ', array_map(fn($e) => EDITIONS[$e] . ' ' . pset_int('lim_' . $e . '_storage', 0, 10000000) . ' MB', array_slice(['standard', 'premium'], $edition === 'free' ? 0 : 1))) . ').' : '' ?></p>
      <form method="post" action="<?= url('/admin/predplatne/uloziste') ?>" class="storage-order"><?= csrf_field() ?><input type="hidden" name="action" value="order">
        <label>Kolik místa navíc <select name="packs"><?php foreach ([1, 2, 4, 10] as $n): ?><option value="<?= $n ?>">+ <?= number_format($n * $packMb, 0, ',', "\u{a0}") ?> MB · <?= money_czk($n * $packPrice) ?> / rok</option><?php endforeach ?></select></label>
        <button class="btn" type="submit">Objednat úložiště navíc</button></form>
      <?php if ($stExtra): ?><p class="hint">Nová objednávka nahradí dosavadní balíček (<?= $stExtra ?> MB do <?= cz_date($t['storage_until']) ?>) a platí rok od připsání platby.</p><?php endif ?>
    <?php endif ?>
  </div>

  <div class="card" id="ai-kredity">
    <h2>AI</h2>
    <?php $aiLimit = (int) ai_settings()['limit']; $aiUsed = ai_used(); $credits = ai_credits(); $spent = ai_month_spent_czk(); ?>
    <p><?php if ($aiLimit): ?>V ceně edice je <strong><?= $aiLimit ?></strong> použití AI měsíčně – tento měsíc využito <strong><?= min($aiUsed, $aiLimit) ?> z <?= $aiLimit ?></strong>.<?php else: ?>AI se platí z kreditu služeb podle modelu, který jste zvolili v <a href="<?= url('/admin/nastaveni') ?>#ai-model">Nastavení webu → Umělá inteligence</a> (teď <?= e(AI_MODELS[ai_settings()['model']][0] ?? ai_settings()['model']) ?>).<?php endif ?>
      Kredit služeb: <strong><?= number_format($credits, 0, ',', "\u{a0}") ?> Kč</strong><?= $spent > 0 ? ' · na AI tento měsíc ' . e(number_format($spent, 2, ',', "\u{a0}")) . "\u{a0}Kč" : '' ?>.</p>
    <?php if ($aiLimit): ?><progress class="bar bar-wide" value="<?= min($aiUsed, $aiLimit) ?>" max="<?= $aiLimit ?>"></progress><?php endif ?>
    <p class="hint">Z kreditu služeb (1 kredit = 1 Kč<?= bez_dph() ?>) se u každého použití odečte jeho cena podle zvoleného modelu a délky textu, na haléře<?= $aiLimit ? ' – až se vyčerpají dříve zaplacená použití (obnoví se 1. dne v měsíci)' : '' ?>. Orientačně za běžné použití: <?= e(ai_price_examples()) ?>. Měsíční doporučení autopilota je zdarma a kredit nečerpá.</p>
    <p class="actions"><a class="btn" href="<?= url('/admin/kredit') ?>#dobit">Dobít kredit služeb</a> <a class="btn btn-ghost" href="<?= url('/admin/ai-spotreba') ?>">Spotřeba AI – kdo, kdy a na co</a></p>
    <details class="ai-advice"><summary>Kolik kreditu na AI počítat?</summary>
      <p>Orientační spotřeba:</p>
      <ul><?php foreach (AI_CREDIT_EXAMPLES as [$what, $n]): ?><li><?= e($what) ?>: <strong><?= e($n) ?> kredity</strong></li><?php endforeach ?></ul>
      <p>Na běžný provoz doporučujeme:</p>
      <ul><?php foreach (AI_CREDIT_ADVICE as [$who, $how]): ?><li><?= e($who) ?>: <strong><?= e($how) ?></strong></li><?php endforeach ?></ul>
      <p class="muted">Jde o odhad – skutečná spotřeba závisí na délce textů a dokumentů. Kredit platí 24 měsíců od dobití.</p>
    </details>
    <?php if ($creditsPayment): $cp = $creditsPayment; ?>
      <h3>Dřívější objednávka AI kreditů (<?= money_czk((int) $cp['amount']) ?>)</h3>
      <p class="hint">Po zaplacení se částka připíše do kreditu služeb.</p>
      <?php if ($cp['status'] === 'claimed'): ?><div class="flash flash-info">Platbu jste nahlásili jako odeslanou <?= cz_datetime($cp['claimed_at']) ?>. Čeká na potvrzení provozovatelem.</div><?php endif ?>
      <div class="pay"><?php if ($creditsQr): ?><div class="pay-qr"><?= $creditsQr ?><small>Načtěte v bankovní aplikaci</small></div><?php endif ?>
        <dl class="pay-data"><dt>Částka</dt><dd><strong><?= pay_money($cp) ?></strong><?= pay_vat_hint($cp) ?></dd><?php if ($iban): ?><dt>Číslo účtu</dt><dd><?= e(pset('account')) ?></dd><?php endif ?><dt>Variabilní symbol</dt><dd><code><?= e($cp['vs']) ?></code></dd></dl></div>
      <div class="actions">
        <?php if ($cp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/ai-kredity') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><button class="btn" type="submit">Platbu jsem odeslal(a)</button></form><?php endif ?>
        <?php if ($cp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/ai-kredity') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit objednávku</button></form><?php endif ?>
      </div>
    <?php endif ?>
  </div>

  <?php $migratedOn = function_exists('tenant_migrated') ? tenant_migrated(TENANT) : ''; if ($migratedOn === '' || ($migration && in_array($migration['status'], ['ordered', 'paid'], true))): ?>
  <div class="card" id="prevod">
    <h2>Převod obsahu ze starého webu</h2>
    <?php $mf = $_SESSION['migration_form'] ?? []; $price = function_exists('migration_price') ? migration_price(tenant_row(TENANT)) : pset_int('price_migration', 0, 1000000); ?>
    <?php if ($migration && $migration['status'] !== 'done'): $mp = $migrationPayment; ?>
      <p>Objednávka převodu z <strong><?= e(migration_source($migration)) ?></strong> ze dne <?= cz_date($migration['created_at']) ?>: <span class="status status-<?= $migration['status'] === 'paid' ? 'in_progress' : 'new' ?>"><?= $migration['status'] === 'paid' && !(int) ($mp['amount'] ?? 0) ? 'pracujeme na převodu' : e(MIGRATION_STATUS[$migration['status']]) ?></span></p>
      <p class="muted">Převádíme: <?= e(implode(', ', array_map(fn($k) => mb_strtolower(MIGRATION_SCOPE[$k] ?? $k), array_filter(explode(',', $migration['scope']))))) ?>. Kontakt: <?= e($migration['contact_name']) ?>, <?= e($migration['contact_email']) ?>.</p>
      <?php if ($migration['status'] === 'paid'): ?><p><?= (int) ($mp['amount'] ?? 0) ? 'Platbu jsme přijali. ' : '' ?>Převod bývá hotový do 5 pracovních dnů; kdybychom něco potřebovali, ozveme se na uvedený e-mail. Starý web neměníme ani nerušíme.</p>
      <?php elseif ($mp): ?>
        <?php if ($mp['status'] === 'claimed'): ?><div class="flash flash-info">Platbu jste nahlásili jako odeslanou <?= cz_datetime($mp['claimed_at']) ?>. Čeká na potvrzení provozovatelem.</div><?php endif ?>
        <div class="pay">
          <?php if ($migrationQr): ?><div class="pay-qr"><?= $migrationQr ?><small>Načtěte v bankovní aplikaci</small></div><?php endif ?>
          <dl class="pay-data"><dt>Částka</dt><dd><strong><?= pay_money($mp) ?></strong><?= pay_vat_hint($mp) ?> <small class="muted">jednorázově</small></dd><?php if ($iban): ?><dt>Číslo účtu</dt><dd><?= e(pset('account')) ?></dd><?php endif ?><dt>Variabilní symbol</dt><dd><code><?= e($mp['vs']) ?></code></dd></dl>
        </div>
        <?php if (!$iban): ?><p>Platební údaje Vám provozovatel pošle e-mailem.</p><?php endif ?>
        <div class="actions">
          <?php if ($mp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/prevod') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><button class="btn" type="submit">Platbu za převod jsem odeslal(a)</button></form><?php endif ?>
          <a class="btn btn-ghost" href="<?= url('/admin/predplatne/doklad/' . $mp['id']) ?>">Zálohová faktura k tisku</a>
          <?php if ($mp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/prevod') ?>" data-confirm="Zrušit objednávku převodu?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit objednávku</button></form><?php endif ?>
        </div>
      <?php endif ?>
    <?php else: ?>
      <?php if ($migration): ?><div class="flash flash-ok">Převod z <?= e(migration_source($migration)) ?> byl dokončen <?= cz_date($migration['done_at']) ?>.<?= $migration['done_note'] !== '' ? ' ' . e($migration['done_note']) : '' ?></div><?php endif ?>
      <?php if (function_exists('migration_allowed') && !migration_allowed(tenant_row(TENANT))): ?>
      <p>Máte obsah na starém webu (Webnode, Wix, WordPress, vlastní stránky)? V edici Zdarma si ho převedete sami s AI asistentem, kterého už používáte (např. Claude nebo ChatGPT): na stránce <a href="<?= url('/admin/prevod') ?>">Převod ze starého webu</a> je postup krok za krokem. U nás za to nic neplatíte ani se nečerpá kredit služeb. Převod za Vás děláme v zaplacených edicích Standard a Premium, v ceně.</p>
      <?php else: ?>
      <p>Máte obsah na starém webu (Webnode, Wix, WordPress, vlastní stránky)? Přeneseme ho za Vás<?= letter_origin(TENANT) ? ' <strong>zdarma</strong>' : ' – ve Vaší edici <strong>v ceně</strong>' ?>.</p>
      <div class="req-box">
        <strong>Co k převodu potřebujeme</strong>
        <ol>
          <li><strong>Adresu starého webu</strong> a informaci, zda je obsah veřejně vidět. Je-li část za přihlášením, domluvíme přístup e-mailem – hesla do formuláře nepište.</li>
          <li><strong>Co převést</strong> – aktuality, dokumenty, kontakty, texty stránek, fotografie.</li>
          <li><strong>Potvrzení, že společenství má k obsahu práva</strong> a s převodem souhlasí. U dokumentů s osobními údaji (zápisy, seznamy vlastníků) nám napište, které mají být jen pro přihlášené.</li>
          <li><strong>Kontaktní osobu</strong>, které se můžeme zeptat, když si nebudeme jistí.</li>
          <?php if ($price > 0): ?><li><strong>Úhradu <?= money_czk($price) ?></strong> převodem na zálohovou fakturu s QR kódem. Pracovat začneme po připsání platby.</li><?php endif ?>
        </ol>
        <p class="hint">Převod bývá hotový do 5 pracovních dnů od <?= $price > 0 ? 'připsání platby a ' : '' ?>dodání podkladů. Starý web neměníme ani nerušíme. Nepřevádíme účty uživatelů a hesla, diskuze, formuláře ani vzhled starého webu. Převedené dokumenty se počítají do limitu úložiště Vaší edice<?= plan_limit('storage') ? ' (' . plan_limit('storage') . ' MB)' : '' ?>.</p>
      </div>
      <form method="post" action="<?= url('/admin/predplatne/prevod') ?>" class="form" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="order">
        <label>Adresa starého webu <input type="text" name="url" value="<?= e($mf['url'] ?? '') ?>" placeholder="https://svj-zahradni.webnode.cz" maxlength="300" inputmode="url" autocomplete="off"> <small>Nemáte starý web, jen export z portálu správcovské firmy (např. INTEGRI)? Nechte prázdné a přiložte export níže.</small></label>
        <fieldset class="checks"><legend>Export nebo záloha (nepovinné)</legend>
          <label>Soubor (ZIP, Excel, PDF…, nejvýše <?= e(ini_get('upload_max_filesize')) ?>) <input type="file" name="export" accept="<?= e('.' . implode(',.', MIGRATION_EXPORT_EXT)) ?>"></label>
          <label>nebo odkaz ke stažení (OneDrive, Google Disk, Úschovna…) <input type="url" name="export_url" value="<?= e($mf['export_url'] ?? '') ?>" maxlength="500" placeholder="https://…"></label>
          <p class="hint">Export uvidí jen provozovatel služby; po dokončení převodu ho smažeme. Hesla do něj nedávejte.</p>
        </fieldset>
        <fieldset class="checks"><legend>Co chcete převést</legend>
          <?php foreach (MIGRATION_SCOPE as $sk => $sl): ?><label class="check"><input type="checkbox" name="scope[]" value="<?= $sk ?>"<?= in_array($sk, $mf['scope_list'] ?? ['aktuality', 'dokumenty', 'kontakty'], true) ? ' checked' : '' ?>> <span><?= e($sl) ?></span></label><?php endforeach ?>
        </fieldset>
        <fieldset class="checks"><legend>Jak se k obsahu dostaneme</legend>
          <?php foreach (MIGRATION_ACCESS as $ak => $al): ?><label class="check"><input type="radio" name="access" value="<?= $ak ?>"<?= ($mf['access'] ?? 'public') === $ak ? ' checked' : '' ?> required> <span><?= e($al) ?></span></label><?php endforeach ?>
        </fieldset>
        <label>Poznámka (nepovinné) <textarea name="note" rows="3" maxlength="2000" placeholder="Např. zápisy ze shromáždění jen pro přihlášené, aktuality starší než 2 roky nepřevádět…"><?= e($mf['note'] ?? '') ?></textarea></label>
        <div class="form-row">
          <label>Kontaktní osoba <input type="text" name="contact_name" value="<?= e($mf['contact_name'] ?? user()['name']) ?>" required maxlength="120"></label>
          <label>E-mail <input type="email" name="contact_email" value="<?= e($mf['contact_email'] ?? user()['email']) ?>" required></label>
          <label>Telefon (nepovinné) <input type="tel" name="contact_phone" value="<?= e($mf['contact_phone'] ?? '') ?>" maxlength="40"></label>
        </div>
        <label class="check"><input type="checkbox" name="rights" required> <span>Potvrzuji, že společenství má k obsahu starého webu práva a s jeho převodem souhlasí.</span></label>
        <div class="actions"><button class="btn" type="submit"><?= $price > 0 ? 'Objednat převod za ' . money_czk($price) : 'Požádat o převod' ?></button></div>
      </form>
      <?php endif ?>
    <?php endif ?>
  </div>
  <?php else: ?>
  <div class="card" id="prevod">
    <h2>Obsah ze starého webu</h2>
    <p><span class="status status-done">Převedeno</span> Obsah ze starého webu je na tomto webu od <?= cz_date($migratedOn) ?>. Kdybyste potřebovali převést ještě jiný web, napište nám přes Podporu webu.</p>
  </div>
  <?php endif ?>


  <?php if ($t['domain_status'] !== ''): // Vlastní doménu už nenabízíme; sekce zůstává jen webům, které ji mají nebo o ni požádaly. ?>
  <div class="card" id="domena">
    <h2>Vlastní doména</h2>
    <?php if ($t['domain_status'] === 'active'): ?>
      <p>Web běží na vlastní doméně <strong><a href="https://<?= e($t['custom_domain']) ?>"><?= e($t['custom_domain']) ?></a></strong><?= $t['domain_until'] !== '' ? ', zaplaceno do ' . cz_date($t['domain_until']) : '' ?>. Adresa <?= e(tenant_address($t['slug'])) ?> funguje dál.</p>
    <?php elseif ($t['domain_status'] === 'requested'): ?>
      <p>Žádost o doménu <strong><?= e($t['domain_request']) ?></strong> je odeslaná. <?= $t['domain_until'] !== '' ? 'Platbu jsme přijali; doménu zprovozňujeme a dáme Vám vědět e-mailem.' : 'Po přijetí platby ji zprovozníme, obvykle do několika pracovních dnů.' ?></p>
      <?php if (pset('domain_dns') !== ''): ?><div class="callout"><strong>Pokud doménu už vlastníte,</strong> nastavte u svého registrátora: <div class="prose"><?= format_text(pset('domain_dns')) ?></div></div><?php endif ?>
    <?php elseif ($edition === 'free'): ?>
      <p>Web může běžet na Vaší vlastní adrese, například <strong>svj-zahradni.cz</strong>. Vlastní doména je k dispozici od edice Standard (příplatek <?= money_czk(pset_int('price_domain', 0, 1000000)) ?> ročně) – ve Standardu i v Premium.</p>
    <?php else: ?>
      <p>Web může běžet na Vaší vlastní adrese, například <strong>svj-zahradni.cz</strong>, za <?= money_czk(pset_int('price_domain', 0, 1000000)) ?> ročně. Doménu Vám zaregistrujeme, nebo připojíme tu, kterou už máte. Správa webu se nemění – jen adresa.</p>
      <form method="post" action="<?= url('/admin/predplatne/domena') ?>" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="request">
        <label>Požadovaná doména <input type="text" name="domain" placeholder="svj-zahradni.cz" required maxlength="100" autocomplete="off"></label>
        <label class="check"><input type="radio" name="own" value="0" checked> <span>Doménu ještě nemáme <small>Ověříme, zda je volná, a zaregistrujeme ji pro Vaše společenství.</small></span></label>
        <label class="check"><input type="radio" name="own" value="1"> <span>Doménu už máme <small>Po zaplacení Vám pošleme, co nastavit u Vašeho registrátora.</small></span></label>
        <div class="actions"><button class="btn" type="submit">Požádat o vlastní doménu</button></div>
      </form>
    <?php endif ?>
    <?php if ($t['domain_status'] !== ''): $certDomain = $t['custom_domain'] !== '' ? $t['custom_domain'] : $t['domain_request']; ?>
    <details class="cert-box"<?= $certInfo && $certInfo['days'] <= 21 ? ' open' : '' ?>>
      <summary>Vlastní certifikát HTTPS <?= $certInfo ? '<span class="status status-' . ($certInfo['days'] < 0 ? 'new' : ($certInfo['days'] <= 21 ? 'in_progress' : 'done')) . '">' . ($certInfo['days'] < 0 ? 'neplatný' : 'platí do ' . cz_date($certInfo['valid_to'])) . '</span>' : '<small class="muted">nepovinné</small>' ?></summary>
      <p class="hint">Certifikát pro Vaši doménu obvykle zajistíme sami a nemusíte nic nahrávat. Vlastní nahrajte jen tehdy, když ho Vaše společenství už má (například od poskytovatele domény).</p>
      <?php if ($certInfo): ?><p>Nahraný certifikát: vydal <?= e($certInfo['issuer'] !== '' ? $certInfo['issuer'] : 'neznámý vydavatel') ?>, platí do <strong><?= cz_date($certInfo['valid_to']) ?></strong><?= $certInfo['self_signed'] ? ' · podepsaný sám sebou' : '' ?>.</p><?php endif ?>
      <form method="post" action="<?= url('/admin/predplatne/certifikat') ?>" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?>
        <label>Certifikát pro <?= e($certDomain) ?> (soubor .pem nebo .crt, celý řetězec) <input type="file" name="cert_file" accept=".pem,.crt,.cer,.txt" required></label>
        <label>Soukromý klíč (soubor .key nebo .pem, bez hesla) <input type="file" name="key_file" accept=".pem,.key,.txt" required></label>
        <p class="hint">Soukromý klíč se uloží jen na serveru, nikde se nezobrazuje a nejde stáhnout. Před uložením ověříme, že patří k certifikátu, že je certifikát pro tuto doménu a že platí.</p>
        <div class="actions"><button class="btn btn-small" type="submit"><?= $certInfo ? 'Nahrát nový certifikát' : 'Nahrát certifikát' ?></button></div>
      </form>
      <?php if ($certInfo): ?><form method="post" action="<?= url('/admin/predplatne/certifikat') ?>" data-confirm="Odebrat nahraný certifikát?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><button class="link-danger" type="submit">Odebrat certifikát</button></form><?php endif ?>
    </details>
    <?php endif ?>
    <?php if ($domainPayment): $dp = $domainPayment; ?>
      <h3>Platba za doménu <?= e($dp['item']) ?> na 1 rok</h3>
      <?php if ($dp['status'] === 'claimed'): ?><div class="flash flash-info">Platbu jste nahlásili jako odeslanou <?= cz_datetime($dp['claimed_at']) ?>. Čeká na potvrzení provozovatelem.</div><?php endif ?>
      <div class="pay">
        <?php if ($domainQr): ?><div class="pay-qr"><?= $domainQr ?><small>Načtěte v bankovní aplikaci</small></div><?php endif ?>
        <dl class="pay-data"><dt>Částka</dt><dd><strong><?= pay_money($dp) ?></strong><?= pay_vat_hint($dp) ?></dd><?php if ($iban): ?><dt>Číslo účtu</dt><dd><?= e(pset('account')) ?></dd><?php endif ?><dt>Variabilní symbol</dt><dd><code><?= e($dp['vs']) ?></code></dd></dl>
      </div>
      <div class="actions">
        <?php if ($dp['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/domena') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><button class="btn" type="submit">Platbu za doménu jsem odeslal(a)</button></form><?php endif ?>
        <a class="btn btn-ghost" href="<?= url('/admin/predplatne/doklad/' . $dp['id']) ?>">Zálohová faktura k tisku</a>
        <?php if ($dp['status'] === 'pending' && $t['domain_status'] === 'requested'): ?><form method="post" action="<?= url('/admin/predplatne/domena') ?>" data-confirm="Zrušit žádost o vlastní doménu?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit žádost</button></form><?php endif ?>
      </div>
    <?php endif ?>
  </div>
  <?php endif ?>

  <?php if ($aiPayment): $ap = $aiPayment; ?>
  <div class="card" id="ai">
    <h2>Platba za doplněk AI Plus</h2>
    <p class="muted">Doplněk AI Plus už se nenabízí – vyšší počet použití AI je součástí edice Premium. Tuto dříve objednanou platbu můžete dokončit, nebo zrušit.</p>
    <dl class="pay-data"><dt>Částka</dt><dd><strong><?= pay_money($ap) ?></strong><?= pay_vat_hint($ap) ?></dd><dt>Variabilní symbol</dt><dd><code><?= e($ap['vs']) ?></code></dd></dl>
    <div class="actions">
      <?php if ($ap['status'] === 'pending'): ?><form method="post" action="<?= url('/admin/predplatne/ai') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><button class="btn" type="submit">Platbu jsem odeslal(a)</button></form>
      <form method="post" action="<?= url('/admin/predplatne/ai') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit objednávku</button></form><?php endif ?>
    </div>
  </div>
  <?php endif ?>

  <details class="card" id="pripravujeme">
    <summary><h2>Zvažujeme</h2></summary>
    <p class="muted">Tyto funkce zvažujeme nebo připravujeme; na webu zatím nejsou a termín neslibujeme. Klikněte na tu, která Vás zajímá – dozvíte se, co přesně by dělala a jaký problém řeší. Pokud je některá pro Váš dům důležitá, dejte nám na její stránce vědět. Podle zájmu rozhodujeme, čemu se věnovat.</p>
    <ul class="planned">
      <?php foreach (planned_features() as $key => [$name, $desc, $price]): ?>
      <li><a href="<?= url('/admin/predplatne/funkce/' . $key) ?>"><span class="planned-head"><strong><?= e($name) ?></strong> <span class="tag"><?= e(PLANNED_DETAILS[$key]['state'][0] ?? 'zvažujeme') ?></span></span>
        <span class="planned-desc"><?= e($desc) ?></span>
        <span class="planned-foot"><small class="muted"><?= e($price) ?></small><span class="planned-more">Více o funkci</span></span></a></li>
      <?php endforeach ?>
    </ul>
  </details>

  <div class="card card-soft">
    <h2>Další služby</h2>
    <ul class="price-rows">
      <?php foreach (preg_split('/\R/', pset('pricelist')) as $line): if (trim($line) === '') { continue; } [$item, $price] = array_map('trim', explode('|', $line . '|')); ?>
        <li><span><?= e($item) ?></span><strong><?= e($price) ?></strong></li>
      <?php endforeach ?>
    </ul>
    <?php if (pset('contact_email') !== ''): ?><p class="hint">Podporu a úpravy objednáte na <a href="mailto:<?= e(pset('contact_email')) ?>"><?= e(pset('contact_email')) ?></a>.</p><?php endif ?>
  </div>

  <?php if (empty($t['demo']) && empty($GLOBALS['DEMO'])): ?>
  <details class="card danger-zone" id="zrusit"<?= $t['delete_at'] !== '' ? ' open' : '' ?>>
    <summary><h2>Zrušit web a smazat všechna data</h2></summary>
    <?php if ($t['delete_at'] !== ''): ?>
      <div class="flash flash-error">Web bude nenávratně smazán <strong><?= cz_date($t['delete_at']) ?></strong> na žádost: <?= e($t['delete_by']) ?>.</div>
      <p>Do té doby web běží normálně. <a href="<?= url('/admin/zaloha') ?>">Stáhněte si zálohu dat</a>, pokud ji budete chtít mít<?= plan_has('zaloha') ? '' : ' (záloha je součástí placených edic; v edici Zdarma ji lze jednou na ' . PLAN_TRIAL_DAYS . ' dní zdarma zapnout)' ?>.</p>
      <form method="post" action="<?= url('/admin/predplatne/zrusit-web') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn" type="submit">Vzít žádost zpět – web nemazat</button></form>
    <?php else: ?>
      <p>Smaže se celý web společenství: všechny účty, jednotky, dokumenty, hlasování, zprávy i nastavení. <strong>Nejde to vrátit.</strong></p>
      <ul><li>Web se smaže za <?= TENANT_DELETE_WAIT_DAYS ?> dní od žádosti. Do té doby běží normálně a kterýkoli správce webu může žádost vzít zpět.</li>
        <li>Všem správcům webu pošleme e-mail, aby o žádosti věděli.</li>
        <li>Zaplacené předplatné se nevrací; vystavené faktury uchováváme po dobu danou účetními předpisy.</li>
        <li>Nejdřív si <a href="<?= url('/admin/zaloha') ?>">stáhněte zálohu dat</a><?= plan_has('zaloha') ? '' : ' – je součástí placených edic, v edici Zdarma ji lze jednou na ' . PLAN_TRIAL_DAYS . ' dní zdarma zapnout' ?>.</li></ul>
      <form method="post" action="<?= url('/admin/predplatne/zrusit-web') ?>" class="form" data-confirm="Opravdu požádat o smazání celého webu?">
        <?= csrf_field() ?>
        <label>Pro potvrzení opište adresu webu: <strong><?= e($t['slug']) ?></strong> <input type="text" name="confirm" required autocomplete="off" autocapitalize="none"></label>
        <label>Vaše heslo <input type="password" name="password" required autocomplete="current-password"></label>
        <label class="check"><input type="checkbox" name="understand" required> <span>Rozumím, že se smažou všechna data společenství a nepůjde to vrátit.</span></label>
        <div class="actions"><button class="btn btn-danger" type="submit">Požádat o smazání webu</button></div>
      </form>
    <?php endif ?>
  </details>
  <?php endif ?>

  <?php if ($history): ?>
  <h2>Přijaté platby</h2>
  <table class="table"><thead><tr><th>Zaplaceno</th><th>Částka</th><th>Období</th><th>Var. symbol</th><th>Doklad</th></tr></thead><tbody>
    <?php foreach ($history as $p): ?><tr><td data-label="Zaplaceno"><?= cz_date($p['paid_at']) ?></td><td data-label="Částka"><?= pay_money($p) ?></td><td data-label="Období"><?= cz_date($p['period_from']) ?> – <?= cz_date($p['period_to']) ?></td><td data-label="Var. symbol"><?= e($p['vs']) ?><?= ($p['kind'] ?? 'service') === 'service' && isset(EDITIONS[$p['item'] ?? '']) ? '<br><small class="muted">edice ' . EDITIONS[$p['item']] . '</small>' : '' ?><?= ($p['kind'] ?? '') === 'storage' ? '<br><small class="muted">úložiště +' . (int) $p['item'] . ' MB</small>' : (($p['kind'] ?? '') === 'migration' ? '<br><small class="muted">převod obsahu</small>' : (($p['kind'] ?? '') === 'domain' ? '<br><small class="muted">doména ' . e($p['item']) . '</small>' : (($p['kind'] ?? '') === 'ai' ? '<br><small class="muted">AI Plus</small>' : (($p['kind'] ?? '') === 'credit' ? '<br><small class="muted">kredit služeb</small>' : (($p['kind'] ?? '') === 'addon' ? '<br><small class="muted">doplněk</small>' : ''))))) ?></td><td data-label="Doklad"><a href="<?= url('/admin/predplatne/doklad/' . $p['id']) ?>">Faktura <?= e($p['invoice_no']) ?></a><?= $p['status'] === 'storno' ? '<br><a href="' . url('/admin/predplatne/opravny-doklad/' . $p['id']) . '">Opravný doklad ' . e($p['storno_no']) . '</a> <small class="muted">(stornováno)</small>' : '' ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
  <?php endif ?>
</div>
