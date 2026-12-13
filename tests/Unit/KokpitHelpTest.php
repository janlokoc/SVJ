<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návod ke kokpitu výboru, zvonku a Roku výboru: je zapsaný v HELP, má soubor a odkaz je na obou obrazovkách (12/2026). */
final class KokpitHelpTest extends TestCase
{
    private const SLUG = 'kokpit-vyboru';

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('help_visible')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $this->loginAs('admin');
    }

    protected function tearDown(): void
    {
        unset($_SESSION['kokpit_bell']);
        parent::tearDown();
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function article(): string
    {
        ob_start();
        include $this->root() . '/app/help/' . self::SLUG . '.php';
        return (string) ob_get_clean();
    }

    public function testArticleIsRegisteredForCockpitAndTimeline(): void
    {
        $this->assertArrayHasKey(self::SLUG, HELP);
        $this->assertFalse(HELP[self::SLUG][2], 'návod pro správce, ne veřejný');
        $this->assertSame(['/admin', '/admin/autopilot/rok'], HELP[self::SLUG][3]);
        $this->assertTrue(help_visible(self::SLUG));
        $this->assertFileExists($this->root() . '/app/help/' . self::SLUG . '.php');
        // Rámeček „Nápověda k této stránce“: na úvodu a na ose ano, na jiných obrazovkách administrace ne.
        $this->assertContains(self::SLUG, help_for_path('/admin')['articles']);
        $this->assertContains(self::SLUG, help_for_path('/admin/autopilot/rok')['articles']);
        foreach (['/admin/platby', '/admin/autopilot', '/admin/napoveda'] as $p) {
            $this->assertNotContains(self::SLUG, help_for_path($p)['articles'], $p);
        }
    }

    public function testBothScreensLinkToTheArticle(): void
    {
        $href = 'href="' . url('/admin/napoveda/' . self::SLUG) . '"';
        $kokpit = kokpit();
        $this->assertNotNull($kokpit);
        ob_start();
        require $this->root() . '/app/views/admin/_kokpit.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString($href, $html, 'odkaz na návod v kokpitu');
        $this->assertMatchesRegularExpression('~<section class="kok"(?:(?!</section>).)*' . preg_quote($href, '~') . '~s', $html, 'odkaz je uvnitř kokpitu');

        $t = rok_timeline((int) date('Y'));
        $thisYear = (int) date('Y');
        ob_start();
        require $this->root() . '/app/views/ext/autopilot/rok.php';
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('~<header class="page-head[^"]*">(?:(?!</header>).)*' . preg_quote($href, '~') . '~s', $html, 'odkaz na návod je v záhlaví Roku výboru');
    }

    /** Čísla a názvy v návodu odpovídají kódu – když se změní limit nebo stav, test upozorní, že se má upravit i návod. */
    public function testArticleMatchesTheCode(): void
    {
        $html = $this->article();
        $text = html_entity_decode(strip_tags($html));
        // Limity: šest položek v „Čeká na Vás“, pět ve zvonku, tři minuty paměti zvonku.
        $src = (string) file_get_contents($this->root() . '/app/ext/kokpit_lib.php');
        $this->assertStringContainsString("array_slice(\$urgent, 0, 6)", $src, 'kokpit: nejvýš šest položek');
        $this->assertStringContainsString("array_slice(\$urgent, 0, 5)", $src, 'zvonek: nejvýš pět položek');
        $this->assertStringContainsString('šest položek', $text);
        $this->assertStringContainsString('pěti položkami', $text);
        $this->assertSame(180, KOKPIT_BELL_TTL);
        $this->assertStringContainsString('nejvýš 3 minuty', $text);
        // Stavy oblastí, hlídání a osy pod stejnými názvy jako na obrazovce.
        foreach (KOKPIT_LEVEL_LABEL as $label) {
            $this->assertStringContainsString($label, $text);
        }
        foreach (array_keys(KOKPIT_AREAS) as $area) {
            $this->assertStringContainsString(ADMIN_AREAS[$area][0], $text);
        }
        $view = (string) file_get_contents($this->root() . '/app/views/admin/_kokpit.php');
        foreach (['není ve Vaší edici', 'vypnuto', 'netýká se Vašeho domu', 'Co web hlídá za Vás', 'Čeká na Vás'] as $s) {
            $this->assertStringContainsString($s, $view);
            $this->assertStringContainsString($s, $text);
        }
        foreach (ROK_STATES as [$label]) {
            $this->assertStringContainsString($label, $text);
        }
        $this->assertSame('standard', PLAN_FEATURES['autopilot'][0], 'návod uvádí, že Rok výboru je od edice Standard');
        $this->assertSame('autopilot', plan_feature_for('/admin/autopilot/rok'));
        $this->assertStringContainsString('od edice Standard', $text);
        // Snímky, na které návod odkazuje, pořizuje ověřovací běh pod stejnými jmény.
        preg_match_all("/help_fig\\('([^']+)'/", (string) file_get_contents($this->root() . '/app/help/' . self::SLUG . '.php'), $m);
        $this->assertSame(['kokpit-1-prehled.jpg', 'kokpit-2-zvonek.jpg', 'kokpit-3-rok.jpg'], $m[1]);
        $run = (string) file_get_contents($this->root() . '/tools/napoveda/overit.js');
        $this->assertStringContainsString("begin('" . self::SLUG . "'", $run);
        foreach ($m[1] as $img) {
            $this->assertStringContainsString("'" . $img . "'", $run, "snímek $img pořizuje tools/napoveda/overit.js");
        }
    }

    /** Návod tvrdí, že kokpit, zvonek a osa jen čtou: po jejich sestavení se data domu nezmění. */
    public function testCockpitBellAndTimelineOnlyRead(): void
    {
        ap_ready();
        $snap = fn() => [all('SELECT * FROM ap_state ORDER BY item_key'), all('SELECT * FROM settings ORDER BY `key`'), all('SELECT * FROM maintenance ORDER BY id')];
        $before = $snap();
        kokpit();
        kokpit_bell(true);
        rok_axis(rok_timeline((int) date('Y')));
        $this->assertSame($before, $snap(), 'kokpit, zvonek ani osa nic neukládají');
    }
}
