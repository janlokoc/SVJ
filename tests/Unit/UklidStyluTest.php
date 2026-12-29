<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Úklid po novém vzhledu (12/2026): styly tříd, které už žádná šablona ani skript nepoužívá, v assets/ nezůstávají,
 * a zbytky stylu Glassy jsou pryč. Hlídá jen to, co bylo smazáno – aby se mrtvá pravidla nevracela zpět.
 */
final class UklidStyluTest extends TestCase
{
    private static function file(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testRemovedSelectorsStayRemoved(): void
    {
        $css = self::file('assets/style.css');
        foreach (['.lpx-try', '.lpx-tile', '.lpx-prices', '.lpx-sticky', '.lpx-assure', '.lpx-steps', '.lp-hero', '.lp-pricing', '.hero-grid', '.hero-side',
            '.home-grid', '.poster-title', '.letter-qr', '.demo-paths', '.about-founder', '.about-ref'] as $sel) {
            $this->assertSame(0, preg_match('/' . preg_quote($sel, '/') . '(?![\w-])/', $css), $sel . ' – třídu už nic nepoužívá');
        }
        // Třídy skládané v PHP (např. 'status-' . $stav) a oddíly, které web dál používá, zůstávají.
        foreach (['.status-rsvp-yes', '.lpx-section', '.lpx-video video', '.about-photo', '.print-doc'] as $sel) {
            $this->assertStringContainsString($sel, $css, $sel);
        }
        $this->assertSame(substr_count($css, '{'), substr_count($css, '}'), 'soubor stylů má spárované závorky');
    }

    public function testGlassyLeftoversAreGone(): void
    {
        $lib = self::file('app/lib.php');
        $this->assertStringNotContainsString('function ui_set(', $lib);
        $this->assertStringNotContainsString('svj_ui', $lib, 'cookie stylu Glassy se už nenastavuje ani nečte');
        $this->assertFalse(function_exists('ui_set'));
        $this->assertFalse(function_exists('ui_style'));
    }

    /** Šedý text (--muted) musí být čitelný i na šedých plochách (--surface-2, --soft): kontrast aspoň 4,5 : 1. */
    public function testMutedTextIsReadableOnSoftSurfaces(): void
    {
        $css = self::file('assets/style.css');
        $root = substr($css, (int) strpos($css, ':root {'), 1200);
        $hex = function (string $name) use ($root): string {
            $this->assertSame(1, preg_match('/' . preg_quote($name, '/') . ':\s*(#[0-9a-f]{6})/', $root, $m), $name);
            return $m[1];
        };
        $lum = function (string $h): float {
            $c = array_map(fn($i) => hexdec(substr($h, $i, 2)) / 255, [1, 3, 5]);
            $c = array_map(fn($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        $ratio = fn(string $a, string $b): float => (max($lum($a), $lum($b)) + 0.05) / (min($lum($a), $lum($b)) + 0.05);
        foreach (['--surface-2', '--soft', '--bg', '--surface'] as $bg) {
            $this->assertGreaterThanOrEqual(4.5, $ratio($hex('--muted'), $hex($bg)), '--muted na ' . $bg);
        }
    }
}
