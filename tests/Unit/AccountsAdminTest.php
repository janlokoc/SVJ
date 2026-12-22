<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Platby na jednotku (/admin/platby): pořadí částí stránky, srozumitelné chyby importů a souhrn po úspěšném nahrání.
 * Údaje jsou smyšlené; stav účtů ukázkového domu se po každém testu vrací.
 */
final class AccountsAdminTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private array $savedAccounts = [];
    private array $savedTx = [];
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        bank_ready();
        ledger_ready();
        $this->savedAccounts = all('SELECT * FROM unit_accounts');
        $this->savedTx = all('SELECT * FROM bank_tx');
        q('DELETE FROM unit_accounts');
        q('DELETE FROM bank_tx');
        $this->units = all_units();
        $this->assertGreaterThanOrEqual(3, count($this->units), 'ukázkový dům má jednotky');
    }

    protected function tearDown(): void
    {
        q('DELETE FROM unit_accounts');
        q('DELETE FROM bank_tx');
        foreach (['unit_accounts' => $this->savedAccounts, 'bank_tx' => $this->savedTx] as $table => $rows) {
            foreach ($rows as $r) {
                q("INSERT INTO $table (" . implode(', ', array_keys($r)) . ') VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')', array_values($r));
            }
        }
        unset($_SESSION['ledger_preview']);
        parent::tearDown();
    }

    private function page(): string
    {
        if (!function_exists('help_link')) {
            $route = function (): void {};
            require_once self::ROOT . '/app/routes_help.php';
        }
        $this->loginAs('admin');
        $GLOBALS['PATH'] = '/admin/platby';
        extract(['title' => 'Platby na jednotku', 'errors' => []] + accounts_admin_data());
        ob_start();
        require self::ROOT . '/app/views/admin/accounts.php';
        return (string) ob_get_clean();
    }
    /** Účetnictví – export a import: od 12/2026 tu je nahrání stavu z účetnictví, POHODA a tabulka. */
    private function acctPage(): string
    {
        $this->page();
        extract(['title' => 'Účetnictví – export a import', 'house' => acct_house_current(), 'platby' => true, 'params' => acct_export_params([]),
            'stats' => ['units' => count($this->units), 'accounts' => 0, 'bank' => 0]]);
        ob_start();
        require self::ROOT . '/app/views/ext/ucetnictvi/admin.php';
        return (string) ob_get_clean();
    }
    /** Bankovní účty: od 12/2026 jediné místo pro výpisy a napojení banky. */
    private function bankPage(): string
    {
        $this->page();
        fio_ready();
        extract(['title' => 'Bankovní účty', 'accounts' => fio_accounts(), 'tx' => [], 'errors' => [], 'form' => null, 'edit' => null]);
        ob_start();
        require self::ROOT . '/app/views/ext/bank/fio.php';
        return (string) ob_get_clean();
    }
    private function unitLabel(int $i): string
    {
        return unit_name($this->units[$i]);
    }
    /** Pozice částí stránky podle id, v pořadí, v jakém jsou v HTML. */
    private static function order(string $html, array $ids): array
    {
        $pos = [];
        foreach ($ids as $id) {
            $p = strpos($html, ' id="' . $id . '"');
            if ($p !== false) {
                $pos[$id] = $p;
            }
        }
        asort($pos);
        return array_keys($pos);
    }
    private const PARTS = ['aktualizovat', 'banka-stav', 'zaciname', 'stav', 'akce', 'jednotky', 'banka', 'upominky', 'qr-ucet', 'smazat'];

    // ---------- Pořadí částí ----------

    public function testWithDataPageStartsWithStateThenUnitsAndSetupIsLast(): void
    {
        accounts_import_text($this->unitLabel(0) . " ; 4 250 ; -1 200 ; 4801\n" . $this->unitLabel(1) . ' ; 3 900 ; 0 ; 4802', '2026-11-01');
        $html = $this->page();
        $this->assertSame(['aktualizovat', 'stav', 'akce', 'jednotky', 'upominky', 'qr-ucet', 'smazat'], self::order($html, self::PARTS));
        // Souhrn: počet jednotek s údaji, měsíční předpis celkem, dlužníci, dlužná částka a den, ke kterému stav platí.
        $stav = substr($html, (int) strpos($html, 'id="stav"'), 1400);
        $this->assertMatchesRegularExpression('~<span class="stat-num">2</span> jednotek s údaji z ' . count($this->units) . '~', $stav);
        $this->assertStringContainsString(account_money(8150) . '</span> měsíční předpis celkem', $stav);
        $this->assertStringContainsString('<span class="stat-num is-debt">1</span> s nedoplatkem', $stav);
        $this->assertStringContainsString(account_money(1200) . '</span> dlužná částka celkem', $stav);
        $this->assertStringContainsString('Stav z účetnictví ke dni <strong>' . cz_date('2026-11-01') . '</strong>', $html);
        // Pod souhrnem jen upomínka dlužníkům; aktualizace stavu je jedno tlačítko nahoře (s údaji sbalené).
        $akce = substr($html, (int) strpos($html, 'id="akce"'), (int) strpos($html, 'id="jednotky"') - (int) strpos($html, 'id="akce"'));
        $this->assertStringContainsString('name="action" value="remind"', $akce);
        $this->assertStringContainsString('<details class="upd-menu" id="aktualizovat">', $html);
        // Mazání i automatické upomínky jsou sbalené a nejsou mezi běžnými akcemi.
        $this->assertStringNotContainsString('value="clear"', $akce);
        $this->assertMatchesRegularExpression('~<details class="card danger-zone" id="smazat">.*name="action" value="clear".*</details>~s', $html);
        $this->assertMatchesRegularExpression('~<details class="card acc-fold" id="upominky-box">.*<form method="post" class="form" id="upominky">.*name="action" value="remind_auto".*</details>~s', $html);
    }

    /** Jedno tlačítko „Aktualizovat stav plateb“: tři cesty, každá na jedno místo, kde se to dělá (úklid Financí 12/2026). */
    public function testUpdateButtonOffersThreePathsEachToOnePlace(): void
    {
        $html = $this->page();
        preg_match('~<details class="upd-menu" id="aktualizovat"[^>]*>(.*?)</details>~s', $html, $m);
        $this->assertNotEmpty($m, 'tlačítko Aktualizovat stav plateb');
        $this->assertStringContainsString('<summary class="btn">Aktualizovat stav plateb</summary>', $m[1]);
        preg_match_all('~<a class="upd-path" href="([^"]+)"><strong>([^<]+)</strong>~', $m[1], $paths, PREG_SET_ORDER);
        $this->assertSame([['/admin/ucetnictvi#z-uctu', 'Z účetnictví'], ['/admin/banka#nahrat-vypis', 'Nahrát výpis z banky'], ['/admin/banka#ucet', 'Automaticky z banky']],
            array_map(fn($p) => [$p[1], $p[2]], $paths));
        // Cíle cest opravdu existují: formulář z účetnictví, nahrání výpisu a připojení Fio.
        $acct = $this->acctPage();
        $this->assertMatchesRegularExpression('~id="z-uctu".*<form method="post" action="/admin/platby" class="form" id="nahrat">.*name="action" value="import"~s', $acct);
        $bank = $this->bankPage();
        $this->assertMatchesRegularExpression('~<section class="card" id="nahrat-vypis">.*<form method="post" action="/admin/platby" enctype="multipart/form-data" class="form">.*name="action" value="bank_upload".*name="statement"~s', $bank);
        $this->assertStringContainsString('id="ucet"', $bank);
        $this->assertStringContainsString('name="token"', $bank);
    }

    /** Na Platbách není žádné nastavení banky ani formulář nahrávání – jen stav napojení a odkaz na Bankovní účty. */
    public function testPaymentsPageHasNoBankSetupOnlyLinkAndState(): void
    {
        accounts_import_text($this->unitLabel(0) . ' ; 4 250 ; -1 200 ; 4801', '2026-11-01');
        $html = $this->page();
        foreach (['name="token"', 'value="save"', 'value="sync"', 'value="stmt_upload"', 'value="bank_upload"', 'value="import"', 'name="statement"', '<textarea', 'id="pohoda"', 'id="tabulka"', 'type="file"'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('id="banka-stav"', $html, 'bez připojeného účtu žádný stav napojení');
        fio_ready();
        q("INSERT INTO bank_accounts (name, kind, provider, number, bank_code, balance, balance_at, can_pay, token_until, active, last_at, last_result, created_at)
            VALUES ('Test provozní', 'provozni', '', '2000145399', '2010', 1000, '2026-12-01', 0, '2027-05-01', 1, '2026-12-19 08:15:00', 'ok: test', '2026-12-01 00:00:00')");
        $id = (int) db()->lastInsertId();
        try {
            $html = $this->page();
            $this->assertStringContainsString('Napojeno na Fio (Test provozní), poslední načtení ' . cz_datetime('2026-12-19 08:15:00'), $html);
            $this->assertMatchesRegularExpression('~id="banka-stav">.*<a href="/admin/banka">Bankovní účty</a>~s', $html);
            $this->assertStringContainsString('href="/admin/banka#ucty"><strong>Automaticky z banky</strong>', $html);
            $this->assertStringContainsString('id="ucty"', $this->bankPage());
        } finally {
            q('DELETE FROM bank_accounts WHERE id = ?', [$id]);
        }
    }

    public function testEmptyStateExplainsFirstStepWithPathsOpen(): void
    {
        $html = $this->page();
        $this->assertSame(['aktualizovat', 'zaciname', 'jednotky', 'qr-ucet'], self::order($html, self::PARTS));
        $this->assertStringContainsString('<details class="upd-menu" id="aktualizovat" open>', $html, 'bez údajů jsou cesty rozbalené');
        $this->assertStringContainsString('Zatím tu nejsou žádné údaje', $html);
        $this->assertStringContainsString('Klepněte na <strong>Aktualizovat stav plateb</strong>', $html);
        $this->assertStringNotContainsString('stat-grid', $html, 'souhrn samých nul se bez údajů neukazuje');
        $this->assertStringNotContainsString('value="clear"', $html);
    }

    /** Nové nahrání z účetnictví nesmí smazat datum poslední upomínky (automatická upomínka by odešla znovu). */
    public function testImportKeepsLastReminderDate(): void
    {
        accounts_import_text($this->unitLabel(0) . ' ; 4 250 ; -1 200 ; 4801', '2026-11-01');
        $unit = (int) val('SELECT unit_id FROM unit_accounts ORDER BY unit_id LIMIT 1');
        q('UPDATE unit_accounts SET reminded_at = ? WHERE unit_id = ?', ['2026-11-03 08:00:00', $unit]);
        accounts_import_text($this->unitLabel(0) . ' ; 4 250 ; -1 500 ; 4801', '2026-11-10');
        $row = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$unit]);
        $this->assertSame('2026-11-03 08:00:00', (string) $row['reminded_at']);
        $this->assertEqualsWithDelta(-1500.0, (float) $row['balance'], 0.001);
    }

    public function testFormsFieldsAndSelectorsUsedByGuidesStay(): void
    {
        accounts_import_text($this->unitLabel(0) . ' ; 4 250 ; -1 200 ; 4801', '2026-11-01');
        bank_store([['id' => 'test:1', 'date' => '2026-11-05', 'amount' => 500.0, 'vs' => '', 'account' => '1000000013/0800', 'name' => 'Jana Vzorová', 'message' => ''],
            ['id' => 'test:2', 'date' => '2026-11-06', 'amount' => 500.0, 'vs' => '4801', 'account' => '', 'name' => '', 'message' => '']], 'soubor');
        $html = $this->page();
        // Každá akce, která na Platbách byla, je dál na Platbách, nebo na stránce, kam vede tlačítko Aktualizovat stav plateb (POST cíle stejné).
        foreach (['bank_assign', 'clear', 'remind', 'remind_auto'] as $action) {
            $this->assertStringContainsString('name="action" value="' . $action . '"', $html);
        }
        $acct = $this->acctPage();
        $bank = $this->bankPage();
        $this->assertStringContainsString('name="action" value="import"', $acct);
        $this->assertStringContainsString('name="action" value="bank_upload"', $bank);
        foreach (['<textarea name="text"', 'name="as_of"', 'id="pohoda"', 'id="tabulka"', 'action="/admin/platby/pohoda"', 'action="/admin/platby/tabulka"', '/admin/platby/tabulka-vzor.csv', '/assets/' . ACCOUNTS_SAMPLE] as $needle) {
            $this->assertStringContainsString($needle, $acct, $needle);
        }
        $this->assertStringContainsString('/assets/' . BANK_SAMPLE, $bank);
        foreach (['name="unit_id"', 'name="remember"', 'name="auto"', 'name="min"', 'name="every"',
            'id="banka"', 'id="upominky"', '<h1>Platby na jednotku</h1>', 'class="table bank-tx"', 'class="is-unmatched"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringContainsString('Nespárované platby z banky: 1', $html);
        // Spárované platby jsou sbalené (přiřazení jde změnit po rozbalení), nespárované vidět hned.
        $this->assertMatchesRegularExpression('~<details class="acc-more" id="sparovane"><summary>Spárované platby \(1\) – změnit přiřazení</summary>.*name="action" value="bank_assign"~s', $html);
        // Široké tabulky jsou v obalu, který se na úzké obrazovce posouvá, a buňky mají popisky pro zobrazení pod sebou.
        $this->assertSame(3, substr_count($html, '<div class="table-wrap"><table class="table'));
        $this->assertStringContainsString('<td data-label="Stav účtu">', $html);
        // Návod parovani-plateb čte stav jednotky z tabulky v části #jednotky (4. sloupec = Stav účtu).
        $js = (string) file_get_contents(self::ROOT . '/tools/napoveda/overit.js');
        $this->assertStringContainsString("admin.locator('#jednotky table.table').locator('tr', { hasText: u }).first().locator('td').nth(3)", $js);
        $this->assertMatchesRegularExpression('~<section id="jednotky">.*?<th>Jednotka</th><th>Vlastník dle evidence</th><th>Měsíční záloha</th><th>Stav účtu</th>~s', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('style="', $acct . $bank, 'CSP: žádné vložené styly');
        // Odkaz s kotvou do sbaleného oddílu (#upominky po uložení) oddíl rozbalí.
        $this->assertStringContainsString("target.closest('details:not([open])')", (string) file_get_contents(self::ROOT . '/assets/app.js'));
    }

    /** Po přesunu formulářů vedou výsledky (i chyby) zpět tam, kde správce klikal; adresy POST zůstaly. */
    public function testRedirectsLeadBackToWhereTheFormIs(): void
    {
        $more = (string) file_get_contents(self::ROOT . '/app/routes_more.php');
        $this->assertStringContainsString("redirect(\$type === 'error' ? '/admin/ucetnictvi#nahrat' : '/admin/platby');", $more);
        $this->assertStringContainsString("redirect('/admin/banka#nahrat-vypis');", $more);
        $this->assertStringContainsString("\$route('POST', '/admin/platby', \$adminAccounts);", $more);
        $ledger = (string) file_get_contents(self::ROOT . '/app/ext/routes_ledger.php');
        $this->assertStringContainsString("\$route('POST', '/admin/platby/pohoda'", $ledger);
        $this->assertStringNotContainsString("'/admin/platby#pohoda'", $ledger);
        $kniha = (string) file_get_contents(self::ROOT . '/app/ext/routes_kniha.php');
        $this->assertStringContainsString("\$route('POST', '/admin/platby/tabulka'", $kniha);
        $this->assertStringNotContainsString("'/admin/platby#tabulka'", $kniha);
        // Nastavení a nahrání výpisu jen na Bankovních účtech; tlačítko na Platbách na ně vede.
        $this->assertStringContainsString("'/admin/banka#nahrat-vypis'", (string) file_get_contents(self::ROOT . '/app/routes_onboarding.php'));
    }

    // ---------- Nahrát z účetnictví ----------

    public function testImportSavesGoodRowsAndReportsNumbers(): void
    {
        $r = accounts_import_text("Jednotka;Záloha;Stav;VS\n" . $this->unitLabel(0) . " ; 4 250 ; -1 200 ; 004801 ; pozn\n\n" . $this->unitLabel(1) . "\t3900,50\t0\t4802", '2026-11-01');
        $this->assertSame([2, 2, 2, 0, [], []], [$r['read'], $r['rows'], $r['units'], $r['skipped'], $r['problems'], $r['notes']]);
        $a = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [(int) $this->units[0]['id']]);
        $this->assertSame([4250.0, -1200.0, '004801', '2026-11-01', 'pozn'], [(float) $a['prescribed'], (float) $a['balance'], $a['vs'], $a['as_of'], $a['note']]);
        $this->assertSame(3900.5, (float) val('SELECT prescribed FROM unit_accounts WHERE unit_id = ?', [(int) $this->units[1]['id']]));
        [$msg, $type] = accounts_import_message($r, $this->unitLabel(0));
        $this->assertSame('ok', $type);
        $this->assertSame('Nahráno: přečteno řádků 2, aktualizováno jednotek 2, přeskočeno řádků 0. Stav jednotek ke dni ' . cz_date('2026-11-01')
            . ' je v tabulce Jednotky na této stránce; vlastníci ho vidí v části Platby a zálohy.', $msg);
    }

    public function testImportUnknownUnitIsSkippedAndNamedWithItsRow(): void
    {
        $r = accounts_import_text($this->unitLabel(0) . " ; 4250 ; 0 ; 4801\n12A/999 ; 4000 ; -500 ; 4899", '2026-11-01');
        $this->assertSame([2, 1, 1, 1], [$r['read'], $r['rows'], $r['units'], $r['skipped']]);
        $this->assertSame(['Řádek 2: jednotka „12A/999“ na webu neexistuje'], $r['problems']);
        $this->assertSame(['12A/999'], $r['unknown']);
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM unit_accounts'), 'dobrý řádek se uložil, i když druhý neprošel');
        [$msg, $type] = accounts_import_message($r, $this->unitLabel(0));
        $this->assertSame('info', $type);
        $this->assertStringStartsWith('Nahráno jen zčásti: přečteno řádků 2, aktualizováno jednotek 1, přeskočeno řádků 1. Řádek 2: jednotka „12A/999“ na webu neexistuje.', $msg);
        $this->assertStringContainsString('Přeskočené řádky opravte a vložte znovu', $msg);
        $this->assertStringContainsString('tvar ' . ACCOUNTS_IMPORT_FORMAT, $msg);
        $this->assertStringContainsString('např. ' . $this->unitLabel(0) . '.', $msg);
    }

    public function testImportWrongSeparatorTooFewColumnsMissingUnitAndNoNumbers(): void
    {
        $r = accounts_import_text(implode("\n", [
            $this->unitLabel(0) . ', 4250, -1200, 4801',     // 1: čárky
            $this->unitLabel(1) . ' ; 4250',                  // 2: dva sloupce
            ' ; 4250 ; 0 ; 4803',                        // 3: bez jednotky
            $this->unitLabel(2) . ' ; ano ; ne ; 4804',       // 4: žádné číslo (není to první řádek, takže ne záhlaví)
        ]), '2026-11-01');
        $this->assertSame([4, 0, 0, 4], [$r['read'], $r['rows'], $r['units'], $r['skipped']]);
        $this->assertSame('Řádek 1: sloupce jsou oddělené čárkou – oddělte je středníkem nebo tabulátorem', $r['problems'][0]);
        $this->assertSame('Řádek 2: má sloupců 2 („' . $this->unitLabel(1) . ' ; 4250“), čekáme aspoň tři: jednotku, měsíční zálohu a stav účtu', $r['problems'][1]);
        $this->assertSame('Řádek 3: v prvním sloupci chybí označení jednotky', $r['problems'][2]);
        $this->assertSame('Řádek 4: záloha „ano“ ani stav účtu „ne“ není číslo', $r['problems'][3]);
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM unit_accounts'));
        [$msg, $type] = accounts_import_message($r);
        $this->assertSame('error', $type);
        $this->assertStringStartsWith('Nic se nenahrálo (přečteno řádků 4, aktualizováno jednotek 0, přeskočeno řádků 4). Řádek 1: sloupce jsou oddělené čárkou', $msg);
        $this->assertStringContainsString('sloupce oddělené středníkem nebo tabulátorem', $msg);
    }

    public function testImportEmptyTextAndHeaderOnly(): void
    {
        foreach (['', "  \n\t\n", "Jednotka;Měsíční záloha;Stav účtu;VS\n"] as $text) {
            $r = accounts_import_text($text, '2026-11-01');
            $this->assertSame([0, 0], [$r['read'], $r['rows']]);
            [$msg, $type] = accounts_import_message($r);
            $this->assertSame('error', $type);
            $this->assertStringStartsWith('Nic se nenahrálo: ve vloženém textu není žádný řádek s údaji. Každý řádek má mít tvar ' . ACCOUNTS_IMPORT_FORMAT, $msg);
        }
    }

    public function testImportSkipsTextAmountAndNotesDuplicateUnit(): void
    {
        $uid = (int) $this->units[0]['id'];
        accounts_import_text($this->unitLabel(0) . ' ; 4000 ; 50 ; 4801', '2026-10-01');
        // Nečíselný stav: řádek se přeskočí a dosavadní předpis jednotky zůstane (dřív se uložilo 0 Kč).
        $bad = accounts_import_text($this->unitLabel(0) . ' ; 4250 ; dluh ; 4801', '2026-11-01');
        $this->assertSame([1, 0, 1], [$bad['read'], $bad['rows'], $bad['skipped']]);
        $this->assertSame('Řádek 1: stav účtu „dluh“ není číslo – řádek jsme přeskočili, dosavadní údaje jednotky zůstaly', $bad['problems'][0]);
        $this->assertSame(4000.0, (float) val('SELECT prescribed FROM unit_accounts WHERE unit_id = ?', [$uid]), 'původní předpis nepřepsán');
        $r = accounts_import_text($this->unitLabel(0) . " ; 4250 ; -20 ; 4801\n" . $this->unitLabel(0) . ' ; 4300 ; -100 ; 4801', '2026-11-01');
        $this->assertSame([2, 2, 1, 0], [$r['read'], $r['rows'], $r['units'], $r['skipped']]);
        $this->assertStringContainsString('Řádek 2: jednotka „' . $this->unitLabel(0) . '“ je v seznamu podruhé (poprvé na řádku 1) – platí tento pozdější řádek', $r['notes'][0]);
        $this->assertSame(4300.0, (float) val('SELECT prescribed FROM unit_accounts WHERE unit_id = ?', [$uid]));
        [$msg, $type] = accounts_import_message($r);
        $this->assertSame('info', $type);
        $this->assertStringContainsString('Nahráno: přečteno řádků 2, aktualizováno jednotek 1, přeskočeno řádků 0. Řádek 2: jednotka', $msg);
    }

    public function testImportMessageListsOnlyFirstFiveProblems(): void
    {
        $lines = [];
        for ($i = 1; $i <= 8; $i++) {
            $lines[] = "99Z/$i ; 100 ; 0";
        }
        [$msg] = accounts_import_message(accounts_import_text(implode("\n", $lines), '2026-11-01'));
        $this->assertStringContainsString('Řádek 5: jednotka „99Z/5“ na webu neexistuje … a další (3).', $msg);
        $this->assertStringNotContainsString('99Z/6', $msg);
    }

    public function testSampleFilesAreReadableByTheImports(): void
    {
        $sample = (string) file_get_contents(self::ROOT . '/assets/' . ACCOUNTS_SAMPLE);
        $r = accounts_import_text($sample, '2026-11-01');
        $this->assertSame(3, $r['read'], 'záhlaví se přeskočí, tři řádky s údaji');
        foreach ($r['problems'] as $p) {
            $this->assertStringContainsString('na webu neexistuje', $p, 'vzor má správný tvar – nanejvýš nezná jednotky tohoto domu');
        }
        $txs = bank_parse((string) file_get_contents(self::ROOT . '/assets/' . BANK_SAMPLE));
        $this->assertCount(3, $txs, 'tři příchozí platby, odchozí se přeskočí');
        $this->assertSame(['2026-11-05', 4250.0, '4801', '1000000013/0800', 'Jana Vzorová'], [$txs[0]['date'], $txs[0]['amount'], $txs[0]['vs'], $txs[0]['account'], $txs[0]['name']]);
    }

    // ---------- Nahrání souboru ----------

    public function testUploadProblemSaysWhatIsWrongWithTheFile(): void
    {
        $f = fn(int $error, int $size) => ['name' => 'vypis-listopad.csv', 'tmp_name' => '/nikde', 'error' => $error, 'size' => $size];
        $this->assertSame('Nevybrali jste žádný soubor.', import_upload_problem(null, 100, '5 MB'));
        $this->assertSame('Nevybrali jste žádný soubor.', import_upload_problem($f(UPLOAD_ERR_NO_FILE, 0), 100, '5 MB'));
        $this->assertSame('Soubor „vypis-listopad.csv“ je příliš velký – nejvýše 5 MB.', import_upload_problem($f(UPLOAD_ERR_OK, 101), 100, '5 MB'));
        $this->assertSame('Soubor „vypis-listopad.csv“ je příliš velký – nejvýše 5 MB.', import_upload_problem($f(UPLOAD_ERR_INI_SIZE, 0), 100, '5 MB'));
        $this->assertStringContainsString('se nepodařilo nahrát celý', import_upload_problem($f(UPLOAD_ERR_PARTIAL, 50), 100, '5 MB'));
        $this->assertStringContainsString('je prázdný (0 bajtů)', import_upload_problem($f(UPLOAD_ERR_OK, 0), 100, '5 MB'));
        $this->assertSame('', import_upload_problem($f(UPLOAD_ERR_OK, 100), 100, '5 MB'));
    }

    public function testBankStatementProblems(): void
    {
        $cases = [
            'Soubor je PDF, ne textový výpis.' => "%PDF-1.7\n…",
            'Soubor je sešit Excelu (XLSX) nebo archiv ZIP, ne textový výpis.' => "PK\x03\x04xxxx",
            'Soubor je text v kódování UTF-16, ne textový výpis.' => "\xFF\xFED\x00a\x00",
            'Soubor je prázdný.' => " \r\n ",
            'Soubor je XML, ale není to výpis z účtu camt.053: začíná prvkem <Document>, čekáme Document s BkToCstmrStmt.' => '<?xml version="1.0"?><Document/>',
            'Soubor je uložená webová stránka (HTML), ne výpis z účtu.' => "<!DOCTYPE html>\n<html><body>Výpis</body></html>",
            'V souboru jsme nenašli řádek se záhlavím sloupců. Soubor začíná „5.11.2026;4250,00;4801“.' => "5.11.2026;4250,00;4801\n6.11.2026;100;4802",
            'V záhlaví (1. neprázdný řádek) chybí sloupec VS. Našli jsme: „Datum;Částka;Poznámka“.' => "Datum;Částka;Poznámka\n5.11.2026;4250,00;x",
            'V záhlaví (2. neprázdný řádek) chybí sloupec Částka (nebo Objem) a VS. Našli jsme: „Datum,Popis“.' => "Výpis z účtu\nDatum,Popis\n5.11.2026,x",
            'Soubor má jen záhlaví, žádné řádky s platbami.' => "Datum;Částka;VS\n",
            'Záhlaví je v pořádku, ale mezi řádky (3) není žádná příchozí platba: odchozích nebo nulových je 2, s nečitelným datem 1 (čekáme 5.11.2026 nebo 2026-11-05).'
                => "Datum;Částka;VS\n5.11.2026;-4250,00;4801\n6.11.2026;0;4802\n11/7/2026;300;4803",
        ];
        foreach ($cases as $expected => $data) {
            $this->assertSame([], bank_parse($data), 'z takového souboru se nic nenačte');
            $this->assertSame($expected, bank_statement_problem($data));
        }
        // Windows-1250 se čte stejně jako UTF-8 – chyba je v chybějícím sloupci, ne v kódování.
        $cp = (string) iconv('UTF-8', 'CP1250', "Datum;Částka;Zpráva\n5.11.2026;100;x");
        $this->assertStringContainsString('chybí sloupec VS. Našli jsme: „Datum;Částka;Zpráva“', bank_statement_problem($cp));
        $this->assertStringContainsString('GPC/ABO', bank_statement_expected());
        $this->assertStringContainsString('sloupci Datum, Částka (nebo Objem) a VS, oddělovač středník, čárka nebo tabulátor, kódování UTF-8 nebo Windows-1250', bank_statement_expected());
    }

    public function testBankStatementGpcWithoutIncomingPayments(): void
    {
        $line = str_pad('075', 60, '0') . '1' . str_pad('', 40, '0');   // pohyb s kódem 1 = odchozí
        $this->assertSame([], bank_parse($line));
        $this->assertSame('Ve výpisu GPC je pohybů 1, ale žádná příchozí platba – jsou to jen odchozí platby.', bank_statement_problem($line));
        $this->assertStringStartsWith('Výpis GPC neobsahuje žádný úplný řádek pohybu', bank_statement_problem("0741234567890123\n075krátký"));
    }

    public function testBankUploadMessageHasNumbersAndWhereToLook(): void
    {
        $this->assertSame('Výpis načten: příchozích plateb v souboru 5, z toho nových plateb 3, spárováno s jednotkou 2, nespárováno 1 – přiřaďte je níže v části Příchozí platby z banky.'
            . ' Už dříve načtené platby se přeskočily (2). Spárované platby jsou započtené ve stavu jednotek v tabulce Jednotky.', bank_upload_message(5, 3, 2, 1));
        $this->assertSame('Výpis načten: příchozích plateb v souboru 2, z toho nových plateb 0, spárováno s jednotkou 0. Už dříve načtené platby se přeskočily (2).', bank_upload_message(2, 0, 0, 0));
    }

    // ---------- POHODA ----------

    public function testPohodaFileProblems(): void
    {
        $this->assertSame('Soubor je prázdný.' . LEDGER_EXPECTED, ledger_pohoda_parse(''));
        $this->assertSame('Soubor je sešit Excelu (XLSX) nebo archiv ZIP, ne XML.' . LEDGER_EXPECTED, ledger_pohoda_parse("PK\x03\x04abc"));
        $this->assertSame('Soubor není XML – začíná „Jednotka;Záloha;Stav“.' . LEDGER_EXPECTED, ledger_pohoda_parse("Jednotka;Záloha;Stav\n48A/1;4250;0"));
        $this->assertSame('Soubor není platné XML (chyba na řádku 3) – nejspíš je neúplný, nebo byl po exportu upravený či uložený v jiném kódování, než uvádí jeho první řádek.' . LEDGER_EXPECTED,
            ledger_pohoda_parse("<?xml version=\"1.0\"?>\n<a>\n<b></a>"));
        $this->assertSame('Soubor je XML, ale není to export dokladů z POHODY: začíná prvkem <faktury>, čekáme rsp:responsePack nebo dat:dataPack s doklady.' . LEDGER_EXPECTED,
            ledger_pohoda_parse('<?xml version="1.0"?><faktury><f/></faktury>'));
        $this->assertStringStartsWith('Soubor je z POHODY, ale nejsou v něm žádné doklady',
            (string) ledger_pohoda_parse('<?xml version="1.0"?><rsp:responsePack xmlns:rsp="http://www.stormware.cz/schema/version_2/response.xsd"/>'));
        $other = '<?xml version="1.0"?><x xmlns:inv="http://www.stormware.cz/schema/version_2/invoice.xsd"><inv:invoiceHeader><inv:invoiceType>issuedInvoice</inv:invoiceType></inv:invoiceHeader></x>';
        $this->assertStringStartsWith('V souboru jsou jen jiné doklady (1; např. vydané faktury nebo výdaje z banky), žádná ostatní pohledávka ani příjem z banky.', (string) ledger_pohoda_parse($other));
        $this->assertStringContainsString('Datová komunikace → XML export', LEDGER_EXPECTED);
        $this->assertStringContainsString('Windows-1250 nebo UTF-8', LEDGER_EXPECTED);
    }

    public function testPohodaSuccessMessageHasNumbersAndWhereToLook(): void
    {
        $parsed = ['receivables' => [1, 2, 3], 'payments' => [1], 'skipped' => 2];
        $this->assertSame('Uloženo dokladů: 4, přiřazeno k 1 jednotkám (pohledávek 3, přijatých plateb 1, jiných dokladů přeskočeno 2). Záloha a stav přiřazených jednotek jsou přepočtené v tabulce Jednotky;'
            . ' vlastníci doklady vidí v části Platby a zálohy.', ledger_import_message($parsed, ['saved' => 4, 'units' => 1, 'unmatched' => 0]));
        $this->assertStringContainsString('; 2 dokladů bez přiřazené jednotky (neznámý variabilní symbol) – doplňte VS u jednotky a nahrajte soubor znovu.',
            ledger_import_message($parsed, ['saved' => 4, 'units' => 1, 'unmatched' => 2]));
    }

    /** Obsluha stránky používá tyto zprávy a u chyby nabízí vzorový soubor (trasy končí přesměrováním, proto kontrola zdroje). */
    public function testRoutesUseTheMessagesAndOfferSamples(): void
    {
        $more = (string) file_get_contents(self::ROOT . '/app/routes_more.php');
        $this->assertStringContainsString("accounts_import_message(\$r, ", $more);
        $this->assertStringContainsString("flash_link('/assets/' . ACCOUNTS_SAMPLE, 'Stáhnout vzorový soubor (CSV)')", $more);
        $this->assertStringContainsString("bank_statement_problem(\$data)) . bank_statement_expected(), 'error')", $more);
        $this->assertStringContainsString("flash_link('/assets/' . BANK_SAMPLE, 'Stáhnout vzorový výpis (CSV)')", $more);
        $this->assertStringContainsString('bank_upload_message(count($txs), $new, $matched, $unmatched)', $more);
        $ledger = (string) file_get_contents(self::ROOT . '/app/ext/routes_ledger.php');
        $this->assertStringContainsString("import_upload_problem(\$f, LEDGER_MAX_BYTES, '20 MB')", $ledger);
        $this->assertStringContainsString('ledger_import_message($parsed, $r)', $ledger);
        $this->assertStringContainsString('tímto krokem se nic neuložilo', $ledger);
        $acct = (string) file_get_contents(self::ROOT . '/app/ext/routes_ucetnictvi.php');
        $this->assertStringContainsString("import_upload_problem(\$f, 5_000_000, '5 MB')", $acct);
        $this->assertStringContainsString('Čekáme tabulku CSV (oddělovač středník, čárka nebo tabulátor; kódování UTF-8 nebo Windows-1250) nebo XLSX do 5 MB', $acct);
    }
}
