<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Body programu shromáždění jako návrhy k hlasování (program_points v app/routes_presence.php). */
final class ProgramPointsTest extends TestCase
{
    public function testProceduralPointsAreNotVotedButElectionsAre(): void
    {
        if (!function_exists('program_points')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
        $p = program_points("1. Zahájení a kontrola usnášeníschopnosti\n2. Volba předsedajícího, zapisovatele a ověřovatele zápisu\n3. Zahájení a volba zapisovatele\n"
            . "4. Schválení účetní závěrky\n5. Diskuze\n6. Ukončení");
        $this->assertSame([false, true, true, true, false, false], array_column($p, 1));
        $this->assertSame([false], array_column(program_points('- Zahájení, volební řád'), 1), 'jen celé slovo „volba“, ne „volební“');
    }
}
