<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Úvodní stránka služby (12/2026): kalkulačka úspory (papír / web / web s AI) a kdo za službou stojí, telefon a rezervace ukázky v úvodu. */
final class UvodKalkulackaTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['about_name', 'about_role', 'about_story', 'about_phone', 'about_booking'] as $k) {
            pset_save($k, '');
        }
        parent::tearDown();
    }

    public function testSavingsModel(): void
    {
        $t = savings_totals(24, 250);
        $this->assertSame(51.0, $t['paper'][0]);
        $this->assertSame(24.0, $t['web'][0]);
        $this->assertSame(12.0, $t['ai'][0]);
        $this->assertSame(13500, $t['paper'][1], 'hodiny × sazba + tisk, zaokrouhleno na stovky');
        $this->assertTrue($t['paper'][0] > $t['web'][0] && $t['web'][0] > $t['ai'][0], 'pořadí papír > web > web s AI');
        $this->assertSame(savings_totals(2), savings_totals(-5), 'nesmyslný počet bytů se omezí');
        $this->assertSame('3 h + 0,05 h na byt', savings_fmt([3, 0.05]));
        $this->assertSame('0,15 h na byt', savings_fmt([0, 0.15]));
    }

    public function testSavingsViewAndScriptUseSameModel(): void
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_savings.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-savings="', $html);
        $this->assertStringContainsString('data-savings-h="ai">12<', $html);
        $this->assertStringContainsString('Jde o náš odhad, ne měření.', $html, 'odhad je výslovně označený');
        // Nadpis i výsledek mluví o čase i penězích (připomínka provozovatele 12/2026).
        $this->assertStringContainsString('Kolik času a peněz ušetříte', $html);
        $this->assertStringContainsString('data-savings-diff-kc>' . money_czk(13500 - 2900) . '<', $html, '24 bytů: 13 500 − 2 900 Kč');
        $this->assertStringNotContainsString('onsubmit', $html, 'bez vloženého JavaScriptu (CSP)');
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('[data-savings]')", $js);
        $this->assertStringContainsString("if (LANDING_SHOW_SAVINGS) { include __DIR__ . '/_savings.php'; }", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php'));
        $this->assertFalse(LANDING_SHOW_SAVINGS, 'kalkulačka je na úvodu schovaná');
    }

    public function testHeroShowsPersonPhoneAndBookingOnlyWhenFilled(): void
    {
        $landing = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/landing.php');
        $this->assertStringContainsString("\$hName = trim(pset('about_story')) !== '' ? pset('about_name') : '';", $landing, 'jméno jen s vyplněným příběhem');
        $this->assertStringContainsString('<a href="tel:<?= e(str_replace', $landing);
        $console = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_console.php');
        $this->assertStringContainsString("str_starts_with(strtolower(\$booking), 'https://')", $console, 'rezervace jen přes https');
        $this->assertStringContainsString("preg_replace('/[^0-9+ ]/', ''", $console, 'telefon jen číslice');
    }
}
