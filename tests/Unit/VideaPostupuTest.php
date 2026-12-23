<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Videa jednotlivých postupů (tools/video, rozhodnutí provozovatele 23. 12. 2026): měsíční informace o spotřebě,
 * založení webu a závada – stejným stylem jako video Shromáždění. Každé má soubory, skript, který ho natáčí
 * ze skutečného průchodu webem, a své místo na webu služby.
 */
final class VideaPostupuTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testEveryVideoHasItsFilesAndStaysSmall(): void
    {
        $this->assertSame(['shromazdeni', 'spotreba', 'zalozeni', 'zavada'], array_keys(PROMO_VIDEOS));
        foreach (array_keys(PROMO_VIDEOS) as $name) {
            $base = $this->root . '/assets/landing/video/' . $name;
            foreach (['mp4', 'webm', 'jpg', 'json'] as $ext) {
                $this->assertFileExists($base . '.' . $ext);
            }
            $this->assertTrue(promo_video_ready($name));
            $this->assertLessThan(6_000_000, filesize($base . '.mp4'), $name . ': video nesmí stahovat desítky MB');
            $m = promo_video_meta($name);
            $this->assertGreaterThanOrEqual(15, $m['delka'], $name);
            $this->assertLessThanOrEqual(60, $m['delka'], $name . ': postup má být krátký');
        }
        foreach (['spotreba', 'zalozeni', 'zavada'] as $name) {
            $this->assertFalse(promo_video_meta($name)['zvuk'], $name . ': videa postupů jsou bez zvuku, text je v obraze');
        }
    }

    public function testUnknownVideoIsNotReady(): void
    {
        $this->assertFalse(promo_video_ready('neexistuje'));
        $this->assertFalse(promo_video_ready('../../storage/config'));
        $this->assertSame(['zvuk' => false, 'hlas' => false, 'delka' => 30], promo_video_meta('neexistuje'));
    }

    public function testEveryNewVideoIsRecordedFromARealWalkthrough(): void
    {
        foreach (['spotreba', 'zalozeni', 'zavada'] as $name) {
            $js = (string) file_get_contents($this->root . '/tools/video/snimky-' . $name . '.js');
            $this->assertStringContainsString("require('./web')", $js, $name . ': běží nad dočasným webem, ne nad skutečnými daty');
            $this->assertGreaterThanOrEqual(6, substr_count($js, 'check('), $name . ': tvrzení videa se při natáčení ověřují');
            $this->assertFileExists($this->root . '/tools/video/scena-' . $name . '.html');
            $this->assertCount(5, array_filter(array_map('trim', file($this->root . '/tools/video/komentar-' . $name . '.txt'))), $name . ': pět scén');
        }
        // Založení webu: rejstřík zastupuje zkušební služba se smyšleným domem – skutečný ARES se nevolá.
        $z = (string) file_get_contents($this->root . '/tools/video/snimky-zalozeni.js');
        $this->assertStringContainsString("'ares' => ['base_url' => 'http://127.0.0.1:", $z);
        $this->assertStringContainsString('example.cz', $z);
        // Závada: tlačítko Vyřešeno samo e-mail obyvateli neposílá, video to proto netvrdí.
        $d = (string) file_get_contents($this->root . '/tools/video/komentar-zavada.txt');
        $this->assertStringNotContainsString('e-mailem', mb_substr($d, (int) mb_strpos($d, 'Soused vidí')));
    }

    public function testVideosSitWhereTheWorkflowIsExplained(): void
    {
        $cons = (string) file_get_contents($this->root . '/app/views/ext/pricing/consumption.php');
        $this->assertStringContainsString("\$videoName = 'spotreba'; \$videoLazy = true;", $cons);
        $land = (string) file_get_contents($this->root . '/app/views/platform/landing.php');
        $hero = substr($land, 0, (int) strpos($land, '</section>'));
        $this->assertStringContainsString("\$videoName = 'zalozeni'; \$videoLazy = true;", $hero, 'video o založení je hlavní obraz úvodu, hned pod polem pro hledání domu');
        $this->assertStringContainsString("\$anim('prehled', 'administrace.jpg'", $hero, 'bez videa zůstává okno s Přehledem');
        $this->assertSame(1, substr_count($land, "\$videoLazy = true"), 'video o založení je na úvodu jen jednou');
        $this->assertGreaterThan(strpos($land, 'uv-video-hero'), strpos($land, 'class="uv-hero-links"'), 'odkazy na ukázku jsou až pod videem');
        $this->assertGreaterThan(strpos($land, 'uv-video-hero'), strpos($land, 'class="uv-hero-person"'), 'kdo za službou stojí je až pod videem');
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/ds-sluzba.css');
        $this->assertStringContainsString('.uv-video .lpx-video video { background: transparent; }', $css, 'video splývá se stránkou: žádný tmavý podklad v rozích, rámeček ani stín');
        $this->assertStringNotContainsString('.uv-video-hero .lpx-video video { border', $css);
        $this->assertStringContainsString('.uv-video-hero .lpx-video video { mix-blend-mode: multiply; }', $css, 'bílá plocha videa se prolne s přechodem úvodu');
        $this->assertStringContainsString(':root[data-theme="dark"] .uv-video-hero .lpx-video video { mix-blend-mode: normal; }', $css, 'v tmavém režimu se video neprolíná');
        $this->assertStringContainsString("process.env.POZADI", (string) file_get_contents(dirname(__DIR__, 2) . '/tools/video/sestavit.js'));
        $area = (string) file_get_contents($this->root . '/app/views/ext/oblasti/area.php');
        $this->assertStringContainsString("'technicka-sprava' => 'zavada'", $area);
    }

    public function testLazyVideoDownloadsOnlyWhenReached(): void
    {
        $render = function (array $vars): string {
            extract($vars);
            ob_start();
            include $this->root . '/app/views/platform/_video.php';
            return (string) ob_get_clean();
        };
        $lazy = $render(['videoName' => 'spotreba', 'videoLazy' => true]);
        $this->assertStringContainsString('data-lazy-video muted loop playsinline controls preload="none"', $lazy);
        $this->assertStringNotContainsString('autoplay', $lazy);
        $this->assertStringContainsString('landing/video/spotreba.mp4', $lazy);
        $this->assertStringNotContainsString('.webm', $lazy, 'video postupu se nabízí jen jako MP4, které přehraje každý prohlížeč');
        $this->assertStringContainsString('Video: měsíční informace o spotřebě', $lazy);
        $this->assertStringContainsString('bez zvuku', $lazy);
        // Bez názvu (i s neznámým názvem) zůstává video Shromáždění jako dosud.
        foreach ([[], ['videoName' => 'cokoli']] as $vars) {
            $def = $render($vars);
            $this->assertStringContainsString('landing/video/shromazdeni.mp4', $def);
            $this->assertStringContainsString('data-promo-video autoplay muted loop playsinline', $def);
        }
        $js = (string) file_get_contents($this->root . '/assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('video[data-tile-anim], video[data-lazy-video]')", $js);
        $this->assertStringContainsString("if (v.hasAttribute('data-lazy-video')) v.controls = false;", $js, 'když se video pouští samo, nemá lištu přehrávání (jako video o shromáždění)');
    }
}
