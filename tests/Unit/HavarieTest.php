<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Rozpoznání havárie u hlášení závady (app/ext/havarie_lib.php, AI blok H): bez AI, slova v záporu a staré texty
 * se nepočítají, priorita „naléhavé“, e-mail správcům s předmětem HAVÁRIE, návrh dodavatele, změna priority správcem.
 */
final class HavarieTest extends TestCase
{
    private array $ticketIds = [];
    private array $supplierIds = [];
    private array $contactIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        havarie_ready();
        ticket_ready();
    }

    protected function tearDown(): void
    {
        foreach ($this->ticketIds as $id) {
            q('DELETE FROM ticket_log WHERE ticket_id = ?', [$id]);
            q('DELETE FROM ticket_urgency WHERE ticket_id = ?', [$id]);
            q('DELETE FROM tickets WHERE id = ?', [$id]);
        }
        foreach ($this->supplierIds as $id) {
            q('DELETE FROM suppliers WHERE id = ?', [$id]);
        }
        foreach ($this->contactIds as $id) {
            q('DELETE FROM contacts WHERE id = ?', [$id]);
        }
        parent::tearDown();
    }

    private function ticket(string $subject, string $body): int
    {
        q('INSERT INTO tickets (user_id, subject, location, body) VALUES (NULL, ?, ?, ?)', [$subject, 'vchod A', $body]);
        return $this->ticketIds[] = (int) db()->lastInsertId();
    }

    public static function emergencies(): array
    {
        return [
            ['Ze stropu v koupelně teče voda', ['voda']],
            ['TEČE VODA NA CHODBĚ!!!', ['voda']],
            ['Praskla trubka ve sklepě', ['voda']],
            ['Stoupačka praskla, voda všude', ['voda']],
            ['Zatéká nám do bytu střechou', ['voda']],
            ['Sklep je vytopený', ['voda']],
            ['Soused nás vytápí, kape to ze stropu', ['voda']],
            ['Na chodbě je cítit plyn', ['plyn']],
            ['Silný zápach plynu ve 3. patře', ['plyn']],
            ['plyn smrdi u vytahu', ['plyn']],                       // bez diakritiky
            ['Zásuvka na chodbě jiskří', ['elektro']],
            ['Z rozvaděče jde kouř', ['elektro']],
            ['Hoří popelnice u vchodu', ['elektro']],
            ['Ve výtahu uvízla paní se psem', ['vytah']],
            ['Výtah se zasekl mezi patry a je v něm uvnitř dítě', ['vytah']],
            ['Uvízl jsem ve výtahu', ['vytah']],
            ['Vylomené dveře do sklepa', ['vloupani']],
            ['V noci se někdo vloupal do kočárkárny', ['vloupani']],
            ["Teče voda.\nA jiskří zásuvka.", ['voda', 'elektro']],
            ['Loni zatékalo a teď zase zatéká', ['voda']],         // „zase“ = znovu aktuální
        ];
    }

    public static function falseAlarms(): array
    {
        return [
            ['Neteče teplá voda'],
            ['Teče jen studená voda'],
            ['Z kohoutku teče rezavá voda'],
            ['Už nezatéká, děkujeme'],
            ['Není cítit plyn, jen jsem chtěl odečet plynoměru'],
            ['Plyn není cítit, ale sporák nejde zapálit'],
            ['Žádný kouř, jen bliká světlo'],
            ['Hoří světlo na chodbě celý den'],
            ['Výtah se zasekl v 5. patře'],                          // bez člověka uvnitř – běžná závada
            ['Výtah je zavřený kvůli revizi'],
            ['Loni zatékalo střechou, už je opraveno'],
            ['Před rokem praskla trubka ve sklepě'],
            ['Prosím o klíč od kolárny'],
            ['Nesvítí světlo, nejiskří to'],
            ['Žádost o vytopení společenské místnosti'],
            ['Dům se vytápí plynem'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emergencies')]
    public function testDetectsEmergencies(string $text, array $kinds): void
    {
        $this->assertSame($kinds, havarie_detect($text), $text);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('falseAlarms')]
    public function testIgnoresNegationsOldTextsAndComplaints(string $text): void
    {
        $this->assertSame([], havarie_detect($text), $text);
    }

    public function testNormalizationAndJsRules(): void
    {
        $this->assertSame('zapach plynu ve sklepe', havarie_norm("Zápach  PLYNU\tve sklepě"));
        $rules = havarie_js_rules();
        $this->assertSame(array_keys(HAVARIE_KINDS), array_keys($rules['kinds']));
        $this->assertSame(HAVARIE_NEGATION, $rules['neg']);
        // Vzory musí být bez příznaků PHP (prohlížeč je použije v new RegExp) a bez znaků mimo ASCII.
        foreach ($rules['kinds'] as $kind => $patterns) {
            foreach ($patterns as $p) {
                $this->assertSame(1, preg_match('/^[\x20-\x7e]+$/', $p), "$kind: $p");
                $this->assertNotFalse(@preg_match('/' . $p . '/', ''), "$kind: $p");
                $this->assertStringNotContainsString('/', $p);
            }
        }
        $this->assertSame(['112', '150', '155', '158', '1239'], array_map('strval', array_keys(HAVARIE_NUMBERS)));
    }

    public function testNewTicketGetsUrgentPriorityAndLog(): void
    {
        $id = $this->ticket('Teče voda ze stropu', 'Ve sklepě praskla trubka, voda je všude.');
        $this->assertSame(['voda'], havarie_on_new_ticket($id, "Teče voda ze stropu.\nVe sklepě praskla trubka."));
        $this->assertSame(['level' => 'urgent', 'kinds' => ['voda'], 'auto' => true], havarie_get($id));
        $this->assertTrue(havarie_urgent($id));
        $log = ticket_log([$id])[$id];
        $this->assertSame('priority', end($log)['kind']);
        $this->assertStringContainsString('únik vody', end($log)['text']);
        $this->assertSame('priorita', ticket_log_label(end($log)));
        $this->assertArrayNotHasKey($id, ticket_log([$id], true), 'obyvatel změnu priority v historii nevidí');

        $plain = $this->ticket('Nesvítí světlo', 'Na chodbě ve 2. patře.');
        $this->assertSame([], havarie_on_new_ticket($plain, 'Nesvítí světlo. Na chodbě ve 2. patře.'));
        $this->assertNull(havarie_get($plain), 'běžné hlášení prioritu neukládá');
        $this->assertFalse(havarie_urgent($plain));
    }

    public function testAdminChangesPriorityAndSortPutsUrgentFirst(): void
    {
        $admin = $this->loginAs('admin');
        $a = $this->ticket('Nesvítí světlo', 'x');
        $b = $this->ticket('Zatéká', 'Zatéká do sklepa');
        havarie_on_new_ticket($b, 'Zatéká do sklepa');
        $rows = all('SELECT * FROM tickets WHERE id IN (?, ?) ORDER BY id', [$a, $b]);
        $this->assertSame([$b, $a], array_map('intval', array_column(havarie_sort($rows), 'id')));

        havarie_set($b, false, $admin);
        $this->assertSame('normal', havarie_get($b)['level']);
        $this->assertSame(['voda'], havarie_get($b)['kinds'], 'druhy zůstávají pro případ, že se priorita vrátí');
        $this->assertFalse(havarie_get($b)['auto']);
        $this->assertSame('Běžná priorita (není havárie)', end(ticket_log([$b])[$b])['text']);
        $this->assertSame([$a, $b], array_map('intval', array_column(havarie_sort($rows), 'id')));
        $n = count(ticket_log([$b])[$b]);
        havarie_set($b, false, $admin);
        $this->assertCount($n, ticket_log([$b])[$b], 'beze změny se nic nezapisuje');

        havarie_set($a, true, $admin);
        $this->assertTrue(havarie_urgent($a));
        $this->assertSame([$a => []], havarie_urgent_map([$a, $b]));
        // Vyřešené naléhavé hlášení už nahoru nepatří.
        q("UPDATE tickets SET status = 'done' WHERE id = ?", [$a]);
        $rows = all('SELECT * FROM tickets WHERE id IN (?, ?) ORDER BY id DESC', [$a, $b]);
        $this->assertSame([$b, $a], array_map('intval', array_column(havarie_sort($rows), 'id')));
    }

    public function testSupplierSuggestionByField(): void
    {
        foreach ([['TEST Vodička', 'Voda, topení, kanalizace', '777 100 201'], ['TEST Elektro Jiskra', 'Elektroinstalace', '777 100 202'], ['TEST Výtahy Kladka', 'Servis výtahů', '777 100 203'], ['TEST Úklid', 'Úklid', '']] as [$n, $f, $p]) {
            q('INSERT INTO suppliers (name, field, phone, email, note) VALUES (?,?,?,?,?)', [$n, $f, $p, '', '']);
            $this->supplierIds[] = (int) db()->lastInsertId();
        }
        $names = fn(array $kinds) => array_values(array_filter(array_column(havarie_suppliers($kinds), 'name'), fn($n) => str_starts_with($n, 'TEST ')));
        $this->assertSame(['TEST Vodička'], $names(['voda']));
        $this->assertSame(['TEST Elektro Jiskra'], $names(['elektro']));
        $this->assertSame(['TEST Výtahy Kladka'], $names(['vytah']));
        $this->assertSame([], havarie_suppliers([]));
        $text = havarie_mail_text(['voda']);
        $this->assertStringContainsString('HAVÁRII (únik vody)', $text);
        $this->assertStringContainsString('Zavřete hlavní uzávěr vody', $text);
        $this->assertStringContainsString('TEST Vodička (Voda, topení, kanalizace), tel. 777 100 201', $text);
    }

    public function testAdminsGetHavarieMail(): void
    {
        $id = $this->ticket('Cítím plyn na chodbě', 'Silně to páchne plynem u výtahu.');
        $kinds = havarie_on_new_ticket($id, 'Cítím plyn na chodbě. Silně to páchne plynem u výtahu.');
        $this->assertSame(['plyn'], $kinds);
        ticket_notify_admins(one('SELECT * FROM tickets WHERE id = ?', [$id]), 'HAVÁRIE', havarie_mail_text($kinds) . "\n\nText");
        $mails = array_map(fn($m) => ['subject' => mb_decode_mimeheader($m['subject']), 'body' => quoted_printable_decode($m['body'])], $this->mails());
        $mails = array_values(array_filter($mails, fn($m) => str_contains($m['subject'], 'Cítím plyn')));
        $this->assertNotEmpty($mails);
        $this->assertStringStartsWith('HAVÁRIE: Cítím plyn na chodbě', $mails[0]['subject']);
        $this->assertStringContainsString('1239', $mails[0]['body']);
    }

    public function testResidentBoxAndAdminBlock(): void
    {
        q("INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES ('havarie', 'TEST Voda nonstop', 'Instalatér', '800 111 222', '', '', 0)");
        $this->contactIds[] = (int) db()->lastInsertId();
        $render = function (array $havKinds): string {
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/havarie/_box.php';
            return (string) ob_get_clean();
        };
        $hidden = $render([]);
        $this->assertStringContainsString('data-havarie-box role="alert" hidden', $hidden);
        $this->assertStringContainsString('TEST Voda nonstop', $hidden);
        $this->assertStringContainsString('href="tel:1239"', $hidden);
        $shown = $render(['plyn']);
        $this->assertStringNotContainsString('role="alert" hidden', $shown);
        $this->assertStringContainsString('Hlášení jsme označili jako havárii', $shown);
        $this->assertMatchesRegularExpression('~<li data-havarie-kind="plyn">~', $shown);
        $this->assertMatchesRegularExpression('~<li data-havarie-kind="voda" hidden>~', $shown);

        $this->loginAs('admin');
        $id = $this->ticket('Jiskří zásuvka', 'Na chodbě jiskří zásuvka');
        $t = one('SELECT * FROM tickets WHERE id = ?', [$id]);
        $this->assertStringContainsString('Označit jako naléhavé', havarie_admin_block($t));
        havarie_on_new_ticket($id, 'Na chodbě jiskří zásuvka');
        $html = havarie_admin_block($t);
        $this->assertStringContainsString('Naléhavé', $html);
        $this->assertStringContainsString('elektřina, kouř nebo oheň', $html);
        $this->assertStringContainsString('name="do" value="normal"', $html);
        $this->assertStringContainsString('name="_csrf"', $html);
        $this->assertContains('havarie_admin_block', $GLOBALS['EXT_TICKET_ACTIONS']);
    }

    public function testBackupRegistration(): void
    {
        $this->assertContains(['ready' => 'havarie_ready', 'tables' => ['ticket_urgency']], $GLOBALS['EXT_BACKUP']);
    }

    public function testMemberRouteUsesDetection(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_member.php');
        $this->assertStringContainsString("havarie_on_new_ticket(\$ticketId", $src);
        $this->assertStringContainsString("\$hav ? 'HAVÁRIE' : 'Nové hlášení'", $src);
    }
}
