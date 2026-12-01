<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrhy #15 a #12: žádosti „Porušení domovního řádu“ (vidí jen výbor) a „Nabíječka elektromobilu“, s přílohami a překlady. */
final class ZadostNewTypesTest extends TestCase
{
    public function testTypesFieldsAndValidation(): void
    {
        foreach (['domovni-rad', 'nabijecka'] as $t) {
            $this->assertArrayHasKey($t, ZADOST_TYPES);
            $this->assertNotSame([], zadost_fields($t));
            $this->assertFalse(ZADOST_TYPES[$t][3], 'nic se samo nezapisuje do evidence');
        }
        $this->assertFalse(zadost_needs_unit('domovni-rad'), 'hlásit může i nájemník bez výběru jednotky');
        $this->assertTrue(zadost_needs_unit('nabijecka'));
        $this->assertSame('owner', ZADOST_TYPES['nabijecka'][2], 'souhlas žádá vlastník');
        [, $err] = zadost_validate('domovni-rad', ['subject' => '']);
        $this->assertNotEmpty($err);
        [$v, $err] = zadost_validate('nabijecka', ['place' => 'Garáž 12', 'power' => '11 kW', 'connection' => 'z bytu']);
        $this->assertSame([], $err);
        $this->assertSame('Garáž 12', $v['place']);
        $this->assertStringContainsString("'domovni-rad', 'nabijecka'], true)", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/zadosti/form.php'), 'přílohy (fotky, projekt)');
    }

    public function testTranslated(): void
    {
        foreach (['en', 'sk', 'uk', 'vi'] as $l) {
            $dict = require dirname(__DIR__, 2) . "/app/lang/$l.php";
            foreach (['domovni-rad', 'nabijecka'] as $t) {
                $this->assertArrayHasKey(ZADOST_TYPES[$t][0], $dict, "$l: název");
                $this->assertArrayHasKey(ZADOST_TYPES[$t][4], $dict, "$l: popis");
                foreach (zadost_fields($t) as [$label, , , $hint]) {
                    $this->assertArrayHasKey($label, $dict, "$l: $label");
                    if ($hint !== '') {
                        $this->assertArrayHasKey($hint, $dict, "$l: $hint");
                    }
                }
            }
        }
    }

    /** Oprava: typ s pomlčkou (domovni-rad) vracel 404 – trasa povolovala jen písmena. */
    public function testRouteAllowsEveryType(): void
    {
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_zadosti.php');
        preg_match("~'/zadosti/nova/(\\([^)]*\\))'~", $r, $m);
        $this->assertNotEmpty($m);
        foreach (array_keys(ZADOST_TYPES) as $t) {
            $this->assertMatchesRegularExpression('~^' . $m[1] . '$~', $t, $t);
        }
    }
}
