<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Administrace je jen česky: přepínač jazyka v její patičce to řekne (jinak zvýrazní jazyk a web zůstane česky – vypadá to jako chyba). */
final class AdminLangNoteTest extends TestCase
{
    public function testNoteOnlyOutsideTranslatablePages(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString('<?php if (!page_translatable()): ?> <small class="lang-note">Administrace je jen česky – jazyk platí pro web obyvatel.</small>', $s);
        $GLOBALS['PATH'] = '/admin/zpravy';
        $this->assertFalse(page_translatable());
        $GLOBALS['PATH'] = '/aktuality';
        $this->assertTrue(page_translatable());
    }
}
