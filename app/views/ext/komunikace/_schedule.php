<?php
/**
 * „Odeslat / zveřejnit později“ (app/ext/planovani_lib.php) – část formuláře zprávy e-mailem a aktuality.
 * @var string $schedWhat ('mailing' | 'post') @var string $schedValue (zadaný čas, „Y-m-d\TH:i“)
 */
$schedPost = $schedWhat === 'post';
?>
<?php if (sched_on()): ?>
<fieldset class="sched-box">
  <legend><?= $schedPost ? 'Zveřejnit později' : 'Odeslat později' ?></legend>
  <div class="form-row">
    <label>Den a čas <input type="datetime-local" name="run_at" value="<?= e(str_replace(' ', 'T', substr($schedValue, 0, 16))) ?>" min="<?= e(date('Y-m-d\TH:i', time() + 300)) ?>"></label>
    <div class="sched-btn"><button class="btn btn-ghost" type="submit" name="action" value="schedule"><?= $schedPost ? 'Naplánovat zveřejnění' : 'Naplánovat odeslání' ?></button></div>
  </div>
  <p class="hint"><?= e(sched_delay_note()) ?> <?= $schedPost ? 'Obyvatelé aktualitu do té doby neuvidí; při zveřejnění dostanou upozornění do telefonu.' : 'Příjemci se spočítají až při odeslání, takže zpráva dojde i lidem, kteří mezitím přibudou.' ?>
    Do té doby jde položka upravit nebo zrušit v části <a href="<?= url('/admin/naplanovano') ?>">Naplánované odeslání</a>.</p>
</fieldset>
<?php elseif (shop_shown()): ?>
<p class="hint"><?= $schedPost ? 'Zveřejnit aktualitu' : 'Odeslat zprávu' ?> v přesný den a čas umožňuje edice Standard – <a href="<?= url('/admin/naplanovano') ?>">vyzkoušet</a>.</p>
<?php endif ?>
