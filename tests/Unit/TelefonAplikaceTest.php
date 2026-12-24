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
        // Na Přehledu se obě čísla počítají ze stejného čerstvého stavu (ověření nápovědy 24. 12. 2026 našlo ikonu o tři minuty pozadu).
        $this->assertStringContainsString('kokpit_bell($bellFresh)[\'count\']', $l);
        $this->assertLessThan(strpos($l, '<body'), strpos($l, '$bellFresh ='));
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

    public function testSwipeOnlyRepeatsButtonsTheRowAlreadyHas(): void
    {
        $js = $this->src('assets/app.js');
        $this->assertStringContainsString('close(); b.click();', $js, 'akce jde přes tlačítko v řádku: stejný formulář, CSRF i potvrzení');
        foreach (['admin/tickets', 'ext/autopilot/index', 'ext/vydaje/list', 'ext/zadosti/admin'] as $v) {
            $s = $this->src("app/views/$v.php");
            $this->assertStringContainsString(' data-tah', $s, $v);
            $this->assertSame(substr_count($s, 'data-tah-akce='), preg_match_all('/<button[^>]*type="submit"[^>]*data-tah-akce=/', (string) preg_replace('/<\?.*?\?>/s', '', $s)), $v);
        }
    }

    public function testRequestCanBeApprovedFromTheListOnlyByTheBoard(): void
    {
        $s = $this->src('app/views/ext/zadosti/admin.php');
        $this->assertStringContainsString("\$r['status'] === 'new' && is_admin()", $s);
        $this->assertStringContainsString('zadost_rows($r)', $s, 'co se schvaluje, musí být vidět v řádku');
    }

    public function testOfflinePagesAreOnlyForOwnSignedInAccountAndAreErased(): void
    {
        $l = $this->src('app/views/layout.php');
        $this->assertStringContainsString("\$nosig = \$u && empty(\$GLOBALS['DEMO']) && !support_mode() && empty(\$_SESSION['partner'])", $l);
        foreach (NOSIG_PAGES as $p) {
            $this->assertStringStartsNotWith('/admin', $p, 'evidence vlastníků do telefonu nepatří');
        }
        $js = $this->src('assets/app.js');
        $this->assertStringContainsString("own !== d.uid || !pages.length)) await wipe()", $js, 'jiný účet nebo odhlášení');
        $this->assertMatchesRegularExpression('/odhlaseni\$\/\.test\(.*wipe\(\)/', $js);
        $this->assertStringContainsString('svj-nosig', $js);
        $sw = $this->src('app/routes_push.php');
        $this->assertStringContainsString("NOSIG = 'svj-nosig', NOSIG_DNI = 14", $sw);
        $this->assertStringContainsString('fetch(r).catch(() => bezSignalu(u))', $sw, 'se signálem jde stránka vždy ze serveru');
    }

    public function testDraftIsBoundToTheAccountAndOneTimeMessagesSurviveBackgroundSaving(): void
    {
        $js = $this->src('assets/app.js');
        $this->assertStringContainsString("!k.startsWith(PRE + d.uid + ':')", $js, 'koncept jiného účtu se smaže');
        $this->assertStringContainsString("if (d.uid === '0') return;", $js);
        $this->assertStringContainsString('$flash = $nosigFetch ||', $this->src('app/views/layout.php'));
        foreach (['tickets', 'ext/unitcase/form'] as $v) {
            $this->assertStringContainsString('data-koncept', $this->src("app/views/$v.php"));
        }
    }
}
