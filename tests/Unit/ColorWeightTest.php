<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Váha barev (12/2026): plná primární barva patří hlavní akci stránky. Aktivní položka menu, záložky a tlačítko AI asistenta
 * jsou světlé, tlačítko Administrace má barvu domu (ne druhou, akcentovou) a upozornění na Přehledu nejsou žluté plochy.
 */
final class ColorWeightTest extends TestCase
{
    private static function css(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../assets/style.css');
    }

    private static function rule(string $selector): string
    {
        $this_ = self::css();
        $at = strpos($this_, "\n" . $selector . ' {');
        self::assertNotFalse($at, 'chybí pravidlo ' . $selector);
        return substr($this_, $at, (int) strpos($this_, '}', $at) - $at);
    }

    public function testActiveMenuItemAndTabsAreLightNotFilled(): void
    {
        foreach (['.admin-nav a[aria-current]', '.admin-tabs a[aria-current]'] as $sel) {
            $rule = self::rule($sel);
            $this->assertStringContainsString('background: var(--soft)', $rule, $sel);
            $this->assertStringContainsString('color: var(--primary)', $rule, $sel);
            $this->assertStringNotContainsString('background: var(--primary)', $rule, $sel);
        }
    }

    public function testAssistantButtonIsNotFilledWithPrimary(): void
    {
        $rule = self::rule('.asst-fab');
        $this->assertStringContainsString('background: var(--surface)', $rule);
        $this->assertStringContainsString('color: var(--primary)', $rule);
    }

    public function testAdminButtonInHeaderUsesHouseColour(): void
    {
        $layout = (string) file_get_contents(__DIR__ . '/../../app/views/layout.php');
        $this->assertStringContainsString('<a class="btn btn-small" href="<?= url(\'/admin\') ?>">Administrace</a>', $layout);
        $this->assertStringNotContainsString('btn-accent" href="<?= url(\'/admin\') ?>">Administrace', $layout);
    }

    public function testHouseHeaderIsCalmBarAndColourLivesInPageBand(): void
    {
        // Nový vzhled (12/2026): šablony s barevnou hlavičkou zanikly (dřív v nich měl odkaz Hledat kontrast 1,7–1,9).
        // Hlavička domu je světlá lišta, barvu varianty nese šikmý pruh se záhlavím stránky.
        $this->assertStringNotContainsString('.site-header .search-link { color: var(--on-primary); }', self::css());
        $dum = (string) file_get_contents(__DIR__ . '/../../assets/ds-dum.css');
        $this->assertMatchesRegularExpression('~body:not\(\.in-admin\) \.site-header \{ background: color-mix\(in srgb, var\(--surface\)~', $dum);
        $this->assertStringContainsString('body:not(.in-admin) .site-nav li a[aria-current], body:not(.in-admin) .nav-more details.is-active > summary { background: var(--soft); color: var(--primary);', $dum);
        $this->assertStringContainsString('body:not(.in-admin) { --band: var(--primary); --band-2: var(--primary-hover); --band-ink: var(--on-primary);', $dum, 'pruh v barvě varianty');
        $this->assertMatchesRegularExpression('~\.page > \.page-head::before \{[^}]*background: linear-gradient\([^)]*var\(--band\), var\(--band-2\)\)~', $dum);
    }

    public function testDashboardNoticesAreNeutralRowsWithStripe(): void
    {
        $rule = self::rule('.dsh-head ~ .flash-info');
        $this->assertStringContainsString('background: var(--surface)', $rule);
        $this->assertStringContainsString('border-left: 4px solid', $rule);
        $this->assertStringContainsString('class="page-head dsh-head"', (string) file_get_contents(__DIR__ . '/../../app/views/admin/dashboard.php'));
    }
}
