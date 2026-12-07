<?php
/* Video „Shromáždění“ (tools/video): na úvodní stránce se samo přehrává bez zvuku ve smyčce (prohlížeče jinak automaticky
   nepřehrají); tlačítko ho pustí od začátku se zvukem. $videoPage = samostatná stránka /video (ovládání, titulky, bez smyčky). */
$videoPage ??= false;
$v = fn(string $ext) => asset('landing/video/shromazdeni.' . $ext);
?>
<figure class="lpx-video<?= $videoPage ? ' lpx-video-page' : '' ?>">
  <video data-promo-video<?= $videoPage ? ' controls preload="metadata"' : ' autoplay muted loop playsinline preload="metadata"' ?> poster="<?= $v('jpg') ?>" width="1920" height="1080"
    aria-label="Video: shromáždění vlastníků se Společným WEBem – prezence, hlasování a zápis (32 sekund)">
    <source src="<?= $v('webm') ?>" type="video/webm">
    <source src="<?= $v('mp4') ?>" type="video/mp4">
    <track kind="captions" src="<?= $v('vtt') ?>" srclang="cs" label="Čeština">
    <a href="<?= $v('mp4') ?>">Stáhnout video (MP4)</a>
  </video>
  <?php if (!$videoPage): ?>
  <figcaption class="lpx-video-bar">
    <button type="button" class="btn btn-small" data-promo-sound>▶ Pustit se zvukem</button>
    <a href="<?= url('/video') ?>">Odkaz na video</a>
  </figcaption>
  <?php endif ?>
</figure>
