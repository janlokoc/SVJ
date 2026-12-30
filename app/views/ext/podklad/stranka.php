<?php /** Podklad pro účetní. @var array $sections @var array $answers @var array $p @var string $action */ $n = 0; ?>
<div class="wrap page udot">
  <header class="page-head"><h1>Jak web účtuje společenství vlastníků</h1></header>
  <p class="lead">Prosíme o kontrolu. U každého bodu označte, jestli takové účtování souhlasí, a když ne, napište, jak má být.</p>
  <p>Společný WEB je služba pro výbory domů. Z plateb, faktur a předpisů záloh má sestavit účetní deník a později návrh závěrky. Co nepotvrdíte, domům nezapneme. Úřadům web nic neposílá.</p>
  <p>U bodů označených „Zdroje se liší“ jsme našli víc způsobů účtování. Na nich nám záleží nejvíc.</p>
  <p>Odpovědi se ukládají samy. Stránku můžete zavřít a vrátit se k ní přes stejný odkaz, i na jiném počítači.</p>
  <nav class="card" aria-labelledby="udot-obsah"><h2 id="udot-obsah" class="h-small">Obsah</h2><ol><?php foreach ($sections as $s): ?><li><a href="#<?= e($s['id']) ?>"><?= e($s['title']) ?></a></li><?php endforeach ?></ol></nav>
  <form method="post" action="<?= e($action) ?>" class="form" data-udot data-udot-csrf="<?= url('/hlaseni/token') ?>"><?= csrf_field() ?>
    <p class="udot-stav" role="status" aria-live="polite"><strong data-udot-count>Zodpovězeno <?= $p['done'] ?> z <?= $p['total'] ?></strong> <span data-udot-state></span></p>
    <?php foreach ($sections as $s): ?>
    <section id="<?= e($s['id']) ?>" class="udot-cast"><h2><?= e($s['title']) ?></h2>
      <?php foreach ((array) $s['text'] as $par): ?><p><?= e($par) ?></p><?php endforeach ?>
      <?php foreach ($s['items'] as $id => $it): $n++; $a = $answers[$id] ?? ['answer' => '', 'note' => '']; ?>
      <article class="card udot-bod" data-udot-item="<?= e($id) ?>" id="bod-<?= e($id) ?>">
        <?php require __DIR__ . '/_bod.php'; ?>
        <fieldset><legend><?= e($it['question'] ?? 'Souhlasí?') ?></legend>
          <?php foreach (UDOT_ANSWERS as $k => $label): ?><label class="check"><input type="radio" name="a[<?= e($id) ?>]" value="<?= $k ?>"<?= $a['answer'] === $k ? ' checked' : '' ?>> <span><?= e($label) ?></span></label><?php endforeach ?></fieldset>
        <label>Poznámka, při „ne“ prosíme, jak to má být <textarea name="n[<?= e($id) ?>]" rows="2" maxlength="<?= UDOT_NOTE_MAX ?>"><?= e($a['note']) ?></textarea></label>
      </article>
      <?php endforeach ?>
    </section>
    <?php endforeach ?>
    <section class="card" data-udot-item="<?= UDOT_GENERAL ?>"><h2>Na co jsme zapomněli?</h2>
      <label>Cokoli dalšího, co má web u účetnictví SVJ umět nebo hlídat <textarea name="n[<?= UDOT_GENERAL ?>]" rows="4" maxlength="<?= UDOT_NOTE_MAX ?>"><?= e($answers[UDOT_GENERAL]['note'] ?? '') ?></textarea></label></section>
    <p class="actions"><button class="btn btn-big" name="do" value="hotovo">Mám hotovo, odeslat</button> <button class="btn btn-ghost" name="do" value="ulozit">Uložit a dokončit později</button></p>
  </form>
</div>
