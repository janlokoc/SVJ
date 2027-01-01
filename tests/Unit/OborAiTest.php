<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;
use Tests\WebServer;

/** AI z kreditu na webech honebních společenstev, zahrádkářů a spolků (app/ext/oborai_lib.php). */
final class OborAiTest extends TestCase
{
    use WebServer;

    private const HOUSE_WORDS = '/.{0,40}(?<!\p{L})(SVJ|jednot(?:ka|ky|ku|ce|kou|ek|kách)|byt(?:u|ů|y|em)?|dům|dom(?:u|ě|em)|výtah\p{L}*|obyvatel\p{L}*|shromáždění\p{L}*|nájemník\p{L}*)(?!\p{L}).{0,40}/u';

    public static function setUpBeforeClass(): void
    {
        self::serverStart();
    }
    public static function tearDownAfterClass(): void
    {
        self::serverStop();
        foreach (pq("SELECT slug FROM tenants WHERE obor <> ''")->fetchAll(\PDO::FETCH_COLUMN) as $slug) {
            pq('DELETE FROM credit_ledger WHERE tenant = ?', [$slug]);
            pq('DELETE FROM payments WHERE tenant = ?', [$slug]);
            tenant_delete_storage((string) $slug);
            pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        }
        pq('DELETE FROM signups');
    }
    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        self::writeConfig([]);
        parent::tearDown();
    }
    private function photo(): string
    {
        $im = imagecreatetruecolor(300, 240);
        ob_start();
        imagejpeg($im);
        return (string) ob_get_clean();
    }

    /** Zadání pro AI mluví o daném spolku a nepřebírá pravidla ani slova z bytového domu. */
    public function testPromptsFitTheKind(): void
    {
        foreach (array_keys(OBORY) as $kind) {
            foreach (['draft', 'minutes', 'program', 'rationale', 'polish', 'shorten'] as $task) {
                $text = (string) obor_ai_task($kind, $task);
                $this->assertNotSame('', $text, "$kind $task");
                $this->assertSame(0, preg_match(self::HOUSE_WORDS, $text, $m), "$kind $task: " . ($m[0] ?? ''));
            }
            foreach (['resolution', 'objection', 'listing', 'invite', 'reply', 'nic'] as $task) {
                $this->assertNull(obor_ai_task($kind, $task), $task);
            }
            $this->assertStringContainsString('neřiď se pravidly pro ně', obor_ai_system($kind));
            $this->assertStringContainsString('JSON', obor_ai_letter_system($kind));
        }
        $this->assertStringContainsString('honební starosta', obor_ai_system('honebni'));
        $this->assertStringContainsString('nájemné', obor_ai_letter_extra('honebni'));
        $this->assertStringContainsString('pachtovné', obor_ai_letter_extra('zahradky'));
        $this->assertStringContainsString('opiš doslova', obor_ai_letter_extra('spolek'), 'převyprávěná podmínka prodloužení měla na zkoušce 1. 1. 2027 obrácený smysl');
    }

    /** Seznam členů: z odpovědi AI jsou jen řádky do formuláře, které web zkontroluje; nic se neuloží. */
    public function testMembersFromPhoto(): void
    {
        $units = (int) val('SELECT COUNT(*) FROM units');
        $seen = [];
        $GLOBALS['AIF_FAKE'] = function ($system, $prompt, $max, $attach) use (&$seen) {
            $seen = [$prompt, $attach];
            return ['text' => '{"members":[{"name":"Kim; Ukázka","address":"Lhota 2","email":"kim@example.cz","area":"18.35"},{"name":"","address":"x"},{"name":"Obec Lhota","address":"","email":null,"area":12}]}', 'truncated' => false];
        };
        $r = obor_ai_members('honebni', [['seznam.jpg', $this->photo()]]);
        $this->assertSame("Kim Ukázka; Lhota 2; kim@example.cz; 18,35\nObec Lhota; ; ; 12", $r['text']);
        $this->assertSame(2, $r['count']);
        $this->assertSame('image/jpeg', $seen[1][0]['source']['mediaType']);
        $this->assertStringContainsString('Rodná čísla', $seen[0]);
        $this->assertSame([18.35, 12.0], array_map(fn($x) => $x[1]['area'], obor_import_parse('honebni', $r['text'])));
        $this->assertSame($units, (int) val('SELECT COUNT(*) FROM units'));

        obor_ai_members('spolek', [['seznam.csv', "Jméno;Adresa\nRobin;Lhota"]]);
        $this->assertStringContainsString('Robin;Lhota', $seen[0]);
        $GLOBALS['AIF_FAKE'] = fn() => ['text' => 'nevím', 'truncated' => false];
        $this->assertArrayHasKey('error', obor_ai_members('spolek', [['a.jpg', $this->photo()]]));
        $GLOBALS['AIF_FAKE'] = fn() => $this->fail('nevhodný soubor se AI neposílá');
        foreach ([[], [['a.exe', 'x']], [['a.pdf', 'neni pdf']], array_fill(0, 2, ['a.jpg', 'x']), [['a.csv', str_repeat("Kim;Lhota\n", OBOR_AI_LINES + 1)]]] as $bad) {
            $this->assertArrayHasKey('error', obor_ai_members('spolek', $bad));
        }
    }

    /** Stavy z fotek: parcela musí být poznat; co nejde poznat, web vypíše a nehádá. */
    public function testMetersFromPhotos(): void
    {
        $members = [['id' => 7, 'number' => '1'], ['id' => 9, 'number' => '2']];
        $GLOBALS['AIF_FAKE'] = fn() => ['text' => '{"meters":[{"photo":1,"parcel":"1","kind":"voda","value":"21,5"},{"photo":1,"parcel":2,"kind":"elektrina","value":1200},{"photo":1,"parcel":"","kind":"voda","value":"33"},'
            . '{"photo":1,"parcel":"1","kind":"voda","value":"99"},{"photo":1,"parcel":"2","kind":"voda","value":""}]}', 'truncated' => false];
        $r = obor_ai_meters([['b.jpg', $this->photo()]], $members);
        $this->assertSame([[7 => '21,5'], [9 => '1200']], [$r['sv'], $r['el']]);
        $this->assertSame(['b.jpg: stav 33, parcelu nejde poznat', 'b.jpg: stav 99, parcela 1 už stav má', 'b.jpg: stav nejde přečíst'], $r['unknown']);
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString('form[data-ai-files]', $js, 'víc souborů posílá stránka po jednom');
        $this->assertArrayHasKey('error', obor_ai_meters([['a.pdf', '%PDF-1.4']], $members), 'jen fotky');
    }

    /** Celý web: bez kreditu jen nabídka s cenou, s kreditem formuláře; v aplikaci bez ceny; vypnutí platí; zápis se uloží. */
    public function testWebOffersAiOnlyFromCredit(): void
    {
        self::writeConfig(['ai' => ['api_key' => 'sk-test']]);
        $this->assertSame('/registrace/spravce', $this->submit('test.invalid', '/registrace?druh=zahradky', ['obor' => 'zahradky', 'name' => 'Zahrádkáři Ukázková Lhota', 'address' => 'Lhota 1', 'ico' => ''], '/registrace')[1]);
        $this->submit('test.invalid', '/registrace/spravce', ['person' => 'Alex Ukázka', 'email' => 'alex@example.cz', 'password' => 'Zelena-Louka-2026', 'agree' => '1', 'slug' => '', 'obor' => 'zahradky']);
        $this->assertSame(1, preg_match('~https?://([a-z0-9-]+)\.test\.invalid[^"\s]*(/vitejte/[a-f0-9]{64})~', $this->request('test.invalid', '/registrace/hotovo')[2], $m));
        [$slug, $host] = [$m[1], $m[1] . '.test.invalid'];
        $this->request($host, $m[2]);
        $db = tenant_pdo($slug);
        $this->submit($host, '/admin/clenove/novy', ['name' => 'Kim Ukázka', 'address' => 'Lhota 2', 'area' => '320', 'number' => '1', 'email' => '', 'note' => '']);

        foreach (['/admin/clenove/vlozit', '/admin/parcely', '/admin/schuze/nova', '/admin/rozhodovani/nove', '/admin/aktuality/nova', '/admin/uredni-posta'] as $page) {
            [$status, , $html] = $this->request($host, $page);
            $this->assertSame(200, $status, $page);
            $this->assertStringContainsString('/admin/kredit#dobit', $html, $page);
            $this->assertStringNotContainsString('data-ai-target', $html, $page);
        }
        $r = json_decode($this->submit($host, '/admin/aktuality/nova', ['task' => 'draft', 'text' => 'brigáda v sobotu'], '/admin/ai')[2], true);
        $this->assertStringContainsString('Dobijte ho v části Kredit služeb', $r['error']);
        $this->assertStringNotContainsString('edici', $r['error']);
        $this->assertSame('/admin/kredit#platba', $this->submit($host, '/admin/kredit', ['action' => 'order', 'amount' => '500'])[1]);
        $pay = (int) pq("SELECT id FROM payments WHERE tenant = ? AND status = 'pending'", [$slug])->fetchColumn();
        $this->assertSame(200, $this->request($host, '/admin/predplatne/doklad/' . $pay)[0], 'zálohová faktura');

        credit_add($slug, 10000, 'topup', 'zkouška');
        credit_add($slug, 100, 'fix', 'zkouška', 'provoz@example.cz');
        $ledger = $this->request($host, '/admin/kredit')[2];
        $this->assertStringContainsString('provozovatel služby', $ledger);
        $this->assertStringNotContainsString('provoz@example.cz', $ledger, 'e-mail z konzole web neukazuje');
        $this->assertStringContainsString('/admin/clenove/precist', $this->request($host, '/admin/clenove/vlozit')[2]);
        $this->assertStringContainsString('/admin/parcely/fotky', $this->request($host, '/admin/parcely')[2]);
        $this->assertStringContainsString('data-ai-task="program"', $this->request($host, '/admin/schuze/nova')[2]);

        $db->exec("INSERT INTO events (title, event_date, event_time, place, note, program, rsvp) VALUES ('Členská schůze', '" . date('Y-m-d') . "', '18:00', 'Klubovna', '', '1. Zahájení', 1)");
        $ev = (int) $db->query('SELECT MAX(id) FROM events')->fetchColumn();
        $minutes = "/admin/schuze/$ev/zapis";
        $this->assertStringContainsString('data-ai-task="minutes"', $this->request($host, $minutes)[2]);
        $in = ['convened' => 'výbor', 'opened' => 'Kim Ukázka', 'chaired' => '', 'written' => 'Alex Ukázka', 'present' => '1'];
        $this->assertSame(422, $this->submit($host, $minutes, $in + ['body' => 'Schválilo se [ověřit: kolik] Kč.'])[0], 'nedořešené místo');
        $this->assertSame('/admin/dokumenty', $this->submit($host, $minutes, $in + ['body' => 'Členové schválili cenu vody 68 Kč. Pro 1, proti 0.'])[1]);
        $this->assertStringNotContainsString('**', obor_minutes_text('zahradky', ['event' => ['event_date' => '2027-01-01', 'event_time' => '', 'place' => '', 'program' => ''], 'total' => 2], $in + ['body' => '**Usnesení:** ano']));
        $doc = $db->query("SELECT * FROM documents WHERE category = 'zapisy'")->fetch();
        $this->assertSame('residents', $doc['visibility']);

        $this->request($host, '/admin/uredni-posta');
        $db->exec("INSERT INTO upo_msgs (subject, status, ai, note, deadline, deadline_what) VALUES ('Pachtovní smlouva', 'open', '', '', '" . date('Y-m-d', strtotime('+3 days')) . "', 'Výpověď')");
        $this->assertStringContainsString('Pachtovní smlouva', $this->request($host, '/admin')[2], 'termín je na Přehledu');
        foreach (['/admin', '/admin/uredni-posta', '/admin/uredni-posta/1', '/admin/kredit', $minutes, '/admin/parcely', '/admin/clenove/vlozit', '/admin/nastaveni', '/admin/schuze/' . $ev, '/admin/rozhodovani/nove'] as $page) {
            [$status, , $html] = $this->request($host, $page);
            $this->assertSame(200, $status, $page);
            $text = html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', $html)));
            $this->assertSame(0, preg_match(self::HOUSE_WORDS, $text, $m), $page . ': ' . ($m[0] ?? ''));
        }

        $this->assertStringNotContainsString('plan-lock', $this->request($host, '/admin')[2], 'web spolku nemá edice');
        [$status, , $html] = $this->request($host, '/ochrana-udaju');
        $text = html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', $html)));
        $this->assertSame(200, $status);
        $this->assertStringContainsString('Anthropic', $text);
        $this->assertStringContainsString('stavy měřidel', $text);
        $this->assertSame(0, preg_match(self::HOUSE_WORDS, $text, $m), $m[0] ?? '');

        $this->cookies[$host][APP_ANDROID_COOKIE] = 'android';
        $this->assertStringNotContainsString('/admin/kredit', $this->request($host, '/admin/nastaveni')[2]);
        $this->assertSame(403, $this->submit($host, '/admin/nastaveni', ['action' => 'order', 'amount' => '500'], '/admin/kredit')[0]);
        unset($this->cookies[$host][APP_ANDROID_COOKIE]);

        $this->assertSame('/admin/nastaveni#ai', $this->submit($host, '/admin/nastaveni', ['on' => '0'], '/admin/nastaveni/ai')[1]);
        $this->assertStringNotContainsString('/admin/clenove/precist', $this->request($host, '/admin/clenove/vlozit')[2]);
        $this->assertStringNotContainsString('data-ai-target', $this->request($host, '/admin/aktuality/nova')[2]);
        $this->assertStringNotContainsString('Anthropic', $this->request($host, '/ochrana-udaju')[2]);
    }
}
