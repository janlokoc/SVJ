<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Administrace je jen česky: přepínač jazyka se v ní vůbec nenabízí (zvýraznil by jazyk a web by zůstal česky). */
final class AdminLangNoteTest extends TestCase
{
    public function testNoteOnlyOutsideTranslatablePages(): void
    {
        $s = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/layout.php');
        $this->assertStringContainsString("<?php if (plan_has('jazyky') && page_translatable()): ?><span class=\"lang-switch\"", $s, 'v administraci se jazyky nenabízejí');
        $this->assertStringNotContainsString('Administrace je jen česky', $s);
        $GLOBALS['PATH'] = '/admin/zpravy';
        $this->assertFalse(page_translatable());
        $GLOBALS['PATH'] = '/aktuality';
        $this->assertTrue(page_translatable());
    }
}
