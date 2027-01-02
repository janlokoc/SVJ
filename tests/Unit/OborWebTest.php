<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;
use Tests\WebServer;

/** Skutečné weby jiných oborů než SVJ: poznání druhu z ARES, založení v registraci a správa (app/ext/oborweb_lib.php, routes_oborweb.php). */
final class OborWebTest extends TestCase
{
    use WebServer;

    private const HOUSE_WORDS = '/.{0,40}(?<!\p{L})(SVJ|jednot(?:ka|ky|ku|ce|kou|ek|kách)|byt(?:u|ů|y|em)?|dům|dom(?:u|ě|em)|výtah\p{L}*|obyvatel\p{L}*|shromáždění\p{L}*|nájemník\p{L}*)(?!\p{L}).{0,40}/u';
    private const PASSWORD = 'Zelena-Louka-2026';

    public static function setUpBeforeClass(): void
    {
        self::serverStart();
    }
    public static function tearDownAfterClass(): void
    {
        self::serverStop();
        foreach (pq("SELECT slug FROM tenants WHERE obor <> ''")->fetchAll(\PDO::FETCH_COLUMN) as $slug) {
            tenant_delete_storage((string) $slug);
            pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        }
        pq('DELETE FROM signups');
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['ARES_FAKE']);
        parent::tearDown();
    }

    /** Založí web registrací bez IČO a přihlásí zakladatele; vrací [adresa webu, slug]. */
    private function found(string $kind, string $name, ?string $choose = null): array
    {
        $this->cookies = [];
        $this->assertSame('/registrace/spravce', $this->submit('test.invalid', '/registrace?druh=' . $kind, ['obor' => $kind, 'name' => $name, 'address' => 'Ukázková Lhota 1', 'ico' => ''], '/registrace')[1]);
        $html = $this->request('test.invalid', '/registrace/spravce')[2];
        $this->assertStringNotContainsString('připravte za mě', $html);
        [$status, $to, $body] = $this->submit('test.invalid', '/registrace/spravce', ['person' => 'Alex Ukázka', 'email' => 'alex@example.cz', 'password' => self::PASSWORD, 'agree' => '1', 'slug' => '', 'obor' => $choose ?? $kind]);
        $this->assertSame('/registrace/hotovo', $to, $status . ' ' . strip_tags($body));
        $done = $this->request('test.invalid', '/registrace/hotovo')[2];
        $this->assertSame(1, preg_match('~https?://([a-z0-9-]+)\.test\.invalid[^"\s]*(/vitejte/[a-f0-9]{64})~', $done, $m), 'odkaz na nový web');
        $host = $m[1] . '.test.invalid';
        $this->assertSame(303, $this->request($host, $m[2])[0]);
        return [$host, $m[1]];
    }
    /** Řádek webu přímo z databáze: web založil jiný proces, paměť tohoto ho nezná. */
    private function row(string $slug): array
    {
        return pq('SELECT * FROM tenants WHERE slug = ?', [$slug])->fetch() ?: [];
    }
    private function assertNoHouseWords(string $host, array $pages): void
    {
        $found = [];
        foreach ($pages as $page) {
            [$status, , $html] = $this->request($host, $page);
            $text = html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', $html)));
            preg_match_all(self::HOUSE_WORDS, $text, $m);
            foreach ($status === 200 ? $m[0] : ['stav ' . $status] as $hit) {
                $found[] = $page . ': ' . trim((string) preg_replace('/\s+/', ' ', $hit));
            }
        }
        $this->assertSame([], $found);
    }

    // ---------- Rejstřík ----------

    private static function subject(string $ico, string $name, string $form): array
    {
        return ['ico' => $ico, 'obchodniJmeno' => $name, 'pravniForma' => $form, 'sidlo' => ['textovaAdresa' => 'Ukázková Lhota 1']];
    }

    /** ARES nad 1 000 nálezů odmítne odpovědět; není to výpadek a hledající se má dozvědět, že má dotaz upřesnit. */
    public function testTooManyResultsAreNotAnOutage(): void
    {
        $GLOBALS['ARES_FAKE'] = fn(string $path, ?array $body = null): array => isset($body['sidlo']) ? [] : ['moc' => true];
        $this->assertSame('moc', ares_lookup_signup('spolek přátel', 'spolek')['reason']);
        $this->assertSame('moc', ares_lookup('Zahradní')['reason']);
        $GLOBALS['ARES_FAKE'] = fn(string $path, ?array $body = null): array => isset($body['sidlo']) ? ['pocetCelkem' => 1, 'ekonomickeSubjekty' => [self::subject('00000035', 'Spolek přátel', '706')]] : ['moc' => true];
        $this->assertTrue(ares_lookup_signup('spolek přátel Lhota', 'spolek')['ok'], 'poslední slovo se zkusí jako obec');
    }

    /** Základní organizace svazu se nejmenují „zahrádkáři“, ale „zahrádkářský svaz“. */
    public function testGardenersAreFoundUnderTheirRegisteredName(): void
    {
        $GLOBALS['ARES_FAKE'] = fn(string $path, ?array $body = null): array => ($body['obchodniJmeno'] ?? '') === 'zahrádkářský Ukázková Lhota'
            ? ['pocetCelkem' => 1, 'ekonomickeSubjekty' => [self::subject('00000027', 'Zahrádkářský svaz, základní organizace Ukázková Lhota', '736')]] : [];
        $this->assertSame('zahradky', ares_lookup_signup('Zahrádkáři Ukázková Lhota', 'zahradky')['results'][0]['obor']);
    }

    public function testSearchTriesHousesFirstAndThenOtherForms(): void
    {
        $asked = [];
        $GLOBALS['ARES_FAKE'] = function (string $path, ?array $body = null) use (&$asked): array {
            $asked[] = $body['pravniForma'] ?? null;
            $forms = (array) ($body['pravniForma'] ?? []);
            return ['pocetCelkem' => 1, 'ekonomickeSubjekty' => in_array('761', $forms, true) ? [self::subject('00000019', 'Honební společenstvo Ukázková Lhota', '761')] : []];
        };
        $r = ares_lookup_signup('Honební společenstvo Ukázková Lhota');
        $this->assertTrue($r['ok']);
        $this->assertSame(['honebni', 'Honební společenstvo Ukázková Lhota'], [$r['results'][0]['obor'], $r['results'][0]['site_name']]);
        $this->assertGreaterThan(1, count($asked), 'nejdřív se hledá mezi SVJ');
        $asked = [];
        ares_lookup_signup('Ukázková Lhota', 'honebni');
        $this->assertSame([['761']], $asked, 'ze stránky oboru se hledá rovnou v něm');
    }

    public function testSubjectAndPreviewKnowTheKind(): void
    {
        $cases = [['761', 'Honební společenstvo Ukázková Lhota', 'honebni'], ['706', 'Zahrádkáři Ukázková Lhota', 'zahradky'], ['706', 'Spolek přátel Ukázkové Lhoty', 'spolek'], ['736', 'Pobočný spolek Ukázková Lhota', 'spolek']];
        foreach ($cases as [$form, $name, $kind]) {
            $GLOBALS['ARES_FAKE'] = fn(string $path): ?array => str_contains($path, '-vr/') ? null : self::subject('00000019', $name, $form);
            $p = landing_preview('00000019');
            $this->assertTrue($p['ok'], $name);
            $this->assertSame([$kind, $name], [$p['obor'], $p['name']]);
            $this->assertStringNotContainsString('SVJ', $p['name']);
            $this->assertSame($kind, landing_preview_signup('00000019')['obor']);
            $this->assertFalse(demo_house_pick('00000019'), 'ukázkový dům je jen pro SVJ');
        }
        $GLOBALS['ARES_FAKE'] = fn(string $path): ?array => str_contains($path, '-vr/') ? null : self::subject('00000019', 'SVJ Zahradní 12', ARES_SVJ_FORM);
        $p = landing_preview('00000019');
        $this->assertTrue($p['ok']);
        $this->assertArrayNotHasKey('obor', $p);
        $this->assertSame('', landing_preview_signup('00000019')['obor']);
        $GLOBALS['ARES_FAKE'] = fn(string $path): ?array => str_contains($path, '-vr/') ? null : self::subject('00000019', 'Ukázková s.r.o.', '112');
        $this->assertFalse(landing_preview('00000019')['ok'], 'firma web nezaloží');
    }

    // ---------- Založení a správa ----------

    public function testHuntingCommunityFromSignupToDecision(): void
    {
        [$host, $slug] = $this->found('honebni', 'Honební společenstvo Ukázková Lhota');
        $t = $this->row($slug);
        $this->assertSame(['honebni', 0, 1], [$t['obor'], (int) $t['demo'], (int) $t['billing']]);
        $db = tenant_pdo($slug);
        $n = fn(string $sql) => $db->query($sql)->fetchColumn();
        $this->assertSame(0, (int) $n('SELECT COUNT(*) FROM units'), 'žádní smyšlení členové');

        $this->assertSame('/admin/clenove', $this->submit($host, '/admin/clenove/novy', ['name' => 'Kim Ukázka', 'address' => 'Lhota 2', 'area' => '18,35', 'number' => '', 'email' => '', 'note' => ''])[1]);
        $this->assertSame(422, $this->submit($host, '/admin/clenove/novy', ['name' => 'Bez výměry', 'area' => ''])[0]);
        $list = "Jméno;Adresa;E-mail;Výměra\nObec Ukázková Lhota;Lhota 1;obec@example.cz;12\nRobin Ukázka;Lhota 3;;0,4";
        $this->assertSame(200, $this->submit($host, '/admin/clenove/vlozit', ['text' => $list])[0], 'nejdřív kontrola');
        $this->assertSame(1, (int) $n('SELECT COUNT(*) FROM units'));
        $this->assertSame('/admin/clenove', $this->submit($host, '/admin/clenove/vlozit', ['text' => $list, 'ulozit' => '1'])[1]);
        $this->assertSame(['19/32', '12/32', '1/32'], $db->query('SELECT share FROM units ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));

        $day = date('Y-m-d', strtotime('+40 days'));
        [, $to] = $this->submit($host, '/admin/schuze/nova', ['title' => 'Valná hromada', 'event_date' => $day, 'event_time' => '18:00', 'place' => 'Hospoda', 'note' => '', 'program' => '1. Zahájení', 'mail' => '1']);
        $this->assertMatchesRegularExpression('~^/admin/schuze/\d+$~', $to);
        $this->submit($host, $to, ['unit_id' => '1', 'status' => 'yes'], $to . '/ucast');
        $this->assertStringContainsString('19 z 32', strip_tags($this->request($host, $to)[2]));

        $this->assertSame('/admin/rozhodovani', $this->submit($host, '/admin/rozhodovani/nove', ['title' => 'Oprava kazatelny', 'body' => '', 'question' => 'Souhlasíte s opravou?', 'closes_at' => $day])[1]);
        $poll = (int) $n('SELECT MAX(id) FROM polls');
        $item = (int) $n('SELECT MAX(id) FROM poll_items');
        // Poslední den lhůty web hlas dál připomíná a přijímá.
        $db->exec("UPDATE polls SET closes_at = '" . date('Y-m-d') . "'");
        $me = (int) $n("SELECT id FROM users WHERE email = 'alex@example.cz'");
        $db->exec("INSERT INTO user_units (user_id, unit_id) VALUES ($me, 1)");
        $this->assertStringContainsString('Hlasování čeká na Váš hlas', $this->request($host, '/')[2]);
        $db->exec("DELETE FROM user_units WHERE user_id = $me");
        $this->submit($host, '/admin/rozhodovani', ['item_id' => $item, 'unit_id' => 1, 'choice' => 'no'], "/admin/rozhodovani/$poll/hlas");
        $this->assertSame('no', $n('SELECT choice FROM poll_votes WHERE unit_id = 1'));
        $mails = implode("\n", array_map(fn($m) => mb_decode_mimeheader($m['subject']) . "\n" . quoted_printable_decode(explode('Content-Type: text/html', $m['body'])[0]), $this->mails()));
        $this->assertStringContainsString('Kdo se do konce lhůty nevyjádří, souhlasí', $mails);
        $this->assertSame(0, preg_match(self::HOUSE_WORDS, $mails, $m), 'e-maily: ' . ($m[0] ?? ''));

        // Naskenovaný dokument čeká na přečtení: nabídka čtení nesmí vést na návod psaný pro SVJ.
        $db->exec("INSERT INTO documents (title, category, filename, content) VALUES ('Sken smlouvy', 'smlouvy', 'sken-ukazka.jpg', '')");
        $docs = $this->request($host, '/admin/dokumenty')[2];
        $this->assertStringContainsString('data-scan-start', $docs);
        $this->assertStringNotContainsString('/napoveda', $docs);
        $this->assertStringContainsString('data-ai="0"', $docs);

        $this->assertNoHouseWords($host, ['/', '/clenstvi', '/aktuality', '/dokumenty', '/kontakty', '/terminy', '/hlasovani', '/hlasovani/' . $poll, '/muj-ucet', '/muj-ucet/moje-udaje', '/hledat', '/hledat?q=ukazka', '/vitejte', '/hlaseni',
            ...array_keys(obor_admin_nav('honebni')), '/admin/aktuality', '/admin/dokumenty', '/admin/kontakty', '/admin/nastaveni', '/admin/aktuality/nova', '/admin/dokumenty/novy', '/admin/kontakty/novy',
            '/admin/clenove/1', '/admin/clenove/novy', '/admin/clenove/vlozit', $to, $to . '/upravit', '/admin/schuze/nova', '/admin/schuze/nova?druh=akce', '/admin/rozhodovani/nove']);
        foreach (['/admin/predplatne' => 303, '/admin/revize' => 404, '/zavady' => 404, '/admin/ai' => 404, '/admin/shromazdeni' => 404, '/admin/ankety' => 404, '/platby' => 404, '/admin/dokumenty/hromadne' => 404] as $page => $status) {
            [$got, $to, $html] = $this->request($host, $page);
            $this->assertSame($status, $got, $page . ' ' . $to . ' ' . substr(strip_tags($html), 0, 3000));
        }
    }

    public function testGardenersPaymentsAndMemberRights(): void
    {
        [$host, $slug] = $this->found('spolek', 'Ukázková Lhota, spolek zahrádek', 'zahradky');   // zakladatel druh opraví v druhém kroku
        $this->assertSame('zahradky', $this->row($slug)['obor']);
        $db = tenant_pdo($slug);
        $this->submit($host, '/admin/clenove/novy', ['name' => 'Kim Ukázka', 'area' => '300', 'number' => '7', 'email' => 'kim@example.cz']);
        $this->assertSame(422, $this->submit($host, '/admin/clenove/novy', ['name' => 'Robin Ukázka', 'area' => '200', 'number' => '7'])[0], 'parcela jen jednou');
        $id = (int) $db->query('SELECT id FROM units')->fetchColumn();
        $this->submit($host, '/admin/nastaveni', ['name' => 'Zahrádkáři Ukázková Lhota', 'address' => 'Lhota 1', 'ico' => '', 'account' => '19-2000145399/0800', 'intro' => 'Vítejte.']);
        $this->submit($host, '/admin/parcely', ['obor_rate_m2' => '6,50', 'obor_rate_sv' => '68', 'obor_rate_el' => '7'], '/admin/parcely/sazby');
        foreach ([['-300 days', '10'], ['-1 day', '15']] as [$when, $state]) {
            $this->submit($host, '/admin/parcely', ['read_date' => date('Y-m-d', strtotime($when)), "sv[$id]" => $state], '/admin/parcely/odecet');
        }
        $this->submit($host, '/admin/parcely', ['read_date' => date('Y-m-d'), "sv[$id]" => '3'], '/admin/parcely/odecet');
        $this->assertSame(2, (int) $db->query('SELECT COUNT(*) FROM readings')->fetchColumn(), 'nižší stav se neuloží');
        $this->submit($host, '/admin/parcely', [], '/admin/parcely/predepsat');
        $this->assertEqualsWithDelta(300 * 6.5 + 5 * 68, (float) $db->query('SELECT prescribed FROM unit_accounts')->fetchColumn(), 0.01);
        $this->assertNoHouseWords($host, ['/admin', '/admin/parcely', '/admin/clenove', '/admin/schuze', '/admin/aktuality', '/admin/dokumenty']);

        $this->submit($host, '/admin/kontakty/novy', ['grp' => 'vybor', 'role' => 'předseda', 'name' => 'Alex Ukázka', 'phone' => '', 'email' => '', 'note' => '', 'sort' => '1']);
        $this->assertStringContainsString('Alex Ukázka', $this->request($host, '/kontakty')[2]);

        // Pozvánka členovi a návštěvník bez účtu.
        $invite = quoted_printable_decode(implode("\n", array_column(array_filter($this->mails(), fn($m) => str_contains(is_array($m['to']) ? implode($m['to']) : $m['to'], 'kim@example.cz')), 'body')));
        $this->assertSame(1, preg_match('~https?://[^/]+(/pozvanka/[A-Za-z0-9]+)~', $invite, $m), $invite);
        $this->assertSame(0, preg_match(self::HOUSE_WORDS, explode('<div', $invite)[0], $w), $w[0] ?? '');
        $admin = $this->cookies[$host];
        unset($this->cookies[$host]);
        $this->assertStringContainsString('připravuje', $this->request($host, '/')[2]);
        tenant_set($slug, 'verify_pending', '');
        $this->assertNoHouseWords($host, ['/', $m[1], '/prihlaseni', '/zapomenute-heslo', '/kontakty', '/dokumenty', '/aktuality']);
        $this->cookies[$host] = $admin;

        // Člen: vidí svou platbu, do správy nesmí.
        $db->prepare('UPDATE users SET password_hash = ? WHERE email = ?')->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT), 'kim@example.cz']);
        tenant_set($slug, 'verify_pending', '');
        unset($this->cookies[$host]);
        $this->submit($host, '/prihlaseni', ['email' => 'kim@example.cz', 'password' => self::PASSWORD]);
        $this->assertStringContainsString('Zaplaťte za parcelu', $this->request($host, '/')[2]);
        $mine = strip_tags($this->request($host, '/clenstvi')[2]);
        $this->assertStringContainsString('2 290', str_replace("\u{a0}", ' ', html_entity_decode($mine)));
        $this->assertStringContainsString('nezaplaceno', $mine);
        foreach (['/admin', '/admin/clenove', "/admin/clenove/$id", '/admin/clenove/vlozit', '/admin/nastaveni', '/admin/schuze/nova', '/admin/rozhodovani/nove'] as $page) {
            $this->assertSame(403, $this->request($host, $page)[0], $page);
        }
        foreach (["/admin/clenove/$id/smazat", "/admin/parcely/$id/zaplaceno", '/admin/parcely/sazby', "/admin/clenove/$id/vedeni"] as $action) {
            $this->assertSame(403, $this->submit($host, '/clenstvi', ['stav' => '1'], $action)[0], $action);
        }
        $this->assertSame(1, (int) $db->query('SELECT COUNT(*) FROM units')->fetchColumn());
        $this->assertNoHouseWords($host, ['/', '/clenstvi', '/muj-ucet', '/muj-ucet/moje-udaje', '/kontakty', '/dokumenty']);
        $this->submit($host, '/muj-ucet', ['name' => 'Cizí', 'email' => 'cizi@example.cz', 'kind' => 'tenant'], '/muj-ucet/pozvat');
        $this->assertSame(2, (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(), 'zvát smí jen vedení');
    }

    public function testClubFeesAndHousesStayUntouched(): void
    {
        [$host, $slug] = $this->found('spolek', 'Spolek Ukázková Lhota');
        $this->submit($host, '/admin/clenove/novy', ['name' => 'Kim Ukázka', 'number' => '']);
        $this->submit($host, '/admin/prispevky', ['obor_fee' => '500'], '/admin/prispevky/sazby');
        $this->submit($host, '/admin/prispevky', [], '/admin/prispevky/predepsat');
        $id = (int) tenant_pdo($slug)->query('SELECT id FROM units')->fetchColumn();
        $this->submit($host, '/admin/prispevky', ['stav' => '1'], "/admin/prispevky/$id/zaplaceno");
        $this->assertSame([500.0, 0.0], array_map('floatval', tenant_pdo($slug)->query('SELECT prescribed, balance FROM unit_accounts')->fetch(\PDO::FETCH_NUM)));
        $this->assertSame(422, $this->submit($host, '/admin/rozhodovani/nove', ['title' => 'A', 'question' => 'B?', 'closes_at' => date('Y-m-d', strtotime('+20 days'))])[0], 'mimo schůzi jen když to stanovy připouštějí');
        $this->assertNoHouseWords($host, ['/', '/admin', '/admin/prispevky', '/admin/schuze', '/admin/schuze/nova', '/admin/rozhodovani', '/admin/rozhodovani/nove', '/admin/clenove', '/admin/clenove/novy', '/admin/clenove/vlozit', '/admin/nastaveni', '/terminy', '/hlasovani']);

        $this->assertSame('', (string) tenant_row('dum')['obor']);
        $this->assertSame(404, $this->request('dum.test.invalid', '/clenstvi')[0]);
        $this->assertNotSame(200, $this->request('dum.test.invalid', '/admin/clenove')[0]);
    }

    public function testImportFindsMistakes(): void
    {
        $rows = obor_import_parse('honebni', "Kim Ukázka;Lhota 1;spatny-email;10\nRobin Ukázka;Lhota 2;;abc\nAlex;Lhota 3;a@example.cz;1\nSam;Lhota 4;a@example.cz;1");
        $this->assertSame([1, 1, 0, 1], array_map(fn($r) => count($r[2]), $rows));
        $this->assertSame([18.35, null, 1234.5], [obor_number('18,35'), obor_number('-3'), obor_number('1 234,5')]);
    }
}
