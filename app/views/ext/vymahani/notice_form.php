<?php /* Výzva před podáním návrhu – úprava textu před tiskem. $c, $text, $owners */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/platby/vymahani/' . (int) $c['unit']['id']) ?>">← Vymáhání dluhu – <?= e(unit_name($c['unit'])) ?></a></p>
  <header class="page-head"><h1>Výzva před podáním návrhu</h1>
    <p class="lead">Text je předvyplněný z údajů webu. Upravte ho, vytiskněte nebo stáhněte ve Wordu, podepište a pošlete doporučeně na adresu pro doručování dlužníka. Odeslání pak zapište v průběhu případu – návrh soudu lze podat nejdřív za <?= VYM_NOTICE_MIN_DAYS ?> dnů.</p></header>
  <form method="post" class="card form" id="vyzva"><?= csrf_field() ?>
    <label>Adresát <textarea name="addressee" rows="3" maxlength="500" placeholder="Jméno a adresa pro doručování"><?= e(implode("\n", array_column($owners, 'name'))) ?></textarea>
      <small>Jména jsou z evidence webu; adresu pro doručování doplňte (web ji nezná).</small></label>
    <label>Text výzvy <textarea name="text" rows="14" maxlength="8000"><?= e($text) ?></textarea></label>
    <?php $aiTarget = '#vyzva textarea[name=text]'; $aiTasks = ['polish']; $aiContext = 'Výzva společenství vlastníků dlužníkovi před podáním návrhu soudu. Částky, data a účet neměň.'; $aiFields = []; $aiOutput = null; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <div class="actions"><button class="btn" type="submit">Náhled k tisku</button> <button class="btn btn-ghost" type="submit" name="word" value="1">Stáhnout ve Wordu</button></div>
    <p class="hint">Text se na webu neukládá. Nejde o právní radu; u vyšších dluhů nechte výzvu zkontrolovat advokátem.</p>
  </form>
</div>
