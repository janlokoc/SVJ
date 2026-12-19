<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Kontrola přístupnosti (WCAG 2.1 AA, 19. 12. 2026): menu na telefonu zavře Escape, odkaz na účet má cíl dotyku aspoň 44 px. */
final class PristupnostTest extends TestCase
{
    public function testEscapeClosesMobileMenuAndAccountLinkIsBigEnough(): void
    {
        $root = dirname(__DIR__, 2);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $menu = substr($js, (int) strpos($js, '// Mobilní menu'), 2600);
        $this->assertStringContainsString("e.key !== 'Escape'", $menu);
        $this->assertStringContainsString("toggle.setAttribute('aria-expanded', 'false')", $menu);
        $this->assertStringContainsString('toggle.focus()', $menu, 'zaměření se vrátí na tlačítko Menu');
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertMatchesRegularExpression('~\.user-link \{[^}]*min-width: 2\.75rem; min-height: 2\.75rem;~', $css);
    }
}
