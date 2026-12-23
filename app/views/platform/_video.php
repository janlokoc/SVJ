<?php
/* Videa služby (tools/video, seznam PROMO_VIDEOS). Bez $videoName video „Shromáždění“: na úvodní stránce se samo přehrává
   ve smyčce bez zvuku (od 12/2026 bez hudby a bez popisku s odkazem, rozhodnutí provozovatele). Má-li soubor zvuk (<název>.json),
   má samostatná stránka ovládání.
   $videoPage = samostatná stránka /video (s ovládáním).
   $videoLazy = video níž na stránce: stáhne se a rozběhne, až na něj návštěvník dojede (assets/app.js, data-lazy-video). Ovládání
   v HTML je záloha pro případ, že se samo nespustí; když ho skript pouští sám, lištu přehrávání skryje.
   Proměnné platí jen pro jedno vložení – na konci se zruší, aby další vložení na téže stránce začínalo od výchozích hodnot. */
$videoPage ??= false;
$videoLazy ??= false;
$videoName = isset($videoName, PROMO_VIDEOS[$videoName]) ? $videoName : 'shromazdeni';
$meta = ($meta ?? promo_video_meta($videoName)) + ['hlas' => false];   // $meta smí předat volající (testy)
$v = fn(string $ext) => asset('landing/video/' . $videoName . '.' . $ext);
if ($videoLazy) {
    $attrs = ' data-lazy-video muted loop playsinline controls preload="none"';
} else {
    $attrs = ' data-promo-video' . ($meta['zvuk'] && $videoPage ? ' controls preload="metadata"' : ' autoplay muted loop playsinline preload="metadata"' . ($videoPage ? ' controls' : ''));
}
?>
<figure class="lpx-video<?= $videoPage ? ' lpx-video-page' : '' ?>">
  <video<?= $attrs ?> poster="<?= $v('jpg') ?>" width="1920" height="1080"
    aria-label="Video: <?= e(PROMO_VIDEOS[$videoName]) ?> (<?= (int) $meta['delka'] ?> sekund<?= $meta['hlas'] ? '' : ($meta['zvuk'] ? ', s hudbou' : ', bez zvuku') ?>)">
    <?php if ($videoLazy): /* MP4 první: přehraje ho každý prohlížeč (u dlaždic úvodu se WebM na iPhonu neosvědčilo) */ ?>
    <source src="<?= $v('mp4') ?>" type="video/mp4">
    <?php else: ?>
    <source src="<?= $v('webm') ?>" type="video/webm">
    <source src="<?= $v('mp4') ?>" type="video/mp4">
    <?php endif ?>
    <?php if ($meta['hlas']): ?><track kind="captions" src="<?= $v('vtt') ?>" srclang="cs" label="Čeština"><?php endif ?>
    <a href="<?= $v('mp4') ?>">Stáhnout video (MP4)</a>
  </video>
</figure>
<?php unset($videoName, $videoLazy, $videoPage, $meta);
