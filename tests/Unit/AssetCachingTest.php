<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Rychlost: soubory vzhledu s verzí v adrese se ukládají na rok, textové se komprimují (app.js chodil bez komprese, 30 s). */
final class AssetCachingTest extends TestCase
{
    public function testHtaccessCachesVersionedAssetsAndCompresses(): void
    {
        $h = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertStringContainsString('RewriteCond %{QUERY_STRING} (^|&)v=[0-9]+', $h);
        $this->assertStringContainsString('RewriteRule ^assets/ - [L,E=SVJ_VERSIONED:1]', $h);
        $this->assertStringContainsString('Header set Cache-Control "public, max-age=31536000, immutable" env=SVJ_VERSIONED', $h);
        $this->assertStringContainsString('AddOutputFilterByType DEFLATE text/css application/javascript', $h);
        $this->assertLessThan(strpos($h, 'RewriteRule ^ index.php [L]'), strpos($h, 'E=SVJ_VERSIONED'), 'před předáním do index.php');
    }

    public function testAssetUrlsCarryVersion(): void
    {
        $this->assertMatchesRegularExpression('~style\.css\?v=\d+$~', asset('style.css'));
        $this->assertMatchesRegularExpression('~app\.js\?v=\d+$~', asset('app.js'));
    }
}
