<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Nová přihlašovací obrazovka (23. 12. 2026): společný díl pro domy, web služby, portál i konzoli; přihlašování samo se nemění. */
final class PrihlaseniVzhledTest extends TestCase
{
    private const VIEWS = ['login', 'forgot', 'reset', 'verify', 'invite', 'ext/moda/magic_request', 'ext/moda/magic_confirm',
        'platform/login_sites', 'platform/login_pick', 'platform/login', 'platform/recover', 'partner/login'];

    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    private function login(string $error = ''): string
    {
        $email = '';
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/login.php';
        return (string) ob_get_clean();
    }

    public function testEveryLoginScreenUsesTheSharedStage(): void
    {
        foreach (self::VIEWS as $v) {
            $s = $this->src("app/views/$v.php");
            $this->assertSame(1, substr_count($s, '_auth_open.php'), $v);
            $this->assertSame(1, substr_count($s, '_auth_close.php'), $v);
            $this->assertStringNotContainsString('<h1', $s, "$v: nadpis je jen ve společném díle");
        }
        // Formulář s heslem dál chrání CSRF a prohlížeč pozná, co má vyplnit.
        foreach (['login', 'platform/login', 'partner/login', 'platform/login_sites'] as $v) {
            $s = $this->src("app/views/$v.php");
            $this->assertStringContainsString('csrf_field()', $s, $v);
            $this->assertStringContainsString('autocomplete="current-password"', $s, $v);
            $this->assertStringContainsString('data-auth-enter', $s, $v);
        }
    }

    public function testStageRendersHeadingAndForm(): void
    {
        $html = $this->login();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString('<h1>Vítejte doma</h1>', $html);
        $this->assertStringContainsString(e(site('title')), $html);
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), 'všechny bloky jsou zavřené');
        $this->assertStringNotContainsString(' style=', $html, 'CSP: žádné vložené styly');
        $this->assertStringNotContainsString('data-still', $html);
        $this->assertStringContainsString('data-still', $this->login('Nesprávný e-mail nebo heslo.'), 'po chybě se úvod nepřehrává');
    }

    /** Zpráva (např. „Heslo je změněné“) se vypíše ve sloupci s formulářem a jen jednou. */
    public function testFlashIsShownInThePaneOnce(): void
    {
        flash('Heslo je <b>změněné</b>.');
        $html = $this->login();
        $this->assertGreaterThan(strpos($html, 'auth-pane'), strpos($html, 'Heslo je &lt;b&gt;změněné'));
        $this->assertNull(flash(), 'layout ji už nevypíše podruhé');
    }

    /** Na telefonu jen loga služeb; celý text zůstává v odkazu pro čtečky obrazovky. */
    public function testProvidersAreIconsOnPhone(): void
    {
        $css = $this->src('assets/ds-login.css');
        $phone = substr($css, (int) strpos($css, '@media (max-width: 859px)'), 500);
        $this->assertStringContainsString('.auth-pane .sso-btn::after { content: none; }', $phone);
        $this->assertStringContainsString("sso_logo(\$p) . 'Přihlásit přes ' . e(\$label)", $this->src('app/ext/sso_lib.php'));
    }

    public function testMotionIsOptional(): void
    {
        $css = $this->src('assets/ds-login.css');
        $before = substr($css, 0, (int) strpos($css, '@media (prefers-reduced-motion: no-preference)'));
        $this->assertStringNotContainsString('animation:', $before, 'pohyb jen pro toho, kdo ho nemá omezený');
        $this->assertStringNotContainsString('opacity: 0', $before, 'bez skriptu a pohybu je formulář vidět');
        $js = $this->src('assets/login.js');
        $this->assertStringContainsString("'(prefers-reduced-motion: reduce)'", $js);
        $this->assertStringContainsString("'auth-intro'", $js, 'celý úvod jen při první návštěvě');
    }
}
