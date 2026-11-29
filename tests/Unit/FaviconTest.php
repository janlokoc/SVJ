<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Ikona pro vyhledávače: /favicon.ico a PNG 96 px na stálé adrese (bez ?v=), SVG pro prohlížeče. */
final class FaviconTest extends TestCase
{
    public function testLinksAndFiles(): void
    {
        $h = favicon_links();
        $this->assertMatchesRegularExpression('~href="[^"]*/favicon\.ico" sizes="48x48"~', $h);
        $this->assertMatchesRegularExpression('~href="[^"?]*/assets/favicon-96\.png" type="image/png" sizes="96x96"~', $h, 'PNG bez ?v=');
        $this->assertStringContainsString('favicon.svg', $h);
        $root = dirname(__DIR__, 2);
        $this->assertSame([96, 96], array_slice(getimagesize($root . '/assets/favicon-96.png'), 0, 2));
        $this->assertSame("\0\0\1\0", substr((string) file_get_contents($root . '/assets/favicon.ico'), 0, 4), 'soubor ICO');
        foreach (['app/views/layout.php', 'app/views/platform/layout.php', 'app/views/platform/site_layout.php'] as $f) {
            $this->assertStringContainsString('favicon_links()', (string) file_get_contents($root . '/' . $f), $f);
        }
        $this->assertStringContainsString("'/favicon.ico'", (string) file_get_contents($root . '/app/platform_site.php'));
        $this->assertMatchesRegularExpression("~PATH === '/favicon.ico'\) \{\s*favicon_send\(\);~", (string) file_get_contents($root . '/index.php'), 'web domu: soubor, ne přesměrování na SVG');
    }
}
