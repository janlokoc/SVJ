<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** „Souhlasím, chci hned“: dopisy poštou čekají na smlouvu, souhlasí jen výbor, kde jednají dva, jsou potřeba oba (app/ext/souhlas_lib.php). */
final class SouhlasTest extends TestCase
{
    private array $ids = [];
    private string $created = '';
    private const OLD = "## 4. Další zpracovatelé\nPoskytovatel serverů a služba pro odesílání e-mailů.\nÚdaje jsou uloženy na serverech v Evropské unii.\n";

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['BETA_READY_ALL'] = false;
        $this->created = (string) tenant_row(TENANT)['created_at'];
        $this->clean();
        $this->tenant('2026-01-01 10:00:00');
        pset_save('dpa', self::OLD);
        pset_save('beta_dopisy', 'on');
        dopis_config(['user' => 'zkouska', 'password' => 'zkouska']);
        foreach ([['Jan Vzorový', 'admin', 'predseda'], ['Eva Ukázková', 'admin', 'clen_vyboru'], ['Petr Správce', 'admin', ''], ['Karel Kontrolní', 'kontrola', 'clen_kk']] as $i => [$name, $role, $pos]) {
            q("INSERT INTO users (name, email, role, kind, position, password_hash) VALUES (?, ?, ?, 'owner', ?, 'x')", [$name, 'souhlas' . $i . '@example.cz', $role, $pos]);
            $this->ids[] = (int) db()->lastInsertId();
        }
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AUDIT_READONLY'], $GLOBALS['ARES_FAKE']);
        $this->clean();
        dopis_config(false);
        $this->tenant($this->created);
        foreach ($this->ids as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` LIKE 'souhlas_%'");
        setting('__reset');
        parent::tearDown();
    }
    private function clean(): void
    {
        pq("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key LIKE 'souhlas_%' OR key IN ('dpa', 'beta_dopisy')");
        pset('__reset');
    }
    private function tenant(string $at): void
    {
        pq('UPDATE tenants SET created_at = ? WHERE slug = ?', [$at, TENANT]);
        tenant_row('__reset');
    }
    private function u(int $i): array
    {
        return one('SELECT * FROM users WHERE id = ?', [$this->ids[$i]]);
    }
    private function page(int $i, string $registry = ''): string
    {
        $_SESSION['uid'] = $this->ids[$i];
        $_SESSION['pv'] = pw_fingerprint('x');
        $me = user(true) ?? $this->u($i);
        $this->assertSame($this->ids[$i], (int) $me['id']);
        $offers = souhlas_offers();
        $done = souhlas_done();
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/souhlas/page.php';
        return (string) ob_get_clean();
    }

    public function testLettersWaitForTheContractEvenWhenLaunched(): void
    {
        $this->assertFalse(beta_visible('dopisy'), 'spuštěná funkce domu bez změny smlouvy nefunguje');
        $this->assertSame(['posta'], array_keys(souhlas_offers()));
        $this->assertStringNotContainsString('Česká pošta', dpaz_contract(self::OLD));
    }
    public function testNothingIsOfferedUntilLettersReallyWork(): void
    {
        pset_save('beta_dopisy', 'off');
        $this->assertSame([], souhlas_offers(), 'vypnutá funkce');
        pset_save('beta_dopisy', 'on');
        dopis_config([]);
        $this->assertSame([], souhlas_offers(), 'bez účtu u pošty');
        $this->assertArrayHasKey('error', souhlas_give('posta', $this->u(0), 'sam'), 'podstrčený požadavek neprojde');
        $this->assertSame([], ap_src_souhlas(date('Y-m-d')));
    }
    public function testOneBoardMemberIsEnough(): void
    {
        $this->assertSame(['state' => 'done'], souhlas_give('posta', $this->u(0), 'sam'));
        $this->assertTrue(beta_visible('dopisy'));
        $c = dpaz_contract(self::OLD);
        $this->assertSame(1, substr_count($c, SOUHLAS_POSTA_TEXT));
        $this->assertStringContainsString('Česká pošta dostane', dpaz_privacy(PRIVACY_DEFAULT));
        $this->assertFalse(dpaz_active(), 'AI v deníku se souhlas netýká');
        $this->assertSame([], souhlas_offers());
        $this->assertSame(['Dopisy poštou', date('Y-m-d'), 'Jan Vzorový'], array_values(souhlas_done()[0]));
        $this->assertNotEmpty(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'Potvrzení změny smlouvy')));
        $this->assertContains('zneni', dpaz_waiting_all()[TENANT], 'oznámení o ostatních změnách dům pořád dostane');
    }
    public function testFullWordingDoesNotRepeatThePost(): void
    {
        souhlas_give('posta', $this->u(0), 'sam');
        pset_save('dpaz_zneni_from', date('Y-m-d', strtotime('+30 days')));
        pset_save('dpaz_zneni_sent', (string) json_encode([TENANT => date('Y-m-d')]));
        $c = dpaz_contract(self::OLD);
        $this->assertStringContainsString('Změna od', $c, 'upozornění na úplné znění zůstává');
        $this->assertLessThan(strpos($c, 'Nové znění'), strpos($c, SOUHLAS_POSTA_TEXT), 'pošta je v dnešním znění, ne až v budoucím');
        pset_save('dpaz_zneni_from', date('Y-m-d'));
        pset_save('dpaz_zneni_sent', (string) json_encode([TENANT => date('Y-m-d', strtotime('-30 days'))]));
        $this->assertStringNotContainsString(SOUHLAS_POSTA_TEXT, dpaz_contract(self::OLD));
        $this->assertStringContainsString('Česká pošta', dpaz_contract(self::OLD));
    }
    public function testNoticeAfterThirtyDaysNeedsNoConsent(): void
    {
        pset_save('dpaz_zneni_from', date('Y-m-d'));
        pset_save('dpaz_zneni_sent', (string) json_encode([TENANT => date('Y-m-d', strtotime('-30 days'))]));
        $this->assertTrue(beta_visible('dopisy'));
        $this->assertSame([], souhlas_offers());
    }
    public function testOnlyTheBoardMayAgree(): void
    {
        foreach ([2 => 'správce webu bez funkce ve výboru', 3 => 'kontrolní komise'] as $i => $who) {
            $this->assertStringContainsString('člen výboru', souhlas_give('posta', $this->u($i), 'sam')['error'] ?? '', $who);
        }
        $this->assertSame('', dpaz_agreed(TENANT, 'posta'));
        $this->assertStringContainsString('samostatně', souhlas_give('posta', $this->u(0), '')['error']);
    }
    public function testTwoMembersMustAgreeWhereStatutesSaySo(): void
    {
        $this->assertSame(['state' => 'wait'], souhlas_give('posta', $this->u(0), 'spolu'));
        $this->assertFalse(beta_visible('dopisy'), 'první souhlas nic nemění');
        $to = array_column(array_filter($this->mails(), fn($m) => str_contains(mb_decode_mimeheader($m['subject']), 'druhý souhlas')), 'to');
        $this->assertContains('souhlas1@example.cz', $to);
        $this->assertSame([], array_intersect(['souhlas0@example.cz', 'souhlas2@example.cz', 'souhlas3@example.cz'], $to));
        $this->assertArrayHasKey('error', souhlas_give('posta', $this->u(0), 'sam'), 'tentýž člověk druhý souhlas dát nemůže');
        $this->assertStringContainsString('chybí druhý souhlas', ap_src_souhlas(date('Y-m-d'))[0]['title']);
        $this->assertSame(['state' => 'done'], souhlas_give('posta', $this->u(1), ''));
        $this->assertTrue(beta_visible('dopisy'));
        $this->assertSame('Jan Vzorový a Eva Ukázková', souhlas_done()[0]['by']);
        $this->assertNull(souhlas_pending('posta'));
    }
    public function testFirstConsentCanBeTakenBackAndEndsWithTheFunction(): void
    {
        souhlas_give('posta', $this->u(0), 'spolu');
        $this->assertFalse(souhlas_take_back('posta', $this->u(1)), 'cizí souhlas vzít zpět nejde');
        $this->assertTrue(souhlas_take_back('posta', $this->u(0)));
        $this->assertNull(souhlas_pending('posta'));
        souhlas_give('posta', $this->u(0), 'spolu');
        q("UPDATE users SET position = '' WHERE id = ?", [$this->ids[0]]);
        $this->assertNull(souhlas_pending('posta'), 'kdo už ve výboru není, za dům nejedná');
        $this->assertArrayHasKey('error', souhlas_give('posta', $this->u(1), ''), 'druhý pak začíná znovu');
    }
    public function testConsentOfADeletedHouseDoesNotPassToANewOne(): void
    {
        pset_save('dpaz_agreed_posta:' . TENANT, date('Y-m-d', strtotime('-10 days')));
        $this->assertTrue(souhlas_posta_active());
        $this->tenant(date('Y-m-d', strtotime('-2 days')) . ' 10:00:00');
        $this->assertFalse(souhlas_posta_active());
    }
    public function testPageForBoardAndAuditCommittee(): void
    {
        $item = ap_src_souhlas(date('Y-m-d'))[0];
        $this->assertSame('/admin/data-domu/souhlas#posta', $item['href']);
        $this->assertContains('ap_src_souhlas', CEKA_SOURCES);
        $chair = $this->page(0, 'Za společenství jednají společně dva členové výboru.');
        $this->assertStringContainsString('Souhlasím, chci hned', $chair);
        $this->assertStringContainsString('Kdo údaje dostane', $chair);
        $this->assertMatchesRegularExpression('/value="spolu" required checked/', $chair, 'volbu předvybere rejstřík');
        $this->assertStringNotContainsString('checked', $this->page(0), 'bez rejstříku se nic nepředvybírá');
        $kk = $this->page(3);
        $this->assertStringContainsString('Kdo údaje dostane', $kk);
        $this->assertStringContainsString('§ 1205', $kk);
        $this->assertStringNotContainsString('<form', $kk, 'kontrolní komise změnu jen vidí');
        $this->assertStringContainsString('nastavte si funkci', $this->page(2));
    }
    public function testRegistryWordingIsCached(): void
    {
        $n = 0;
        $GLOBALS['ARES_FAKE'] = function () use (&$n) {
            $n++;
            return null;
        };
        $ico = setting('ico');
        moda_setting('ico', '12345679');
        try {
            $this->assertSame('', souhlas_registry());
            $this->assertSame('', souhlas_registry());
            $this->assertLessThanOrEqual(1, $n, 'výpadek rejstříku stránku podruhé nezdrží');
        } finally {
            moda_setting('ico', $ico);
        }
        $this->assertTrue(souhlas_two('Za výbor jedná předseda společně s dalším členem výboru.'));
        $this->assertFalse(souhlas_two('Za výbor jedná předseda samostatně.'));
    }
}
