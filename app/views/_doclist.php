<?php /** @var array $docs */ ?>
<ul class="doc-list">
<?php foreach ($docs as $d): $ext = strtoupper(pathinfo($d['original_name'], PATHINFO_EXTENSION) ?: 'PDF'); ?>
  <li>
    <?php $hasFile = !empty($d['filename']); $preview = $hasFile && in_array(strtolower($ext), ['pdf', 'jpg', 'jpeg', 'png'], true); ?>
    <a class="doc" href="<?= url('/soubor/' . $d['id']) . ($preview ? '?nahled' : '') ?>">
      <span class="doc-ext"><?= e($ext) ?></span>
      <span class="doc-main"><span class="doc-title"><?= e($d['title']) ?></span>
        <span class="doc-meta"><?= e(implode(' · ', array_filter([cz_date($d['doc_date']), file_size((int) $d['size'])]))) ?><?php if ($d['unit_id']): ?> <span class="tag tag-pin"><?= icon('lock') ?> jen Vaše jednotka</span><?php elseif ($d['visibility'] === 'residents'): ?> <span class="tag tag-lock"><?= icon('lock') ?> jen pro přihlášené</span><?php endif ?></span>
      </span>
    </a>
    <?php if ($hasFile): ?><a class="doc-dl" href="<?= url('/soubor/' . $d['id']) ?>?stahnout" download target="_blank" rel="noopener" title="Stáhnout soubor" aria-label="Stáhnout soubor: <?= e($d['title']) ?>"><?= icon('download') ?></a><?php endif ?>
    <?php if (user() && function_exists('docver_shown') && isset(docver_shown()[(int) $d['id']])): ?><a class="doc-versions" href="<?= url('/dokumenty/' . $d['id'] . '/verze') ?>">starší verze</a><?php endif ?>
    <?php if ($docAdmin ??= function_exists('is_admin') && is_admin()): ?><a class="doc-edit" href="<?= url('/admin/dokumenty/' . $d['id']) ?>" title="Upravit dokument (název, kategorie, viditelnost)"><?= icon('edit') ?><span class="sr-only">Upravit</span></a><?php endif ?>
  </li>
<?php endforeach ?>
</ul>
