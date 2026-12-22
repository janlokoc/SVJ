<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Animace v dlaždicích úvodu (12/2026): Rok výboru a Odečty v telefonu se přehrají jednou při zobrazení a zůstanou stát
 * na posledním snímku. Soubory natáčí ověřovací běh z ukázkového domu; bez nich zůstane obrázek.
 */
final class UvodAnimaceTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testFilesAreSmallAndComplete(): void
    {
        foreach (['rok-vyboru', 'odecty'] as $name) {
            $base = self::root() . '/assets/landing/anim/' . $name;
            foreach (['mp4', 'webm', 'jpg', 'json'] as $ext) {
                $this->assertFileExists($base . '.' . $ext);
            }
            $this->assertLessThan(400000, filesize($base . '.mp4'), 'animace nesmí zatížit úvod');
            $m = json_decode((string) file_get_contents($base . '.json'), true);
            $this->assertGreaterThan(300, (int) ($m['w'] ?? 0));
            $this->assertGreaterThan(300, (int) ($m['h'] ?? 0));
        }
    }

    public function testLandingPlaysOnceAndFallsBackToImage(): void
    {
        $tpl = (string) file_get_contents(self::root() . '/app/views/platform/landing.php');
        // Bez smyčky a bez automatického spuštění: přehrání řídí skript; plakát je poslední snímek.
        $this->assertStringContainsString('<video data-tile-anim muted playsinline preload="none" poster="', $tpl);
        $this->assertStringNotContainsString('data-tile-anim muted playsinline preload="none" loop', $tpl);
        $this->assertStringContainsString("return \$img(\$fallback, \$alt);", $tpl, 'když animace chybí, zůstane obrázek');
        $this->assertStringContainsString("\$tileAnim = ['odecty' => 'odecty', 'pro-vybor' => 'rok-vyboru'];", $tpl);
        $this->assertStringContainsString('aria-label="\' . e($alt)', $tpl);

        $js = (string) file_get_contents(self::root() . '/assets/app.js');
        $block = substr($js, (int) strpos($js, "video[data-tile-anim]"), 700);
        $this->assertStringContainsString("prefers-reduced-motion: reduce", $block, 'kdo chce omezit pohyb, vidí jen poslední snímek');
        $this->assertStringContainsString('io.unobserve(e.target)', $block, 'přehraje se jen jednou');

        $css = (string) file_get_contents(self::root() . '/assets/ds-sluzba.css');
        $this->assertStringContainsString('.uv-tile.is-phone .uv-tile-shot video', $css);
        $this->assertStringContainsString('.uv-tile.is-wide .uv-tile-shot video', $css);

        $run = (string) file_get_contents(self::root() . '/tools/napoveda/overit.js');
        $this->assertStringContainsString("assemble('rok-vyboru'", $run);
        $this->assertStringContainsString("assemble('odecty'", $run);
    }
}
