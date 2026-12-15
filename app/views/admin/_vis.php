<label>Kdo to uvidí
  <select name="visibility">
    <?php foreach (VISIBILITY as $k => $label): ?><option value="<?= $k ?>"<?= $current === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
  </select>
  <small class="hint">Jen vlastníci: nájemníci obsah na webu neuvidí a nepřijde jim k němu upozornění ani týdenní souhrn.</small>
</label>
