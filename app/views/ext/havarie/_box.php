<?php
/* Upozornění na havárii u hlášení závady (app/ext/havarie_lib.php). $havKinds = rozpoznané druhy po odeslání;
   prázdné = skryté, ukáže ho skript během psaní (data-havarie-box). */
$havKinds = $havKinds ?? [];
$havContacts = havarie_contacts();
?>
<div class="hav-box" data-havarie-box role="alert"<?= $havKinds ? '' : ' hidden' ?>>
  <h2><?= icon('alert') ?> <?= $havKinds ? 'Hlášení jsme označili jako havárii' : 'Vypadá to na havárii' ?></h2>
  <ul class="hav-advice">
    <?php foreach (HAVARIE_KINDS as $k => $kind): ?><li data-havarie-kind="<?= $k ?>"<?= in_array($k, $havKinds, true) ? '' : ' hidden' ?>><?= e($kind['advice']) ?></li><?php endforeach ?>
  </ul>
  <p><?= $havKinds ? 'Výbor dostal e-mail s předmětem „HAVÁRIE“. Nečekejte ale na odpověď – ' : 'Hlášení výboru pošlete, ale nečekejte na odpověď – ' ?><strong>volejte hned</strong>:</p>
  <?php if ($havContacts): ?>
  <ul class="hav-phones">
    <?php foreach ($havContacts as $c): ?><li><span><?= e($c['role'] !== '' ? $c['role'] : $c['name']) ?></span> <a href="<?= e(tel_href($c['phone'])) ?>"><?= e($c['phone']) ?></a></li><?php endforeach ?>
  </ul>
  <?php endif ?>
  <ul class="hav-phones hav-general">
    <?php foreach (HAVARIE_NUMBERS as $num => $label): ?><li><span><?= e($label) ?></span> <a href="tel:<?= $num ?>"><?= $num ?></a></li><?php endforeach ?>
  </ul>
  <p class="hint">Při ohrožení života volejte 112 nebo 155. <a href="<?= url('/kontakty') ?>#havarie">Pravidla havarijního servisu</a></p>
</div>
