<?php /* Činnost – úprava a historie potvrzení. $t, $errors, $history (cin_history), $suppliers [id => název], $pins. */
$stateLabel = ['done' => 'Hotovo', 'late' => 'Hotovo po termínu', 'missing' => 'Chybí potvrzení', 'today' => 'Dnes', 'planned' => 'Naplánováno'];
$id = (int) $t['id']; ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/cinnosti') ?>">← Práce dodavatelů</a></p>
  <header class="page-head row"><h1><?= e($id ? $t['title'] : 'Nová činnost') ?></h1>
    <?php if ($id): ?><span class="actions"><a class="btn" href="<?= url('/admin/cinnosti/' . $id . '/tisk') ?>" target="_blank" rel="noopener">Vytisknout QR list (A5)</a></span><?php endif ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($id && !isset($pins[$t['supplier_id']])): ?><div class="flash flash-info">Firma zatím nemá PIN – bez něj pracovník práci nepotvrdí. <a href="<?= url('/admin/cinnosti#piny') ?>">Nastavit PIN</a></div><?php endif ?>

  <?php if ($id): ?>
  <section aria-labelledby="cin-hist-h">
    <h2 id="cin-hist-h">Potvrzení</h2>
    <?php if (!$history): ?><p class="empty">Zatím žádný termín.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Termín</th><th>Stav</th><th>Potvrzeno</th><th>Poznámka</th><th>Fotka</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): $c = $h['confirm']; ?>
        <tr class="cin-row-<?= e($h['state']) ?>">
          <td data-label="Termín"><?= weekday_name((int) date('w', strtotime($h['date']))) ?> <?= cz_date($h['date']) ?></td>
          <td data-label="Stav"><span class="cin-state cin-<?= e($h['state']) ?>"><?= e($stateLabel[$h['state']]) ?></span></td>
          <td data-label="Potvrzeno"><?php foreach ($h['all'] as $x): ?><?= cz_datetime($x['done_at']) ?> <small class="muted">IP <?= e($x['ip'] ?: '?') ?></small><br><?php endforeach ?><?= $h['all'] ? '' : '–' ?></td>
          <td data-label="Poznámka"><?= e(implode(' · ', array_filter(array_column($h['all'], 'note')))) ?: '–' ?></td>
          <td data-label="Fotka"><?php $ph = array_filter($h['all'], fn($x) => $x['photo'] !== ''); foreach ($ph as $x): ?><a href="<?= url('/admin/cinnosti/foto/' . (int) $x['id']) ?>" target="_blank" rel="noopener">fotka</a> <?php endforeach ?><?= $ph ? '' : '–' ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>
  </section>
  <?php endif ?>

  <form method="post" action="<?= url($id ? '/admin/cinnosti/' . $id : '/admin/cinnosti/nova') ?>" class="card form">
    <h2><?= $id ? 'Nastavení činnosti' : 'Nová činnost' ?></h2>
    <?= csrf_field() ?>
    <label>Co se dělá <input type="text" name="title" value="<?= e($t['title']) ?>" maxlength="191" required placeholder="Úklid schodiště"></label>
    <label>Kde <input type="text" name="place" value="<?= e($t['place']) ?>" maxlength="191" placeholder="Vchod A, přízemí až 8. patro"></label>
    <label>Firma (dodavatel) <select name="supplier_id" required><option value="">— vyberte —</option><?php foreach ($suppliers as $sid => $sname): ?><option value="<?= (int) $sid ?>"<?= (int) $t['supplier_id'] === (int) $sid ? ' selected' : '' ?>><?= e($sname) ?></option><?php endforeach ?></select></label>
    <?php if (!$suppliers): ?><p class="hint">Firmu nejdřív přidejte v <a href="<?= url('/admin/dodavatele/novy') ?>">evidenci dodavatelů</a>.</p><?php endif ?>
    <div class="form-row">
      <label>Jak často <select name="freq"><?php foreach (CIN_FREQ as $k => $label): ?><option value="<?= $k ?>"<?= $t['freq'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Den v týdnu <small class="muted">(týdně, po dvou týdnech)</small> <select name="weekday"><?php foreach (CIN_WEEKDAYS as $k => $label): ?><option value="<?= $k ?>"<?= ($t['freq'] !== 'monthly' ? (int) $t['day'] : 5) === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Den v měsíci <small class="muted">(měsíčně)</small> <select name="monthday"><?php for ($i = 1; $i <= 31; $i++): ?><option value="<?= $i ?>"<?= ($t['freq'] === 'monthly' ? (int) $t['day'] : 1) === $i ? ' selected' : '' ?>><?= $i === 31 ? 'poslední den' : $i . '.' ?></option><?php endfor ?></select></label>
      <label>Platí od <input type="date" name="start_date" value="<?= e($t['start_date']) ?>" required></label>
    </div>
    <p class="hint">Potvrzení se počítá k nejbližšímu termínu – úklid „v pátek“ tedy může proběhnout i ve čtvrtek. U týdenní činnosti se potvrzení počítá nejvýš 3 dny od termínu, u měsíční 15 dní. Když do konce dne termínu nepřijde, druhý den pošleme správcům webu e-mail.</p>
    <label>Poznámka pro výbor <input type="text" name="note" value="<?= e($t['note']) ?>" maxlength="1000"></label>
    <label class="check"><input type="checkbox" name="public_last"<?= (int) $t['public_last'] ? ' checked' : '' ?>> <span>Ukázat obyvatelům, kdy se naposledy dělalo <small>Přihlášení obyvatelé uvidí v menu „Práce v domě“ datum posledního potvrzení a příští termín (ne poznámky ani fotky).</small></span></label>
    <label class="check"><input type="checkbox" name="active"<?= (int) $t['active'] ? ' checked' : '' ?>> <span>Činnost běží <small>Vypnutá činnost nehlídá termíny a QR kód nefunguje.</small></span></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit činnost</button><a class="btn btn-ghost" href="<?= url('/admin/cinnosti') ?>">Zrušit</a></div>
  </form>

  <?php if ($id): ?>
  <section class="card card-soft">
    <h2>QR kód</h2>
    <p>Když se list s QR kódem ztratí nebo ho vyfotí někdo nepovolaný, vytvořte nový kód. Starý přestane fungovat a list musíte vytisknout znovu. (Bez PINu firmy by stejně nikdo nic nepotvrdil.)</p>
    <form method="post" action="<?= url('/admin/cinnosti/' . $id . '/nova-adresa') ?>" data-confirm="Vytvořit nový QR kód? Vytištěný list přestane fungovat."><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Vytvořit nový QR kód</button></form>
    <form method="post" action="<?= url('/admin/cinnosti/' . $id . '/smazat') ?>" data-confirm="Smazat činnost i všechna její potvrzení a fotky?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat činnost</button></form>
  </section>
  <?php endif ?>
</div>
