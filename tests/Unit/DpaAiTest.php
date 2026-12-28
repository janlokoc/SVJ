<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Smlouva o zpracování a stránka Ochrana osobních údajů pokrývají AI funkce (12/2026: překlad, čtení dokumentů,
 * asistent s daty domu) a nové kategorie údajů; uložená stará výchozí znění se zobrazí v aktuálním.
 */
final class DpaAiTest extends TestCase
{
    public function testDpaCoversAiAndNewData(): void
    {
        foreach (['text nahraného dokumentu', 'k překladu do jazykových verzí', 'údaje jiných jednotek se asistentovi nepředávají', 'nepoužívá k trénování',
            'vypnout AI celou i jednotlivé funkce', 'datum narození', 'pracovníci dodavatelů', 'samostatných správců'] as $phrase) {
            $this->assertStringContainsString($phrase, PLATFORM_DPA);
        }
        $old = pset('dpa');
        pq("INSERT INTO platform_settings (key, value) VALUES ('dpa', 'x') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        try {
            pset('__reset');
            $this->assertSame('x', pset('dpa'), 'upravené znění zůstává');
            $this->assertContains('3b96962c08305e373a0a3c5126857fdd', PLATFORM_DPA_OLD, 'staré výchozí znění se nahradí aktuálním');
        } finally {
            pset_save('dpa', $old);
            pset('__reset');
        }
    }

    public function testPrivacyMentionsAiAndUpgradesStaleCopy(): void
    {
        $this->assertStringContainsString('překlad aktualit', PRIVACY_DEFAULT);
        $this->assertStringContainsString('nikdy údaje jiných jednotek', PRIVACY_DEFAULT);
        $old = setting('privacy_text');
        q("INSERT INTO settings (`key`, value) VALUES ('privacy_text', 'Vlastní text výboru') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        $this->assertSame('Vlastní text výboru', privacy_text(), 'vlastní text výboru zůstává');
        q("DELETE FROM settings WHERE `key` = 'privacy_text'");
        if ($old !== '') {
            q("INSERT INTO settings (`key`, value) VALUES ('privacy_text', ?)", [$old]);
        }
        setting('__reset');
        $this->assertSame(['276690ad4ce6d9e01f8a965e33a7d432', 'feaa6891e3f77807f4e8f1639369d688'], PRIVACY_OLD);
    }
}
