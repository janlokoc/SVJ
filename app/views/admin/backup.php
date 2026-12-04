<div class="wrap page narrow">
  <header class="page-head"><h1>Záloha dat</h1>
    <p class="lead">Stáhne jeden soubor ZIP se všemi daty webu a nahranými dokumenty (<?= $files ?> souborů, <?= e(file_size($size) ?: '0 kB') ?>).</p></header>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <label>Pro stažení zadejte své heslo <input type="password" name="current_password" id="backup-password" autocomplete="current-password" required></label>
    <button class="btn btn-big" type="submit">Stáhnout zálohu</button>
    <p class="hint">Záloha obsahuje osobní údaje obyvatel, proto ji uchovávejte bezpečně (ne v e-mailu ani na sdíleném disku). Doporučujeme stahovat ji pravidelně, například jednou měsíčně a před každou větší změnou.</p>
    <p class="hint">Obnovu ze zálohy dělá na požádání <?= plan_managed() ? 'provozovatel služby – napište mu přes „Nahlásit problém nebo nápad“ dole na stránce' : 'správce serveru, na kterém web běží' ?>; soubor zálohy mějte připravený. Stejně lze web přestěhovat jinam.</p>
    <p class="hint">Stejná data stáhnete i v <a href="<?= url('/admin/data-domu') ?>#export">Data a smlouva → Export všech dat domu</a>: obsah obou souborů je stejný, export má jen data upravená pro čtení člověkem a je i v edici Zdarma (jednou za <?= EXPORT_FREE_DAYS ?> dní). Pro pravidelné zálohování používejte tuto stránku.</p>
  </form>
</div>
