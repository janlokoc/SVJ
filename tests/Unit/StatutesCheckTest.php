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

    /** Návrh #59: klíč příspěvků patří do prohlášení vlastníka, ve stanovách na něj web upozorní. */
    public function testContributionKeyInStatutes(): void
    {
        foreach ([
            'Příspěvky na správu domu a pozemku platí vlastníci stejnou částkou za každou jednotku.',
            'Čl. 7. Vlastník přispívá do fondu oprav podle podlahové plochy jednotky.',
            'Příspěvek na správu domu dle čl. 5 odst. 1 se stanoví rovným dílem.',
            'Dlouhodobá záloha na opravy činí 20 Kč za m2 měsíčně.',
        ] as $t) {
            $this->assertNotNull(statutes_key_clause('Společenství má sídlo v domě. ' . $t . ' Shromáždění volí výbor.'), $t);
        }
        foreach ([
            'Příspěvky na správu domu a pozemku se platí podle velikosti podílu na společných částech.',
            'Zálohy na služby se rozúčtují podle počtu osob a vodné rovným dílem.',
            'Příspěvky na odměny členů výboru a vedení účetnictví v rámci správy domu se rozvrhnou na každou jednotku stejně.',
            'Příspěvky na správu domu schvaluje shromáždění. Každá jednotka má jeden klíč od domu.',
            '',
        ] as $t) {
            $this->assertNull(statutes_key_clause($t), $t);
        }
        $doc = ['id' => 1, 'filename' => 'k.pdf', 'original_name' => 'stanovy.pdf', 'text' => str_repeat('Hlasování per rollam. ', 20) . 'Příspěvky na správu domu jsou <b>stejné</b> pro všechny, stejnou částkou.'];
        $res = statutes_analyze_basic($doc); $resolution = ''; $pick = [];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/stanovy/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Klíč příspěvků ve stanovách', $html);
        $this->assertStringContainsString('před 1. 7. 2020', $html);
        $this->assertStringNotContainsString('<b>stejné', $html);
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
