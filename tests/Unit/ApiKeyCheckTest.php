<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Oprava: GET /api/v1 (ověření klíče) vyžadoval units:read – klíč jen pro zápis kontaktů a termínů neprošel ani ověřením. */
final class ApiKeyCheckTest extends TestCase
{
    public function testKeyCheckNeedsNoScope(): void
    {
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_api.php');
        $this->assertMatchesRegularExpression("~\\\$route\\('GET', '/api/v1', function \\(\\) use \\(\\\$apiAuth, \\\$apiDone\\) \\{\\s+\\\$k = \\\$apiAuth\\(''\\);~", $r);
        $this->assertStringContainsString("if (\$scope !== '' && !api_can(\$k, \$scope))", $r, 'prázdný rozsah = jen ověření klíče');
        // Ostatní adresy dál vyžadují svá oprávnění.
        $this->assertStringContainsString("\$apiAuth('contacts:write')", $r);
    }
}
