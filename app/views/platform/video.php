<?php /* Samostatná stránka videa – na ni se dá odkazovat (spolecnyweb.cz/video), náhled při sdílení je v platform_seo_head(). */ ?>
<section class="lpx-section">
  <div class="wrap lpx-video-wrap">
    <p class="lpx-eyebrow">Video: jak probíhá shromáždění</p>
    <h1>Bez počítání do půlnoci.</h1>
    <p class="lpx-lead">Prezence podle podílů, hlasování mobilem i kartami a výsledky rovnou v zápisu a na webu domu. Natočeno na ukázkovém domě, žádná skutečná data.</p>
    <?php $videoPage = true; include __DIR__ . '/_video.php'; ?>
    <div class="actions">
      <?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?>
      <?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?>
      <a class="btn btn-big btn-ghost" href="<?= url('/funkce') ?>">Co web umí</a>
    </div>
  </div>
</section>
