<?php /* Překlady obsahu (AI blok F): $items = [['kind', 'id', 'title', 'date', 'state', 'error', 'manual'], …]. */
$stateLabel = ['ok' => ['přeloženo', 'done'], 'stale' => ['text se změnil – překlad se nezobrazuje', 'in_progress'], 'error' => ['chyba', 'new'], 'none' => ['nepřeloženo', 'in_progress']];
?>
<div class="wrap page">
  <header class="page-head"><h1>Překlady obsahu</h1>
    <p class="lead">Aktuality, termíny a úvodní text se po uložení strojově přeloží do jazyků webu (<?= e(implode(', ', array_map('strtoupper', aif_tr_langs()))) ?>) – jedním použitím AI a jen když se text změnil. Obyvatel s přepnutým jazykem vidí překlad s poznámkou „Strojový překlad – originál česky“. Překlad můžete ručně opravit.</p></header>
  <?php if (!$items): ?><p class="empty">Zatím tu není nic k překladu.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Obsah</th><th>Druh</th><th>Datum</th><th>Překlad</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): [$label, $cls] = $stateLabel[$it['state']]; ?>
      <tr>
        <td data-label="Obsah"><a href="<?= url('/admin/preklady/' . $it['kind'] . '/' . $it['id']) ?>"><?= e($it['title']) ?></a></td>
        <td data-label="Druh"><?= e(AIF_TR_KINDS[$it['kind']]) ?></td>
        <td data-label="Datum"><?= $it['date'] ? cz_date($it['date']) : '' ?></td>
        <td data-label="Překlad"><span class="status status-<?= $cls ?>"><?= e($label) ?></span><?= $it['manual'] && $it['state'] === 'ok' ? ' <small class="muted">ručně opraveno</small>' : '' ?><?= $it['error'] !== '' ? '<br><small class="muted">' . e($it['error']) . '</small>' : '' ?></td>
        <td class="t-actions"><?php if (!is_audit()): ?><form method="post" action="<?= url('/admin/preklady/' . $it['kind'] . '/' . $it['id']) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="translate"><button class="link" type="submit"><?= $it['state'] === 'none' ? 'Přeložit' : 'Přeložit znovu' ?></button></form><?php endif ?>
          <a href="<?= url('/admin/preklady/' . $it['kind'] . '/' . $it['id']) ?>"><?= is_audit() ? 'Zobrazit' : 'Opravit' ?></a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
