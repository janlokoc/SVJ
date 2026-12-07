<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Video „Shromáždění“ (12/2026): zveřejní se, jen když jsou jeho soubory v assets/landing/video; pak ho úvodní stránka
 * ukazuje místo snímků a má i stránku /video s náhledem pro sdílení. Zatím tichá verze (texty v obraze, bez zvuku);
 * verze s hlasem má navíc tlačítko „Pustit se zvukem“ a titulky.
 */
final class PromoVideoTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function testSilentVideoIsPublishedAndSmallEnough(): void
    {
        $this->assertTrue(promo_video_ready());
        foreach (['mp4', 'webm', 'jpg', 'json'] as $ext) {
            $this->assertFileExists($this->root . '/assets/landing/video/shromazdeni.' . $ext);
        }
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.mp4'), 'úvodní stránka nesmí stahovat obří video');
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.webm'));
        $m = promo_video_meta();
        $this->assertFalse($m['zvuk'], 'zatím bez hlasu');
        $this->assertGreaterThan(15, $m['delka']);
        $this->assertLessThanOrEqual(30, $m['delka'], 'stránka slibuje „za 30 sekund“');
    }

    public function testSilentLandingHasNoSoundButtonOrCaptions(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => false, 'delka' => 26]);
        $this->assertMatchesRegularExpression('/<video data-promo-video autoplay muted loop playsinline/', $html);
        $this->assertStringNotContainsString('data-promo-sound', $html, 'tlačítko se zvukem nemá u tiché verze smysl');
        $this->assertStringNotContainsString('<track', $html, 'texty jsou přímo v obraze');
        $this->assertStringContainsString('bez zvuku', $html);
        $this->assertStringContainsString('href="' . url('/video') . '"', $html);
        $this->assertStringContainsString('<?php if (promo_video_ready()): ?>', (string) file_get_contents($this->root . '/app/views/platform/landing.php'));
        $js = (string) file_get_contents($this->root . '/assets/app.js');
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $js, 'kdo nechce pohyb, video se samo nespustí');
    }

    public function testVoicedLandingOffersSoundAndCaptions(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'delka' => 32]);
        $this->assertStringContainsString('data-promo-sound', $html);
        $this->assertStringContainsString('kind="captions"', $html);
        $this->assertMatchesRegularExpression('/<video data-promo-video autoplay muted loop playsinline/', $html, 'bez zvuku se smí přehrát samo');
    }

    public function testVideoPage(): void
    {
        $silent = $this->renderVideo(true, ['zvuk' => false, 'delka' => 26]);
        $this->assertStringContainsString('autoplay muted loop playsinline preload="metadata" controls', $silent, 'tiché video hraje samo, s ovládáním');
        $voiced = $this->renderVideo(true, ['zvuk' => true, 'delka' => 32]);
        $this->assertStringContainsString('<video data-promo-video controls preload="metadata"', $voiced);
        $this->assertStringNotContainsString('autoplay', $voiced, 'video se zvukem pustí návštěvník sám');
        $h = platform_seo_head('/video', 'Shromáždění za 30 sekund');
        $this->assertStringContainsString('<meta property="og:video" content="' . platform_url('/assets/landing/video/shromazdeni.mp4') . '">', $h);
        $this->assertStringContainsString('<meta property="og:image" content="' . platform_url('/assets/landing/video/shromazdeni.jpg') . '">', $h);
        $this->assertStringNotContainsString('og:video', platform_seo_head('/', 'x'));
        $this->assertStringContainsString(platform_url('/video'), platform_sitemap_xml());
        $this->assertStringContainsString("\$PATH === '/video' && promo_video_ready()", (string) file_get_contents($this->root . '/app/platform_site.php'));
    }

    public function testServerSendsRightTypesForCaptionsAndVideo(): void
    {
        $ht = (string) file_get_contents($this->root . '/.htaccess');
        $this->assertStringContainsString('AddType text/vtt .vtt', $ht);
        $this->assertStringContainsString('AddType video/webm .webm', $ht);
    }

    private function renderVideo(bool $page, array $meta): string
    {
        $videoPage = $page;
        ob_start();
        include $this->root . '/app/views/platform/_video.php';
        return (string) ob_get_clean();
    }
}
