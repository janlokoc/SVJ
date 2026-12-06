<div class="wrap page">
  <header class="page-head"><h1>Kompas</h1><p class="lead">Vedlejší projekt: trénink na přijímačky s vyhodnocením a trendem. Nikde na webu služby na něj nevede odkaz a vyhledávače ho nevidí.</p></header>
  <section class="card">
    <h2>Odkaz s pozvánkou</h2>
    <?php if ($code !== ''): $link = platform_url('/kompas/pozvanka/' . $code); ?>
    <p>Kdo má tento odkaz, může si založit účet. Pošlete ho jen těm, komu chcete přístup dát:</p>
    <p><input type="text" readonly value="<?= e($link) ?>" aria-label="Odkaz s pozvánkou" class="copy-field"></p>
    <p>Přihlášení už založených účtů: <a href="<?= e(platform_url('/kompas')) ?>"><?= e(platform_url('/kompas')) ?></a></p>
    <form method="post" class="actions"><?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit" name="akce" value="novy">Vytvořit nový odkaz (starý přestane platit)</button>
      <button class="btn btn-ghost" type="submit" name="akce" value="vypnout">Vypnout Kompas</button>
    </form>
    <?php else: ?>
    <p>Kompas je vypnutý – jeho adresy odpovídají „stránka nenalezena“.</p>
    <form method="post"><?= csrf_field() ?><button class="btn" type="submit" name="akce" value="novy">Zapnout a vytvořit odkaz s pozvánkou</button></form>
    <?php endif ?>
  </section>
  <section class="card">
    <h2>Využití</h2>
    <?php if ($counts): ?>
    <p>Účtů rodičů: <strong><?= (int) $counts['accounts'] ?></strong> · profilů dětí: <strong><?= (int) $counts['children'] ?></strong> · zodpovězených úloh: <strong><?= (int) $counts['answers'] ?></strong> · zapsaných testů: <strong><?= (int) $counts['tests'] ?></strong><?= $counts['last'] !== '' ? ' · poslední trénink ' . e(cz_datetime($counts['last'])) : '' ?></p>
    <?php else: ?><p class="muted">Zatím bez dat.</p><?php endif ?>
    <p class="hint">Konzole záměrně neukazuje e-maily, jména dětí ani výsledky. Data jsou v souboru storage/kompas.sqlite a jsou součástí zálohy.</p>
  </section>
</div>
