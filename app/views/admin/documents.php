<div class="wrap page">
  <header class="page-head row"><h1>Dokumenty</h1><span class="actions"><?php if (($docs || $cat !== '') && !(function_exists('obor') && obor() !== '')): ?><a class="btn btn-ghost" href="<?= url('/admin/dokumenty/zakladni') ?>">Základní dokumenty</a><a class="btn btn-ghost" href="<?= url('/admin/dokumenty/hromadne') ?>">Dokumenty pro jednotky</a><?php endif ?><a class="btn" href="<?= url('/admin/dokumenty/novy') ?>">+ Nahrát dokument</a></span></header>
  <?php if (!$docs && $cat === ''): $docObor = function_exists('obor') && obor() !== ''; ?>
  <?= empty_state(['icon' => 'doc', 'title' => 'Tady budou všechny dokumenty', 'text' => $docObor ? 'Stanovy, zápisy a smlouvy na jednom místě. U každého určíte, kdo ho uvidí.' : 'Stanovy, zápisy ze shromáždění a závěrky na jednom místě. U každého určíte, zda ho uvidí všichni, nebo jen obyvatelé.',
    'rows' => ['Stanovy', 'Zápis', 'Závěrka'], 'href' => '/admin/dokumenty/novy', 'label' => 'Nahrát první dokument', 'wait' => 'Dokumenty nahrává výbor.',
    'more' => $docObor ? '' : '<a class="btn btn-ghost" href="' . url('/admin/dokumenty/zakladni') . '">Základní dokumenty</a><a class="btn btn-ghost" href="' . url('/admin/dokumenty/hromadne') . '">Dokumenty pro jednotky</a>']) ?>
</div>
<?php return; endif ?>
  <nav class="chips" aria-label="Kategorie">
    <a href="<?= url('/admin/dokumenty') ?>"<?= $cat === '' ? ' aria-current="true"' : '' ?>>Naposledy přidané</a>
    <?php foreach (CATEGORIES as $k => $label): ?><a href="<?= url('/admin/dokumenty?kategorie=' . $k) ?>"<?= $cat === $k ? ' aria-current="true"' : '' ?>><?= $label ?></a><?php endforeach ?>
  </nav>
  <?php require __DIR__ . '/../ext/aidoc/_skeny.php'; ?>
  <?php require __DIR__ . '/../ext/aidoc/_panel.php'; ?>
  <?php $bulkQ = $cat !== '' ? '?kategorie=' . rawurlencode($cat) : ''; ?>
  <?php if ($docs): ?>
  <form id="hromadne" method="post" action="<?= url('/admin/dokumenty/viditelnost-hromadne' . $bulkQ) ?>" class="bulk-bar" data-bulk><?= csrf_field() ?>
    <label class="check"><input type="checkbox" data-bulk-all> <span>Vybrat vše</span></label>
    <span class="muted" data-bulk-count>Nic není vybráno</span>
    <span class="bulk-actions">Nastavit vybraným:
      <button class="btn btn-small btn-ghost" type="submit" name="visibility" value="public" disabled>Veřejné</button>
      <button class="btn btn-small btn-ghost" type="submit" name="visibility" value="residents" disabled><?= icon('lock') ?> Jen pro přihlášené</button></span>
  </form>
  <?php endif ?>
  <?php if (!$docs): ?><p class="empty">V této kategorii zatím nic není.</p><?php else: ?>
  <table class="table">
    <thead><tr><th class="t-check"><span class="sr-only">Vybrat</span></th><th>Název</th><th>Kategorie</th><th>Datum</th><th>Viditelnost</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d): ?>
      <tr>
        <td data-label="Vybrat" class="t-check"><?php if (!$d['unit_id']): ?><input type="checkbox" name="ids[]" value="<?= (int) $d['id'] ?>" form="hromadne" aria-label="Vybrat: <?= e($d['title']) ?>"><?php endif ?></td>
        <td data-label="Název"><a href="<?= url('/admin/dokumenty/' . $d['id']) ?>"><strong><?= e($d['title']) ?></strong></a>
          <?php if (!$d['filename']): ?><span class="tag">na starém webu</span><?php endif ?></td>
        <td data-label="Kategorie"><?= CATEGORIES[$d['category']] ?? e($d['category']) ?></td>
        <td data-label="Datum"><?= cz_date($d['doc_date']) ?></td>
        <td data-label="Viditelnost"><?php if ($d['unit_id']): ?>Jen jednotka <?= e(unit_options()[$d['unit_id']] ?? '') ?><?php else: $vKey = vis_key($d); $vOther = $vKey === 'public' ? 'residents' : 'public'; ?>
          <form method="post" action="<?= url('/admin/dokumenty/' . $d['id'] . '/viditelnost') ?>" class="vis-toggle"><?= csrf_field() ?><input type="hidden" name="visibility" value="<?= $vOther ?>">
            <button type="submit" class="vis-btn vis-<?= e($d['visibility']) ?>" title="Kliknutím změníte na: <?= e(mb_strtolower(VISIBILITY[$vOther])) ?>"><?= $vKey !== 'public' ? icon('lock') . ' ' : '' ?><?= e(VISIBILITY[$vKey]) ?> <span class="vis-swap" aria-hidden="true">⇄</span></button></form><?php endif ?></td>
        <td class="t-actions"><a href="<?= url('/admin/dokumenty/' . $d['id']) ?>">Upravit</a> <a href="<?= url('/soubor/' . $d['id']) ?>">Otevřít</a>
          <?= row_delete('/admin/dokumenty/' . $d['id'] . '/smazat', 'Opravdu smazat dokument „' . $d['title'] . '“?', $d['title'], 'Smazat dokument') ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
