<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Upozornění v horní liště administrace a klávesa „/“ pro hledání (návrh 41). */
final class AdminBellTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SESSION['kokpit_bell']);
    }

    public function testBellMatchesCockpitAndShowsOnlyUrgentItems(): void
    {
        $today = date('Y-m-d');
        $k = kokpit($today);
        $b = kokpit_bell(true, $today);
        $this->assertSame($k['counts']['late'] + $k['counts']['week'], $b['count'], 'zvonek počítá totéž co „Čeká na Vás“ v kokpitu');
        $this->assertSame($k['counts']['late'], $b['late']);
        $this->assertSame($k['counts']['all'], $b['all']);
        $this->assertLessThanOrEqual(5, count($b['items']));
        $this->assertSame(max(0, $b['count'] - 5), $b['more']);
        foreach ($b['items'] as $it) {
            $this->assertContains($it['level'], ['late', 'week'], 'věci „brzy“ ve zvonku nejsou');
            $this->assertSame(['title', 'why', 'href', 'level', 'due'], array_keys($it));
        }
    }

    public function testBellIsCachedInSessionForAWhileAndPerHouse(): void
    {
        unset($_SESSION['kokpit_bell']);
        $first = kokpit_bell();
        $this->assertSame(TENANT, $_SESSION['kokpit_bell']['t']);
        $_SESSION['kokpit_bell']['data']['count'] = 99;
        $this->assertSame(99, kokpit_bell()['count'], 'do tří minut se nepřepočítává');
        $this->assertSame($first['count'], kokpit_bell(true)['count'], 'úvod administrace přepočítá hned');
        $_SESSION['kokpit_bell'] = ['at' => time() - KOKPIT_BELL_TTL - 1, 't' => TENANT, 'data' => ['count' => 99]];
        $this->assertSame($first['count'], kokpit_bell()['count'], 'stará data se zahodí');
        $_SESSION['kokpit_bell'] = ['at' => time(), 't' => 'jiny-dum', 'data' => ['count' => 99]];
        $this->assertSame($first['count'], kokpit_bell()['count'], 'data jiného domu se nepoužijí');
    }

    public function testLayoutShowsBellOnlyToAdminsAndEscapesItems(): void
    {
        $root = dirname(__DIR__, 2);
        $l = (string) file_get_contents($root . '/app/views/layout.php');
        $pos = strpos($l, 'data-admin-bell');
        $this->assertNotFalse($pos);
        $block = substr($l, $pos - 500, 2200);
        $this->assertStringContainsString("is_admin() && function_exists('kokpit_bell')", $block);
        $this->assertStringContainsString("e(\$bi['title'])", $block);
        $this->assertStringContainsString("url('/admin/autopilot')", $block);
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('.admin-bell > summary::after { content: none; }', $css, 'bez textu „Zobrazit / Skrýt“');
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("querySelectorAll('[data-admin-bell], [data-house-switch]')", $js);   // stejně se zavírá přepínač domů partnera
        $this->assertStringContainsString("e.key !== '/'", $js, 'klávesa / skočí do hledání');
        $this->assertStringContainsString('INPUT|TEXTAREA|SELECT', $js, 'ne když se píše do pole');
        foreach (['/app/views/admin/partner.php', '/app/views/ext/vzory/admin.php'] as $f) {
            $this->assertStringContainsString('<header class="page-head"><h1>', (string) file_get_contents($root . $f), $f);
        }
    }

    public function testSemaforVPaneluZustavaVidetINaTelefonu(): void
    {
        // Na telefonu se popisky v horní liště skrývají (span); tečka stavu v panelu je také span a zmizet nesmí.
        $css = file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        $this->assertStringContainsString('.admin-top-links .admin-bell-panel .light { display: inline-block; }', $css);
        // Odkazy v panelu nesmí převzít centrování a nejmenší rozměr ikon z horní lišty.
        $this->assertStringContainsString('.admin-top-links .admin-bell-panel a { justify-content: start; min-width: 0; min-height: 0; }', $css);
    }
}
