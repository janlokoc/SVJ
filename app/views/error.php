<div class="wrap page narrow center">
  <h1><?= e($title) ?></h1>
  <p class="lead"><?= e($message) ?></p>
  <p><?php if (!empty($action)): ?><a class="btn" href="<?= url($action[0]) ?>"><?= e($action[1]) ?></a> <a class="btn btn-ghost" href="<?= url($action2[0] ?? '/') ?>"><?= e($action2[1] ?? 'Zpět na úvod') ?></a><?php else: ?><a class="btn" href="<?= url('/') ?>">Zpět na úvod</a><?php endif ?></p>
  <?php if (!empty($notFound)): ?>
  <form class="notfound-search" method="get" action="<?= url('/hledat') ?>" role="search">
    <label for="nf-q">Zkuste ji najít</label>
    <span class="notfound-row"><input id="nf-q" type="search" name="q" value="<?= e((string) ($guess ?? '')) ?>" placeholder="např. revize výtahu, stanovy"><button class="btn" type="submit">Hledat</button></span>
  </form>
  <p class="notfound-links"><a href="<?= url('/aktuality') ?>">Aktuality</a> · <a href="<?= url('/dokumenty') ?>">Dokumenty</a> · <a href="<?= url('/terminy') ?>">Termíny</a> · <a href="<?= url('/kontakty') ?>">Kontakty</a></p>
  <?php endif ?>
</div>
