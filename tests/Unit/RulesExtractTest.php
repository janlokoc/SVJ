<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Výtah pravidel hlasování ze stanov: celé věty i přes konce řádků z PDF, rozdělená slova, per rollam i jako „písemné hlasování“. */
final class RulesExtractTest extends TestCase
{
    public function testWholeSentencesAcrossPdfLines(): void
    {
        $t = aictx_rules_extract("Čl. VI\nShromáždění\n(1) Shromáždění se může nadpoloviční většinou hlasů\npřítomných usnést i o věcech, které nebyly na pořadu.\n"
            . "Čl. X\nVýbor je schopen usnášení, je-li\npřítomna nadpoloviční většina jeho členů. K přijetí usnesení je zapotřebí nadpoloviční většino-\nu hlasů přítomných.\n"
            . "Čl. XI\nRozhodnutí lze přijmout i písemným hlasováním mimo zasedání.\n");
        $this->assertStringContainsString('- Čl. VI: (1) Shromáždění se může nadpoloviční většinou hlasů přítomných usnést i o věcech, které nebyly na pořadu.', $t);
        $this->assertStringContainsString('- Čl. X: Výbor je schopen usnášení, je-li přítomna nadpoloviční většina jeho členů.', $t);
        $this->assertStringContainsString('nadpoloviční většinou hlasů přítomných.', $t, 'rozdělené slovo spojené');
        $this->assertStringContainsString('písemným hlasováním mimo zasedání', $t);
        $this->assertSame('2', AICTX_EXTRACT_V);
    }

    public function testOldAutoExtractIsRecomputed(): void
    {
        aictx_setting_save('ai_rules', json_encode(['text' => 'Čl. VI: Shromáždění se může nadpoloviční většinou hlasů', 'manual' => false, 'doc' => null, 'title' => '', 'hash' => '', 'at' => '2026-11-01 10:00']));
        $r = aictx_rules();
        $this->assertStringNotContainsString('nadpoloviční většinou hlasů', $r['text'], 'starý útržkovitý výtah se přepočítá');
        $this->assertSame(AICTX_EXTRACT_V, json_decode(setting('ai_rules'), true)['xv']);
    }
}
