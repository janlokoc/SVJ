<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/app/ext/pruvodce_lib.php';

/** Chyby, které se do článků Průvodce dostaly: malé „vy“, předložky bez vokalizace a zdvojená slova. */
final class PruvodceCestinaTest extends TestCase
{
    public static function clanky(): array
    {
        return array_combine(array_keys(PRUVODCE), array_map(fn($s) => [$s], array_keys(PRUVODCE)));
    }

    #[DataProvider('clanky')]
    public function testArticleHasNoKnownLanguageMistakes(string $slug): void
    {
        $zdroj = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/' . $slug . '.php');
        $text = PRUVODCE[$slug][0] . "\n" . PRUVODCE[$slug][1] . "\n" . strip_tags((string) preg_replace('/<\?.*?\?>/s', '', $zdroj));
        foreach ([
            'oslovení malým písmenem' => '/(?<!\pL)(vy|vás|vám|vámi|váš|vaše|vaší|vašeho|vašemu|vašem|vašich|vaši)(?!\pL)/u',
            'předložka bez e' => '/(?<!\pL)(k zp|s lh|k [kg]|v [vf]|s s|z z)\pL+/u',
            'zdvojené slovo' => '/(?<![\pL])(\pL{3,}) \1(?!\pL)/u',
        ] as $co => $vzor) {
            $this->assertSame(0, preg_match($vzor, $text, $m), "$slug: $co: " . ($m[0] ?? ''));
        }
    }
}
