<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #18: rozbor stanov – hledání bez AI, uložení k souboru stanov a návrh usnesení. */
final class StatutesCheckTest extends TestCase
{
    public function testKeywordCheck(): void
    {
        $text = "Článek 12. Shromáždění může rozhodovat i mimo zasedání (per rollam).\nPozvánky se zasílají na e-mailovou adresu vlastníka.";
        $r = statutes_keyword_check($text);
        $this->assertSame(array_keys(STATUTE_CHECKS), array_keys($r));
        $this->assertSame('ano', $r['perrollam']['status']);
        $this->assertStringContainsString('per rollam', $r['perrollam']['quote']);
        $this->assertSame('ano', $r['edoruceni']['status']);
        $this->assertSame('ne', $r['online']['status']);
        $this->assertSame('ne', $r['totoznost']['status']);
    }

    public function testStoreIsBoundToFile(): void
    {
        $doc = ['filename' => 'abc.pdf', 'text' => 'Vlastník se může účastnit na dálku pomocí technických prostředků.'];
        $r = statutes_analyze_basic($doc);
        $this->assertFalse($r['ai']);
        $this->assertSame('ano', statutes_result($doc)['checks']['online']['status']);
        $this->assertNull(statutes_result(['filename' => 'jiny.pdf']));
        $this->assertNull(statutes_result(null));
    }

    public function testResolution(): void
    {
        $this->assertSame('', statutes_resolution(['neexistuje']));
        $t = statutes_resolution(['web', 'online', 'x']);
        $this->assertStringContainsString('Shromáždění schvaluje změnu stanov', $t);
        // Pořadí podle seznamu kontrol, ne podle výběru.
        $this->assertLessThan(strpos($t, STATUTE_CHECKS['web'][0]), strpos($t, STATUTE_CHECKS['online'][0]));
        $this->assertStringContainsString('sbírky listin', $t);
    }

    public function testPageRenders(): void
    {
        $doc = ['id' => 1, 'filename' => 'abc.pdf', 'original_name' => 'stanovy.pdf', 'text' => str_repeat('Hlasování per rollam. ', 20)];
        $res = statutes_analyze_basic($doc);
        $resolution = statutes_resolution(['online']);
        $pick = ['online'];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/stanovy/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Vzorová formulace', $html);
        $this->assertStringContainsString('Návrh usnesení pro shromáždění', $html);
        $this->assertStringContainsString('nejde o právní radu', $html);
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_stanovy.php');
        $this->assertSame(2, substr_count($routes, 'require_admin();'));
    }

    public function testDemoStatutesPdfIsReadable(): void
    {
        require_once dirname(__DIR__, 2) . '/app/seed_demo.php';
        $f = tempnam(sys_get_temp_dir(), 'st') . '.pdf';
        file_put_contents($f, demo_pdf('Stanovy', ['Clanek 9 Rozhodovani. Shromazdeni muze rozhodovat i per rollam.', 'Pozvanky lze zasilat take na e-mailovou adresu.']));
        $r = statutes_keyword_check(doc_text_extract($f, 'pdf'));
        unlink($f);
        $this->assertSame('ano', $r['perrollam']['status']);
        $this->assertSame('ano', $r['edoruceni']['status']);
        $this->assertSame('ne', $r['online']['status']);
    }
}
