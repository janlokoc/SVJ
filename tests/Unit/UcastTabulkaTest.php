<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Přihlášky na shromáždění: řádek na jednu linku jen tam, kde se vejde (dřív tabulka přetékala při šířce 1280 px). */
final class UcastTabulkaTest extends TestCase
{
    public function testAttendanceRowNoWrapOnlyOnWideContent(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertMatchesRegularExpression('~@container \(min-width: 1250px\) \{\s*\.attendance-table \.t-actions \{ white-space: nowrap~', $css);
        $this->assertStringNotContainsString("@container (min-width: 901px) {\n  .attendance-table", $css);
    }
}
