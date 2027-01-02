<?php /* Postup opravy od odhadu po záruku. $r, $id, $choice, $p (opr_postup_data). */
$oprRo = is_audit();
$oprNow = null;
foreach ($p['steps'] as $x) { if ($x['state'] !== 'hotovo') { $oprNow = $x; break; } }
$oprBase = '/admin/opravy/' . $id;
$oprOpen = $r['status'] !== 'hotovo' ? $p['dec']['large'] : $oprNow !== null; ?>
<section class="card opr-postup" id="postup" aria-labelledby="opr-postup-h">
  <h2 id="opr-postup-h">Postup opravy</h2>
  <p><?= $oprNow ? 'Na řadě: <strong>' . e($oprNow['title']) . '</strong>' : 'Všechno je hotové.' ?></p>
  <details<?= $oprOpen ? ' open' : '' ?>><summary>Všechny kroky</summary>
  <ol class="opr-kroky">
  <?php foreach ($p['steps'] as $x): $cur = $x['state'] === 'ted' || $x['state'] === 'pozor'; ?>
    <li class="is-<?= $x['state'] ?>"<?= $x === $oprNow ? ' aria-current="step"' : '' ?>>
      <p><strong><?= e($x['title']) ?></strong><span class="sr-only"> (<?= ['hotovo' => 'hotovo', 'ted' => 'na řadě', 'pozor' => 'vyžaduje pozornost', 'ceka' => 'čeká'][$x['state']] ?>)</span><br><?= e($x['text']) ?></p>
      <?php if ($x['key'] === 'cena' && $cur && !$oprRo): ?><p><a class="btn btn-small btn-ghost" href="#opr-odhad">Zapsat odhad</a></p>
      <?php elseif ($x['key'] === 'rozhodnuti' && !$oprRo && $r['status'] !== 'hotovo'): ?>
        <details><summary>Změnit, kdo rozhoduje</summary>
          <form method="post" class="form" action="<?= url($oprBase . '/rozhoduje') ?>"><?= csrf_field() ?>
            <label>O opravě rozhoduje <select name="decision"><?php foreach (OPR_DECISIONS as $k => $label): ?><option value="<?= $k ?>"<?= $p['s']['decision'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
            <p class="hint">Limit výboru je v § 13 odst. 2 nařízení vlády č. 366/2013 Sb. Stanovy mohou určit jiný, podívejte se nejdřív do nich.</p>
            <div class="actions"><button class="btn btn-small" type="submit">Uložit, kdo rozhoduje</button></div></form></details>
      <?php elseif (in_array($x['key'], ['nabidky', 'vyber'], true) && $cur): ?><p><a class="btn btn-small btn-ghost" href="#vyber"><?= $x['key'] === 'nabidky' ? 'Přidat nabídky' : 'Vybrat firmu' ?></a></p>
      <?php elseif ($x['key'] === 'shromazdeni' && !$oprRo): $ap = $p['app']; $free = array_filter(opr_assemblies(), fn($a) => $a['open']); ?>
        <?php if ($ap['event']): ?><p><a href="<?= url('/admin/shromazdeni/' . (int) $ap['event']['id']) ?>">Otevřít shromáždění</a></p><?php endif ?>
        <?php if ($ap['poll']): ?><p><a href="<?= url('/admin/hlasovani/' . (int) $ap['poll']['id'] . '/vysledky') ?>">Otevřít hlasování</a></p><?php endif ?>
        <?php if (in_array($ap['state'], ['', 'ne'], true) && $r['status'] !== 'hotovo'): ?>
          <?php if ($free): ?><details<?= $cur ? ' open' : '' ?>><summary>Zařadit do programu</summary>
          <form method="post" class="form" action="<?= url($oprBase . '/shromazdeni') ?>"><?= csrf_field() ?>
            <label>Shromáždění <select name="event_id"><?php foreach ($free as $k => $a): ?><option value="<?= $k ?>"><?= e($a['title']) ?></option><?php endforeach ?></select></label>
            <label>Návrh usnesení <textarea name="motion" rows="3" maxlength="300" required><?= e(opr_motion($r, $choice)) ?></textarea></label>
            <p class="hint">Uvidí ho všichni, kdo vidí program. Cena je bez DPH jako v nabídkách; když Vám ji firma naúčtuje, napište cenu s DPH.</p>
            <div class="actions"><button class="btn btn-small" type="submit">Přidat bod k hlasování</button></div></form></details>
          <?php else: ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/shromazdeni/svolat') ?>">Svolat shromáždění</a></p><?php endif ?>
          <?php if (feature_on('hlasovani')): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/hlasovani/nove?oprava=' . $id) ?>">Hlasovat mimo zasedání</a></p>
          <p class="hint">Hlasování mimo zasedání (per rollam) musí připouštět stanovy, nebo muselo být svolané shromáždění neusnášeníschopné (§ 1211 občanského zákoníku).</p><?php endif ?>
        <?php endif ?>
        <?php if ($ap['state'] !== 'ano' || $p['s']['approved_on'] !== ''): ?><details><summary><?= $p['s']['approved_on'] !== '' ? 'Opravit datum schválení' : 'Už je schválená? Zapište to' ?></summary>
          <form method="post" class="form" action="<?= url($oprBase . '/schvaleno') ?>"><?= csrf_field() ?>
            <label>Schváleno dne <input type="date" name="approved_on" max="<?= date('Y-m-d') ?>" value="<?= e($p['s']['approved_on']) ?>"></label>
            <div class="actions"><button class="btn btn-small" type="submit">Uložit schválení</button></div></form></details><?php endif ?>
      <?php elseif ($x['key'] === 'objednani'): ?>
        <?php if ($cur && !$oprRo): ?><form method="post" class="form opr-radek" action="<?= url($oprBase . '/objednano') ?>"><?= csrf_field() ?>
          <label>Objednáno dne <input type="date" name="ordered_on" value="<?= date('Y-m-d') ?>" required></label><button class="btn btn-small" type="submit">Označit jako objednané</button></form><?php endif ?>
        <?php if ($r['status'] === 'objednano' && !$oprRo): ?><p><a href="<?= url('/admin/aktuality/nova?oprava=' . $id) ?>">Dát vědět domu</a></p><?php endif ?>
      <?php elseif ($x['key'] === 'prevzeti' && $r['status'] !== 'poptavka'): ?>
        <p><a class="btn btn-small<?= $cur ? '' : ' btn-ghost' ?>" href="<?= url($oprBase . '/prevzeti') ?>"><?= $p['s']['handover_on'] !== '' || $oprRo ? 'Převzetí a vady' : 'Zapsat převzetí' ?></a> <a class="btn btn-small btn-ghost" href="<?= url($oprBase . '/protokol') ?>">Protokol k tisku</a></p>
        <?php if ($r['status'] === 'hotovo' && !$oprRo): ?><p><a href="<?= url('/admin/aktuality/nova?oprava=' . $id) ?>">Dát vědět domu, že je hotovo</a></p><?php endif ?>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ol>
  </details>
  <?php $sv = $p['survey']; $svNew = !$sv && !$oprRo && $r['status'] === 'poptavka' && feature_on('ankety') && plan_has('ankety'); $shown = (bool) $p['links']['shown']; ?>
  <div class="opr-dum" id="sousede">
    <h3>Sousedé</h3>
    <?php if ($sv): ?><p>Anketa: <a href="<?= url('/admin/ankety/' . (int) $sv['id']) ?>"><?= e($sv['title']) ?></a><br><?= $sv['open'] ? 'Běží' . ($sv['closes_at'] !== '' ? ' do ' . cz_date($sv['closes_at']) : '') : 'Skončila' ?>, odpovědí: <?= (int) $sv['total'] ?><?= $sv['lead'] !== '' ? ', nejčastěji „' . e($sv['lead']) . '“' : '' ?>.</p>
    <?php elseif ($svNew): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/ankety/nova?oprava=' . $id) ?>">Zeptat se sousedů anketou</a></p><?php endif ?>
    <p><?= $shown ? 'Přihlášení obyvatelé vidí postup na stránce <a href="' . url('/opravy') . '">Opravy v domě</a>.' : 'Obyvatelé postup opravy nevidí.' ?></p>
    <?php if (!$oprRo): ?><form method="post" action="<?= url($oprBase . '/ukazat') ?>"><?= csrf_field() ?><input type="hidden" name="shown" value="<?= $shown ? 0 : 1 ?>">
      <button class="btn btn-small btn-ghost" type="submit"><?= $shown ? 'Přestat ukazovat' : 'Ukázat postup sousedům' ?></button></form>
    <p class="hint">Uvidí název opravy, její kroky a po objednání i firmu. Ceny, nabídky, popis ani vady neuvidí.</p><?php endif ?>
  </div>
</section>
