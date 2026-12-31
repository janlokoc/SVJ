<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;
use Tests\WebServer;

/** Obory mimo SVJ: pravidla hlasování, poznání oboru z rejstříku, ukázkové weby a stránky služby (app/ext/obory_lib.php). */
final class OboryTest extends TestCase
{
    use WebServer;

    public static function setUpBeforeClass(): void
    {
        obor_demos_create();
        self::serverStart();
    }

    public static function tearDownAfterClass(): void
    {
        self::serverStop();
        pq("DELETE FROM leads WHERE contact LIKE '%zajemce@example.cz%'");
        foreach (OBORY as $o) {
            tenant_delete_storage($o['demo']);
            pq('DELETE FROM tenants WHERE slug = ?', [$o['demo']]);
        }
    }

    private function enter(string $kind, string $role): string
    {
        $host = OBORY[$kind]['demo'] . '.test.invalid';
        unset($this->cookies[$host]);
        $html = $this->request($host, '/vstup')[2];
        preg_match('/name="(_?csrf[^"]*)"/', $html, $m);
        $this->assertSame($role === 'admin' ? '/admin' : '/', $this->request($host, '/demo-prihlaseni', [$m[1] => $this->csrf($html), 'jako' => $role])[1]);
        return $host;
    }

    // ---------- Pravidla ----------

    public function testHuntingVotesCountEveryStartedHectare(): void
    {
        $this->assertSame([0, 1, 1, 2, 19, 12], array_map('hunting_votes', [0.0, 0.2, 1.0, 1.01, 18.35, 12.0]));
    }

    public function testQuorumOfHuntingCommunityAndAssociation(): void
    {
        $this->assertTrue(obor_quorate('honebni', 508, 254), 'stačí přesná polovina hlasů (§ 22 odst. 4)');
        $this->assertFalse(obor_quorate('honebni', 508, 253));
        $this->assertTrue(obor_quorate('honebni', 508, 5, true), 'po hodině jakýkoli počet');
        $this->assertFalse(obor_quorate('spolek', 14, 7), 'spolek potřebuje většinu členů (§ 252)');
        $this->assertTrue(obor_quorate('spolek', 14, 8));
        $this->assertSame([254, 255, 8, 8], [obor_quorum_votes('honebni', 508), obor_quorum_votes('honebni', 509), obor_quorum_votes('spolek', 14), obor_quorum_votes('spolek', 15)]);
        $this->assertSame([128, 190], [obor_votes_needed(254), obor_votes_needed(253, true)]);
    }

    public function testSilenceIsConsentOnlyForHuntingCommunityAfterDeadline(): void
    {
        $res = ['units' => [['id' => 1, 'share' => '10/30'], ['id' => 2, 'share' => '12/30'], ['id' => 3, 'share' => '8/30']], 'byShare' => true, 'threshold' => 50,
            'votes' => [7 => [2 => ['choice' => 'no']]], 'items' => [['id' => 7, 'sum' => ['yes' => 0.0, 'no' => 0.4, 'abstain' => 0.0], 'count' => ['yes' => 0, 'no' => 1, 'abstain' => 0], 'percent' => [], 'passed' => false]]];
        $poll = ['event_id' => null, 'closes_at' => '2026-12-10'];
        $done = obor_poll_silence($res, $poll, 'honebni', '2026-12-11')['items'][0];
        $this->assertSame(2, $done['silent']);
        $this->assertTrue($done['passed']);
        $this->assertEqualsWithDelta(60.0, $done['percent']['yes'], 0.001);
        $this->assertSame($res, obor_poll_silence($res, $poll, 'honebni', '2026-12-10'), 'poslední den lhůty ještě běží');
        $this->assertSame($res, obor_poll_silence($res, $poll, 'spolek', '2026-12-11'));
        $this->assertSame($res, obor_poll_silence($res, $poll, '', '2026-12-11'), 'na webu SVJ se nic nemění');
        $this->assertSame($res, obor_poll_silence($res, ['event_id' => 3] + $poll, 'honebni', '2026-12-11'), 'na valné hromadě mlčení souhlas není');
    }

    public function testKindFromRegister(): void
    {
        $this->assertSame(['honebni', true], obor_from_register('761', 'Honební společenstvo Ukázková Lhota'));
        $this->assertSame(['spolek', true], obor_from_register('706', 'Spolek přátel Ukázkové Lhoty'));
        $this->assertSame(['zahradky', false], obor_from_register('706', 'Zahrádkáři Ukázková Lhota'));
        $this->assertSame(['', true], obor_from_register(ARES_SVJ_FORM, 'SVJ Zahrádky 1'));
        $this->assertSame(['', false], obor_from_register('112', 'Ukázková s.r.o.'));
        $this->assertSame([['honebni'], ['zahradky', 'spolek'], ['zahradky', 'spolek'], []], array_map('obor_choices', ['honebni', 'zahradky', 'spolek', '']));
    }

    public function testHouseWebIsNotTouched(): void
    {
        $this->assertSame('', obor());
        $this->assertSame('', obor_of_tenant(['demo' => 0, 'seed' => 'honebni']), 'seed platí jen u ukázky');
        $this->assertSame('', obor_of_tenant(['demo' => 0, 'obor' => '']));
        $this->assertSame('honebni', obor_of_tenant(['demo' => 0, 'obor' => 'honebni']));
        $this->assertSame('', obor_of_tenant(['demo' => 1, 'obor' => 'honebni']));
    }

    public function testDemoSlugsAndPagesAreReserved(): void
    {
        foreach (OBORY as $o) {
            $this->assertContains($o['demo'], RESERVED_SLUGS);
            $this->assertContains(ltrim($o['path'], '/'), PLATFORM_PATHS);
            $this->assertArrayHasKey($o['path'], PLATFORM_SEO_PAGES);
            $this->assertStringContainsString($o['path'], platform_llms_txt());
        }
    }

    /** Příspěvek je dobrovolný, bez částky, a ukáže se až po potvrzení účtu provozovatelem; v aplikaci nikdy. */
    public function testVoluntaryGift(): void
    {
        $old = [pset('account'), pset('todo_done_prispevek')];
        try {
            pset_save('account', '19-2000145399/0800');
            pset_save('todo_done_prispevek', '');
            $this->assertNull(obor_gift(), 'účet zatím nikdo nepotvrdil');
            pset_save('todo_done_prispevek', '1');
            $this->assertSame('19-2000145399/0800', obor_gift()['account']);
            $this->assertStringNotContainsString('*AM:', spayd('CZ1', null, '', 'x'));
            $_COOKIE[APP_ANDROID_COOKIE] = 'android';
            $this->assertNull(obor_gift(), 'aplikace');
            unset($_COOKIE[APP_ANDROID_COOKIE]);
            pset_save('account', '');
            $this->assertNull(obor_gift(), 'bez účtu');
        } finally {
            unset($_COOKIE[APP_ANDROID_COOKIE]);
            pset_save('account', $old[0]);
            pset_save('todo_done_prispevek', $old[1]);
        }
    }

    // ---------- Ukázkové weby v prohlížeči ----------

    /** Na žádné stránce ukázky nesmí zůstat slovo z bytového domu a žádná nesmí skončit chybou. */
    public function testDemoPagesHaveNoHouseWords(): void
    {
        foreach (array_keys(OBORY) as $kind) {
            foreach (['resident', 'admin'] as $role) {
                $host = $this->enter($kind, $role);
                $pages = $role === 'admin' ? array_keys(obor_admin_nav($kind))
                    : ['/', '/clenstvi', '/aktuality', '/dokumenty', '/kontakty', '/terminy', '/terminy/1', '/hlasovani', '/hlasovani/1', '/hlasovani/2', '/ankety', ...(OBOR_PAGES_EXTRA[$kind] ?? [])];
                foreach ($pages as $page) {
                    [$status, , $html] = $this->request($host, $page);
                    $this->assertSame(200, $status, "$kind $page");
                    $this->assertStringNotContainsString('Fatal error', $html);
                    $text = (html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', $html), '')));
                    $this->assertSame(0, preg_match('/.{0,30}(?<!\p{L})(SVJ|jednot(?:ka|ky|ku|ce|kou|ek|kách)|byt(?:u|ů|y|em)?|dům|dom(?:u|ě|em)|výtah\p{L}*|obyvatel\p{L}*|shromáždění\p{L}*|nájemník\p{L}*)(?!\p{L}).{0,30}/u', $text, $m), "$kind $page: " . ($m[0] ?? ''));
                }
            }
        }
    }

    public function testDemoIsReadOnlyAndOtherPartsAreClosed(): void
    {
        $host = $this->enter('honebni', 'admin');
        foreach (['/admin/nastaveni', '/admin/uzivatele', '/zavady', '/admin/ai', '/api'] as $page) {
            $this->assertSame(303, $this->request($host, $page)[0], $page);
        }
        $host = $this->enter('honebni', 'resident');
        $this->assertSame(403, $this->request($host, '/admin/clenove')[0], 'seznam členů vidí jen vedení');
        $html = $this->request($host, '/hlasovani/2')[2];
        $count = fn() => (int) tenant_pdo(OBORY['honebni']['demo'])->query('SELECT COUNT(*) FROM poll_votes')->fetchColumn();
        $before = $count();
        preg_match('/name="(_?csrf[^"]*)"/', $html, $m);
        $this->request($host, '/hlasovani/2', [$m[1] => $this->csrf($html), 'unit_id' => 2, 'choice' => [2 => 'yes']]);
        $this->assertSame($before, $count(), 'hlas z ukázky se neuloží');
    }

    public function testServicePagesAndInterestForm(): void
    {
        foreach (OBORY as $o) {
            [$status, , $html] = $this->request('test.invalid', $o['path']);
            $this->assertSame(200, $status);
            $this->assertStringContainsString($o['demo'] . '.test.invalid', $html);
            $this->assertStringContainsString('Založit web zdarma', $html);
        }
        $this->assertStringContainsString('id="nejste-svj"', $this->request('test.invalid', '/')[2]);
        $html = $this->request('test.invalid', '/spolky')[2];
        preg_match('/name="(_?csrf[^"]*)"/', $html, $m);
        $form = [$m[1] => $this->csrf($html), 'lead_name' => 'Zkušební Zájemce', 'lead_house' => 'Spolek Ukázková Lhota'];
        [$status, , $html] = $this->request('test.invalid', '/spolky', $form + ['lead_contact' => '']);
        $this->assertSame(422, $status);
        $this->assertStringContainsString('Zkušební Zájemce', $html, 'vyplněné údaje po chybě zůstanou');
        $this->assertSame('/spolky', $this->request('test.invalid', '/spolky', $form + ['lead_contact' => 'zajemce@example.cz'])[1]);
    }

    /** Průvodce se nemíchá: seznam pro SVJ má jen články SVJ, stránka oboru jen svoje a bez článků žádný prázdný nadpis. */
    public function testArticlesAreSplitByObor(): void
    {
        foreach (PRUVODCE_OBOR as $slug => $kind) {
            $this->assertArrayHasKey($slug, PRUVODCE);
            $this->assertArrayHasKey($kind, OBORY);
        }
        $all = pruvodce_poradi();
        foreach (array_keys(OBORY) as $kind) {
            $all = array_merge($all, pruvodce_poradi($kind));
        }
        $this->assertEqualsCanonicalizing(array_keys(PRUVODCE), $all, 'každý článek je právě v jednom seznamu');

        $map = ['rok-vyboru' => 'honebni'];
        $this->assertSame(['rok-vyboru'], pruvodce_poradi('honebni', $map));
        $this->assertNotContains('rok-vyboru', pruvodce_poradi('', $map));
        $this->assertSame([], pruvodce_poradi('spolek', $map));

        $host = (string) parse_url(platform_url('/'), PHP_URL_HOST);
        foreach (OBORY as $kind => $o) {
            [$status, , $html] = $this->request($host, $o['path']);
            $this->assertSame(200, $status);
            preg_match_all('~href="[^"]*/pruvodce/([a-z-]+)"~', $html, $m);
            $this->assertEqualsCanonicalizing(pruvodce_poradi($kind), $m[1], $o['path']);
            $this->assertSame(pruvodce_poradi($kind) !== [], str_contains($html, 'id="clanky"'));
            $this->assertStringNotContainsString('Průvodce pro výbory SVJ', $html);
            $this->assertStringNotContainsString('Zákon a povinnosti', $html);
        }
        [$status, , $html] = $this->request($host, '/pruvodce');
        $this->assertSame(200, $status);
        foreach (pruvodce_poradi() as $slug) {
            $this->assertStringContainsString('/pruvodce/' . $slug . '"', $html);
        }
    }

    /** Články pro honební společenstva: klíčové lhůty a většiny ze zákona o myslivosti a příklady počítané stejně jako web. */
    public function testHuntingArticlesMatchLaw(): void
    {
        $facts = [
            'svolani-valne-hromady' => ['zpravidla jednou ročně', 'alespoň 10 % všech hlasů', 'do 30 dnů', 'Nejpozději 15 dní', 'alespoň polovinu všech hlasů', 'do 15 dnů', 'do 3 měsíců'],
            'hlasy-podle-hektaru' => ['i započatý hektar', 'tři čtvrtiny hlasů přítomných', 'do 7 dnů', '§ 22 odst. 5', '§ 19 odst. 8'],
            'rozhodnuti-mimo-valnou-hromadu' => ['kdo se ve lhůtě nevyjádří, souhlasí', 'z hlasů všech členů', '§ 22 odst. 7', 'výslovně neřeší'],
        ];
        foreach ($facts as $slug => $needles) {
            $this->assertSame('honebni', pruvodce_obor($slug));
            $body = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/' . $slug . '.php');
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $body, $slug);
            }
        }
        $this->assertSame([1, 5, 19], [hunting_votes(0.4), hunting_votes(5.0), hunting_votes(18.35)]);
        $this->assertSame(310, obor_quorum_votes('honebni', 620));
        $this->assertSame([201, 300, 311, 465], [obor_votes_needed(400), obor_votes_needed(400, true), obor_votes_needed(620), obor_votes_needed(620, true)]);
    }

    /** Články pro zahrádkáře a spolky: lhůty a většiny ze zákona a příklady, které musí vyjít. */
    public function testGardenAndClubArticlesMatchLaw(): void
    {
        $facts = [
            'voda-a-elektrina-v-osade' => ['zahradky', ['§ 17 odst. 8', '30 m³ za rok', '§ 19 odst. 7', '§ 28 odst. 1 písm. g)', '28 016 Kč', '1 904 Kč', '183,60 Kč', '863,60 Kč', '145,92 Kč', '875,50 Kč']],
            'pacht-pozemku-od-obce' => ['zahradky', ['10 let', '2 roky', 'nejméně 15 dnů', 'nejméně 3 měsíce předem', '6 měsíců', '§ 6 odst. 6', '§ 9 odst. 2']],
            'schuze-zahradkaru' => ['zahradky', ['má jeden hlas', '30 dnů předem', 'nejméně třetina členů', '>25<', '>16<', 'do 4. dubna', '1. května']],
            'svolani-clenske-schuze' => ['spolek', ['nejméně 30 dnů předem', 'třetina členů', 'alespoň 31 členů', 'rozhodne 16', '18. února 2027', '4. dubna 2027', '19. dubna 2027', '1. května 2027']],
            'zapis-z-clenske-schuze' => ['spolek', ['do 30 dnů', '§ 254 odst. 2', '§ 158a odst. 1', '3 měsíce', '34 z 60 členů']],
            'seznam-clenu-spolku' => ['spolek', ['§ 236 odst. 1', '§ 236 odst. 2', '§ 236 odst. 3', 'neúplný']],
        ];
        foreach ($facts as $slug => [$kind, $needles]) {
            $this->assertSame($kind, pruvodce_obor($slug));
            $body = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/' . $slug . '.php');
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $body, $slug);
            }
            preg_match_all("~url\\('/pruvodce/([a-z-]+)'\\)~", $body, $m);
            foreach ($m[1] as $linked) {
                $this->assertSame($kind, pruvodce_obor($linked), $slug . ' odkazuje na článek jiného oboru');
            }
        }
        // Voda: 412 m³ po 68 Kč, na parcelách 384 m³, 40 parcel.
        $this->assertSame([28016, 1904], [412 * 68, (412 - 384) * 68]);
        $this->assertSame([183.6, 863.6], [round(2 * 68 + 1904 / 40, 2), round(12 * 68 + 1904 / 40, 2)]);
        $this->assertSame([145.92, 875.5], [round(2 * 28016 / 384, 2), round(12 * 28016 / 384, 2)]);
        // Účast a většina.
        $this->assertSame([25, 16], [obor_quorum_votes('zahradky', 48), (int) ceil(48 / 3)]);
        $this->assertSame([31, 16], [obor_quorum_votes('spolek', 60), obor_votes_needed(31)]);
        // Lhůty kolem schůze 20. března 2027.
        $this->assertSame(['2027-02-18', '2027-03-20', '2027-04-19'], array_column(obor_meeting_deadlines('spolek', '2027-03-20'), 0));
        $this->assertSame(['2027-04-04', '2027-05-01'], [date('Y-m-d', strtotime('2027-03-20 +15 days')), date('Y-m-d', strtotime('2027-03-20 +6 weeks'))]);
    }
}
