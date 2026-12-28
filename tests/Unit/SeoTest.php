<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Vyhledávače: robots.txt, sitemap.xml a hlavička stránek hlavního webu služby. */
final class SeoTest extends TestCase
{
    private string $oldVerification = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->oldVerification = pset('google_verification');
    }
    protected function tearDown(): void
    {
        pset_save('google_verification', $this->oldVerification);
    }

    public function testRobotsAllowsPublicPagesAndHidesPrivateOnes(): void
    {
        $r = platform_robots_txt();
        $this->assertStringStartsWith("User-agent: *\n", $r);
        foreach (['/sprava', '/partner', '/registrace/', '/hlaseni'] as $private) {
            $this->assertStringContainsString("Disallow: $private\n", $r);
        }
        $this->assertStringNotContainsString("Disallow: /\n", $r, 'produkce nesmí zakázat celý web');
        $this->assertStringContainsString('Sitemap: ' . platform_url('/sitemap.xml'), $r);
    }

    public function testSitemapListsPublicPagesAsValidXml(): void
    {
        $xml = simplexml_load_string(platform_sitemap_xml());
        $this->assertNotFalse($xml);
        $locs = [];
        foreach ($xml->url as $u) {
            $locs[] = (string) $u->loc;
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $u->lastmod);
        }
        foreach (['/', '/funkce', '/cenik', '/pro-spravce'] as $p) {
            $this->assertContains(platform_url($p), $locs);
        }
        $this->assertNotContains(platform_url('/sprava'), $locs);
        $this->assertCount(count(PLATFORM_SEO_PAGES) - (promo_video_ready() ? 0 : 1) - (app_store_links() ? 0 : 1) + (demo_tenant() ? 1 : 0), $locs, 'stránka /video jen se zveřejněným videem, /aplikace jen s odkazem do obchodu; navíc vstup do ukázkového domu');
    }

    public function testHeadForLandingHasCanonicalOgAndStructuredData(): void
    {
        $h = platform_seo_head('/', 'Web pro SVJ zdarma');
        $this->assertStringContainsString('<link rel="canonical" href="' . platform_url('/') . '">', $h);
        $this->assertStringContainsString('<meta property="og:title" content="Web pro SVJ zdarma">', $h);
        $this->assertStringContainsString('name="description" content="Web pro výbor SVJ zdarma', $h);
        $this->assertStringNotContainsString('noindex', $h);
        $this->assertMatchesRegularExpression('~<script type="application/ld\+json">(.+)</script>~', $h);
        preg_match('~<script type="application/ld\+json">(.+)</script>~', $h, $m);
        $data = json_decode($m[1], true);
        $this->assertSame('SoftwareApplication', $data['@type']);
        $this->assertSame(['0', (string) edition_price('standard'), (string) edition_price('premium')], array_column($data['offers'], 'price'), 'všechny edice s cenou');
        $this->assertFalse($data['offers'][1]['priceSpecification']['valueAddedTaxIncluded'], 'ceny bez DPH');
        $this->assertStringContainsString('zákonné povinnosti výboru', $h);
        $this->assertStringContainsString('zdarma a bez časového omezení', $h, 'popis pro výsledky hledání vede sdělením „zdarma“ (12/2026); ceny placených edic jsou v ceníku');
        $this->assertStringNotContainsString('{ceny}', $h);
    }

    public function testHeadForOtherPagesUsesOwnDescriptionAndNoStructuredData(): void
    {
        // Ceník: ceny edic v popisu i strojově čitelně (AI vyhledávače je jinak „nenajdou“).
        $h = platform_seo_head('/cenik', 'Ceník');
        $this->assertStringContainsString(e(str_replace('{ceny}', platform_price_line(), PLATFORM_SEO_PAGES['/cenik'][1])), $h);
        $this->assertStringContainsString('Premium ' . number_format(edition_price('premium'), 0, ',', ' ') . ' Kč/rok bez DPH', $h);
        $this->assertStringContainsString('href="' . platform_url('/cenik') . '"', $h);
        preg_match('~<script type="application/ld\+json">(.+)</script>~', $h, $m);
        $this->assertSame('Product', json_decode($m[1], true)['@type']);
        $h = platform_seo_head('/funkce', 'Funkce');
        $this->assertStringNotContainsString('ld+json', $h);
        // Stránka mimo seznam (např. druhý krok registrace): výchozí popis, žádná kanonická adresa.
        $h = platform_seo_head('/registrace/spravce', 'Registrace');
        $this->assertStringNotContainsString('canonical', $h);
        $this->assertStringContainsString('name="description"', $h);
    }

    public function testGoogleVerificationOnlyForValidCode(): void
    {
        pset_save('google_verification', 'abcDEF123_-xyzXYZ7890abc');
        $this->assertStringContainsString('<meta name="google-site-verification" content="abcDEF123_-xyzXYZ7890abc">', platform_seo_head('/', 'x'));
        pset_save('google_verification', '"><script>alert(1)</script>');
        $this->assertStringNotContainsString('google-site-verification', platform_seo_head('/', 'x'));
        pset_save('google_verification', '');
        $this->assertStringNotContainsString('google-site-verification', platform_seo_head('/', 'x'));
    }

    public function testLlmsTxtAndIndexNowKey(): void
    {
        $t = platform_llms_txt();
        $this->assertStringContainsString('## S čím výboru pomůže umělá inteligence (AI)', $t, 'AI asistent se dozví, co AI ve webu domu dělá');
        $this->assertStringContainsString('/umela-inteligence', $t);
        $this->assertStringContainsString('zdarma, bez časového omezení (správci webu ' . plan_limit_of('free', 'admins') . ', shromáždění a hlasování ročně ' . plan_limit_of('free', 'polls') . ', účty obyvatel ' . plan_limit_of('free', 'users'), $t, 'limity z platného ceníku');
        $this->assertStringContainsString('účty obyvatel bez omezení', $t);
        // Na webu služby žádný dům není; limity tam přesto musí být z ceníku (25. 12. 2026 soubor tvrdil „bez omezení“ u všech edic).
        // TENANT je konstanta a v testech vždy je, proto kontrola zdroje: funkce závislé na domu tu být nesmí.
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php');
        $body = substr($src, (int) strpos($src, 'function platform_llms_txt()'), 2500);
        $this->assertStringContainsString('= pset_int(\'lim_\' . $k', $body);
        $this->assertStringNotContainsString('plan_limit_of($', $body);
        $this->assertStringStartsWith('# ', $t);
        $this->assertStringContainsString('Standard: ' . number_format(edition_price('standard'), 0, ',', ' ') . ' Kč za rok', $t);
        $this->assertStringContainsString('Zdarma: zdarma, bez časového omezení', $t);
        $this->assertStringContainsString('(' . platform_url('/cenik') . ')', $t);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', indexnow_key());
        $this->assertSame(substr(hash('sha256', 'indexnow|' . platform_main_domain()), 0, 32), indexnow_key(), 'stejný výpočet jako v nasazeni.yml');
        $wf = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/nasazeni.yml');
        $this->assertStringContainsString("printf 'indexnow|spolecnyweb.cz' | sha256sum | cut -c1-32", $wf);
        $this->assertStringContainsString("if: github.ref_name == 'main'", $wf, 'staging se nehlásí');
        $this->assertStringContainsString("grep '^https://spolecnyweb.cz/' | jq -R .", $wf, 'cizí adresa (ukázkový dům) shodí u Seznamu celé hlášení');
        $this->assertStringContainsString('continue-on-error: true', $wf, 'chyba hlášení neshodí nasazení');
    }
}
