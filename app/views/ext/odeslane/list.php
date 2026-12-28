<?php /* Odeslané e-maily a SMS. $rows, $q, $days */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Odeslané e-maily a SMS</h1>
    <p class="lead">Komu a kdy web poslal e-mail nebo SMS – například pozvánku na shromáždění, upozornění na spotřebu nebo připomínku platby. Obsah e-mailů se neukládá, jen adresát a předmět. Záznamy e-mailů se mažou po <?= SENTLOG_KEEP_DAYS ?> dnech.</p></header>
  <form method="get" action="<?= url('/admin/odeslane') ?>" class="form-row">
    <label>Hledat adresáta nebo předmět <input type="search" name="q" value="<?= e($q) ?>" maxlength="100"></label>
    <label>Období <select name="dni"><?php foreach ([30 => '30 dní', 90 => '90 dní', 365 => 'rok'] as $d => $l): ?><option value="<?= $d ?>"<?= $days === $d ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label>
    <button class="btn btn-ghost" type="submit">Zobrazit</button>
  </form>
  <?php if (!$rows): ?><p class="empty">Za zvolené období nic neodešlo<?= $q !== '' ? ' (nebo nic neodpovídá hledání)' : '' ?>.</p><?php else: ?>
  <p class="hint"><?= count($rows) ?> zpráv<?= count($rows) >= 500 ? ' (zobrazeno posledních 500 – zužte hledání)' : '' ?>. „Odesláno“ znamená předáno k doručení; doručení do schránky příjemce web neověřuje.</p>
  <table class="table"><thead><tr><th>Kdy</th><th>Kanál</th><th>Komu</th><th>Předmět / text</th><th>Stav</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td data-label="Kdy"><?= e(cz_datetime(substr($r['at'], 0, 16))) ?></td><td data-label="Kanál"><?= ['sms' => 'SMS', 'dopis' => 'dopis'][$r['channel']] ?? 'e-mail' ?></td>
    <td data-label="Komu"><?= e($r['to']) ?></td><td data-label="Předmět"><?= e($r['what']) ?></td><td data-label="Stav"><?= $r['ok'] ? 'odesláno' : '<strong>nepodařilo se</strong>' ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
</div>
