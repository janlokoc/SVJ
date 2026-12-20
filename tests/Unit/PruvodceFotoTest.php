<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Každý článek průvodce má fotku (assets/pruvodce/{slug}.jpg) s popisem pro čtečky obrazovky, fotky nejsou duplicitní
 * a jsou přiměřeně malé. Pravidlo provozovatele: fotky jen u všech článků, žádný článek bez fotky.
 */
final class PruvodceFotoTest extends TestCase
{
    public function testKazdyClanekMaFotku(): void
    {
        $chybi = [];
        foreach (array_keys(PRUVODCE) as $slug) {
            if (pruvodce_foto($slug) === null) {
                $chybi[] = $slug;
            }
        }
        $this->assertSame([], $chybi, 'Články bez fotky v PRUVODCE_FOTO');
        $this->assertSame(count(PRUVODCE), count(PRUVODCE_FOTO), 'Mapa fotek neodpovídá počtu článků');
    }

    public function testSouboryExistujiAJsouPrimerene(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (PRUVODCE_FOTO as $slug => $alt) {
            $soubor = $root . '/assets/pruvodce/' . $slug . '.jpg';
            $this->assertFileExists($soubor, "Chybí fotka $slug");
            $this->assertLessThan(300 * 1024, filesize($soubor), "Fotka $slug je větší než 300 kB");
            $this->assertNotSame('', trim($alt), "Chybí popis fotky $slug");
        }
    }

    public function testFotkyNejsouDuplicitni(): void
    {
        $root = dirname(__DIR__, 2);
        $hashe = [];
        foreach (array_keys(PRUVODCE_FOTO) as $slug) {
            $hashe[$slug] = md5_file($root . '/assets/pruvodce/' . $slug . '.jpg');
        }
        $this->assertSame(count($hashe), count(array_unique($hashe)), 'Dvě stejné fotky u různých článků');
    }
}
