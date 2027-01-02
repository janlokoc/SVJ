<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Standard vzhledu (docs/standard-vzhledu.md, rozhodnutí provozovatele 2. 1. 2027). Starší styly se sjednocují postupně,
 * proto test hlídá strop: počet různých hodnot smí jen klesat. Po sjednocení strop snižte, nikdy ho nezvyšujte.
 */
final class StandardVzhleduTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const MAX = ['font-size' => 151, 'border-radius' => 53, 'gap' => 128];
    private const MAX_SHORT_EMPTY = 132;

    private static function css(): string
    {
        $css = implode("\n", array_map('file_get_contents', glob(self::ROOT . '/assets/*.css')));
        return (string) preg_replace('~/\*.*?\*/~s', '', $css);
    }

    public function testNoNewFontSizesCornersOrGaps(): void
    {
        foreach (self::MAX as $prop => $max) {
            preg_match_all('~(?<![\w-])' . $prop . '\s*:\s*([^;}]+)~', self::css(), $m);
            $n = count(array_unique(array_map('trim', $m[1])));
            $this->assertLessThanOrEqual($max, $n, "Přibyla nová hodnota $prop. Použijte některou ze standardu (docs/standard-vzhledu.md).");
        }
    }

    public function testEmptyStateUsesOnlyStandardSizes(): void
    {
        preg_match_all('~\.empty-[^{}]*\{([^}]*)\}~', self::css(), $m);
        $css = implode(';', $m[1]);
        preg_match_all('~font-size\s*:\s*([^;]+)~', $css, $sizes);
        $this->assertNotSame([], $sizes[1]);
        $this->assertSame([], array_values(array_diff(array_map('trim', $sizes[1]), ['.9rem', '1.0625rem', '1.5rem'])));
    }

    /** Nový prázdný seznam patří do empty_state(); krátká věta je jen pro filtr bez výsledku a části stránek. */
    public function testNoNewBareEmptySentences(): void
    {
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/app', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $n += $f->getExtension() === 'php' ? substr_count((string) file_get_contents($f->getPathname()), 'class="empty"') : 0;
        }
        $this->assertLessThanOrEqual(self::MAX_SHORT_EMPTY, $n, 'Prázdný seznam má používat empty_state() (docs/standard-vzhledu.md).');
    }

    public function testRulesAreWrittenDown(): void
    {
        $this->assertStringContainsString('## Standard vzhledu', (string) file_get_contents(self::ROOT . '/CLAUDE.md'));
        $this->assertFileExists(self::ROOT . '/docs/standard-vzhledu.md');
    }
}
