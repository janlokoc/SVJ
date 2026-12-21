<?php /* „Kdo za tím stojí“: kdo službu provozuje a doporučení výborů (konzole → Obchod). Bez obsahu se nezobrazí.
   Jedna podoba na úvodu i na stránce O nás (12/2026): velký text a podpis, styly uv-who* v assets/ds-sluzba.css. */
if (function_exists('about_has_content') && about_has_content()):
    $aName = pset('about_name'); $aRole = pset('about_role'); $aStory = trim(pset('about_story')); $aRefs = testimonials_public(); $aPhoto = about_photo_file() !== ''; ?>
<section class="uv-sec uv-who" id="kdo-za-tim-stoji">
  <div class="uv-in">
    <h2>Kdo za tím stojí</h2>
    <?php if ($aStory !== ''): ?>
    <div class="uv-who-story">
      <?php foreach (preg_split('/\R{2,}/', $aStory) as $para): ?><p><?= nl2br(e(trim($para))) ?></p><?php endforeach ?>
    </div>
    <?php if ($aName !== ''): ?>
    <p class="uv-who-sign"><?php if ($aPhoto): ?><img src="<?= url('/kdo-za-tim-stoji/foto') ?>?v=<?= e(pset('about_photo_v')) ?>" alt="" width="64" height="64" loading="lazy"><?php endif ?>
      <span><strong><?= e($aName) ?></strong><?= $aRole !== '' ? '<small>' . e($aRole) . '</small>' : '' ?></span></p>
    <?php endif ?>
    <?php endif ?>
    <?php if ($aRefs): ?>
    <div class="uv-who-refs">
      <?php foreach ($aRefs as $r): ?><blockquote><p>„<?= e($r['text']) ?>“</p><footer><strong><?= e($r['who']) ?></strong><?= $r['house'] !== '' ? ', ' . e($r['house']) : '' ?></footer></blockquote><?php endforeach ?>
    </div>
    <?php endif ?>
  </div>
</section>
<?php endif ?>
