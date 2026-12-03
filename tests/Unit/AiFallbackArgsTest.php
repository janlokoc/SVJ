<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Automatický náhradní model se žádá jen u modelů, které ho podporují – Haiku 5.5 ho nemá (zvolený v konzoli nesmí AI rozbít). */
final class AiFallbackArgsTest extends TestCase
{
    public function testOnlySupportedModelsGetFallback(): void
    {
        foreach (['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2'] as $m) {
            $this->assertSame(['fallbacks' => 'default', 'betas' => ['server-side-fallback-2026-07-01']], ai_fallback_args($m), $m);
        }
        foreach (['claude-haiku-5-5', 'claude-haiku-4-5', 'claude-sonnet-5', 'claude-sonnet-4-6', 'claude-opus-4-8'] as $m) {
            $this->assertSame([], ai_fallback_args($m), $m);
        }
    }

    public function testEveryCallUsesHelper(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['/app/ai_lib.php', '/app/assistant_lib.php', '/app/ext/aif_lib.php'] as $f) {
            $src = (string) file_get_contents($root . $f);
            $this->assertStringNotContainsString("fallbacks: 'default'", $src, $f);
            $this->assertStringContainsString("create(...ai_fallback_args(\$cfg['model'])", $src, $f);
        }
    }
}
