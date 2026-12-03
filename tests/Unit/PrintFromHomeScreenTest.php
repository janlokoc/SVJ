<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Chyba z 12/2026: ve webu přidaném na plochu iPhonu tlačítko Vytisknout nic neudělalo (window.print() tam nefunguje).
 * Stránka se teď otevře v Safari s ?tisk=1 a tisk se spustí tam; parametr přežije i přihlášení.
 */
final class PrintFromHomeScreenTest extends TestCase
{
    public function testIosHomeScreenOpensBrowserToPrint(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['app.js', 'stitky.js'] as $f) {
            $js = (string) file_get_contents($root . '/assets/' . $f);
            $this->assertMatchesRegularExpression('/iPhone\|iPad\|iPod.*standalone/s', $js, "$f pozná aplikaci z plochy na iOS");
            $this->assertStringContainsString("searchParams.set('tisk', '1')", $js, "$f otevře stránku v prohlížeči");
            $this->assertStringContainsString("get('tisk') === '1'", $js, "$f v prohlížeči spustí tisk sám");
        }
        $lib = (string) file_get_contents($root . '/app/lib.php');
        $this->assertStringContainsString("(\$_GET['tisk'] ?? '') === '1' ? '?tisk=1' : ''", $lib, 'tisk=1 přežije přihlášení');
    }
}
