<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Autopilot výboru (app/ext/autopilot_lib.php): položky „Co je potřeba“ z dat webu a jejich naléhavost, odložení a vyřízení
 * (vrátí se při změně stavu), e-mail dodavateli (šablona, odešle jen výbor), svolání shromáždění, týdenní e-mail
 * (jednou týdně, jen když je co hlásit, vypnutelný), roční kalendář jako úkoly a měsíční shrnutí (bez AI, AI jen jednou).
 * Nic tu nevolá síť: AI na webu není nastavená a ukázka se AI nevolá.
 */
final class AutopilotTest extends TestCase
{
    private const TODAY = '2026-11-29';
    private array $ids = ['maintenance' => [], 'tickets' => [], 'suppliers' => [], 'tasks' => [], 'events' => [], 'posts' => []];

    protected function setUp(): void
    {
        parent::setUp();
        ap_ready();
        q('DELETE FROM ap_state');
        q('DELETE FROM ap_summaries');
        q("DELETE FROM settings WHERE `key` LIKE 'ap\\_%' ESCAPE '\\'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $table => $ids) {
            foreach ($ids as $id) {
                q("DELETE FROM $table WHERE id = ?", [$id]);
            }
        }
        q('DELETE FROM ap_state');
        q('DELETE FROM ap_summaries');
        q("DELETE FROM settings WHERE `key` LIKE 'ap\\_%' ESCAPE '\\'");
        setting('__reset');
        unset($GLOBALS['DEMO']);
    }

    private function ins(string $table, array $row): int
    {
        q("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
        return $this->ids[$table][] = (int) db()->lastInsertId();
    }
    private function byKey(array $items): array
    {
        return array_column($items, null, 'key');
    }

    public function testLevels(): void
    {
        $this->assertSame('late', ap_level('2026-11-28', self::TODAY));
        $this->assertSame('week', ap_level('2026-11-29', self::TODAY));
        $this->assertSame('week', ap_level('2026-12-06', self::TODAY));
        $this->assertSame('soon', ap_level('2026-12-07', self::TODAY));
        $this->assertSame('week', ap_level('', self::TODAY, 'week'), 'bez termínu podle zdroje');
    }

    public function testItemsFromRevisionsAndTicketsSortedByUrgency(): void
    {
        $sup = $this->ins('suppliers', ['name' => 'Výtahy Autopilot s.r.o.', 'field' => 'výtahy', 'phone' => '', 'email' => 'vytahy@example.cz', 'note' => '']);
        $late = $this->ins('maintenance', ['title' => 'Revize výtahu AP', 'contractor' => 'Výtahy Autopilot s.r.o.', 'interval_months' => 12, 'next_date' => '2026-11-20']);
        $soon = $this->ins('maintenance', ['title' => 'Revize hromosvodu AP', 'contractor' => '', 'interval_months' => 60, 'next_date' => '2026-12-20']);
        $far = $this->ins('maintenance', ['title' => 'Revize plynu AP', 'contractor' => '', 'interval_months' => 36, 'next_date' => '2027-06-01']);
        ticket_ready();
        $old = $this->ins('tickets', ['subject' => 'Nesvítí světlo AP', 'body' => 'Ve 3. patře nesvítí.', 'status' => 'new', 'created_at' => '2026-11-10 10:00:00', 'updated_at' => '2026-11-10 10:00:00']);
        $fresh = $this->ins('tickets', ['subject' => 'Vrzající dveře AP', 'body' => 'Vrzají.', 'status' => 'new', 'created_at' => '2026-11-28 10:00:00', 'updated_at' => '2026-11-28 10:00:00']);
        $hav = $this->ins('tickets', ['subject' => 'Ve sklepě teče voda AP', 'body' => 'Prasklé potrubí u sklepa.', 'status' => 'new', 'created_at' => '2026-11-29 07:00:00', 'updated_at' => '2026-11-29 07:00:00']);
        $items = ap_items(self::TODAY);
        $k = $this->byKey($items);
        $this->assertSame('late', $k['rev:' . $late]['level']);
        $this->assertSame('soon', $k['rev:' . $soon]['level']);
        $this->assertArrayNotHasKey('rev:' . $far, $k, 'revize za víc než 30 dní ještě ne');
        $this->assertSame('week', $k['tic:' . $old]['level'], 'nevyřízená závada starší 7 dní');
        $this->assertArrayNotHasKey('tic:' . $fresh, $k, 'čerstvá závada ne');
        $this->assertSame('late', $k['hav:' . $hav]['level'], 'havárie nahoru');
        $this->assertArrayNotHasKey('tic:' . $hav, $k, 'havárie jen jednou');
        $this->assertContains('reply', array_column($k['tic:' . $old]['actions'], 0));
        // Pořadí: po termínu → tento týden → brzy.
        $rank = array_flip(array_keys(AP_LEVELS));
        $levels = array_map(fn($it) => $rank[$it['level']], $items);
        $sorted = $levels;
        sort($sorted);
        $this->assertSame($sorted, $levels);
        // Nastavení X dní u závad.
        ap_setting_save('ap_ticket_days', '30');
        $this->assertArrayNotHasKey('tic:' . $old, $this->byKey(ap_items(self::TODAY)));
        // E-mail dodavateli: dodavatel podle jména u revize, šablona bez AI.
        $mail = ap_supplier_mail($k['rev:' . $late], ['name' => 'Jana Výborová', 'email' => 'jana@example.cz']);
        $this->assertSame('vytahy@example.cz', $mail['to']);
        $this->assertStringContainsString('Revize výtahu AP', $mail['body']);
        $this->assertStringContainsString('Jana Výborová', $mail['body']);
        $this->assertNotNull($sup);
    }

    public function testSnoozeAndDoneComeBackOnChange(): void
    {
        $id = $this->ins('maintenance', ['title' => 'Revize komínů AP', 'contractor' => '', 'interval_months' => 12, 'next_date' => '2026-12-01']);
        $key = 'rev:' . $id;
        $item = $this->byKey(ap_items(self::TODAY))[$key];
        $this->assertTrue(ap_set_state($key, 'snooze', $item['sig'], 'Test', self::TODAY));
        $this->assertArrayNotHasKey($key, $this->byKey(ap_items(self::TODAY)));
        $this->assertArrayNotHasKey($key, $this->byKey(ap_items('2026-12-05')));
        $this->assertArrayHasKey($key, $this->byKey(ap_items('2026-12-06')), 'po týdnu se vrátí');
        $this->assertTrue(ap_set_state($key, 'done', $item['sig'], 'Test', self::TODAY));
        $this->assertArrayNotHasKey($key, $this->byKey(ap_items('2026-12-06')));
        q('UPDATE maintenance SET next_date = ? WHERE id = ?', ['2026-12-10', $id]);
        $this->assertArrayHasKey($key, $this->byKey(ap_items(self::TODAY)), 'změna termínu = položka zpět');
        $this->assertFalse(ap_set_state('x" OR 1', 'done', ''), 'neplatný klíč');
        $this->assertFalse(ap_set_state($key, 'smazat', ''), 'neznámá akce');
    }

    public function testMeetingAndAnnualAccountsDeadline(): void
    {
        $today = '2031-05-10';   // daleko od dat ukázkového domu: žádné budoucí shromáždění
        $this->ins('events', ['title' => 'Shromáždění vlastníků AP', 'event_date' => '2030-04-01', 'rsvp' => 1]);
        $k = $this->byKey(ap_items($today));
        $this->assertSame('late', $k['shromazdeni']['level'], 'od posledního shromáždění uplynul rok');
        $this->assertSame('2031-04-01', $k['shromazdeni']['due']);
        $this->assertSame([['meeting', 'Svolat shromáždění']], $k['shromazdeni']['actions']);
        $this->assertArrayHasKey('zaverka:2030', $k);
        $this->ins('events', ['title' => 'Shromáždění vlastníků 2031', 'event_date' => '2031-06-10', 'rsvp' => 1]);
        $k = $this->byKey(ap_items($today));
        $this->assertArrayNotHasKey('shromazdeni', $k, 'svolané shromáždění');
        $this->assertArrayNotHasKey('zaverka:2030', $k);
        $url = ap_meeting_url($today);
        $this->assertStringStartsWith('/admin/terminy/novy?autopilot=1&datum=2031-06-09', $url);
        $this->assertStringContainsString('Schválení účetní závěrky za rok 2030', ap_meeting_program($today));
        $this->assertStringContainsString('Zahájení', ap_meeting_program($today));
    }

    public function testSupplierMailIsSentOnlyByCommittee(): void
    {
        $this->assertSame('Zadejte platný e-mail dodavatele.', ap_send_supplier_mail('nic', 'Předmět', 'Text', ['email' => 'a@example.cz']));
        $this->assertNotNull(ap_send_supplier_mail('d@example.cz', '', 'Text', ['email' => 'a@example.cz']));
        $this->assertSame([], $this->mails(), 'nic neodešlo');
        $this->assertNull(ap_send_supplier_mail('dodavatel@example.cz', 'Objednávka revize', "Dobrý den,\nprosíme o termín.", ['email' => 'vybor@example.cz']));
        $m = $this->mails();
        $this->assertCount(1, $m);
        $this->assertSame('dodavatel@example.cz', $m[0]['to']);
    }

    public function testAiOnlyOnRequestAndNotOnDemo(): void
    {
        // Na webu bez klíče AI se nic nevolá – výbor dostane srozumitelnou hlášku a text zůstane.
        $r = ap_ai_text('supplier', 'Dobrý den, prosíme o termín.');
        $this->assertArrayHasKey('error', $r);
        // Ukázka: AI se nevolá, text se vrátí s poznámkou.
        $GLOBALS['DEMO'] = true;
        $r = ap_ai_text('supplier', 'Dobrý den, prosíme o termín.');
        $this->assertSame('Dobrý den, prosíme o termín.', $r['text']);
        $this->assertStringContainsString('Na ukázce se AI nevolá', $r['note']);
        $this->assertArrayHasKey('supplier', AI_TASKS);
        $this->assertArrayHasKey('monthly', AI_TASKS);
    }

    public function testWeeklyMailOncePerWeekOnlyWhenSomethingUrgent(): void
    {
        $this->assertSame('', ap_weekly_text([ap_item('a', 'X', 'Něco brzy', 'proč', '2026-12-20', '/admin', '', self::TODAY)]), 'jen „brzy“ = nic k hlášení');
        $this->ins('maintenance', ['title' => 'Revize hasicích přístrojů AP', 'contractor' => '', 'interval_months' => 12, 'next_date' => '2026-11-01']);
        $text = ap_weekly_text(ap_items(self::TODAY));
        $this->assertStringContainsString('Po termínu:', $text);
        $this->assertStringContainsString('Revize hasicích přístrojů AP', $text);
        $this->assertStringContainsString('/admin/autopilot', $text);
        $admins = (int) val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND email LIKE '%@%'");
        $this->assertSame($admins, ap_daily('2026-11-24'));
        $this->assertSame(0, ap_daily('2026-11-29'), 'stejný týden (po–ne) už ne');
        $subjects = array_map('mb_decode_mimeheader', array_column($this->mails(), 'subject'));
        $this->assertCount($admins, array_filter($subjects, fn($s) => str_starts_with($s, 'Co je tento týden potřeba')));
        ap_setting_save('ap_weekly', '0');
        $this->assertSame(0, ap_daily('2026-12-07'), 'vypnuto v nastavení');
    }

    public function testAnnualCalendarCreatesTasksOnce(): void
    {
        $this->assertSame(2026, ap_calendar_year('2026-11-29'));
        $this->assertSame(2027, ap_calendar_year('2026-12-01'), 'v prosinci se nabízí příští rok');
        $this->assertTrue(ap_calendar_pending('2027-01-05'));
        $before = (int) val('SELECT COUNT(*) FROM tasks');
        $this->assertSame(2, ap_calendar_create(2027, ['shromazdeni', 'vyuctovani', 'neexistuje']));
        $this->assertFalse(ap_calendar_pending('2027-01-05'));
        $this->assertSame(0, ap_calendar_create(2027, ['shromazdeni']), 'bez duplicit');
        $rows = all('SELECT * FROM tasks WHERE source = ? ORDER BY due_date', ['Roční kalendář výboru 2027']);
        foreach ($rows as $r) {
            $this->ids['tasks'][] = (int) $r['id'];
        }
        $this->assertCount(2, $rows);
        $this->assertSame('2027-04-30', (string) $rows[0]['due_date']);
        $this->assertStringContainsString('4 měsíců', $rows[0]['note']);
        $this->assertSame($before + 2, (int) val('SELECT COUNT(*) FROM tasks'));
    }

    public function testMonthlySummaryBuiltFromDataPublishedByCommittee(): void
    {
        ticket_ready();
        $t = $this->ins('tickets', ['subject' => 'Vyměněná žárovka AP', 'body' => 'x', 'status' => 'done', 'created_at' => '2031-03-02 10:00:00', 'updated_at' => '2031-03-05 10:00:00']);
        $this->ins('maintenance', ['title' => 'Revize elektro AP', 'contractor' => '', 'interval_months' => 60, 'last_date' => '2031-03-12', 'next_date' => '2036-03-12']);
        $this->assertSame('2031-03', ap_summary_month('2031-04-01'));
        $this->assertNull(ap_summary_build('2031-02'), 'prázdný měsíc = žádný návrh');
        $b = ap_summary_build('2031-03');
        $this->assertSame('Co se v domě udělalo v březnu 2031', $b['title']);
        $this->assertStringContainsString('- Vyměněná žárovka AP', $b['body']);
        $this->assertStringContainsString('Revize elektro AP (12. 3. 2031)', $b['body']);
        $s = ap_summary('2031-03');
        $this->assertSame(0, (int) $s['post_id']);
        // Uhlazení: bez nastavené AI chyba a příznak zůstane; na ukázce bez volání AI, jednou za měsíc.
        $this->assertNotNull(ap_summary_polish('2031-03'));
        $this->assertSame(0, (int) ap_summary('2031-03')['ai_used']);
        $GLOBALS['DEMO'] = true;
        $this->assertNull(ap_summary_polish('2031-03'));
        $this->assertSame(1, (int) ap_summary('2031-03')['ai_used']);
        $this->assertSame('Text už jednou AI uhladila. Další úpravy prosím udělejte ručně.', ap_summary_polish('2031-03'));
        unset($GLOBALS['DEMO']);
        ap_summary_save('2031-03', 'Březen v domě', "Upravený text.\n- Vyměněná žárovka AP");
        $admin = one("SELECT * FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        $pid = ap_summary_publish('2031-03', $admin);
        $this->ids['posts'][] = $pid;
        $post = one('SELECT * FROM posts WHERE id = ?', [$pid]);
        $this->assertSame('Březen v domě', $post['title']);
        $this->assertSame('residents', $post['visibility']);
        $this->assertSame(0, ap_summary_publish('2031-03', $admin), 'podruhé ne');
        $this->assertNotNull($t);
    }

    public function testSummarySkipAndDashboardCard(): void
    {
        $this->ins('maintenance', ['title' => 'Revize AP karta', 'contractor' => '', 'interval_months' => 12, 'last_date' => '2031-08-03', 'next_date' => '2032-08-03']);
        $this->assertNotNull(ap_summary_pending('2031-09-02'));
        ap_summary_skip('2031-08');
        $this->assertNull(ap_summary_pending('2031-09-02'));
        $html = ap_dashboard_html();
        $this->assertStringContainsString('Co je potřeba', $html);
        $this->assertStringContainsString('/admin/autopilot', $html);
    }

    public function testEditionAndWiring(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['autopilot'][0]);
        $this->assertNull(plan_feature_for('/admin/autopilot'), 'přehled je ve všech edicích');
        $this->assertSame('autopilot', plan_feature_for('/admin/autopilot/email'));
        $this->assertSame('autopilot', plan_feature_for('/admin/autopilot/akce'));
        $this->assertContains(['ready' => 'ap_ready', 'tables' => ['ap_state', 'ap_summaries']], $GLOBALS['EXT_BACKUP']);
        $this->assertContains('ap_daily', $GLOBALS['EXT_DAILY']);
        $this->assertContains('ap_dashboard_html', $GLOBALS['EXT_DASHBOARD']);
        $root = dirname(__DIR__, 2);
        $r = (string) file_get_contents($root . '/app/ext/routes_autopilot.php');
        $this->assertSame(substr_count($r, 'function ()'), substr_count($r, 'require_admin();'), 'každá adresa jen pro správce (komise jen čte)');
        foreach (glob($root . '/app/views/ext/autopilot/*.php') as $f) {
            $v = (string) file_get_contents($f);
            $this->assertSame(substr_count($v, '<form'), substr_count($v, 'csrf_field()'), basename($f));
            $this->assertStringNotContainsString('style=', $v, 'CSP: žádné vložené styly');
        }
        $this->assertStringContainsString("'/admin/autopilot', '/admin/autopilot/rok', '/admin/prehled-spravy'", (string) file_get_contents($root . '/app/lib.php'), 'v menu Přehled, Rok výboru jako záložka');
        $this->assertSame('prehled', admin_area_of('/admin/autopilot'));
        $this->assertStringContainsString("isset(\$_GET['autopilot'])", (string) file_get_contents($root . '/app/routes_admin.php'));
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFreeEditionOverviewWithoutActions(): void
    {
        $old = pq("SELECT billing, plan, paid_until, trial_ends FROM tenants WHERE slug = 'dum'")->fetch(\PDO::FETCH_ASSOC);
        pq("UPDATE tenants SET billing = 1, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $m = 0;
        try {
            $this->assertSame('free', plan_edition());
            $this->assertFalse(ap_on());
            q("INSERT INTO maintenance (title, contractor, interval_months, next_date) VALUES ('Revize Zdarma AP', '', 12, '2026-11-01')");
            $m = (int) db()->lastInsertId();
            $keys = array_column(ap_items(self::TODAY), 'key');
            $this->assertContains('rev:' . $m, $keys, 'revize jsou od 12/2026 i v edici Zdarma – přehled je ukazuje');
            $this->assertSame(0, ap_daily(self::TODAY), 'týdenní e-mail jen ve Standardu');
            $this->assertFalse(ap_calendar_pending(self::TODAY));
            $this->assertNull(ap_summary_pending(self::TODAY));
        } finally {
            q('DELETE FROM maintenance WHERE id = ?', [$m]);
            pq('UPDATE tenants SET billing = ?, plan = ?, paid_until = ?, trial_ends = ? WHERE slug = ?', [$old['billing'], $old['plan'], $old['paid_until'], $old['trial_ends'], 'dum']);
        }
    }

    public function testMonthlyAiBriefOncePerMonthWithoutApiOnDemo(): void
    {
        $this->ins('maintenance', ['title' => 'Revize kotle AP', 'contractor' => '', 'interval_months' => 12, 'next_date' => '2026-11-10']);
        $this->assertFalse(ap_brief_on(), 'bez nastavené AI není');
        $this->assertArrayHasKey('error', ap_brief_make(self::TODAY));
        $GLOBALS['DEMO'] = true;
        $this->assertTrue(ap_brief_on());
        $input = ap_brief_input(ap_items(self::TODAY));
        $this->assertStringContainsString('[Po termínu]', $input);
        $this->assertStringContainsString('Revize kotle AP', $input);
        $this->assertStringNotContainsString('@', $input, 'AI nedostane e-maily');
        $r = ap_brief_make(self::TODAY);
        $this->assertStringContainsString('Revize kotle AP', $r['text']);
        $this->assertStringContainsString('Ukázka', $r['text'], 'ukázka bez volání AI');
        $this->assertSame(['skip' => 'done'], ap_brief_make(self::TODAY), 'jednou za měsíc');
        $this->assertNotNull(ap_brief('2026-11-30'), 'platí celý měsíc');
        $this->assertNull(ap_brief('2026-12-01'), 'nový měsíc = nové doporučení');
        ap_daily('2026-12-01');
        $this->assertNotNull(ap_brief('2026-12-01'), 'denní běh prvního dne v měsíci ho připraví sám');
        $this->assertSame('2026-12', json_decode(setting('ap_brief'), true)['month']);
        // Starší týdenní záznam (klíč week) už neplatí a nespadne na něm stránka.
        ap_setting_save('ap_brief', json_encode(['week' => '2026-49', 'text' => 'staré', 'at' => '2026-12-01 08:00', 'n' => 1]));
        $this->assertNull(ap_brief('2026-12-02'));
        ap_setting_save('ap_ai_brief', '0');
        $this->assertFalse(ap_brief_on(), 'výbor ho může vypnout');
    }

    public function testBriefOnPage(): void
    {
        $GLOBALS['DEMO'] = true;
        $this->ins('maintenance', ['title' => 'Revize komína AP', 'contractor' => '', 'interval_months' => 12, 'next_date' => '2026-11-10']);
        ap_brief_make(date('Y-m-d'));
        $items = ap_items();
        $counts = ap_counts($items);
        [$on, $ro, $calendarYear, $summary, $weekly, $ticketDays, $brief, $briefOn, $briefSet] = [true, false, 0, null, true, 7, ap_brief(), true, true];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/autopilot/index.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Doporučení na tento měsíc', $html);
        $this->assertStringContainsString('Je zdarma a kredit služeb nečerpá', (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/autopilot/index.php'));
        $this->assertStringContainsString('class="ai-tag">AI<', $html);
        $this->assertStringContainsString('name="brief"', $html, 'přepínač v nastavení');
    }

    /** Oprava: doporučení AI ukazovalo hvězdičky (**tučně**) místo tučného písma. */
    public function testBriefAndAiSummaryRenderBold(): void
    {
        $this->assertStringContainsString('<strong>Zajistit shromáždění.</strong>', format_text('1. **Zajistit shromáždění.** Termín zatím chybí.'));
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString("format_text(\$brief['text'])", (string) file_get_contents($root . '/app/views/ext/autopilot/index.php'));
        $this->assertStringContainsString("format_text((string) \$s['summary'])", (string) file_get_contents($root . '/app/views/ext/aidoc/page.php'));
    }

    public function testJmhzMonthlyReminderOnlyWhenRewardsPaid(): void
    {
        $find = fn(string $today) => array_values(array_filter(ap_items($today), fn($it) => str_starts_with($it['key'], 'jmhz:')));
        $this->assertSame([], $find('2026-12-05'), 'bez zaškrtnutí nic');
        ap_setting_save('ap_jmhz', '1');
        $it = $find('2026-12-05');
        $this->assertCount(1, $it);
        $this->assertSame('jmhz:2026-11', $it[0]['key']);
        $this->assertSame('2026-12-20', $it[0]['due']);
        $this->assertStringContainsString('listopad 2026', $it[0]['title']);
        $this->assertSame('late', $find('2026-12-21')[0]['level'], 'po 20. dni je po termínu');
        $this->assertTrue(ap_set_state('jmhz:2026-11', 'done', '2026-11', 'Test', '2026-12-05'));
        $this->assertSame([], $find('2026-12-06'), 'vyřízeno za listopad');
        $this->assertSame('jmhz:2026-12', $find('2027-01-03')[0]['key'], 'další měsíc znovu');
        $this->assertSame([], $find('2026-03-05'), 'před spuštěním JMHZ (1. 4. 2026) nic');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/autopilot/index.php');
        $this->assertStringContainsString('name="jmhz"', $view);
    }

    public function testHeatingOver70kwInCatalog(): void
    {
        $c = revize_catalog();
        $this->assertSame(60, $c['vytapeni-70kw'][2]);
        $this->assertStringContainsString('38/2022', $c['vytapeni-70kw'][3]);
    }
}
