<?php /* Program shromáždění po bodech. $ev, $points (uložené nebo z odeslaného formuláře), $errors */
$rows = array_values($points);
for ($i = 0; $i < 3; $i++) {
    $rows[] = ['title' => '', 'vote' => 0, 'body' => '', 'motion' => '', 'majority' => 'half'];
}
?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">← <?= e($ev['title']) ?></a></p>
  <header class="page-head"><h1>Program shromáždění</h1>
    <p class="lead">Každý bod zvlášť: název, zda se o něm hlasuje, vysvětlení pro vlastníky a znění návrhu usnesení. Z bodů se složí pozvánka, podklady k tisku, návrhy k hlasování i zápis. <?= help_link('shromazdeni', 'Jak na to?') ?></p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" class="assembly-program">
    <?= csrf_field() ?>
    <?php foreach ($rows as $i => $pt): $empty = $pt['title'] === ''; ?>
    <fieldset class="card form assembly-point<?= $empty ? ' is-empty' : '' ?>">
      <legend><?= $empty ? 'Nový bod' : 'Bod ' . ($i + 1) ?></legend>
      <div class="form-row">
        <label class="point-order">Pořadí <input type="number" name="order[<?= $i ?>]" value="<?= $empty ? '' : $i + 1 ?>" min="1" max="99" inputmode="numeric"></label>
        <label class="point-title">Název bodu <input type="text" name="title[<?= $i ?>]" value="<?= e($pt['title']) ?>" maxlength="300" placeholder="např. Schválení účetní závěrky za rok 2026"></label>
      </div>
      <label class="check"><input type="checkbox" name="vote[<?= $i ?>]" value="1"<?= $pt['vote'] ? ' checked' : '' ?>> <span>O bodu se hlasuje <small>Bod se nabídne jako návrh k hlasování a dostane sčítací arch a řádek na hlasovacím lístku.</small></span></label>
      <label>Vysvětlení pro vlastníky <small class="muted">(nepovinné – objeví se v pozvánce a na webu)</small>
        <textarea name="body[<?= $i ?>]" rows="3" maxlength="4000"><?= e($pt['body']) ?></textarea></label>
      <div class="form-row">
        <label class="point-motion">Návrh usnesení <small class="muted">(znění, o kterém se hlasuje)</small> <input type="text" name="motion[<?= $i ?>]" value="<?= e($pt['motion']) ?>" maxlength="300" placeholder="Shromáždění schvaluje účetní závěrku za rok 2026."></label>
        <label>Potřebná většina <select name="majority[<?= $i ?>]"><?php foreach (MAJORITY as $k => $mj): ?><option value="<?= $k ?>"<?= ($pt['majority'] ?? 'half') === $k ? ' selected' : '' ?>><?= e($mj[0]) ?></option><?php endforeach ?></select></label>
      </div>
      <?php if (!$empty): ?><p class="hint">Bod odstraníte tak, že smažete jeho název.</p><?php endif ?>
    </fieldset>
    <?php endforeach ?>
    <p class="hint">Potřebujete víc bodů? Uložte – objeví se další prázdné. Potřebnou většinu (např. 3/4 u změny stanov) určují zákon a stanovy; web počítá podle té, kterou zvolíte.</p>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit program</button><a class="btn btn-ghost" href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">Zpět</a></div>
  </form>
</div>
