<div class="wrap page narrow">
  <?php if ($done): ?>
  <h1>Děkujeme, odpověď máme</h1>
  <p class="lead">Pomůže nám poznat, co výbory opravdu trápí.</p>
  <?php if ($done['contact']): ?><p>Na kontakt, který jste nechali, se ozveme kvůli poděkování: <?= e(opinion_gift_text()) ?>.</p><?php endif ?>
  <p>Chcete vidět, jak by začínal web Vašeho domu? Náhled se nikam neuloží.</p>
  <p><a class="btn" href="<?= url('/registrace') . ($done['house'] !== '' ? '?dum=' . rawurlencode($done['house']) : '') ?>">Podívat se na náhled</a></p>
  <?php else: ?>
  <h1>Co Vám ve výboru bere nejvíc času?</h1>
  <p class="lead">Tři krátké otázky. Stačí odpovědět na jednu, bez přihlášení.</p>
  <form method="post" action="<?= url('/nazor') ?>" class="card form">
    <?= csrf_field() ?>
    <?php if ($error !== ''): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif ?>
    <label><?= e(OPINION_QUESTIONS['time']) ?> <textarea name="time" rows="3" maxlength="<?= OPINION_MAX ?>"><?= e(post('time')) ?></textarea></label>
    <label><?= e(OPINION_QUESTIONS['inform']) ?> <textarea name="inform" rows="2" maxlength="<?= OPINION_MAX ?>" placeholder="Nástěnka, e-maily, skupina v telefonu, správce…"><?= e(post('inform')) ?></textarea></label>
    <label><?= e(OPINION_QUESTIONS['blocker']) ?> <textarea name="blocker" rows="2" maxlength="<?= OPINION_MAX ?>"><?= e(post('blocker')) ?></textarea></label>
    <p class="hint">Nejdřív se můžete <a href="<?= url('/registrace') ?>" target="_blank" rel="noopener">podívat na náhled webu Vašeho domu</a>. Nic se tím nezakládá.</p>
    <h2 class="h-small">Poděkování: <?= e(opinion_gift_text()) ?></h2>
    <p class="hint">Hodnota <?= money_czk(opinion_gift_value()) ?>. AI Vám třeba navrhne oznámení o odstávce nebo odpověď sousedovi. Nechte nám kontakt, ať víme, komu poděkování připsat. Na tom, co napíšete, to nezávisí a nic se samo neobjedná.</p>
    <div class="form-row">
      <label>Dům (nepovinné) <input type="text" name="house" value="<?= e(post('house')) ?>" maxlength="120" placeholder="např. Zahradní 12, Brno"></label>
      <label>E-mail nebo telefon (nepovinné) <input type="text" name="contact" value="<?= e(post('contact')) ?>" maxlength="120" autocomplete="email"></label>
    </div>
    <label class="check"><input type="checkbox" name="news" value="1"<?= post('news') !== '' ? ' checked' : '' ?>> <span>Souhlasím, abyste mi občas e-mailem poslali novinky o Společném WEBu <small>Nepovinné, souhlas můžete kdykoli odvolat.</small></span></label>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <p class="hint">Odpovědi použijeme ke zlepšení webu, kontakt jen kvůli poděkování (<a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">ochrana osobních údajů</a>).</p>
    <div class="actions"><button class="btn btn-big" type="submit">Odeslat odpověď</button></div>
  </form>
  <?php endif ?>
</div>
