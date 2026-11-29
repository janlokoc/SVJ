<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nabídka ročního kalendáře / shrnutí nesmí být nalepená na čipech naléhavosti. */
final class AutopilotSpacingTest extends TestCase
{
    public function testOfferCardHasSpaceBelow(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertMatchesRegularExpression('/\.ap-offer \{[^}]*margin: 0 0 1\.25rem/', $css);
        $this->assertMatchesRegularExpression('/\.ap-counts \{[^}]*margin: 1\.25rem 0 1rem/', $css);
    }

    public function testHintBelowFormOrButtonHasSpace(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertMatchesRegularExpression('/form \+ \.hint, \.form \+ \.hint, \.actions \+ \.hint, \.btn \+ \.hint, button \+ \.hint[^{]*\{ margin-top: 1rem; \}/', $css);
    }
}
