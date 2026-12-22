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
                $this->assertStringContainsString('záloha', $it['why'], $day . ': místo srážkové daně záloha');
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

    /** Návrh #52: fakta ověřená ve Sbírce a u MPSV (sdělení 184/2026 a 186/2026 Sb., § 6 odst. 4 ZDP od 1. 1. 2027, JMHZ 2027). */
    public function testGuideStatesOnlyVerifiedFacts(): void
    {
        $body = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/odmeny-vyboru-a-jmhz.php');
        foreach (['Co se mění od ledna 2027', '5 000 Kč', 'č. 186/2026 Sb.', '12 500 Kč', 'č. 184/2026 Sb.', 'od 1. do 20. února 2027',
            'záloh', '§ 6 odst. 4', 'prohlášení k dani', '28', '15', 'vykazované období'] as $needle) {
            $this->assertStringContainsString($needle, $body, $needle);
        }
        $this->assertStringNotContainsString('ověřit nepodařilo', $body, 'změny jsou už ověřené v primárních zdrojích');
        $this->assertStringNotContainsString('15 %', $body, 'sazba zálohy ověřená není – web ji neuvádí');
        $this->assertStringNotContainsString('minimální mzd', $body, 'minimální mzda 2027 ověřená není');
        $this->assertSame('2026-12-22', PRUVODCE['odmeny-vyboru-a-jmhz'][2], 'datum ověření');
        foreach (['sdeleni184', 'sdeleni186', 'dane2027', 'jmhz2027'] as $src) {
            $this->assertContains(PRUVODCE_SRC[$src], PRUVODCE['odmeny-vyboru-a-jmhz'][3], $src);
        }
    }
}
