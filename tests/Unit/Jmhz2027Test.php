<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #48: JMHZ od ledna 2027. Ověřeno jen to, co potvrzuje ČSSZ (rozhodný příjem 2027: 5 000 Kč, u DPP 12 500 Kč –
 * přehled ČSSZ z 9. 12. 2026). Změny rozsahu hlášených údajů jsou zatím jen v odborném tisku – web je jako fakt neuvádí.
 */
final class Jmhz2027Test extends TestCase
{
    public function testReminderAroundTheChangeMentionsIt(): void
    {
        $was = setting('ap_jmhz', '0');
        q("DELETE FROM settings WHERE `key` = 'ap_jmhz'");
        q("INSERT INTO settings (`key`, value) VALUES ('ap_jmhz', '1')");
        setting('__reset');
        try {
            // Hlášení za prosinec 2026 (podává se v lednu) a za leden 2027 (v únoru) upozorní na změny.
            foreach (['2027-01-10' => 'prosinec 2026', '2027-02-05' => 'leden 2027'] as $day => $label) {
                $it = ap_src_jmhz($day)[0];
                $this->assertStringContainsString($label, $it['title']);
                $this->assertStringContainsString('5 000 Kč', $it['why'], $day);
                $this->assertStringContainsString('účetní', $it['why'], $day);
                $this->assertStringContainsString('průvodci', $it['why'], $day);
            }
            // Jindy připomínka zůstává krátká.
            foreach (['2026-12-10', '2027-03-05'] as $day) {
                $this->assertStringNotContainsString('5 000 Kč', ap_src_jmhz($day)[0]['why'], $day);
            }
        } finally {
            q("DELETE FROM settings WHERE `key` = 'ap_jmhz'");
            q("INSERT INTO settings (`key`, value) VALUES ('ap_jmhz', ?)", [$was]);
            setting('__reset');
        }
    }

    public function testGuideStatesOnlyVerifiedFacts(): void
    {
        $body = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/odmeny-vyboru-a-jmhz.php');
        $this->assertStringContainsString('Co se mění od ledna 2027', $body);
        $this->assertStringContainsString('5 000 Kč', $body);
        $this->assertStringContainsString('12 500 Kč', $body);
        $this->assertStringContainsString('od 1. do 20. února 2027', $body);
        $this->assertStringContainsString('ověřit nepodařilo', $body, 'neověřené změny údajů jsou výslovně označené');
        $this->assertStringNotContainsString('15 údajů', $body, 'neověřená čísla z tisku web neuvádí jako fakt');
        $this->assertSame('2026-12-17', PRUVODCE['odmeny-vyboru-a-jmhz'][2], 'datum ověření');
        $this->assertContains(PRUVODCE_SRC['cssz2027'], PRUVODCE['odmeny-vyboru-a-jmhz'][3]);
    }
}
