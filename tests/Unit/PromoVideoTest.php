<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Video „Shromáždění“ (12/2026): zveřejní se, jen když jsou jeho soubory v assets/landing/video; pak ho úvodní stránka
 * ukazuje místo snímků a má i stránku /video s náhledem pro sdílení. Zatím bez hlasu: texty v obraze a hudba do jejich rytmu
 * (tools/video/hudba.py), tlačítko „Pustit s hudbou“; verze s hlasem má navíc titulky.
 */
final class PromoVideoTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function testMusicVideoIsPublishedAndSmallEnough(): void
    {
        $this->assertTrue(promo_video_ready());
        foreach (['mp4', 'webm', 'jpg', 'json'] as $ext) {
            $this->assertFileExists($this->root . '/assets/landing/video/shromazdeni.' . $ext);
        }
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.mp4'), 'úvodní stránka nesmí stahovat obří video');
        $this->assertLessThan(6_000_000, filesize($this->root . '/assets/landing/video/shromazdeni.webm'));
        $m = promo_video_meta();
        $this->assertTrue($m['zvuk'], 'hraje hudba');
        $this->assertFalse($m['hlas'], 'zatím bez namluveného komentáře');
        $this->assertGreaterThan(15, $m['delka']);
        $this->assertLessThanOrEqual(40, $m['delka'], 'krátké video');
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

    /** Popisek nesmí tvrdit, že shromáždění trvá tolik co video (námitka provozovatele 12/2026). */
    public function testLabelDoesNotSuggestMeetingTakesSeconds(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'hlas' => false, 'delka' => 26]);
        $this->assertStringContainsString('Jak probíhá shromáždění · video 26', $html);
        foreach (['app/views/platform/_video.php', 'app/views/platform/video.php', 'app/platform_site.php', 'app/platform_lib.php'] as $f) {
            $this->assertDoesNotMatchRegularExpression('/Shromáždění za|Video za \d/u', (string) file_get_contents($this->root . '/' . $f), $f);
        }
    }

    public function testMusicLandingOffersSoundWithoutCaptions(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'hlas' => false, 'delka' => 26]);
        $this->assertStringContainsString('data-promo-sound>▶ Pustit s hudbou', $html);
        $this->assertStringNotContainsString('<track', $html, 'bez komentáře nejsou titulky, texty jsou v obraze');
        $this->assertStringContainsString('s hudbou)', $html);
    }

    public function testVoicedLandingOffersSoundAndCaptions(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'hlas' => true, 'delka' => 32]);
        $this->assertStringContainsString('data-promo-sound>▶ Pustit se zvukem', $html);
        $this->assertStringContainsString('kind="captions"', $html);
        $this->assertMatchesRegularExpression('/<video data-promo-video autoplay muted loop playsinline/', $html, 'bez zvuku se smí přehrát samo');
    }

    public function testVideoPage(): void
    {
        $silent = $this->renderVideo(true, ['zvuk' => false, 'delka' => 26]);
        $this->assertStringContainsString('autoplay muted loop playsinline preload="metadata" controls', $silent, 'tiché video hraje samo, s ovládáním');
        $voiced = $this->renderVideo(true, ['zvuk' => true, 'hlas' => false, 'delka' => 26]);
        $this->assertStringContainsString('<video data-promo-video controls preload="metadata"', $voiced);
        $this->assertStringNotContainsString('autoplay', $voiced, 'video se zvukem (hudba či hlas) pustí návštěvník sám');
        $h = platform_seo_head('/video', 'Jak probíhá shromáždění – video');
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
