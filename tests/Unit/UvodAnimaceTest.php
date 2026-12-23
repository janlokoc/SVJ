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
        foreach (['prehled', 'shromazdeni', 'odecty', 'muj-byt', 'rok-vyboru'] as $name) {
            $base = self::root() . '/assets/landing/anim/' . $name;
            foreach (['mp4', 'jpg', 'json'] as $ext) {
                $this->assertFileExists($base . '.' . $ext);
            }
            $this->assertLessThan(600000, filesize($base . '.mp4'), 'animace nesmí zatížit úvod');
            $m = json_decode((string) file_get_contents($base . '.json'), true);
            $this->assertGreaterThan(300, (int) ($m['w'] ?? 0));
            $this->assertGreaterThan(300, (int) ($m['h'] ?? 0));
        }
    }

    public function testLandingLoopsOverAStillImage(): void
    {
        $tpl = (string) file_get_contents(self::root() . '/app/views/platform/landing.php');
        // Pod videem je obrázek posledního snímku (na iPhonu byl rámeček při načítání prázdný); video ve smyčce, jen MP4.
        $this->assertStringContainsString('<div class="uv-anim"><img src="', $tpl);
        $this->assertStringContainsString('<video data-tile-anim muted loop playsinline preload="none" aria-hidden="true"', $tpl);
        $this->assertStringNotContainsString('video/webm">\' : \'\')', $tpl);
        $this->assertStringContainsString("return \$img(\$fallback, \$alt);", $tpl, 'když animace chybí, zůstane obrázek');
        $this->assertStringContainsString("\$tileAnim = ['shromazdeni' => 'shromazdeni', 'odecty' => 'odecty', 'pro-obyvatele' => 'muj-byt', 'pro-vybor' => 'rok-vyboru'];", $tpl);
        $this->assertStringContainsString("\$anim('prehled', 'administrace.jpg'", $tpl, 'i hlavní snímek úvodu je smyčka');

        $js = (string) file_get_contents(self::root() . '/assets/app.js');
        $block = substr($js, (int) strpos($js, "video[data-tile-anim]"), 2400);
        $this->assertStringContainsString("prefers-reduced-motion: reduce", $block, 'kdo chce omezit pohyb, vidí jen obrázek');
        $this->assertStringContainsString("v.addEventListener('playing', () => v.classList.add('is-on'))", $block, 'video se ukáže, až hraje');
        $this->assertStringContainsString('v.pause()', $block, 'mimo obrazovku se zastaví');

        $css = (string) file_get_contents(self::root() . '/assets/ds-sluzba.css');
        $this->assertStringContainsString('.uv-anim video { position: absolute; inset: 0;', $css);
        $this->assertStringContainsString('opacity: 0; }', $css);
        $this->assertStringContainsString('.uv-anim video.is-on { opacity: 1; }', $css);

        $run = (string) file_get_contents(self::root() . '/tools/napoveda/overit.js');
        $this->assertStringContainsString("assemble('rok-vyboru'", $run);
        $this->assertStringContainsString("assemble('odecty'", $run);
    }
}
