<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Vlastník může v Mém účtu pozvat i nájemníka (účet druhu nájemník u své jednotky); nájemník zve jen nájemníka. */
final class OwnerInvitesTenantTest extends TestCase
{
    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $v = (string) file_get_contents($root . '/app/views/account.php');
        $this->assertStringContainsString('name="kind" value="tenant"', $v);
        $this->assertStringContainsString("<?php if (\$u['kind'] === 'owner'): ?>", $v, 'volba jen u vlastníka');
        $r = (string) file_get_contents($root . '/app/routes_member.php');
        $this->assertStringContainsString("\$newKind = \$u['kind'] === 'tenant' || post('kind') === 'tenant' ? 'tenant'", $r);
        $this->assertStringContainsString("' jako nájemníka bytu.'", $r);
    }
}
