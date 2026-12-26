<!doctype html>
<html lang="cs" data-look="<?= e(look_visitor()) ?>"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? '') . ' · ' . site('name')) ?></title>
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><link rel="stylesheet" href="<?= asset('ds-dum.css') ?>">
<?= print_source_link($GLOBALS['PATH'] ?? '') ?>
<?php /* Až za style.css: styl konkrétní stránky (např. @page arch štítků bez okrajů) musí mít přednost před obecným. */ ?>
<?= $GLOBALS['HEAD_EXTRA'] ?? '' ?>
</head>
<body class="bare"<?= app_shell_attr() ?>>
<?= staging_bar() ?><?= $content ?></body>
</html>
