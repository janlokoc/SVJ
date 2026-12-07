<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Video „Shromáždění“ (12/2026): soubory videa jsou v repozitáři, úvodní stránka ho ukazuje místo snímků, stránka /video
 * má náhled pro sdílení a titulky odpovídají komentáři v tools/video/komentar.txt.
 */
final class PromoVideoTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function testVideoFilesExistAndAreSmallEnoughForTheLandingPage(): void
    {
        foreach (['mp4', 'webm', 'jpg', 'vtt'] as $ext) {
            $f = $this->root . '/assets/landing/video/shromazdeni.' . $ext;
            $this->assertFileExists($f);
        }
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.mp4'), 'úvodní stránka nesmí stahovat obří video');
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.webm'));
    }

    public function testCaptionsMatchTheNarration(): void
    {
        $vtt = (string) file_get_contents($this->root . '/assets/landing/video/shromazdeni.vtt');
        $this->assertStringStartsWith('WEBVTT', $vtt);
        foreach (array_filter(array_map('trim', file($this->root . '/tools/video/komentar.txt'))) as $line) {
            $this->assertStringContainsString($line, $vtt, 'titulky = namluvený komentář');
        }
    }

    public function testLandingShowsMutedLoopWithSoundButtonAndLink(): void
    {
        $html = $this->renderVideo(false);
        $this->assertMatchesRegularExpression('/<video data-promo-video autoplay muted loop playsinline/', $html, 'bez zvuku se smí přehrát samo');
        $this->assertStringContainsString('data-promo-sound', $html);
        $this->assertStringContainsString('href="' . url('/video') . '"', $html);
        $this->assertStringContainsString('kind="captions"', $html);
        $this->assertStringContainsString("include __DIR__ . '/_video.php'", (string) file_get_contents($this->root . '/app/views/platform/landing.php'));
        $js = (string) file_get_contents($this->root . '/assets/app.js');
        $this->assertStringContainsString("prefers-reduced-motion: reduce", $js, 'kdo nechce pohyb, video se samo nespustí');
    }

    public function testVideoPageHasControlsAndShareMeta(): void
    {
        $html = $this->renderVideo(true);
        $this->assertStringContainsString('<video data-promo-video controls preload="metadata"', $html);
        $this->assertStringNotContainsString('autoplay', $html, 'na stránce /video pustí video návštěvník sám, se zvukem');
        $h = platform_seo_head('/video', 'Shromáždění za 30 sekund');
        $this->assertStringContainsString('<link rel="canonical" href="' . platform_url('/video') . '">', $h);
        $this->assertStringContainsString('<meta property="og:video" content="' . platform_url('/assets/landing/video/shromazdeni.mp4') . '">', $h);
        $this->assertStringContainsString('<meta property="og:image" content="' . platform_url('/assets/landing/video/shromazdeni.jpg') . '">', $h);
        $this->assertStringContainsString('og:image', platform_seo_head('/', 'x'), 'i úvodní stránka má při sdílení náhled');
        $this->assertStringNotContainsString('og:video', platform_seo_head('/', 'x'));
        $this->assertStringContainsString(platform_url('/video'), platform_sitemap_xml());
        $this->assertStringContainsString("\$PATH === '/video'", (string) file_get_contents($this->root . '/app/platform_site.php'));
    }

    public function testServerSendsRightTypesForCaptionsAndVideo(): void
    {
        $ht = (string) file_get_contents($this->root . '/.htaccess');
        $this->assertStringContainsString('AddType text/vtt .vtt', $ht);
        $this->assertStringContainsString('AddType video/webm .webm', $ht);
    }

    private function renderVideo(bool $page): string
    {
        $videoPage = $page;
        ob_start();
        include $this->root . '/app/views/platform/_video.php';
        return (string) ob_get_clean();
    }
}
