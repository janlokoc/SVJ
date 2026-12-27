<?php /* Kresba v záhlaví ukázky oboru místo domu; barvy z tříd kresby domu, takže sedí ke všem barvám webu. */ $ok = obor(); ?>
<svg class="house" viewBox="0 0 320 210" role="img" aria-label="<?= ['honebni' => 'Kresba lesa', 'zahradky' => 'Kresba zahrádek', 'spolek' => 'Kresba klubovny'][$ok] ?>">
<?php if ($ok === 'honebni'): ?>
  <g class="house-body"><?php foreach ([[20, 60, 60], [78, 30, 76], [150, 70, 54], [200, 22, 80], [262, 64, 50]] as [$x, $y, $w]): $c = $x + $w / 2; ?><polygon points="<?= "$c,$y " . ($x + $w) . ",178 $x,178" ?>"/><?php endforeach ?></g>
  <g class="house-door"><?php foreach ([50, 116, 177, 240, 287] as $x): ?><rect x="<?= $x - 4 ?>" y="176" width="8" height="16"/><?php endforeach ?></g>
<?php elseif ($ok === 'zahradky'): ?>
  <g class="house-body"><polygon points="30,92 80,54 130,92"/><rect x="40" y="90" width="80" height="102" rx="3"/><?php foreach ([150, 206, 262] as $x): ?><circle cx="<?= $x + 22 ?>" cy="<?= $x === 206 ? 88 : 108 ?>" r="25"/><?php endforeach ?></g>
  <g class="house-win"><rect x="52" y="106" width="22" height="18" rx="2"/><rect x="86" y="106" width="22" height="18" rx="2"/></g>
  <g class="house-door"><rect x="68" y="146" width="24" height="46" rx="3"/><?php foreach ([150, 206, 262] as $x): ?><rect x="<?= $x + 19 ?>" y="<?= $x === 206 ? 112 : 132 ?>" width="6" height="<?= $x === 206 ? 80 : 60 ?>"/><?php endforeach ?></g>
<?php else: ?>
  <g class="house-body"><polygon points="40,84 160,30 280,84"/><rect x="56" y="82" width="208" height="110" rx="3"/></g>
  <g class="house-win"><?php foreach ([74, 108, 190, 224] as $x): ?><rect x="<?= $x ?>" y="104" width="24" height="34" rx="2"/><?php endforeach ?></g>
  <g class="house-door"><rect x="144" y="126" width="32" height="66" rx="3"/></g>
<?php endif ?>
  <rect class="house-ground" x="0" y="190" width="320" height="4" rx="2"/>
</svg>
