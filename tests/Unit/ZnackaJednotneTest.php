<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Jednotná řeč webu služby (kontrola značky 12/2026): „bez časového omezení“, jedno znění tlačítek, vlastní popisy stránek. */
final class ZnackaJednotneTest extends TestCase
{
    public function testNoOldWordingOnServiceWeb(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(glob($root . '/app/views/platform/*.php'), glob($root . '/app/views/ext/oblasti/*.php'),
            [$root . '/app/ext/oblasti_lib.php']);
        foreach ($files as $f) {
            $t = (string) file_get_contents($f);
            foreach (['navždy', 'napořád', 'pět minut', 'Začít zdarma', 'Vyzkoušet ukázku', 'Prohlédnout si hotový web'] as $bad) {
                $this->assertStringNotContainsString($bad, $t, basename($f) . ': ' . $bad);
            }
        }
        $this->assertStringNotContainsString('navždy', platform_price_line());
        $llms = platform_llms_txt();
        $this->assertStringContainsString('zdarma a bez časového omezení', $llms);
        $this->assertStringNotContainsString('pět minut', $llms);
    }

    public function testOwnDescriptions(): void
    {
        foreach (['/registrace', '/novinky', '/doporuceni'] as $p) {
            $this->assertArrayHasKey($p, PLATFORM_SEO_PAGES);
            $this->assertNotSame(PLATFORM_SEO_PAGES['/'][1], PLATFORM_SEO_PAGES[$p][1]);
        }
    }
}
