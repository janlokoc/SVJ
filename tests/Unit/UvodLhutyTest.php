<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Úvodní stránka webu služby (návrh 40): lhůty s předpisem, případ od závady po fakturu, čísla jen z ukázkového domu. */
final class UvodLhutyTest extends TestCase
{
    public function testDutiesHaveLawAndExistingGuide(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', LANDING_DUTIES_VERIFIED);
        $this->assertCount(6, LANDING_DUTIES);
        foreach (LANDING_DUTIES as [$what, $when, $law, $web, $link]) {
            $this->assertMatchesRegularExpression('~§ \d+~u', $law, $what . ': lhůta má paragraf');
            $this->assertNotSame('', trim($when . $web));
            $this->assertArrayHasKey(substr($link, strlen('/pruvodce/')), PRUVODCE, $what . ': odkaz vede na existující článek průvodce');
        }
        $this->assertCount(5, LANDING_CASE);
    }

    public function testDemoFactsOnlyFromDemoAndSafeWithoutIt(): void
    {
        $this->assertNull(landing_demo_facts(null), 'bez ukázkového domu se čísla neukazují');
        $this->assertNull(landing_demo_facts(['slug' => 'neexistuje-' . uniqid(), 'name' => 'X']), 'nečitelná ukázka oddíl jen skryje');
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_duties.php');
        $this->assertStringContainsString('landing_demo_facts($demo ?? null)', $src);
        $this->assertStringContainsString('Dům je smyšlený', $src);
        $this->assertStringContainsString('edici Premium', $src, 'případ říká, které kroky jsou v placené edici');
        // Od 12/2026 mají oddíly vlastní stránku; úvod na ni jen odkazuje.
        $this->assertStringContainsString("platform/_duties.php'", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/oblasti/duties.php'));
        $this->assertStringContainsString("url('/povinnosti-vyboru')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_kolaz.php'));
        // Stránka nese všech sedm povinností i upozornění, které bylo do 31. 12. 2026 na úvodu.
        $this->assertStringContainsString('landing_free_duties()', $src);
        $this->assertStringContainsString('Sedm povinností', $src);
        $this->assertStringContainsString('závěrku a daně udělá Vaše účetní', $src, 'web neslibuje víc, než dělá');
    }
}
