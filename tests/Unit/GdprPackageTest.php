<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #10: GDPR balíček – záznamy o činnostech zpracování z používaných částí webu, informace pro obyvatele, kamery. */
final class GdprPackageTest extends TestCase
{
    public function testActivitiesAndPage(): void
    {
        $acts = gdpr_activities();
        $titles = array_column($acts, 0);
        $this->assertContains('Evidence vlastníků a členů', $titles);
        $this->assertContains('Účty na webu domu', $titles);
        foreach ($acts as $a) {
            $this->assertCount(7, $a);
            foreach ($a as $cell) {
                $this->assertNotSame('', $cell);
            }
        }
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/gdpr/package.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('čl. 30', $html);
        $this->assertStringContainsString('Vzor.', $html, 'jasně označený vzor');
        $this->assertStringContainsString('balanční test', $html);
        $this->assertStringContainsString("url('/admin/data-domu/gdpr')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/moda/data.php'));
    }
}
