<?php /* Práce dodavatelů s potvrzením QR – přehled. $tasks, $grid [task_id => cin_history() posledních 6 termínů], $suppliers, $pins [supplier_id => kdy nastaven]. */
$stateLabel = ['done' => 'hotovo', 'late' => 'hotovo pozdě', 'missing' => 'chybí', 'today' => 'dnes', 'planned' => 'plán']; ?>
<div class="wrap page">
  <header class="page-head row"><h1>Práce dodavatelů (QR)</h1>
    <span class="actions"><?= function_exists('help_link') ? help_link('uklid-a-udrzba-qr') : '' ?><a class="btn" href="<?= url('/admin/cinnosti/nova') ?>">+ Přidat činnost</a></span></header>
  <?php if ($tasks): ?><p class="lead">Pravidelné práce jakékoli firmy v domě – úklid schodiště, údržba zeleně, mytí oken, kontrola kotelny nebo výtahu, zimní údržba chodníku… Na místo vyvěsíte list s QR kódem; pracovník ho po práci načte telefonem, zadá PIN své firmy a potvrdí „Hotovo“. Když potvrzení k termínu nepřijde, druhý den pošleme správcům webu e-mail.</p><?php endif ?>
  <?php if (!$tasks): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady uvidíte, zda firma přišla', 'text' => 'Na místo vyvěsíte list s QR kódem. Pracovník ho po úklidu nebo kontrole načte telefonem, a když nepřijde, web Vám napíše.', 'rows' => ['Hotovo', 'Hotovo pozdě', 'Chybí'], 'href' => '/admin/cinnosti/nova', 'label' => 'Přidat první činnost', 'wait' => 'Činnosti přidává výbor.']) ?><?php else: ?>
  <h2>Přehled potvrzení</h2>
  <table class="table cin-table">
    <thead><tr><th>Činnost</th><th>Kdy</th><th>Posledních 6 termínů</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): ?>
      <tr<?= (int) $t['active'] ? '' : ' class="muted"' ?>>
        <td data-label="Činnost"><a href="<?= url('/admin/cinnosti/' . (int) $t['id']) ?>"><strong><?= e($t['title']) ?></strong></a><?= $t['place'] !== '' ? '<br><small class="muted">' . e($t['place']) . '</small>' : '' ?><?= (int) $t['active'] ? '' : ' <span class="tag">vypnuto</span>' ?>
          <br><small class="muted"><?= e($t['supplier'] ?? '–') ?><?= isset($pins[$t['supplier_id']]) ? '' : ' · <strong>chybí PIN firmy</strong>' ?></small></td>
        <td data-label="Kdy"><?= e(cin_schedule_label($t)) ?><?php if ($n = cin_next_due($t)): ?><br><small class="muted">další <?= cz_date($n) ?></small><?php endif ?></td>
        <td data-label="Posledních 6 termínů"><ol class="cin-dots">
          <?php foreach ($grid[$t['id']] ?? [] as $h): ?><li class="cin-dot cin-<?= e($h['state']) ?>" title="<?= e(cz_date($h['date']) . ': ' . $stateLabel[$h['state']] . ($h['confirm'] ? ' (' . cz_datetime($h['confirm']['done_at']) . ')' : '')) ?>"><span><?= date('j. n.', strtotime($h['date'])) ?></span><small><?= e($stateLabel[$h['state']]) ?></small></li><?php endforeach ?>
          <?php if (empty($grid[$t['id']])): ?><li class="muted">zatím žádný termín</li><?php endif ?></ol></td>
        <td class="t-actions"><a href="<?= url('/admin/cinnosti/' . (int) $t['id'] . '/tisk') ?>" target="_blank" rel="noopener">Vytisknout QR list</a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <section class="card" id="piny" aria-labelledby="cin-pin-h">
    <h2 id="cin-pin-h">PIN firem</h2>
    <p>Každá firma má vlastní PIN (4–8 číslic), kterým její pracovníci potvrzují hotovou práci. Web si ho uloží jen v nevratně zašifrované podobě – po uložení ho už neuvidíte, můžete jen nastavit nový. Po <?= CIN_FAIL_IP ?> chybných pokusech z jednoho zařízení se zadávání na čtvrt hodiny zablokuje.</p>
    <?php if (!$suppliers): ?><p class="empty">V <a href="<?= url('/admin/dodavatele') ?>">evidenci dodavatelů</a> zatím není žádná firma.</p><?php else: ?>
    <form method="post" action="<?= url('/admin/cinnosti/pin') ?>" class="form">
      <?= csrf_field() ?>
      <div class="form-row">
        <label>Firma <select name="supplier_id" required><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?><?= isset($pins[$s['id']]) ? ' – PIN nastaven ' . e(cz_date(substr($pins[$s['id']], 0, 10))) : ' – bez PINu' ?></option><?php endforeach ?></select></label>
        <label>Nový PIN <input type="text" name="pin" inputmode="numeric" pattern="\d{4,8}" minlength="4" maxlength="8" autocomplete="off" required></label>
      </div>
      <button class="btn" type="submit">Uložit PIN</button>
    </form>
    <?php endif ?>
  </section>
</div>
