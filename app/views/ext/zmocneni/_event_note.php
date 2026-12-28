<?php /* Zastoupení na stránce shromáždění: $ev, $represents (jednotky, které účet zastupuje), $mine (potvrzené plné moci k vlastním jednotkám), $remote */ ?>
<?php if ($represents): ?>
  <div class="callout grant-note">
    <p><strong>Zastupujete na základě plné moci:</strong> <span translate="no"><?= e(implode(', ', array_map('unit_name', $represents))) ?></span></p>
    <p>Hlasovat budete ze svého účtu, za každou jednotku zvlášť. V sále řekněte u prezence, že chcete hlasovat mobilem.</p>
    <?php if ($remote): ?><p>Můžete se také připojit online.</p><?php endif ?>
  </div>
<?php endif ?>
<?php foreach ($mine as $g): ?>
  <div class="callout grant-note">
    <p><strong>Výbor plnou moc potvrdil.</strong> <span>Bude Vás zastupovat:</span> <span translate="no"><?= e($g['proxy_name']) ?></span></p>
    <p>Když změníte účast nebo jméno zmocněnce, potvrzení přestane platit.</p>
  </div>
<?php endforeach ?>
