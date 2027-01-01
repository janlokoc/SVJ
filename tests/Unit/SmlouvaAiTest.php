<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/** Změna smlouvy o zpracování kvůli AI v účetním deníku: oznámení domům, 30 dní lhůta, znění před a po, zapnutí AI (app/ext/smlouva_ai_lib.php). */
final class SmlouvaAiTest extends TestCase
{
    private string $created = '';

    protected function setUp(): void
    {
        if (in_array($this->name(), ['testHouseMayAgreeAtOnce', 'testNoOfferWhenHouseTurnedAiReadingOff'], true)) {
            self::writeConfig(['ai' => ['api_key' => 'zkouska']]);   // samostatný proces: klíč musí být dřív, než web načte nastavení
        }
        parent::setUp();
        $this->created = (string) tenant_row(TENANT)['created_at'];
        $this->clean();
        $this->createdAt('2026-01-01 10:00:00');
    }
    protected function tearDown(): void
    {
        $this->clean();
        $this->createdAt($this->created);
        parent::tearDown();
    }
    private function clean(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key = 'dpa'");
        pset('__reset');
    }
    private function createdAt(string $at): void
    {
        pq('UPDATE tenants SET created_at = ? WHERE slug = ?', [$at, TENANT]);
        tenant_row('__reset');
    }
    private function in(int $days): string
    {
        return date('Y-m-d', strtotime(($days < 0 ? '' : '+') . $days . ' days'));
    }

    public function testNothingChangesBeforeAnnouncement(): void
    {
        $this->assertFalse(dpaz_active());
        $this->assertFalse(ucd_ai_on());
        $this->assertSame(PLATFORM_DPA, dpaz_contract(PLATFORM_DPA));
        $this->assertSame(PRIVACY_DEFAULT, dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertFalse(operator_todo()['smlouva-ai']['ready']);
        $this->assertContains(TENANT, dpaz_waiting());
    }
    public function testAnnouncementStartsThirtyDays(): void
    {
        [$n, $left] = dpaz_announce();
        $this->assertGreaterThan(0, $n);
        $this->assertSame($this->in(30), dpaz_from());
        $m = array_values(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'Změna smlouvy')));
        $this->assertNotEmpty($m);
        $this->assertSame($this->in(0), dpaz_sent()[TENANT]);
        $this->assertFalse(dpaz_active(), 'před účinností AI neběží');
        $this->assertSame(2, substr_count(dpaz_contract(PLATFORM_DPA), 'Změna od ' . cz_date($this->in(30))), 'AI i zálohy');
        $this->assertSame([$this->in(30), $this->in(0)], [dpaz_from('r2'), dpaz_sent('r2')[TENANT]]);
        $mine = array_filter($m, fn($x) => str_contains(quoted_printable_decode($x['body']) . base64_decode($x['body']), 'Cloudflare'));
        $this->assertCount(count($m), $mine, 'jeden e-mail s oběma změnami');
        $this->assertSame($left === 0, operator_todo()['smlouva-ai']['ready']);
        $count = count($this->mails());
        $this->assertSame(0, dpaz_announce()[0], 'podruhé už stejný dům nic nedostane');
        $this->assertCount($count, $this->mails());
        $this->assertStringContainsString('Číst nahrané dokumenty', dpaz_mail_text($this->in(30), ['ai', 'r2']));
    }
    public function testAfterThirtyDaysTheContractAndAiFollow(): void
    {
        pset_save('dpaz_from', $this->in(0));
        pset_save('dpaz_sent', (string) json_encode([TENANT => $this->in(-30)]));
        $this->assertTrue(dpaz_active());
        $c = dpaz_contract(PLATFORM_DPA);
        $this->assertStringContainsString('navrhnout údaje, ' . DPAZ_TEXT . ', text aktuality', $c);
        $this->assertStringNotContainsString('Změna od', $c);
        $this->assertSame($c, dpaz_contract($c), 'nedoplní se dvakrát');
        $this->assertStringContainsString(DPAZ_TEXT, dpaz_contract('Vlastní smlouva.'));
        $this->assertStringContainsString('textu odchozích plateb domu', dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertSame('Vlastní text výboru', dpaz_privacy('Vlastní text výboru'));
    }
    public function testHouseWithoutNoticeHasNoAi(): void
    {
        pset_save('dpaz_from', $this->in(-5));
        $this->assertFalse(dpaz_active(), 'oznámení nedostal');
        $this->assertSame(PLATFORM_DPA, dpaz_contract(PLATFORM_DPA));
        $this->assertContains(TENANT, dpaz_waiting());
        dpaz_announce();
        $this->assertSame($this->in(30), dpaz_house_from(TENANT), 'dodatečné oznámení má vlastní lhůtu');
        $this->assertSame($this->in(-5), dpaz_from());
        $this->assertFalse(dpaz_active());
    }
    /** @return array{0: array, 1: string} */
    private function admin(): array
    {
        return [one("SELECT * FROM users WHERE role = 'admin' AND active = 1 LIMIT 1"), $this->in(0)];
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHouseMayAgreeAtOnce(): void
    {
        [$me, $today] = $this->admin();
        $this->assertTrue(dpaz_offer());
        $this->assertStringContainsString('smíte jednat', (string) dpaz_agree($me, false));
        $this->assertFalse(dpaz_active(), 'bez potvrzení oprávnění se nic nezmění');
        $this->assertNull(dpaz_agree($me, true));
        $this->assertTrue(dpaz_active());
        $this->assertSame($today, dpaz_house_from(TENANT));
        $this->assertStringContainsString(DPAZ_TEXT, dpaz_contract(PLATFORM_DPA));
        $this->assertSame('', dpaz_from(), 'ostatních domů se to netýká');
        $this->assertNotContains(TENANT, dpaz_waiting(), 'oznámení už nepotřebuje');
        $this->assertNotEmpty(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'Potvrzení změny smlouvy')));
        $this->assertSame(1, (int) val("SELECT COUNT(*) FROM audit_log WHERE action = 'Změna smlouvy o zpracování odsouhlasena'"));
        $this->assertFalse(dpaz_offer());
        $this->assertNotNull(dpaz_agree($me, true), 'podruhé už není co potvrzovat');
    }
    public function testAgreementOfADeletedHouseDoesNotPassToANewOne(): void
    {
        pset_save('dpaz_agreed_' . TENANT, $this->in(-10));
        $this->assertTrue(dpaz_active());
        $this->createdAt($this->in(-2) . ' 10:00:00');
        $this->assertSame('', dpaz_agreed(TENANT));
        $this->assertFalse(dpaz_active());
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNoOfferWhenHouseTurnedAiReadingOff(): void
    {
        q("INSERT INTO settings (`key`, value) VALUES ('ai_docread', '0') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
        setting('__reset');
        try {
            $this->assertTrue(ai_available());
            $this->assertFalse(dpaz_offer());
            $this->assertNotNull(dpaz_agree($this->admin()[0], true));
            $this->assertSame('', dpaz_agreed(TENANT));
        } finally {
            q("DELETE FROM settings WHERE `key` = 'ai_docread'");
            setting('__reset');
        }
    }
    public function testNewHouseAcceptedTheChangedContract(): void
    {
        pset_save('dpaz_from', $this->in(-1));
        $this->createdAt($this->in(-10) . ' 10:00:00');
        $this->assertTrue(dpaz_active());
        $this->assertNotContains(TENANT, dpaz_waiting());
    }
    /** Dům, který AI odsouhlasil sám nebo o ní už dostal oznámení, dostane jen část o zálohách; souhlas s AI se záloh netýká. */
    public function testBackupNoticeIsSeparateFromAiConsent(): void
    {
        pset_save('dpaz_agreed_' . TENANT, $this->in(0));
        $this->assertTrue(dpaz_active());
        $this->assertFalse(dpaz_active('r2'));
        $this->assertSame(['r2'], dpaz_waiting_all()[TENANT]);
        $text = dpaz_mail_text($this->in(30), ['r2']);
        $this->assertStringContainsString('Cloudflare', $text);
        $this->assertStringNotContainsString('Claude', $text);
        $this->assertStringNotContainsString('Cloudflare', dpaz_mail_text($this->in(30), ['ai']));
        dpaz_announce();
        $this->assertTrue(dpaz_active(), 'dřívější souhlas s AI platí dál');
        $this->assertFalse(dpaz_active('r2'));
        $this->assertArrayNotHasKey(TENANT, dpaz_sent());
        $this->assertArrayNotHasKey(TENANT, dpaz_waiting_all());
    }
    public function testBackupCopyInContractAndPrivacyAfterThirtyDays(): void
    {
        $this->assertSame(PLATFORM_PRIVACY, dpaz_platform_privacy(PLATFORM_PRIVACY));
        pset_save('dpaz_r2_from', $this->in(0));
        pset_save('dpaz_r2_sent', (string) json_encode([TENANT => $this->in(-30)]));
        $c = dpaz_contract(PLATFORM_DPA);
        $this->assertStringContainsString('serverech v Evropské unii. ' . DPAZ_R2_TEXT, $c);
        $this->assertSame($c, dpaz_contract($c));
        $this->assertStringContainsString(DPAZ_R2_TEXT, dpaz_contract('Vlastní smlouva.'));
        $this->assertStringContainsString('Cloudflare', dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertStringContainsString('Cloudflare', dpaz_platform_privacy(PLATFORM_PRIVACY));
        $this->assertFalse(dpaz_active(), 'AI má vlastní lhůtu');
    }
    /** Písemný souhlas s kopií záloh zkracuje lhůtu jen tomu domu; ostatní změny a ostatní domy čekají dál. */
    public function testRecordedConsentAppliesToOneHouseAtOnce(): void
    {
        pq("INSERT INTO tenants (slug, name, title, active, demo, created_at) VALUES ('druhy-dum', 'Druhý dům', 'Druhý dům', 1, 0, '2026-01-01 10:00:00')");
        try {
            $this->assertSame([], dpaz_r2_record(['neexistuje', ['pole']]));
            $this->assertSame([TENANT], dpaz_r2_record([TENANT]));
            $this->assertTrue(dpaz_active('r2'));
            $this->assertFalse(dpaz_active(), 'AI se souhlas netýká');
            $this->assertStringContainsString(DPAZ_R2_TEXT, dpaz_contract(PLATFORM_DPA));
            $this->assertSame($this->in(0), dpaz_from('r2'), 'nové weby změnu přijmou při založení');
            $this->assertArrayHasKey('druhy-dum', dpaz_r2_missing());
            $this->assertNotContains('r2', dpaz_waiting_all()[TENANT], 'v oznámení už zálohy nedostane');
            $mail = array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'druhá kopie záloh'));
            $this->assertNotEmpty($mail);
            dpaz_r2_record(array_keys(dpaz_r2_missing()));
            $this->assertArrayNotHasKey('druhy-dum', dpaz_r2_missing());
            dpaz_r2_forget('druhy-dum');
            $this->assertArrayHasKey('druhy-dum', dpaz_r2_missing(), 'po zrušení dům zase čeká');
        } finally {
            pq("DELETE FROM tenants WHERE slug = 'druhy-dum'");
            tenant_row('__reset');
        }
    }
    /** Web založený krátce před souhlasem ostatních změnu nepřijal a nesmí se do ní svézt. */
    public function testRecentHouseIsNotCoveredByOthersConsent(): void
    {
        pset_save('dpaz_r2_from', $this->in(0));
        pset_save('dpaz_r2_announced', $this->in(0) . ' 09:00:00');
        $this->createdAt($this->in(0) . ' 08:59:00');
        $this->assertSame('', dpaz_house_from(TENANT, 'r2'));
        $this->assertArrayHasKey(TENANT, dpaz_r2_missing());
        $this->createdAt($this->in(0) . ' 09:01:00');
        $this->assertSame($this->in(0), dpaz_house_from(TENANT, 'r2'), 'nový web nepotřebuje souhlas ani zápis, ani týž den');
        $this->assertNotContains(TENANT, kopie_excluded());
        $this->assertNotContains('r2', dpaz_waiting_all()[TENANT] ?? []);
    }
    /** Zápis souhlasu je na stránce první a oznámení netvrdí, že bez něj dům kopii záloh mít nebude. */
    public function testConsolePutsConsentFirst(): void
    {
        $page = function (): string {
            ob_start();
            (function () {
                [$from, $sent, $waiting, $agreed, $aiFrom, $preview, $lawyer, $r2Missing, $r2Agreed] = ['', 0, array_keys(dpaz_waiting_all()), [], '', dpaz_preview(), false, dpaz_r2_missing(), dpaz_r2_agreed()];
                require dirname(__DIR__, 2) . '/app/views/ext/denik/console_smlouva.php';
            })();
            return (string) ob_get_clean();
        };
        $html = $page();
        $this->assertLessThan(strpos($html, 'Odeslat oznámení</button>'), strpos($html, 'Zapsat souhlas</button>'));
        $this->assertStringContainsString('pokud s nimi nesouhlasil dřív', $html);
        $this->assertStringContainsString('musí podle stanov nebo rejstříku jednat dva', $html);
        $this->assertStringContainsString('data, která dům mezitím smazal', dpaz_r2_ask());
        dpaz_r2_record(array_keys(dpaz_r2_missing()));
        $this->assertStringContainsString('Kopie záloh se oznámení už netýká', $page());
    }
    /** Dříve oznámená změna: zápis souhlasu ji uspíší, ale neubere ji webům založeným po oznámení ani nezkrátí lhůtu ostatním. */
    public function testConsentAfterAnnouncementKeepsOthersDeadlines(): void
    {
        pq("INSERT INTO tenants (slug, name, title, active, demo, created_at) VALUES ('druhy-dum', 'Druhý dům', 'Druhý dům', 1, 0, ?), ('novy-dum', 'Nový dům', 'Nový dům', 1, 0, ?)", [$this->in(-90) . ' 10:00:00', $this->in(-2) . ' 10:00:00']);
        try {
            pset_save('dpaz_r2_from', $this->in(20));
            pset_save('dpaz_r2_sent', (string) json_encode(['druhy-dum' => $this->in(-10), TENANT => $this->in(-10)]));
            dpaz_r2_record([TENANT]);
            $this->assertSame($this->in(0), dpaz_house_from(TENANT, 'r2'));
            $this->assertSame($this->in(20), dpaz_house_from('druhy-dum', 'r2'));
            $this->assertNotSame('', dpaz_house_from('novy-dum', 'r2'));
        } finally {
            pq("DELETE FROM tenants WHERE slug IN ('druhy-dum', 'novy-dum')");
            tenant_row('__reset');
        }
    }
    /** Znění uložené v konzoli z listopadu 2026: starší text a konce řádků z formuláře. */
    private function oldText(): string
    {
        return str_replace("\n", "\r\n", "## 1. Strany a předmět\nStarý úvod.\n\n## 2. Rozsah zpracování\nStarý rozsah.\n\n## 3. Povinnosti zpracovatele\nPovinnosti.\n\n"
            . "## 4. Další zpracovatelé\nPoskytovatel serverů.\nÚdaje jsou uloženy na serverech v Evropské unii.\n\n## 5. Skončení zpracování\nDo 6 měsíců.\n");
    }
    public function testOldTextIsReplacedOnlyThirtyDaysAfterNotice(): void
    {
        $this->assertNotContains('zneni', dpaz_changes(), 'úplné znění se neoznamuje');
        pset_save('dpa', $old = $this->oldText());
        $this->assertSame($old, pset('dpa'), 'uložené znění se nevymění potichu');
        $this->assertSame($old, dpaz_contract($old));
        $this->assertContains('zneni', dpaz_waiting_all()[TENANT]);
        $this->assertSame(DPAZ_OLD_DATE, dpaz_version());
        dpaz_announce();
        $this->assertSame(DPAZ_OLD_DATE, dpaz_version(), 'ohlášené znění ještě neplatí');
        $this->assertSame($this->in(30), dpaz_from('zneni'));
        $this->assertSame($this->in(0), dpaz_sent('zneni')[TENANT]);
        $before = dpaz_contract($old);
        $this->assertStringContainsString('Starý rozsah.', $before);
        $this->assertStringContainsString('## Nové znění od ' . cz_date($this->in(30)), $before);
        $this->assertStringContainsString('Česká pošta', $before, 'dům si budoucí znění může přečíst');
        foreach (['dpaz', 'dpaz_r2', 'dpaz_zneni'] as $p) {
            pset_save($p . '_from', $this->in(0));
            pset_save($p . '_sent', (string) json_encode([TENANT => $this->in(-30)]));
        }
        $after = dpaz_contract($old);
        $this->assertStringNotContainsString('Starý rozsah.', $after);
        $this->assertStringNotContainsString('Změna od', $after);
        $this->assertStringNotContainsString('Doplnění', $after, 'zálohy a AI se doplní do nových článků');
        foreach (['Česká pošta', 'bránu pro', 'insolvenční rejstřík', DPAZ_R2_TEXT, DPAZ_TEXT, '## 5. Skončení zpracování'] as $x) {
            $this->assertStringContainsString($x === 'bránu pro' ? 'brána pro odesílání SMS' : $x, $after);
        }
        $this->assertSame(6, preg_match_all('~^## ~m', $after));
        $this->assertStringNotContainsString('6 měsíců', $after);
        $this->assertSame($this->in(0), dpaz_version());
        $this->assertSame($after, dpaz_contract($after));
    }
    public function testOneMailNamesAllChanges(): void
    {
        pset_save('dpa', $this->oldText());
        $this->assertSame(['ai', 'r2', 'zneni'], dpaz_preview());
        $t = dpaz_mail_text($this->in(30), dpaz_preview());
        foreach (['1. Zálohy', '2. AI v účetním deníku', '3. Úplnější výčet', 'Českou poštu', 'SMS', 'čtení nahraných dokumentů'] as $x) {
            $this->assertStringContainsString($x, $t);
        }
        $this->assertStringNotContainsString('1. Úplnější', dpaz_mail_text($this->in(30), ['zneni']), 'jediná změna nemá číslo');
        $this->assertFalse(operator_todo()['smlouva-ai']['ready']);
        $todo = require dirname(__DIR__, 2) . '/app/operator_todo_data.php';
        $this->assertStringContainsString('Zatím neposílejte', $todo['smlouva-ai'][1]);
    }
}
