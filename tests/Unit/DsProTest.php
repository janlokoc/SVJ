<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Nový vzhled partnerského portálu a konzole provozovatele (assets/ds-pro.css, rámy partner/layout.php a platform/layout.php). */
final class DsProTest extends TestCase
{
    private function file(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    /** Pravidla bez komentářů a bez obalu @media: [selektor => deklarace]. */
    private function rules(): array
    {
        $css = preg_replace('~/\*.*?\*/~s', '', $this->file('assets/ds-pro.css'));
        $css = preg_replace('~@media[^{]+\{~', '', $css);
        preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $sel, $body]) {
            $out[] = [trim($sel), trim($body)];
        }
        return $out;
    }

    /** Oba rámy načítají styly v pořadí style.css → ds-admin.css → ds-pro.css a nesou barvu přes data-look. */
    public function testLayoutsLoadProStylesLast(): void
    {
        foreach (['app/views/partner/layout.php' => 'petrolej', 'app/views/platform/layout.php' => 'grafit'] as $f => $look) {
            $html = $this->file($f);
            $a = strpos($html, "asset('style.css')");
            $b = strpos($html, "asset('ds-admin.css')");
            $c = strpos($html, "asset('ds-pro.css')");
            $this->assertNotFalse($a, $f);
            $this->assertNotFalse($b, $f);
            $this->assertNotFalse($c, $f);
            $this->assertTrue($a < $b && $b < $c, $f . ': ds-pro.css se načítá poslední');
            $this->assertStringContainsString('data-look="' . $look . '"', $html);
            $this->assertStringContainsString('class="in-admin pro-shell"', $html);
        }
    }

    /** Soubor zasahuje jen do portálu a konzole: každý selektor začíná .pro-shell (obecné díly patří do ds-admin.css). */
    public function testEverySelectorIsScopedToProShell(): void
    {
        $rules = $this->rules();
        $this->assertGreaterThan(60, count($rules));
        foreach ($rules as [$sel]) {
            foreach (explode(',', $sel) as $one) {
                $this->assertStringStartsWith('.pro-shell ', trim($one) . ' ', 'selektor mimo portál a konzoli: ' . trim($one));
            }
        }
    }

    /** Barvy jen přes proměnné (světlý i tmavý režim, barva rámu z data-look) – žádná barva natvrdo. */
    public function testNoHardcodedColors(): void
    {
        foreach ($this->rules() as [$sel, $body]) {
            $this->assertDoesNotMatchRegularExpression('~#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(~i', $body, 'barva natvrdo v pravidle ' . $sel);
        }
    }

    /** Žádné barevné proužky na okraji karet: dlaždice po termínu a únik v trychtýři se značí plochou, ne levým okrajem. */
    public function testNoColoredEdgeStripes(): void
    {
        $css = $this->file('assets/ds-pro.css');
        $this->assertDoesNotMatchRegularExpression('~border-(left|inline-start)\s*:~', $css);
        foreach (['.pro-shell .dash-tile.is-bad', '.pro-shell .cal-item.is-late', '.pro-shell .mfunnel-row.is-leak', '.pro-shell .agent-stuck'] as $sel) {
            $this->assertMatchesRegularExpression('~' . preg_quote($sel, '~') . ' \{ border: 0;[^}]*background: var\(--accent-soft\)~', $css, $sel);
        }
    }

    /** Kokpit a čísla jsou dlaždice (velký poloměr, bez rámečku), poslední krok cesty nese barvu rámu. */
    public function testCockpitTiles(): void
    {
        $css = $this->file('assets/ds-pro.css');
        $this->assertStringContainsString('.pro-shell .kok > .card { border: 0; box-shadow: none; border-radius: var(--radius-lg);', $css);
        $this->assertStringContainsString('.pro-shell .kok-path-steps li:last-child { background: var(--primary); color: var(--on-primary); }', $css);
        $this->assertMatchesRegularExpression('~\.pro-shell \.ov-num, \.pro-shell \.dash-tile, [^{]+\{\s*border: 0; box-shadow: none; border-radius: var\(--radius-lg\)~', $css);
        // Třídy, které styl dlaždic očekává, v šablonách opravdu jsou.
        $this->assertStringContainsString('class="kok-path-steps"', $this->file('app/views/platform/_kokpit.php'));
        $this->assertStringContainsString('class="card ov-num"', $this->file('app/views/platform/overview.php'));
        $this->assertStringContainsString('class="dash-tiles dash-tiles-4"', $this->file('app/views/partner/overview.php'));
        $this->assertStringContainsString('class="stat-grid partner-stats"', $this->file('app/views/partner/dashboard.php'));
    }

    /** Trychtýř na telefonu: název a číslo na prvním řádku, pruh a poznámka přes celou šířku. */
    public function testFunnelReadableOnPhone(): void
    {
        $css = $this->file('assets/ds-pro.css');
        $this->assertMatchesRegularExpression('~@media \(max-width: 760px\) \{\s*\.pro-shell \.mfunnel-row \{ grid-template-columns: minmax\(0, 1fr\) auto;~', $css);
        $this->assertStringContainsString('.pro-shell .mfunnel-bar, .pro-shell .mfunnel-note { grid-column: 1 / -1; }', $css);
        $this->assertStringContainsString('class="mfunnel-row', $this->file('app/views/ext/navstevnost/console.php'));
    }

    /** Přihlášení portálu i konzole: společná přihlašovací obrazovka (viz PrihlaseniVzhledTest). */
    public function testLoginIsOneCalmColumn(): void
    {
        $css = $this->file('assets/ds-pro.css');
        $this->assertStringContainsString('.pro-shell .auth-card { width: min(100%, 420px); padding: 0; background: transparent; border: 0; box-shadow: none;', $css);
        $this->assertMatchesRegularExpression('~\.pro-shell \.auth-card h1 \{ font-size: clamp\(2\.4rem~', $css);
        foreach (['app/views/partner/login.php', 'app/views/platform/login.php', 'app/views/platform/recover.php'] as $f) {
            $this->assertStringContainsString('_auth_open.php', $this->file($f), $f);
        }
    }
}
