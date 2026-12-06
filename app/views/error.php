<div class="wrap page narrow center">
  <h1><?= e($title) ?></h1>
  <p class="lead"><?= e($message) ?></p>
  <p><?php if (!empty($action)): ?><a class="btn" href="<?= url($action[0]) ?>"><?= e($action[1]) ?></a> <a class="btn btn-ghost" href="<?= url('/') ?>">Zpět na úvod</a><?php else: ?><a class="btn" href="<?= url('/') ?>">Zpět na úvod</a><?php endif ?></p>
</div>
