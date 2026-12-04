<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Hlášení problému nebo nápadu je jen v zápatí webu domu, ne v horní liště (12/2026). */
final class ReportLinkFooterTest extends TestCase
{
    public function testReportLinkOnlyInFooter(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $footer = strpos($s, '<footer');
        $this->assertNotFalse($footer);
        $this->assertStringNotContainsString('data-report-open', substr($s, 0, $footer), 'v hlavičce odkaz není');
        $this->assertStringNotContainsString('report-link', $s);
        $foot = substr($s, $footer);
        $this->assertStringContainsString('data-report-open>Nahlásit problém nebo nápad</a>', $foot);
        $this->assertStringContainsString("reports/_widget.php", $foot, 'okno hlášení se dál otevírá na stránce');
    }
}
