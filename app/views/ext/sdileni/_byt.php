<?php /* Elektřina ze střechy u obyvatele (stránka Odečty měřidel). $sdi = sdi_for_units(), $units = názvy jednotek. */
foreach ($sdi as $s): $last = (string) array_key_first($s['months']); $x = $s['months'][$last]; ?>
  <section class="card" id="elektrina">
    <h2>Elektřina ze střechy</h2>
    <?php if (count($sdi) > 1): ?><p translate="no"><strong><?= e($units[$s['unit']] ?? '') ?></strong></p><?php endif ?>
    <p class="meter-stat"><strong><?= sdi_kwh($x['shared']) ?></strong> <span>za <?= e(month_label($last)) ?></span></p>
    <?php if (sdi_price() > 0): ?><p><span>Odhad úspory:</span> <strong><?= sdi_kc($x['shared']) ?></strong></p><?php endif ?>
    <details><summary>Všechny měsíce</summary>
    <table class="table" data-no-tools><thead><tr><th>Měsíc</th><th>Ze střechy</th><th>Pokrylo spotřebu</th><?php if (sdi_price() > 0): ?><th>Odhad úspory</th><?php endif ?></tr></thead><tbody>
      <?php foreach ($s['months'] as $ym => $m): ?><tr>
        <td data-label="Měsíc"><span><?= e(month_label($ym)) ?></span><?php if (!$m['full']): ?> <small class="muted">neúplný</small><?php endif ?></td>
        <td data-label="Ze střechy"><strong><?= sdi_kwh($m['shared']) ?></strong></td>
        <td data-label="Pokrylo spotřebu"><?= $m['measured'] ? round($m['shared'] / $m['measured'] * 100) . ' %' : '–' ?></td>
        <?php if (sdi_price() > 0): ?><td data-label="Odhad úspory"><?= sdi_kc($m['shared']) ?></td><?php endif ?>
      </tr><?php endforeach ?>
    </tbody></table></details>
    <p class="hint">Data jsou z Elektroenergetického datového centra a na web je nahrává výbor.<?php if (sdi_price() > 0): ?> <span>Úsporu web počítá z ceny, kterou zadal výbor. Skutečnou částku najdete na faktuře od svého dodavatele.</span><?php endif ?></p>
  </section>
<?php endforeach ?>
