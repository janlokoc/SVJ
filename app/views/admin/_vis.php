<label>Kdo to uvidí
  <select name="visibility">
    <?php $visObor = function_exists('obor') && obor() !== ''; foreach (VISIBILITY as $k => $label): if ($visObor && $k === 'owners' && $current !== 'owners') { continue; } /* na webu spolku jsou jen členové */ ?><option value="<?= $k ?>"<?= $current === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
  </select>
  <?php if (!$visObor): ?><small class="hint">Jen vlastníci: nájemníci obsah na webu neuvidí a nepřijde jim k němu upozornění ani týdenní souhrn.</small><?php endif ?>
</label>
