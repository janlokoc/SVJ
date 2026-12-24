<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Soubory v aplikaci z plochy telefonu: otevřou se v okně s tlačítkem Zavřít (assets/app.js), ne přes celou obrazovku bez cesty zpět. */
final class ProhlizecSouboruTest extends TestCase
{
    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    public function testViewerRunsBeforeOtherLinkHandlersAndCanBeClosed(): void
    {
        $js = $this->src('assets/app.js');
        $from = (int) strpos($js, '// Prohlížeč souborů uvnitř webu');
        $this->assertGreaterThan(0, $from);
        $v = substr($js, $from, 7500);
        $this->assertStringContainsString("'Zavřít'", $v);
        $this->assertStringContainsString("close.addEventListener('click', () => dlg.close())", $v);
        $this->assertStringContainsString('e.preventDefault(); e.stopPropagation();', $v);
        $this->assertStringContainsString("a.target === '_blank'", $v, 'aplikace z plochy nemá druhé okno');
        $css = $this->src('assets/style.css');
        $this->assertMatchesRegularExpression('~\.fv-bar \{[^}]*safe-area-inset-top~', $css, 'Zavřít nesmí být pod hodinami');
        $this->assertStringContainsString('dialog:not(.zoom, .fv)', $this->src('assets/ds-admin.css'));
    }

    /** Vzor adres souborů musí poznat každou trasu, která soubor posílá; obyčejné stránky ne. */
    public function testPatternKnowsFileAddresses(): void
    {
        $this->assertSame(1, preg_match('~const FILE = /(.+)/i;~', $this->src('assets/app.js'), $m));
        $re = '~' . str_replace('~', '\~', $m[1]) . '~i';
        foreach (['/soubor/5', '/soubor/5?stahnout=1', '/zavady/priloha/3', '/byt/priloha/3', '/zadosti/priloha/2', '/admin/ukoly/priloha/2', '/galerie/foto/7', '/admin/cinnosti/foto/7',
            '/admin/opravy/soubor/1', '/admin/smlouvy/1/soubor', '/admin/vydaje/1/soubor', '/vyuctovani/soubor/1', '/vyuctovani/namitka/1/priloha', '/terminy/1/plna-moc/soubor?jednotka=2',
            '/hlaseni/1/snimek', '/admin/jednotky/export', '/admin/vydaje/export?rok=2026', '/muj-ucet/moje-udaje.json', '/assets/help/a.jpg?v=1'] as $u) {
            $this->assertSame(1, preg_match($re, $u), $u);
        }
        foreach (['/galerie/3', '/dokumenty', '/admin/kontakty', '/aktuality/5', '/admin/vydaje/1', '/fotogalerie-pravidla'] as $u) {
            $this->assertSame(0, preg_match($re, $u), $u);
        }
    }

    /** PDF se v okně ukazuje v rámečku téhož webu; výchozí X-Frame-Options: DENY by ho nechalo prázdné. */
    public function testFileRoutesAllowSameSiteFrame(): void
    {
        $root = dirname(__DIR__, 2);
        $n = 0;
        foreach (array_merge(glob($root . '/app/*.php'), glob($root . '/app/ext/*.php')) as $f) {
            foreach (array_slice(explode("header_remove('Content-Security-Policy');", (string) file_get_contents($f)), 1) as $after) {
                $block = implode("\n", array_slice(explode("\n", $after), 0, 8));
                if (preg_match('~inline|application/pdf~', $block)) {
                    $n++;
                    $this->assertStringContainsString('X-Frame-Options: SAMEORIGIN', $block, basename($f));
                }
            }
        }
        $this->assertGreaterThanOrEqual(9, $n);
    }
}
