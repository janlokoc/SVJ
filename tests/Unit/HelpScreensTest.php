<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návody k úklidu s QR, neobvyklé spotřebě vody, štítkům na zvonky a k profilu a pasportu domu: článek je zapsaný v HELP, má soubor a snímky
 * a odkaz „Jak na to?“ je přímo v záhlaví obrazovky, kde se věc dělá.
 */
final class HelpScreensTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('help_visible')) {
            $route = function (): void {};
            require_once dirname(__DIR__, 2) . '/app/routes_help.php';
        }
        $this->loginAs('admin');
    }

    /** Obrazovka => [článek, adresa administrace, pohled, proměnné pohledu]. */
    public static function screens(): array
    {
        return [
            'úklid s QR' => ['uklid-a-udrzba-qr', '/admin/cinnosti', 'ext/cinnosti/admin', fn() => ['tasks' => [], 'grid' => [], 'suppliers' => [], 'pins' => []]],
            'neobvyklá spotřeba' => ['neobvykla-spotreba-vody', '/admin/odecty/upozorneni', 'ext/spotreba/admin', fn() => ['cfg' => spot_settings(), 'recent' => []]],
            'štítky' => ['stitky-na-zvonky', '/admin/jednotky/stitky', 'ext/stitky/admin', fn() => ['t' => ['id' => 0] + STITKY_DEFAULT, 'templates' => [], 'labels' => [],
                'warnings' => [], 'error' => '', 'canAdd' => true]],
            'profil domu' => ['profil-a-pasport-domu', '/admin/revize/profil-domu', 'ext/revkatalog/profil', fn() => ['profil' => profil_get(), 'missing' => []]],
            'pasport domu' => ['profil-a-pasport-domu', '/admin/revize/pasport-domu', 'ext/revkatalog/pasport', fn() => ['values' => pasport_get(), 'progress' => pasport_progress(), 'units' => 0]],
        ];
    }

    private function render(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function testArticleRegisteredAndLinkedFromScreen(string $slug, string $adminUrl, string $view, \Closure $vars): void
    {
        $this->assertArrayHasKey($slug, HELP);
        $this->assertFalse(HELP[$slug][2], 'návod pro správce, ne veřejný');
        $this->assertContains($adminUrl, HELP[$slug][3]);
        $this->assertTrue(help_visible($slug));
        $file = dirname(__DIR__, 2) . "/app/help/$slug.php";
        $this->assertFileExists($file);
        // Každý snímek, na který článek odkazuje, existuje (pořizuje ho tools/napoveda/overit.js).
        preg_match_all("/help_fig\\('([^']+)'/", (string) file_get_contents($file), $m);
        $this->assertNotEmpty($m[1], "$slug: článek má snímky");
        foreach ($m[1] as $img) {
            $this->assertFileExists(dirname(__DIR__, 2) . '/assets/help/' . $img, "$slug: snímek $img");
        }
        $html = $this->render($view, $vars());
        $this->assertMatchesRegularExpression('~<header class="page-head[^"]*">(?:(?!</header>).)*href="' . preg_quote(url('/admin/napoveda/' . $slug), '~') . '"~s', $html,
            'odkaz na návod je v záhlaví obrazovky u nadpisu');
    }

    public function testProfilArticleStatesLeadTimesFromCode(): void
    {
        // Předstih v návodu odpovídá konstantám v kódu a návod říká, že jde o volbu webu, ne o zákonnou lhůtu.
        $text = strip_tags((string) file_get_contents(dirname(__DIR__, 2) . '/app/help/profil-a-pasport-domu.php'));
        $this->assertSame(1, preg_match_all('/energetického průkazu.*?' . PASPORT_PENB_DAYS . ' dní před datem/su', $text));
        $this->assertStringContainsString(PASPORT_INSURANCE_DAYS . ' dní před nejbližším výročím', $text);
        $this->assertMatchesRegularExpression('/měřidel.*?' . PASPORT_METER_DAYS . ' dní před datem a po něm/su', $text);
        $this->assertStringContainsString('Blíží se (termín do ' . REVDOM_SOON_DAYS . ' dní)', $text);
        $this->assertStringContainsString('s termínem ' . AP_JMHZ_DAY . '. dne', $text);
        $this->assertCount(5, PASPORT_FIELDS);
        $this->assertStringContainsString('formulář s ' . count(pasport_fields()) . ' údaji v pěti oddílech', $text);
        $this->assertStringContainsString('volba webu, ne zákonná lhůta', $text);
        $this->assertStringContainsString('neověřovali', $text);
        foreach (PROFIL_QUESTIONS as [$question]) {
            $this->assertStringContainsString($question, $text, 'návod uvádí každou otázku profilu');
        }
    }

    /** Karty oblastí z přehledu administrace zmizely (12/2026) – návody na ně neodkazují; hlídání je v seznamu na stránce Co je potřeba. */
    public function testArticlesDoNotMentionRemovedCockpitAreas(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (glob($root . '/app/help/*.php') as $file) {
            $text = strip_tags((string) file_get_contents($file));
            $this->assertDoesNotMatchRegularExpression('/v kokpitu[^.]*do oblasti/u', $text, basename($file));
        }
        $this->assertStringNotContainsString('kok-area', (string) file_get_contents($root . '/app/views/admin/_kokpit.php'));
        $this->assertStringContainsString('netýká se Vašeho domu', (string) file_get_contents($root . '/app/views/ext/autopilot/index.php'), 'stav hlídání ukazuje stránka Co je potřeba');
    }

    /** Snímky pro web služby (assets/landing) pořizuje ověřovací běh: každý soubor se někde používá a běh ho pořizuje; nepoužívané se nesnímkují. */
    public function testLandingScreenshotsAreUsedAndMadeByTheRun(): void
    {
        $root = dirname(__DIR__, 2);
        $run = (string) file_get_contents($root . '/tools/napoveda/overit.js');
        $used = '';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php') {
                $used .= file_get_contents($f->getPathname());
            }
        }
        $files = array_map('basename', glob($root . '/assets/landing/*.jpg'));
        $this->assertNotEmpty($files);
        foreach ($files as $name) {
            $this->assertMatchesRegularExpression('~[\'"/]' . preg_quote($name, '~') . '~', $used, $name . ' se na webu používá');
            $this->assertMatchesRegularExpression('~[\'/]' . preg_quote($name, '~') . '\'~', $run, $name . ' pořizuje ověřovací běh');
        }
        foreach (['telefon.jpg', 'tablet.jpg', 'web-obyvatel.jpg', 'hlasovani.jpg'] as $gone) {
            $this->assertNotContains($gone, $files);
            $this->assertStringNotContainsString("'" . $gone . "'", $run);
        }
    }

    public function testSpotrebaScreenStatesHowManyReadingsAreNeeded(): void
    {
        // Pravidlo na obrazovce odpovídá kódu: nejnovější úsek a aspoň 3 předchozí = 5 odečtů.
        $html = $this->render('ext/spotreba/admin', ['cfg' => spot_settings(), 'recent' => []]);
        $this->assertStringContainsString('aspoň 5 odečtů', $html);
        $rows = fn(array $amounts) => array_map(fn($i, $a) => ['read_date' => date('Y-m-d', strtotime('2026-01-01 +' . (10 * $i) . ' days')), 'amount' => $a], array_keys($amounts), $amounts);
        $this->assertNull(spot_check($rows([10, 11, 12, 18]), 3.0, 0.3), '4 odečty nestačí');
        $this->assertNotNull(spot_check($rows([10, 11, 12, 13, 19]), 3.0, 0.3), '5 odečtů stačí');
    }

    public function testScreenshotIsMarkedAsExample(): void
    {
        // Hlášení 31. 12. 2026: správce klepal na tlačítko „Zkopírovat adresu“, které bylo jen na snímku.
        $html = help_fig('api-6-muj-byt.jpg', 'Můj byt');
        $this->assertMatchesRegularExpression('~<span class="help-fig-tag">Ukázka obrazovky</span><img ~', $html, 'označení je nad snímkem');
    }

    public function testApiArticleHasWorkingCopyButton(): void
    {
        $article = function (): string {
            $public = false;
            ob_start();
            require dirname(__DIR__, 2) . '/app/help/api-a-mcp.php';
            return (string) ob_get_clean();
        };
        $button = 'data-copy="' . e(absolute_url('/mcp')) . '">Zkopírovat adresu</button>';
        $this->assertTrue(api_personal_on());
        $this->assertSame(2, substr_count($article(), $button), 'pro výbor i pro obyvatele');
        q('DELETE FROM settings WHERE `key` = ?', ['api_personal']);
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['api_personal', '0']);
        setting('__reset');
        try {
            $this->assertSame(1, substr_count($article(), $button), 'vypnutý osobní přístup adresu obyvatelům nenabízí');
        } finally {
            q('DELETE FROM settings WHERE `key` = ?', ['api_personal']);
            setting('__reset');
        }
    }
}
