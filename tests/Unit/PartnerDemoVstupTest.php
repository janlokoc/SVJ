<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hlášení 12/2026: z ukázky partnerského portálu se nešlo dostat do ukázkového domu (skončilo to na výběru role).
 * Příčina: účet správce v domech ukázky patří pracovníkovi partnera a partner_session_ok() ho pouští jen s partner_pu v relaci,
 * vstup /demo-vstup ho nenastavoval.
 */
final class PartnerDemoVstupTest extends TestCase
{
    public function testDemoEntrySetsPartnerWorkerInSession(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $a = strpos($src, "\$PATH === '/demo-vstup'");
        $this->assertNotFalse($a);
        $block = substr($src, $a, 1400);
        $this->assertStringContainsString("\$_SESSION['partner_pu']", $block);
        $this->assertStringContainsString('partner_demo_id()', $block);
        $this->assertLessThan(strpos($block, "\$_SESSION += \$keep"), strpos($block, "\$_SESSION['partner_pu']"));
    }

    public function testPartnerSessionNeedsWorkerInSession(): void
    {
        $this->assertTrue(partner_session_ok(999999), 'účet, který není pracovníkem partnera, se neomezuje');
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/partner_lib.php');
        $this->assertStringContainsString("\$pu = (int) (\$_SESSION['partner_pu'] ?? 0);", $src);
    }
}
