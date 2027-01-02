<?php /* Co je potřeba. $items = ap_items(), $counts, $on (akce v edici), $ro (kontrolní komise), $calendarYear (0 = nenabízet), $brief (ap_brief()), $briefOn, $briefSet, $summary (návrh shrnutí nebo null), $weekly, $ticketDays,
   $onb (onboarding_summary() po spuštění webu, jinak null), $watch (kokpit_watch()). Rok výboru a Statistiky správy jsou záložky (ADMIN_HUBS). */
$act = $on && !$ro; ?>
<div class="wrap page">
  <header class="page-head"><h1>Co je potřeba</h1>
    <p class="lead">Všechno, co výbor čeká, na jednom místě – sestavené z dat webu (revize, závady, platby, smlouvy, termíny a úkoly). Nic se neodešle, nezaplatí ani nerozhodne samo: každou akci potvrzujete Vy.</p></header>
  <?php if (!$on): ?><div class="flash flash-info">Přehled máte v každé edici. Akce na klepnutí (upomínka, e-mail dodavateli, svolání shromáždění, odložení), týdenní e-mail, roční kalendář a měsíční shrnutí jsou v edici Standard.<?= shop_link(url('/admin/autopilot/akce'), 'Vyzkoušet', ' ') ?></div><?php endif ?>

  <?php if ($briefOn && ($brief || ($items && !$ro))): ?>
  <section class="card ap-offer ap-brief" id="ap-brief" aria-labelledby="ap-brief-h">
    <h2 id="ap-brief-h"><span class="ai-tag">AI</span> Doporučení na tento měsíc</h2>
    <?php if ($brief): ?>
      <div class="ap-brief-text prose"><?= format_text($brief['text']) ?></div>
      <p class="hint">Napsala AI z přehledu níže (<?= e(cz_date(substr($brief['at'], 0, 10))) ?>). Je to jen návrh pořadí – nic samo nedělá a fakta ověřte v položkách.</p>
      <?php $redo = ap_brief_redo_left($brief); if (!$ro && $act && $redo): ?><form method="post" action="<?= url('/admin/autopilot/doporuceni') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="again"><button class="btn btn-small btn-ghost" type="submit">Připravit znovu</button> <small class="muted">tento měsíc ještě <?= $redo ?>×</small></form><?php endif ?>
    <?php else: ?>
      <p>AI z přehledu níže navrhne, co řešit tento měsíc a v jakém pořadí. Připravuje se samo vždy prvního dne v měsíci, poprvé ho můžete připravit hned. Je zdarma a kredit služeb nečerpá.</p>
      <?php if ($act): ?><form method="post" action="<?= url('/admin/autopilot/doporuceni') ?>"><?= csrf_field() ?><button class="btn" type="submit">Připravit doporučení</button></form><?php endif ?>
    <?php endif ?>
  </section>
  <?php endif ?>
  <?php if ($calendarYear && !$ro): ?>
  <section class="card ap-offer" aria-labelledby="ap-cal-h">
    <h2 id="ap-cal-h">Roční kalendář výboru na rok <?= (int) $calendarYear ?></h2>
    <p>Opakované povinnosti roku (závěrka, vyúčtování, shromáždění, pojištění…) můžete založit jako úkoly s termínem. Vyberete, které chcete.</p>
    <div class="actions"><a class="btn" href="<?= url('/admin/autopilot/kalendar') ?>">Vybrat povinnosti</a>
      <form method="post" action="<?= url('/admin/autopilot/kalendar') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="skip"><button class="btn btn-ghost" type="submit">Teď ne</button></form></div>
  </section>
  <?php endif ?>
  <?php if ($summary && !$ro): ?>
  <section class="card ap-offer" aria-labelledby="ap-sum-h">
    <h2 id="ap-sum-h">Shrnutí měsíce pro vlastníky</h2>
    <p>Návrh aktuality „<?= e($summary['title']) ?>“ je připravený z dat webu. Přečtěte ho, upravte a zveřejněte – nebo ho vynechte.</p>
    <a class="btn" href="<?= url('/admin/autopilot/shrnuti') ?>">Otevřít návrh</a>
  </section>
  <?php endif ?>

  <nav class="chips ap-counts" aria-label="Naléhavost">
    <?php foreach (AP_LEVELS as $lk => $ll): ?><a href="#ap-<?= $lk ?>" class="ap-chip-<?= $lk ?>"><?= e($ll) ?> <small>(<?= (int) $counts[$lk] ?>)</small></a><?php endforeach ?>
  </nav>
  <?php if (!$items): ?><p class="empty">Nic naléhavého – výbor má hotovo. Přehled se plní sám, jakmile se blíží termín revize, smlouvy nebo lhůty.</p><?php endif ?>
  <?php foreach (AP_LEVELS as $lk => $ll): $rows = array_filter($items, fn($it) => $it['level'] === $lk); if (!$rows) { continue; } ?>
  <section class="ap-level" id="ap-<?= $lk ?>" aria-labelledby="ap-h-<?= $lk ?>">
    <h2 id="ap-h-<?= $lk ?>"><?= e($ll) ?></h2>
    <ul class="ap-list">
      <?php foreach ($rows as $it): ?>
      <li class="ap-item ap-<?= $lk ?>" data-tah>
        <div class="ap-main">
          <span class="ap-src"><?= e($it['source']) ?></span>
          <a class="ap-title" href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a>
          <p class="ap-why"><?= e($it['why']) ?></p>
        </div>
        <div class="ap-when"><?= $it['due'] !== '' ? cz_date($it['due']) : '' ?><?= $lk === 'late' && $it['due'] !== '' ? ' <span class="tag tag-late">po termínu</span>' : '' ?></div>
        <?php if ($act): ?>
        <div class="ap-actions">
          <?php foreach ($it['actions'] as [$kind, $label]): ?>
            <?php if ($kind === 'remind'): ?><form method="post" action="<?= url('/admin/platby') ?>" data-confirm="Poslat upomínku e-mailem vlastníkům všech jednotek s nedoplatkem?"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><button class="btn btn-small" type="submit"><?= e($label) ?></button></form>
            <?php elseif ($kind === 'supplier'): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/autopilot/email?k=' . rawurlencode($it['key'])) ?>"><?= e($label) ?></a>
            <?php elseif ($kind === 'meeting'): ?><a class="btn btn-small" href="<?= e(url(ap_meeting_url())) ?>"><?= e($label) ?></a>
            <?php elseif ($kind === 'reply'): ?><a class="btn btn-small" href="<?= url($it['href']) ?>"><?= e($label) ?></a>
            <?php endif ?>
          <?php endforeach ?>
          <form method="post" action="<?= url('/admin/autopilot/stav') ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($it['key']) ?>"><input type="hidden" name="sig" value="<?= e($it['sig']) ?>"><input type="hidden" name="do" value="snooze"><button class="link" type="submit" data-tah-akce="Odložit">Odložit o týden</button></form>
          <form method="post" action="<?= url('/admin/autopilot/stav') ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($it['key']) ?>"><input type="hidden" name="sig" value="<?= e($it['sig']) ?>"><input type="hidden" name="do" value="done"><button class="link" type="submit" data-tah-akce="Vyřízeno" data-tah-hotovo>Vyřízeno</button></form>
        </div>
        <?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>

  <?php $onb ??= null; $onbOpen = $onb && $onb['waiting']; if ($onbOpen && !$onb['hidden']): $onbN = count($onb['waiting']); ?>
  <section class="card onb-card" id="nastaveni-webu" aria-labelledby="ap-onb-h">
    <h2 id="ap-onb-h">Nastavení webu</h2>
    <p>Hotovo <?= (int) $onb['done'] ?> z <?= (int) $onb['total'] ?> kroků průvodce nastavením. Až budou všechny hotové nebo přeskočené, tato část zmizí.</p>
    <ul class="onb-next">
      <?php foreach (array_slice($onb['waiting'], 0, 5) as $s): ?><li><span class="light light-<?= $s['important'] ? 'must' : 'wait' ?>" aria-hidden="true"></span> <a href="<?= url($s['href']) ?>"><?= e($s['title']) ?></a> <small class="muted"><?= $s['important'] ? 'čeká – důležité' : 'čeká' ?></small></li><?php endforeach ?>
    </ul>
    <p><a class="btn btn-small" href="<?= url('/admin/pruvodce') ?>">Celý průvodce nastavením</a><?= $onbN > 5 ? ' <small class="muted">a dalších ' . ($onbN - 5) . '</small>' : '' ?></p>
  </section>
  <?php endif ?>

  <?php if ($watch ?? []): ?>
  <details class="card kok-watch" id="hlida">
    <summary>Co web hlídá za Vás</summary>
    <ul class="kok-watch-list">
      <?php foreach ($watch as [$wLabel, $wState, $wWhat]): ?>
      <li><span class="light light-<?= $wState === 'on' ? 'done' : 'skip' ?>" aria-hidden="true"></span>
        <div><strong><?= e($wLabel) ?></strong> <small class="muted"><?= $wState === 'on' ? e($wWhat) : ($wState === 'plan' ? 'není ve Vaší edici' : ($wState === 'na' ? 'netýká se Vašeho domu' : 'vypnuto')) ?></small></div></li>
      <?php endforeach ?>
    </ul>
    <?php if (function_exists('profil_filled')): ?><p><a href="<?= url('/admin/revize/profil-domu') ?>"><?= profil_filled() ? 'Profil domu: co v domě je' : 'Vyplňte profil domu (výtah, plyn, kotelna…), ať web ví, co se Vás týká' ?></a></p><?php endif ?>
    <p class="hint"><?= $weekly ? 'Jednou týdně pošle web správcům webu e-mail s tím, co je potřeba – jen když je co hlásit.' : 'Týdenní e-mail správcům webu je vypnutý.' ?>
      Web sám nic neodesílá vlastníkům ani dodavatelům, neplatí a nerozhoduje; vše potvrzuje výbor.</p>
  </details>
  <?php endif ?>

  <?php if ($act): ?>
  <section class="card" id="nastaveni" aria-labelledby="ap-set-h">
    <h2 id="ap-set-h">Nastavení upozornění</h2>
    <form method="post" action="<?= url('/admin/autopilot/nastaveni') ?>" class="form">
      <?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="weekly" value="1"<?= $weekly ? ' checked' : '' ?>> Týdenní e-mail správcům webu „Co je tento týden potřeba“ (odejde jen, když je něco po termínu nebo na tento týden)</label>
      <?php if (function_exists('ai_available') && ai_available()): ?><input type="hidden" name="brief_shown" value="1"><label class="check"><input type="checkbox" name="brief" value="1"<?= $briefSet ? ' checked' : '' ?>> Měsíční doporučení od AI – co řešit a v jakém pořadí (vždy prvního dne v měsíci, zdarma; přehled se odešle ke zpracování službě Claude od Anthropic)</label><?php endif ?>
      <label class="check"><input type="checkbox" name="jmhz" value="1"<?= !empty($jmhz) ? ' checked' : '' ?>> SVJ vyplácí odměny členům výboru nebo kontrolní komise – každý měsíc připomenout jednotné měsíční hlášení (JMHZ) na ČSSZ do 20. dne</label>
      <label>Upozornit na nevyřízenou závadu starší než (dní) <input type="number" name="ticket_days" min="1" max="90" value="<?= (int) $ticketDays ?>"></label>
      <button class="btn" type="submit">Uložit upozornění</button>
    </form>
    <p class="hint">Roční kalendář si můžete kdykoli <a href="<?= url('/admin/autopilot/kalendar') ?>">nabídnout znovu</a>. Shrnutí měsíce se připraví vždy 1. den v měsíci za předchozí měsíc.<?php if ($onbOpen && $onb['hidden']): ?> Průvodce nastavením je tu skrytý – <a href="<?= url('/admin/pruvodce') ?>">otevřít průvodce</a>.<?php endif ?></p>
  </section>
  <?php endif ?>
</div>
