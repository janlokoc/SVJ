<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úvodní stránka služby (12/2026): dálkové odečty (povinnost od 1. 1. 2027) jsou hned pod úvodem, před AI. */
final class LandingOrderTest extends TestCase
{
    public function testMetersBeforeAi(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        // Od 12/2026 jsou odečty první dlaždice oddílu „Co web umí“, AI je jedna věta pod dlaždicemi.
        $meters = strpos($src, "['odecty', 'Povinné od 1. 1. 2027'");
        $ai = strpos($src, 'id="ai"');
        $this->assertNotFalse($meters);
        $this->assertNotFalse($ai);
        $this->assertLessThan($ai, $meters, 'odečty před AI');
        $this->assertLessThan(strpos($src, "['shromazdeni'"), $meters, 'odečty jsou první dlaždice');
        $this->assertLessThan($meters, strpos($src, 'lpx-hero'), 'ale až za úvodem');
    }

    /** Úvod ukazuje to, co web výboru a obyvatelům nově nabízí (12/2026): kokpit, Rok výboru, Můj byt a postup při neusnášeníschopném shromáždění. */
    public function testLandingShowsCockpitTimelineAndMyUnit(): void
    {
        $root = dirname(__DIR__, 2);
        $src = (string) file_get_contents($root . '/app/views/platform/landing.php');
        foreach (['Po přihlášení vidíte kokpit', 'Rok výboru ukáže závěrku', 'Pro obyvatele', 'aktuality, dokumenty, odečty své jednotky', 'nabídne náhradní shromáždění nebo hlasování per rollam', "'administrace.jpg'", "'muj-byt.jpg'"] as $needle) {
            $this->assertStringContainsString($needle, $src);
        }
        foreach (['administrace.jpg', 'rok-vyboru.jpg', 'muj-byt.jpg', 'partner-prehled.jpg'] as $img) {
            $this->assertFileExists($root . '/assets/landing/' . $img);
        }
        // Odkaz na povinnosti výboru je součást části Pro výbor, ne samostatný pruh uprostřed stránky.
        $this->assertStringNotContainsString('lpx-more-duties', $src);
        $this->assertStringContainsString("url('/povinnosti-vyboru')", $src);
        $js = (string) file_get_contents($root . '/tools/napoveda/overit.js');
        $this->assertStringContainsString("lpShot(adm, 'rok-vyboru.jpg')", $js);
        $this->assertStringContainsString("lpShot(phone, 'muj-byt.jpg')", $js);
    }
}
