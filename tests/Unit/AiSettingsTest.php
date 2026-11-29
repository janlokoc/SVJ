<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nastavení → Umělá inteligence: hlavní vypínač a dílčí volby na jednom místě, stav limitu a odkaz na dokoupení kreditů. */
final class AiSettingsTest extends TestCase
{
    public function testSectionAndSave(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/admin/settings.php');
        $this->assertStringContainsString('<fieldset id="ai">', $v);
        foreach (['ai_enabled', 'ai_residents', 'ai_house_context', 'ai_assistant_data', 'ai_translate', 'ai_docread'] as $k) {
            $this->assertStringContainsString('name="' . $k . '"', $v, $k);
        }
        $this->assertSame(1, substr_count($v, 'name="ai_enabled"'), 'vypínač už není schovaný u pozvánek');
        $this->assertStringContainsString("url('/admin/predplatne#ai-kredity')", $v);
        $r = (string) file_get_contents($root . '/app/routes_admin.php');
        $this->assertStringContainsString("['ai_enabled', 'ai_residents', 'ai_house_context', 'ai_assistant_data', 'ai_docread']", $r);
    }

    public function testQuotaErrorOffersCredits(): void
    {
        $this->assertStringContainsString('if (d.buy)', (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'));
        $this->loginAs('admin');
        $this->assertSame([], ai_buy_link() === [] || isset(ai_buy_link()['buy']) ? [] : ['chyba']);
    }
}
