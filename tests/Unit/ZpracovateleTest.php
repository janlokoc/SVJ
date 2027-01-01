<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Veřejný seznam zpracovatelů a povinné náležitosti smlouvy podle čl. 28 odst. 3 GDPR (app/ext/zpracovatele_lib.php, PLATFORM_DPA). */
final class ZpracovateleTest extends TestCase
{
    protected function tearDown(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key = 'sms_provider'");
        pset('__reset');
        parent::tearDown();
    }
    public function testListShowsOnlyThoseInUse(): void
    {
        $text = zpracovatele_text();
        foreach (zpracovatele() as $z) {
            $this->assertCount(5, $z);
            $this->assertNotContains('', $z);
        }
        $this->assertStringContainsString('Anthropic Ireland, Limited', $text);
        $this->assertStringNotContainsString('Cloudflare', $text, 'dokud změna neplatí');
        $this->assertStringNotContainsString('odesílání SMS', $text, 'bez brány');
        pset_save('dpaz_r2_from', date('Y-m-d'));
        pset_save('dpaz_r2_agreed', (string) json_encode([TENANT => date('Y-m-d')]));
        pset_save('sms_provider', 'gosms');
        $this->assertStringContainsString('Cloudflare, Inc.', zpracovatele_text());
        $this->assertStringContainsString('GoSMS', zpracovatele_text());
        $this->assertSame([], array_diff(['gosms', 'bulkgate'], array_keys(ZPRACOVATELE_SMS)), 'každá brána z konzole má údaje');
    }
    public function testContractHasWhatArticle28Asks(): void
    {
        foreach (['Povaha zpracování', 'Účel:', 'Subjekty údajů', 'Kategorie údajů', 'Doba:', 'doložených pokynů', 'neprodleně ho na to upozorní', 'mlčenlivostí', '48 hodin', 'umožní audit',
            'posouzení vlivu', '/zpracovatele', 'dává správce pokyn i k tomuto předání', 'čl. 82 GDPR', 'nájemci družstevních bytů'] as $x) {
            $this->assertStringContainsString($x, PLATFORM_DPA);
        }
        $this->assertStringContainsString(TENANT_DELETE_WAIT_DAYS . ' dní po jeho žádosti', PLATFORM_DPA, 'smlouva říká totéž, co dělá zrušení webu');
        $this->assertStringContainsString('nejpozději ' . KOPIE_KEEP_DAYS . ' dní po výmazu', PLATFORM_DPA);
        $this->assertStringNotContainsString('nebo jiným nástrojem', PLATFORM_DPA);
        $this->assertArrayHasKey('/zpracovatele', PLATFORM_SEO_PAGES);
    }
}
