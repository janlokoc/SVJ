<?php
declare(strict_types=1);

namespace Tests\Unit;

use PdfDoc;
use Tests\TestCase;

/** Web domu z QR kódu v papírovém dopise (app/ext/dopisweb_lib.php): vlastní kód, založení, převzetí, poděkování a otázky. */
final class DopisWebTest extends TestCase
{
    private const ICO = '27074358';   // platný kontrolní součet
    private static int $n = 100;   // každý test má jiný dům, ať se nepotkají jejich databáze
    private string $house = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $this->house = 'Zkušební ' . ++self::$n;
        dopis_config(['user' => 'zkouska', 'password' => 'tajne']);
        pset_save('op_name', 'Provozovatel Vzorový');
        pset_save('op_address', 'Zkušební 1, 602 00 Brno');
        $GLOBALS['ARES_FAKE'] = fn(string $path): ?array => str_contains($path, '-vr/')
            ? ['zaznamy' => [['primarniZaznam' => true, 'statutarniOrgany' => [['nazevOrganu' => 'Výbor', 'clenoveOrganu' => [['fyzickaOsoba' => ['jmeno' => 'JANA', 'prijmeni' => 'ZKUŠEBNÍ'], 'clenstvi' => ['funkce' => ['nazev' => 'předseda výboru']]]]]]]]]
            : ['ico' => self::ICO, 'obchodniJmeno' => 'Společenství vlastníků ' . $this->house . ', Brno', 'pravniForma' => ARES_SVJ_FORM, 'sidlo' => ['textovaAdresa' => $this->house . ', 60200 Brno']];
    }
    protected function tearDown(): void
    {
        $this->clean();
        unset($GLOBALS['ARES_FAKE']);
        dopis_transport(null, true);
        dopis_config(false);
        pset_save('op_name', '');
        pset_save('op_address', '');
        parent::tearDown();
    }
    private function clean(): void
    {
        foreach (posta_batches() as $b) {
            @unlink(UPLOAD_DIR . '/' . $b['file']);
        }
        foreach (pq("SELECT slug FROM tenants WHERE note = 'založeno z dopisu výboru'")->fetchAll(\PDO::FETCH_COLUMN) as $slug) {
            tenant_delete_storage((string) $slug);
            pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        }
        pq('DELETE FROM operator_letters');
        pq('DELETE FROM operator_batches');
        pq('DELETE FROM signups');
        pq("DELETE FROM attempts WHERE ip LIKE 'dopis:%'");
    }

    /** PDF s místy pro kód, stavba stejná jako z Chromu (klasický xref, odkazy jako anotace). */
    private static function template(): string
    {
        $uri = fn(string $u, string $r) => "<</Type /Annot\n/Subtype /Link\n/Rect [$r]\n/A <</Type /Action\n/S /URI\n/URI (https://spolecnyweb.cz$u)>>>>\n";
        $obj = [1 => "<</Type /Catalog\n/Pages 2 0 R>>\n", "<</Type /Pages\n/Count 1\n/Kids [3 0 R]>>\n",
            "<</Type /Page\n/Resources <</ProcSet [/PDF]>>\n/MediaBox [0 0 595 842]\n/Annots [5 0 R 6 0 R 7 0 R 8 0 R 9 0 R]\n/Contents 4 0 R\n/Parent 2 0 R>>\n",
            "<</Length 8>> stream\n1 0 0 rg\nendstream\n", $uri('/pro/KOD-QR', '400 300 500 400'), $uri('/pro/KOD-ADRESA', '57 250 390 265'), $uri('/pro/KOD-DUM', '57 700 400 715'), $uri('/pro/KOD-OSOBA', '57 680 400 695'), $uri('/pro/KOD-OSLOVENI', '57 600 450 616')];
        $pdf = "%PDF-1.4\n";
        $x = '';
        foreach ($obj as $i => $o) {
            $x .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "$i 0 obj\n{$o}endobj\n";
        }
        return $pdf . "xref\n0 10\n0000000000 65535 f \n{$x}trailer\n<</Size 10\n/Root 1 0 R>>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
    }
    private function batch(bool $confirm = true): array
    {
        [$err, $id] = posta_draft('Nábor', 'obyc', self::template(),
            "Název;K rukám;Ulice;Město;PSČ;IČO\nSpolečenství vlastníků {$this->house}, Brno;Výbor;{$this->house};Brno;602 00;27074358\nSVJ Vzorová 3;;Vzorová 3;Olomouc;77900;\n");
        $this->assertSame('', $err);
        if ($confirm) {
            $this->assertSame('', posta_confirm($id));
        }
        return array_column(posta_batch($id)['letters'], null, 'company');
    }
    private function letter(array $l): array
    {
        return letter_by_path('/pro/x-' . $l['code']);
    }
    private function site(): array
    {
        $l = $this->letter($this->batch()['Společenství vlastníků ' . $this->house . ', Brno']);
        [$err, $t] = letter_site_create($l);
        $this->assertSame('', $err);
        return [$this->letter($l), $t];
    }

    public function testEveryHouseHasItsOwnCodeAndTypoInNameDoesNotMatter(): void
    {
        $l = $this->batch(false);
        [$a, $b] = array_values($l);
        $this->assertNotSame($a['code'], $b['code']);
        $this->assertMatchesRegularExpression('/^[' . LETTER_CODE_CHARS . ']{6}$/', $a['code']);
        $a = $l['Společenství vlastníků ' . $this->house . ', Brno'];
        $this->assertSame('/pro/zkusebni-' . self::$n . '-brno-' . $a['code'], letter_path($a));
        $this->assertSame($a['id'], letter_by_path('/pro/zkusebna-' . strtoupper($a['code']))['id']);
        $this->assertSame($a['id'], letter_by_path('/pro/' . $a['code'])['id']);
        $this->assertNull(letter_by_path('/pro/zkusebni-99-brno'));
        $this->assertNull(letter_by_path('/pro/zkusebni-99-brno-zzzzzz'));
        $this->assertNotNull(slug_problem('pro'), 'adresu stránky nesmí obsadit web domu');
    }
    public function testGuessingCodesIsLimited(): void
    {
        for ($i = 0; $i < LETTER_MISSES - 1; $i++) {
            $this->assertTrue(letter_try_ok(true));
        }
        $this->assertFalse(letter_try_ok(true));
        $this->assertFalse(letter_try_ok());
    }
    public function testPdfGetsCodeAddressAndHouse(): void
    {
        $this->assertTrue(letter_personal(self::template()));
        $this->assertFalse(letter_personal(dopis_letter_pdf('Dopis', 'Text')->output()));
        $pdf = letter_stamp(self::template(), 'https://spolecnyweb.cz/pro/zkusebni-99-abcdef', ['house' => 'Společenství Žižkova 1']);
        $this->assertSame([1, ''], [dopis_pdf_pages($pdf), dopis_pdf_error($pdf)]);
        $this->assertStringNotContainsString('KOD-', $pdf, 'v dopise nezůstane odkaz ze šablony');
        $this->assertSame(5, substr_count($pdf, '(https://spolecnyweb.cz/pro/zkusebni-99-abcdef)'));
        [$obj] = letter_pdf_objects($pdf);
        $this->assertStringContainsString('/SvjDopis', $obj[3]);
        preg_match('~/SvjDopis (\d+) 0 R~', $obj[3], $m);
        preg_match('~stream\n(.*)\nendstream~s', $obj[(int) $m[1]], $s);
        $draw = (string) gzuncompress($s[1]);
        $this->assertStringContainsString('BT /F2', $draw);
        $this->assertGreaterThan(200, substr_count($draw, ' re f'), 'QR kód je nakreslený');
        $plain = dopis_letter_pdf('Dopis', 'Text')->output();
        $this->assertSame($plain, letter_stamp($plain, 'https://x', []), 'společný dopis se nemění');
        $this->assertStringContainsString('/F1 4 0 R /F2 9 0 R', (new PdfDoc('a'))->output());
    }
    public function testLetterAddressesChairByNameElseWholeCommittee(): void
    {
        $csv = "Název;K rukám;Ulice;Město;PSČ;IČO;Oslovení\nSVJ Vzorová 1;Jana Vzorová, předsedkyně výboru;Vzorová 1;Brno;602 00;;Vážená paní předsedkyně Vzorová,\n"
            . "SVJ Vzorová 2;Výbor společenství;Vzorová 2;Brno;602 00;;\nSVJ Vzorová 3;;Vzorová 3;Brno;602 00;;Vážený pane Vzorový\n";
        [$err, $id] = posta_draft('Nábor', 'obyc', self::template(), $csv);
        $this->assertSame('', $err);
        [$c, $a, $b] = array_values(posta_batch($id)['letters']);   // chybné řádky jsou první
        $this->assertSame(['house' => 'SVJ Vzorová 1', 'person' => 'K rukám: Jana Vzorová, předsedkyně výboru', 'greeting' => 'Vážená paní předsedkyně Vzorová,'], letter_texts($a));
        $this->assertSame(['house' => 'SVJ Vzorová 2', 'person' => 'K rukám výboru', 'greeting' => 'Vážené členky, vážení členové výboru,'], letter_texts($b));
        $this->assertStringContainsString('chybí jméno', $c['problem'], 'oslovení bez jména na obálce neodejde');
        $this->assertNotSame(letter_pdf($a, self::template()), letter_pdf(['name' => 'Jiný Člověk'] + $a, self::template()), 'jméno se do dopisu tiskne');
    }
    public function testPrivacyPageExplainsLetters(): void
    {
        foreach (['z veřejného rejstříku', 'adresu bydliště si neukládáme', 'oprávněný zájem nabídnout službu', 'České poště', 'kdykoli podat námitku', 'Údaje z dopisů s nabídkou webu ' . POSTA_KEEP_MONTHS . ' měsíců'] as $s) {
            $this->assertStringContainsString($s, PLATFORM_PRIVACY, 'informace podle čl. 14 GDPR');
        }
    }
    public function testSentLetterCarriesItsOwnPdf(): void
    {
        $l = $this->batch();
        $bodies = [];
        dopis_transport(function (string $m, string $url, array $h, ?string $b) use (&$bodies): array {
            $bodies[] = (string) $b;
            return ['status' => 200, 'body' => '<zakazka><chyby stav="0"></chyby><kod_objednavky>2026_1</kod_objednavky><podaci_cislo></podaci_cislo><datum_podani>2026-12-28</datum_podani></zakazka>'];
        });
        $this->assertSame(2, posta_run()['sent']);
        foreach (array_values($l) as $i => $x) {
            $sent = implode('', array_map(fn($b) => (string) base64_decode($b), preg_match_all('~>([A-Za-z0-9+/=\s]{2000,})<~', $bodies[$i], $m) ? $m[1] : []));
            $this->assertStringContainsString($x['code'], $sent);
        }
        $this->assertSame([], glob(UPLOAD_DIR . '/dopis-*.pdf'), 'soubory s kódy na webu nezůstanou');
    }
    public function testDraftIsOnlyPreview(): void
    {
        $l = $this->letter(array_values($this->batch(false))[0]);
        $this->assertStringContainsString('neodešel', letter_site_create($l)[0]);
        $this->assertSame('new', letter_state($l)[0]);
    }
    public function testOneTapCreatesHiddenSiteOnce(): void
    {
        [$l, $t] = $this->site();
        $s = tenant_settings($t['slug']);
        $this->assertSame(['SVJ ' . $this->house . ', Brno', $this->house . ', 60200 Brno', ''], [$t['name'], $t['address'], $t['owner_email']]);
        $this->assertSame(self::ICO, $s['ico']);
        $this->assertNotSame('', $s['verify_pending'], 'návštěvníci vidí jen „Web se připravuje“');
        $this->assertSame('mine', letter_state($l)[0]);
        $u = tenant_pdo($t['slug'])->query('SELECT email, password_hash FROM users')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([[LETTER_NO_EMAIL, NO_PASSWORD]], $u, 'bez hesla se nikdo nepřihlásí');
        $this->assertFalse(send_mail(LETTER_NO_EMAIL, 'x', 'y'));
        $this->assertStringContainsString('zakládá', letter_site_create(['site' => ''] + $l)[0], 'dvojí klepnutí');
        $this->assertStringContainsString('/vitejte/', letter_site_entry($t));
        $this->assertSame('free', tenant_edition($t), 'poděkování až po převzetí');
    }
    public function testContentMigrationPromisedInLetterIsFree(): void
    {
        [, $t] = $this->site();
        $this->assertSame('free', tenant_edition($t));
        $this->assertTrue(migration_allowed($t), 'dopis slibuje převod starého webu zdarma');
        $this->assertSame(0, migration_price($t));
        $this->assertStringContainsString((string) LETTER_MIGRATION_VALUE . ' Kč / hod', PLATFORM_DEFAULTS['pricelist'] ?? pset('pricelist'), 'hodina práce v ceníku');
        $this->assertFalse(migration_allowed(['slug' => 'jiny-dum'] + $t), 'dům bez dopisu v edici Zdarma ne');
    }
    public function testHousePageRepeatsLetterOffer(): void
    {
        $l = $this->letter($this->batch()['Společenství vlastníků ' . $this->house . ', Brno']);
        $page = (static function (array $l): string {
            [$h, $state, $site, $open, $path, $demo] = [letter_house($l), 'new', null, true, letter_path($l), null];
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/dopisweb/stranka.php';
            return str_replace("\u{a0}", ' ', (string) ob_get_clean());
        })($l);
        foreach (['SVJ ' . $this->house . ', Brno', 'Založit web zdarma', '3 měsíce Premium zdarma', 'hodinu naší práce za 900 Kč', 'Jana Zkušební'] as $s) {
            $this->assertStringContainsString($s, $page);
        }
        $this->assertStringNotContainsString('kredit', $page);
    }
    public function testStartGuideOffersPromisedMigration(): void
    {
        try {
            start_setting('start_from', 'prevod');
            $this->assertSame('/admin/prevod', start_steps()['prevod']['href'], 'dům bez dopisu převádí sám s AI');
            $id = (int) array_values($this->batch())[0]['id'];
            pq("UPDATE operator_letters SET site = 'dum' WHERE id = ?", [$id]);
            $s = start_steps()['prevod'];
            $this->assertSame(['/admin/predplatne#prevod', 'Požádat o převod zdarma'], [$s['href'], $s['label']]);
            $this->assertStringContainsString('za Vás, zdarma', $s['why']);
            $this->assertStringContainsString('uděláme zdarma', migration_offer_note(tenant_row('dum')));
            migration_order(tenant_row('dum'), ['url' => 'https://stary.example.cz', 'scope' => 'aktuality', 'access' => 'public', 'note' => '', 'contact_name' => 'Jana', 'contact_email' => 'jana@example.cz', 'contact_phone' => '']);
            $this->assertSame('Zobrazit žádost', start_steps()['prevod']['label']);
        } finally {
            pq("DELETE FROM migrations WHERE tenant = 'dum'");
            pq("DELETE FROM payments WHERE tenant = 'dum' AND kind = 'migration'");
            start_setting('start_from', '');
        }
    }
    /** Zakladatel bez hesla: odkaz na heslo jde poslat znovu a překlep v e-mailu opravit, jinak by se na web už nedostal. */
    public function testFounderWithoutPasswordCanFixEmail(): void
    {
        $before = tenant_row('dum');
        q('INSERT INTO users (name, email, role, kind, password_hash) VALUES (?,?,?,?,?)', ['Jana Zkušební', 'preklep@example.cz', 'admin', 'owner', NO_PASSWORD]);
        $get = fn() => one("SELECT * FROM users WHERE name = 'Jana Zkušební'");
        try {
            $this->assertNull(founder_pending($get()), 'web nečeká na potvrzení');
            signup_verify_token('dum', 'preklep@example.cz');
            setting('__reset');
            pq("UPDATE tenants SET owner_email = 'preklep@example.cz' WHERE slug = 'dum'");
            $this->assertNotNull(founder_pending($get()));
            $this->assertNull(founder_pending(['password_hash' => 'x'] + $get()), 'kdo má heslo, jen potvrzuje e-mail');
            $this->assertNull(founder_pending(['role' => 'user'] + $get()));
            $this->assertNotSame('', founder_email_change($get(), 'spatne'));
            $other = (string) val("SELECT email FROM users WHERE name <> 'Jana Zkušební' LIMIT 1");
            $this->assertStringContainsString('jiný účet', founder_email_change($get(), $other));
            $this->assertSame('', founder_email_change($get(), 'jana.spravne@example.cz'));
            $u = $get();
            $this->assertSame(['jana.spravne@example.cz', 'jana.spravne@example.cz'], [$u['email'], tenant_row('dum')['owner_email']]);
            $this->assertNotNull(founder_pending($u), 'potvrzení čeká na nové adrese');
            founder_mail($u);
            $this->assertNotSame('', (string) $get()['invite_hash']);
            $mail = json_encode($this->mails(), JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('jana.spravne@example.cz', $mail);
        } finally {
            q("DELETE FROM users WHERE name = 'Jana Zkušební'");
            q("DELETE FROM settings WHERE `key` = 'verify_pending'");
            setting('__reset');
            pq('UPDATE tenants SET owner_email = ? WHERE slug = ?', [$before['owner_email'], 'dum']);
        }
    }
    public function testExistingSiteIsNotCreatedAgain(): void
    {
        [, $t] = $this->site();
        pq('DELETE FROM operator_letters');
        $l = $this->letter($this->batch()['Společenství vlastníků ' . $this->house . ', Brno']);
        $this->assertSame(['taken', null], letter_state($l), 'adresu cizího webu neprozradíme');
        $this->assertNotNull($t);
    }
    public function testWithoutRegistryNameFromEnvelopeIsUsed(): void
    {
        $GLOBALS['ARES_FAKE'] = fn() => null;
        $l = $this->letter($this->batch()['Společenství vlastníků ' . $this->house . ', Brno']);
        $h = letter_house($l);
        $this->assertSame(['SVJ ' . $this->house . ', Brno', $this->house . ', 602 00 Brno', []], [$h['name'], $h['address'], $h['officers']]);
    }
    public function testIcoOfSomeoneElseIsIgnored(): void
    {
        $GLOBALS['ARES_FAKE'] = fn(string $path): ?array => str_contains($path, '-vr/')
            ? ['zaznamy' => [['primarniZaznam' => true, 'statutarniOrgany' => [['nazevOrganu' => 'Jednatelé', 'clenoveOrganu' => [['fyzickaOsoba' => ['jmeno' => 'CIZÍ', 'prijmeni' => 'JEDNATEL'], 'clenstvi' => ['funkce' => ['nazev' => 'jednatel']]]]]]]]]
            : ['ico' => self::ICO, 'obchodniJmeno' => 'Zkušební firma s.r.o.', 'pravniForma' => '112', 'sidlo' => ['textovaAdresa' => 'Jiná 1, 60200 Brno']];
        $h = letter_house($this->letter($this->batch()['Společenství vlastníků ' . $this->house . ', Brno']));
        $this->assertSame(['SVJ ' . $this->house . ', Brno', '', []], [$h['name'], $h['ico'], $h['officers']], 'firma ani její lidé se na web domu nedostanou');
    }
    public function testUnclaimedSiteIsReadOnly(): void
    {
        foreach ([['GET', '/', true], ['GET', '/prevzeti', true], ['POST', '/prevzeti', true], ['POST', '/odhlaseni', true], ['POST', '/admin/uzivatele', false], ['PUT', '/api/v1/x', false],
            ['GET', '/admin/start', false], ['GET', '/muj-ucet', false]] as [$m, $p, $ok]) {
            $this->assertSame($ok, letter_request_ok($m, $p), "$m $p");
        }
    }
    public function testClaimSavesAccessThanksAndAsks(): void
    {
        opinions_schema();
        pq('DELETE FROM committee_opinions');
        pq("UPDATE tenants SET trial_used = '', trial_ends = '', trial_plan = '', billing = 1 WHERE slug = 'dum'");
        q('INSERT INTO users (name, email, role, kind, password_hash) VALUES (?,?,?,?,?)', ['Výbor', LETTER_NO_EMAIL, 'admin', 'owner', NO_PASSWORD]);
        $before = tenant_row('dum');
        $credit = credit_balance_h('dum');
        $ico = tenant_settings('dum')['ico'] ?? '';
        tenant_set('dum', 'ico', self::ICO);
        tenant_set('dum', 'letter_claim', '7');
        setting('__reset');
        try {
            $this->assertTrue(letter_unclaimed());
            $this->assertNotSame('', letter_claim('Jana Zkušební', 'jana'));
            $this->assertNotSame('', letter_claim('Jana Zkušební', LETTER_NO_EMAIL));
            $this->assertTrue(letter_unclaimed(), 'chyba ve formuláři web nepřevezme');
            letter_site_entry(tenant_row('dum'));
            $_SESSION['letter'] = 1;
            $this->assertFalse(letter_entry_ended());
            $this->assertSame('', letter_claim(' Jana  Zkušební ', 'jana.zkusebni@example.cz'));
            $this->assertFalse(letter_unclaimed());
            $this->assertFalse(letter_entry_ended(), 'kdo web převzal, zůstává přihlášený');
            $_SESSION['letter'] = 1;
            $this->assertTrue(letter_entry_ended(), 'kdo vstoupil jen kódem, toho web po převzetí odhlásí');
            unset($_SESSION['letter']);
            $this->assertSame('', (string) (tenant_settings('dum')['signup_login'] ?? ''), 'nepoužitý vstup z dopisu po převzetí neplatí');
            $this->assertNotSame('', letter_claim('Petr Jiný', 'petr@example.cz'), 'převzít jde jen jednou');
            $u = one("SELECT * FROM users WHERE email = 'jana.zkusebni@example.cz'");
            $this->assertSame(['Jana Zkušební', 'predseda'], [$u['name'], $u['position']]);
            $t = tenant_row('dum');
            $this->assertSame(['jana.zkusebni@example.cz', 'premium', date('Y-m-d', strtotime('+3 months')), 'premium'], [$t['owner_email'], $t['trial_plan'], $t['trial_ends'], tenant_edition($t)]);
            $this->assertSame('', $t['paid_until'], 'po zkoušce žádná faktura sama nevznikne');
            $this->assertSame($credit, credit_balance_h('dum'), 'poděkování je bez kreditu');
            $this->assertSame('', letter_gift('dum'), 'poděkování jen jednou');
            $mail = json_encode($this->mails(), JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('jana.zkusebni@example.cz', $mail);
            $_SESSION = [];
            $this->assertSame('', letter_question_html(), 'nepřihlášenému otázku neukazovat');
            $this->assertSame('time', letter_question());
            letter_question_done('Dotazy sousedů');
            $this->assertSame('inform', letter_question());
            $this->assertSame('Dotazy sousedů', opinions_all()[0]['time']);
            letter_question_done('');
            $this->assertNull(letter_question(), '„Neptejte se“ platí napořád');
        } finally {
            q("DELETE FROM users WHERE email IN ('jana.zkusebni@example.cz', ?)", [LETTER_NO_EMAIL]);
            q("DELETE FROM settings WHERE `key` IN ('letter_claim', 'letter_question', 'verify_pending', 'webmaster_email')");
            tenant_set('dum', 'ico', $ico);
            setting('__reset');
            pq('DELETE FROM committee_opinions');
            pq('UPDATE tenants SET trial_used = ?, trial_ends = ?, trial_plan = ?, billing = ?, owner_name = ?, owner_email = ?, terms_at = ? WHERE slug = ?',
                [$before['trial_used'], $before['trial_ends'], $before['trial_plan'], 0, $before['owner_name'], $before['owner_email'], $before['terms_at'], 'dum']);
        }
    }
}
