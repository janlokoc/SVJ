<?php
/* Video „Shromáždění“ (tools/video). Na úvodní stránce se samo přehrává bez zvuku ve smyčce (prohlížeče jinak automaticky
   nepřehrají). Má-li zvuk, tlačítko ho pustí od začátku se zvukem a jsou k němu titulky; tichá verze má texty přímo v obraze.
   $videoPage = samostatná stránka /video (s ovládáním). */
$videoPage ??= false;
$meta ??= promo_video_meta();
$v = fn(string $ext) => asset('landing/video/shromazdeni.' . $ext);
$attrs = $meta['zvuk'] && $videoPage ? ' controls preload="metadata"' : ' autoplay muted loop playsinline preload="metadata"' . ($videoPage ? ' controls' : '');
?>
<figure class="lpx-video<?= $videoPage ? ' lpx-video-page' : '' ?>">
  <video data-promo-video<?= $attrs ?> poster="<?= $v('jpg') ?>" width="1920" height="1080"
    aria-label="Video: shromáždění vlastníků se Společným WEBem – prezence, hlasování a zápis (<?= (int) $meta['delka'] ?> sekund<?= $meta['zvuk'] ? '' : ', bez zvuku' ?>)">
    <source src="<?= $v('webm') ?>" type="video/webm">
    <source src="<?= $v('mp4') ?>" type="video/mp4">
    <?php if ($meta['zvuk']): ?><track kind="captions" src="<?= $v('vtt') ?>" srclang="cs" label="Čeština"><?php endif ?>
    <a href="<?= $v('mp4') ?>">Stáhnout video (MP4)</a>
  </video>
  <?php if (!$videoPage): ?>
  <figcaption class="lpx-video-bar">
    <?php if ($meta['zvuk']): ?><button type="button" class="btn btn-small" data-promo-sound>▶ Pustit se zvukem</button><?php endif ?>
    <a href="<?= url('/video') ?>">Odkaz na video</a>
  </figcaption>
  <?php endif ?>
</figure>
