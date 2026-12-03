<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Na telefonu je hledání vidět hned v horní liště (lupa vedle Menu), v otevřeném menu i s popiskem. */
final class MobileSearchTest extends TestCase
{
    public function testQuickSearchInHeader(): void
    {
        $root = dirname(__DIR__, 2);
        $layout = (string) file_get_contents($root . '/app/views/layout.php');
        $this->assertMatchesRegularExpression('~<a class="search-quick" href="<\?= url\(\'/hledat\'\) \?>" aria-label="Hledat na webu"~', $layout);
        $this->assertLessThan(strpos($layout, 'class="nav-toggle"'), strpos($layout, 'class="search-quick"'), 'lupa před tlačítkem Menu');
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('.js .search-quick { display: inline-flex;', $css);
        $this->assertStringNotContainsString('@media (max-width: 560px), (min-width: 1101px) and (max-width: 1300px) { .search-link span { display: none; } }', $css, 'v menu telefonu s popiskem');
    }
}
