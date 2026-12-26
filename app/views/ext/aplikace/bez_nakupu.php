<?php /* Aplikace pro iPhone: místo předplatného, kreditu a ceníku (app/ext/app_shell_lib.php). Bez cen a bez odkazu na platbu. */ ?>
<div class="wrap page narrow center" data-bez-nakupu>
  <header class="page-head"><h1><?= e($title) ?></h1></header>
  <p class="lead"><?= e($message) ?></p>
  <p><a class="btn" href="<?= url($action[0]) ?>"><?= e($action[1]) ?></a></p>
</div>
