<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #4: předání agendy novému výboru – kontrolní seznam (ukládá se) a protokol z dat webu. */
final class HandoverTest extends TestCase
{
    public function testStepsAndProtocol(): void
    {
        $old = handover_done();
        try {
            handover_set(['zapis', 'banka', 'neexistuje']);
            $this->assertSame(['zapis', 'banka'], handover_done());
            $f = handover_facts();
            $this->assertNotEmpty($f['admins']);
            $this->assertIsInt($f['tasks']);
            $done = handover_done();
            $print = true;
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/predani/page.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('Předávací protokol', $html);
            $this->assertStringContainsString('hotovo', $html);
            $this->assertStringContainsString(e($f['admins'][0]['name']), $html);
        } finally {
            handover_set($old);
        }
        $this->assertSame(2, substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_predani.php'), 'require_admin();'));
    }
}
