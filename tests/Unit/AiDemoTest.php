<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Ukázkový web: AI funkce jsou vidět a odpovídají, ale nic se neposílá ke zpracování (žádné tokeny, žádný limit). */
final class AiDemoTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['DEMO']);
        parent::tearDown();
    }

    public function testDemoAnswersWithoutApi(): void
    {
        $GLOBALS['DEMO'] = true;
        $this->assertTrue(ai_demo());
        $this->assertTrue(ai_configured(), 'v ukázce i bez klíče');
        $this->assertNull(ai_quota_error());
        $r = ai_text_call('instrukce', 'polish', 'odstávka vody bude v pátek');
        $this->assertSame('Odstávka vody bude v pátek.', $r['text']);
        $this->assertArrayNotHasKey('message', $r, 'nic se neúčtuje');
        $this->assertStringContainsString('Ukázka', ai_text_call('i', 'draft', 'brigáda v sobotu')['text']);
        $a = ai_call('Podklady: [1] Stanovy', [['role' => 'user', 'content' => 'Kdo svolává shromáždění?']], 500);
        $this->assertStringContainsString('[1]', $a['text']);
        $this->assertStringContainsString('nic neodesílá', $a['text']);
    }

    public function testRealSiteIsUnaffected(): void
    {
        unset($GLOBALS['DEMO']);
        $this->assertFalse(ai_demo());
    }
}
