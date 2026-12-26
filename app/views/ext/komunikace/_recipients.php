<?php
/**
 * Výběr příjemců hromadné zprávy (app/ext/komunikace_lib.php) s počtem, komu zpráva odejde.
 * @var string $rcptWho @var string $rcptWhere @var array $rcptCounts („komu|kde“ => počet) @var bool $rcptWhoSelect (false = jen vlastníci, např. SMS)
 */
$rcptPlaces = rcpt_places();
$rcptN = (int) ($rcptCounts[$rcptWho . '|' . ($rcptWho === 'committee' ? '' : $rcptWhere)] ?? 0);
$rcptDative = fn(int $n) => $n . ($n === 1 ? ' příjemci' : ' příjemcům');
?>
<fieldset class="rcpt-pick" data-rcpt-pick data-counts="<?= e(json_encode($rcptCounts)) ?>">
  <legend>Komu</legend>
  <div class="form-row">
    <?php if ($rcptWhoSelect): ?>
    <label>Příjemci <select name="audience" data-rcpt-who>
      <?php foreach (RCPT_WHO as $k => $label): if ($k === 'committee' && !rcpt_on()) { continue; } ?><option value="<?= $k ?>"<?= $rcptWho === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select></label>
    <?php else: ?><input type="hidden" name="audience" value="owners" data-rcpt-who><?php endif ?>
    <?php if (count($rcptPlaces) > 1): ?>
    <label>Část domu <select name="scope" data-rcpt-where<?= $rcptWho === 'committee' ? ' disabled' : '' ?>>
      <?php foreach ($rcptPlaces as $group => $items): ?>
        <?php if ($group !== ''): ?><optgroup label="<?= e($group) ?>"><?php endif ?>
        <?php foreach ($items as $k => $label): ?><option value="<?= e($k) ?>"<?= $rcptWhere === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
        <?php if ($group !== ''): ?></optgroup><?php endif ?>
      <?php endforeach ?>
    </select></label>
    <?php endif ?>
  </div>
  <p class="rcpt-count" aria-live="polite">Zpráva odejde <strong data-rcpt-count><?= e($rcptDative($rcptN)) ?></strong>.</p>
  <?php if (!rcpt_on() && !shop_shown()): /* aplikace pro iPhone vyšší edici nenabízí */ ?>
  <?php elseif (!rcpt_on()): ?>
    <p class="hint">Poslat zprávu jen jednomu vchodu, patru, výboru nebo vlastní skupině jednotek (např. garážím) umožňuje edice Standard – <a href="<?= url('/admin/skupiny-prijemcu') ?>">vyzkoušet</a>.</p>
  <?php elseif ($rcptWhoSelect): ?>
    <p class="hint">Výbor = správci webu a lidé s funkcí ve výboru. Vlastní skupiny jednotek (např. Garáže) nastavíte v části <a href="<?= url('/admin/skupiny-prijemcu') ?>">Skupiny příjemců</a>.</p>
  <?php endif ?>
</fieldset>
