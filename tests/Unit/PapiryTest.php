<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dům z krabice papírů (app/ext/papiry_lib.php). Služba AI se nevolá, $GLOBALS['AIF_FAKE'] vrací připravenou odpověď. */
final class PapiryTest extends TestCase
{
    private const TODAY = '2026-12-30';
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        pap_ready();
        modf_ready();
        q('DELETE FROM pap_docs');
        q('DELETE FROM pap_files');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE']);
        foreach ([...pap_docs('navrh'), ...pap_docs('vybor'), ...pap_docs('hotovo')] as $d) {
            pap_remove($d);
        }
        parent::tearDown();
    }

    private function fake(array $docs): void
    {
        $GLOBALS['AIF_FAKE'] = function (string $system, string $prompt, int $max, array $attach) use ($docs): array {
            $this->calls[] = [$prompt, $attach];
            return ['text' => json_encode(['docs' => $docs], JSON_UNESCAPED_UNICODE)];
        };
    }

    private function photo(int $seed): string
    {
        $im = imagecreatetruecolor(700, 900);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagestring($im, 5, 40, 40, 'papir ' . $seed, imagecolorallocate($im, 0, 0, 0));
        ob_start();
        imagejpeg($im);
        return (string) ob_get_clean();
    }

    private function doc(array $d): array
    {
        $c = pap_clean($d, 1);
        unset($c['files']);
        return pap_doc(pap_doc_add([], $c));
    }

    private function contract(array $s = [], array $d = []): array
    {
        return $d + ['kind' => 'smlouva', 'title' => 'Smlouva o úklidu', 'firm' => ['name' => 'Zkušební úklid s.r.o.'], 'smlouva' => $s + ['subject' => 'Úklid zkušebního domu', 'number' => 'Z-1', 'start_date' => '2025-01-01',
            'end_date' => '2027-12-31', 'notice_value' => 3, 'notice_unit' => 'm', 'auto_renew' => true, 'renew_months' => 12, 'price' => '4 500', 'price_period' => 'month', 'price_vat' => 'net']];
    }

    /** Čtyři fotky přečte jedno volání, AI je rozdělí na papíry a žádná fotka se neztratí. */
    public function testPhotosAreGroupedIntoPapers(): void
    {
        foreach ([1, 2, 3, 4, 5] as $i) {
            self::assertNull(pap_add("IMG_$i.jpg", $this->photo($i)));
        }
        self::assertStringContainsString('už tu je', (string) pap_add('kopie.jpg', $this->photo(1)));
        $this->fake([$this->contract([], ['files' => [1, 2]]), ['kind' => 'jine', 'title' => 'Dopis', 'files' => [3]]]);
        $r = pap_read_next();
        self::assertSame([4, 3, 1, null, false], [$r['files'], $r['docs'], $r['left'], $r['error'], $r['stop']]);
        self::assertCount(1, $this->calls);
        $docs = pap_docs('navrh');
        self::assertCount(2, explode(',', $docs[0]['files']));
        self::assertSame(['obsah papíru'], $docs[2]['data']['unsure'], 'na čtvrtou fotku AI zapomněla, papír po ní zůstane');
        [$pdf, $name] = pap_doc_data($docs[0]);
        self::assertStringStartsWith('%PDF', $pdf);
        self::assertSame(2, preg_match_all('~/Type /Page /Parent~', $pdf));
        self::assertSame('Smlouva o úklidu.pdf', $name);
    }

    /** Přerušené čtení se po chvíli vrátí mezi čekající a zkusí se po jednom souboru. */
    public function testInterruptedReadingIsRetriedOneByOne(): void
    {
        pap_add('a.jpg', $this->photo(1));
        pap_add('b.jpg', $this->photo(2));
        q("UPDATE pap_files SET state = 'cte', claimed_at = ?", [date('Y-m-d H:i:s')]);
        self::assertSame([], pap_waiting());
        self::assertSame(2, pap_left());
        self::assertTrue(pap_read_next()['stop'], 'co čte jiný požadavek, se nezaplatí podruhé');
        q("UPDATE pap_files SET claimed_at = '2020-01-01 00:00:00'");
        self::assertCount(1, pap_next_group(pap_waiting()));
    }

    /** Došlý kredit papíry nezahodí, nečitelná odpověď je označí jako nepřečtené. */
    public function testErrorsKeepFiles(): void
    {
        pap_add('a.jpg', $this->photo(1));
        $GLOBALS['AIF_FAKE'] = fn() => ['error' => 'Kredit nestačí.'];
        $r = pap_read_next();
        self::assertTrue($r['stop']);
        self::assertSame(1, $r['left']);
        $GLOBALS['AIF_FAKE'] = fn() => ['text' => 'nesmysl'];
        self::assertStringContainsString('ostřejší fotku', (string) pap_read_next()['error']);
        self::assertSame('chyba', val('SELECT state FROM pap_files'));
        self::assertSame(0, pap_left());
    }

    public function testRejectsUnknownFiles(): void
    {
        self::assertStringContainsString('nepřečte', (string) pap_add('x.exe', 'MZ'));
        self::assertNotNull(pap_add('x.jpg', '<?php echo 1;'));
        self::assertSame(0, (int) val('SELECT COUNT(*) FROM pap_files'));
    }

    /** Text z papíru jde jen do dat; co AI vrátí mimo známé hodnoty, se zahodí. */
    public function testCleanKeepsOnlyKnownValues(): void
    {
        $c = pap_clean(['kind' => 'cokoli', 'files' => [0, 1, 9, '1', [2]], 'title' => ['x'], 'firm' => ['email' => 'nic', 'ico' => '12'], 'terms' => [['title' => 'A', 'date' => '2027-02-31'], ['title' => 'B', 'date' => '2027-02-01'], 'x']], 2);
        self::assertSame(['jine', [1], '', ''], [$c['kind'], $c['files'], $c['firm']['email'], $c['firm']['ico']]);
        self::assertSame([['title' => 'B', 'date' => '2027-02-01']], $c['terms']);
        $s = pap_clean($this->contract(['price_vat' => 'x', 'price_period' => 'x', 'lifts' => -3, 'renew_months' => 999]), 1)['smlouva'];
        self::assertSame([4500.0, '', 'year', 0, 12], [$s['price'], $s['price_vat'], $s['price_period'], $s['lifts'], $s['renew_months']]);
    }

    /** Potvrzená smlouva je v evidenci i s dodavatelem; podruhé ji potvrdit nejde a stejný papír se nabídne jen s upozorněním. */
    public function testContractIsCreatedOnce(): void
    {
        $d = $this->doc($this->contract());
        $f = pap_form($d['data'], self::TODAY);
        self::assertSame('smlouva', $f['target']);
        self::assertSame([], pap_notes($d['data'], $f, self::TODAY));
        self::assertStringContainsString("bez DPH", pap_facts($d['data'], $f));
        self::assertSame([], pap_apply($d, $f, self::TODAY));
        $c = one("SELECT * FROM modf_contracts WHERE number = 'Z-1'");
        self::assertSame(['2027-12-31', 4500.0, 'net', 1], [$c['end_date'], (float) $c['price'], $c['price_vat'], (int) $c['auto_renew']]);
        self::assertSame('Zkušební úklid s.r.o.', val('SELECT name FROM suppliers WHERE id = ?', [$c['supplier_id']]));
        self::assertSame(['Tento papír už je zpracovaný.'], pap_apply($d, $f, self::TODAY));
        self::assertSame(1, (int) val("SELECT COUNT(*) FROM modf_contracts WHERE number = 'Z-1'"));
        $again = $this->doc($this->contract());
        self::assertTrue(pap_notes($again['data'], pap_form($again['data'], self::TODAY), self::TODAY)[0][1]);
        q("DELETE FROM modf_contracts WHERE number = 'Z-1'");
        q("DELETE FROM suppliers WHERE name = 'Zkušební úklid s.r.o.'");
    }

    /** Smlouva na výtahy z papíru se s cenou a počtem výtahů dostane do srovnání v hlídači přeplatků. */
    public function testLiftContractReachesOverpaymentCheck(): void
    {
        $d = $this->doc($this->contract(['subject' => 'Servis výtahů', 'number' => 'V-1', 'price' => 3000, 'lifts' => 2], ['firm' => ['name' => 'Zkušební výtahy s.r.o.']]));
        self::assertSame([], pap_apply($d, pap_form($d['data'], self::TODAY), self::TODAY));
        $l = array_values(array_filter(hlp_lifts(hlp_rows()), fn($x) => str_contains($x['row']['supplier'], 'Zkušební výtahy')));
        q("DELETE FROM modf_contracts WHERE number = 'V-1'");
        q("DELETE FROM suppliers WHERE name = 'Zkušební výtahy s.r.o.'");
        self::assertCount(1, $l);
        self::assertSame([2, 1500.0], [$l[0]['lifts'], (float) $l[0]['price']]);
    }

    /** Skončená smlouva, dodatek a papír o konkrétním vlastníkovi zůstanou jen u výboru. */
    public function testOldAndPersonalPapersStayWithBoard(): void
    {
        foreach ([$this->contract(['end_date' => '2024-12-31', 'auto_renew' => false]), $this->contract(['amendment' => true]), ['kind' => 'jine', 'title' => 'Dluh', 'category' => 'zapisy', 'personal' => true], ['kind' => 'faktura', 'title' => 'Faktura']] as $x) {
            self::assertSame('vybor', pap_form(pap_clean($x, 1), self::TODAY)['target']);
        }
        $d = $this->doc(['kind' => 'faktura', 'title' => 'Faktura za čerpadlo']);
        self::assertSame([], pap_apply($d, pap_form($d['data'], self::TODAY), self::TODAY));
        self::assertSame('vybor', pap_doc((int) $d['id'])['state']);
    }

    /** „Příští revize: 05/2029“ (zkouška se skutečnou AI 30. 12. 2026): platí termín z papíru, ne obvyklá lhůta z katalogu. */
    public function testNextRevisionGivenOnlyAsMonth(): void
    {
        $x = fn(string $next) => pap_clean(['kind' => 'revize', 'title' => 'Zpráva', 'revize' => ['key' => 'hromosvod-revize', 'done_date' => '2024-05-20', 'next_date' => $next], 'terms' => [['title' => 'Konec záruky', 'date' => '2030-04']]], 1);
        $f = pap_form($x('2027-11'), self::TODAY);
        self::assertSame(['2027-11-01', 'mesic'], [$f['next_date'], $f['next_from']]);
        self::assertStringContainsString('jen měsíc', implode(' ', array_column(pap_notes($x('2027-11'), $f, self::TODAY), 0)));
        self::assertSame('2030-04-01', $x('')['terms'][0]['date']);
        self::assertSame('papir', pap_form($x('2027-11-15'), self::TODAY)['next_from']);
        self::assertSame('katalog', pap_form($x('2027-13'), self::TODAY)['next_from'], 'neplatný měsíc se nebere');
        self::assertStringContainsString('RRRR-MM', pap_prompt(1));
    }

    /** AI píše nejasné údaje i celou větou; web nepřidá druhou tečku. */
    public function testUnsureNoteHasSingleFullStop(): void
    {
        $x = pap_clean(['kind' => 'smlouva', 'title' => 'Smlouva', 'unsure' => ['číslo smlouvy', 'Datum je nutné ověřit.']], 1);
        self::assertSame('AI si není jistá: číslo smlouvy, Datum je nutné ověřit.', pap_notes($x, pap_form($x, self::TODAY), self::TODAY)[0][0]);
    }

    /** Revize se spojí s evidencí; starší zpráva nepřepíše novější termín ani nepřidá staré závady. */
    public function testOlderRevisionDoesNotOverwriteNewer(): void
    {
        $rev = fn(string $done, array $find) => ['kind' => 'revize', 'title' => 'Zpráva', 'revize' => ['key' => '', 'subject' => 'Zkušební revize papírů', 'done_date' => $done, 'next_date' => substr((string) ((int) $done + 2), 0, 4) . substr($done, 4), 'findings' => $find]];
        $new = $this->doc($rev('2026-05-10', ['Vadný jistič']));
        self::assertSame([], pap_apply($new, pap_form($new['data'], self::TODAY), self::TODAY));
        $m = one("SELECT * FROM maintenance WHERE title = 'Zkušební revize papírů'");
        self::assertSame(['2026-05-10', '2028-05-10'], [$m['last_date'], $m['next_date']]);
        $old = $this->doc($rev('2022-05-10', ['Stará závada']));
        $f = pap_form($old['data'], self::TODAY);
        self::assertSame((int) $m['id'], $f['maintenance_id']);
        self::assertSame('', $f['findings']);
        self::assertSame([], pap_apply($old, $f + [], self::TODAY));
        self::assertSame('2026-05-10', val('SELECT last_date FROM maintenance WHERE id = ?', [$m['id']]));
        self::assertSame(1, (int) val('SELECT COUNT(*) FROM revf_findings WHERE maintenance_id = ?', [$m['id']]));
        q('DELETE FROM maintenance WHERE id = ?', [$m['id']]);
    }

    /** Hromadné potvrzení vynechá papíry, u kterých je co zkontrolovat; termín se uloží mezi úkoly. */
    public function testBulkSkipsUncertainPapers(): void
    {
        $this->doc(['kind' => 'jine', 'title' => 'Záruka', 'terms' => [['title' => 'Zkušební konec záruky', 'date' => date('Y-m-d', strtotime('+1 year'))]]]);
        $this->doc(['kind' => 'jine', 'title' => 'Rozmazaný', 'unsure' => ['datum']]);
        self::assertSame([1, []], pap_apply_all());
        self::assertCount(1, pap_docs('navrh'));
        self::assertSame(1, (int) val("SELECT COUNT(*) FROM tasks WHERE title = 'Zkušební konec záruky'"));
        q("DELETE FROM tasks WHERE title = 'Zkušební konec záruky'");
    }

    public function testInvalidFormSavesNothing(): void
    {
        $d = $this->doc($this->contract());
        $f = ['party' => '', 'end_date' => '2020-13-01'] + pap_form($d['data'], self::TODAY);
        self::assertNotSame([], pap_apply($d, $f, self::TODAY));
        self::assertSame('navrh', pap_doc((int) $d['id'])['state']);
        self::assertNotSame([], pap_apply($d, ['target' => 'nic'], self::TODAY));
    }

    /** Potvrzený dokument má soubor v Dokumentech, z krabice se soubor smaže; smazaný papír po sobě nic nenechá. */
    public function testFilesAreReleased(): void
    {
        pap_add('zapis.jpg', $this->photo(7));
        $this->fake([['kind' => 'jine', 'title' => 'Zápis ze zkušební schůze', 'category' => 'zapisy', 'files' => [1]]]);
        pap_read_next();
        $file = (string) val('SELECT filename FROM pap_files');
        self::assertFileExists(UPLOAD_DIR . '/' . $file);
        $d = pap_docs('navrh')[0];
        $f = pap_form($d['data'], self::TODAY);
        self::assertSame(['dokument', 'owners'], [$f['target'], $f['visibility']]);
        self::assertSame([], pap_apply($d, $f, self::TODAY));
        self::assertFileDoesNotExist(UPLOAD_DIR . '/' . $file);
        $doc = one("SELECT * FROM documents WHERE title = 'Zápis ze zkušební schůze'");
        self::assertFileExists(UPLOAD_DIR . '/' . $doc['filename']);
        self::assertSame(1, (int) $doc['owners_only']);
        self::assertNotNull(pap_add('zapis.jpg', $this->photo(7)), 'stejný papír se neplatí podruhé');
        pap_unlink((string) $doc['filename']);
        q('DELETE FROM documents WHERE id = ?', [$doc['id']]);
    }

    public function testDemoPapersCoverAllTargets(): void
    {
        $t = array_map(fn($d) => pap_form($d)['target'], pap_demo_docs());
        self::assertSame(['smlouva', 'smlouva', 'revize', 'dokument', 'vybor'], $t);
    }
}
