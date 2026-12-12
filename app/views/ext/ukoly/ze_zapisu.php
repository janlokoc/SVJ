<?php $act = url('/admin/ukoly/ze-zapisu/' . $src['kind'] . '/' . (int) $src['id']); $open = array_values(array_filter($src['resolutions'], fn($r) => !$r['exists'])); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url($src['back']) ?>">← <?= $src['kind'] === 'schuze' ? 'Schůze výboru' : 'Zápis ze shromáždění' ?></a></p>
  <header class="page-head"><h1>Úkoly ze zápisu</h1>
    <p class="lead"><?= e($src['title']) ?>. Vyberte, které úkoly založit – objeví se v části <a href="<?= url('/admin/ukoly') ?>">Úkoly a usnesení</a> s odkazem na <?= $src['kind'] === 'schuze' ? 'bod schůze' : 'usnesení' ?>.</p></header>
  <?php if ($ro): ?><p class="callout">Kontrolní komise vidí návrhy jen pro čtení.</p><?php endif ?>
  <?php if ($error): ?><p class="callout error" role="alert"><?= e($error) ?></p><?php endif ?>

  <?php if ($proposal !== null): $items = $proposal['items']; ?>
  <section class="card" id="navrh">
    <h2>Návrh úkolů<?= !empty($proposal['demo']) ? ' <span class="tag zu-demo">ukázka</span>' : '' ?></h2>
    <?php if (!empty($proposal['demo'])): ?><p class="hint">Na ukázkovém webu se AI nevolá – tento návrh je sestavený bez AI z přijatých usnesení a vět zápisu („zajistí… do …“).</p>
    <?php else: ?><p class="hint">Návrh napsal AI pomocník z textu zápisu. Před založením ho zkontrolujte a upravte.</p><?php endif ?>
    <?php if (!$items): ?><p class="empty">Ze zápisu nevyplývá žádný úkol.</p><?php else: ?>
    <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="create">
      <div class="table-wrap"><table class="table zu-table">
        <thead><tr><th>Založit</th><th>Úkol</th><th>Řeší</th><th>Termín</th><th><?= $src['kind'] === 'schuze' ? 'Bod' : 'Usnesení' ?></th></tr></thead>
        <tbody>
        <?php foreach ($items as $i => $it): ?>
          <tr>
            <td data-label="Založit"><label class="check"><input type="checkbox" name="rows[<?= $i ?>][on]" value="1" checked><span class="sr-only">Založit úkol <?= $i + 1 ?></span></label></td>
            <td data-label="Úkol"><input type="text" name="rows[<?= $i ?>][title]" value="<?= e($it['title']) ?>" maxlength="250" aria-label="Úkol <?= $i + 1 ?>"></td>
            <td data-label="Řeší"><select name="rows[<?= $i ?>][assignee_id]" aria-label="Řeší – úkol <?= $i + 1 ?>"><option value="0">—</option><?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $it['assignee_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?></select></td>
            <td data-label="Termín"><input type="date" name="rows[<?= $i ?>][due_date]" value="<?= e($it['due_date']) ?>" aria-label="Termín – úkol <?= $i + 1 ?>"></td>
            <td data-label="<?= $src['kind'] === 'schuze' ? 'Bod' : 'Usnesení' ?>"><select name="rows[<?= $i ?>][point]" aria-label="Vazba – úkol <?= $i + 1 ?>"><option value="0">—</option><?php foreach ($src['points'] as $n => $p): ?><option value="<?= $n ?>"<?= (int) $it['point'] === $n ? ' selected' : '' ?>><?= $n ?>. <?= e(mb_strimwidth($p['label'], 0, 60, '…')) ?></option><?php endforeach ?></select></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
      <?php if (!$ro): ?><div class="actions"><button class="btn" type="submit">Založit vybrané úkoly</button></div><?php endif ?>
    </form>
    <?php endif ?>
  </section>
  <?php endif ?>

  <section class="card" id="usneseni">
    <h2>Z přijatých usnesení</h2>
    <p class="hint">Každé přijaté usnesení může být jeden úkol. Funguje bez AI.</p>
    <?php if (!$src['resolutions']): ?><p class="empty"><?= $src['kind'] === 'schuze' ? 'Schůze zatím nemá žádné přijaté usnesení (bod s návrhem usnesení a hlasováním).' : 'Ke shromáždění zatím není žádné přijaté usnesení (uzavřené hlasování).' ?></p>
    <?php else: ?>
    <form method="post" action="<?= $act ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="resolutions">
      <ul class="plain-list zu-res">
      <?php foreach ($src['resolutions'] as $i => $r): ?>
        <li><label class="check"><input type="checkbox" name="pick[]" value="<?= $i ?>"<?= $r['exists'] ? ' disabled' : ' checked' ?>> <?= e($r['title']) ?></label><?= $r['exists'] ? ' <small class="muted">úkol už je založený</small>' : '' ?></li>
      <?php endforeach ?>
      </ul>
      <?php if (!$ro && $open): ?><div class="actions"><button class="btn<?= $proposal !== null ? ' btn-ghost' : '' ?>" type="submit">Založit úkoly z usnesení</button></div><?php endif ?>
    </form>
    <?php endif ?>
  </section>

  <?php if (!$ro): ?><?= ai_budget_note('Ze zápisu Vám AI vypíše úkoly a usnesení s termínem a tím, kdo je má na starosti.') ?><?php endif ?>
  <?php if ($aiOn && !$ro): ?>
  <section class="card">
    <h2>Návrh pomocí AI</h2>
    <?= zu_ai_form_open($act, ' class="form"') ?>
      <?php if ($src['kind'] === 'shromazdeni'): ?>
        <label>Text zápisu (průběh jednání) <textarea name="text" rows="6" placeholder="Vložte průběh jednání ze zápisu"><?= e($text) ?></textarea></label>
      <?php else: ?>
        <p class="hint">Použije se program, podklady, usnesení a průběh jednání ze schůze (nejvýše <?= number_format(ZU_MAX_INPUT, 0, ',', ' ') ?> znaků).</p>
      <?php endif ?>
      <div class="actions"><button class="btn<?= $proposal !== null ? ' btn-ghost' : '' ?>" type="submit"><?= $proposal !== null ? 'Navrhnout znovu' : 'Navrhnout úkoly ze zápisu' ?></button></div>
      <p class="hint"><?= !empty($GLOBALS['DEMO']) ? 'Na ukázkovém webu se AI nevolá – návrh se sestaví bez AI.' : 'Text zápisu a jména členů výboru a řešitelů se odešlou ke zpracování službě Claude (Anthropic); počítá se jedno použití AI.' ?></p>
    </form>
  </section>
  <?php endif ?>
</div>
