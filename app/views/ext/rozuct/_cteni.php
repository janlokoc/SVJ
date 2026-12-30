<?php /* Čekající dokumenty: jedno odeslání přečte jeden, stránka po nahrání pokračuje sama (assets/app.js, data-autoread). $wait = počet. */
$auto = isset($_GET['cteni']); ?>
  <form method="post" class="callout"<?= $auto ? ' data-autoread="AI čte dokumenty, zbývá: ' . (int) $wait . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="read">
    <p role="status"><?= $auto ? 'AI čte dokumenty, zbývá: ' . $wait . '. Nechte prosím stránku otevřenou, jeden trvá obvykle několik sekund.' : 'Ještě nepřečtené dokumenty: ' . $wait . '.' ?></p>
    <div class="actions"><button class="btn btn-small" type="submit">Pokračovat ve čtení</button></div></form>
