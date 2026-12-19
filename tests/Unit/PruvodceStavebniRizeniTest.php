<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Článek o námitkách ve stavebním řízení (19. 12. 2026): klíčové lhůty ze zákona č. 283/2021 Sb., odkaz z úvodu a oprava znění o pozdních námitkách. */
final class PruvodceStavebniRizeniTest extends TestCase
{
    public function testArticleHasVerifiedFactsAndIsLinkedFromLanding(): void
    {
        $root = dirname(__DIR__, 2);
        $slug = 'namitky-ve-stavebnim-rizeni';
        $this->assertArrayHasKey($slug, PRUVODCE);
        $this->assertSame('2026-12-19', PRUVODCE[$slug][2]);
        $body = (string) file_get_contents($root . '/app/views/ext/pruvodce/' . $slug . '.php');
        foreach (['§ 183', '§ 187 odst. 4', 've lhůtě 10 dnů od doručení výzvy', 'nejméně 10 dnů předem', 'nejpozději při ústním jednání',
            'do řízení doplněny později', 'uvést její důvody', 'veřejnou vyhláškou', 'stanovy', 'Nejde o právní radu'] as $needle) {
            $this->assertStringContainsString($needle, $body, $needle);
        }
        $this->assertStringNotContainsString('výjimečně', $body);
        $this->assertSame('/pruvodce/' . $slug, LANDING_DUTY_BUILDING[4], 'úvod odkazuje na článek');
        // Funkce, o kterou se závěr článku opírá, opravdu počítá 10 dnů.
        $this->assertSame(10, STAV_DEFAULT_DAYS);
        $this->assertStringContainsString("platform_url('/pruvodce/namitky-ve-stavebnim-rizeni')", (string) file_get_contents($root . '/app/views/ext/stavrizeni/page.php'), 'stránka v administraci odkazuje na článek');
        foreach (['app/views/ext/stavrizeni/page.php', 'app/ext/stavrizeni_lib.php'] as $f) {
            $this->assertStringNotContainsString('jen výjimečně', (string) file_get_contents($root . '/' . $f), $f . ': pozdní námitky jen k později doplněným podkladům (§ 190 odst. 1)');
        }
    }
}
