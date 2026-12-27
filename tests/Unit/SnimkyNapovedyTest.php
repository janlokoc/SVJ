<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Snímky v nápovědě a Novinkách musí být čitelné. V prosinci 2026 se pořizovaly uprostřed přechodu stránky,
 * takže byly vybledlé nebo prázdné, a ověřovací běh to nepoznal. Čitelný snímek má vždy tmavý text.
 */
final class SnimkyNapovedyTest extends TestCase
{
    public function testScreenshotsAreNotFaded(): void
    {
        $faded = [];
        foreach (['help', 'novinky'] as $dir) {
            foreach (glob(dirname(__DIR__, 2) . "/assets/$dir/*.jpg") ?: [] as $f) {
                $d = self::darkShare($f);
                if ($d < 0.0005) $faded[] = basename($f) . sprintf(' (%.4f %%)', $d * 100);
            }
        }
        $this->assertSame([], $faded, 'Vybledlé nebo prázdné snímky, pořiďte je znovu přes tools/napoveda/overit.js.');
    }

    /** Podíl bodů s jasem pod 110 (ze 255), měřeno v síti po dvou bodech. */
    private static function darkShare(string $file): float
    {
        $im = imagecreatefromjpeg($file);
        [$w, $h, $dark, $all] = [imagesx($im), imagesy($im), 0, 0];
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $c = imagecolorat($im, $x, $y);
                $all++;
                if ((($c >> 16 & 255) * 299 + ($c >> 8 & 255) * 587 + ($c & 255) * 114) / 1000 < 110) $dark++;
            }
        }
        return $dark / max(1, $all);
    }
}
