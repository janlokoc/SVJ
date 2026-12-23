<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Volby vzhledu uložené k účtu (23. 12. 2026): přenesou se na další zařízení téhož uživatele a nikoho jiného neovlivní. */
final class VzhledUctuTest extends TestCase
{
    private array $sent = [];
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->cookies = $_COOKIE;
        user_looks_ready();
        q('DELETE FROM user_looks');
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
        q('DELETE FROM user_looks');
        parent::tearDown();
    }

    /** Jedno načtení stránky: zařízení s danými cookies, přihlášený uživatel. */
    private function visit(int $user, array $cookies): string
    {
        $this->sent = [];
        $_COOKIE = $cookies;
        return look_sync($user, function (string $n, string $v): void { $this->sent[$n] = $v; });
    }

    public function testChoiceFollowsTheUserAndNobodyElse(): void
    {
        [$a, $b] = array_map(intval(...), array_column(all('SELECT id FROM users ORDER BY id LIMIT 2'), 'id'));
        // Telefon: uživatel A přepne na tmavý a malinovou.
        $this->assertSame('ulozeno', $this->visit($a, ['svj_theme' => 'dark', 'svj_look' => 'malina', 'svj_vzhled_zmena' => '1']));
        $this->assertSame(['svj_vzhled_zmena' => ''], $this->sent, 'značka se smaže');
        // Počítač téhož uživatele: volby se načtou hned pro tuto stránku i do cookies.
        $this->assertSame('nacteno', $this->visit($a, []));
        $this->assertSame(['svj_theme' => 'dark', 'svj_look' => 'malina'], $this->sent);
        $this->assertSame('dark', theme());
        $this->assertSame('', $this->visit($a, ['svj_theme' => 'dark', 'svj_look' => 'malina']), 'stejné volby nic nezapisují');
        // Jiný uživatel nic nedostane.
        $this->assertSame('', $this->visit($b, []));
        $this->assertSame([], $this->sent);
        $this->assertNull(look_prefs($b));
        // Návrat k výchozímu („Podle zařízení“, barva domu) se přenese také.
        $this->assertSame('ulozeno', $this->visit($a, ['svj_vzhled_zmena' => '1']));
        $this->assertSame('nacteno', $this->visit($a, ['svj_theme' => 'dark', 'svj_look' => 'malina']));
        $this->assertSame(['svj_theme' => '', 'svj_look' => ''], $this->sent);
        $this->assertSame('', theme());
    }

    public function testOnlyKnownValuesAreStored(): void
    {
        $id = (int) val('SELECT id FROM users ORDER BY id LIMIT 1');
        $this->visit($id, ['svj_theme' => '"><script>', 'svj_look' => 'neznama', 'svj_snow' => ['x'], 'svj_lights' => 'off', 'svj_vzhled_zmena' => '1']);
        $this->assertSame(['svj_theme' => '', 'svj_look' => '', 'svj_festive' => '', 'svj_snow' => '', 'svj_lights' => 'off'], look_prefs($id));
        $this->assertStringContainsString("'vzhled webu' => array_filter(look_prefs(\$userId) ?? [])", (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_gdpr.php'), 'uživatel to uvidí ve stažených údajích');
    }

    public function testDemoAndSupportDoNotSave(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertMatchesRegularExpression('~!\$GLOBALS\[\'DEMO\'\] && user\(\) && !support_mode\(\)\) \{\s+look_sync~', $index);
        $this->assertStringContainsString("setcookie('svj_vzhled_zmena', '1'", $index);
        $this->assertStringContainsString('Uloží se k Vašemu účtu', theme_switch(false, true));
        $this->assertStringContainsString('Platí jen pro toto zařízení.', theme_switch());
    }
}
