<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Patička webu služby: vstup pro partnery (správcovské firmy) vedle Správy platformy. */
final class SiteFooterTest extends TestCase
{
    public function testFooterHasPartnerLogin(): void
    {
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/site_layout.php');
        $this->assertStringContainsString("url('/partner/prihlaseni') ?>\">Vstup pro partnery</a>", $v);
        $this->assertLessThan(strpos($v, 'Pro provozovatele'), strpos($v, 'Vstup pro partnery'));
    }
}
