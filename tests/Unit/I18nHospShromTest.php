<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Překlad stránek Hospodaření, Účty domu, Shromáždění a Hlasování v sále: šablony se vykreslí s ukázkovými údaji
 * a přeloží stejně jako na webu (translate_html). Hlídá i texty skládané v PHP a popisky z knihoven, které statická
 * kontrola v I18nCoverageTest nevidí.
 */
final class I18nHospShromTest extends TestCase
{
    private const LANGS = ['en', 'sk', 'uk', 'vi'];
    /** Jazyky, ve kterých žádné české slovo nezůstává stejné (slovensky je řada slov shodná). */
    private const FOREIGN = ['en', 'uk', 'vi'];

    public static function setUpBeforeClass(): void
    {
        if (!defined('MAJORITY')) {
            $route = function (): void {};   // soubor tras: trasy se jen „zaregistrují“ naprázdno
            require_once dirname(__DIR__, 2) . '/app/routes_presence.php';
        }
    }

    private static function render(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    /** České texty, které po překladu do angličtiny zbyly (podle písmen s diakritikou; „Kč“ se nepočítá). */
    private static function czechLeft(string $html): array
    {
        preg_match_all('~>([^<>]+)<|\s(?:placeholder|aria-label|title|alt|data-confirm|data-label)="([^"]*)"~u', $html, $m);
        $left = [];
        foreach (array_merge($m[1], $m[2]) as $t) {
            $t = trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/[ěščřžýáíéůúťďňó]/iu', str_replace('Kč', '', $t))) {
                $left[] = $t;
            }
        }
        return $left;
    }

    private static function report(): array
    {
        return [
            'year' => 2025,
            'income' => ['zalohy' => 600000.0, 'fond' => 120000.0, 'jine' => 5000.0, 'total' => 725000.0, 'prescribed' => 610000.0],
            'expense' => ['source' => 'invoices', 'total' => 400000.0, 'unpaid' => 12000.0,
                'cats' => array_map(fn($l) => ['label' => $l, 'sum' => 50000.0], hosp_expense_cats())],
            'fund' => ['source' => 'plan', 'start' => 300000.0, 'contrib' => 120000.0, 'spent' => 80000.0, 'end' => 340000.0, 'monthly' => 10000.0,
                'repairs' => [['title' => 'Roof', 'cost' => 80000.0]]],
            'unit_totals' => ['debt' => -15000.0, 'debtors' => 3, 'over' => 2000.0],
            'accounts' => [['name' => 'Account A', 'complete' => false, 'start' => 100000.0, 'in' => 725000.0, 'out' => 400000.0, 'end' => 425000.0]],
            'budget' => ['has' => true, 'rows' => [
                ['kind' => 'income', 'key' => 'zalohy', 'label' => HOSP_INCOME['zalohy'], 'plan' => 600000.0, 'actual' => 600000.0, 'pct' => 100],
                ['kind' => 'expense', 'key' => 'sprava', 'label' => 'Správa', 'plan' => 50000.0, 'actual' => 50000.0, 'pct' => 100],
            ], 'totals' => ['income' => ['plan' => 600000.0, 'actual' => 600000.0], 'expense' => ['plan' => 50000.0, 'actual' => 50000.0]]],
            'units' => [
                ['name' => 'A/1', 'prescribed' => 3000.0, 'balance' => -500.0, 'stale' => true, 'as_of' => '2025-11-30'],
                ['name' => 'A/2', 'prescribed' => 3000.0, 'balance' => null, 'stale' => false, 'as_of' => ''],
                ['name' => 'A/3', 'prescribed' => 3000.0, 'balance' => 0.0, 'stale' => false, 'as_of' => ''],
            ],
        ];
    }

    public function testFinancePageIsFullyTranslated(): void
    {
        $compare = ['years' => [2024, 2025], 'rows' => [['label' => 'Energie', 'vals' => [2024 => 40000.0, 2025 => 50000.0], 'pct' => 25.0]],
            'expense' => ['label' => 'Výdaje celkem', 'vals' => [2024 => 380000.0, 2025 => 400000.0], 'pct' => 5.3],
            'income' => ['label' => 'Příjmy celkem', 'vals' => [2024 => 700000.0, 2025 => 725000.0], 'pct' => 3.6],
            'fund' => ['label' => 'Fond oprav k 31. 12.', 'vals' => [2024 => 300000.0, 2025 => 340000.0], 'pct' => 13.3]];
        foreach (['approved', 'closed', 'draft'] as $status) {
            $rec = ['status' => $status, 'approved_on' => '2026-05-03', 'closed_at' => '2026-04-01 10:00:00', 'comment' => 'Comment'];
            $html = self::render('ext/hospodareni/public', ['y' => 2025, 'rec' => $rec, 'r' => hosp_public(self::report()), 'years' => [2025, 2024],
                'bankPublic' => true, 'compare' => $compare]);
            $en = translate_html($html, 'en');
            $this->assertSame([], self::czechLeft($en), $status);
            foreach (self::LANGS as $lang) {
                $out = translate_html($html, $lang);
                $this->assertStringNotContainsString('Hospodaření za rok', $out, $lang);
                $this->assertStringNotContainsString('Nenahrazuje účetní závěrku', $out, $lang);
                $this->assertStringNotContainsString('Svůj vlastní stav plateb', $out, $lang);
            }
        }
        $this->assertStringContainsString('<h1>Finances for 2025</h1>', $en);
        $this->assertStringContainsString('<span>The committee has prepared the report for approval by the meeting.</span>', $en);
        $this->assertStringContainsString('<span class="dash-sub">3 units</span>', $en);
        $this->assertStringContainsString('<span>(3 units)</span>, total overpayments <strong>', $en);
        $this->assertStringContainsString('Income: Owners’ payments (advances and charges)', $en);
        $this->assertStringContainsString('Expense: Management', $en);
        $this->assertStringContainsString("Roof – <span>80\u{a0}000\u{a0}Kč</span> (plan)", $en);   // částka je vlastní uzel, pevné mezery zůstávají
        $this->assertStringContainsString("Of which unpaid as of 31. 12.: <span>12\u{a0}000\u{a0}Kč</span>.", $en);
        $this->assertStringContainsString("based on the current monthly advances: <span>610\u{a0}000\u{a0}Kč</span>. If the advances changed during the year", $en);
        // ukrajinsky se počet píše tak, aby nezáležel na tvaru slova (21 квартира × 5 квартир)
        $this->assertStringContainsString('<span>(квартир: 3)</span>', translate_html($html, 'uk'));
        $this->assertStringContainsString('The change is the difference of 2025 compared with 2024.', $en);
        $this->assertStringContainsString('<td class="cmp-label">Repair fund as of 31. 12.</td>', $en);
        $this->assertStringContainsString('data-label="Change"', $en);
        // česky se nemění nic
        $this->assertSame($html, translate_html($html, 'cs'));
        $rec['status'] = 'approved';
        $approved = translate_html(self::render('ext/hospodareni/public', ['y' => 2025, 'rec' => $rec, 'r' => hosp_public(self::report()), 'years' => [2025]]), 'en');
        $this->assertStringContainsString('<span>The report was approved by the meeting on 3. 5. 2026.</span> You will find your own payment status under <a', $approved);
        $this->assertStringContainsString('The report is compiled from the website’s data as of 1. 4. 2026. It does not replace', $approved);
    }

    /** Část jen pro správu (stav jednotlivých bytů) a ostatní varianty zprávy – šablonu sdílí administrace. */
    public function testReportVariantsAreTranslated(): void
    {
        $r = self::report();
        $r['expense']['source'] = 'bank';
        $r['fund']['source'] = 'bank';
        $r['unit_totals']['debtors'] = 1;
        $rec = ['status' => 'draft', 'approved_on' => '', 'closed_at' => '', 'comment' => ''];
        $html = self::render('ext/hospodareni/_report', ['r' => $r, 'rec' => $rec, 'showUnits' => true]);
        $en = translate_html($html, 'en');
        $this->assertSame([], self::czechLeft($en));
        $this->assertStringContainsString('outgoing bank payments', $en);
        $this->assertStringContainsString('according to the fund account', $en);
        $this->assertStringContainsString('<span>(1 unit)</span>', $en);
        $this->assertStringContainsString('unknown', $en);
        $this->assertStringContainsString('(records as of 30. 11. 2025)', $en);
        $this->assertStringContainsString('The report is compiled from the website’s data. It does not replace', $en);
        $r['fund']['source'] = '';
        $r['unit_totals']['debtors'] = 7;
        $en = translate_html(self::render('ext/hospodareni/_report', ['r' => $r, 'rec' => $rec, 'showUnits' => false]), 'en');
        $this->assertSame([], self::czechLeft($en));
        $this->assertStringContainsString('not set up', $en);
        $this->assertStringContainsString('The repair fund is not set up on the website.', $en);
        $this->assertStringContainsString('<span class="dash-sub">7 units</span>', $en);
    }

    public function testLibraryLabelsAreTranslated(): void
    {
        $labels = array_merge(array_values(HOSP_INCOME), array_values(HOSP_EXPENSE_FALLBACK), array_values(hosp_expense_cats()),
            ['Platba vlastníka', 'Ostatní příjem', 'Výdaj bez přiřazené faktury', 'Faktura dodavatele', 'Výdaje celkem', 'Příjmy celkem', 'Fond oprav k 31. 12.',
                'faktury podle data vystavení', 'odchozí platby z banky', 'podle účtu fondu', 'podle Plánu oprav', 'není nastaven', '(podle nastaveného měsíčního příspěvku)',
                'Otevřít – hlasování a program', 'Program, podklady a účast', 'Program a podklady', 'Zdržuji se', 'Pro ✓', 'Proti ✓', 'Zdržuji se ✓',
                'Když do konce hlasování nic nezvolíte, počítáte se jako „zdržel se“.', 'Hospodaření za rok 2025', 'Účty domu', 'Hlasování v sále', 'Hospodaření', 'Výbor zatím žádnou zprávu o hospodaření nezveřejnil.',
                'Hlasovat v sále jde jen v den shromáždění.', 'Vyberte pro, proti, nebo zdržel se.',
                'O tomto návrhu se teď mobilem nehlasuje – hlasování ještě nezačalo, nebo už skončilo.',
                'Mobilem v sále hlasuje vlastník, kterého výbor v prezenci zapsal jako přítomného osobně s hlasováním mobilem.']);
        foreach (array_unique($labels) as $x) {
            foreach (self::LANGS as $lang) {
                $this->assertTrue(t($x, $lang) !== $x || ($lang === 'sk' && isset(lang_dictionary('sk')[$x])), "$lang: $x");
            }
        }
        // Popisky v knihovně se nesmějí změnit bez slovníku: test čte i zdroj.
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/hospucty_lib.php');
        foreach (['Platba vlastníka', 'Ostatní příjem', 'Výdaj bez přiřazené faktury', 'Faktura dodavatele', 'Fond oprav k 31. 12.'] as $x) {
            $this->assertStringContainsString("'$x'", $lib);
        }
        $lib = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/shromazdeni_lib.php');
        foreach (['O tomto návrhu se teď mobilem nehlasuje – hlasování ještě nezačalo, nebo už skončilo.',
            'Mobilem v sále hlasuje vlastník, kterého výbor v prezenci zapsal jako přítomného osobně s hlasováním mobilem.'] as $x) {
            $this->assertStringContainsString("'$x'", $lib);
        }
    }

    public function testBankAccountsPageIsFullyTranslated(): void
    {
        $accounts = [
            ['name' => 'Account A', 'kind' => 'main', 'balance' => 425000.5, 'balance_at' => '2026-03-31', 'in' => 9000.0, 'out' => 12345.6, 'rows' => [
                ['date' => '2026-03-15', 'amount' => 3000.0, 'label' => 'Platba vlastníka', 'detail' => ''],
                ['date' => '2026-03-14', 'amount' => 6000.0, 'label' => 'Ostatní příjem', 'detail' => ''],
                ['date' => '2026-03-12', 'amount' => -2345.6, 'label' => 'Výdaj bez přiřazené faktury', 'detail' => ''],
                ['date' => '2026-03-10', 'amount' => -5000.0, 'label' => 'Faktura dodavatele', 'detail' => 'Pojištění'],
                ['date' => '2026-03-09', 'amount' => -5000.0, 'label' => 'Supplier Ltd', 'detail' => 'Úklid'],
            ]],
            ['name' => 'Account B', 'kind' => 'fund', 'balance' => null, 'balance_at' => '', 'in' => 0.0, 'out' => 0.0, 'rows' => []],
        ];
        $months = [];
        for ($i = 12; $i >= 1; $i--) {
            $months[] = sprintf('2026-%02d', $i);
        }
        $html = self::render('ext/hospodareni/ucty', ['months' => $months, 'month' => '2026-03', 'accounts' => $accounts, 'years' => [2025]]);
        $en = translate_html($html, 'en');
        $this->assertSame([], self::czechLeft($en));
        $this->assertStringContainsString('selected>March 2026</option>', $en);
        $this->assertStringContainsString('Balance as of 31. 3. 2026: <strong>', $en);
        $this->assertStringContainsString('<span>March 2026</span>: income <strong>', $en);
        $this->assertStringContainsString('</strong>, expenses <strong>', $en);
        $this->assertStringContainsString('Supplier invoice <small class="muted">Insurance</small>', $en);
        $this->assertStringContainsString('← Finances for 2025', $en);
        foreach (self::LANGS as $lang) {
            $out = translate_html($html, $lang);
            foreach (['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'] as $mn) {
                $this->assertStringNotContainsString('>' . $mn . ' 2026<', $out, "$lang: $mn");
            }
            $this->assertStringNotContainsString('V tomto měsíci žádný pohyb.', $out, $lang);
        }
        $this->assertSame($html, translate_html($html, 'cs'));
        $empty = translate_html(self::render('ext/hospodareni/ucty', ['months' => [], 'month' => '', 'accounts' => [], 'years' => []]), 'en');
        $this->assertStringContainsString('There are no transactions on the accounts yet.', $empty);
    }

    public function testAssemblyListIsFullyTranslated(): void
    {
        $today = date('Y-m-d');
        $upcoming = [
            ['id' => 1, 'title' => 'Meeting 1', 'event_date' => $today, 'event_time' => '18:00', 'place' => 'Hall', 'rsvp' => 1],
            ['id' => 2, 'title' => 'Meeting 2', 'event_date' => '2099-05-03', 'event_time' => '', 'place' => '', 'rsvp' => 1],
            ['id' => 3, 'title' => 'Meeting 3', 'event_date' => '2099-06-03', 'event_time' => '', 'place' => '', 'rsvp' => 0],
        ];
        $past = [
            ['id' => 4, 'title' => 'Meeting 4', 'event_date' => '2025-05-03', 'results' => ['passed' => 2, 'failed' => 1], 'minutes' => true],
            ['id' => 5, 'title' => 'Meeting 5', 'event_date' => '2024-05-03', 'results' => ['passed' => 1, 'failed' => 0], 'minutes' => false],
            ['id' => 6, 'title' => 'Meeting 6', 'event_date' => '2023-05-03', 'results' => ['passed' => 0, 'failed' => 0], 'minutes' => true],
            ['id' => 7, 'title' => 'Meeting 7', 'event_date' => '2022-05-03', 'results' => ['passed' => 0, 'failed' => 0], 'minutes' => false],
        ];
        $html = self::render('ext/shromazdeni/resident_list', ['upcoming' => $upcoming, 'past' => $past]);
        // Datum a den v týdnu skládá web podle jazyka sám (month_name, weekday_name); tady jsou česky, proto se z kontroly vyjmou.
        $plain = (string) preg_replace('~<span class="event-month">[^<]*</span>|<p class="event-meta">[^<]*</p>~u', '', $html);
        $en = translate_html($plain, 'en');
        $this->assertStringContainsString('Open – voting and agenda', $en);
        $this->assertStringContainsString('Agenda, materials and attendance', $en);
        $this->assertStringContainsString('Agenda and materials', $en);
        $this->assertStringContainsString('<span class="thread-meta">3. května 2025 · 2 of 3 resolutions adopted · minutes published</span>', $en);
        $this->assertStringContainsString('<span class="thread-meta">3. května 2024 · 1 of 1 resolutions adopted</span>', $en);
        $this->assertStringContainsString('<span class="thread-meta">3. května 2023 · minutes published</span>', $en);
        $this->assertStringContainsString('<span class="thread-meta">3. května 2022</span>', $en);
        $this->assertStringContainsString('prijaté 2 z 3 uznesení · zápisnica zverejnená', translate_html($html, 'sk'));
        foreach (self::FOREIGN as $lang) {
            $out = translate_html($html, $lang);
            foreach (['usnesení', 'zveřejněn', 'Proběhlá', 'Přidat do', 'podklady'] as $cs) {
                $this->assertStringNotContainsString($cs, $out, "$lang: $cs");
            }
        }
        $this->assertSame($html, translate_html($html, 'cs'));
        $none = translate_html(self::render('ext/shromazdeni/resident_list', ['upcoming' => [], 'past' => []]), 'en');
        $this->assertStringContainsString('The invitation and agenda, attendance confirmation', $none);
        $this->assertSame([], self::czechLeft($none));
    }

    public function testPhoneVotePageIsFullyTranslated(): void
    {
        $ev = ['id' => 1, 'title' => 'Meeting 1', 'event_date' => '2026-05-03', 'event_time' => '18:00'];
        $units = [['entrance' => 'A', 'number' => '1'], ['entrance' => 'A', 'number' => '2']];
        $motions = [
            ['id' => 11, 'title' => 'Motion 1', 'majority' => 'half', 'closes_at' => date('Y-m-d H:i:s', time() + 60)],
            ['id' => 12, 'title' => 'Motion 2', 'majority' => 'all_unanimous', 'closes_at' => ''],
        ];
        $html = self::render('ext/shromazdeni/phone_vote', ['ev' => $ev, 'units' => $units, 'motions' => $motions, 'myVotes' => [11 => 'abstain'], 'sig' => 'x']);
        // Datum v záhlaví skládá web podle jazyka sám (cz_date); tady je česky, spojka „v“ před časem se překládá.
        $this->assertStringContainsString('<p class="eyebrow">3. května 2026 <span>at</span> 18:00</p>', translate_html($html, 'en'));
        $plain = (string) preg_replace('~<p class="eyebrow">.*?</p>~u', '', $html);
        $en = translate_html($plain, 'en');
        $this->assertSame([], self::czechLeft($en));
        $this->assertStringContainsString('<h1>Voting in the hall</h1>', $en);
        $this->assertStringContainsString('>I abstain ✓</button>', $en);
        $this->assertStringContainsString('>For</button>', $en);
        $this->assertStringContainsString('Your vote: <strong>Abstain</strong>. You can change it until voting ends.', $en);
        $this->assertStringContainsString('If you choose nothing before voting ends, you are counted as “abstain”.', $en);
        $this->assertStringContainsString('Do not raise your card', $en);
        $this->assertStringContainsString('Time left to vote <strong', $en);
        $this->assertStringContainsString('Kartu nezdvíhajte', translate_html($plain, 'sk'));
        foreach (self::FOREIGN as $lang) {
            $out = translate_html($plain, $lang);
            foreach (['Hlasujete za', 'Zdržuji se', 'nezvolíte', 'telefon přestane'] as $cs) {
                $this->assertStringNotContainsString($cs, $out, "$lang: $cs");
            }
        }
        $this->assertSame($html, translate_html($html, 'cs'));
        $out = translate_html(self::render('ext/shromazdeni/phone_vote', ['ev' => $ev, 'units' => [], 'motions' => [], 'myVotes' => [], 'sig' => '']), 'en');
        $this->assertStringContainsString('say so at check-in', $out);
        $idle = translate_html(self::render('ext/shromazdeni/phone_vote', ['ev' => $ev, 'units' => $units, 'motions' => [], 'myVotes' => [], 'sig' => 'x']), 'en');
        $this->assertSame([], self::czechLeft((string) preg_replace('~<p class="eyebrow">.*?</p>~u', '', $idle)));
    }
}
