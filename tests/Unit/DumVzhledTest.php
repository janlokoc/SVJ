<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Nový vzhled webu domu (12/2026): úvod v dlaždicích pod barevným záhlavím, vnitřní stránky se šikmým pruhem v barvě varianty.
 * Styly webu domu (assets/ds-dum.css) nesmějí zasahovat do administrace a barvu berou jen z proměnných.
 */
final class DumVzhledTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testHomeIsHeroWithTiles(): void
    {
        $tpl = (string) file_get_contents(self::root() . '/app/views/home.php');
        $this->assertStringContainsString('<section class="dum-hero">', $tpl);
        foreach (['dum-tile-me', 'dum-tile-event', 'dum-tile-news', 'dum-tile-alert', 'dum-tile-quick', 'dum-tile-login'] as $tile) {
            $this->assertStringContainsString($tile, $tpl, $tile);
        }
        $this->assertStringContainsString('<h2>Co na Vás čeká</h2>', $tpl);
        $this->assertStringContainsString('<ul class="for-me-list">', $tpl, 'na seznam odkazuje ověřovací běh nápovědy');
        // Pořadí dlaždic = pořadí v telefonu: co čeká na mě, termín, aktuality, havárie, odkazy.
        $pos = array_map(fn($c) => strpos($tpl, 'dum-tile ' . $c), ['dum-tile-me', 'dum-tile-event', 'dum-tile-news', 'dum-tile-alert', 'dum-tile-quick']);
        $sorted = $pos;
        sort($sorted);
        $this->assertSame($sorted, $pos);
    }

    public function testHomeRendersForVisitorAndResident(): void
    {
        $render = function (): string {
            $posts = all('SELECT * FROM posts ORDER BY id LIMIT 2');
            $event = one('SELECT * FROM events ORDER BY id LIMIT 1');
            $emergency = [['role' => 'Voda', 'name' => 'Instalatér', 'phone' => '800 000 111']];
            $counts = ['zapisy' => 2];
            $mine = [['Nedoplatek na zálohách', '1 250 Kč', '/platby', true]];
            ob_start();
            require self::root() . '/app/views/home.php';
            return (string) ob_get_clean();
        };
        unset($_SESSION['uid']);
        user(true);
        $html = $render();
        $this->assertStringContainsString('dum-tile-login', $html, 'návštěvník vidí dlaždici s přihlášením');
        $this->assertStringNotContainsString('dum-tile-me', $html);
        $this->assertStringContainsString('tel:', $html, 'havarijní číslo jde vytočit');

        $u = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.role <> 'admin' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
        try {
            $html = $render();
        } finally {
            unset($_SESSION['uid'], $_SESSION['pv']);
            user(true);
        }
        $this->assertStringContainsString('dum-tile-me', $html);
        $this->assertStringContainsString('class="is-urgent"><a href="' . url('/platby') . '">', $html);
        $this->assertStringNotContainsString('dum-tile-login', $html);
        $this->assertStringContainsString('is-resident', $html);
    }

    public function testDetailPagesHaveBandHeader(): void
    {
        foreach (['post', 'poll', 'event', 'thread', 'ext/shromazdeni/phone_vote', 'ext/hybrid/owner', 'ext/rollam/confirm'] as $view) {
            $tpl = (string) file_get_contents(self::root() . '/app/views/' . $view . '.php');
            $this->assertMatchesRegularExpression('~<header class="page-head">\s*<p class="crumbs">.*?<h1>.*?</h1>.*?</header>~s', $tpl, $view . ': drobečky a nadpis jsou v záhlaví stránky');
            $this->assertSame(substr_count($tpl, '<header class="page-head">'), 1, $view);
        }
    }

    public function testStylesStayOutOfAdminAndUseOnlyVariables(): void
    {
        $css = (string) file_get_contents(self::root() . '/assets/ds-dum.css');
        // Barvy jen přes proměnné (světlý i tmavý režim, všech deset variant); výjimka je tisk na bílý papír.
        $screen = (string) preg_replace('~@media print \{.*?\n\}~s', '', $css);
        $this->assertDoesNotMatchRegularExpression('~#[0-9a-fA-F]{3,8}\b~', $screen, 'barva natvrdo');
        $this->assertDoesNotMatchRegularExpression('~\brgba?\(~', $screen);
        $this->assertStringNotContainsString('data-look', $css, 'varianta mění jen proměnné, pravidla se podle ní neliší');
        // Pravidla pro společné součásti (hlavička, karty, záhlaví stránky) platí jen mimo administraci.
        foreach (preg_split('~\n~', $screen) as $line) {
            if (preg_match('~^\s*([^@/{}\s][^{]*)\{~', $line, $m) && preg_match('~\.(site-header|site-nav|site-footer|page-head|card|table|btn|brand|demo-bar)\b~', $m[1])
                && !str_contains($m[1], '.dum-')) {
                $this->assertStringContainsString('body:not(.in-admin)', $m[1], trim($m[1]));
            }
        }
        // Tmavý režim má ztlumený pruh v obou zápisech (podle zařízení i výslovná volba).
        $this->assertSame(2, substr_count($css, '--band: color-mix(in srgb, var(--primary) 36%, var(--bg));'));
        $this->assertStringContainsString('@media print', $css);
    }
}
