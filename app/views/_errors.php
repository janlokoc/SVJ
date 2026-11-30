<?php if (!empty($errors)): $GLOBALS['PAGE_HAD_ERROR'] = true; $errHelp = function_exists('help_for_path') && function_exists('is_admin') && is_admin() ? (help_for_path($GLOBALS['PATH'] ?? '/')['articles'][0] ?? null) : null; ?>
<div class="flash flash-error" role="alert"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?><?php if ($errHelp): ?><div class="flash-help">Nevíte si rady? <a href="<?= url('/admin/napoveda/' . $errHelp) ?>">Návod: <?= e(HELP[$errHelp][0]) ?></a></div><?php endif ?></div>
<?php endif ?>
