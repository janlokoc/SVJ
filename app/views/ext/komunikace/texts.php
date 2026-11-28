<div class="wrap page">
  <header class="page-head"><h1>Texty automatických e-mailů</h1>
    <p class="lead">Web posílá některé zprávy sám. U těch hlavních si můžete upravit oslovení na začátku a text na konci – třeba podepsat zprávu jménem výboru. Údaje, odkaz na web a zákonná upozornění doplňuje web vždy sám, ty změnit ani omylem smazat nejde.</p></header>
  <table class="table">
    <thead><tr><th>Zpráva</th><th>Kdy se posílá</th><th>Text</th><th></th></tr></thead>
    <tbody>
    <?php foreach (MAIL_TEMPLATES as $k => $t): $cur = mail_tpl_get($k); ?>
      <tr>
        <td data-label="Zpráva"><strong><?= e($t[0]) ?></strong></td>
        <td data-label="Kdy se posílá"><?= e($t[1]) ?></td>
        <td data-label="Text"><?= $cur['custom'] ? '<span class="tag">upravený</span>' : '<span class="muted">výchozí</span>' ?></td>
        <td><a class="btn btn-small btn-ghost" href="<?= url('/admin/texty-emailu/' . $k) ?>">Upravit</a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
