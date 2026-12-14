<?php /* Modul H: forma shromáždění ve formuláři termínu. $h = hybrid_event(), $jitsi = návrh nové místnosti. */ ?>
<fieldset class="hybrid-fields" data-hybrid-fields>
  <legend>Forma shromáždění</legend>
  <?php foreach (HYBRID_FORMS as $k => $label): ?>
    <label class="check"><input type="radio" name="hybrid_form" value="<?= $k ?>"<?= $h['form'] === $k ? ' checked' : '' ?>> <span><?= e($label) ?></span></label>
  <?php endforeach ?>
  <p class="hint hybrid-inroom-hint"><strong>Prezenční s hlasováním mobilem:</strong> zvolte <em>Prezenční</em> – všichni jsou v sále a žádný videohovor neběží. Kdo má telefon, může hlasovat na webu: u prezence mu zaškrtněte „hlasuje mobilem“, ostatní hlasují kartami. Hybridní a online forma jsou jen pro účast na dálku.</p>
  <?php if (hybrid_free_limit_reached((int) $h['event_id'])): ?><p class="hint"><strong>V edici Zdarma je jedno online nebo hybridní shromáždění v kalendářním roce a to už máte.</strong> Další je v edici Standard a Premium. <a href="<?= url('/admin/predplatne') ?>">Předplatné</a></p>
  <?php elseif (plan_managed() && plan_edition() === 'free' && !hybrid_paid((int) $h['event_id'])): ?><p class="hint">V edici Zdarma je jedno online nebo hybridní shromáždění v kalendářním roce zdarma<?php if (credit_setting('price_online_meeting_free') > 0): ?>; každé další stojí <?= e(credit_money(credit_setting('price_online_meeting_free') * 100)) ?> bez DPH z kreditu služeb<?php else: ?>; další jsou v edici Standard a Premium<?php endif ?>.</p><?php endif ?>
  <?php if (hybrid_paid((int) $h['event_id'])): ?><p class="hint">Online nebo hybridní forma stojí v edici <?= e(EDITIONS[plan_edition()]) ?><?= plan_edition() === 'free' ? ' (první shromáždění v roce už bylo zdarma)' : '' ?> <strong><?= e(credit_money(hybrid_price_h())) ?></strong> bez DPH za shromáždění a platí se z kreditu služeb<?= hybrid_charged((int) $h['event_id']) ? ' – <strong>u tohoto termínu je už zaplacená</strong>' : '' ?>. Přepnete-li zpět na prezenční před začátkem a nikdo se nepřipojí, částka se vrátí. V edici Premium je v ceně.
    <?php if (hybrid_credit_missing((int) $h['event_id'])): ?><br><strong>Kredit nestačí (zůstatek <?= e(credit_money(credit_balance_h(TENANT))) ?>).</strong> <?= credit_topup_link() ?><?php endif ?></p><?php endif ?>
  <div class="hybrid-remote" data-hybrid-remote>
    <label>Odkaz na videohovor
      <input type="url" name="hybrid_video_url" value="<?= e($h['video_url']) ?>" maxlength="500" placeholder="https://meet.jit.si/… nebo odkaz z Teams, Zoomu, Google Meet" inputmode="url"></label>
    <p class="actions"><button class="btn btn-small btn-ghost" type="button" data-jitsi-room="<?= e($jitsi) ?>">Vytvořit místnost Jitsi</button>
      <span class="hint">Jitsi Meet je zdarma. Kdo místnost otevírá (předsedající), se musí přihlásit účtem Google, GitHub nebo Facebook; vlastníci se připojují bez účtu. Místnost dostane náhodný název a odkaz uvidí jen vlastníci, kteří se v den shromáždění připojí na webu.</span></p>
    <label class="check"><input type="checkbox" name="hybrid_statutes" value="1"<?= (int) $h['statutes_ok'] === 1 ? ' checked' : '' ?>>
      <span>Stanovy umožňují účast a hlasování technickými prostředky <small>Povinné. Bez takového ustanovení ve stanovách (§ 1206 odst. 2 občanského zákoníku) se online účast a hlasování nepočítají – shromáždění musí být prezenční.</small></span></label>
    <label>Článek stanov, který to připouští <input type="text" name="hybrid_statutes_ref" value="<?= e($h['statutes_ref'] ?? '') ?>" maxlength="200" placeholder="např. čl. VIII odst. 4 stanov"></label>
    <p class="hint">Pozvánka musí uvést podmínky online účasti a hlasování: jak se připojit, že se totožnost ověřuje přihlášením na web (případně kódem z e-mailu), že online se hlasuje na webu ve vymezeném čase s předvybraným souhlasem, který platí až po potvrzení, a že kdo nepotvrdí nebo není připojen, se počítá jako „zdržel se“ / nepřítomný. Lhůta pozvánky podle stanov, jinak 30 dní.</p>
    <details class="hint"><summary>Vzorové ustanovení stanov</summary>
      <p><?= e(HYBRID_STATUTES_CLAUSE) ?></p>
      <p>Změnu stanov schvaluje shromáždění (obvykle kvalifikovanou většinou podle stanov) a zapisuje se do veřejného rejstříku. Znění si nechte zkontrolovat – web ho jen nabízí jako vzor.</p></details>
    <p class="hint">Na shromáždění se vlastníci připojí na stránce termínu tlačítkem „Připojit se online“ – web je zapíše do prezence a otevře videohovor. O návrzích hlasují na webu, když jim hlasování pustíte v Prezenci na místě. <?= function_exists('help_link') ? help_link('shromazdeni-online') : '' ?></p>
  </div>
</fieldset>
