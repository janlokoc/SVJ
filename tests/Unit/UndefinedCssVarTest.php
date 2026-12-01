<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Oprava: dlaždice v konzoli (Obchod) a reference měly pozadí var(--card, #fff) – proměnná --card neexistuje, takže
 * v tmavém vzhledu byl světlý text na bílé. Každá použitá proměnná musí být definovaná.
 */
final class UndefinedCssVarTest extends TestCase
{
    public function testUsedVariablesAreDefined(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/style.css');
        preg_match_all('~var\((--[a-z0-9-]+)\)~', $css, $used);   // bez náhradní hodnoty
        preg_match_all('~(--[a-z0-9-]+)\s*:~', $css, $defined);
        $this->assertSame([], array_values(array_diff(array_unique($used[1]), array_unique($defined[1]))), 'nedefinované proměnné bez náhradní hodnoty');
        $this->assertStringNotContainsString('var(--card', $css);
    }
}
