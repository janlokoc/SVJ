<?php
/** Štítky na zvonky a schránky – úprava šablony a jmenovek. @var array $t @var array $templates @var array $labels @var array $warnings @var string $error @var bool $canAdd */
$num = fn(float $v) => str_replace('.', ',', (string) $v);
$printable = count(stitky_print_labels($t, $labels));
$per = $t['cols'] * $t['rows'];
?>
<div class="wrap page stitky-admin">
  <p class="crumbs"><a href="<?= url('/admin/jednotky') ?>">← Jednotky</a></p>
  <header class="page-head row"><h1>Štítky na zvonky a schránky</h1>
    <span class="actions"><?= function_exists('help_link') ? help_link('stitky-na-zvonky') : '' ?><?php if ($t['id']): ?><a class="btn" href="<?= url('/admin/jednotky/stitky/' . $t['id'] . '/tisk') ?>">Náhled a tisk</a><?php endif ?></span></header>
  <p class="lead">Jmenovky do zvonkového tabla a na poštovní schránky se jmény z evidence jednotek. Vytisknete je na arch samolepicích štítků A4, nebo na tvrdší papír a nastříháte.</p>
  <p class="callout stitky-gdpr"><strong>Jméno na zvonek a schránku jen se souhlasem obyvatele.</strong> Jmenovky visí na veřejném místě. Kdo jméno vystavené nechce, tomu jednotku vynechejte nebo napište jen číslo bytu.</p>

  <nav class="chips" aria-label="Šablony">
    <?php foreach ($templates as $tid => $tt): ?><a href="<?= url('/admin/jednotky/stitky/' . $tid) ?>"<?= $tid === $t['id'] ? ' aria-current="true"' : '' ?>><?= e($tt['name']) ?></a><?php endforeach ?>
    <?php if ($canAdd): ?><a href="<?= url('/admin/jednotky/stitky/nova') ?>"<?= !$t['id'] ? ' aria-current="true"' : '' ?>>+ Nová šablona</a>
    <?php elseif (plan_managed()): ?><span class="chip-note">Další šablona (např. zvlášť pro schránky) je v edici Standard<?php if (shop_shown()): ?> – <a href="<?= url('/admin/predplatne') ?>#funkce"><?= plan_state('stitky') === 'available' ? 'vyzkoušet zdarma' : 'přejít na Standard' ?></a><?php endif ?>.</span><?php endif ?>
  </nav>

  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>

  <form method="post" class="stitky-form" action="<?= url('/admin/jednotky/stitky/' . ($t['id'] ?: 'nova')) ?>">
    <?= csrf_field() ?>
    <section class="card form">
      <h2>Štítek a arch</h2>
      <label>Název šablony <input type="text" name="name" value="<?= e($t['name']) ?>" maxlength="80" required></label>
      <div class="form-row">
        <label>Šířka štítku (mm) <input type="text" inputmode="decimal" name="w" value="<?= e($num($t['w'])) ?>" required></label>
        <label>Výška štítku (mm) <input type="text" inputmode="decimal" name="h" value="<?= e($num($t['h'])) ?>" required></label>
        <label>Sloupců na archu <input type="number" name="cols" min="1" max="10" value="<?= $t['cols'] ?>" required></label>
        <label>Řádků na archu <input type="number" name="rows" min="1" max="40" value="<?= $t['rows'] ?>" required></label>
      </div>
      <div class="form-row">
        <label>Horní okraj (mm) <input type="text" inputmode="decimal" name="mt" value="<?= e($num($t['mt'])) ?>"></label>
        <label>Levý okraj (mm) <input type="text" inputmode="decimal" name="ml" value="<?= e($num($t['ml'])) ?>"></label>
        <label>Mezera mezi sloupci (mm) <input type="text" inputmode="decimal" name="gx" value="<?= e($num($t['gx'])) ?>"></label>
        <label>Mezera mezi řádky (mm) <input type="text" inputmode="decimal" name="gy" value="<?= e($num($t['gy'])) ?>"></label>
      </div>
      <p class="hint">Na arch A4 se vejde <?= $per ?> štítků. Rozměry a okraje najdete na obalu archu se štítky (výrobce je uvádí v mm).</p>
      <?php foreach ($warnings as $w): ?><p class="callout"><?= e($w) ?></p><?php endforeach ?>
    </section>

    <section class="card form">
      <h2>Co se tiskne</h2>
      <div class="form-row">
        <label>Jméno <select name="names"><?php foreach (STITKY_NAMES as $k => $l): ?><option value="<?= $k ?>"<?= $t['names'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
        <label>Jména brát z <select name="source"><?php foreach (STITKY_SOURCES as $k => $l): ?><option value="<?= $k ?>"<?= $t['source'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
        <label>Evidence uvádí jména <select name="note_order"><option value="prijmeni"<?= $t['note_order'] === 'prijmeni' ? ' selected' : '' ?>>Příjmení Jméno (jako katastr)</option><option value="jmeno"<?= $t['note_order'] === 'jmeno' ? ' selected' : '' ?>>Jméno Příjmení</option></select></label>
      </div>
      <label class="check"><input type="checkbox" name="all" value="1"<?= $t['all'] ? ' checked' : '' ?>> <span>Všechna jména na jednotce <small>Jinak jen první vlastník (např. jen „Novák“ místo „Novák, Nováková“).</small></span></label>
      <label class="check"><input type="checkbox" name="family" value="1"<?= !empty($t['family']) ? ' checked' : '' ?>> <span>Rodinu jedním jménem <small>Manželé a rodina s jedním příjmením dostanou společnou jmenovku: „Novákovi“ místo „Novák, Nováková“ (s celými jmény „Petr a Marie Novákovi“). Platí jen při tisku všech jmen; kde se to nehodí, napište vlastní text.</small></span></label>
      <label class="check"><input type="checkbox" name="number" value="1"<?= $t['number'] ? ' checked' : '' ?>> <span>Číslo jednotky <small>Před jménem, menším písmem – hodí se na schránky.</small></span></label>
      <label class="check"><input type="checkbox" name="consent" value="1"<?= !empty($t['consent']) ? ' checked' : '' ?>> <span>Jména jen se souhlasem obyvatele <small>Obyvatelé volí v Můj účet, co má být na jejich zvonku. Kdo zatím nezvolil, dostane jmenovku jen s číslem jednotky.</small></span></label>
      <label class="check"><input type="checkbox" name="tenant" value="1"<?= $t['tenant'] ? ' checked' : '' ?>> <span>U jednotky s nájemníkem tisknout nájemníka <small>Podle účtů nájemníků na webu; bez účtu nájemníka zůstane vlastník.</small></span></label>
    </section>

    <section class="card form">
      <h2>Písmo a pořadí</h2>
      <div class="form-row">
        <label>Písmo <select name="font"><?php foreach (STITKY_FONTS as $k => [$l]): ?><option value="<?= $k ?>"<?= $t['font'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
        <label>Velikost (body) <input type="number" name="size" min="5" max="48" value="<?= $t['size'] ?>"></label>
        <label>Zarovnání <select name="align"><option value="center"<?= $t['align'] === 'center' ? ' selected' : '' ?>>Na střed</option><option value="left"<?= $t['align'] === 'left' ? ' selected' : '' ?>>Vlevo</option></select></label>
      </div>
      <label class="check"><input type="checkbox" name="bold" value="1"<?= $t['bold'] ? ' checked' : '' ?>> <span>Tučně</span></label>
      <p class="hint">Delší jméno se při tisku samo zmenší, aby se na štítek vešlo.</p>
      <div class="form-row">
        <label>Pořadí <select name="order"><?php foreach (STITKY_ORDERS as $k => $l): ?><option value="<?= $k ?>"<?= $t['order'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
        <?php if (count(entrances()) > 1 || $t['entrance'] !== '*'): ?>
        <label>Vchod <select name="entrance"><option value="*">Všechny vchody</option><?php foreach (entrances() as $en): ?><option value="<?= e($en) ?>"<?= $t['entrance'] === $en ? ' selected' : '' ?>><?= $en === '' ? 'Bez vchodu' : e(trim(unit_prefix() . ' ' . $en)) ?></option><?php endforeach ?></select></label>
        <?php endif ?>
        <label>Začít od štítku č. <input type="number" name="start" min="1" max="<?= $per ?>" value="<?= $t['start'] ?>"></label>
      </div>
      <?php if (count(entrances()) > 1): ?><p class="hint">Každý vchod má vlastní tablo? Nechte „Všechny vchody“ a v náhledu tisku vyberte vchod – vytiskne se (nebo uloží do PDF) jen ten.</p><?php endif ?>
      <p class="hint">„Začít od štítku“ se hodí na načatý arch: štítky se počítají po řádcích zleva doprava, prvních několik zůstane prázdných.</p>
    </section>

    <section class="card form">
      <h2>Kalibrace tiskárny</h2>
      <div class="form-row">
        <label>Posun doprava (mm) <input type="text" inputmode="decimal" name="ox" value="<?= e($num($t['ox'])) ?>"></label>
        <label>Posun dolů (mm) <input type="text" inputmode="decimal" name="oy" value="<?= e($num($t['oy'])) ?>"></label>
      </div>
      <label class="check"><input type="checkbox" name="marks" value="1"<?= $t['marks'] ? ' checked' : '' ?>> <span>Ořezové značky <small>Krátké čárky na okraji archu v prodloužení hran štítků – podle nich se papír stříhá a kontroluje posun.</small></span></label>
      <p class="hint">Nejdřív vytiskněte jeden arch na obyčejný papír, přiložte ho na arch se štítky a podívejte se proti světlu. Je-li text posunutý, zadejte posun (záporné číslo posune doleva / nahoru). V okně tisku zvolte měřítko 100 % (skutečná velikost), ne „přizpůsobit stránce“.</p>
    </section>

    <section class="card">
      <h2>Jmenovky (<?= $printable ?> k tisku)</h2>
      <p class="hint">Text se bere živě z evidence jednotek. Kde má být jinak (např. „Nováková“ místo celého jména), napište vlastní text. Vlastní text a vynechání platí pro všechny šablony.</p>
      <?php if (!$labels): ?><p class="empty">Žádné jednotky<?= $t['entrance'] !== '*' ? ' v tomto vchodu' : '' ?>. Jednotky přidáte v části <a href="<?= url('/admin/jednotky') ?>">Jednotky</a>.</p><?php else: ?>
      <table class="table stitky-table">
        <thead><tr><th>Jednotka</th><th>Patro</th><th>Z evidence</th><th>Vlastní text</th><th>Vynechat</th></tr></thead>
        <tbody><?php foreach ($labels as $l): $uid = $l['unit_id']; ?>
          <tr<?= $l['skip'] ? ' class="is-skipped"' : '' ?>><td data-label="Jednotka"><input type="hidden" name="units[]" value="<?= $uid ?>"><strong><?= e($l['unit']) ?></strong><?= $l['tenant'] ? ' <span class="tag">nájemník</span>' : '' ?><?php if (($l['pref'] ?? '') !== ''): ?><br><small class="muted">obyvatel: <?= e(mb_strtolower(STITKY_PREFS[$l['pref']])) ?></small><?php elseif (!empty($t['consent'])): ?><br><small class="muted">bez souhlasu – jen číslo</small><?php endif ?></td>
            <td data-label="Patro"><?= e($l['floor']) ?></td>
            <td data-label="Z evidence"><?= $l['auto'] !== '' ? e($l['auto']) : '<span class="muted">bez jména</span>' ?></td>
            <td data-label="Vlastní text"><input type="text" name="text[<?= $uid ?>]" value="<?= e($l['own'] ? $l['text'] : '') ?>" maxlength="120" placeholder="<?= e(!empty($l['number_only']) ? $l['unit'] : ($l['own'] ? $l['auto'] : $l['text'])) ?>" aria-label="Vlastní text pro <?= e($l['unit']) ?>"></td>
            <td data-label="Vynechat"><label class="check"><input type="checkbox" name="skip[<?= $uid ?>]" value="1"<?= $l['skip'] ? ' checked' : '' ?>> <span class="sr-only">Vynechat <?= e($l['unit']) ?></span></label></td></tr>
        <?php endforeach ?></tbody>
      </table>
      <?php endif ?>
    </section>

    <div class="actions"><button class="btn btn-big" type="submit" name="go" value="tisk">Uložit a zobrazit tisk</button><button class="btn btn-ghost" type="submit" name="go" value="">Jen uložit</button></div>
  </form>
  <?php if ($t['id']): ?>
  <form method="post" action="<?= url('/admin/jednotky/stitky/' . $t['id'] . '/smazat') ?>" class="stitky-delete" data-confirm="Smazat šablonu „<?= e($t['name']) ?>“? Vlastní texty u jmenovek zůstanou."><?= csrf_field() ?><button class="link-danger" type="submit">Smazat šablonu</button></form>
  <?php endif ?>
</div>
