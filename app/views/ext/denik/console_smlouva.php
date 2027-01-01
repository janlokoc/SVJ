<?php /** Oznámení změny smlouvy o zpracování. @var string $from @var int $sent @var array $waiting @var array $agreed @var string $aiFrom @var array $preview @var bool $lawyer @var array $r2Missing @var array $r2Agreed */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Změna smlouvy</h1></header>
  <p class="lead">Změnu smlouvy domům oznamujeme <?= DPAZ_DAYS ?> dní předem. S kopií záloh mohou souhlasit dřív.</p>
  <?php if ($r2Missing || $r2Agreed): ?>
  <section class="card" id="souhlas">
    <h2>Kopie záloh dřív, se souhlasem domu</h2>
    <p>Dům, který s kopií v Cloudflare písemně souhlasí, nemusí čekat <?= DPAZ_DAYS ?> dní. Stačí odpověď e-mailem od předsedy nebo člena výboru. Pokud za dům musí podle stanov nebo rejstříku jednat dva, potřebujete odpověď od obou. Odpovědi si uložte. Nových webů se ptát nemusíte: od prvního zápisu je kopie ve smlouvě, kterou přijímají při založení.</p>
    <details><summary>Text pro domy</summary><p class="pre-line"><?= nl2br(e(dpaz_r2_ask())) ?></p></details>
    <?php foreach ($r2Agreed as $slug => $day): ?>
    <form method="post" data-confirm="Zrušit zapsaný souhlas domu <?= e((string) $slug) ?>?"><?= csrf_field() ?><input type="hidden" name="co" value="zrusit"><input type="hidden" name="dum" value="<?= e((string) $slug) ?>">
      <p><strong><?= e((string) $slug) ?></strong> souhlasí, zapsáno <?= e(cz_date($day)) ?>. <button class="btn btn-small btn-ghost" type="submit">Zrušit</button></p></form>
    <?php endforeach ?>
    <?php if ($r2Missing): ?>
    <form method="post" class="form" data-confirm="Zapsat souhlas? Domům přijde potvrzení e-mailem a kopie jejich záloh se začnou ukládat do Cloudflare."><?= csrf_field() ?><input type="hidden" name="co" value="souhlas">
      <?php foreach ($r2Missing as $slug => $name): ?><label class="check"><input type="checkbox" name="domy[]" value="<?= e((string) $slug) ?>"> <span><?= e($name) ?> <small><?= e((string) $slug) ?></small></span></label><?php endforeach ?>
      <label class="check"><input type="checkbox" name="pisemne" value="1" required> <span>Mám písemný souhlas vybraných domů a výslovně se týká Cloudflare</span></label>
      <button class="btn" type="submit">Zapsat souhlas</button>
    </form>
    <?php endif ?>
  </section>
  <?php endif ?>
  <?php if ($from === '' && !$lawyer): ?><p class="callout"><strong>Oznámení zatím neposílejte.</strong> Na zápis souhlasu nemá vliv. Znění má nejdřív potvrdit právník. Kdyby ho pak změnil, musely by domy dostat další oznámení. <a href="<?= url('/zarizeni') ?>#podklad-pravnik">Podklad pro právníka</a></p><?php endif ?>
  <?php if ($from === '' && $aiFrom !== ''): ?><p class="callout">AI v deníku už jste domům oznámili, platí od <?= e(cz_date($aiFrom)) ?>. Teď dostanou jen zbytek.</p><?php endif ?>
  <?php if ($from !== ''): ?><p class="callout"><strong><?= $from <= date('Y-m-d') ? 'Změna platí od ' : 'Změna začne platit ' ?><?= e(cz_date($from)) ?>.</strong> Oznámení dostalo domů: <?= $sent ?>.</p><?php endif ?>
  <?php if ($agreed): ?><p>S AI v deníku souhlasil dům sám předem: <strong><?= count($agreed) ?></strong> (<?= e(implode(', ', $agreed)) ?>).</p><?php endif ?>
  <section class="card">
    <h2>Co se do smlouvy doplní</h2>
    <p><strong>Zálohy:</strong> <?= e(DPAZ_R2_TEXT) ?></p>
    <p><strong>AI:</strong> mezi údaje předávané AI přibude <?= e(DPAZ_TEXT) ?>.</p>
    <?php if (in_array('zneni', $preview, true)): ?><p><strong>Úplnější výčet:</strong> <?= e(DPAZ_ZNENI_TEXT) ?></p>
    <details><summary>Zobrazit nové znění článků 2 a 4</summary><div class="prose"><?= format_text(implode("\n", dpaz_new_articles())) ?></div></details><?php endif ?>
    <details><summary>Zobrazit e-mail pro domy</summary><p class="pre-line"><?= nl2br(e(dpaz_mail_text(date('Y-m-d', strtotime('+' . DPAZ_DAYS . ' days')), $preview))) ?></p></details>
  </section>
  <?php if ($waiting || $from === ''): ?>
  <form method="post" class="card form" data-confirm="Odeslat oznámení e-mailem správcům domů (<?= count($waiting) ?>)?<?= $lawyer ? '' : ' Právník znění ještě nepotvrdil.' ?>"><?= csrf_field() ?>
    <h2><?= $from === '' ? 'Oznámit domům' : 'Oznámení ještě nemají' ?></h2>
    <p>Čeká domů: <strong><?= count($waiting) ?></strong>. <?= in_array('r2', $preview, true) ? 'AI v deníku a kopii záloh bude mít dům ' . DPAZ_DAYS . ' dní po oznámení, pokud s nimi nesouhlasil dřív.' : 'Kopie záloh se oznámení už netýká, AI v deníku bude mít dům ' . DPAZ_DAYS . ' dní po něm, pokud s ní nesouhlasil dřív.' ?></p>
    <?php if ($from !== '' && $waiting): ?><p class="hint"><?= e(implode(', ', $waiting)) ?>. Lhůta <?= DPAZ_DAYS ?> dní jim začne běžet dnem odeslání.</p><?php endif ?>
    <button class="btn" type="submit"><?= $from === '' ? 'Odeslat oznámení' : 'Poslat zbývajícím' ?></button>
  </form>
  <?php endif ?>
</div>
