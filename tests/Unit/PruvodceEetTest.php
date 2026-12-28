<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrhy #58 až #60: článek o evidenci tržeb a judikatura v článcích, u vymáhání a u výstrahy. */
final class PruvodceEetTest extends TestCase
{
    private function body(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/' . $path . '.php');
    }

    public function testEetArticle(): void
    {
        $slug = 'evidence-trzeb-eet-svj';
        $this->assertArrayHasKey($slug, PRUVODCE);
        $this->assertContains($slug, PRUVODCE_HLAVNI);
        $this->assertSame('', pruvodce_obor($slug), 'článek je jen pro SVJ');
        $this->assertGreaterThanOrEqual(4, count(PRUVODCE[$slug][3]));
        $t = $this->body('ext/pruvodce/' . $slug);
        foreach (['č. 180/2026 Sb.', '§ 1194 odst. 1', '(§ 9)', '§ 16 nařízení vlády č. 366/2013 Sb.', 'převodem na účet', 'co ověřené není', 'Samotné stanovisko jsme k dispozici neměli'] as $n) {
            $this->assertStringContainsString($n, $t, $n);
        }
        $this->assertStringContainsString('/pruvodce/' . $slug, $this->body('ext/pruvodce/rok-vyboru'));
    }

    public function testContributionKeyRuling(): void
    {
        foreach (['prispevky-na-spravu-domu', 'zmena-stanov-svj'] as $slug) {
            $this->assertStringContainsString('26 Cdo 2959/2025', $this->body('ext/pruvodce/' . $slug), $slug);
            $this->assertContains(PRUVODCE_SRC['ns2959'], PRUVODCE[$slug][3], $slug);
        }
        $this->assertStringContainsString('před 1. 7. 2020', $this->body('ext/pruvodce/prispevky-na-spravu-domu'));
    }

    /** Průvodce je jen na webu služby; na webu domu by odkaz přes url() vedl na neexistující stránku. */
    public function testHouseScreensLinkToGuideOnServiceWeb(): void
    {
        foreach (['ext/modf/fund', 'ext/stanovy/page'] as $p) {
            $t = $this->body($p);
            $this->assertStringContainsString("platform_url('/pruvodce/prispevky-na-spravu-domu')", $t, $p);
            $this->assertStringNotContainsString(" url('/pruvodce/", $t, $p);
        }
    }

    /** Žaloba bez rozhodnutí shromáždění není předčasná; nucený prodej jednotky souhlas většiny všech vlastníků potřebuje dál. */
    public function testLawsuitWithoutAssemblyDecision(): void
    {
        foreach (['ext/pruvodce/vlastnik-neplati-prispevky', 'ext/pruvodce/rekonstrukce-bytu', 'ext/vymahani/case', 'ext/vystraha/form'] as $p) {
            $t = $this->body($p);
            $this->assertStringContainsString('26 Cdo 2139/2026', $t, $p);
            $this->assertStringContainsString('většin', $t, $p . ': souhlas u nuceného prodeje');
            $this->assertMatchesRegularExpression('/[Ss]tanov/u', $t, $p);
        }
    }
}
