<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Úpravy části pro obyvatele po průchodu webem (12/2026): dokumenty, hledání, platby, hlasování,
 * hlášení na úvodní stránce, termíny, žádost o změnu telefonu a překlady.
 */
final class ResidentUsabilityTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** Vykreslí šablonu s danými proměnnými (bez layoutu). */
    private static function view(string $view, array $data): string
    {
        return (function () use ($view, $data) {
            extract($data);
            ob_start();
            require ResidentUsabilityTest::root() . '/app/views/' . $view . '.php';
            return (string) ob_get_clean();
        })();
    }

    private static function signIn(int $id): void
    {
        $u = one('SELECT * FROM users WHERE id = ?', [$id]);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    private static function residentId(): int
    {
        return (int) val("SELECT id FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1");
    }

    // ---------- 1. Dokumenty ----------

    public function testDocumentNameIsLinkAndDownloadHasBigLabelledTarget(): void
    {
        $html = self::view('_doclist', ['docs' => [['id' => 7, 'title' => 'Stanovy', 'original_name' => 'stanovy.pdf', 'filename' => str_repeat('a', 32) . '.pdf',
            'doc_date' => '2023-05-24', 'size' => 1000, 'unit_id' => null, 'visibility' => 'public']]]);
        // Název je uvnitř téhož odkazu jako štítek PDF (náhled).
        $this->assertMatchesRegularExpression('~<a class="doc" href="[^"]*/soubor/7\?nahled">\s*<span class="doc-ext">PDF</span>\s*<span class="doc-main"><span class="doc-title">Stanovy</span>~', $html);
        $this->assertMatchesRegularExpression('~<a class="doc-dl"[^>]*aria-label="Stáhnout soubor: Stanovy"~', $html);
        $css = (string) file_get_contents(self::root() . '/assets/style.css');
        $this->assertMatchesRegularExpression('~\.doc-dl \{[^}]*min-width: 44px; min-height: 44px;~', $css);
        $this->assertMatchesRegularExpression('~\.doc-title \{[^}]*color: var\(--primary\); text-decoration: underline~', $css, 'název vypadá jako odkaz');
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $this->assertNotSame('Stáhnout soubor: Stanovy', t('Stáhnout soubor: Stanovy', $lang), $lang);
        }
    }

    // ---------- 2. Hledání ----------

    public function testSnippetHasNoFormattingMarks(): void
    {
        $out = search_snippet("## Oprava\nPlánuje se **výměna vstupních dveří** a\n- nové schránky", ['dveri']);
        $this->assertSame('Oprava Plánuje se výměna vstupních <mark>dveří</mark> a nové schránky', $out);
        $this->assertSame('3 - 2 je 1 a 2*3 je 6', search_plain('3 - 2 je 1 a 2*3 je 6'), 'pomlčka a hvězdička v běžném textu zůstávají');
    }

    public function testStems(): void
    {
        $this->assertSame(['brigad', 'briga'], search_stems('brigada'));
        $this->assertSame(['dver'], search_stems('dvere'), 'kmen má aspoň 4 písmena');
        $this->assertSame([], search_stems('dum'));
        $this->assertSame([], search_stems('voda'));
    }

    public function testSearchToleratesWordFormsAndKeepsExactFirst(): void
    {
        $ids = [];
        foreach ([['Kvakobrigádu chystáme na sobotu', 'Sejdeme se u vchodu.'], ['Úklid dvora', 'Opravíme také **kvakodveří** do sklepa.'], ['Kvakoškola', 'x'], ['Kvakoškolu otevíráme', 'x']] as [$title, $body]) {
            q("INSERT INTO posts (title, body, visibility, published_at) VALUES (?,?,'public',date('now','localtime','-1 day'))", [$title, $body]);
            $ids[] = (int) db()->lastInsertId();
        }
        try {
            $titles = fn(array $g) => array_map(fn($r) => $r[0], $g['aktuality'][1] ?? []);
            // Bez háčků a čárek fungovalo už dřív.
            $this->assertSame(['Kvakobrigádu chystáme na sobotu'], $titles(site_search('kvakobrigadu')));
            // Jiný tvar slova: přesně se nenajde nic, kmen „kvakobrigad“ ano.
            $used = [];
            $this->assertSame(['Kvakobrigádu chystáme na sobotu'], $titles(site_search('kvakobrigada', $used)));
            $this->assertContains('kvakobrigad', $used, 'kmen se vrací ke zvýraznění');
            $g = site_search('kvakodvere');
            $this->assertSame(['Úklid dvora'], $titles($g));
            $this->assertStringNotContainsString('*', $g['aktuality'][1][0][2], 'úryvek bez hvězdiček');
            $this->assertStringContainsString('<mark>kvakodve', $g['aktuality'][1][0][2]);
            // Přesný nález existuje → hledání se nerozšiřuje o jiné tvary.
            $this->assertSame(['Kvakoškola'], $titles(site_search('kvakoskola')));
            // Žádný přesný nález → oba tvary.
            $this->assertEqualsCanonicalizing(['Kvakoškola', 'Kvakoškolu otevíráme'], $titles(site_search('kvakoskoly')));
            // Kmen se hledá jen na začátku slova a krátká slova se nezkracují.
            $this->assertSame([], site_search('akobrigada'));
            $this->assertSame([], site_search('zzqqxx'));
        } finally {
            q('DELETE FROM posts WHERE id IN (' . implode(',', $ids) . ')');
        }
    }

    /** Hlasování a ankety v hledání: stejná pravidla jako na stránkách /hlasovani a /ankety. */
    private static function seedPolls(): void
    {
        $day = fn(int $d) => date('Y-m-d', time() + $d * 86400);
        q('INSERT INTO polls (title, body, opens_at, closes_at, online, published) VALUES (?,?,?,?,1,1)', ['Mrkvosad probíhá', 'Text', $day(-2), $day(5)]);
        q('INSERT INTO poll_items (poll_id, question, sort) VALUES (?,?,0)', [(int) db()->lastInsertId(), 'Souhlasíte s mrkvosadem?']);
        q('INSERT INTO polls (title, body, opens_at, closes_at, online, published) VALUES (?,?,?,?,1,1)', ['Mrkvosad chystaný', 'Text', $day(3), $day(9)]);
        q("INSERT INTO surveys (title, body, closes_at, anonymous, published, created_at) VALUES ('Anketa mrkvosad', 'Kdy?', '', 1, 1, datetime('now','localtime'))");
        q('INSERT INTO survey_options (survey_id, label, sort) VALUES (?,?,0)', [(int) db()->lastInsertId(), 'V sobotu']);
        q("INSERT INTO surveys (title, body, closes_at, anonymous, published, created_at) VALUES ('Anketa mrkvosad koncept', '', '', 1, 0, datetime('now','localtime'))");
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnonymousDoesNotSearchPollsAndSurveys(): void
    {
        self::seedPolls();
        $g = site_search('mrkvosad');
        $this->assertArrayNotHasKey('hlasovani', $g);
        $this->assertArrayNotHasKey('ankety', $g);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResidentSearchesOpenPollsAndPublishedSurveys(): void
    {
        self::seedPolls();
        self::signIn(self::residentId());
        $g = site_search('mrkvosad');
        $this->assertSame(['Mrkvosad probíhá'], array_column($g['hlasovani'][1], 0), 'připravované hlasování obyvatel nevidí');
        $this->assertMatchesRegularExpression('~^/hlasovani/\d+$~', $g['hlasovani'][1][0][1]);
        $this->assertSame(['Anketa mrkvosad'], array_column($g['ankety'][1], 0), 'nezveřejněná anketa se nehledá');
        $this->assertMatchesRegularExpression('~^/ankety#a\d+$~', $g['ankety'][1][0][1]);
        $this->assertArrayHasKey('ankety', site_search('sobotu'), 'hledá se i v možnostech ankety');
        // Schovaná část webu se nehledá.
        meter_setting('hidden_features', 'hlasovani,ankety');
        $g = site_search('mrkvosad');
        $this->assertArrayNotHasKey('hlasovani', $g);
        $this->assertArrayNotHasKey('ankety', $g);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminSearchesPlannedPollsToo(): void
    {
        self::seedPolls();
        self::signIn((int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1"));
        $this->assertEqualsCanonicalizing(['Mrkvosad probíhá', 'Mrkvosad chystaný'], array_column(site_search('mrkvosad')['hlasovani'][1], 0));
    }

    public function testSectionLinksForAnonymous(): void
    {
        $this->assertSame([['Dokumenty', '/dokumenty']], search_section_matches('dokumenty'));
        $this->assertSame([['Dokumenty', '/dokumenty']], search_section_matches('Dokumentů'), 'jiný tvar slova');
        $this->assertSame([], search_section_matches('rezervace'), 'část jen pro přihlášené nepřihlášenému nenabízíme');
        $this->assertSame([], search_section_matches('do'), 'příliš krátké');
        $this->assertSame([], search_section_matches('kvakobrigada'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSectionLinksRespectHiddenFeatures(): void
    {
        self::signIn(self::residentId());
        $this->assertSame([['Rezervace', '/rezervace']], search_section_matches('rezervace'));
        $this->assertSame([['Závady a požadavky', '/zavady']], search_section_matches('zavady'));
        $this->assertSame([['Hlasování', '/hlasovani']], search_section_matches('hlasování'));
        $this->assertContains(['Kontakty', '/kontakty'], search_sections());
        meter_setting('hidden_features', 'rezervace,kontakty');
        $this->assertSame([], search_section_matches('rezervace'));
        $this->assertNotContains(['Kontakty', '/kontakty'], search_sections());
        $this->assertSame([['Závady a požadavky', '/zavady']], search_section_matches('závady'));
    }

    public function testEmptySearchPageGivesGuidanceAndSectionLink(): void
    {
        $html = self::view('search', ['q' => 'dokumenty zzqq', 'groups' => [], 'terms' => ['dokumenty', 'zzqq'], 'mark' => ['dokumenty', 'zzqq'],
            'goto' => [['Dokumenty', '/dokumenty']], 'sections' => [['Aktuality', '/aktuality'], ['Kontakty', '/kontakty']]]);
        $this->assertStringContainsString('Nic jsme nenašli.', $html);
        $this->assertStringContainsString('Zkuste kratší slovo', $html);
        $this->assertMatchesRegularExpression('~Přejít na:</span> <a class="btn btn-small" href="[^"]*/dokumenty">Dokumenty</a>~', $html);
        $this->assertMatchesRegularExpression('~<ul class="search-sections"><li><a href="[^"]*/aktuality">Aktuality</a></li><li><a href="[^"]*/kontakty">Kontakty</a>~', $html);
        // S výsledky se rada neukazuje.
        $html = self::view('search', ['q' => 'stanovy', 'groups' => ['dokumenty' => ['Dokumenty', [['Stanovy', '/soubor/1', '', '', 10]], 1]], 'terms' => ['stanovy']]);
        $this->assertStringNotContainsString('Zkuste kratší slovo', $html);
        $this->assertStringNotContainsString('Přejít na:', $html);
    }

    // ---------- 3. Platby ----------

    public function testPaymentsShowCopyableDataNextToQrAndReasonNextToAmount(): void
    {
        $unit = one('SELECT * FROM units ORDER BY id LIMIT 1');
        $row = $unit + ['prescribed' => 4250.0, 'balance' => -1250.5, 'bank' => 0.0, 'vs' => '48-01', 'as_of' => '2026-11-30', 'account_note' => 'Chybí záloha za říjen.',
            'qr_debt' => '<svg class="qr" data-test="debt"></svg>', 'qr_month' => '<svg class="qr" data-test="month"></svg>'];
        $html = self::view('payments', ['rows' => [$row], 'hasUnits' => true]);
        // Popisky jsou nadpisy, ne „tlačítka“ pod kódem.
        $this->assertStringContainsString('<h3>Doplatit nedoplatek</h3>', $html);
        $this->assertStringContainsString('<h3>Zaplatit měsíční zálohu</h3>', $html);
        $this->assertStringNotContainsString('<small>Doplatit nedoplatek</small>', $html);
        // Údaje, které QR kóduje (account_qr): symbol jen z číslic, částky nedoplatku a zálohy.
        $this->assertSame(2, substr_count($html, 'data-copy="4801"'));
        $this->assertStringContainsString('data-copy="1250,50"', $html);
        $this->assertStringContainsString('data-copy="4250,00"', $html);
        $this->assertSame(2, substr_count($html, 'data-copy="' . e(setting('account')) . '"'));
        $this->assertSame(6, substr_count($html, '>Zkopírovat</button>'));
        // Důvod (poznámka z účetnictví) je hned u částky, ne až pod QR kódy.
        $this->assertMatchesRegularExpression('~nedoplatek 1\x{a0}250,50\x{a0}Kč</strong><span class="pay-reason" translate="no">Chybí záloha za říjen\.</span></dd>~u', $html);
        $this->assertLessThan(strpos($html, 'class="pay"'), strpos($html, 'Chybí záloha za říjen.'));
        $this->assertStringNotContainsString('<p class="hint" translate="no">', $html);

        // Bez QR (vyrovnáno, bez předpisu) zůstává účet a symbol v přehledu a tlačítka se neukazují.
        $html = self::view('payments', ['rows' => [['balance' => 0.0, 'prescribed' => 0.0, 'qr_debt' => '', 'qr_month' => '', 'account_note' => ''] + $row], 'hasUnits' => true]);
        $this->assertStringNotContainsString('data-copy', $html);
        $this->assertStringContainsString('<dt>Variabilní symbol</dt><dd><code>48-01</code></dd>', $html);
        $this->assertStringContainsString('data-copy', (string) file_get_contents(self::root() . '/assets/app.js'), 'kopírování obsluhuje assets/app.js');
    }

    // ---------- 4. Hlasování ----------

    public function testPollBodyLinksDocuments(): void
    {
        $poll = ['id' => 1, 'body' => 'Hlasování mimo zasedání (per rollam). Podklady a nabídky dodavatelů jsou v dokumentech.', 'event_id' => null];
        $html = poll_body_html($poll);
        $this->assertMatchesRegularExpression('~jsou <a href="[^"]*/dokumenty">v dokumentech</a>\.</p>$~', $html);
        $this->assertSame(['/dokumenty', 'Dokumenty'], poll_materials($poll));
        $this->assertSame(1, substr_count(poll_body_html(['body' => 'Vše je v dokumentech. Opravdu v dokumentech.', 'event_id' => null]), '<a '), 'jen první zmínka');
        $this->assertStringNotContainsString('<a ', poll_body_html(['body' => 'Podklady pošleme e-mailem.', 'event_id' => null]));

        // Hlasování k termínu, který má přiložené podklady → odkaz vede na termín.
        q("INSERT INTO events (title, event_date) VALUES ('Shromáždění test podkladů', date('now','localtime','+20 day'))");
        $eventId = (int) db()->lastInsertId();
        q("INSERT INTO documents (title, category, filename, original_name, visibility) VALUES ('Nabídka dveří', 'nabidky', ?, 'nabidka.pdf', 'public')", [str_repeat('b', 32) . '.pdf']);
        $docId = (int) db()->lastInsertId();
        $before = setting('hidden_features');
        try {
            $this->assertSame(['/dokumenty', 'Dokumenty'], poll_materials(['event_id' => $eventId]), 'termín bez podkladů');
            q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [$eventId, $docId]);
            $this->assertSame(['/terminy/' . $eventId, 'Podklady u termínu shromáždění'], poll_materials(['event_id' => $eventId]));
            $this->assertStringContainsString('/terminy/' . $eventId . '">v dokumentech</a>', poll_body_html(['body' => 'Podklady jsou v dokumentech.', 'event_id' => $eventId]));
            // Dokumenty schované v Nastavení → Menu: žádný odkaz.
            meter_setting('hidden_features', 'dokumenty');
            $this->assertNull(poll_materials($poll));
            $this->assertStringNotContainsString('<a ', poll_body_html($poll));
        } finally {
            meter_setting('hidden_features', $before);
            q('DELETE FROM event_documents WHERE event_id = ?', [$eventId]);
            q('DELETE FROM documents WHERE id = ?', [$docId]);
            q('DELETE FROM events WHERE id = ?', [$eventId]);
        }
    }

    public function testPollPageSaysVoteCannotBeChangedAndExplainsPerRollam(): void
    {
        $poll = ['id' => 5, 'title' => 'Výměna dveří', 'body' => 'Podklady jsou v dokumentech.', 'opens_at' => date('Y-m-d', time() - 86400), 'closes_at' => date('Y-m-d', time() + 86400),
            'online' => 1, 'published' => 1, 'event_id' => null];
        $unit = one('SELECT * FROM units ORDER BY id LIMIT 1');
        $items = [['id' => 11, 'question' => 'Souhlasíte?']];
        $data = ['poll' => $poll, 'state' => 'open', 'items' => $items, 'mine' => [$unit], 'errors' => [], 'results' => ['voted' => 1, 'units' => [1, 2]], 'showResults' => false];
        $voted = self::view('poll', $data + ['myVotes' => [$unit['id'] => [11 => ['choice' => 'yes', 'voted_at' => date('Y-m-d H:i:s'), 'voter' => 'Jan Test']]]]);
        $this->assertStringContainsString('Odhlasováno', $voted);
        $this->assertStringContainsString('Hlas už na webu změnit nejde. Pokud jste se spletli, napište výboru – opravu může provést jen on.', $voted);
        $this->assertStringContainsString('<span>· hlasování mimo zasedání (per rollam)</span>', $voted);
        $this->assertStringContainsString('/dokumenty">v dokumentech</a>', $voted);
        // Před hlasováním se věta o odeslaném hlasu neukazuje (platí upozornění u tlačítka).
        $before = self::view('poll', $data + ['myVotes' => []]);
        $this->assertStringNotContainsString('Hlas už na webu změnit nejde', $before);
        $this->assertStringContainsString('Po odeslání už hlas na webu nezměníte – opravu může provést jen výbor.', $before);
        // Hlasování na shromáždění není „per rollam“.
        $meeting = self::view('poll', ['poll' => ['online' => 0] + $poll] + $data + ['myVotes' => []]);
        $this->assertStringNotContainsString('per rollam', $meeting);
        $this->assertStringContainsString('<span>· hlasuje se na shromáždění</span>', $meeting);
        // Skutečnost, o kterou se věta opírá: druhý hlas za jednotku web odmítne (app/routes_extra.php).
        $this->assertStringContainsString("'Za tuto jednotku už bylo odhlasováno. Opravu může provést jen výbor.'", (string) file_get_contents(self::root() . '/app/routes_extra.php'));
    }

    // ---------- 5. Hlášení na úvodní stránce ----------

    public function testTicketPlural(): void
    {
        $f = fn(int $n) => ticket_plural($n, 'nové', 'nová', 'nových');
        $this->assertSame(['1 nové', '2 nová', '4 nová', '5 nových', '12 nových'], [$f(1), $f(2), $f(4), $f(5), $f(12)]);
    }

    public function testHomeTicketLineReflectsRealStatusesAndLatestCommitteeAction(): void
    {
        ticket_ready();
        $uid = (int) val("SELECT id FROM users WHERE role = 'resident' AND active = 1 AND id NOT IN (SELECT user_id FROM tickets WHERE user_id IS NOT NULL) ORDER BY id DESC LIMIT 1");
        $this->assertGreaterThan(0, $uid);
        $admin = ['id' => (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1"), 'name' => 'Jana Výborová'];
        $me = ['id' => $uid, 'name' => 'Obyvatel'];
        $new = function (string $status, string $subject) use ($uid): int {
            q('INSERT INTO tickets (user_id, subject, location, body, status) VALUES (?,?,?,?,?)', [$uid, $subject, 'sklep', 'Popis', $status]);
            return (int) db()->lastInsertId();
        };
        $ids = [];
        try {
            $this->assertSame([], ticket_home_items($uid));
            // Právě nahlášeno: stav „Nová“ – výbor na tom ještě nepracuje.
            $ids[] = $a = $new('new', 'Nesvítí světlo');
            ticket_log_add($a, 'created', '', $me);
            $this->assertSame([['Vaše hlášení', '1 nové – čeká na výbor', '/zavady', false]], ticket_home_items($uid));
            $ids[] = $b = $new('in_progress', 'Kape voda');
            $this->assertSame('1 nové – čeká na výbor, 1 se řeší', ticket_home_items($uid)[0][1]);
            $ids[] = $new('new', 'Rozbitý zvonek');
            $this->assertSame('2 nová – čeká na výbor, 1 se řeší', ticket_home_items($uid)[0][1]);
            $this->assertCount(1, ticket_home_items($uid), 'vlastní založení hlášení není novinka od výboru');

            // Změna stavu výborem.
            ticket_log_add($b, 'status', 'Řeší se', $admin);
            $items = ticket_home_items($uid);
            $this->assertSame(['Výbor změnil stav Vašeho hlášení', 'Kape voda · řeší se · ' . cz_date(date('Y-m-d')), '/zavady#z' . $b, false], $items[1]);
            // Odpověď výboru má přednost jako novější; odkaz vede na konkrétní hlášení.
            ticket_log_add($a, 'msg_admin', 'Elektrikář přijde v úterý.', $admin);
            $items = ticket_home_items($uid);
            $this->assertSame(['Odpověď výboru na Vaše hlášení', 'Nesvítí světlo · ' . cz_date(date('Y-m-d')), '/zavady#z' . $a, false], $items[1]);
            // Vlastní odpověď obyvatele se jako novinka neukazuje – poslední je dál odpověď výboru.
            ticket_log_add($a, 'msg_author', 'Děkuji.', $me);
            $this->assertSame('Odpověď výboru na Vaše hlášení', ticket_home_items($uid)[1][0]);

            // Vše vyřešeno: řádek s počty zmizí, zůstane zpráva o vyřešení.
            q("UPDATE tickets SET status = 'done' WHERE user_id = ?", [$uid]);
            ticket_log_add($a, 'status', 'Vyřešeno', $admin);
            $this->assertSame([['Vaše hlášení je vyřešené', 'Nesvítí světlo · ' . cz_date(date('Y-m-d')), '/zavady#z' . $a, false]], ticket_home_items($uid));
            // Starší než 7 dní se už neukazuje.
            q('UPDATE ticket_log SET at = ? WHERE ticket_id IN (' . implode(',', $ids) . ')', [date('Y-m-d H:i:s', time() - 8 * 86400)]);
            $this->assertSame([], ticket_home_items($uid));
        } finally {
            q('DELETE FROM ticket_log WHERE ticket_id IN (' . implode(',', $ids ?: [0]) . ')');
            q('DELETE FROM tickets WHERE id IN (' . implode(',', $ids ?: [0]) . ')');
        }
        $this->assertStringContainsString('ticket_home_items(', (string) file_get_contents(self::root() . '/app/routes_public.php'), 'úvodní stránka bere text odsud');
        $this->assertStringNotContainsString('výbor na něm pracuje', (string) file_get_contents(self::root() . '/app/routes_public.php'));
    }

    public function testHomeTicketTextsAreTranslated(): void
    {
        $this->assertSame('1 new – waiting for the committee, 2 in progress', t('1 nové – čeká na výbor, 2 se řeší', 'en'));
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            foreach (['1 nové – čeká na výbor', '3 nová – čeká na výbor', '6 nových – čeká na výbor', '2 se řeší', '5 nových – čeká na výbor, 1 se řeší',
                'Odpověď výboru na Vaše hlášení', 'Vaše hlášení je vyřešené', 'Výbor změnil stav Vašeho hlášení'] as $text) {
                $this->assertNotSame($text, t($text, $lang), "$lang: $text");
            }
        }
    }

    // ---------- 6. Termíny ----------

    public function testOtherCalendarLinkIsNotInErrorColour(): void
    {
        $css = (string) file_get_contents(self::root() . '/assets/style.css');
        $this->assertSame(1, preg_match('~^\.cal-more > summary \{([^}]*)\}~m', $css, $m));
        $this->assertStringContainsString('color: var(--primary)', $m[1]);
        $this->assertStringNotContainsString('--accent', $m[1], 'barva --accent je cihlově červená a působila jako chyba');
    }

    // ---------- 7. Změna telefonu ----------

    public function testPhoneRequestFormExplainsBothWays(): void
    {
        $html = self::view('ext/zadosti/form', ['type' => 'telefon', 'fields' => zadost_fields('telefon'), 'units' => [], 'error' => '']);
        $this->assertMatchesRegularExpression('~Telefon si můžete změnit i sami na stránce <a href="[^"]*/muj-ucet">Můj účet</a> – tam se uloží hned\. Touto žádostí se stejné číslo u Vašeho účtu změní až po schválení výborem~', $html);
        $other = self::view('ext/zadosti/form', ['type' => 'adresa', 'fields' => zadost_fields('adresa'), 'units' => [], 'error' => '']);
        $this->assertStringNotContainsString('/muj-ucet', $other, 'věta je jen u žádosti o změnu telefonu');
        $this->assertStringNotContainsString('zadosti/nova/telefon', (string) file_get_contents(self::root() . '/app/views/account.php'), 'v Mém účtu se nic nemění');
        // Na čem věta stojí: schválená žádost zapisuje totéž pole jako Můj účet.
        $lib = (string) file_get_contents(self::root() . '/app/ext/zadosti_lib.php');
        $this->assertStringContainsString("q('UPDATE users SET phone = ? WHERE id = ?', [\$v['phone'], (int) \$z['user_id']]);", $lib);
    }

    // ---------- 8. Jazyky ----------

    public function testPageHelpSummaryIsTranslated(): void
    {
        $this->assertSame('Help for this page', t('Nápověda k této stránce', 'en'));
        $html = '<summary><svg class="icon"><path d="M0 0"/></svg> Nápověda k této stránce</summary><p class="muted">Něco nefunguje? <a href="/hlaseni">Napište podpoře webu</a>. Na dům, platby nebo opravy se ptejte výboru.</p>';
        $en = translate_html($html, 'en');
        $this->assertStringContainsString('</svg> Help for this page</summary>', $en);
        $this->assertStringContainsString('Something not working? <a href="/hlaseni">Write to website support</a>. For questions about the building', $en);
        foreach (['sk', 'uk', 'vi'] as $lang) {
            $this->assertNotSame('Nápověda k této stránce', t('Nápověda k této stránce', $lang), $lang);
            $this->assertNotSame('Nepovedlo se? Nápověda k této stránce', t('Nepovedlo se? Nápověda k této stránce', $lang), $lang);
        }
    }

    public function testMeterNamesInsideSentenceAreTranslated(): void
    {
        $head = 'Na dálku se odečítá: ';
        $tail = '. Spotřeba za měsíc je rozdíl stavů na konci měsíce a na konci předchozího měsíce.';
        $this->assertSame('Read remotely: Hot water, Heating (heat meter). The monthly consumption is the difference between the readings at the end of the month and at the end of the previous month.',
            t($head . 'Teplá voda, Teplo (měřič tepla)' . $tail, 'en'));
        foreach (['en', 'uk', 'vi'] as $lang) {
            foreach (READING_KINDS as $name) {
                $out = t($head . $name . $tail, $lang);
                $this->assertStringNotContainsString($name, $out, "$lang: $name");
            }
        }
        // Vložený údaj, který ve slovníku není (jméno, označení jednotky), zůstává beze změny.
        $this->assertSame('Unit 12A', t('Jednotka 12A', 'en'));
        $this->assertSame('Download file: Zápis ze schůze', t('Stáhnout soubor: Zápis ze schůze', 'en'));
        $this->assertSame('Petr, Jana', t_capture('Petr, Jana', lang_dictionary('en')));
        $this->assertSame('Gas, Electricity', t_capture('Plyn, Elektřina', lang_dictionary('en')));
        $this->assertSame('Plyn, Petr', t_capture('Plyn, Petr', lang_dictionary('en')), 'výčet se překládá jen celý');
    }

    public function testGreetingUsesVocativeOnlyInCzech(): void
    {
        $this->assertSame('Petře', greeting_name('Petr Novák', 'cs'));
        $this->assertSame('Petře', greeting_name('Petr Novák'), 'výchozí jazyk domu je čeština');
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $this->assertSame('Petr', greeting_name('Petr Novák', $lang), $lang);
            $this->assertSame('Jana', greeting_name(' Jana Dvořáková ', $lang), $lang);
        }
        $this->assertSame('Hello, Petr.', t('Dobrý den, ' . greeting_name('Petr Novák', 'en') . '.', 'en'));
        $this->assertStringContainsString('greeting_name(', (string) file_get_contents(self::root() . '/app/views/home.php'));
    }
}
