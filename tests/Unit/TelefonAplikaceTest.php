<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Web na ploše telefonu jako aplikace: číslo na ikoně, obrys další stránky, obnovení stažením dolů (assets/app.js, /sw.js). */
final class TelefonAplikaceTest extends TestCase
{
    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    public function testIconNumberComesFromTheMenuCountsAndIsZeroForVisitorsAndDemo(): void
    {
        $l = $this->src('app/views/layout.php');
        $this->assertStringContainsString("\$iconN = !\$u || !empty(\$GLOBALS['DEMO']) ? 0 :", $l, 'po odhlášení číslo z ikony zmizí');
        $this->assertStringContainsString('array_sum($residentN)', $l);
        $this->assertStringContainsString('data-ceka="<?= $iconN ?>"', $l);
        $this->assertStringContainsString('clearAppBadge()', $this->src('assets/app.js'));
    }

    public function testPushAddsToTheNumberTheWebStored(): void
    {
        $sw = $this->src('app/routes_push.php');
        $js = $this->src('assets/app.js');
        foreach (["caches.open('svj-ikona')", "new URL('__ceka', "] as $shared) {
            $this->assertStringContainsString($shared, $sw);
            $this->assertStringContainsString($shared, $js, 'web i service worker musí číst totéž místo');
        }
        $this->assertStringContainsString('pridejNaIkonu().catch(', $sw, 'chyba čísla nesmí zastavit samotné upozornění');
    }

    public function testRefreshNeverDropsAFormInProgress(): void
    {
        $js = $this->src('assets/app.js');
        $this->assertStringContainsString("if (f && f.method === 'post') changed = true;", $js);
        $this->assertMatchesRegularExpression('/const busy = \(\) => changed \|\|/', $js);
        $this->assertMatchesRegularExpression('/> 180000 && !busy\(\)/', $js, 'návrat po delší době');
        $this->assertMatchesRegularExpression('/scrollY > 0 \|\| busy\(\)/', $js, 'stažení dolů');
    }

    public function testOutlineGivesUpAndRespectsReducedMotion(): void
    {
        $this->assertStringContainsString('giveUp = setTimeout(reset, 12000)', $this->src('assets/app.js'), 'bez odpovědi stránka nezůstane zakrytá');
        $css = $this->src('assets/ds-app.css');
        $this->assertStringContainsString('@media (prefers-reduced-motion: no-preference) { .kostra i { animation', $css);
        $this->assertMatchesRegularExpression('/@media print \{ \.kostra, \.obnova \{ display: none/', $css);
    }
}
