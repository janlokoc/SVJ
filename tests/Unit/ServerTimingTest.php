<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Měření fází požadavku (Server-Timing) jen na zkušebním prostředí – podklad pro zrychlení webů domů. */
final class ServerTimingTest extends TestCase
{
    public function testTimingOnlyOnStaging(): void
    {
        $idx = (string) file_get_contents(dirname(__DIR__, 2) . '/index.php');
        $this->assertMatchesRegularExpression('~if \(is_staging\(\)\) \{\s+header_register_callback~', $idx);
        foreach (['lib', 'boot', 'db', 'session', 'setup', 'routes', 'send'] as $m) {
            $this->assertStringContainsString("\$tmark('$m')", $idx, $m);
        }
    }
}
