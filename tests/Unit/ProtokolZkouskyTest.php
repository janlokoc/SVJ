<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Veřejný protokol o zkoušce zabezpečení: říká, kdo ji provedl a co nepokryla, nic nepřehání a útočníkovi nepomáhá. */
final class ProtokolZkouskyTest extends TestCase
{
    private function html(): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/moda/protokol.php';
        return (string) ob_get_clean();
    }

    public function testSaysWhoTestedAndWhatIsMissing(): void
    {
        $text = strip_tags($this->html());
        $this->assertStringContainsString('AI nástroj ChatGPT', $text);
        $this->assertStringContainsString('Zkouška není úplný penetrační test provozu, audit ani certifikace', $text);
        $this->assertStringContainsString('Co zkouška nepokryla', $text);
        $this->assertDoesNotMatchRegularExpression('/nezávisl|třetí stran|certifikovan|zaručuj|garantuj/ui', $text);
    }

    public function testGivesNoAddressesToAttackers(): void
    {
        $this->assertDoesNotMatchRegularExpression('~/(admin|soubor|hlasovani|zpravy|platby)\b|svj_session|demo\.~', $this->html());
    }

    public function testIsLinkedAndInSitemap(): void
    {
        $this->assertArrayHasKey('/bezpecnost/protokol', PLATFORM_SEO_PAGES);
        $this->assertContains('/bezpecnost/protokol', SESSION_FREE_PAGES);
        $this->assertStringContainsString("url('/bezpecnost/protokol')", (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/moda/security.php'));
    }
}
