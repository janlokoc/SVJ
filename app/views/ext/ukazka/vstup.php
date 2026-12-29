<?php /* Vstup do ukázky SVJ: jedna věc k vyzkoušení – shromáždění od pozvánky po zápis (app/ext/ukazka_lib.php) */ ?>
  <div class="card tour-start">
    <p><a class="btn btn-big" href="<?= e(demo_tour_link(1)) ?>" rel="nofollow">Začít pozvánkou</a></p>
    <ol class="tour-list">
      <li><strong>Pozvánka</strong> <span class="muted">Výbor ji má předvyplněnou a pošle ji všem najednou.</span></li>
      <li><strong>Kdo přijde</strong> <span class="muted">Vlastník odpoví jedním klepnutím nebo dá plnou moc.</span></li>
      <li><strong>Na schůzi</strong> <span class="muted">Web spočítá hlasy a řekne, zda se dá hlasovat.</span></li>
      <li><strong>Zápis</strong> <span class="muted">Účast a výsledky v něm jsou hned po schůzi.</span></li>
    </ol>
  </div>
  <form method="post" action="<?= url('/demo-prihlaseni') ?>" class="tour-self"><?= csrf_field() ?>
    <span>Raději se rozhlédnete sami?</span>
    <button class="btn btn-ghost btn-small" type="submit" name="jako" value="admin">Jako výbor</button>
    <button class="btn btn-ghost btn-small" type="submit" name="jako" value="resident">Jako vlastník</button>
  </form>
