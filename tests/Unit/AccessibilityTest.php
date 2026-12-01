<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #19: přístupnost – ikona účtu má text pro čtečky (nález axe), prohlášení o přístupnosti v patičce a mapě stránek. */
final class AccessibilityTest extends TestCase
{
    public function testUserLinkHasNameAndStatementPage(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('<a class="user-link" href="<?= url(\'/muj-ucet\') ?>" aria-label="Můj účet"', (string) file_get_contents($root . '/app/views/layout.php'));
        $this->assertContains('pristupnost', PLATFORM_PATHS);
        $this->assertArrayHasKey('/pristupnost', PLATFORM_SEO_PAGES);
        $this->assertStringContainsString("url('/pristupnost')", (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
        ob_start();
        require $root . '/app/views/ext/pristupnost/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('WCAG 2.1', $html);
        $this->assertStringContainsString('Ruční test se čtečkou obrazovky jsme zatím neprovedli', $html, 'poctivě: co ověřeno není');
    }
}
