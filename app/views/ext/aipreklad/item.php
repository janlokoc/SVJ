<?php /* Překlad jedné položky (AI blok F): $kind, $id, $src (český originál), $lang, $t (aif_tr_get), $state. */
$cur = ($state === 'ok' ? ($t['data'][$lang] ?? []) : []);
$editUrl = ['post' => '/admin/aktuality/' . $id, 'event' => '/admin/terminy/' . $id, 'intro' => '/admin/nastaveni'][$kind];
?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/preklady') ?>">← Překlady obsahu</a></p>
  <h1><?= e(AIF_TR_KINDS[$kind]) ?>: <?= e(mb_strimwidth((string) ($src['title'] ?? $src['text'] ?? ''), 0, 80, '…')) ?></h1>
  <p class="lead"><?php if ($state === 'ok'): ?>Přeloženo<?= $t['manual'] ? ' (ručně opraveno)' : '' ?> <?= cz_datetime($t['updated_at']) ?>.<?php elseif ($state === 'stale'): ?>Český text se od posledního překladu změnil – obyvatelé zatím vidí češtinu.<?php elseif ($state === 'error'): ?>Překlad se nepovedl: <?= e($t['error']) ?><?php else: ?>Zatím nepřeloženo.<?php endif ?>
    <a href="<?= url($editUrl) ?>">Upravit český text</a></p>
  <?php if (!is_audit()): ?>
  <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="translate"><button class="btn btn-small" type="submit"><?= $state === 'none' ? 'Přeložit' : 'Přeložit znovu' ?></button>
    <span class="hint">Přeloží do všech jazyků webu jedním použitím AI; ruční opravy se přepíšou.</span></form>
  <?php endif ?>
  <nav class="chips" aria-label="Jazyk"><?php foreach (aif_tr_langs() as $l): ?><a href="<?= url('/admin/preklady/' . $kind . '/' . $id . '?jazyk=' . $l) ?>"<?= $l === $lang ? ' aria-current="true"' : '' ?>><?= e(LANGS[$l]) ?></a><?php endforeach ?></nav>
  <form method="post" class="card form tr-edit"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <?php foreach (AIF_TR_FIELDS[$kind] as $f => $label): if ($src[$f] === '') { continue; } $long = in_array($f, ['body', 'program', 'text'], true); ?>
      <div class="tr-pair">
        <p class="tr-orig"><span class="h-small"><?= e($label) ?> – česky</span><br><?= nl2br(e($src[$f])) ?></p>
        <label><?= e($label) ?> – <?= e(LANGS[$lang]) ?>
          <?php if ($long): ?><textarea name="tr[<?= $f ?>]" rows="8" lang="<?= e($lang) ?>"><?= e($cur[$f] ?? '') ?></textarea>
          <?php else: ?><input type="text" name="tr[<?= $f ?>]" value="<?= e($cur[$f] ?? '') ?>" lang="<?= e($lang) ?>"><?php endif ?></label>
      </div>
    <?php endforeach ?>
    <?php if (!is_audit()): ?><div class="actions"><button class="btn" type="submit">Uložit opravený překlad</button></div><?php endif ?>
  </form>
</div>
