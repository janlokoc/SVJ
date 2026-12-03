<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Tisk hlasování per rollam: tabulka výsledků v protokolu nesmí přetéct stránku (text bodu se zalamuje)
 * a hlasovací lístek se má vejít na jednu A4 (dřív přetekly dva řádky na druhou stránku).
 */
final class RollamPrintLayoutTest extends TestCase
{
    public function testResultTableWrapsQuestionAndBallotIsCompact(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('print-table rollam-result', (string) file_get_contents($root . '/app/views/ext/rollam/protocol.php'));
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('.print-table.rollam-result td:first-child { white-space: normal !important;', $css,
            'obecné pravidlo tiskových tabulek nezalamuje 1. sloupec – u výsledků by tabulka přetekla stránku');
        $this->assertMatchesRegularExpression('/@media print \{[^}]*\}[^@]*\.rollam-doc p, \.rollam-doc li \{ line-height: 1\.45; \}/s', $css);
    }
}
