<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Koláž funkcí na úvodu: každá dlaždice i štítek vede na existující popis nebo článek. */
final class UvodKolazTest extends TestCase
{
    public function testMoreLinksLeadToExistingPages(): void
    {
        $n = 0;
        foreach (catalog_flat(true) as $it) {
            if (!isset($it['more'])) {
                continue;
            }
            $n++;
            $this->assertNotNull(catalog_more($it), $it['key'] . ': článek ' . $it['more'] . ' v Průvodci není');
            if (str_starts_with($it['more'], '/funkce/')) {
                $this->assertArrayHasKey(substr($it['more'], 8), SERVICE_AREAS);
            } elseif (!str_starts_with($it['more'], '/pruvodce/')) {
                $this->assertArrayHasKey($it['more'], PLATFORM_SEO_PAGES, $it['key']);
            }
        }
        $this->assertGreaterThan(15, $n);
        $this->assertNull(catalog_more(['key' => 'x']));
        $this->assertNull(catalog_more(['key' => 'x', 'more' => '/pruvodce/neexistuje']));
    }

    public function testCollageTilesAreLinks(): void
    {
        $k = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/_kolaz.php');
        $this->assertStringContainsString('class="uk-big" href="<?= $kOpen($kKey) ?>"', $k);
        $this->assertStringContainsString('<?= $kCls ?>" href="<?= $kOpen($kKey) ?>"', $k);
        $this->assertStringContainsString('<li><a href="<?= $kLink($kKey) ?>">', $k);
        foreach (['features.php', '../ext/oblasti/area.php'] as $f) {
            $this->assertStringContainsString('id="funkce-<?= e($it[\'key\']) ?>"', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/' . $f));
        }
    }
}
