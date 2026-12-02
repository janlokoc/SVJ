<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Tabulky se záhlavím: hledání, filtr podle sloupců a řazení (české datum a čísla); hromadný výběr jen viditelných řádků. */
final class TableToolsTest extends TestCase
{
    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $this->assertStringContainsString("document.querySelectorAll('table.table').forEach((table, ti)", $js);
        $this->assertStringContainsString("if (rows.length < 6) return;", $js, 'malé tabulky bez nástrojů');
        $this->assertStringContainsString("const d = s.match(/^(\\d{1,2})\\.\\s*(\\d{1,2})\\.\\s*(\\d{4})/);", $js, 'české datum se řadí jako datum');
        $this->assertStringContainsString(".filter((b) => !b.closest('tr[hidden]'))", $js, 'vybrat vše jen viditelné řádky');
        $this->assertStringContainsString('if (c.values.filter((v) => chipTexts.has(v)).length >= 2) return;', $js, 'bez druhého filtru u sloupce, který filtrují odkazy nahoře');
        $this->assertStringContainsString('if (!ta !== !tb) return ta ? -1 : 1;', $js, 'prázdné hodnoty vždy na konec');
        $this->assertStringContainsString("table.matches('.price-table, .limits-table, .print-table')", $js, 'ceníkové a tiskové tabulky bez hledání');
        $this->assertStringContainsString("document.documentElement.dataset.site === 'sluzba'", $js, 'na webu služby (ceník, landing) bez nástrojů');
        $this->assertStringContainsString('data-site="sluzba"', (string) file_get_contents($root . '/app/views/platform/site_layout.php'));
        $this->assertStringContainsString('th[aria-sort=ascending] .th-arrow::after', (string) file_get_contents($root . '/assets/style.css'));
    }
}
