<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Nový vzhled administrace (12/2026): assets/ds-admin.css – sdílené díly pro administraci domu, partnerský portál a konzoli. */
final class DsAdminTest extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/assets/ds-admin.css');
    }

    public function testStylSeNacitaVAdministraciPortaluIKonzoli(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['app/views/layout.php', 'app/views/partner/layout.php', 'app/views/platform/layout.php'] as $f) {
            $html = (string) file_get_contents($root . '/' . $f);
            $this->assertStringContainsString("asset('ds-admin.css')", $html, $f);
            $this->assertLessThan(strpos($html, "asset('ds-admin.css')"), strpos($html, "asset('style.css')"), $f . ': ds-admin.css až za style.css');
        }
    }

    public function testPravidlaPlatiJenVAdministraci(): void
    {
        // Každé pravidlo začíná třídou .in-admin (nebo je to proměnná na body.in-admin) – web domu ani web služby neovlivní.
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css());
        $css = preg_replace('~@media[^{]*\{~', '', (string) $css);
        preg_match_all('~(?:^|\})\s*([^{}]+)\{~', (string) $css, $m);
        $this->assertGreaterThan(150, count($m[1]));
        foreach ($m[1] as $selectors) {
            foreach (explode(',', (string) preg_replace('~\([^()]*\)~', '', $selectors)) as $sel) {   // čárky uvnitř :not(…) selektory nedělí
                $this->assertMatchesRegularExpression('~\.in-admin\b~', $sel, 'selektor mimo administraci: ' . trim($sel));
            }
        }
    }

    public function testBarvyJenPresPromenne(): void
    {
        // Natvrdo smí být jen stavové barvy semaforu (definice proměnných na body.in-admin) a text na nich.
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css());
        $lines = array_filter(explode("\n", (string) $css), fn($l) => !str_contains($l, 'body.in-admin {') && !str_contains($l, 'body.in-admin { --bad'));
        preg_match_all('~#[0-9a-fA-F]{3,8}\b~', implode("\n", $lines), $m);
        $this->assertSame([], array_values(array_diff(array_unique($m[0]), ['#1b1b1b', '#fff'])), 'barva natvrdo mimo proměnné');
        foreach (['les', 'more', 'cihla', 'grafit', 'svestka', 'nebe', 'oliva', 'petrolej', 'pulnoc', 'malina'] as $look) {
            $this->assertStringNotContainsString('data-look="' . $look . '"', (string) $css, 'barevná varianta se v administraci nepřepisuje');
        }
        $this->assertStringNotContainsString('Fraunces', (string) $css);
        $this->assertStringNotContainsString('serif', (string) preg_replace('~sans-serif~', '', (string) $css));
    }

    public function testAktivniPolozkaMenuJePilulkaBezProuzku(): void
    {
        $css = $this->css();
        $this->assertMatchesRegularExpression('~\.in-admin \.admin-nav a\[aria-current\]\s*\{[^}]*background:\s*var\(--soft\)[^}]*box-shadow:\s*none~', $css);
        $this->assertMatchesRegularExpression('~\.in-admin \.callout\s*\{[^}]*border-left:\s*0~', $css, 'hláška bez barevného proužku');
        $this->assertMatchesRegularExpression('~\.in-admin \.dsh-kpi\s*\{[^}]*border:\s*0[^}]*border-radius:\s*var\(--radius-lg\)~', $css, 'dlaždice přehledu');
    }

    public function testCislaVDlazdicichANadTabulkouDrziSirku(): void
    {
        $css = $this->css();
        // Zmenšení čísla skriptem (StatFitTest) potřebuje nowrap + overflow ze style.css; nový styl je nesmí zrušit.
        preg_match('~\.in-admin \.dsh-kpi-num\s*\{([^}]*)\}~', $css, $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString('white-space', $m[1]);
        $this->assertStringNotContainsString('overflow', $m[1]);
        $this->assertStringContainsString('tabular-nums', $m[1]);
        $this->assertMatchesRegularExpression('~\.in-admin \.table\s*\{[^}]*tabular-nums~', $css);
        $this->assertMatchesRegularExpression('~\.in-admin \.table-wrap, \.in-admin \.table-scroll\s*\{[^}]*overflow-x:\s*auto~', $css);
    }
}
