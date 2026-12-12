<?php
/* Video „Shromáždění“ (tools/video). Na úvodní stránce se samo přehrává ve smyčce bez zvuku (od 12/2026 bez hudby a bez
   popisku s odkazem, rozhodnutí provozovatele); jen video. Má-li soubor zvuk (shromazdeni.json), má samostatná stránka ovládání.
   $videoPage = samostatná stránka /video (s ovládáním). */
$videoPage ??= false;
$meta ??= promo_video_meta();
$meta += ['hlas' => false];
$v = fn(string $ext) => asset('landing/video/shromazdeni.' . $ext);
$attrs = $meta['zvuk'] && $videoPage ? ' controls preload="metadata"' : ' autoplay muted loop playsinline preload="metadata"' . ($videoPage ? ' controls' : '');
?>
<figure class="lpx-video<?= $videoPage ? ' lpx-video-page' : '' ?>">
  <video data-promo-video<?= $attrs ?> poster="<?= $v('jpg') ?>" width="1920" height="1080"
    aria-label="Video: shromáždění vlastníků se Společným WEBem – prezence, hlasování a zápis (<?= (int) $meta['delka'] ?> sekund<?= $meta['hlas'] ? '' : ($meta['zvuk'] ? ', s hudbou' : ', bez zvuku') ?>)">
    <source src="<?= $v('webm') ?>" type="video/webm">
    <source src="<?= $v('mp4') ?>" type="video/mp4">
    <?php if ($meta['hlas']): ?><track kind="captions" src="<?= $v('vtt') ?>" srclang="cs" label="Čeština"><?php endif ?>
    <a href="<?= $v('mp4') ?>">Stáhnout video (MP4)</a>
  </video>
</figure>
