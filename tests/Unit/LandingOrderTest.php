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
        $meters = strpos($src, 'id="odecty"');
        $ai = strpos($src, 'id="ai"');
        $this->assertNotFalse($meters);
        $this->assertNotFalse($ai);
        $this->assertLessThan($ai, $meters, 'odečty před AI');
        $this->assertLessThan($meters, strpos($src, 'lpx-hero'), 'ale až za úvodem');
    }
}
