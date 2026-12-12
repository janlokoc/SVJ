<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Zásada 12/2026: kde AI umí pomoci, web to řekne i domu bez kreditu (ai_budget_note). */
final class AiNabidkaTest extends TestCase
{
    public function testNoteIsEmptyWhenAiIsOffOrOnDemo(): void
    {
        $this->assertSame('', ai_budget_note('Text.'), 'bez nastavené AI se nic nenabízí');
        $GLOBALS['DEMO'] = true;
        try {
            $this->assertSame('', ai_budget_note('Text.'), 'na ukázce AI nic nestojí');
        } finally {
            unset($GLOBALS['DEMO']);
        }
    }

    public function testNoteIsPlacedNextToEveryAiFunction(): void
    {
        $root = dirname(__DIR__, 2) . '/app/views/';
        foreach (['admin/minutes.php', 'ext/ukoly/ze_zapisu.php', 'ext/stanovy/page.php', 'ext/autopilot/summary.php', 'ext/autopilot/email.php'] as $v) {
            $this->assertStringContainsString('ai_budget_note(', (string) file_get_contents($root . $v), $v);
        }
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ai_lib.php');
        $this->assertStringContainsString("e(\$what)", $src, 'věta se escapuje');
        $this->assertStringContainsString('Dobít kredit služeb', $src);
        $this->assertStringContainsString('ai_budget_note()', (string) file_get_contents(dirname(__DIR__, 2) . '/CLAUDE.md'));
    }
}
