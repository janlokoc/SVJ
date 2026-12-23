<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Video „Shromáždění“ (12/2026): zveřejní se, jen když jsou jeho soubory v assets/landing/video; pak ho úvodní stránka
 * ukazuje místo snímků a má i stránku /video s náhledem pro sdílení. Od 12/2026 (rozhodnutí provozovatele) jen video:
 * bez hudby, bez zvuku a bez popisku s odkazem; texty jsou přímo v obraze.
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
        $this->assertFalse($m['zvuk'], 'video je bez zvuku (bez hudby)');
        foreach (['mp4', 'webm'] as $ext) {
            $bin = (string) file_get_contents($this->root . '/assets/landing/video/shromazdeni.' . $ext);
            $this->assertStringNotContainsString($ext === 'mp4' ? 'mp4a' : 'OpusHead', $bin, $ext . ' nemá zvukovou stopu');
        }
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
        $this->assertStringNotContainsString('figcaption', $html, 'jen video, bez popisku');
        $this->assertStringNotContainsString('Odkaz na video', $html);
        $this->assertStringNotContainsString('href="' . url('/video') . '"', $html, 'bez odkazu');
        // Video je na stránce Shromáždění a rozhodování a od 20. 12. 2026 (rozhodnutí provozovatele) i zpět na úvodu v oddílu Co web umí.
        $land = (string) file_get_contents($this->root . '/app/views/platform/landing.php');
        $this->assertStringContainsString("promo_video_ready()", $land);
        $this->assertStringContainsString('_video.php', $land);
        $area = (string) file_get_contents($this->root . '/app/views/ext/oblasti/area.php');
        $this->assertStringContainsString("\$areaVideo = ['rozhodovani' => 'shromazdeni', 'technicka-sprava' => 'zavada'][\$slug] ?? '';", $area);
        $this->assertStringContainsString("platform/_video.php'", $area);
        $js = (string) file_get_contents($this->root . '/assets/app.js');
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $js, 'kdo nechce pohyb, video se samo nespustí');
    }

    /** Popisek s odkazem a tlačítko hudby jsou pryč i kdyby soubor zvuk měl; popisek nikdy netvrdí, že shromáždění trvá tolik co video. */
    public function testNoCaptionBarEvenWithSoundFile(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'hlas' => false, 'delka' => 26]);
        $this->assertStringNotContainsString('data-promo-sound', $html);
        $this->assertStringNotContainsString('Jak probíhá shromáždění · video', $html);
        $this->assertStringNotContainsString('<track', $html);
        foreach (['app/views/platform/_video.php', 'app/views/platform/video.php', 'app/platform_site.php', 'app/platform_lib.php'] as $f) {
            $this->assertDoesNotMatchRegularExpression('/Shromáždění za|Video za \d/u', (string) file_get_contents($this->root . '/' . $f), $f);
        }
    }

    public function testVoicedLandingOffersSoundAndCaptions(): void
    {
        $html = $this->renderVideo(false, ['zvuk' => true, 'hlas' => true, 'delka' => 32]);
        $this->assertStringNotContainsString('data-promo-sound', $html);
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

    /** Scéna videa mluví jazykem nového vzhledu (12/2026): jen písmo Inter ze souborů, které v assets/fonts opravdu jsou. */
    public function testSceneUsesOnlyExistingInterFontFiles(): void
    {
        $scene = (string) file_get_contents($this->root . '/tools/video/scena.html');
        preg_match_all('/@font-face\s*\{[^}]*\}/', $scene, $faces);
        $this->assertNotEmpty($faces[0], 'scéna si písmo načítá sama');
        foreach ($faces[0] as $face) {
            $this->assertStringContainsString('font-family: "Inter"', $face, 'jediné písmo scény je Inter');
        }
        preg_match_all('/url\("([^"]+\.woff2)"\)/', $scene, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $rel) {
            $this->assertMatchesRegularExpression('~^\.\./\.\./assets/fonts/inter-[a-z-]+\.woff2$~', $rel, 'scéna odkazuje jen na soubory písma Inter');
            $this->assertFileExists($this->root . '/tools/video/' . $rel);
        }
        preg_match_all('/font-family:\s*([^;}]+)/', $scene, $fam);
        foreach ($fam[1] as $f) {
            $this->assertMatchesRegularExpression('/^"Inter"(, sans-serif)?$/', trim($f), 'žádné jiné (patkové) písmo');
        }
        $this->assertDoesNotMatchRegularExpression('/Figtree|Fraunces/i', $scene);
        $this->assertStringNotContainsString('text-transform: uppercase', $scene, 'nadtitulky nejsou verzálkami');
        $this->assertStringContainsString('--primary: #0f6b4f', $scene, 'zvýraznění v zelené služby');
        foreach (['figtree', 'fraunces'] as $old) {
            $this->assertSame([], glob($this->root . '/assets/fonts/' . $old . '-*') ?: [], 'staré písmo ' . $old . ' už nic nepoužívá');
        }
    }

    /** Kroužek klepnutí na „Pro“ jde podle polohy změřené při snímkování, ne podle čísla psaného natvrdo. */
    public function testTapPositionComesFromShots(): void
    {
        $this->assertStringContainsString('facts.tap = {', (string) file_get_contents($this->root . '/tools/video/snimky.js'));
        $scene = (string) file_get_contents($this->root . '/tools/video/scena.html');
        $this->assertStringContainsString('F.tap.x * 394', $scene);
        $this->assertStringContainsString('F.tap.y * 394', $scene);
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
