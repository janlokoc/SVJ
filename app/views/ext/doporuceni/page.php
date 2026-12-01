<?php /* Doporučení dodavatelů. $rows, $recs, $field */ ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/dodavatele') ?>">← Dodavatelé</a></p>
  <header class="page-head"><h1>Doporučení dodavatelů</h1>
    <p class="lead">Hledáte revizního technika, instalatéra nebo úklidovou firmu? Podívejte se, jak je hodnotí jiné domy na Společném webu – a ohodnoťte své dodavatele.</p></header>

  <section class="card" aria-labelledby="rec-h">
    <h2 id="rec-h">Hodnocení z jiných domů</h2>
    <form method="get" action="<?= url('/admin/dodavatele/doporuceni') ?>" class="filter-row">
      <label>Obor nebo firma <input type="search" name="obor" value="<?= e($field) ?>" placeholder="např. výtahy, revize, úklid"></label>
      <button class="btn btn-small" type="submit">Hledat</button>
    </form>
    <?php if (!$recs): ?><p class="empty"><?= $field !== '' ? 'Pro „' . e($field) . '“ zatím žádný jiný dům hodnocení nesdílí.' : 'Zatím žádný jiný dům hodnocení nesdílí. Buďte první – ohodnoťte své dodavatele níže.' ?></p><?php else: ?>
    <table class="table"><thead><tr><th>Firma</th><th>Obor</th><th>Hodnocení</th><th>Domů</th><th>Dodržení termínu</th></tr></thead><tbody>
      <?php foreach ($recs as $r): ?><tr>
        <td data-label="Firma"><strong><?= e($r['name']) ?></strong><br><small class="muted">IČO <?= e($r['ico']) ?></small></td>
        <td data-label="Obor"><?= e($r['field']) ?></td>
        <td data-label="Hodnocení"><?= e(str_replace('.', ',', (string) $r['avg'])) ?> z 5</td>
        <td data-label="Domů"><?= (int) $r['houses'] ?></td>
        <td data-label="Dodržení termínu"><?= $r['on_time_known'] ? (int) $r['on_time_yes'] . ' z ' . (int) $r['on_time_known'] . ' domů' : '–' ?></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php endif ?>
    <p class="hint">Hodnocení sdílejí výbory dobrovolně. Neukazuje se, který dům hodnotil. Jde o zkušenosti jiných domů, ne o doporučení provozovatele služby.</p>
  </section>

  <section class="card" id="vase" aria-labelledby="mine-h">
    <h2 id="mine-h">Vaši dodavatelé</h2>
    <?php if (!$rows): ?><p class="empty">V evidenci zatím nejsou žádní dodavatelé. <a href="<?= url('/admin/dodavatele/novy') ?>">Přidat dodavatele</a></p><?php else: ?>
    <?php foreach ($rows as $r): ?>
      <form method="post" action="<?= url('/admin/dodavatele/doporuceni') ?>" class="supplier-rate"><?= csrf_field() ?><input type="hidden" name="supplier_id" value="<?= (int) $r['id'] ?>">
        <p><strong><?= e($r['name']) ?></strong><?= $r['field'] !== '' ? ' <span class="muted">· ' . e($r['field']) . '</span>' : '' ?><?= $r['shared'] ? ' <span class="tag">sdíleno</span>' : '' ?></p>
        <div class="form-row">
          <label>IČO <input type="text" name="ico" inputmode="numeric" maxlength="8" value="<?= e((string) $r['ico']) ?>"></label>
          <label>Spokojenost <select name="score"><option value="0">–</option><?php foreach (SUPRATE_SCORES as $k => $label): ?><option value="<?= $k ?>"<?= (int) $r['score'] === $k ? ' selected' : '' ?>><?= $k ?> – <?= e($label) ?></option><?php endforeach ?></select></label>
          <label>Dodržel termín <select name="on_time"><?php foreach (SUPRATE_ON_TIME as $k => $label): ?><option value="<?= $k ?>"<?= (int) $r['on_time'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
        </div>
        <label class="check"><input type="checkbox" name="shared" value="1"<?= $r['shared'] ? ' checked' : '' ?>> <span>Sdílet s ostatními domy (jen IČO, název firmy, obor a hodnocení)</span></label>
        <div class="actions"><button class="btn btn-small" type="submit">Uložit</button></div>
      </form>
    <?php endforeach ?>
    <?php endif ?>
  </section>
</div>
