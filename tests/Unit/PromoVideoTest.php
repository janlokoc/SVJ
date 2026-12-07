<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Video „Shromáždění“ (12/2026): zveřejní se, jen když jsou jeho soubory v assets/landing/video;
 * pak ho úvodní stránka ukazuje místo snímků a má i stránku /video s náhledem pro sdílení.
 */
final class PromoVideoTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    /** Dokud video nemá lidský hlas (12/2026), není zveřejněné: úvodní stránka má snímky, /video ani sitemap ho nenabízí. */
    public function testWithoutVideoFilesNothingIsPublished(): void
    {
        $this->assertFalse(promo_video_ready(), 'video je stažené – soubory v assets/landing/video se vrátí až s novým hlasem');
        $this->assertStringNotContainsString(platform_url('/video'), platform_sitemap_xml());
        $this->assertStringNotContainsString('og:image', platform_seo_head('/', 'x'));
        $this->assertStringContainsString("\$PATH === '/video' && promo_video_ready()", (string) file_get_contents($this->root . '/app/platform_site.php'));
        $this->assertStringContainsString('<?php if (promo_video_ready()): ?>', (string) file_get_contents($this->root . '/app/views/platform/landing.php'));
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

    public function testVideoPageHasControls(): void
    {
        $html = $this->renderVideo(true);
        $this->assertStringContainsString('<video data-promo-video controls preload="metadata"', $html);
        $this->assertStringNotContainsString('autoplay', $html, 'na stránce /video pustí video návštěvník sám, se zvukem');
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
