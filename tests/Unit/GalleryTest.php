<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #28: fotogalerie – alba, zmenšení fotek, viditelnost (veřejné / jen přihlášení), mazání. */
final class GalleryTest extends TestCase
{
    public function testAlbumPhotoVisibilityAndDelete(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('bez GD');
        }
        $id = gallery_album_save(['title' => 'Brigáda test', 'visibility' => 'residents', 'album_date' => '2031-04-01']);
        $tmp = tempnam(sys_get_temp_dir(), 'gal');
        $img = imagecreatetruecolor(800, 600);
        imagejpeg($img, $tmp);
        try {
            $this->assertNull(gallery_photo_add($id, $tmp));
            $p = one('SELECT * FROM gallery_photos WHERE album_id = ?', [$id]);
            $this->assertFileExists(gallery_dir() . '/' . $p['file'] . '.jpg');
            $this->assertFileExists(gallery_dir() . '/' . $p['file'] . '-t.jpg');
            $this->assertFalse(gallery_can_see(['visibility' => 'residents']) && !user() && !is_admin(), 'jen pro přihlášené');
            $this->assertTrue(gallery_can_see(['visibility' => 'public']));
            $this->assertNotNull(gallery_photo_add($id, __FILE__), 'jiný soubor než fotka ne');
            gallery_album_delete($id);
            $this->assertFileDoesNotExist(gallery_dir() . '/' . $p['file'] . '.jpg');
            $this->assertNull(one('SELECT * FROM gallery_albums WHERE id = ?', [$id]));
        } finally {
            @unlink($tmp);
        }
    }

    public function testRoutesGuarded(): void
    {
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_galerie.php');
        $this->assertSame(4, substr_count($r, 'require_admin();'));
        $this->assertSame(2, substr_count($r, 'gallery_can_see('), 'album i soubor fotky hlídají viditelnost');
    }
}
