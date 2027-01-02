<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Obrázek k odkazu při sdílení, zkrácený ceník na telefonu a dobře viditelné okraje polí (1/2027). */
final class NahledOdkazuAPoleTest extends TestCase
{
    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    /** Každá veřejná stránka má právě jeden obrázek náhledu, soubor existuje a má uvedené rozměry. */
    public function testEveryPublicPageHasOneShareImage(): void
    {
        foreach (array_keys(PLATFORM_SEO_PAGES) as $path) {
            $h = platform_seo_head((string) $path, 'x');
            $this->assertSame(1, preg_match_all('~<meta property="og:image" content="([^"]+)"><meta property="og:image:width" content="(\d+)"><meta property="og:image:height" content="(\d+)">~', $h, $m), (string) $path);
            $file = dirname(__DIR__, 2) . '/assets/' . explode('/assets/', $m[1][0])[1];
            $this->assertFileExists($file, (string) $path);
            [$w, $ht] = getimagesize($file);
            $this->assertSame([$w, $ht], [(int) $m[2][0], (int) $m[3][0]], (string) $path);
            $this->assertSame(1, substr_count($h, 'name="twitter:card"'), (string) $path);
        }
    }

    public function testDemoHasShareImageButRealHouseDoesNot(): void
    {
        $meta = page_meta_html(demo_share_meta(demo_seo('')));
        $this->assertStringContainsString('<meta property="og:image" content="' . platform_url('/assets/nahled-odkazu.jpg') . '">', $meta);
        $this->assertStringContainsString('Ukázkový web', $meta);
        $this->assertStringContainsString('$demoSeo && !isset($GLOBALS[\'PAGE_META\'][\'og:image\']) ? page_meta_html(demo_share_meta($demoSeo))', self::file('app/views/layout.php'), 'web skutečného domu obrázek služby nedostane');
    }

    /** Veřejný ceník: tři hlavní body a tlačítko; celý výčet zůstává na stránce. V administraci se nic neskrývá. */
    public function testPricingCardsFoldOnlyOnPublicPage(): void
    {
        $render = static function (string $edView): string {
            $t = ['plan' => 'free', 'paid_until' => '', 'trial_ends' => '', 'trial_plan' => '', 'billing' => 0];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/_editions.php';
            return (string) ob_get_clean();
        };
        $pub = $render('landing');
        foreach (array_keys(EDITIONS) as $ek) {
            $this->assertStringContainsString('id="edice-vse-' . $ek . '"', $pub);
            $this->assertStringContainsString('aria-controls="edice-vse-' . $ek . '"', $pub);
        }
        $this->assertSame(3, substr_count($pub, 'edition-top"'));
        $this->assertStringContainsString('Zobrazit vše v edici Premium', $pub);
        $this->assertStringContainsString('Vše z edice Standard', $pub);
        $this->assertSame(substr_count($pub, '<div'), substr_count($pub, '</div>'));
        $adm = $render('admin');
        $this->assertStringNotContainsString('edition-full', $adm);
        $this->assertStringNotContainsString('edition-top', $adm);
    }

    /** Okraj pole má proti každému podkladu kontrast aspoň 3 : 1 (WCAG 1.4.11), ve světlém i tmavém režimu. */
    public function testFieldBorderContrast(): void
    {
        preg_match_all('/^.*--field-line: (#[0-9a-f]{6});.*$/m', self::file('assets/style.css'), $m, PREG_SET_ORDER);
        $this->assertCount(3, $m, 'světlý režim, tmavý podle zařízení a tmavý zvolený');
        foreach ($m as [$line, $border]) {
            foreach (['bg', 'surface', 'surface-2', 'soft'] as $k) {
                // --soft světlé palety je na vlastním řádku
                $c = preg_match('/--' . $k . ': (#[0-9a-f]{6})/', $line, $x) ? $x[1] : '#e8eeec';
                $this->assertGreaterThanOrEqual(3.0, self::contrast($border, $c), "$border na --$k $c");
            }
        }
    }

    /** Žádné pole se nevrátí ke světlé čáře --line. */
    public function testFieldsUseFieldLine(): void
    {
        foreach (glob(dirname(__DIR__, 2) . '/assets/{style,ds-*}.css', GLOB_BRACE) as $f) {
            foreach (explode("\n", (string) file_get_contents($f)) as $n => $row) {
                if (preg_match('/^[^{]*(\binput(?!-)|\bselect\b|\btextarea\b)[^{]*\{[^}]*border: [\d.]+px solid var\(--line\)/', $row) && !preg_match('/^[^{]*(\+ span|label)[^{]*\{/', $row)) {
                    $this->fail(basename($f) . ':' . ($n + 1) . ' má okraj pole z --line, patří tam --field-line');
                }
            }
        }
        $this->addToAssertionCount(1);
    }

    private static function contrast(string $a, string $b): float
    {
        $l = static function (string $h): float {
            $v = array_map(static fn(string $x): float => ($c = hexdec($x) / 255) <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4, str_split(substr($h, 1), 2));
            return .2126 * $v[0] + .7152 * $v[1] + .0722 * $v[2];
        };
        return (max($l($a), $l($b)) + .05) / (min($l($a), $l($b)) + .05);
    }
}
